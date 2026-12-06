<?php

namespace Tests\LiveLinkOpenGraphSource;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-6hxx-4j22-qqqm: getOpenGraphLiveLink() printed a LiveLink's stored source URL as og:video /
 * twitter:player:stream in the <head>, before plugin/LiveLinks/view/liveVideo.php checked the viewer.
 * Runs the real objects/functionsOpenGraph.php (getOpenGraphLiveLink() + generateMetaTags()) against stubs.
 */
class Fixture
{
    public static $usersId = 0;
    public static $isAdmin = false;
    public static $types = [];
    public static $groupMembers = [];
    public static $enabledPlugins = [];
}
class LiveLinksTable
{
    const TYPE_PUBLIC = 'public';
    const TYPE_UNLISTED = 'unlisted';
    const TYPE_LOGGED_ONLY = 'logged_only';
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getTitle() { return "Live {$this->id}"; }
    public function getLink() { return LiveLinkOpenGraphSourceTest::sourceURL($this->id); }
    public function getType() { return Fixture::$types[$this->id] ?? self::TYPE_PUBLIC; }
    public function getUsers_id() { return 3; }
}
class LiveLinks
{
    /** Same decision order as the real LiveLinks::userCanWatch(): admin, owner, no groups, group member. */
    public static function userCanWatch($users_id, $id)
    {
        if (Fixture::$isAdmin) {
            return true;
        }
        if ($users_id == 3) {
            return true;
        }
        if (!isset(Fixture::$groupMembers[$id])) {
            return true;
        }
        if (empty($users_id)) {
            return false;
        }
        return in_array($users_id, Fixture::$groupMembers[$id], true);
    }
    public static function getLinkToLiveFromId($id, $embed = false) { return 'https://site.example.test/' . ($embed ? 'liveLinkEmbed' : 'liveLink') . "/{$id}/Live"; }
    public static function getImageDafaultOrDynamic($id) { return "https://site.example.test/poster{$id}.jpg"; }
}
class User
{
    public static function getId() { return Fixture::$usersId; }
    public static function isLogged() { return !empty(Fixture::$usersId); }
    public static function isAdmin() { return Fixture::$isAdmin; }
}
class AVideoPlugin
{
    public static function isEnabledByName($name) { return in_array($name, Fixture::$enabledPlugins, true); }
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

class LiveLinkOpenGraphSourceTest extends TestCase
{
    private static $loaded = false;
    private $savedGlobals = [];

    public static function sourceURL($id)
    {
        return "https://media.example.test/{$id}/index.m3u8";
    }

    protected function setUp(): void
    {
        Fixture::$usersId = 0;
        Fixture::$isAdmin = false;
        Fixture::$types = [];
        Fixture::$groupMembers = [];
        Fixture::$enabledPlugins = [];
        foreach (['config', 'advancedCustom'] as $name) {
            $this->savedGlobals[$name] = array_key_exists($name, $GLOBALS) ? $GLOBALS[$name] : null;
        }
        $GLOBALS['config'] = new class { public function getLogo() { return 'logo.png'; } };
        $GLOBALS['advancedCustom'] = (object) ['twitter_player' => true];
        if (!self::$loaded) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functionsOpenGraph.php');
            $this->assertNotFalse($source);
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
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
    }

    private function openGraph($id)
    {
        ob_start();
        try {
            $html = getOpenGraphLiveLink($id);
        } finally {
            $html = ob_get_clean() . $html;
        }
        // ordinary metadata is always present
        $this->assertStringContainsString('content="Live ' . $id . '"', $html);
        $this->assertStringContainsString("https://site.example.test/liveLink/{$id}/Live", $html);
        $this->assertStringContainsString("https://site.example.test/liveLinkEmbed/{$id}/Live", $html);
        $this->assertStringContainsString("https://site.example.test/poster{$id}.jpg", $html);
        return $html;
    }

    private function assertHasSource($id, $html)
    {
        $this->assertStringContainsString('<meta property="og:video"            content="' . self::sourceURL($id) . '" />', $html);
        $this->assertStringContainsString('<meta name="twitter:player:stream" content="' . self::sourceURL($id) . '" />', $html);
    }

    private function assertNoSource($id, $html)
    {
        $this->assertStringNotContainsString('media.example.test', $html);
        // falls back to the page URL, as for any page without a shareable source
        $this->assertStringContainsString('<meta property="og:video"            content="https://site.example.test/liveLink/' . $id . '/Live" />', $html);
    }

    public function testGroupRestrictedLinkHidesSourceFromVisitors()
    {
        Fixture::$groupMembers[4] = [8];
        $this->assertNoSource(4, $this->openGraph(4));
    }

    public function testGroupRestrictedLinkHidesSourceFromLoggedNonMembers()
    {
        Fixture::$usersId = 7;
        Fixture::$groupMembers[4] = [8];
        $this->assertNoSource(4, $this->openGraph(4));
    }

    public function testGroupRestrictedLinkKeepsSourceForMembers()
    {
        Fixture::$usersId = 8;
        Fixture::$groupMembers[4] = [8];
        $this->assertHasSource(4, $this->openGraph(4));
    }

    public function testGroupRestrictedLinkKeepsSourceForOwnerAndAdmin()
    {
        Fixture::$groupMembers[4] = [8];
        Fixture::$usersId = 3;
        $this->assertHasSource(4, $this->openGraph(4));
        Fixture::$usersId = 1;
        Fixture::$isAdmin = true;
        $this->assertHasSource(4, $this->openGraph(4));
    }

    public function testLoggedOnlyLinkHidesSourceFromVisitors()
    {
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $this->assertNoSource(5, $this->openGraph(5));
    }

    public function testLoggedOnlyLinkKeepsSourceForLoggedUsers()
    {
        Fixture::$usersId = 7;
        Fixture::$types[5] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $this->assertHasSource(5, $this->openGraph(5));
    }

    public function testPublicLinkKeepsSourceForVisitors()
    {
        Fixture::$types[6] = LiveLinksTable::TYPE_PUBLIC;
        $this->assertHasSource(6, $this->openGraph(6));
        Fixture::$types[6] = LiveLinksTable::TYPE_UNLISTED;
        $this->assertHasSource(6, $this->openGraph(6));
    }

    public function testSecureVideosDirectoryStillOmitsTheSource()
    {
        Fixture::$enabledPlugins = ['SecureVideosDirectory'];
        $html = $this->openGraph(6);
        $this->assertStringNotContainsString('media.example.test', $html);
    }
}
