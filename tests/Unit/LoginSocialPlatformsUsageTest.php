<?php

namespace Tests\Unit;

use LoginSocialPlatformsUsage as Usage;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsUsage.php';

class LoginSocialPlatformsUsageTest extends TestCase
{
    public function testFreshAndUpgradedSitesUseTheSameIdempotentSchema()
    {
        $dir = dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/install/';
        $this->assertFileEquals($dir . 'install.sql', $dir . 'updateV1.3.sql');
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS ' . chr(96) . Usage::TABLE, file_get_contents($dir . 'install.sql'));
    }

    public function testAccountKeysAreSiteSpecificAndRequireAPrivateSalt()
    {
        global $global;
        $before = $global;
        try {
            $global = ['webSiteRootURL' => 'https://first.test/'];
            $this->assertSame('', Usage::accountKey(4));
            $global['salt'] = 'test secret';
            $key = Usage::accountKey(4);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $key);
            $this->assertSame($key, Usage::accountKey('4'));
            $this->assertNotSame($key, Usage::accountKey(5));
            $global['webSiteRootURL'] = 'https://second.test/';
            $this->assertNotSame($key, Usage::accountKey(4));
        } finally {
            $global = $before;
        }
    }

    public function testUtcFiltersAndAggregateExport()
    {
        $now = strtotime('2026-03-01 00:01 UTC');
        $filters = Usage::filters(['provider' => 'google'], $now);
        $this->assertSame('2026-01-31', $filters['from']);
        foreach ([['from' => '2026-02-29'], ['from' => '2025-12-01'], ['to' => '2026-03-02'],
                  ['to' => '2026-01-01'], ['provider' => []], ['from' => []], ['provider' => '=invalid']] as $query) {
            $this->assertNull(Usage::filters($query, $now));
        }
        $out = fopen('php://temp', 'w+');
        Usage::csv($out, $filters, ['provider' => ['google' => ['signins' => 4, 'accounts' => 2, 'other' => 'private'] + array_fill_keys(Usage::COLUMNS, 0)]]);
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        $this->assertStringContainsString('2026-01-31,2026-03-01,google,provider,google,4,2', $csv);
        $this->assertStringNotContainsString('private', $csv);
    }
}
