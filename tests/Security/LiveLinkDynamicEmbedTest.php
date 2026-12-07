<?php

namespace Tests\LiveLinkDynamicEmbed;

use PHPUnit\Framework\TestCase;

/**
 * A dynamic LiveLink (liveLink/0/?hash=..., no stored row) opened as an embed (liveLinkEmbed/0?hash=..., or the
 * mobile app, which forces embed=1) played nothing: view/videoEmbeded.php replaced the link decoded by
 * plugin/LiveLinks/view/Live.php with ['id' => 0], so plugin/LiveLinks/view/liveVideo.php got an empty source.
 * Its share dialog and title link must not offer the source either (the hash URL carries it).
 *
 * Runs the real blocks of Live.php (link selection up to the embed include) and view/videoEmbeded.php (liveLink
 * player, title, share dialog), plus a namespaced copy of the real liveVideo.php, in one scope against stubs.
 */
class Fixture
{
    public static $startDate = '';
    public static $endDate = '';
    public static $mobileApp = false;
    public static $canWatch = true;
    public static $decoded = [];
}
class ForbiddenPage extends \RuntimeException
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
    public function getEnd_date() { return Fixture::$endDate; }
}
class LiveLinks
{
    public static function decodeDinamicVideoLink()
    {
        return empty($_REQUEST['hash']) ? false : Fixture::$decoded;
    }
    // Real getSourceLink() loads the stored row (false for an id without a row, e.g. the dynamic -1).
    public static function getSourceLink($id)
    {
        return intval($id) > 0 ? (new LiveLinksTable($id))->getLink() : false;
    }
    public static function getImage($id) { return "https://example.test/poster{$id}.jpg"; }
    public static function userCanWatch($users_id, $id) { return Fixture::$canWatch; }
    public static function userCanViewStatus($users_id, $id) { return true; }
    public static function getLinkToLiveFromId($id, $embed = false) { return "https://example.test/liveLink/{$id}/title"; }
}
class User
{
    public static function isLogged() { return false; }
    public static function getId() { return 0; }
    public static function getPhoto($id) { return "https://example.test/user{$id}.jpg"; }
    public static function getblockUserButton($id) { return ''; }
}
class Video
{
    public static $iframeAllowAttributes = 'allowfullscreen';
    public static $videoTypeLinkVideo = 'linkVideo';
    public static function getCreatorHTML($users_id) { return ''; }
}
class AVideoPlugin
{
    public static function getModeLiveLink($id) {}
    public static function loadPlugin($name) {}
    public static function getObjectDataIfEnabled($name)
    {
        $obj = new \stdClass();
        $obj->showShareSocial = true;
        return $obj;
    }
}
class PlayerSkins
{
    public static function isYoutubeIntegrationEnabled() { return true; }
    public static function getPlaysinline() { return ''; }
    public static function getMediaTag($filename, $htmlMediaTag) { return $htmlMediaTag; }
    public static function playerJSCodeOnLoad($videos_id) {}
    public static function getStartPlayerJS($js) {}
}
class CustomizeUser
{
    public static function canShareVideosFromVideo($videos_id) { return true; }
}
class SiteConfig
{
    public function getAutoplay() { return false; }
}
function isAVideoMobileApp() { return Fixture::$mobileApp; }
function convertFromDefaultTimezoneTimeToMyTimezone($date) { return $date; }
function forbiddenPage($message) { throw new ForbiddenPage($message); }
// Same acceptance as the real isValidURL() for these fixtures.
function isValidURL($url) { return is_string($url) && !preg_match('/["\'<>`]/', $url) && preg_match('/^https?:\/\//', $url); }
function isValidM3U8Link($url) { return (bool) preg_match('/\.m3u8$/', (string) $url); }
function parseVideos($url) { return $url; }
function addQueryStringParameter($url, $name, $value) { return $url; }
function getLiveUsersLabelHTML() { return ''; }
function getSocialModal($videos_id, $url = '', $title = '')
{
    return ['html' => '<div id="socialModal" data-url="' . $url . '"></div>', 'id' => 'share1'];
}

class LiveLinkDynamicEmbedTest extends TestCase
{
    const DYNAMIC_IFRAME_SOURCE = 'https://player.example.test/live/abc';
    const DYNAMIC_HLS_SOURCE = 'https://media.example.test/dynamic.m3u8';

    private $stubRoot = '';
    private $savedGet;
    private $savedRequest;
    private $savedGlobals = [];

    protected function setUp(): void
    {
        Fixture::$startDate = date('Y-m-d H:i:s', time() - 60);
        Fixture::$endDate = date('Y-m-d H:i:s', time() + 3600);
        Fixture::$mobileApp = false;
        Fixture::$canWatch = true;
        Fixture::$decoded = ['id' => -1, 'users_id' => 3, 'title' => 'Dynamic', 'link' => self::DYNAMIC_IFRAME_SOURCE, 'description' => ''];
        $this->savedGet = $_GET;
        $this->savedRequest = $_REQUEST;
        foreach (['global', 'config', 'isLive', 'isDynamicLiveLink'] as $name) {
            $this->savedGlobals[$name] = array_key_exists($name, $GLOBALS) ? [$GLOBALS[$name]] : null;
        }
        unset($GLOBALS['isDynamicLiveLink']);

        // view/videoEmbeded.php include_once's liveVideo.php from systemRootPath: a fresh temp copy per test, in this namespace.
        $repo = dirname(__DIR__, 2);
        $this->stubRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-livelink-embed-' . uniqid() . DIRECTORY_SEPARATOR;
        mkdir($this->stubRoot . 'plugin/LiveLinks/view', 0777, true);
        mkdir($this->stubRoot . 'plugin/PlayerSkins', 0777, true);
        file_put_contents(
            $this->stubRoot . 'plugin/LiveLinks/view/liveVideo.php',
            '<?php namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents($repo . '/plugin/LiveLinks/view/liveVideo.php')
        );
        file_put_contents($this->stubRoot . 'plugin/PlayerSkins/shareButton.js', '/* share button */');
        $GLOBALS['global'] = ['systemRootPath' => $this->stubRoot, 'webSiteRootURL' => 'https://example.test/'];
        $GLOBALS['config'] = new SiteConfig();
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
        if ($this->stubRoot !== '' && strpos($this->stubRoot, sys_get_temp_dir()) === 0) {
            @unlink($this->stubRoot . 'plugin/LiveLinks/view/liveVideo.php');
            @unlink($this->stubRoot . 'plugin/PlayerSkins/shareButton.js');
            foreach (['plugin/LiveLinks/view', 'plugin/LiveLinks', 'plugin/PlayerSkins', 'plugin', ''] as $dir) {
                @rmdir($this->stubRoot . $dir);
            }
        }
    }

    private static function between($source, $startMarker, $endMarker, $includeStart = true)
    {
        $start = strpos($source, $startMarker);
        $end = $start === false ? false : strpos($source, $endMarker, $start + strlen($startMarker));
        if ($start === false || $end === false) {
            throw new \RuntimeException("Block not found: {$startMarker}");
        }
        if (!$includeStart) {
            $start += strlen($startMarker);
        }
        return substr($source, $start, $end - $start);
    }

    /**
     * Runs Live.php from the link selection to the embed include, then the liveLink player, title and share
     * blocks of view/videoEmbeded.php, in one scope like the real page (Live.php includes videoEmbeded.php at
     * file scope). Returns the rendered HTML.
     */
    private function renderEmbed(array $get)
    {
        $_GET = $get;
        $_REQUEST = $get;
        $repo = dirname(__DIR__, 2);
        $live = file_get_contents($repo . '/plugin/LiveLinks/view/Live.php');
        $embed = file_get_contents($repo . '/view/videoEmbeded.php');
        $selection = self::between($live, "\$_GET['link'] = intval(\$_GET['link']);", "include \$global['systemRootPath'] . 'view/videoEmbeded.php';");
        $player = self::between($embed, "} elseif (\$video['type'] == Video::\$videoTypeLinkVideo || \$video['type'] == \"liveLink\") {", "<!-- Default video player -->", false);
        $player = substr($player, 0, strrpos($player, '} else {'));
        $topInfo = self::between($embed, 'if (empty($disableEmbedTopInfo)) {', "include \$global['systemRootPath'] . 'view/include/video.min.js.php';");
        $share = self::between($embed, "\$obj = AVideoPlugin::getObjectDataIfEnabled('PlayerSkins');", '</body>');
        $code = 'namespace ' . __NAMESPACE__ . '; global $global, $config, $isLive, $isDynamicLiveLink; $isLive = 1; '
            . $selection
            . '}' // closes the "if (!empty($_GET['embed'])) {" opened by the selection block
            . ' if (empty($_GET["embed"])) { return "not an embed"; }'
            // videoEmbeded.php before the player: $t is reassigned (start time) and $url/$title/$photo are set.
            . ' $t = 0; $url = "https://example.test/video/page"; $title = "Title"; $photo = "https://example.test/user3.jpg"; $disableEmbedTopInfo = false; '
            . $player
            . $topInfo
            . $share;
        // As on the page: a dynamic request has no ?link=, and liveVideo.php reads $video['id'] (LiveLinks have none).
        set_error_handler(function ($errno, $errstr) {
            return $errno === E_WARNING && (strpos($errstr, 'Undefined array key "link"') !== false || strpos($errstr, 'Undefined array key "id"') !== false);
        });
        $level = ob_get_level();
        ob_start();
        try {
            $result = eval($code);
            $html = ob_get_clean();
            return $result === 'not an embed' ? $result : $html;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            restore_error_handler();
        }
    }

    public function testDynamicEmbedPlaysTheDecodedIframeSourceWithoutSharingIt()
    {
        $html = $this->renderEmbed(['hash' => 'encrypted', 'embed' => '1']);
        $this->assertTrue($GLOBALS['isDynamicLiveLink']);
        $this->assertStringContainsString('src="' . self::DYNAMIC_IFRAME_SOURCE . '"', $html);
        $this->assertStringNotContainsString('src=""', $html);
        // Neither the share dialog nor the title link offers the source.
        $this->assertStringNotContainsString('id="socialModal"', $html);
        $this->assertStringNotContainsString('togglePlayerSocial', $html);
        $this->assertStringNotContainsString('href="' . self::DYNAMIC_IFRAME_SOURCE . '"', $html);
        $this->assertStringContainsString('<div class="topInfoTitle">', $html);
    }

    public function testDynamicEmbedPlaysTheDecodedHlsSource()
    {
        Fixture::$decoded['link'] = self::DYNAMIC_HLS_SOURCE;
        $html = $this->renderEmbed(['hash' => 'encrypted', 'embed' => '1']);
        $this->assertStringContainsString('<source src="' . self::DYNAMIC_HLS_SOURCE . '" type="application/x-mpegURL">', $html);
        $this->assertStringNotContainsString('id="socialModal"', $html);
    }

    public function testMobileAppOpensTheDynamicLinkAsAPlayingEmbed()
    {
        Fixture::$mobileApp = true;
        $html = $this->renderEmbed(['hash' => 'encrypted']);
        $this->assertStringContainsString('src="' . self::DYNAMIC_IFRAME_SOURCE . '"', $html);
        $this->assertStringNotContainsString('id="socialModal"', $html);
    }

    public function testDynamicEmbedWithAnInvalidSourcePrintsNoSource()
    {
        Fixture::$decoded['link'] = 'ftp://media.example.test/live';
        $html = $this->renderEmbed(['hash' => 'encrypted', 'embed' => '1']);
        $this->assertStringNotContainsString('ftp://', $html);
        $this->assertStringContainsString('src=""', $html);
    }

    public function testStoredEmbedIsUnchanged()
    {
        $html = $this->renderEmbed(['link' => '6', 'embed' => '1']);
        $this->assertEmpty($GLOBALS['isDynamicLiveLink'] ?? null);
        $this->assertStringContainsString('<source src="https://media.example.test/6/index.m3u8" type="application/x-mpegURL">', $html);
        $this->assertStringContainsString('<div id="socialModal" data-url="https://example.test/video/page"></div>', $html);
        $this->assertStringContainsString('function togglePlayerSocial(){showSharingshare1();}', $html);
        $this->assertStringContainsString('<a href="https://example.test/video/page" target="_blank">', $html);
    }

    public function testRequestParametersCannotMakeAStoredEmbedDynamic()
    {
        $html = $this->renderEmbed(['link' => '6', 'embed' => '1', 'hash' => 'encrypted', 'isDynamicLiveLink' => '1']);
        $this->assertEmpty($GLOBALS['isDynamicLiveLink'] ?? null);
        $this->assertStringContainsString('<source src="https://media.example.test/6/index.m3u8"', $html);
        $this->assertStringNotContainsString(self::DYNAMIC_IFRAME_SOURCE, $html);
        $this->assertStringContainsString('id="socialModal"', $html);
    }

    public function testStoredEmbedKeepsItsAccessCheck()
    {
        Fixture::$canWatch = false;
        $this->expectException(ForbiddenPage::class);
        $this->expectExceptionMessage('Live is private');
        $this->renderEmbed(['link' => '6', 'embed' => '1']);
    }

    public function testStoredPageIsNotAnEmbed()
    {
        $this->assertSame('not an embed', $this->renderEmbed(['link' => '6']));
    }
}
