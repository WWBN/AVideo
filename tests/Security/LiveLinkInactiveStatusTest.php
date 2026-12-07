<?php

namespace Tests\LiveLinkInactiveStatus;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-p56h-94w3-cfxf: a stored LiveLink its owner set to inactive (status other than 'a') is left out of every
 * listing, but plugin/LiveLinks/view/Live.php, view/liveVideo.php (also liveLinkEmbed/<id>), getOpenGraphLiveLink()
 * and getLiveVideosObject() still played it / printed its source URL for anyone with the id.
 * Runs the real LiveLinks::userCanWatch()/userCanViewStatus(), the real objects/functionsOpenGraph.php,
 * getLiveVideosObject() from objects/functions.php and the viewer checks of both page files against stubs.
 */
class Fixture
{
    public static $usersId = 0;
    public static $isAdmin = false;
    public static $statuses = [];
    public static $types = [];
    public static $groupMembers = [];
    public static $apiSecret = false;
    public static $modeLiveLinkCalls = [];
    public static $missingLinks = [];
}
class PageStopped extends \RuntimeException
{
}
function forbiddenPage($message = '') { throw new PageStopped('forbidden: ' . $message); }
function stopPage($message = '') { throw new PageStopped('die: ' . $message); }
class LiveLinksTable
{
    const TYPE_PUBLIC = 'public';
    const TYPE_UNLISTED = 'unlisted';
    const TYPE_LOGGED_ONLY = 'logged_only';
    const STATUS_ACTIVE = 'a';
    const STATUS_INACTIVE = 'i';
    const OWNER = 3;
    private $id;
    public function __construct($id) { $this->id = intval($id); }
    public function getId() { return $this->id; }
    public function getStatus() { return array_key_exists($this->id, Fixture::$statuses) ? Fixture::$statuses[$this->id] : self::STATUS_ACTIVE; }
    public function getType() { return Fixture::$types[$this->id] ?? self::TYPE_PUBLIC; }
    public function getUsers_id() { return in_array($this->id, Fixture::$missingLinks, true) ? null : self::OWNER; }
    public function getTitle() { return "Live {$this->id}"; }
    public function getLink() { return LiveLinkInactiveStatusTest::sourceURL($this->id); }
    public function getDescription() { return "Description {$this->id}"; }
    public function getStart_date() { return date('Y-m-d H:i:s', time() - 60); }
    public function getEnd_date() { return date('Y-m-d H:i:s', time() + 3600); }
    public static function getUserGorupsIds($id) { return isset(Fixture::$groupMembers[$id]) ? [11] : []; }
    public static function userGroupsMatch($id, $users_id) { return in_array($users_id, Fixture::$groupMembers[$id], true); }
}
class User
{
    private $id;
    public function __construct($id) { $this->id = $id; }
    public static function getId() { return Fixture::$usersId; }
    public static function isLogged() { return !empty(Fixture::$usersId); }
    public static function isAdmin() { return Fixture::$isAdmin; }
    public function getUser() { return "user{$this->id}"; }
    public function getName() { return "Name {$this->id}"; }
    public function getEmail() { return ''; }
    public function getIsAdmin() { return 0; }
    public function getPhotoURL() { return "https://site.example.test/photo{$this->id}.png"; }
    public function getCanStream() { return 1; }
    public function getCanUpload() { return 1; }
    public function getChannelName() { return "channel{$this->id}"; }
    public function getEmailVerified() { return 1; }
    public function getNameIdentificationBd() { return "Name {$this->id}"; }
    public function getChannelLink() { return "https://site.example.test/channel/channel{$this->id}"; }
    public function getPhoto() { return "photo{$this->id}.png"; }
}
class API
{
    public static function isAPISecretValid() { return Fixture::$apiSecret; }
}
class AVideoPlugin
{
    public static function isEnabledByName($name) { return false; }
    // PayPerView redirects non-members of a group-restricted link to its checkout here, before the page continues.
    public static function getModeLiveLink($id) { Fixture::$modeLiveLinkCalls[] = $id; }
    public static function loadPlugin($name) {}
}
class Category
{
    public function __construct($id) {}
    public function getIconClass() { return 'fas fa-folder'; }
    public function getName() { return 'Category'; }
    public function getClean_name() { return 'category'; }
    public function getDescription() { return ''; }
}
class Live
{
    public static function getM3U8File($key) { return "https://live.example.test/hls/{$key}/index.m3u8"; }
}
class LiveTransmition
{
    public static function getFromKey($key) { return ['description' => ''];  }
}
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
function getSEODescription($text) { return $text; }
function getSEOTitle($text) { return $text; }
function html2plainText($text) { return $text; }
function getURL($url) { return 'https://site.example.test/' . $url; }
function cleanURLName($name) { return strtolower(str_replace(' ', '-', $name)); }
function addQueryStringParameter($url, $name, $value) { return $url . (strpos($url, '?') === false ? '?' : '&') . "{$name}={$value}"; }
function convertFromDefaultTimezoneTimeToMyTimezone($date) { return $date; }
function isValidURL($url) { return filter_var($url, FILTER_VALIDATE_URL) !== false; }

class LiveLinkInactiveStatusTest extends TestCase
{
    const INACTIVE = 4;
    const ACTIVE = 5;
    const NON_OWNER = 7;
    const GROUP_MEMBER = 8;

    private static $loaded = false;
    private static $livePageBlock = '';
    private static $liveVideoBlock = '';
    private $savedGlobals = [];

    public static function sourceURL($id)
    {
        return "https://media.example.test/{$id}/index.m3u8";
    }

    private static function extract($source, $signature)
    {
        $start = strpos($source, $signature);
        if ($start === false) {
            throw new \RuntimeException("{$signature} not found");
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
    }

    private static function between($source, $from, $to)
    {
        $start = strpos($source, $from);
        $end = $start === false ? false : strpos($source, $to, $start);
        if ($start === false || $end === false) {
            throw new \RuntimeException("block {$from} .. {$to} not found");
        }
        return substr($source, $start, $end - $start);
    }

    protected function setUp(): void
    {
        Fixture::$usersId = 0;
        Fixture::$isAdmin = false;
        Fixture::$statuses = [self::INACTIVE => LiveLinksTable::STATUS_INACTIVE];
        Fixture::$types = [];
        Fixture::$groupMembers = [];
        Fixture::$apiSecret = false;
        Fixture::$modeLiveLinkCalls = [];
        Fixture::$missingLinks = [];
        foreach (['config', 'advancedCustom', 'isDynamicLiveLink'] as $name) {
            $this->savedGlobals[$name] = array_key_exists($name, $GLOBALS) ? $GLOBALS[$name] : null;
        }
        $GLOBALS['config'] = new class { public function getLogo() { return 'logo.png'; } };
        $GLOBALS['advancedCustom'] = (object) ['twitter_player' => true];
        if (!self::$loaded) {
            $repo = dirname(__DIR__, 2);
            $liveLinks = file_get_contents($repo . '/plugin/LiveLinks/LiveLinks.php');
            $methods = self::extract($liveLinks, 'static function userCanWatch($users_id, $livelinks_id)');
            // Before the fix there is no userCanViewStatus(): the page checks below then fail instead of erroring out.
            $methods .= strpos($liveLinks, 'static function userCanViewStatus(') !== false
                ? self::extract($liveLinks, 'static function userCanViewStatus($users_id, $livelinks_id)')
                : ' static function userCanViewStatus($users_id, $livelinks_id) { return !empty($livelinks_id); }';
            eval('namespace ' . __NAMESPACE__ . '; class LiveLinks { ' . $methods . '
                public static function getLinkToLiveFromId($id, $embed = false) { return "https://site.example.test/" . ($embed ? "liveLinkEmbed" : "liveLink") . "/{$id}/Live"; }
                public static function getImageDafaultOrDynamic($id) { return "https://site.example.test/poster{$id}.jpg"; }
                public static function getImage($id) { return "https://site.example.test/poster{$id}.jpg"; }
                public static function getSourceLink($id) { return (new LiveLinksTable($id))->getLink(); }
                public static function decodeDinamicVideoLink() { return ["id" => -1, "users_id" => 3, "title" => "Dynamic", "link" => "https://media.example.test/dynamic.m3u8", "description" => ""]; }
            }');

            eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents($repo . '/objects/functionsOpenGraph.php'));
            $functions = file_get_contents($repo . '/objects/functions.php');
            eval('namespace ' . __NAMESPACE__ . '; ' . self::extract($functions, 'function getLiveVideosObject($application)'));

            // Viewer checks of the two page files, up to (not including) their first output of the link.
            $livePage = file_get_contents($repo . '/plugin/LiveLinks/view/Live.php');
            self::$livePageBlock = str_replace('die(', '\\' . __NAMESPACE__ . '\\stopPage(',
                self::between($livePage, "\$_GET['link'] = intval(\$_GET['link']);", '$liveLinkCanBeShared = '));
            $liveVideo = file_get_contents($repo . '/plugin/LiveLinks/view/liveVideo.php');
            self::$liveVideoBlock = self::between($liveVideo, "AVideoPlugin::loadPlugin('LiveLinks');", '$posterURL = ');
            self::$loaded = true;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
        $_GET = [];
        $_REQUEST = [];
    }

    private function asViewer($usersId, $isAdmin = false)
    {
        Fixture::$usersId = $usersId;
        Fixture::$isAdmin = $isAdmin;
    }

    /** Every viewer as [label, users_id, isAdmin]. */
    private function viewers()
    {
        return [
            ['anonymous', 0, false],
            ['logged non-owner', self::NON_OWNER, false],
            ['group member', self::GROUP_MEMBER, false],
            ['owner', LiveLinksTable::OWNER, false],
            ['admin', 1, true],
        ];
    }

    private function openGraph($id)
    {
        ob_start();
        try {
            $html = getOpenGraphLiveLink($id);
        } finally {
            $html = ob_get_clean() . $html;
        }
        $this->assertStringContainsString('content="Live ' . $id . '"', $html);
        return $html;
    }

    private function listM3U8($id)
    {
        $row = getLiveVideosObject([
            'liveLinks_id' => $id,
            'users_id' => LiveLinksTable::OWNER,
            'categories_id' => 1,
            'title' => "Live {$id}",
            'href' => "https://site.example.test/liveLink/{$id}/Live",
            'link' => "https://site.example.test/liveLink/{$id}/Live",
            'poster' => '',
            'imgGif' => '',
            'className' => '',
            'key' => '',
            'live_servers_id' => 0,
        ]);
        return $row['videos']['m3u8']['url'];
    }

    /** Runs Live.php's link selection and viewer checks; returns the stop reason or '' when the page continues. */
    private function livePage($link)
    {
        $_GET = ['link' => $link];
        $_REQUEST = $_GET;
        try {
            eval('namespace ' . __NAMESPACE__ . '; ' . self::$livePageBlock);
        } catch (PageStopped $stopped) {
            return $stopped->getMessage();
        }
        return '';
    }

    /** Runs liveVideo.php's viewer checks; returns the stop reason or '' when the player is rendered. */
    private function liveVideo($id)
    {
        $t = ['id' => $id, 'link' => 'https://media.example.test/dynamic.m3u8'];
        try {
            eval('namespace ' . __NAMESPACE__ . '; ' . self::$liveVideoBlock);
        } catch (PageStopped $stopped) {
            return $stopped->getMessage();
        }
        $this->assertSame($id > 0 ? self::sourceURL($id) : $t['link'], $liveLink);
        return '';
    }

    public function testInactiveLinkCanBeWatchedOnlyByOwnerAndAdmin()
    {
        Fixture::$groupMembers[self::INACTIVE] = [self::GROUP_MEMBER];
        foreach ($this->viewers() as [$label, $usersId, $isAdmin]) {
            $this->asViewer($usersId, $isAdmin);
            $allowed = in_array($label, ['owner', 'admin'], true);
            $this->assertSame($allowed, LiveLinks::userCanWatch(User::getId(), self::INACTIVE), $label);
            $this->assertSame($allowed, LiveLinks::userCanViewStatus(User::getId(), self::INACTIVE), $label);
        }
        // without user groups too
        Fixture::$groupMembers = [];
        $this->asViewer(0);
        $this->assertFalse(LiveLinks::userCanWatch(0, self::INACTIVE));
        $this->asViewer(self::NON_OWNER);
        $this->assertFalse(LiveLinks::userCanWatch(self::NON_OWNER, self::INACTIVE));
    }

    public function testAnyStatusOtherThanActiveIsInactive()
    {
        foreach ([null, '', 'x'] as $status) {
            Fixture::$statuses[self::INACTIVE] = $status;
            $this->asViewer(0);
            $this->assertFalse(LiveLinks::userCanWatch(0, self::INACTIVE));
            $this->assertFalse(LiveLinks::userCanViewStatus(0, self::INACTIVE));
            $this->asViewer(LiveLinksTable::OWNER);
            $this->assertTrue(LiveLinks::userCanWatch(LiveLinksTable::OWNER, self::INACTIVE));
        }
    }

    public function testActiveLinkRulesAreUnchanged()
    {
        // public: everybody
        foreach ($this->viewers() as [$label, $usersId, $isAdmin]) {
            $this->asViewer($usersId, $isAdmin);
            $this->assertTrue(LiveLinks::userCanWatch(User::getId(), self::ACTIVE), $label);
            $this->assertTrue(LiveLinks::userCanViewStatus(User::getId(), self::ACTIVE), $label);
        }
        // user groups: members, owner and admin watch; the status check alone lets everyone through
        Fixture::$groupMembers[self::ACTIVE] = [self::GROUP_MEMBER];
        foreach ($this->viewers() as [$label, $usersId, $isAdmin]) {
            $this->asViewer($usersId, $isAdmin);
            $this->assertSame(!in_array($label, ['anonymous', 'logged non-owner'], true), LiveLinks::userCanWatch(User::getId(), self::ACTIVE), $label);
            $this->assertTrue(LiveLinks::userCanViewStatus(User::getId(), self::ACTIVE), $label);
        }
        $this->assertFalse(LiveLinks::userCanWatch(0, 0));
        $this->assertFalse(LiveLinks::userCanViewStatus(0, 0));
    }

    public function testOpenGraphHidesTheSourceOfAnInactiveLink()
    {
        $this->assertStringNotContainsString('media.example.test', $this->openGraph(self::INACTIVE));
        $this->asViewer(self::NON_OWNER);
        $this->assertStringNotContainsString('media.example.test', $this->openGraph(self::INACTIVE));
        $this->asViewer(LiveLinksTable::OWNER);
        $this->assertStringContainsString('content="' . self::sourceURL(self::INACTIVE) . '"', $this->openGraph(self::INACTIVE));
        $this->asViewer(1, true);
        $this->assertStringContainsString('content="' . self::sourceURL(self::INACTIVE) . '"', $this->openGraph(self::INACTIVE));
        // active public link: unchanged for visitors
        $this->asViewer(0);
        $this->assertStringContainsString('content="' . self::sourceURL(self::ACTIVE) . '"', $this->openGraph(self::ACTIVE));
    }

    public function testListRowsHideTheSourceOfAnInactiveLink()
    {
        $this->assertSame('', $this->listM3U8(self::INACTIVE));
        $this->asViewer(self::NON_OWNER);
        $this->assertSame('', $this->listM3U8(self::INACTIVE));
        $this->asViewer(LiveLinksTable::OWNER);
        $this->assertSame(self::sourceURL(self::INACTIVE), $this->listM3U8(self::INACTIVE));
        // a valid API secret keeps the sources, as before
        $this->asViewer(0);
        Fixture::$apiSecret = true;
        $this->assertSame(self::sourceURL(self::INACTIVE), $this->listM3U8(self::INACTIVE));
        Fixture::$apiSecret = false;
        $this->assertSame(self::sourceURL(self::ACTIVE), $this->listM3U8(self::ACTIVE));
    }

    public function testLivePageRefusesAnInactiveLinkBeforeTheCountdownAndThePlayer()
    {
        foreach ($this->viewers() as [$label, $usersId, $isAdmin]) {
            $this->asViewer($usersId, $isAdmin);
            $allowed = in_array($label, ['owner', 'admin'], true);
            Fixture::$modeLiveLinkCalls = [];
            $this->assertSame($allowed ? '' : 'forbidden: Live is private', $this->livePage((string) self::INACTIVE), $label);
            // refused before the plugins' getModeLiveLink() (PayPerView checkout redirect)
            $this->assertSame($allowed ? [self::INACTIVE] : [], Fixture::$modeLiveLinkCalls, $label);
            // active links, including group-restricted ones, still reach the countdown/player code as before
            Fixture::$groupMembers[self::ACTIVE] = [self::GROUP_MEMBER];
            $this->assertSame('', $this->livePage((string) self::ACTIVE), $label);
        }
        // an id without a stored link keeps its previous answer
        $this->asViewer(0);
        Fixture::$missingLinks = [self::INACTIVE];
        $this->assertSame('die: Link not found', $this->livePage((string) self::INACTIVE));
        // the refusal sits before the plugins' hook and any output of the title or source
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/Live.php');
        $check = strpos($source, 'LiveLinks::userCanViewStatus(');
        $this->assertNotFalse($check);
        $this->assertLessThan(strpos($source, 'AVideoPlugin::getModeLiveLink('), $check);
        $this->assertLessThan(strpos($source, 'countDownPage('), $check);
        $this->assertLessThan(strpos($source, "include \$global['systemRootPath'] . 'view/videoEmbeded.php';"), $check);
        $this->assertLessThan(strpos($source, '$_page = new Page('), $check);
        $this->assertLessThan(strpos($source, 'require "{$global[\'systemRootPath\']}plugin/LiveLinks/view/liveVideo.php";'), $check);
    }

    public function testLivePageKeepsDynamicLinks()
    {
        $GLOBALS['isDynamicLiveLink'] = null;
        Fixture::$statuses[0] = LiveLinksTable::STATUS_INACTIVE;
        $this->assertSame('', $this->livePage(''));
    }

    public function testLiveVideoRefusesAnInactiveLink()
    {
        foreach ($this->viewers() as [$label, $usersId, $isAdmin]) {
            $this->asViewer($usersId, $isAdmin);
            $expected = in_array($label, ['owner', 'admin'], true) ? '' : 'forbidden: Live is private';
            $this->assertSame($expected, $this->liveVideo(self::INACTIVE), $label);
            $this->assertSame('', $this->liveVideo(self::ACTIVE), $label);
        }
        // dynamic link (play.php?url= / liveLink/0/?hash=): no stored row, unchanged
        $this->asViewer(0);
        $this->assertSame('', $this->liveVideo(-1));
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/liveVideo.php');
        $this->assertLessThan(strpos($source, '<source src='), strpos($source, 'LiveLinks::userCanWatch('));
    }
}
