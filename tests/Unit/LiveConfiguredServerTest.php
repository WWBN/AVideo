<?php

namespace Tests\Unit\LiveConfiguredServer;

require_once dirname(__DIR__) . '/fixtures/social-login-user.php';
require_once dirname(__DIR__, 2) . '/plugin/Live/Objects/LiveStreamTitle.php';

use PHPUnit\Framework\TestCase;
use function Tests\Security\SocialLoginFixtures\extractProductionMethods;

class AVideoPlugin
{
    public static $settings;
    public static $docker = false;
    public static function getDataObject($name) { return self::$settings; }
    public static function getObjectData($name) { return self::$settings; }
}

class AVideoLog
{
    public static $WARNING = 1;
}

class Live_servers
{
    public static $controlURL = null;
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getId() { return $this->id; }
    public function getRtmp_server() { return $this->id ? "rtmp://server$this->id.test/live$this->id" : ''; }
    public function getPlayerServer() { return "https://server$this->id.test/live$this->id"; }
    public function getControlURL() { return self::$controlURL ?? "https://server$this->id.test/control.json.php"; }
    public static $statsURL = null;
    public function getStats_url() { return self::$statsURL ?? "https://server$this->id.test/stats"; }
    public function getProtectLive() { return false; }
    public function getUseAadaptiveMode() { return true; }
}

function isDocker() { return AVideoPlugin::$docker; }
function getDockerInternalURL() { return 'http://live:8080/'; }
function getDockerStatsURL() { return getDockerInternalURL() . 'stat'; }
function isBot() { return false; }
function _json_decode($value) { return json_decode($value); }
function isValidM3U8Link($url, ...$args)
{
    Playlists::$checked[] = $url;
    return in_array($url, Playlists::$ready, true);
}
class Playlists
{
    public static $ready = [];
    public static $checked = [];
}
class LiveCacheHandler
{
    public function setSuffix($name) {}
    public function setCache($value) { return true; }
}
function _error_log(...$args) {}
function addLastSlash($url) { return rtrim($url, '/') . '/'; }
function getCDNOrURL($url, ...$args) { return $url; }
function addQueryStringParameter($url, $key, $value)
{
    return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query([$key => $value]);
}

class LiveConfiguredServerTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Live::class, false)) {
            $file = 'plugin/Live/Live.php';
            $methods = extractProductionMethods($file, ['getServer', 'getPlayerServer', 'getAPPName', 'getApplicationName', 'getControl',
                'getControlEndpoint', 'getDropURL', 'getStartRecordURL', 'getStopRecordURL', 'getIsRecording', 'getUseAadaptiveMode']);
            eval('namespace ' . __NAMESPACE__ . '; class Live { ' . $methods . '
                public static function getLiveParametersFromKey($key) { return ["cleanKey" => $key]; }
                public static function getLiveServersIdRequest() { return 1; }
                public static function getCurrentLiveServersId() { return 1; }
                public static function getStandAloneToken() { return "fixture"; }
            }');
            eval('namespace ' . __NAMESPACE__ . '; use LiveStreamTitle; ' . extractProductionMethods('objects/functions.php', ['getLivePlaylistId']) . ' class Stream {
                private $key, $live_servers_id, $live_index, $playlists_id_live, $live_schedule;
                public function getKeyWithIndex(...$args) { return "stream"; }
            ' . extractProductionMethods($file, ['__construct', 'getM3U8', 'getLive_servers_id']) . '}');
        }
        AVideoPlugin::$docker = false;
        Live_servers::$controlURL = null;
        Live_servers::$statsURL = null;
        Playlists::$ready = Playlists::$checked = [];
        AVideoPlugin::$settings = (object) [
            'server_type' => (object) ['value' => 0],
            'server' => 'rtmp://site.test/live',
            'playerServer' => 'https://site.test/live',
            'controlURL' => 'https://site.test/control.json.php',
            'useLiveServers' => false, 'protectLive' => true, 'useAadaptiveMode' => false,
        ];
    }

    public function testOldPublicSelectionUsesConfiguredIngestAndPlayback()
    {
        self::assertSame('rtmp://site.test/live', Live::getServer());
        self::assertFalse(Live::getUseAadaptiveMode());
        $stream = new Stream('stream');
        self::assertSame(0, $stream->getLive_servers_id());
        self::assertSame('https://site.test/live/stream/index.m3u8', $stream->getM3U8(true));
        self::assertStringStartsWith('https://site.test/control.json.php?', Live::getStartRecordURL('stream'));
    }

    public function testExplicitServerWinsOverRequestWithoutChangingSharedSettings()
    {
        AVideoPlugin::$settings->useLiveServers = true;
        self::assertSame(1, (new Stream('stream'))->getLive_servers_id());
        self::assertSame('rtmp://server2.test/live2', Live::getServer(2));
        self::assertSame('https://server2.test/live2/stream.m3u8', (new Stream('stream', 2))->getM3U8());
        self::assertTrue(AVideoPlugin::$settings->protectLive);
        self::assertFalse(AVideoPlugin::$settings->useAadaptiveMode);
    }

    public function testControlsFollowIngestEvenWithAnUnrelatedPlaybackPath()
    {
        AVideoPlugin::$settings->server = 'rtmp://site.test/live7/?option=1';
        AVideoPlugin::$settings->playerServer = 'https://media.test/hls/';
        foreach (['getStartRecordURL', 'getStopRecordURL', 'getIsRecording', 'getDropURL'] as $method) {
            parse_str(parse_url(Live::$method('stream', 0), PHP_URL_QUERY), $query);
            self::assertSame('live7', $query['app'], $method);
        }
    }

    public function testDefaultControllerDoesNotTakeItsAppFromAnUnrelatedRequest()
    {
        AVideoPlugin::$settings->useLiveServers = true;
        self::assertSame('live1', Live::getAPPName());
        self::assertSame('live', Live::getAPPName(0));
    }

    public function testDockerRecorderStartsAndStopsTheSameRecorder()
    {
        AVideoPlugin::$docker = true;
        foreach (['start' => Live::getStartRecordURL('stream'), 'stop' => Live::getStopRecordURL('stream')] as $action => $url) {
            self::assertStringStartsWith("http://live:8080/control/record/$action?", $url);
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            self::assertSame('video', $query['rec']);
            self::assertSame("record_$action", $query['command']);
        }
    }

    public function testRemoteControllerAndAppStayTogetherEvenOnDocker()
    {
        AVideoPlugin::$settings->useLiveServers = true;
        foreach ([false, true] as $docker) {
            AVideoPlugin::$docker = $docker;
            foreach (['getIsRecording', 'getStartRecordURL', 'getStopRecordURL'] as $method) {
                $url = Live::$method('stream', 2);
                self::assertStringStartsWith('https://server2.test/control.json.php?', $url);
                parse_str(parse_url($url, PHP_URL_QUERY), $query);
                self::assertSame('live2', $query['app']);
            }
        }
    }

    public function testDockerStatusUsesTheWebRouteWhenTheSavedUrlContainsTheCliDirectory()
    {
        $saved = $GLOBALS['global'] ?? null;
        try {
            $GLOBALS['global']['webSiteRootURL'] = 'https://site.test/';
            AVideoPlugin::$docker = true;
            AVideoPlugin::$settings->controlURL = 'http://site.test/var/www/html/AVideo/plugin/Live/standAloneFiles/control.json.php';
            self::assertStringStartsWith('https://site.test/plugin/Live/standAloneFiles/control.json.php?', Live::getIsRecording('stream'));
        } finally {
            $GLOBALS['global'] = $saved;
        }
    }

    public function testDockerServerWithoutItsOwnControlUrlKeepsUsingTheBundledServer()
    {
        AVideoPlugin::$settings->useLiveServers = true;
        $paths = ['getStartRecordURL' => 'record/start', 'getStopRecordURL' => 'record/stop',
            'getDropURL' => 'drop/publisher'];
        // The last one is this site's own controller as the command line builds it
        foreach (['', 'https://site.test/control.json.php', 'http://site.test/var/www/html/AVideo/control.json.php'] as $controlURL) {
            Live_servers::$controlURL = $controlURL;
            // The bundled nginx module has no record/status method. PHP checks the shared recordings directory.
            AVideoPlugin::$docker = true;
            self::assertStringStartsWith('https://site.test/control.json.php?', Live::getIsRecording('stream', 2));
            foreach ($paths as $method => $path) {
                AVideoPlugin::$docker = true;
                self::assertStringStartsWith("http://live:8080/control/$path?", Live::$method('stream', 2));
                AVideoPlugin::$docker = false;
                self::assertStringStartsWith(($controlURL ?: 'https://site.test/control.json.php') . '?', Live::$method('stream', 2));
            }
        }
    }

    private function isReady($live_servers_id)
    {
        if (!class_exists(ReadyLive::class, false)) {
            $methods = extractProductionMethods('plugin/Live/Live.php', ['isPlaylistReady', 'isLiveAndIsReadyFromKey']);
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; class ReadyLive { ' . $methods . '
                public static function getLiveKeyFromRequest($key, $index) { return $key; }
                public static function getStatsCacheVersion() { return 1; }
                public static function isKeyLiveInStats(...$args) { return true; }
                public static function getM3U8File(...$args) {
                    $id = $_REQUEST["live_servers_id"];
                    return $id ? "https://server$id.test/live/stream/index.m3u8" : "https://site.test/live/stream/index.m3u8";
                }
            }');
        }
        return ReadyLive::isLiveAndIsReadyFromKey('stream', $live_servers_id, '', true);
    }

    public function testDockerChecksTheRemotePlaylistOfARemoteServer()
    {
        AVideoPlugin::$docker = true;
        Playlists::$ready = ['https://server2.test/live/stream/index.m3u8'];
        self::assertTrue($this->isReady(2));
        Playlists::$ready = [];
        self::assertFalse($this->isReady(2));
    }

    public function testDockerKeepsCheckingTheBundledServerInternally()
    {
        AVideoPlugin::$docker = true;
        Playlists::$ready = ['http://live:8080/live/stream/index.m3u8'];
        self::assertTrue($this->isReady(0));
        self::assertTrue($this->isReady(2));
        // A registered row that reads the bundled statistics, or none, never leaves the internal address.
        Playlists::$ready = ['https://server2.test/live/stream/index.m3u8', 'https://site.test/live/stream/index.m3u8'];
        self::assertFalse($this->isReady(0));
        foreach (['http://live:8080/stat', ''] as Live_servers::$statsURL) {
            self::assertFalse($this->isReady(2));
        }
        self::assertSame(['http://live:8080/live/stream/index.m3u8'], array_values(array_unique(Playlists::$checked)));
    }

    public function testReadinessOutsideDockerUsesThePublicPlaylist()
    {
        Playlists::$ready = ['https://server2.test/live/stream/index.m3u8'];
        self::assertTrue($this->isReady(2));
        self::assertFalse($this->isReady(0));
        self::assertNotContains('http://live:8080/live/stream/index.m3u8', Playlists::$checked);
    }
}
