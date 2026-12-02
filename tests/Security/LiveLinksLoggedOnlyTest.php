<?php

namespace Tests\LiveLinksLoggedOnly;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-jxh2-j9xc-6w68: a "Logged Users Only" LiveLink was played for visitors by the
 * latestOrLive widget and by any other includer of plugin/LiveLinks/view/liveVideo.php.
 */
class Fixture
{
    public static $logged = false;
    public static $rows = [];
    public static $types = [];
    public static $blockedByGroup = [];
}
class AVideoPlugin
{
    public static function loadPlugin($name) {}
    public static function isEnabledByName($name) { return $name === 'LiveLinks'; }
}
class LiveLinks
{
    public static function getAllActive($future = false, $activeOnly = true, $notStarted = false, $users_id = 0, $categories_id = 0) { return Fixture::$rows; }
    public static function getSourceLink($id) { return "https://media.example.test/{$id}/index.m3u8"; }
    public static function userCanWatch($users_id, $id) { return !in_array($id, Fixture::$blockedByGroup); }
    public static function getImage($id) { return "https://example.test/poster{$id}.jpg"; }
    public static function getMediaSession($id) { return null; }
}
class LiveLinksTable
{
    const TYPE_PUBLIC = 'public';
    const TYPE_UNLISTED = 'unlisted';
    const TYPE_LOGGED_ONLY = 'logged_only';
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getEnd_date() { return date('Y-m-d H:i:s', time() + 3600); }
    public function getType() { return Fixture::$types[$this->id] ?? self::TYPE_PUBLIC; }
}
class User
{
    public static function isLogged() { return Fixture::$logged; }
    public static function getId() { return Fixture::$logged ? 7 : 0; }
    public static function getNameIdentificationById($id) { return "user{$id}"; }
}
class Video { public static $iframeAllowAttributes = ''; }
class PlayerSkins
{
    public static function isYoutubeIntegrationEnabled() { return true; }
    public static function getPlaysinline() { return 'playsinline'; }
}
function __($text) { return $text; }
function isValidURL($url) { return filter_var($url, FILTER_VALIDATE_URL) !== false; }
function convertFromDefaultTimezoneTimeToMyTimezone($date) { return $date; }
function isValidM3U8Link($url, ...$options) { return substr($url, -5) === '.m3u8'; }
function parseVideos($url) { return $url; }
function addQueryStringParameter($url, $name, $value) { return $url; }
function getLiveUsersLabelHTML() { return ''; }
function forbiddenPage($message) { throw new \RuntimeException($message); }

class LiveLinksLoggedOnlyTest extends TestCase
{
    protected function setUp(): void
    {
        Fixture::$logged = false;
        Fixture::$rows = [];
        Fixture::$types = [];
        Fixture::$blockedByGroup = [];
    }

    private static function row($id, $type)
    {
        Fixture::$types[$id] = $type;
        return ['id' => $id, 'type' => $type, 'users_id' => 3, 'title' => "Live {$id}", 'link' => "https://media.example.test/{$id}/index.m3u8"];
    }

    /** Runs the LiveLinks fallback of latestOrLive.php and returns the selected LiveLink id (0 = none). */
    private function selectLiveLink()
    {
        $savedPost = $_POST;
        try {
            $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/latestOrLive.php');
            $start = strpos($source, "if (!\$liveFound && AVideoPlugin::isEnabledByName('LiveLinks')) {");
            $end = strpos($source, "if (!\$liveFound) {", $start);
            $this->assertNotFalse($start);
            $this->assertNotFalse($end);
            $liveFound = false;
            $users_id = 3;
            $categories_id = 0;
            $isLiveLink = 0;
            $objectToReturnToParentIframe = new \stdClass();
            eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
            if (!$liveFound) {
                $this->assertSame(0, $isLiveLink);
                $this->assertSame('', $objectToReturnToParentIframe->title ?? '');
            }
            return $isLiveLink;
        } finally {
            $_POST = $savedPost;
        }
    }

    /** Includes the real liveVideo.php template for a stored LiveLink id. */
    private function renderTemplate($id)
    {
        $savedGet = $_GET;
        $savedRequest = $_REQUEST;
        try {
            $_GET = [];
            $_REQUEST = ['embed' => 1];
            $t = ['id' => $id];
            $video = ['id' => 0];
            $config = new class { public function getAutoplay() { return false; } };
            $template = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/liveVideo.php');
            ob_start();
            try {
                eval('namespace ' . __NAMESPACE__ . '; ?>' . $template);
            } finally {
                $html = ob_get_clean();
            }
            return $html;
        } finally {
            $_GET = $savedGet;
            $_REQUEST = $savedRequest;
        }
    }

    public function testWidgetSkipsLoggedOnlyLinkForVisitors()
    {
        Fixture::$rows = [self::row(1, LiveLinksTable::TYPE_LOGGED_ONLY)];
        $this->assertSame(0, $this->selectLiveLink());
    }

    public function testWidgetFallsBackToTheNextLinkTheVisitorMayWatch()
    {
        Fixture::$rows = [self::row(1, LiveLinksTable::TYPE_LOGGED_ONLY), self::row(2, LiveLinksTable::TYPE_PUBLIC)];
        $this->assertSame(2, $this->selectLiveLink());
    }

    public function testWidgetSkipsGroupRestrictedLink()
    {
        Fixture::$rows = [self::row(1, LiveLinksTable::TYPE_PUBLIC), self::row(2, LiveLinksTable::TYPE_PUBLIC)];
        Fixture::$blockedByGroup = [1];
        $this->assertSame(2, $this->selectLiveLink());
    }

    public function testWidgetKeepsLoggedOnlyLinkForLoggedUsers()
    {
        Fixture::$logged = true;
        Fixture::$rows = [self::row(1, LiveLinksTable::TYPE_LOGGED_ONLY), self::row(2, LiveLinksTable::TYPE_PUBLIC)];
        $this->assertSame(1, $this->selectLiveLink());
    }

    public function testWidgetKeepsPublicLinkForVisitors()
    {
        Fixture::$rows = [self::row(5, LiveLinksTable::TYPE_PUBLIC)];
        $this->assertSame(5, $this->selectLiveLink());
    }

    public function testTemplateRefusesLoggedOnlyLinkForVisitors()
    {
        Fixture::$types[9] = LiveLinksTable::TYPE_LOGGED_ONLY;
        try {
            $html = $this->renderTemplate(9);
            $this->fail('The template rendered a logged-only link for a visitor: ' . $html);
        } catch (\RuntimeException $e) {
            $this->assertSame('Link for logged only', $e->getMessage());
        }
    }

    public function testTemplateRendersLoggedOnlyLinkForLoggedUsers()
    {
        Fixture::$logged = true;
        Fixture::$types[9] = LiveLinksTable::TYPE_LOGGED_ONLY;
        $this->assertStringContainsString('https://media.example.test/9/index.m3u8', $this->renderTemplate(9));
    }

    public function testTemplateRendersPublicLinkForVisitors()
    {
        Fixture::$types[9] = LiveLinksTable::TYPE_PUBLIC;
        $this->assertStringContainsString('https://media.example.test/9/index.m3u8', $this->renderTemplate(9));
    }
}
