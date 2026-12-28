<?php

namespace Tests\Security\PlayListsEpgStreamKeyCredentialFixtures;

class EpgState
{
    public static $api;
    public static $verifyTLS = false;
    // One answer per url_get_contents() call, the last one is repeated
    public static $answers = [];
    public static $requests = [];
    public static $latestLive = ['key' => 'privateLiveKey', 'live_servers_id' => 1];
}

class AVideoPlugin
{
    public static function getDataObject($name) { return self::getObjectDataIfEnabled($name); }
    public static function getObjectDataIfEnabled($name) { return $name === 'API' ? EpgState::$api : false; }
}

class AgeVerification
{
    const API_PARAMETER_IGNORE = 'ignoreAgeVerification';
    public static function setIncludeRestrictedInListings($value) {}
}

function cleanUpRowFromDatabase($row) { return $row; }
function __($message) { return $message; }
function _error_log($message) {}

class EncoderConfiguration
{
    public function _getEncoderURL() { return 'https://encoder.test/'; }
}

class Live
{
    public static function getM3U8File($key) { return "https://live.test/{$key}_{$_REQUEST['playlists_id_live']}/index.m3u8"; }
}

class LiveTransmitionHistory
{
    public static function getLatestFromUser($users_id) { return EpgState::$latestLive; }
}

class User
{
    public function __construct($id) {}
    public static function getId() { return 0; }
    public static function getAge() { return 0; }
    public function getChannelName() { return 'Channel'; }
    public static function getNameIdentificationById($id) { return 'Channel'; }
}

function url_get_contents($url, $ctx = '', $timeout = 0, $debug = false, $mantainSession = false, $requireSSRFSafe = true, $verifyTLS = false, $failOnError = false, $maxRedirects = 5, $maxBytes = 0, $sendSessionCookie = true, $restrictPostRedirects = false)
{
    EpgState::$requests[] = [
        'url' => $url,
        'options' => is_resource($ctx) ? stream_context_get_options($ctx) : [],
        'debug' => $debug,
        'requireSSRFSafe' => $requireSSRFSafe,
        'verifyTLS' => $verifyTLS,
        'restrictPostRedirects' => $restrictPostRedirects,
        'sendSessionCookie' => $sendSessionCookie,
    ];
    return count(EpgState::$answers) > 1 ? array_shift(EpgState::$answers) : EpgState::$answers[0];
}
function shouldVerifySSLCertificates() { return EpgState::$verifyTLS; }
function getLocalTLSCertificateFile($url) { return ''; }
function getSelfUserAgent() { return 'AVideoStreamer test'; }
function get_domain($url) { return parse_url($url, PHP_URL_HOST); }
function _json_decode($text) { return json_decode((string) $text); }
function object_to_array($object) { return json_decode(json_encode($object), true); }
function header($header) {}

$epgSource = function ($file) {
    return file_get_contents(dirname(__DIR__, 2) . '/' . $file);
};
$epgExtract = function ($file, $signature) use ($epgSource) {
    $source = $epgSource($file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production code not found: ' . $signature);
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            break;
        }
    }
    return substr($source, $start, $index - $start + 1);
};
eval('namespace ' . __NAMESPACE__ . '; class PlayList {
    public function __construct($id) {}
    public function getId() { return 1; }
    public function getName() { return "Program"; }
    public function getUsers_id() { return 1; }
    ' . $epgExtract('objects/playlist.php', 'public static function getEPG()')
    . $epgExtract('objects/playlist.php', 'public static function getEncoderEPGContent(') . ' }');
$epgPlayLists = '';
foreach (['getLinkToM3U8(', 'getM3U8File(', 'getPlayListEPG(', 'getUserEPG(', 'getSiteEPGs(', 'getALLEPGs(',
    'getPlaylistLiveServersID(', 'getPlaylistLiveKey('] as $epgMethod) {
    $epgPlayLists .= $epgExtract('plugin/PlayLists/PlayLists.php', 'static function ' . $epgMethod);
}
eval('namespace ' . __NAMESPACE__ . '; class PlayLists {
    static function showOnTV($id) { return true; }
    static function getImage($id) { return "image"; }
    static function getNameOrSerieTitle($id) { return "Program {$id}"; }
    ' . $epgPlayLists . ' }');
eval('namespace ' . __NAMESPACE__ . '; class API { '
    . $epgExtract('plugin/API/API.php', 'public function get($parameters)')
    . $epgExtract('plugin/API/API.php', 'public static function isAPISecretValid()')
    . $epgExtract('plugin/API/API.php', 'public function get_api_isAPISecretValid()')
    . ' } ' . $epgExtract('plugin/API/API.php', 'class ApiObject'));
unset($epgSource, $epgExtract, $epgPlayLists, $epgMethod);

function checkStartApi()
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/playProgramsLive.json.php');
    $start = strpos($source, '$api = AVideoPlugin::');
    $end = strpos($source, '$live = AVideoPlugin::', $start);
    $obj = (object) ['error' => true];
    return eval('namespace ' . __NAMESPACE__ . '; ' . str_replace('die(', 'return (', substr($source, $start, $end - $start)));
}

/** Runs the whole real iptv.php without its includes. */
function renderIptv()
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/iptv.php');
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; ?>' . preg_replace('/^\s*require_once .*;\r?$/m', '', $source));
    } finally {
        $output = ob_get_clean();
    }
    return $output;
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\API;
use function Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\checkStartApi;
use Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\EncoderConfiguration;
use Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\EpgState;
use Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\PlayList;
use Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\PlayLists;
use function Tests\Security\PlayListsEpgStreamKeyCredentialFixtures\renderIptv;

/**
 * The Encoder returns the playlist-to-live stream keys only to the site that posts its own API plugin secret, and
 * the pages that print the schedule must keep working, without a broken link, when the key does not come.
 */
class PlayListsEpgStreamKeyCredentialTest extends TestCase
{
    private $previous = [];

    protected function setUp(): void
    {
        foreach (['global', 'config', 'getSiteEPGs', '_REQUEST'] as $name) {
            $this->previous[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.test/', 'systemRootPath' => 'unused'];
        $GLOBALS['config'] = new EncoderConfiguration();
        $GLOBALS['getSiteEPGs'] = null;
        EpgState::$api = (object) ['APISecret' => 'Site&Secret='];
        EpgState::$verifyTLS = false;
        EpgState::$requests = [];
        EpgState::$answers = [$this->epg('streamKey')];
        EpgState::$latestLive = ['key' => 'privateLiveKey', 'live_servers_id' => 1];
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->previous['_REQUEST'] ?? [];
        unset($this->previous['_REQUEST']);
        foreach ($this->previous as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    /** The answer of view/videosListEPG.php: playlist 11 with $key (null = the Encoder did not send it), 12 always with one. */
    private function epg($key)
    {
        $playlists = [];
        foreach ([11 => $key, 12 => 'otherKey'] as $id => $playlistKey) {
            $playlists[$id] = ['playlists_id' => $id, 'playlist_id' => $id, 'live_servers_id' => 0, 'programme' => [['title' => 'Movie']]];
            if ($playlistKey !== null) {
                $playlists[$id] += ['key' => $playlistKey, 'liveDir' => "/HLS/live/{$playlistKey}_{$id}/"];
            }
        }
        return json_encode(['generated' => 5, 'sites' => ['site.test' => ['site' => 'site.test', 'channels' => [1 => ['name' => 'C', 'playlists' => $playlists]]]]]);
    }

    public function testApiDispatchDistinguishesValidAndInvalidSecrets()
    {
        $api = new API();
        foreach ([false, true] as $valid) {
            $_REQUEST = ['APIName' => 'isAPISecretValid', 'APISecret' => $valid ? EpgState::$api->APISecret : 'different'];
            $result = $api->get($_REQUEST);
            $this->assertSame(!$valid, $result->error);
            $this->assertSame($valid ? 'APISecret is valid' : 'APISecret is invalid', $result->message);
        }
    }

    /** @dataProvider noSecretProvider */
    public function testStartStopsBeforeLiveOperationsWhenApiIsUnavailable($api)
    {
        EpgState::$api = $api;
        $this->assertSame('API plugin not enabled', json_decode((string) checkStartApi())->msg ?? null);
        EpgState::$api = (object) ['APISecret' => 'configured'];
        $this->assertNull(checkStartApi());
    }

    public function testCredentialGoesInThePostBodyAndNeverInTheUrl()
    {
        PlayLists::getALLEPGs();
        PlayList::getEPG();

        $this->assertSame('https://encoder.test/view/videosListEPG.php', EpgState::$requests[0]['url']);
        $this->assertSame('https://encoder.test/view/videosListEPG.php?date_default_timezone=' . urlencode(date_default_timezone_get()), EpgState::$requests[1]['url']);
        $this->assertCount(2, EpgState::$requests);
        foreach (EpgState::$requests as $request) {
            $this->assertSame('POST', $request['options']['http']['method']);
            parse_str($request['options']['http']['content'], $fields);
            $this->assertSame(['webSiteRootURL' => 'https://site.test/', 'APISecret' => 'Site&Secret='], $fields);
            $this->assertStringContainsString('Content-Type: application/x-www-form-urlencoded', $request['options']['http']['header']);
            $this->assertStringNotContainsString('Secret', $request['options']['http']['header']);
            // Private Encoders must stay reachable, and debug would log the request
            $this->assertFalse($request['requireSSRFSafe']);
            $this->assertFalse($request['debug']);
            $this->assertTrue($request['restrictPostRedirects']);
            $this->assertFalse($request['sendSessionCookie']);
            $this->assertFalse($request['options']['ssl']['verify_peer']);
        }
    }

    /** @dataProvider noSecretProvider */
    public function testWithoutAnAPISecretTheScheduleIsRequestedAsBefore($api)
    {
        EpgState::$api = $api;
        EpgState::$answers = [$this->epg(null)];
        $epg = PlayLists::getALLEPGs();

        $this->assertSame('Movie', $epg['site.test']['channels'][1]['playlists'][11]['programme'][0]['title']);
        $this->assertCount(1, EpgState::$requests);
        $this->assertSame([], EpgState::$requests[0]['options']);
    }

    public function noSecretProvider()
    {
        return ['API plugin disabled' => [false], 'no secret' => [(object) []], 'blank secret' => [(object) ['APISecret' => ' ']]];
    }

    public function testFailedCertificateCheckKeepsTheScheduleWithoutSendingTheSecretAgain()
    {
        EpgState::$verifyTLS = true;
        EpgState::$answers = [false, $this->epg(null)];
        $this->assertArrayHasKey('site.test', PlayLists::getALLEPGs());
        $this->assertTrue(EpgState::$requests[0]['verifyTLS']);
        $this->assertTrue(EpgState::$requests[0]['options']['ssl']['verify_peer']);
        $this->assertSame([], EpgState::$requests[1]['options']);
    }

    public function testUnreachableEncoderIsRequestedOnlyOnce()
    {
        EpgState::$answers = [false];
        $this->assertSame([], PlayLists::getALLEPGs());
        $this->assertCount(1, EpgState::$requests);
    }

    public function testKeyFromTheEncoderBuildsTheLinks()
    {
        $this->assertSame('https://live.test/streamKey_11/index.m3u8', PlayLists::getM3U8File(11));
        $playlists = PlayLists::getSiteEPGs(true)[1]['playlists'];
        $this->assertSame('https://live.test/streamKey_11/index.m3u8', $playlists[11]['m3u8']);
        $this->assertStringContainsString("https://live.test/streamKey_11/index.m3u8", renderIptv());
    }

    public function testMissingKeyGivesNoLinkAndNoError()
    {
        // PHPUnit turns a notice about the missing key into a failure
        EpgState::$answers = [$this->epg(null)];
        // Not the latest live of the user: it can be another live that is not meant for the TV page
        $this->assertSame('', PlayLists::getPlaylistLiveKey(11, 1));
        $this->assertSame('', PlayLists::getM3U8File(11));

        $playlists = PlayLists::getSiteEPGs(true)[1]['playlists'];
        $this->assertSame('', $playlists[11]['m3u8']);
        $this->assertSame('https://live.test/otherKey_12/index.m3u8', $playlists[12]['m3u8']);

        $iptv = renderIptv();
        $this->assertStringNotContainsString('Program 11', $iptv);
        $this->assertStringContainsString("Program 12" . PHP_EOL . 'https://live.test/otherKey_12/index.m3u8' . PHP_EOL, $iptv);
        $this->assertSame(1, substr_count($iptv, '#EXTINF'));
    }

    public function testPlaylistOutsideTheEpgStillUsesTheLatestLive()
    {
        $this->assertSame('privateLiveKey', PlayLists::getPlaylistLiveKey(99, 1));
        EpgState::$latestLive = null;
        $this->assertSame('', PlayLists::getPlaylistLiveKey(99, 1));
        $this->assertSame('', PlayLists::getM3U8File(99));
    }
}
