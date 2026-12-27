<?php

namespace Tests\Unit\WebRTCCertificate;

use PHPUnit\Framework\TestCase;

class PluginAbstract {}

final class WebRTCCertificateTest extends TestCase
{
    private static string $live;
    private static array $certificates;

    public static function setUpBeforeClass(): void
    {
        self::$live = str_replace('\\', '/', sys_get_temp_dir()) . '/webrtc-' . bin2hex(random_bytes(8));
        mkdir(self::$live, 0700);
        $root = dirname(__DIR__, 2);
        // Use public PEMs with different expiry dates. No private key material is needed.
        $bundle = file_get_contents($root . '/vendor/composer/ca-bundle/res/cacert.pem');
        preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $bundle, $matches);
        foreach ($matches[0] as $pem) {
            self::$certificates[openssl_x509_parse($pem)['validTo_time_t']] = $pem;
            if (count(self::$certificates) === 2) {
                break;
            }
        }
        self::assertCount(2, self::$certificates);
        $source = file_get_contents($root . '/plugin/WebRTC/WebRTC.php');
        $source = substr($source, strpos($source, 'class WebRTC'));
        $source = str_replace("'/etc/letsencrypt/live'", var_export(self::$live, true), $source, $replacements);
        self::assertSame(1, $replacements);
        eval('namespace ' . __NAMESPACE__ . '; ' . $source);
    }

    private function addLineage(string $name, int $index, bool $withKey = true): int
    {
        $dir = self::$live . '/' . $name;
        mkdir($dir, 0700);
        $expiry = array_keys(self::$certificates)[$index];
        file_put_contents($dir . '/fullchain.pem', self::$certificates[$expiry]);
        if ($withKey) {
            touch($dir . '/privkey.pem');
        }
        return $expiry;
    }

    public function testNumberedCertificateAndExactNamePrecedence(): void
    {
        $first = $this->addLineage('video.test-0001', 0);
        $this->addLineage('video.test-0002', 1);
        self::assertSame($first, WebRTC::getCertificateFileValidTo('video.test'));
        $exact = $this->addLineage('video.test', 1);
        self::assertSame($exact, WebRTC::getCertificateFileValidTo('video.test'));
    }

    public function testIncompleteDirectoriesAreSkipped(): void
    {
        $this->addLineage('live.test', 0, false);
        $this->addLineage('live.test-0001', 0, false);
        self::assertFalse(WebRTC::getCertificateFileValidTo('live.test'));
        $complete = $this->addLineage('live.test-0010', 1);
        self::assertSame($complete, WebRTC::getCertificateFileValidTo('live.test'));
    }

    public function testUnrelatedNamesAndInvalidDomainsDoNotTriggerRestarts(): void
    {
        $this->addLineage('other.test-0001.example', 0);
        $this->addLineage('other.test-0002', 1);
        $this->addLineage('other.test-extra', 1);
        foreach (['other.test', 'missing.test', '.', '..', '../other.test', 'other.*', "other.test\n"] as $domain) {
            self::assertFalse(WebRTC::getCertificateFileValidTo($domain));
        }
    }

    public function testBrokenFirstCertificateDoesNotSelectALaterPair(): void
    {
        $this->addLineage('broken.test-0001', 0);
        $this->addLineage('broken.test-0002', 1);
        $chain = self::$live . '/broken.test-0001/fullchain.pem';
        foreach (['', 'not a certificate'] as $invalid) {
            file_put_contents($chain, $invalid);
            self::assertFalse(WebRTC::getCertificateFileValidTo('broken.test'));
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$live . '/*', GLOB_ONLYDIR) as $dir) {
            foreach (glob($dir . '/*.pem') as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
        rmdir(self::$live);
    }
}
