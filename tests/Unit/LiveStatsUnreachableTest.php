<?php

namespace Tests\Unit\LiveStatsUnreachable;

use PHPUnit\Framework\TestCase;

class Fixture
{
    public static $cache = [];
    public static $body = '';
}

class AVideoLog { public static $ERROR = 0; public static $WARNING = 1; public static $DEBUG = 2; }

class AVideoPlugin { public static function isEnabledByName($name) { return true; } }

class LiveCacheHandler
{
    private $suffix;
    public function setSuffix($suffix) { $this->suffix = $suffix; }
    public function setCache($value) { Fixture::$cache[$this->suffix] = json_encode($value); }
    public function getCache($suffix, $lifetime = 60) { $this->suffix = $suffix; return Fixture::$cache[$suffix] ?? null; }
}

function isDocker() { return false; }
function _json_decode($value) { return is_string($value) ? json_decode($value) : $value; }
function _error_log($message, $level = null) {}

// Run the real methods of Live.php without loading the whole plugin.
$source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/Live.php');
$start = strpos($source, '    public function createCacheStatsObject(');
$end = strpos($source, '    static function isStatsAccessible(', $start);
preg_match('/const LAST_GOOD_STATS_LIFETIME = \d+;/', $source, $constant);
eval('namespace ' . __NAMESPACE__ . '; class LiveFixture { ' . $constant[0] . '
    public function getStatsURL($id) { return "https://example.test/stat"; }
    private function logStatsXMLFailure(...$args) {}
    public function get_data($url, $timeout) { return ["body" => Fixture::$body]; }
' . substr($source, $start, $end - $start) . '}');

class LiveStatsUnreachableTest extends TestCase
{
    private const GOOD = '<rtmp><server><application><name>live</name><live><stream><name>abc</name><publishing/></stream></live></application></server></rtmp>';
    private const IDLE = '<rtmp><server><application><name>live</name><live><nclients>0</nclients></live></application></server></rtmp>';

    private $savedGlobal;

    protected function setUp(): void
    {
        $this->savedGlobal = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = [];
        Fixture::$cache = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->savedGlobal;
    }

    private function request($body)
    {
        Fixture::$body = $body;
        return (new LiveFixture())->createCacheStatsObject(0);
    }

    private function accessible()
    {
        return $GLOBALS['global']['isStatsAccessible'][0];
    }

    public function testFailedRequestKeepsTheRunningLive()
    {
        $this->request(self::GOOD);
        $this->assertTrue($this->accessible());

        foreach ([false, '', '<html><hr></html'] as $failure) {
            $xml = $this->request($failure);
            $this->assertSame('abc', $xml->server->application->live->stream->name);
            $this->assertFalse($this->accessible());
        }
    }

    public function testFailedRequestWithoutLastGoodStatsIsNotAccessible()
    {
        $xml = $this->request(false);
        $this->assertSame('The RTMP Server is Unavailable', $xml->server->application->name);
        $this->assertFalse($this->accessible());
    }

    public function testLastGoodStatsExpire()
    {
        $this->request(self::GOOD);
        $name = 'live_servers_id_0_lastGoodStats';
        $saved = json_decode(Fixture::$cache[$name]);
        $saved->time -= LiveFixture::LAST_GOOD_STATS_LIFETIME + 1;
        Fixture::$cache[$name] = json_encode($saved);

        $this->assertFalse(isset($this->request(false)->server->application->live->stream));
    }

    public function testReadableStatsWithoutStreamStayAccessible()
    {
        $this->request(self::GOOD);
        $this->assertFalse(isset($this->request(self::IDLE)->server->application->live->stream));
        $this->assertTrue($this->accessible());
    }
}
