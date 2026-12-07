<?php

namespace Tests\LiveLinkDynamicShare;

use PHPUnit\Framework\TestCase;

/**
 * A dynamic LiveLink page (plugin/LiveLinks/view/Live.php without a numeric ?link=) showed the share
 * button/menu built with LiveLinks::getLinkToLiveFromId(0), so every shared address answered "Link not found".
 * Sharing the page's own URL is not an option either: it carries the encrypted source link.
 * Runs the real link selection, countdown and share blocks of Live.php against stubs.
 */
class Fixture
{
    public static $startDate = '';
    public static $shareEnabled = true;
    public static $sharedLinks = [];
    public static $countDownMessage = null;
}
class CountDownShown extends \RuntimeException
{
}
class LiveLinksTable
{
    const TYPE_PUBLIC = 'public';
    const TYPE_LOGGED_ONLY = 'logged_only';
    private $id;
    public function __construct($id) { $this->id = intval($id); }
    public function getId() { return $this->id; }
    public function getType() { return self::TYPE_PUBLIC; }
    public function getUsers_id() { return 3; }
    public function getTitle() { return "Live {$this->id}"; }
    public function getLink() { return "https://media.example.test/{$this->id}/index.m3u8"; }
    public function getDescription() { return ''; }
    public function getStart_date() { return Fixture::$startDate; }
}
class LiveLinks
{
    public static function decodeDinamicVideoLink()
    {
        return ['id' => -1, 'users_id' => 3, 'title' => 'Dynamic', 'link' => 'https://media.example.test/dynamic.m3u8', 'description' => ''];
    }
    // Same address as the real LiveLinks::getLink(): liveLink/<id>/<title> (liveLinkEmbed/ for embeds).
    public static function getLinkToLiveFromId($id, $embed = false)
    {
        $link = 'https://example.test/' . ($embed ? 'liveLinkEmbed' : 'liveLink') . '/' . $id . '/title';
        Fixture::$sharedLinks[] = $link;
        return $link;
    }
    public static function getImage($id) { return "https://example.test/poster{$id}.jpg"; }
    public static function userCanViewStatus($users_id, $id) { return true; }
}
class User
{
    public static function isLogged() { return false; }
    public static function getId() { return 0; }
    public static function getPhoto($id) { return "https://example.test/user{$id}.jpg"; }
}
class AVideoPlugin
{
    public static function getModeLiveLink($id) {}
    public static function getWatchActionButton($videos_id) { return '<!-- watch actions -->'; }
}
function convertFromDefaultTimezoneTimeToMyTimezone($date) { return $date; }
function isShareEnabled() { return Fixture::$shareEnabled; }
function getShareMenu($title, $permaLink, $URLFriendly, $embedURL, $img, $class = '') { return "<div id=\"shareDiv\" data-link=\"{$permaLink}\" data-embed=\"{$embedURL}\"></div>"; }
function getShareSocialIcons($title, $url) { return "<span class=\"shareIcons\" data-link=\"{$url}\"></span>"; }
function countDownPage($toTime, $message, $image, $bgImage, $title)
{
    Fixture::$countDownMessage = $message;
    throw new CountDownShown(); // the real one ends the request
}
function getSEOTitle($title) { return $title; }
function isHTMLEmpty($html) { return trim(strip_tags((string) $html)) === ''; }
function textToLink($text) { return $text; }
function _ob_get_clean()
{
    $content = ob_get_clean();
    ob_start();
    return $content;
}

class LiveLinkDynamicShareTest extends TestCase
{
    private static $stubRoot = '';
    private $savedGet;
    private $savedRequest;
    private $savedGlobals = [];

    public static function setUpBeforeClass(): void
    {
        // Live.php includes view/include/videoDetails*.php from systemRootPath; give it markers in a temp folder.
        self::$stubRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-livelink-share-' . uniqid() . DIRECTORY_SEPARATOR;
        $include = self::$stubRoot . 'view' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR;
        mkdir($include, 0777, true);
        file_put_contents($include . 'videoDetailsShareButton.php', '<a href="#" id="shareBtn"></a>');
        file_put_contents($include . 'videoDetailsShareScript.php', '<script>/* shareScript */$("#shareBtn").click(function(){$("#shareDiv").slideToggle();});</script>');
        file_put_contents($include . 'videoDetails.php', '<?php foreach ($videoDetails as $part) { echo $part; }');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$stubRoot === '' || strpos(self::$stubRoot, sys_get_temp_dir()) !== 0) {
            return;
        }
        $include = self::$stubRoot . 'view' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR;
        foreach (['videoDetailsShareButton.php', 'videoDetailsShareScript.php', 'videoDetails.php'] as $file) {
            @unlink($include . $file);
        }
        @rmdir($include);
        @rmdir(self::$stubRoot . 'view');
        @rmdir(self::$stubRoot);
    }

    protected function setUp(): void
    {
        Fixture::$startDate = date('Y-m-d H:i:s', time() - 60);
        Fixture::$shareEnabled = true;
        Fixture::$sharedLinks = [];
        Fixture::$countDownMessage = null;
        $this->savedGet = $_GET;
        $this->savedRequest = $_REQUEST;
        foreach (['global', 'advancedCustom', 'isLive', 'isDynamicLiveLink'] as $name) {
            $this->savedGlobals[$name] = array_key_exists($name, $GLOBALS) ? [$GLOBALS[$name]] : null;
        }
        unset($GLOBALS['isDynamicLiveLink']);
        $GLOBALS['global'] = ['systemRootPath' => self::$stubRoot, 'webSiteRootURL' => 'https://example.test/'];
        $GLOBALS['advancedCustom'] = new \stdClass();
    }

    protected function tearDown(): void
    {
        $_GET = $this->savedGet;
        $_REQUEST = $this->savedRequest;
        foreach ($this->savedGlobals as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value[0];
            }
        }
    }

    private static function between($source, $startMarker, $endMarker)
    {
        $start = strpos($source, $startMarker);
        $end = $start === false ? false : strpos($source, $endMarker, $start);
        if ($start === false || $end === false) {
            throw new \RuntimeException("Live.php block not found: {$startMarker}");
        }
        return substr($source, $start, $end - $start);
    }

    /**
     * Runs Live.php from the link selection to the share script, in one scope like the page (file scope).
     * Returns the rendered watch-page details.
     */
    private function renderLivePage(array $get)
    {
        $_GET = $get;
        $_REQUEST = $get;
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/Live.php');
        $selection = self::between($source, "\$_GET['link'] = intval(\$_GET['link']);", "\$user_id = \$t['users_id'];");
        $details = self::between($source, "\$videoDetails['preview'] = _ob_get_clean();", '<div class="col-lg-12 col-sm-12 col-xs-12 extraVideos');
        $code = 'namespace ' . __NAMESPACE__ . '; global $global, $advancedCustom, $isLive, $isDynamicLiveLink; $isLive = 1; '
            . $selection
            . '$img = LiveLinks::getImage($t["id"]); $videoDetails = array("creator" => ""); $videoDetailsPreviousContent = ""; '
            . $details;
        // A dynamic link request has no ?link=, which the page reads as-is (undefined key warning).
        set_error_handler(function ($errno, $errstr) {
            return $errno === E_WARNING && strpos($errstr, 'Undefined array key "link"') !== false;
        });
        $level = ob_get_level();
        ob_start();
        try {
            eval($code);
            return ob_get_clean();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            restore_error_handler();
        }
    }

    public function testDynamicLinkShowsNoShareButtonMenuOrScript()
    {
        $html = $this->renderLivePage(['hash' => 'encrypted']);
        $this->assertTrue($GLOBALS['isDynamicLiveLink']);
        $this->assertStringContainsString('<!-- watch actions -->', $html);
        $this->assertStringNotContainsString('id="shareBtn"', $html);
        $this->assertStringNotContainsString('id="shareDiv"', $html);
        $this->assertStringNotContainsString('shareScript', $html);
        // No liveLink/0/ address is built for a dynamic page.
        $this->assertSame([], Fixture::$sharedLinks);
    }

    public function testStoredLinkKeepsItsShareButtonMenuAndScript()
    {
        $html = $this->renderLivePage(['link' => '6']);
        $this->assertStringContainsString('id="shareBtn"', $html);
        $this->assertStringContainsString('<div id="shareDiv" data-link="https://example.test/liveLink/6/title" data-embed="https://example.test/liveLinkEmbed/6/title"></div>', $html);
        $this->assertStringContainsString('shareScript', $html);
    }

    public function testStoredLinkStillHonorsDisabledSharing()
    {
        Fixture::$shareEnabled = false;
        $html = $this->renderLivePage(['link' => '6']);
        $this->assertStringNotContainsString('id="shareBtn"', $html);
        $this->assertStringNotContainsString('id="shareDiv"', $html);
        $this->assertSame([], Fixture::$sharedLinks);
    }

    public function testRequestParameterCannotHideStoredLinkSharing()
    {
        $html = $this->renderLivePage(['link' => '6', 'isDynamicLiveLink' => '1']);
        $this->assertEmpty($GLOBALS['isDynamicLiveLink'] ?? null);
        $this->assertStringContainsString('id="shareBtn"', $html);
        $this->assertStringContainsString('data-link="https://example.test/liveLink/6/title"', $html);
    }

    public function testStoredLinkCountdownStillSharesItsPage()
    {
        Fixture::$startDate = date('Y-m-d H:i:s', time() + 3600);
        try {
            $this->renderLivePage(['link' => '6']);
            $this->fail('A stored link that has not started shows the countdown page');
        } catch (CountDownShown $e) {
            $this->assertStringContainsString('<span class="shareIcons" data-link="https://example.test/liveLink/6/title"></span>', Fixture::$countDownMessage);
        }
    }
}
