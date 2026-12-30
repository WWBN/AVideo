<?php

namespace Tests\Security\LiveOpenGraphSource;

use PHPUnit\Framework\TestCase;
use function Tests\Security\LiveEmbedFixtures\productionMethod;

require_once dirname(__DIR__) . '/fixtures/live-embed-user-groups.php';

/**
 * GHSA-vrqc-qw2w-fcfr: isLive() selects a live from ?u=/?c=/?live_schedule=/?live_transmitions_id= on any page and
 * returned its stream key (it builds the direct HLS URL), which the head, Open Graph tags, footers and plugins print
 * before or without the live pages' user-group check. Runs the real isLive(), setLiveKey(), getLiveKey(), ogSite(),
 * LiveTransmition::getFromRequest(), objects/functionsOpenGraph.php, Live::getHeadCode(), plugin/YPTSocket/footer.php,
 * plugin/Live/view/onlineLabel.php and getLiveUsersLabel() with the real userCanSeeTransmition() of LiveTransmition
 * and Live_schedule.
 */
class Fixture
{
    public static $usersId = 0;
    public static $isAdmin = false;
    public static $hideUserGroups = false;
    public static $liveLink = false;
    public static $liveServersId = 0;
    public static $onlineKeys = [];
    /** key => LiveTransmition::keyExists() row */
    public static $keys = [];
    /** live_transmitions_id => users_groups ids */
    public static $groups = [];
    /** live_schedule id => ['key' => ..., 'title' => ..., 'usergoups' => [...]] */
    public static $schedules = [];
    /** users_id => users_groups ids */
    public static $members = [];
    /** users.user and users.channelName => users_id */
    public static $userNames = [];
    public static $channelNames = [];
    public static $enabledPlugins = [];
    public static $expiredSchedules = [];
    /** how many times the user groups of a live were read */
    public static $groupChecks = 0;
    public static $pageCacheWrites = 0;
}
class CachedLivePageRead extends \RuntimeException {}
eval('namespace ' . __NAMESPACE__ . ';
class LiveStreamTitle
{
    const MAX_INDEX_LENGTH = 100;
    public static function getCustomTitleHTMLFromKey($users_id, $key) { return ""; }
    public static ' . productionMethod('plugin/Live/Objects/LiveStreamTitle.php', 'normalizeIndex') . '
}');
class ObjectYPT
{
    public static function getCache(...$arguments) { throw new CachedLivePageRead('A previously cached live page would be served'); }
    public static function setCache(...$arguments) { Fixture::$pageCacheWrites++; }
}
class User
{
    public static function getId() { return Fixture::$usersId; }
    public static function isLogged() { return !empty(Fixture::$usersId); }
    public static function isAdmin() { return Fixture::$isAdmin; }
}
class UserGroups
{
    public static function getUserGroups($users_id)
    {
        $rows = [];
        foreach (Fixture::$members[$users_id] ?? [] as $id) {
            $rows[] = ['id' => $id];
        }
        return $rows;
    }
}
class sqlDAL
{
    public static function readSql($sql, $types, $values)
    {
        $row = false;
        if (strpos($sql, 'FROM live_schedule ls') !== false) {
            foreach (Fixture::$schedules as $id => $schedule) {
                if ($schedule['key'] === $values[0] && !in_array($id, Fixture::$expiredSchedules, true)) {
                    $row = $schedule + ['id' => $id, 'users_id' => 3, 'description' => '', 'scheduled_password' => ''];
                    break;
                }
            }
        } else {
            $row = Fixture::$keys[$values[0]] ?? false;
            if ($row) {
                $row['live_password'] = '';
            }
        }
        return (object) ['row' => $row];
    }
    public static function fetchAssoc($result) { return $result->row; }
    public static function close($result) {}
}
class AVideoPlugin
{
    public static function isEnabled($name) { return self::isEnabledByName($name); }
    public static function isEnabledByName($name) { return in_array($name, Fixture::$enabledPlugins, true); }
    public static function getDataObject($name) { return (object) ['hideUserGroups' => Fixture::$hideUserGroups]; }
    public static function getObjectData($name) { return (object) ['doNotShowOnlineOfflineLabel' => false]; }
    public static function getDataObjectIfEnabled($name) { return (object) []; }
    public static function onUserSocketConnect() { return ''; }
    public static function onUserSocketDisconnect() { return ''; }
}
class LiveTransmitionHistory
{
    public static function isLive(...$arguments) { return true; }
    public static function getLatestFromUser($id) { return ['id' => 5]; }
}
class ChatIframeOptions
{
    public function __call($name, $arguments) {}
    public function getURL($embed) { return 'https://site.example.test/chat'; }
}
class ReflectionClass
{
    public function __construct($name) {}
    public function getConstants() { return []; }
}
class YPTSocket
{
    public static function getServerVersion() { return '1'; }
    public static function getStartServerCommand() { return 'fixture-command'; }
}
class Configuration
{
    public static function getOGImage() { return 'https://site.example.test/og.png'; }
    public static function getOGImagePath() { return ''; }
}
function __($label) { return $label; }
function isConfirmationPage() { return false; }
function isBot() { return false; }
function isCommandLineInterface() { return false; }
function isVideo() { return false; }
function cacheExpirationTime() { return 600; }
function getScriptRunMicrotimeInSeconds() { return 0; }
function optimizeHTMLTags($html) { return $html; }
function _ob_start() {}
function _ob_get_clean() { return ''; }
function isEmbed() { return false; }
function isLiveLink() { return Fixture::$liveLink; }
function isChannel() { return false; }
function getSelfURI() { return 'https://site.example.test/'; }
// getOpenGraphSite() gives the home page its listing canonical; these pages are not the home page.
function isFirstPage() { return false; }
function getVideos_id() { return 0; }
function getLiveUsersLabelLive($key, $live_servers_id, $viewsClass = '', $counterClass = '') { return "total_on_live_{$key}_{$live_servers_id}"; }
function getSocketLivePublicId($key) { return is_string($key) && $key !== '' ? hash_hmac('sha256', $key, 'fixture-secret') : ''; }
/** real isLive(); class_exists() takes global class names, so point it at this namespace's stubs */
function productionIsLive()
{
    $source = productionMethod('objects/functions.php', 'isLive');
    $guard = "class_exists('LiveTransmition') && class_exists('Live')";
    if (substr_count($source, $guard) !== 1) {
        throw new \RuntimeException('isLive() no longer checks the Live classes the way this test expects');
    }
    return str_replace($guard, "class_exists(__NAMESPACE__ . '\\\\LiveTransmition') && class_exists(__NAMESPACE__ . '\\\\Live')", $source);
}
eval('namespace ' . __NAMESPACE__ . '; ' . productionMethod('objects/functions.php', 'getLiveUsersLabel')
    . productionIsLive()
    . productionMethod('objects/functions.php', 'getLiveKey')
    . productionMethod('objects/functions.php', 'getLivePlaylistId')
    . productionMethod('objects/functions.php', 'setLiveKey')
    // the test loads objects/functionsOpenGraph.php into this namespace itself
    . preg_replace('/^\s*include_once[^\r\n]+;\s*$/m', '', productionMethod('objects/functions.php', 'ogSite')));
function getPlaylists_id() { return 0; }
eval('namespace ' . __NAMESPACE__ . ';
' . productionMethod('objects/functions.php', 'addQueryStringParameter') . '
' . productionMethod('objects/functions.php', 'fixURLQuery') . '
class RequestedStream {
    private $key, $live_servers_id, $live_index, $playlists_id_live, $live_schedule;
    public ' . productionMethod('plugin/Live/Live.php', '__construct') . '
    public ' . productionMethod('plugin/Live/Live.php', 'getLive_index') . '
    public ' . productionMethod('plugin/Live/Live.php', 'getPlaylists_id_live') . '
    public ' . productionMethod('plugin/Live/Live.php', 'getKeyWithIndex') . '
}');
eval('namespace ' . __NAMESPACE__ . ';
class PlayLists {
    public function getDataObject() { return (object) []; }
    public static function showTVFeatures() { return true; }
    public static function isPlaylistLive($id) { return $id === 9; }
    public static function canManagePlaylist($id) { return $id != 7; }
    public static function canPlayProgramsLive() { return true; }
    public static function getNameOrSerieTitle($id) { return "playlist " . intval($id); }
    public static function getDescriptionIfIsSerie($id) { return "about " . intval($id); }
    public static function getLiveEPGLink($id) { return "epg-" . $id; }
    public static function getOnlyVideosAndAudioIDFromPlaylistLight($id) { return [1]; }
    public static ' . productionMethod('plugin/PlayLists/PlayLists.php', 'getLiveLink') . '
    public ' . productionMethod('plugin/PlayLists/PlayLists.php', 'getFooterCode') . '
}');
class Video
{
    public static $videoTypeAudio = 'audio';
    public static $videoTypeLinkAudio = 'linkAudio';
    public static $videoTypePdf = 'pdf';
    public static $videoTypeArticle = 'article';
    public static $videoTypeImage = 'image';
    public static $videoTypeEmbed = 'embed';
    public static $videoTypeSerie = 'serie';
    public static $videoTypeShort = 'short';
    public static $videoTypeVideo = 'video';
}
class LiveStreamObject
{
    private $key;
    public function __construct($key, $live_servers_id = 0, $live_index = '', $playlists_id_live = 0, $live_schedule = 0) { $this->key = $key; }
    public function getM3U8($doNotProtect = false) { return LiveOpenGraphSourceTest::sourceURL($this->key); }
    public function getURL() { return LiveOpenGraphSourceTest::pageURL($this->key); }
    public function getURLEmbed() { return LiveOpenGraphSourceTest::pageURL($this->key, true); }
}
function getSEODescription($text) { return $text; }
function getSEOTitle($text) { return $text; }
function html2plainText($text) { return $text; }
function getURL($url) { return 'https://site.example.test/' . $url; }
function getimgsize($path) { return false; }
function _error_log($message) {}
function _json_decode($json) { return json_decode($json); }
function object_to_array($object) { return json_decode(json_encode($object), true); }
function cleanUpRowFromDatabase($row) { return $row; }

eval('namespace ' . __NAMESPACE__ . ';
class LiveTransmition {
    protected $id;
    public function __construct($id) { $this->id = $id; }
    public function getGroups() { Fixture::$groupChecks++; return Fixture::$groups[$this->id] ?? []; }
    public static function getTableName() { return "live_transmitions"; }
    public static function getFromDb($id) {
        foreach (Fixture::$keys as $key => $row) {
            if ($row["id"] == $id) {
                return $row + ["key" => $key];
            }
        }
        return false;
    }
    public static function getFromDbByUser($users_id) {
        foreach (Fixture::$keys as $key => $row) {
            if ($row["users_id"] == $users_id) {
                return $row + ["key" => $key];
            }
        }
        return false;
    }
    public static function getFromDbByUserName($userName) { return static::getFromDbByUser(Fixture::$userNames[$userName] ?? 0); }
    public static function getFromDbByChannelName($channelName, $allowOnlineIndex = false) { return static::getFromDbByUser(Fixture::$channelNames[$channelName] ?? 0); }
    public static function getFromDbBySchedule($id) {
        // returns its live_schedule marker even when the schedule row is missing
        return empty(Fixture::$schedules[$id]) ? ["live_schedule" => $id] : Fixture::$schedules[$id] + ["id" => $id, "users_id" => 3, "description" => "", "live_schedule" => $id];
    }
    public static ' . productionMethod('plugin/Live/Objects/LiveTransmition.php', 'getFromRequest') . '
    public static ' . productionMethod('plugin/Live/Objects/LiveTransmition.php', 'keyExists') . '
    public static ' . productionMethod('plugin/Live/Objects/LiveTransmition.php', 'getFromKey') . '
    public static ' . productionMethod('plugin/Live/Objects/LiveTransmition.php', 'keyNameFix') . '
    ' . productionMethod('plugin/Live/Objects/LiveTransmition.php', 'userCanSeeTransmition') . '
}
class Live_schedule {
    protected $id;
    public function __construct($id) { $this->id = $id; }
    public function getJson() { Fixture::$groupChecks++; return json_encode(["usergoups" => Fixture::$schedules[$this->id]["usergoups"] ?? []]); }
    public function getTitle() { return Fixture::$schedules[$this->id]["title"]; }
    public function getKey() { return Fixture::$schedules[$this->id]["key"]; }
    public function getLive_servers_id() { return 0; }
    public static function getPosterURL($live_schedule_id, $ppv = 0) { return "videos/schedule{$live_schedule_id}.jpg"; }
    public static function getTableName() { return "live_schedule"; }
    public static ' . productionMethod('plugin/Live/Objects/Live_schedule.php', 'keyExists') . '
    ' . productionMethod('plugin/Live/Objects/Live_schedule.php', 'getUserGroups') . '
    ' . productionMethod('plugin/Live/Objects/Live_schedule.php', 'userCanSeeTransmition') . '
}
class Live {
    public static function iskeyOnline($key) { return in_array($key, Fixture::$onlineKeys, true); }
    public static ' . productionMethod('plugin/Live/Live.php', 'getValidNotOnlineLiveIndex') . '
    public function getDataObject() { return (object) ["playLiveInFullScreen" => false]; }
    public static function prerollPosterExists(...$arguments) { return false; }
    public static function postrollPosterExists(...$arguments) { return false; }
    public static function getRegularPosterImage(...$arguments) { return "videos/live-poster.jpg"; }
    public static function getTitleFromUsers_Id($users_id) { return ""; }
    public static function getTitleTextFromKey($key, $title = "") { return (string) $title; }
    public static function getLiveServersIdRequest() { return Fixture::$liveServersId; }
    public static function getCurrentLiveServersId() { return 0; }
    public static function isLiveAndIsReadyFromKey(...$arguments) { return false; }
    public static ' . productionMethod('plugin/Live/Live.php', 'getLiveParametersFromKey') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'getLiveKeyFromRequest') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'getLinkToLiveFromChannelNameAndLiveServer') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'cleanUpKey') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'isAdaptiveTransmition') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'isPlayListTransmition') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'isSubTransmition') . '
    ' . productionMethod('plugin/Live/Live.php', 'getHeadCode') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'getLiveTransmitionObjectFromKey') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'canSeeLiveFromLiveKey') . '
    public static ' . productionMethod('plugin/Live/Live.php', 'canSeeRequestedLive') . '
}');

// Execute the cache hooks too: reading old HTML must not precede the live decision in the page head.
eval('namespace ' . __NAMESPACE__ . ';
class Cache {
    private $skipCurrentRequest = false;
    public function getDataObject() { return (object) ["logPageLoadTime" => false, "enableCacheForLoggedUsers" => true]; }
    private function isFirstPage() { return false; }
    private function isBlacklisted() { return false; }
    private function getFileName() { return "previously-cached-live-page"; }
    public ' . productionMethod('plugin/Cache/Cache.php', 'getStart') . '
    public ' . productionMethod('plugin/Cache/Cache.php', 'getEnd') . '
    private ' . str_replace(
        "class_exists('User', false)", "class_exists(__NAMESPACE__ . '\\\\User', false)",
        productionMethod('plugin/Cache/Cache.php', 'shouldSkipPageCacheForCurrentRequest')
    ) . '
}');

// Cache is loaded ahead of Live in cmpPlugin(): this fixture has no live classes or helpers.
eval('namespace ' . __NAMESPACE__ . '\\BeforeLive;
class Cache {
    private $skipCurrentRequest = false;
    public ' . productionMethod('plugin/Cache/Cache.php', 'getStart') . '
    public ' . productionMethod('plugin/Cache/Cache.php', 'getEnd') . '
    private ' . productionMethod('plugin/Cache/Cache.php', 'shouldSkipPageCacheForCurrentRequest') . '
}');

class LiveOpenGraphSourceTest extends TestCase
{
    const OWNER = 3;
    const NON_MEMBER = 7;
    const MEMBER = 8;
    const ADMIN = 1;
    const GROUP = 9;

    /** every way the request selects the group live (id 10, owner 3) or the group schedule (id 20) */
    const GROUP_REQUESTS = [
        [['live_transmitions_id' => 10], 'groupkey'],
        [['u' => 'owner'], 'groupkey'],
        [['c' => 'ownerchannel'], 'groupkey'],
        [['live_schedule' => 20], 'groupschedule'],
    ];

    private static $loaded = false;
    private $savedGlobals = [];

    public static function sourceURL($key)
    {
        return "https://live.example.test/live/{$key}/index.m3u8";
    }

    public static function pageURL($key, $embed = false)
    {
        // Real watch URLs identify the channel, not the stream credential.
        return 'https://site.example.test/live/0/channel' . ($embed ? '/embed' : '');
    }

    protected function setUp(): void
    {
        Fixture::$usersId = 0;
        Fixture::$isAdmin = false;
        Fixture::$hideUserGroups = false;
        Fixture::$liveLink = false;
        Fixture::$liveServersId = 0;
        Fixture::$onlineKeys = [];
        Fixture::$keys = [
            'groupkey' => ['id' => 10, 'users_id' => self::OWNER, 'title' => 'Group live', 'description' => 'Group live text', 'live_schedule_id' => 0],
            'openkey' => ['id' => 11, 'users_id' => 4, 'title' => 'Open live', 'description' => 'Open live text', 'live_schedule_id' => 0],
        ];
        Fixture::$groups = [10 => [self::GROUP]];
        Fixture::$schedules = [
            20 => ['key' => 'groupschedule', 'title' => 'Group schedule', 'usergoups' => [self::GROUP]],
            21 => ['key' => 'openschedule', 'title' => 'Open schedule', 'usergoups' => []],
        ];
        Fixture::$members = [
            self::NON_MEMBER => [2],
            self::MEMBER => [self::GROUP],
            self::OWNER => [self::GROUP],
        ];
        Fixture::$userNames = ['owner' => self::OWNER, 'openuser' => 4];
        Fixture::$channelNames = ['ownerchannel' => self::OWNER, 'openchannel' => 4];
        Fixture::$enabledPlugins = [];
        Fixture::$expiredSchedules = [];
        Fixture::$groupChecks = 0;
        Fixture::$pageCacheWrites = 0;
        foreach (['global', 'config', 'advancedCustom', 'getLiveTransmitionObjectFromKey', '_keyExistsSQL', 'isLive', 'getLiveKey', '_canSeeRequestedLive', 'isDynamicLiveLink', '_REQUEST', '_SERVER'] as $name) {
            $this->savedGlobals[$name] = [array_key_exists($name, $GLOBALS), $GLOBALS[$name] ?? null];
        }
        $this->newRequest();
        $_REQUEST = [];
        $GLOBALS['global'] = ['systemRootPath' => dirname(__DIR__, 2) . '/', 'webSiteRootURL' => 'https://site.example.test/'];
        $GLOBALS['config'] = new class {
            public function getLogo() { return 'logo.png'; }
            public function getWebSiteTitle() { return 'Site title'; }
        };
        $GLOBALS['advancedCustom'] = (object) ['twitter_player' => true];
        $_SERVER['SCRIPT_FILENAME'] = $GLOBALS['global']['systemRootPath'] . 'view/channel.php';
        $_SERVER['SCRIPT_NAME'] = '/view/channel.php';
        $_SERVER['REQUEST_URI'] = '/channel/owner?u=owner';
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        if (!self::$loaded) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functionsOpenGraph.php');
            $this->assertNotFalse($source);
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
            self::$loaded = true;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $name => [$existed, $value]) {
            if ($existed) {
                $GLOBALS[$name] = $value;
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }

    /** per-request state of isLive()/setLiveKey(), Live::canSeeRequestedLive() and Live::getLiveTransmitionObjectFromKey() */
    private function newRequest()
    {
        unset($GLOBALS['isLive'], $GLOBALS['getLiveKey'], $GLOBALS['_canSeeRequestedLive'], $GLOBALS['getLiveTransmitionObjectFromKey'], $GLOBALS['isDynamicLiveLink']);
    }

    private function viewer($users_id, $isAdmin = false)
    {
        Fixture::$usersId = $users_id;
        Fixture::$isAdmin = $isAdmin;
        $this->newRequest();
    }

    private function request(array $request, $live_servers_id = 0)
    {
        $this->newRequest();
        $_REQUEST = $request;
        Fixture::$liveServersId = $live_servers_id;
    }

    /** a page that sets $isLive itself (live pages, embeds, LiveLinks, app pages, streamer panel) */
    private function livePage($key = null)
    {
        $GLOBALS['isLive'] = 1;
        if (isset($key)) {
            // modeYoutubeLive.php/videoEmbeded*.php call setLiveKey() with the requested key before their group check
            setLiveKey($key, Fixture::$liveServersId, @$_REQUEST['live_index']);
        }
    }

    /** what isLive() returned before GHSA-vrqc-qw2w-fcfr for the live the request selects */
    private static function todayLive()
    {
        $livet = LiveTransmition::getFromRequest();
        $live = setLiveKey($livet['key'], Live::getLiveServersIdRequest(), @$_REQUEST['live_index']);
        $live['liveLink'] = isLiveLink();
        return $live;
    }

    private static function capture(callable $render)
    {
        $html = '';
        ob_start();
        try {
            $html = $render();
        } finally {
            $html = ob_get_clean() . $html;
        }
        return $html;
    }

    /** Real Live::getHeadCode(), ogSite(), plugin/YPTSocket/footer.php, plugin/Live/view/onlineLabel.php and getLiveUsersLabel(). */
    private static function renderPage()
    {
        $global = $GLOBALS['global'];
        $html = (new Live())->getHeadCode();
        $html .= self::capture(function () { ogSite(); });
        $html .= getLiveUsersLabel();
        $files = ['plugin/YPTSocket/footer.php'];
        if (!empty($GLOBALS['isLive'])) {
            // included only by the live views (liveVideo.php, embeds, latestOrLive), which set $isLive
            $files[] = 'plugin/Live/view/onlineLabel.php';
        }
        foreach ($files as $file) {
            $html .= self::capture(function () use ($global, $file) {
                eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents($global['systemRootPath'] . $file));
            });
        }
        return $html;
    }

    private function openGraphSchedule($id)
    {
        $this->request(['live_schedule' => $id]);
        $html = self::capture(function () use ($id) { return getOpenGraphLiveSchedule($id); });
        $schedule = Fixture::$schedules[$id];
        $this->assertMetadata($schedule['key'], $schedule['title'], $html);
        $this->assertStringContainsString("https://site.example.test/videos/schedule{$id}.jpg", $html);
        return $html;
    }

    private function assertMetadata($key, $title, $html)
    {
        // ordinary metadata (Section 43) is always present
        $this->assertStringContainsString('<meta property="og:title" content="' . $title . '" />', $html);
        $this->assertStringContainsString("<meta property='og:url' content='" . self::pageURL($key) . "' />", $html);
        $this->assertStringContainsString('<meta name="twitter:player" content="' . self::pageURL($key, true) . '" />', $html);
    }

    private function assertHasSource($key, $html)
    {
        $this->assertStringContainsString('<meta property="og:video"            content="' . self::sourceURL($key) . '" />', $html);
        $this->assertStringContainsString('<meta property="og:video:secure_url" content="' . self::sourceURL($key) . '" />', $html);
        $this->assertStringContainsString('<meta name="twitter:player:stream" content="' . self::sourceURL($key) . '" />', $html);
    }

    private function assertNoSource($key, $html)
    {
        $this->assertStringNotContainsString('live.example.test', $html);
        // falls back to the page URL, as for any page without a shareable source
        $this->assertStringContainsString('<meta property="og:video"            content="' . self::pageURL($key) . '" />', $html);
        $this->assertStringNotContainsString('twitter:player:stream', $html);
    }

    private function assertNoKey($html, $key)
    {
        $this->assertStringNotContainsString($key, $html);
        $this->assertStringNotContainsString('live.example.test', $html);
    }

    /** the page outputs of a viewer the live page accepts: today's isLive() value, key and source */
    private function assertPageKeepsTheKey($html, array $live)
    {
        $this->assertStringContainsString('var isLive = ' . json_encode($live, JSON_HEX_TAG | JSON_HEX_AMP) . ';', $html);
        $this->assertStringContainsString("var webSocketLiveKey = '" . json_encode($live) . "';", $html);
        $this->assertStringContainsString("total_on_live_{$live['key']}_{$live['live_servers_id']}", $html);
        $this->assertStringContainsString("liveViewStatusClass_{$live['key']}_{$live['live_servers_id']}", $html);
        if (empty($live['live_schedule'])) {
            $this->assertHasSource($live['cleanKey'], $html);
        }
    }

    public function testTheRequestedLiveIndexStaysInsideTheScriptValues()
    {
        $this->viewer(self::MEMBER);
        foreach (['2', "Ann's <b>cam</b> & \"two\""] as $index) {
            $this->request(['live_transmitions_id' => 10, 'live_index' => $index]);
            $this->livePage('groupkey');
            $normalized = LiveStreamTitle::normalizeIndex($index);
            $this->assertSame($normalized, isLive()['live_index']);
            // the second round has no selector in the request: the script values stay encoded even when something else
            // fills the live key array
            foreach ([$normalized, $index] as $round => $live_index) {
                if ($round === 1) {
                    $_REQUEST = [];
                    $GLOBALS['getLiveKey']['live_index'] = $live_index;
                }
                $live = isLive();
                $this->assertSame($live_index, $live['live_index']);
                $html = self::renderPage();
                $this->assertStringNotContainsString("Ann's <b>", $html);
                $this->assertSame(1, preg_match('/var isLive = (.*?);<\/script>/', $html, $match));
                $this->assertDoesNotMatchRegularExpression('/[<>&]/', $match[1]);
                $this->assertSame($live, json_decode($match[1], true));
                // script.js sends this text to getWebSocket.json.php, which decodes it
                $this->assertSame($live, $this->webSocketLiveKey($html));
            }
        }
    }

    public function testRefusedViewerGetsNoKeyFromAnyRequestSelector()
    {
        Fixture::$enabledPlugins = ['LiveUsers'];
        foreach ([[0, false], [self::NON_MEMBER, false]] as [$viewer, $admin]) {
            foreach (self::GROUP_REQUESTS as [$request, $key]) {
                $this->viewer($viewer, $admin);
                $this->request($request);
                // e.g. /channel/owner?u=owner or /buy?live_transmitions_id=10: the request alone is not a live page
                $this->assertFalse(isLive());
                $this->assertFalse(isLive(true));
                $this->assertFalse(getLiveKey());
                $html = self::renderPage();
                $this->assertNoKey($html, $key);
                $this->assertStringContainsString("var webSocketLiveKey = 'false';", $html);
                $this->assertStringContainsString('<!-- OpenGraph Site -->', $html);

                // the live page (or its forbidden/password page) already called setLiveKey() with the requested key
                $this->request($request);
                $this->livePage($key);
                $this->assertSame(['key' => false, 'live_servers_id' => false, 'live_index' => false, 'cleanKey' => false, 'live_schedule' => false, 'users_id' => false, 'liveLink' => false], isLive());
                $this->assertNoKey(self::renderPage(), $key);
            }
        }
    }

    public function testRefusedViewerGetsNoKeyWithIndexAndServer()
    {
        $this->request(['live_transmitions_id' => 10, 'live_index' => 'index', 'playlists_id_live' => 12], 2);
        $this->assertFalse(isLive());
        $this->livePage('groupkey');
        $live = isLive();
        $this->assertFalse($live['key']);
        $this->assertFalse($live['live_index']);
        $this->assertNoKey(json_encode($live) . self::renderPage(), 'groupkey');
    }

    public function testOwnerOutsideTheGroupsIsRefusedLikeThePages()
    {
        Fixture::$members[self::OWNER] = [];
        $this->viewer(self::OWNER);
        foreach (self::GROUP_REQUESTS as [$request, $key]) {
            $this->request($request);
            $this->assertFalse(isLive());
            $this->assertNoKey(self::renderPage(), $key);
        }
        $this->assertNoSource('groupschedule', $this->openGraphSchedule(20));
    }

    public function testAcceptedViewersKeepTodayValue()
    {
        Fixture::$enabledPlugins = ['LiveUsers'];
        foreach ([[self::MEMBER, false], [self::OWNER, false], [self::ADMIN, true]] as [$viewer, $admin]) {
            foreach (self::GROUP_REQUESTS as [$request, $key]) {
                $this->viewer($viewer, $admin);
                $this->request($request, 2);
                $live = self::todayLive();
                $this->assertSame($key, $live['key']);
                $this->request($request, 2);
                $this->assertSame($live, isLive());
                $this->assertPageKeepsTheKey(self::renderPage(), $live);
                // the live page calling setLiveKey() itself gets the same value
                $this->request($request, 2);
                $this->livePage($key);
                $this->assertSame($live, isLive());
            }
        }
        // indexed live on a secondary server
        $this->viewer(self::MEMBER);
        $this->request(['live_transmitions_id' => 10, 'live_index' => 'index', 'playlists_id_live' => 12], 2);
        $live = self::todayLive();
        $this->assertSame('groupkey-index_12', $live['key']);
        $this->assertSame($live, isLive());
        $this->assertPageKeepsTheKey(self::renderPage(), $live);
    }

    public function testLivesWithoutGroupsKeepTodayValueForEveryone()
    {
        Fixture::$enabledPlugins = ['LiveUsers'];
        $requests = [['live_transmitions_id' => 11], ['u' => 'openuser'], ['c' => 'openchannel'], ['live_schedule' => 21]];
        foreach ([0, self::NON_MEMBER] as $viewer) {
            foreach ($requests as $request) {
                $this->viewer($viewer);
                $this->request($request);
                $live = self::todayLive();
                $this->request($request);
                $this->assertSame($live, isLive());
                $this->assertPageKeepsTheKey(self::renderPage(), $live);
            }
        }
        // hideUserGroups: the pages accept everybody
        Fixture::$hideUserGroups = true;
        $this->viewer(0);
        $this->request(['u' => 'owner']);
        $live = self::todayLive();
        $this->request(['u' => 'owner']);
        $this->assertSame($live, isLive());
    }

    public function testLiveNotSelectedByTheRequestKeepsTodayValue()
    {
        // streamer panel (plugin/Live/index.php), app pages (MobileYPT/MobileManager ?key=) and latestOrLive set the
        // key themselves without ?u=/?c=/?live_schedule=/?live_transmitions_id= and never run userCanSeeTransmition()
        Fixture::$enabledPlugins = ['LiveUsers'];
        Fixture::$members[self::OWNER] = [];
        $this->viewer(self::OWNER);
        $this->assertFalse(isLive());
        $this->livePage();
        $live = setLiveKey('groupkey', 0);
        $live['liveLink'] = false;
        $this->assertSame($live, isLive());
        $this->assertPageKeepsTheKey(self::renderPage(), $live);
        $this->assertSame(0, Fixture::$groupChecks);
    }

    /** the string value the browser gives webSocketLiveKey, which script.js sends back to getEncryptedInfo() */
    private function webSocketLiveKey($html)
    {
        // one single-quoted literal on its own line, closed only by the quote before the semicolon
        $this->assertSame(1, preg_match('/^\s*var webSocketLiveKey = \'((?:[^\'\\\\<>&\r\n]|\\\\.)*)\';\r?$/m', $html, $matches), 'webSocketLiveKey is not one closed string');
        $value = preg_replace_callback('/\\\\(?:u([0-9a-fA-F]{4})|(.))/', function ($escape) {
            return empty($escape[2]) ? json_decode('"\\u' . $escape[1] . '"') : $escape[2];
        }, $matches[1]);
        return json_decode($value, true);
    }

    /**
     * GHSA-g6q5-2wp5-x2rr: live_index comes from the request and isLive() is printed inside a JavaScript string.
     */
    public function testRequestedLiveIndexKeepsOnlyIndexCharactersInThePage()
    {
        foreach (["2'\"<b>&\\", "'studio2'", 'studio 2'] as $live_index) {
            // selected by the request, and set by the page itself (MobileManager/MobileYPT ?key=)
            foreach ([['live_transmitions_id' => 11], []] as $request) {
                $this->request($request + ['live_index' => $live_index]);
                $this->livePage('openkey');
                $live = isLive();
                $this->assertSame(preg_replace('/[^0-9a-z-]/i', '', $live_index), $live['live_index']);
                $this->assertSame('openkey-' . $live['live_index'], $live['key']);
                $html = self::renderPage();
                $this->assertStringNotContainsString($live_index, $html);
                $this->assertSame($live, $this->webSocketLiveKey($html));
            }
        }
        $this->request(['live_index' => ['2']]);
        $this->assertSame('1', setLiveKey('openkey-1', 0, $_REQUEST['live_index'])['live_index']);
    }

    /** The footer stays inside its string even when something else fills the live key array. */
    public function testFooterEncodesTheLiveKeyForItsJavaScriptString()
    {
        $this->livePage('openkey');
        $GLOBALS['getLiveKey']['live_index'] = "a'b<c>&d";
        $this->assertSame(isLive(), $this->webSocketLiveKey(self::renderPage()));
        $GLOBALS['getLiveKey']['live_index'] = "studio \"B\" \\ east";
        $this->assertSame(isLive(), $this->webSocketLiveKey(self::renderPage()));
    }

    public function testPageAndEmbedUseTheSameNormalizedStreamName()
    {
        foreach ([
            ['false', '0', ''],
            ['   ', 'none', ''],
            [str_repeat('a', 101), '0012', '-' . str_repeat('a', 100) . '_12'],
            ['studio-b', '12 extra 3', '-studio-b_12'],
            [['2'], ['12'], ''],
            [2, 12, '-2_12'],
        ] as [$index, $playlist, $suffix]) {
            $this->request(['live_index' => $index, 'playlists_id_live' => $playlist]);
            $live = setLiveKey('openkey', 0, $index);
            $this->assertSame('openkey' . $suffix, $live['key']);
            $this->assertSame($live['key'], LiveTransmition::keyNameFix('openkey'));
            $this->assertSame($live['key'], Live::getLiveKeyFromRequest('openkey'));
            $this->assertSame(LiveStreamTitle::normalizeIndex($index), $live['live_index']);
        }
        $this->request(['live_index' => 'other', 'playlists_id_live' => '12']);
        foreach (['studio-b', 'RB-12-abc', 'ps-9'] as $index) {
            $key = 'openkey-' . $index . '_4';
            $this->assertSame($key, LiveTransmition::keyNameFix($key));
            $this->assertSame($key, setLiveKey($key, 0)['key']);
            $this->assertSame($index, setLiveKey($key, 0)['live_index']);
        }
    }

    /** MobileYPT/MobileManager ?key=<key>-1&live_index=false: the page must not point to another stream of the user. */
    public function testIndexWithoutValidCharactersKeepsTheIndexOfTheKey()
    {
        foreach (['false', '!!', ' ', ['2'], null, false] as $index) {
            $this->request(['live_index' => $index]);
            foreach (['openkey-1', 'openkey-studio-b_4'] as $key) {
                $live = setLiveKey($key, 0, $index);
                $this->assertSame($key, $live['key']);
                $this->assertSame(Live::getLiveParametersFromKey($key)['live_index'], $live['live_index']);
                $this->assertSame($key, (new RequestedStream($key, 0, $index))->getKeyWithIndex());
            }
            // without an index in the key there is still none
            $this->assertSame('', setLiveKey('openkey', 0, $index)['live_index']);
            $this->assertSame('openkey', (new RequestedStream('openkey', 0, $index))->getKeyWithIndex());
        }
    }

    public function testPlaylistSuffixStaysLastWhenAddingAnIndex()
    {
        $this->request(['live_index' => 'studio-b', 'playlists_id_live' => 9]);
        $expected = 'openkey-studio-b_4';
        $this->assertSame($expected, (new RequestedStream('openkey_4'))->getKeyWithIndex());
        $this->assertSame($expected, setLiveKey('openkey_4', 0)['key']);
        $this->assertSame($expected, LiveTransmition::keyNameFix('openkey_4'));
        $this->assertSame($expected, LiveTransmition::keyNameFix($expected));
    }

    public function testMobileIndexDescribesTheSelectedKey()
    {
        $this->request(['live_index' => '2']);
        $live = setLiveKey('openkey-studio-b_4', 0, $_REQUEST['live_index']);
        $this->assertSame('openkey-studio-b_4', $live['key']);
        $this->assertSame('studio-b', $live['live_index']);
    }

    public function testForcedIndexKeepsTheStreamObjectConsistent()
    {
        // The recording controls pass the same index to the constructor and then to getKeyWithIndex().
        foreach (['false', '!!', ['2'], 'studio b', 2] as $index) {
            $this->request(['live_index' => $index]);
            $stream = new RequestedStream('openkey-1_4', 0, $index);
            $expected = LiveStreamTitle::normalizeIndex($index) ?: '1';
            $this->assertSame("openkey-{$expected}_4", $stream->getKeyWithIndex($index, true));
            $this->assertSame($expected, $stream->getLive_index());
        }
    }

    public function testSuggestedStreamKeyIsStillAvailableAfterIndexNormalization()
    {
        $index = str_repeat('a', LiveStreamTitle::MAX_INDEX_LENGTH);
        Fixture::$onlineKeys = ['openkey-' . $index, 'openkey-1', 'openkey-studio-b'];
        $next = Live::getValidNotOnlineLiveIndex('openkey', $index);
        $stream = new RequestedStream('openkey');
        $key = $stream->getKeyWithIndex($next);
        $this->assertNotContains($key, Fixture::$onlineKeys);
        $this->assertSame('openkey-' . $next, $key);
        $this->assertSame('studio-bNew', Live::getValidNotOnlineLiveIndex('openkey', 'studio-b'));
    }

    public function testPreviewUsesThePlayerKeyForTheImageCacheAndSource()
    {
        $source = file_get_contents($GLOBALS['global']['systemRootPath'] . 'plugin/Live/getImage.php');
        $this->assertSame(1, preg_match('/^\$f = md5\(.*?;/ms', $source, $hash));
        $this->request(['live_index' => ['2'], 'playlists_id_live' => ['12']]);
        eval('namespace ' . __NAMESPACE__ . '; ' . $hash[0]);
        $this->assertSame(md5('___'), $f);
        $this->assertSame(1, preg_match('/^\$uuid = .*?^\$name = "getLiveImage_.*?;/ms', $source, $block));
        $livet = ['key' => 'openkey'];
        foreach ([['studio_b', '0012'], ['studio-b', '13'], ['false', 4], [['2'], ['12']]] as [$index, $playlist]) {
            $this->request(['format' => 'jpg', 'live_index' => $index, 'playlists_id_live' => $playlist]);
            eval('namespace ' . __NAMESPACE__ . '; ' . $block[0]);
            $expected = setLiveKey($livet['key'], 0, $index)['key'];
            $this->assertSame($expected, $uuid);
            $this->assertSame("getLiveImage_{$expected}_jpg", $name);
        }
    }

    public function testMobileChatClassMatchesTheSocketStreamName()
    {
        $source = file_get_contents($GLOBALS['global']['systemRootPath'] . 'plugin/MobileYPT/index.php');
        $this->assertSame(1, preg_match('/^    if \(!empty\(\$key\)\).*?^        }(?=\s*if \(AVideoPlugin::isEnabledByName\(\'LiveUsers\'\))/ms', $source, $block));
        Fixture::$enabledPlugins = ['Chat2'];
        $users_id = self::OWNER;
        $live_servers_id = 3;
        foreach ([['openkey-studio-b_4', 'studio-b'], ['openkey-2', 'false'], ['openkey', ''], ['openkey', 'abc-1']] as [$key, $live_index]) {
            $this->request(['live_index' => $live_index], $live_servers_id);
            $GLOBALS['isLive'] = 1;
            eval('namespace ' . __NAMESPACE__ . '; ' . $block[0] . '}');
            $this->assertStringContainsString('class="yptchat2IframeClass_' . getLiveKey()['key'] . '_3"', $html);
        }
    }

    /** The title block of the live page and the EPG button read the same playlist id that the stream name uses. */
    public function testLivePageAndEpgButtonUseTheSameNumericPlaylist()
    {
        $root = $GLOBALS['global']['systemRootPath'];
        $page = str_replace("\r\n", "\n", file_get_contents($root . 'plugin/Live/view/modeYoutubeLive.php'));
        $this->assertSame(1, preg_match('/^(?:\$playlists_id_live = [^\n]+\n)?if \(!empty\([^\n]*playlists_id_live[^\n]*\n.*?^}/ms', $page, $block));
        $button = str_replace("\r\n", "\n", file_get_contents($root . 'plugin/PlayLists/actionButtonLive.php'));
        foreach ([['12', 12], ['0012', 12], ['12 extra', 12], ['none', 0], ['-3', 0], [['12'], 0], [null, 0]] as [$requested, $id]) {
            $this->request(['playlists_id_live' => $requested]);
            $liveTitle = $liveDescription = 'channel';
            eval('namespace ' . __NAMESPACE__ . '; ' . $block[0]);
            $this->assertSame($id ? 'playlist 12' : 'channel', $liveTitle);
            $this->assertSame($id ? 'about 12' : 'channel', $liveDescription);
            $html = self::capture(function () use ($button) { eval('namespace ' . __NAMESPACE__ . '; ?>' . $button); });
            $this->assertSame($id ? 1 : 0, substr_count($html, "url: 'epg-12'"));
            $this->assertSame($id !== 0, $html !== '');
        }
    }

    public function testStreamObjectAndShareLinkUseNormalizedRequestDefaults()
    {
        $this->request(['live_index' => 'studio b', 'playlists_id_live' => '0012']);
        $stream = new RequestedStream('openkey');
        $this->assertSame(12, $stream->getPlaylists_id_live());
        $this->assertSame('openkey-studiob_12', $stream->getKeyWithIndex());
        $url = 'https://site.example.test/live/0/owner';
        $this->assertSame($url . '/studiob?playlists_id_live=12', Live::getLinkToLiveFromChannelNameAndLiveServer('owner', 0));
        $this->assertSame($url . '?playlists_id_live=12', Live::getLinkToLiveFromChannelNameAndLiveServer('owner', 0, ''));
        $this->request(['live_index' => ['x'], 'playlists_id_live' => ['12']]);
        $stream = new RequestedStream('openkey');
        $this->assertSame('', $stream->getLive_index());
        $this->assertSame(0, $stream->getPlaylists_id_live());
        $this->assertSame('openkey', $stream->getKeyWithIndex());
        $this->assertSame($url, Live::getLinkToLiveFromChannelNameAndLiveServer('owner', 0));
    }

    public function testTvFooterUsesTheSameNumericPlaylistForChecksAndLink()
    {
        foreach (['12', '12 extra "edition"', '09', '7', ['12']] as $id) {
            $this->request(['playlists_id_live' => $id]);
            $this->livePage();
            $html = self::capture(function () { return (new PlayLists())->getFooterCode(); });
            if (!is_scalar($id) || intval($id) !== 12) {
                $this->assertStringNotContainsString('var liveLink = ', $html);
                continue;
            }
            $this->assertSame(1, preg_match('/var liveLink = (.*?);/', $html, $match));
            $this->assertSame('https://site.example.test/plugin/PlayLists/playProgramsLive.json.php?playlists_id=12', json_decode($match[1]));
        }
    }

    public function testOrdinaryLiveIndexesAreUnchanged()
    {
        foreach (['2', '10', 'abc-1', 'studio-b', 'RB-12-abc'] as $live_index) {
            $this->request(['live_transmitions_id' => 11, 'live_index' => $live_index]);
            $live = isLive();
            $this->assertSame($live_index, $live['live_index']);
            $this->assertSame('openkey-' . $live_index, $live['key']);
            $html = self::renderPage();
            $this->assertStringContainsString("var webSocketLiveKey = '" . json_encode($live) . "';", $html);
            $this->assertSame($live, $this->webSocketLiveKey($html));
            $this->assertSame('openkey-' . $live_index, LiveTransmition::keyNameFix('openkey'));
            // the index inside the key is used when the request has none
            $this->request([]);
            $this->assertSame($live_index, setLiveKey('openkey-' . $live_index, 0)['live_index']);
        }
        $this->request(['live_index' => '3', 'playlists_id_live' => '12']);
        $this->assertSame('openkey-3_12', LiveTransmition::keyNameFix('openkey'));
        $this->assertSame('openkey-1_12', LiveTransmition::keyNameFix('openkey-1'));
        $this->assertSame('openkey-1_4', LiveTransmition::keyNameFix('openkey-1_4'));
        $this->request(['live_index' => 'false']);
        $this->assertSame('openkey', LiveTransmition::keyNameFix('openkey'));
        $this->request([]);
        $this->assertSame('openkey', LiveTransmition::keyNameFix('openkey'));
    }

    /** videoEmbeded.php and videoEmbededV2.php give this key to onlineLabel.php as $streamName. */
    public function testEmbedStreamNameKeepsOnlyKeyCharacters()
    {
        $this->request(['live_index' => "2'\"<b>", 'playlists_id_live' => "12'\"<b>"]);
        $this->assertSame('openkey-2b_12', LiveTransmition::keyNameFix('openkey'));
        $this->request(['live_index' => "'\"", 'playlists_id_live' => "'\""]);
        $this->assertSame('openkey', LiveTransmition::keyNameFix('openkey'));
        foreach (['videoEmbeded.php', 'videoEmbededV2.php'] as $file) {
            $source = file_get_contents($GLOBALS['global']['systemRootPath'] . 'plugin/Live/view/' . $file);
            $this->assertStringContainsString("\$uuid = LiveTransmition::keyNameFix(\$livet['key']);", $source, $file);
        }
    }

    /** Pages that copy the request value themselves, outside setLiveKey(). */
    public function testPagesThatCopyTheRequestedLiveIndexCleanIt()
    {
        $root = $GLOBALS['global']['systemRootPath'];
        $panel = file_get_contents($root . 'plugin/Live/index.php');
        $this->assertStringContainsString("\$getLiveKey['live_index'] = LiveStreamTitle::normalizeIndex(@\$_REQUEST['live_index']);", $panel);
        $mobile = file_get_contents($root . 'plugin/MobileYPT/index.php');
        $this->assertStringContainsString("class=\"' . htmlspecialchars(\$iframeClass, ENT_QUOTES, 'UTF-8') . '\"", $mobile);
        // setLiveKey() and keyNameFix() use the helper, so the class file that defines keyNameFix() must load it
        $this->assertStringContainsString("/LiveStreamTitle.php';", file_get_contents($root . 'plugin/Live/Objects/LiveTransmition.php'));
    }

    public function testSocketInspectorIsOnlyRenderedForAdmins()
    {
        foreach ([false, true] as $admin) {
            $this->viewer(self::MEMBER, $admin);
            $this->request(['u' => 'owner']);
            $page = self::renderPage();
            self::assertSame($admin, str_contains($page, 'id="socketInfoPanel"'));
            self::assertSame($admin, str_contains($page, 'fixture-command'));
            self::assertStringContainsString('var webSocketTypes', $page);
        }
    }

    public function testLiveLinkPagesKeepTodayValue()
    {
        // plugin/LiveLinks/view/Live.php sets $isLive and $isLiveLink and no key
        Fixture::$liveLink = 30;
        $this->livePage();
        $plain = ['key' => false, 'live_servers_id' => false, 'live_index' => false, 'live_schedule' => false, 'users_id' => false, 'liveLink' => 30];
        $this->assertSame($plain, isLive());
        // /liveLink/30?live_schedule=20 (QSA): a refused viewer keeps the LiveLink page and gets no key
        $this->request(['live_schedule' => 20]);
        $this->livePage();
        $live = isLive();
        $this->assertSame(30, $live['liveLink']);
        $this->assertFalse($live['key']);
        // dynamic LiveLink: ogSite() prints the site tags (a stored one reads LiveLinksTable, not the live)
        $GLOBALS['isDynamicLiveLink'] = true;
        $this->assertNoKey(self::renderPage(), 'groupschedule');
        // a member gets today's value
        $this->viewer(self::MEMBER);
        $this->request(['live_schedule' => 20]);
        $today = self::todayLive();
        $this->request(['live_schedule' => 20]);
        $this->livePage();
        $this->assertSame($today, isLive());
    }

    public function testGroupDecisionIsReadOncePerRequest()
    {
        foreach ([0, self::MEMBER] as $viewer) {
            $this->viewer($viewer);
            $this->request(['u' => 'owner']);
            Fixture::$groupChecks = 0;
            for ($i = 0; $i < 5; $i++) {
                isLive();
                Live::canSeeRequestedLive();
            }
            $this->assertSame(1, Fixture::$groupChecks);
        }
        // a different viewer in the same process is decided again
        $this->viewer(self::NON_MEMBER);
        $this->request(['u' => 'owner']);
        Fixture::$groupChecks = 0;
        isLive();
        $this->assertSame(1, Fixture::$groupChecks);
        $this->assertFalse(isLive());
    }

    public function testRequestedLivesNeverReadOrWriteFullPageCache()
    {
        foreach ([0, self::NON_MEMBER, self::MEMBER] as $viewer) {
            foreach (self::GROUP_REQUESTS as [$request, $key]) {
                $this->viewer($viewer);
                $this->request($request);
                $cache = new Cache();
                // getStart() runs before the page head. A cache hit would print old HTML and exit,
                // including a source rendered before this fix or before the viewer's groups changed.
                $this->assertTrue($cache->getStart());
                self::capture(function () use ($cache) { $cache->getEnd(); });
                $this->assertSame(0, Fixture::$pageCacheWrites);
            }
        }
    }

    public function testGroupDecisionFollowsUserSwitchWithinOneRequest()
    {
        foreach (self::GROUP_REQUESTS as [$request, $key]) {
            $this->request($request);
            Fixture::$usersId = self::MEMBER;
            $this->assertSame($key, isLive()['cleanKey']);
            $checks = Fixture::$groupChecks;
            // API credentials can change the user after an earlier caller resolved this live.
            // Keep all request globals and the permission cache intact during the switch.
            Fixture::$usersId = self::NON_MEMBER;
            $this->assertFalse(isLive()['key']);
            $this->assertSame($checks + 1, Fixture::$groupChecks);
            $this->assertNoKey(self::renderPage(), $key);
            Fixture::$usersId = self::MEMBER;
            $this->assertSame($key, isLive()['cleanKey']);
            $this->assertSame($checks + 1, Fixture::$groupChecks);
        }
    }

    public function testCacheSkipsLiveSelectorsBeforeLiveClassesLoad()
    {
        foreach (self::GROUP_REQUESTS as [$request, $key]) {
            $this->request($request);
            $cache = new BeforeLive\Cache();
            $this->assertTrue($cache->getStart());
            $this->assertTrue($cache->getEnd());
        }
    }

    public function testOrdinaryPagesStillReadFullPageCache()
    {
        $this->request([]);
        $this->expectException(CachedLivePageRead::class);
        (new Cache())->getStart();
    }

    public function testGroupScheduleHidesSourceFromVisitorsAndNonMembers()
    {
        $this->assertNoSource('groupschedule', $this->openGraphSchedule(20));
        $this->viewer(self::NON_MEMBER);
        $this->assertNoSource('groupschedule', $this->openGraphSchedule(20));
    }

    public function testGroupScheduleKeepsSourceForMemberOwnerAndAdmin()
    {
        $this->viewer(self::MEMBER);
        $this->assertHasSource('groupschedule', $this->openGraphSchedule(20));
        $this->viewer(self::OWNER);
        $this->assertHasSource('groupschedule', $this->openGraphSchedule(20));
        $this->viewer(self::ADMIN, true);
        $this->assertHasSource('groupschedule', $this->openGraphSchedule(20));
    }

    public function testScheduleWithoutGroupsKeepsSourceForVisitors()
    {
        $this->assertHasSource('openschedule', $this->openGraphSchedule(21));
    }

    public function testSecureVideosDirectoryKeepsSourcesOutOfSocialTags()
    {
        Fixture::$enabledPlugins = ['SecureVideosDirectory'];
        $this->request(['live_transmitions_id' => 11]);
        foreach ([self::capture(function () { ogSite(); }), $this->openGraphSchedule(21)] as $html) {
            $this->assertStringNotContainsString('live.example.test', $html);
            $this->assertStringNotContainsString('twitter:player:stream', $html);
        }
    }

    public function testKeyFormsResolveTheSameGroupObject()
    {
        foreach (['groupkey', 'groupkey-index', 'groupkey-index_12', 'groupschedule', 'groupschedule-index_12'] as $key) {
            $schedule = strpos($key, 'groupschedule') === 0;
            $pageObject = $schedule ? new Live_schedule(20) : new LiveTransmition(10);
            foreach ([0, self::NON_MEMBER, self::MEMBER, self::OWNER, self::ADMIN] as $viewer) {
                $this->viewer($viewer, $viewer === self::ADMIN);
                $resolved = Live::getLiveTransmitionObjectFromKey($key);
                $this->assertEquals($pageObject, $resolved);
                $this->assertSame($pageObject->userCanSeeTransmition(), Live::canSeeLiveFromLiveKey($key));
            }
        }
        $this->assertFalse(Live::canSeeLiveFromLiveKey('missingkey-index_12'));
    }

    public function testListingRuleIgnoresTheRequestedSchedule()
    {
        $this->request(['live_schedule' => 20]);
        Fixture::$expiredSchedules = [20];
        $this->viewer(self::ADMIN, true);
        $this->assertFalse(Live::canSeeLiveFromLiveKey('groupschedule'));
        // the requested schedule keeps the pages' decision
        $this->viewer(self::MEMBER);
        $this->assertTrue(Live::canSeeRequestedLive());
        $this->viewer(0);
        $this->assertFalse(Live::canSeeRequestedLive());
    }
}
