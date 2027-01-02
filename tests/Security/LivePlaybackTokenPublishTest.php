<?php

namespace Tests\Security\LivePlaybackTokenPublish;

require_once dirname(__DIR__) . '/fixtures/social-login-user.php';

use PHPUnit\Framework\TestCase;
use function Tests\Security\SocialLoginFixtures\extractProductionMethods;

/**
 * With protectLive on, every viewer gets plugin/Live/m3u8.php?uuid=<token>. That token was encryptString(<stream key>),
 * the same value on_publish.php accepts as "s" (the owner's publish URL). The playback token now has its own format.
 * Each case runs a copy of the real on_publish.php in its own PHP process, with the URLs built by the real code.
 */
class LivePlaybackTokenPublishTest extends TestCase
{
    const KEY = '65f0c1d2e3a4b';

    private static $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = str_replace('\\', '/', sys_get_temp_dir()) . '/avideo-playback-token-' . bin2hex(random_bytes(6)) . '/';
        foreach (['videos', 'plugin/Live/Objects'] as $dir) {
            mkdir(self::$root . $dir, 0777, true);
        }
        $live = 'plugin/Live/Live.php';
        $functions = extractProductionMethods('objects/functions.php', ['encrypt_decrypt', 'encryptString', 'decryptString', 'getSignedTokenSignature', 'encryptSignedToken', 'decryptSignedToken', 'object_to_array', 'getLivePlaylistId'])
            . extractProductionMethods('objects/functionsPHP.php', ['_json_decode', '_json_encode', '_utf8_encode_recursive', 'is_utf8']);
        $liveMethods = extractProductionMethods($live, ['getLiveParametersFromKey', 'cleanUpKey', 'isAdaptiveTransmition', 'isPlayListTransmition',
            'isSubTransmition', 'getLiveKeyFromRequest', 'getServerURL', 'splitPublishToken', 'getUsersIdFromPublishToken', 'getPlaybackToken', 'getKeyFromPlaybackPayload']);
        // __construct belongs to LiveStreamObject only
        $streamMethods = extractProductionMethods($live, ['__construct', 'getKeyWithIndex', 'getM3U8']);
        $files = [
            'videos/configuration.php' => "<?php\nnamespace Fixture;\nuse stdClass;\nuse LiveStreamTitle;\n"
                . 'require_once ' . var_export(dirname(__DIR__, 2) . '/plugin/Live/Objects/LiveStreamTitle.php', true) . ";\n"
                . self::stubs() . $functions
                . "class Live extends LiveStub {\n{$liveMethods}}\nclass LiveStreamObject {\n"
                . "private \$key, \$live_servers_id, \$live_index, \$playlists_id_live, \$live_schedule;\n{$streamMethods}}\n",
            'plugin/Live/Objects/LiveTransmition.php' => '<?php',
            'plugin/Live/Objects/LiveTransmitionHistory.php' => '<?php',
            'plugin/Live/Objects/StreamAuthCache.php' => '<?php',
            'plugin/Live/on_publish.php' => preg_replace('/^<\?php/', "<?php\nnamespace Fixture;\nuse stdClass;\n",
                file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/on_publish.php'), 1),
            'plugin/Live/on_publish_done.php' => preg_replace('/^<\?php/', "<?php\nnamespace Fixture;\nuse stdClass;\n",
                file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/on_publish_done.php'), 1),
            'plugin/Live/urls.php' => <<<'PHP'
<?php
namespace Fixture;
require_once '../../videos/configuration.php';
[$key, $index, $payload] = json_decode(base64_decode($argv[1]), true);
parse_str(parse_url((new LiveStreamObject($key, 0, $index))->getM3U8(), PHP_URL_QUERY), $playback);
parse_str(parse_url(Live::getServerURL($key, 5), PHP_URL_QUERY), $short);
parse_str(parse_url(Live::getServerURL($key, 5, false), PHP_URL_QUERY), $long);
echo json_encode(['playback' => $playback['uuid'], 's' => $short['s'], 'e' => $long['e'], 'payload' => encryptString($payload)]);
PHP,
        ];
        foreach ($files as $path => $content) {
            file_put_contents(self::$root . $path, $content);
        }
    }

    public static function tearDownAfterClass(): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir(self::$root);
    }

    private static function stubs()
    {
        return <<<'PHP'
$global = ['salt' => 'fixture', 'saltV2' => 'fixture-salt-v2', 'systemRootPath' => '/fixture/avideo/', 'webSiteRootURL' => 'https://site.test/'];
if (in_array(basename($_SERVER['SCRIPT_NAME']), ['on_publish.php', 'on_publish_done.php'], true)) {
    $_POST = json_decode(base64_decode($argv[1]), true);
}
class AVideoLog { public static $DEBUG = 0, $WARNING = 1, $ERROR = 2, $SECURITY = 3; }
class AVideoPlugin
{
    public static function getDataObject($name) { return self::getObjectData($name); }
    public static function getObjectData($name) { return (object) ['protectLive' => true, 'useAadaptiveMode' => false, 'useLiveServers' => false]; }
    public static function isEnabledByName($name) { return false; }
    public static function on_publish_denied($key) {}
}
class LiveStub
{
    public static function assertRtmpCallbackAllowed() {}
    public static function getServer() { return 'rtmp://live.test/live'; }
    public static function getPlayerServer() { return 'https://live.test/live'; }
    public static function getBroadcastTitleHTML($key, $row) { return ''; }
    public static function getStatsCacheVersion($rotate) {}
    public static function checkAllFromStats() {}
    public static function _on_publish($id, $isReconnection) { echo 'PUBLISHED ' . LiveTransmitionHistory::$savedKey; }
}
class LiveRestreamWatchdog { public static function maskSecret($value) { return ''; } }
class Live_servers { public static function getServerIdFromRTMPHost($url) { return 0; } }
class StreamAuthCache
{
    public static function get($key, $ip) { return $ip === '203.0.113.8' && $key === '65f0c1d2e3a4b' ? ['users_id' => 5] : false; }
    public static function delete($key, $ip = null) {}
}
class LiveTransmition
{
    public static function getFromKey($key) { return self::keyExists($key); }
    // the second row is a streamer who chose a playback payload as the stream name
    public static function keyExists($key)
    {
        $key = Live::cleanUpKey($key);
        return in_array($key, ['65f0c1d2e3a4b', '{"m3u8":"abc"}'], true) ? ['users_id' => 5, 'key' => $key, 'description' => ''] : false;
    }
}
class LiveTransmitionHistory
{
    public static $reconnectionTimeoutInMinutes = 10;
    public static $savedKey;
    public static function getLatestFromKeyAndServer($key, $live_servers_id)
    {
        if (basename($_SERVER['SCRIPT_NAME']) === 'on_publish_done.php') {
            echo json_encode([$key, !empty($_GET['p'])]);
        }
        return false;
    }
    public function setKey($key) { self::$savedKey = $key; }
    public function save() { return 30; }
    public function __call($name, $arguments) {}
}
class User
{
    public function __construct($id) {}
    public function getBdId() { return 5; }
    public function getPassword() { return 'fixture-password-hash'; }
    public function thisUserCanStream() { return true; }
    public static function isAdmin($id = 0) { return false; }
    public static function getLastUserCanStreamReason() { return ''; }
}
function _error_log(...$args) {}
function addLastSlash($url) { return rtrim($url, '/') . '/'; }
function addQueryStringParameter($url, $key, $value) { return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query([$key => $value]); }
function deleteStatsNotifications($force) {}
function outputAndContinueInBackground() {}
function header($header) {}
function http_response_code($code) { echo "{$code} "; }

PHP;
    }

    private function runScript($script, array $argument)
    {
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', $script, base64_encode(json_encode($argument))],
            [1 => ['pipe', 'w'], 2 => ['file', self::$root . 'stderr.txt', 'w']], $pipes, self::$root . 'plugin/Live');
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);
        $this->assertSame('', file_get_contents(self::$root . 'stderr.txt'));
        return $output;
    }

    private function tokens($index = '', $payload = 'x')
    {
        return json_decode($this->runScript('urls.php', [self::KEY, $index, $payload]), true);
    }

    private function publish($parameter, $token, $name)
    {
        return $this->runScript('on_publish.php', ['name' => $name, 'app' => 'live', 'addr' => '203.0.113.7',
            'tcurl' => 'rtmp://live.test/live?' . http_build_query([$parameter => $token])]);
    }

    public static function streams()
    {
        return ['single live' => ['', self::KEY], 'live with index' => ['2', self::KEY . '-2']];
    }

    /** @dataProvider streams */
    public function testThePlaybackTokenOfAProtectedLiveNeverPublishes($index, $name)
    {
        $token = $this->tokens($index)['playback'];
        $this->assertNotEmpty($token);
        foreach (['s', 'e', 'p'] as $parameter) {
            $this->assertSame('401 ', $this->publish($parameter, $token, $name), $parameter);
        }
        $this->assertSame('401 ', $this->publish('e', base64_encode($token), $name));
        $this->assertSame('401 ', $this->publish('s', "{$token}/{$name}", ''));
    }

    /** @dataProvider streams */
    public function testTheStreamerUrlsStillPublish($index, $name)
    {
        $tokens = $this->tokens($index);
        foreach (['s', 'e'] as $parameter) {
            $this->assertSame("200 PUBLISHED {$name}", $this->publish($parameter, $tokens[$parameter], $name), $parameter);
        }
        foreach (['s', 'e'] as $parameter) {
            $this->assertSame("200 PUBLISHED {$name}", $this->publish($parameter, "{$tokens[$parameter]}/{$name}", ''), $parameter);
        }
        $this->assertSame("200 PUBLISHED {$name}", $this->publish('p', 'fixture-password-hash', $name));
    }

    /** encryptString() has no integrity check, so a value that only decrypts to a users_id is not a publish token. */
    public function testAnUnsignedUserIdNeverPublishes()
    {
        $token = $this->tokens('', json_encode(['users_id' => 5, 'key' => self::KEY]))['payload'];
        foreach ([$token, base64_encode($token)] as $value) {
            $this->assertSame('401 ', $this->publish('e', $value, self::KEY));
            $this->assertSame('401 ', $this->publish('e', $value . '/' . self::KEY, ''));
        }
    }

    public function testNonStringPublishTokenGetsTheNormalDenial()
    {
        $this->assertSame('401 ', $this->publish('e', ['invalid'], self::KEY));
    }

    public function testPublishDoneRecognizesTheSameLongAddressAsPublish()
    {
        $token = $this->tokens()['e'];
        $name = self::KEY . '-2';
        foreach ([[$token, $name, $name, true], ["{$token}/{$name}", '', $name, true],
            ["{$token}/other", $name, $name, true], ['invalid', $name, $name, false],
            ['invalid/other', '', '', false], [['invalid'], $name, $name, false]] as [$value, $posted, $expected, $accepted]) {
            $output = $this->runScript('on_publish_done.php', ['name' => $posted,
                'tcurl' => 'rtmp://live.test/live?' . http_build_query(['e' => $value])]);
            $this->assertSame([$expected, $accepted], json_decode($output, true));
        }
    }

    public function testPreAuthorizationStillUsesThePublishedName()
    {
        $name = self::KEY . '-2';
        foreach (['', '?e=invalid'] as $query) {
            $this->assertSame("200 PUBLISHED {$name}", $this->runScript('on_publish.php', [
                'name' => $name, 'app' => 'live', 'addr' => '203.0.113.8', 'tcurl' => 'rtmp://live.test/live' . $query,
            ]));
        }
    }

    /** The pages encode the name (LiveStreamNameOutputEncodingTest), so names in use must not be refused or changed here. */
    public function testEveryPublisherNameInUseIsAcceptedUnchanged()
    {
        $token = $this->tokens()['s'];
        foreach (['-2', '-Cam.1', '-Main stage', '_12', '-1_12', '-ps-7', '-RB-15-1'] as $suffix) {
            $this->assertSame('200 PUBLISHED ' . self::KEY . $suffix, $this->publish('s', $token, self::KEY . $suffix), $suffix);
        }
    }

    public function testAPlaybackPayloadDoesNotMatchAStreamNamedLikeIt()
    {
        $payload = '{"m3u8":"abc"}';
        $this->assertSame('401 ', $this->publish('s', $this->tokens('', $payload)['payload'], $payload));
    }
}
