<?php

namespace Tests\Security\SSRFAllResolvedAddressesFixtures;

// GHSA-8m42-xf4j-88h4: isSSRFSafeURL() checked only the single IPv4 address returned by
// gethostbyname(). A host name can also have other A records and AAAA records, and the
// connection may use any of them. Every resolver is answered from this fixture map, so the
// test never queries real DNS.
class Resolver
{
    public static $records = [];
    public static $system = [];
    public static $disabled = [];
    public static $curlVersion = 0x080400;
    // Every resolver call, and whether DNS is answering (false = the server times out).
    public static $calls = [];
    public static $answering = true;

    public static function ipv4($host)
    {
        return array_values(array_filter(self::$system[$host] ?? self::$records[$host] ?? [], function ($address) {
            return strpos($address, ':') === false;
        }));
    }
}

function curl_version()
{
    return ['version_number' => Resolver::$curlVersion, 'features' => CURL_VERSION_IPV6];
}

function function_exists($name)
{
    return !in_array($name, Resolver::$disabled, true)
        && (\function_exists(__NAMESPACE__ . '\\' . $name) || \function_exists($name));
}

function socket_addrinfo_lookup($host)
{
    Resolver::$calls[] = 'socket_addrinfo_lookup';
    if (!Resolver::$answering) {
        return false;
    }
    return Resolver::$system[$host] ?? Resolver::$records[$host] ?? false;
}

function socket_addrinfo_explain($address)
{
    $key = strpos($address, ':') === false ? 'sin_addr' : 'sin6_addr';
    return ['ai_addr' => [$key => $address]];
}

function dns_get_record($host, $type)
{
    Resolver::$calls[] = 'dns_get_record';
    if (!Resolver::$answering) {
        return false;
    }
    $rows = [];
    foreach (Resolver::$records[$host] ?? [] as $address) {
        if (strpos($address, ':') === false) {
            if ($type & DNS_A) {
                $rows[] = ['host' => $host, 'type' => 'A', 'ip' => $address];
            }
        } elseif ($type & DNS_AAAA) {
            $rows[] = ['host' => $host, 'type' => 'AAAA', 'ipv6' => $address];
        }
    }
    return $rows;
}

function gethostbynamel($host)
{
    if (in_array('gethostbynamel', Resolver::$disabled, true)) {
        throw new \Error('gethostbynamel disabled');
    }
    Resolver::$calls[] = 'gethostbynamel';
    $ipv4 = Resolver::$answering ? Resolver::ipv4($host) : [];
    return empty($ipv4) ? false : $ipv4;
}

// What the old check used: only the first IPv4 address.
function gethostbyname($host)
{
    Resolver::$calls[] = 'gethostbyname';
    $ipv4 = Resolver::$answering ? Resolver::ipv4($host) : [];
    return empty($ipv4) ? $host : $ipv4[0];
}

function _error_log($message, $type = 0)
{
}

$ssrfSource = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php'));
foreach (['isPrivateOrLoopbackIP', 'isLoopbackIP', 'isSSRFBlockedSpecialPurposeIP', 'ssrfExtractEmbeddedIPv4', 'ssrfResolveHostAddresses', 'ssrfCurlResolveEntry', 'isSSRFSafeURL'] as $ssrfFunctionName) {
    if (!function_exists(__NAMESPACE__ . '\\' . $ssrfFunctionName)
        && preg_match('/\nfunction ' . $ssrfFunctionName . '\(.*?\n}\n/s', $ssrfSource, $ssrfMatch)) {
        eval('namespace ' . __NAMESPACE__ . ';' . $ssrfMatch[0]);
    }
}
unset($ssrfSource, $ssrfFunctionName, $ssrfMatch);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\SSRFAllResolvedAddressesFixtures\Resolver;
use function Tests\Security\SSRFAllResolvedAddressesFixtures\isSSRFSafeURL;

class SSRFAllResolvedAddressesTest extends TestCase
{
    private $previousGlobal;

    protected function setUp(): void
    {
        global $global;
        $this->previousGlobal = $global ?? null;
        $global['webSiteRootURL'] = 'https://avideo.example/';
        Resolver::$records = [
            'public-v4.example.test' => ['8.8.8.8'],
            'public-dual.example.test' => ['8.8.4.4', '2001:4860:4860::8888'],
            'public-v6.example.test' => ['2001:4860:4860::8844'],
            'loopback-v6.example.test' => ['8.8.8.8', '::1'],
            'private-second-a.example.test' => ['8.8.8.8', '10.0.0.5'],
            'metadata-second-a.example.test' => ['8.8.8.8', '169.254.169.254'],
            'mapped-loopback-v6.example.test' => ['8.8.8.8', '::ffff:127.0.0.1'],
            'unique-local-v6.example.test' => ['8.8.8.8', 'fd00::1'],
        ];
    }

    protected function tearDown(): void
    {
        global $global;
        $global = $this->previousGlobal;
        Resolver::$records = [];
        Resolver::$system = [];
        Resolver::$disabled = [];
        Resolver::$curlVersion = 0x080400;
        Resolver::$calls = [];
        Resolver::$answering = true;
    }

    public static function mixedHostsProvider(): array
    {
        return [
            'public A + loopback AAAA' => ['loopback-v6.example.test'],
            'public A + private A' => ['private-second-a.example.test'],
            'public A + link-local metadata A' => ['metadata-second-a.example.test'],
            'public A + IPv4-mapped loopback AAAA' => ['mapped-loopback-v6.example.test'],
            'public A + unique-local AAAA' => ['unique-local-v6.example.test'],
        ];
    }

    /**
     * @dataProvider mixedHostsProvider
     */
    public function testHostWithAnyRefusedAddressIsRefused($host)
    {
        $resolvedIP = null;
        $this->assertFalse(isSSRFSafeURL("https://{$host}/epg.xml", $resolvedIP));
        $this->assertNull($resolvedIP);
    }

    public function testPublicIPv4HostIsAllowedAndPinned()
    {
        $resolvedIP = null;
        $this->assertTrue(isSSRFSafeURL('https://public-v4.example.test/epg.xml', $resolvedIP));
        $this->assertSame('8.8.8.8', $resolvedIP);
    }

    public static function nonPublicSecondaryAnswers(): array
    {
        return [
            'IPv4 multicast' => ['224.0.0.1'],
            'IPv6 multicast' => ['ff02::1'],
            'IPv6 discard-only' => ['100::1'],
            'IPv6 dummy prefix' => ['100:0:0:1::1'],
            'IPv6 benchmarking' => ['2001:2::1'],
            'IPv6 documentation first' => ['3fff::1'],
            'IPv6 documentation last' => ['3fff:fff:ffff:ffff:ffff:ffff:ffff:ffff'],
            'IPv6 segment routing' => ['5f00::1'],
            'local-use translation' => ['64:ff9b:1::1'],
            'compressed 6to4 private endpoint' => ['2002:a00::1'],
            'compressed Teredo private endpoint' => ['2001::f5ff:fffe'],
        ];
    }

    /** @dataProvider nonPublicSecondaryAnswers */
    public function testNonPublicSecondaryAnswersRejectTheWholeHost($address)
    {
        Resolver::$records['mixed.test'] = ['8.8.8.8', $address];
        $ip = null;
        $this->assertFalse(isSSRFSafeURL('https://mixed.test/', $ip), $address);
        $this->assertNull($ip);
    }

    public function testPublicAnswersAlongsideSpecialPurposePrefixesAreAllowed()
    {
        foreach (['2001:3::1', '2001:4860:4860::8888', '2002:808:808::1', '3fff:1000::1', '64:ff9b::808:808'] as $address) {
            Resolver::$records['mixed.test'] = ['8.8.8.8', $address];
            $this->assertTrue(isSSRFSafeURL('https://mixed.test/', $ip), $address);
            $this->assertSame('8.8.8.8', $ip);
        }
    }

    public function testDualStackPublicHostIsAllowedAndPrefersIPv4()
    {
        $resolvedIP = null;
        $this->assertTrue(isSSRFSafeURL('https://public-dual.example.test/', $resolvedIP));
        $this->assertSame('8.8.4.4', $resolvedIP);
    }

    public function testIPv6OnlyPublicHostIsAllowedAndPinnedToIPv6()
    {
        $resolvedIP = null;
        $this->assertTrue(isSSRFSafeURL('https://public-v6.example.test/', $resolvedIP));
        $this->assertSame('2001:4860:4860::8844', $resolvedIP);
    }

    public function testUnresolvableHostIsStillRefused()
    {
        $this->assertFalse(isSSRFSafeURL('https://missing.example.test/'));
    }

    public function testSameOriginAndLiteralHandlingAreUnchanged()
    {
        $resolvedIP = 'unset';
        $this->assertTrue(isSSRFSafeURL('https://avideo.example/view/img/logo.png', $resolvedIP));
        $this->assertSame('unset', $resolvedIP, 'The same-origin shortcut does not resolve or pin');
        $this->assertFalse(isSSRFSafeURL('http://localhost/'));
        $this->assertFalse(isSSRFSafeURL('http://[::1]/'));
        $this->assertTrue(isSSRFSafeURL('http://8.8.8.8/'));
    }

    public function testSystemOverridesAreCheckedAndPreferredWithoutExtraLookups()
    {
        Resolver::$system['public-v4.example.test'] = ['8.8.4.4', '::1'];
        $this->assertFalse(isSSRFSafeURL('https://public-v4.example.test/'));
        $this->assertCount(2, Resolver::$calls);
        Resolver::$system['public-v4.example.test'] = ['8.8.4.4'];
        $this->assertTrue(isSSRFSafeURL('https://public-v4.example.test/', $ip));
        $this->assertSame('8.8.4.4', $ip);
        Resolver::$disabled = ['socket_addrinfo_lookup'];
        $this->assertTrue(isSSRFSafeURL('https://public-v4.example.test/', $ip));
        $this->assertSame('8.8.4.4', $ip);
        Resolver::$system['public-v4.example.test'] = ['10.0.0.5'];
        Resolver::$disabled[] = 'gethostbynamel';
        $this->assertFalse(isSSRFSafeURL('https://public-v4.example.test/'));
    }

    public function testHostsFileOnlyWithEmptyDnsAnswer()
    {
        Resolver::$system['hosts-only.test'] = ['8.8.4.4'];
        foreach ([[], ['socket_addrinfo_lookup'], ['gethostbynamel'], ['socket_addrinfo_lookup', 'gethostbynamel']] as $disabled) {
            Resolver::$disabled = $disabled;
            $this->assertTrue(isSSRFSafeURL('https://hosts-only.test/', $ip));
            $this->assertSame('8.8.4.4', $ip);
        }
    }

    public function testSystemIPv6OverrideTakesPrecedenceOverDnsOnlyIPv4()
    {
        $host = 'public-v4.example.test';
        Resolver::$system[$host] = ['2001:4860:4860::8844'];
        $this->assertTrue(isSSRFSafeURL("https://{$host}/", $ip));
        $this->assertSame(Resolver::$system[$host][0], $ip);
        Resolver::$system[$host][] = '8.8.4.4';
        $this->assertTrue(isSSRFSafeURL("https://{$host}/", $ip));
        $this->assertSame('8.8.4.4', $ip);
        Resolver::$records[$host][] = '::1';
        $this->assertFalse(isSSRFSafeURL("https://{$host}/"));
    }

    public function testSameHostAndPortWithDifferentSchemeIsNotTheSiteOrigin()
    {
        $GLOBALS['global']['webSiteRootURL'] = 'https://public-v4.example.test/';
        $this->assertTrue(isSSRFSafeURL('http://public-v4.example.test:443/', $ip));
        $this->assertSame('8.8.8.8', $ip);
        $GLOBALS['global']['webSiteRootURL'] = 'https://127.0.0.1/';
        $this->assertFalse(isSSRFSafeURL('https://127.0.0.1:0/'));
    }

    public function testUnavailableResolversDoNotCauseFatalErrors()
    {
        Resolver::$disabled = ['dns_get_record', 'socket_addrinfo_lookup'];
        $this->assertFalse(isSSRFSafeURL('https://private-second-a.example.test/'));
        $this->assertTrue(isSSRFSafeURL('https://public-v4.example.test/'));
        Resolver::$disabled = ['gethostbynamel'];
        $this->assertTrue(isSSRFSafeURL('https://public-v6.example.test/'));
    }

    public function testDnsTimeoutIsNotWaitedForAgainByEveryFallbackResolver()
    {
        // A refused lookup waits for the resolver timeout; the old check waited for it once.
        Resolver::$answering = false;
        $this->assertFalse(isSSRFSafeURL('https://public-v4.example.test/'));
        $this->assertSame(['dns_get_record', 'socket_addrinfo_lookup'], Resolver::$calls);
        Resolver::$calls = [];
        Resolver::$disabled = ['socket_addrinfo_lookup'];
        $this->assertFalse(isSSRFSafeURL('https://public-v4.example.test/'));
        $this->assertSame(['dns_get_record', 'gethostbynamel'], Resolver::$calls);
    }

    public function testGethostbynameRemainsTheLastFallback()
    {
        Resolver::$disabled = ['dns_get_record', 'socket_addrinfo_lookup', 'gethostbynamel'];
        $this->assertTrue(isSSRFSafeURL('https://public-v4.example.test/', $ip));
        $this->assertSame('8.8.8.8', $ip);
        $this->assertSame(['gethostbyname'], Resolver::$calls);
        $this->assertFalse(isSSRFSafeURL('https://missing.example.test/'));
    }

    public function testSystemResolverStillChecksIPv6WhenDnsGetRecordIsDisabled()
    {
        Resolver::$disabled = ['dns_get_record'];
        $this->assertFalse(isSSRFSafeURL('https://loopback-v6.example.test/'));
        $this->assertTrue(isSSRFSafeURL('https://public-v6.example.test/', $ip));
        $this->assertSame('2001:4860:4860::8844', $ip);
    }

    public function testOldLibcurlRequiresUnbracketedIPv6()
    {
        Resolver::$curlVersion = 0x073800;
        $this->assertSame('remote.test:443:2001:4860:4860::8888', \Tests\Security\SSRFAllResolvedAddressesFixtures\ssrfCurlResolveEntry('remote.test', 443, '2001:4860:4860::8888'));
    }

    public function testPinUsesTheDnsAddressRatherThanAnEmbeddedEndpoint()
    {
        Resolver::$records['translated.test'] = ['64:ff9b::808:808'];
        $this->assertTrue(isSSRFSafeURL('https://translated.test/', $ip));
        $this->assertSame('64:ff9b::808:808', $ip);
        Resolver::$records['translated.test'][] = '8.8.4.4';
        $this->assertTrue(isSSRFSafeURL('https://translated.test/', $ip));
        $this->assertSame('8.8.4.4', $ip);
    }

    public function testCurlResolveEntryBracketsIPv6AndSkipsLiteralHosts()
    {
        $this->assertSame('public-v4.example.test:443:8.8.8.8', \Tests\Security\SSRFAllResolvedAddressesFixtures\ssrfCurlResolveEntry('public-v4.example.test', 443, '8.8.8.8'));
        $this->assertSame('public-v6.example.test:80:[2001:4860:4860::8844]', \Tests\Security\SSRFAllResolvedAddressesFixtures\ssrfCurlResolveEntry('public-v6.example.test', 80, '2001:4860:4860::8844'));
        $this->assertNull(\Tests\Security\SSRFAllResolvedAddressesFixtures\ssrfCurlResolveEntry('[2001:4860:4860::8844]', 443, '2001:4860:4860::8844'));
        $this->assertNull(\Tests\Security\SSRFAllResolvedAddressesFixtures\ssrfCurlResolveEntry('8.8.8.8', 443, '8.8.8.8'));
        $this->assertNull(\Tests\Security\SSRFAllResolvedAddressesFixtures\ssrfCurlResolveEntry('public-v4.example.test', 443, null));
    }
}
