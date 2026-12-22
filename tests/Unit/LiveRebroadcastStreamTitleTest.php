<?php

namespace Tests\Unit\LiveRebroadcastStreamTitleFixture;

use PHPUnit\Framework\TestCase;

/**
 * A rebroadcast (Rebroadcaster, PlayLists, VideoPlaylistScheduler) used to overwrite live_transmitions.title, the
 * default title of every live of the user: a simultaneous ordinary stream and its recording got the title of the
 * rebroadcast video. The title now belongs to the published stream only (Rebroadcaster::getStreamTitle(), read by
 * LiveTransmition::getRebroadcastTitle()). Runs the real methods against stubs.
 */
class Fixture
{
    public static $streamTitles = [];
    public static $videoTitles = [5501 => 'Video title'];
    public static $dir = '';
}

class Video
{
    private $id;
    public function __construct($a, $b, $id) { $this->id = $id; }
    public function getTitle() { return Fixture::$videoTitles[$this->id] ?? ''; }
}

function getVideosDir() { return Fixture::$dir; }
function make_path($path) { $dir = dirname($path); if (!is_dir($dir)) { mkdir($dir, 0777, true); } return true; }

class LiveRebroadcastStreamTitleTest extends TestCase
{
    private static $loaded = false;

    protected function setUp(): void
    {
        parent::setUp();
        Fixture::$streamTitles = [];
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        $live = '';
        foreach (['cleanUpKey', 'isAdaptiveTransmition', 'isPlayListTransmition', 'isSubTransmition'] as $method) {
            $live .= ' public static ' . self::methodSource('plugin/Live/Live.php', $method);
        }
        eval('namespace ' . __NAMESPACE__ . '; class LiveKeys { ' . $live . ' }');
        eval('namespace ' . __NAMESPACE__ . '; class Live extends LiveKeys {}');

        // method_exists() takes a class name string: point it at this fixture's Rebroadcaster stubs
        $helper = str_replace("method_exists('Rebroadcaster'", "method_exists(Rebroadcaster::class",
            self::methodSource('plugin/Live/Objects/LiveTransmition.php', 'getRebroadcastTitle'));
        $isKeyARebroadcast = 'static function isKeyARebroadcast($key) { preg_match(\'/(.+)-RB-([0-9]+)-(.*)/\', $key, $m);'
            . ' return $m ? ["videos_id" => $m[2]] : false; }';
        eval('namespace ' . __NAMESPACE__ . '; class Rebroadcaster { ' . $isKeyARebroadcast
            . ' static function getStreamTitle($name) { return Fixture::$streamTitles[$name] ?? ""; } }'
            . ' class LiveTransmition { public static ' . $helper . ' }');
        // an older Rebroadcaster copy, without per-stream titles
        eval('namespace ' . __NAMESPACE__ . '\\OldPlugin; use ' . __NAMESPACE__ . '\\Live; use ' . __NAMESPACE__ . '\\Video;'
            . ' class Rebroadcaster { ' . $isKeyARebroadcast . ' }'
            . ' class LiveTransmition { public static ' . $helper . ' }');
    }

    private static function source($file)
    {
        // Windows checkouts may use CRLF line endings
        return str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . '/' . $file));
    }

    private static function methodSource($file, $name)
    {
        if (!preg_match('/function ' . preg_quote($name, '/') . '\(.*?\n    }\n/s', self::source($file), $matches)) {
            throw new \RuntimeException("{$name} not found in {$file}");
        }
        return $matches[0];
    }

    public function testOnlyTheRebroadcastStreamGetsTheRebroadcastTitle()
    {
        Fixture::$streamTitles = ['abc' => 'Never the channel', 'abc-9' => 'Never an ordinary stream either'];
        $this->assertSame('', LiveTransmition::getRebroadcastTitle('abc'), 'the key without index is the channel');
        $this->assertSame('Video title', LiveTransmition::getRebroadcastTitle('abc-RB-5501-3'));

        Fixture::$streamTitles = [];
        $this->assertSame('', LiveTransmition::getRebroadcastTitle('abc-9'));
        $this->assertSame('', LiveTransmition::getRebroadcastTitle(''));
        $this->assertSame('', LiveTransmition::getRebroadcastTitle(null));
    }

    public function testTheTitleGivenWhenTheRebroadcastStartedWins()
    {
        Fixture::$streamTitles = [
            'abc-RB-5501-ps-2' => 'Program [now playing]',
            'abc-inputBroadcast-12' => 'Episode 4',
        ];
        $this->assertSame('Program [now playing]', LiveTransmition::getRebroadcastTitle('abc-RB-5501-ps-2'));
        // VideoPlaylistScheduler publishes without the RB- part
        $this->assertSame('Episode 4', LiveTransmition::getRebroadcastTitle('abc-inputBroadcast-12'));
        $this->assertSame('', LiveTransmition::getRebroadcastTitle('abc-inputBroadcast-13'));
    }

    public function testAnOlderRebroadcasterKeepsTheChannelTitleItWrote()
    {
        // an older Rebroadcaster still writes the rebroadcast title (e.g. "<playlist> [<program>]") to the channel
        // title, which keyExists() keeps when this returns nothing
        $this->assertSame('', OldPlugin\LiveTransmition::getRebroadcastTitle('abc-RB-5501-3'));
        $this->assertSame('', OldPlugin\LiveTransmition::getRebroadcastTitle('abc-inputBroadcast-12'));
    }

    public function testKeyExistsReadsTheTitleOfThePublishedNameNotOfTheChannelKey()
    {
        $source = self::methodSource('plugin/Live/Objects/LiveTransmition.php', 'keyExists');
        $this->assertStringContainsString('self::getRebroadcastTitle($keyWithIndex)', $source);
        $this->assertStringNotContainsString('isKeyARebroadcast($key)', $source, 'the cleaned key never matches -RB-');
    }

    public function testTheRebroadcasterKeepsTheTitleOfEachStreamWithoutChangingTheChannelTitle()
    {
        $file = \APP_ROOT . '/plugin/Rebroadcaster/Rebroadcaster.php';
        if (!is_file($file)) {
            $this->markTestSkipped('Rebroadcaster is distributed separately');
        }
        $plugin = str_replace("\r\n", "\n", file_get_contents($file));
        $methods = '';
        foreach (['getStreamTitleFile', 'setStreamTitle', 'getStreamTitle', 'deleteOldStreamTitles'] as $method) {
            $this->assertSame(1, preg_match('/static function ' . $method . '\(.*?\n    }\n/s', $plugin, $m), $method);
            $methods .= ' public ' . $m[0];
        }
        $this->assertSame(1, preg_match('/const STREAM_TITLE_LIFETIME = [^;]+;/', $plugin, $const));
        eval('namespace ' . __NAMESPACE__ . '\\Plugin; use function ' . __NAMESPACE__ . '\\getVideosDir;'
            . ' use function ' . __NAMESPACE__ . '\\make_path;'
            . ' class Rebroadcaster { ' . $const[0] . ' public static function log($m) {} ' . $methods . ' }');

        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-rb-title-test-' . bin2hex(random_bytes(6));
        $this->assertStringStartsWith(sys_get_temp_dir(), $root);
        Fixture::$dir = $root . DIRECTORY_SEPARATOR;
        try {
            $this->assertSame('', Plugin\Rebroadcaster::getStreamTitle('abc-RB-5501-3'));
            $this->assertTrue(Plugin\Rebroadcaster::setStreamTitle('abc-RB-5501-3', 'Episode <1>'));
            $this->assertSame('Episode <1>', Plugin\Rebroadcaster::getStreamTitle('abc-RB-5501-3'));
            $this->assertSame('', Plugin\Rebroadcaster::getStreamTitle('abc-RB-5501-4'));
            $saved = Plugin\Rebroadcaster::getStreamTitleFile('abc-RB-5501-3');
            $this->assertStringNotContainsString('abc', basename($saved), 'the stream key is not in a file name under videos/');

            touch($saved, time() - Plugin\Rebroadcaster::STREAM_TITLE_LIFETIME - 10);
            clearstatcache();
            $this->assertSame('', Plugin\Rebroadcaster::getStreamTitle('abc-RB-5501-3'), 'expired');
            Plugin\Rebroadcaster::deleteOldStreamTitles();
            clearstatcache();
            $this->assertFileDoesNotExist($saved);
        } finally {
            foreach (glob($root . '/rebroadcastStreamTitles/*') ?: [] as $leftover) {
                unlink($leftover);
            }
            @rmdir($root . '/rebroadcastStreamTitles');
            @rmdir($root);
        }

        $start = strpos($plugin, 'static function rebroadcastVideo(');
        $this->assertNotFalse($start);
        $body = substr($plugin, $start, strpos($plugin, "\n    }\n", $start) - $start);
        $guard = strpos($body, "defined('LiveTransmition::READS_REBROADCAST_STREAM_TITLES')");
        $this->assertNotFalse($guard);
        $this->assertLessThan(strpos($body, '$lt->setTitle($title)'), strpos($body, '} else {', $guard),
            'the channel title is changed only for an older Live plugin');
        $this->assertStringContainsString('const READS_REBROADCAST_STREAM_TITLES',
            self::source('plugin/Live/Objects/LiveTransmition.php'));
    }

    public function testTheTitleIsSavedUnderThePublishedStreamNameOfTheRTMPURL()
    {
        $file = \APP_ROOT . '/plugin/Rebroadcaster/Rebroadcaster.php';
        if (!is_file($file)) {
            $this->markTestSkipped('Rebroadcaster is distributed separately');
        }
        $plugin = str_replace("\r\n", "\n", file_get_contents($file));
        $this->assertSame(1, preg_match('/static function getStreamNameFromRTMPURL\(.*?\n    }\n/s', $plugin, $m));
        eval('namespace ' . __NAMESPACE__ . '\\RTMPName; class Rebroadcaster { public ' . $m[0] . ' }');

        // Live::getServerURL() puts the key in a query string and getRTMPLink() appends "/<key>-<index>" after it
        $url = 'rtmp://live.example/live?s=6a9f&webSiteRootURL=aHR0cHM6Ly9leGFtcGxlLmNvbS8/abc-RB-5501-3';
        $this->assertSame('abc-RB-5501-3', RTMPName\Rebroadcaster::getStreamNameFromRTMPURL($url));
        $this->assertSame('abc-inputBroadcast-2',
            RTMPName\Rebroadcaster::getStreamNameFromRTMPURL('rtmp://live.example/live/abc-inputBroadcast-2'));
        $this->assertSame('', RTMPName\Rebroadcaster::getStreamNameFromRTMPURL('rtmp://live.example/live/'));
        $this->assertSame('', RTMPName\Rebroadcaster::getStreamNameFromRTMPURL(''));

        $start = strpos($plugin, 'static function rebroadcastVideo(');
        $body = substr($plugin, $start, strpos($plugin, "\n    }\n", $start) - $start);
        $this->assertStringContainsString('self::getStreamNameFromRTMPURL($rtmpURL)', $body);
        $this->assertStringNotContainsString('PHP_URL_PATH', $body, 'the path of the RTMP URL is only the application');
    }
}
