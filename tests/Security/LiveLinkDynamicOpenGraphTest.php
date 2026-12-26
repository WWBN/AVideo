<?php

namespace Tests\LiveLinkDynamicOpenGraph;

use PHPUnit\Framework\TestCase;

/**
 * A dynamic LiveLink page (plugin/LiveLinks/view/Live.php?hash=..., no numeric ?link=) sets
 * $isLiveLink = uniqid(). ogSite() passed that value to getOpenGraphLiveLink(), whose
 * LiveLinksTable load does intval(uniqid()) and so described an unrelated stored LiveLink in the <head>.
 * Runs the real link-selection block of Live.php and the real ogSite() from objects/functions.php against stubs.
 */
class Fixture
{
    public static $logged = false;
    public static $openGraph = [];
    public static $loads = [];
}
class LiveLinksTable
{
    const TYPE_PUBLIC = 'public';
    const TYPE_LOGGED_ONLY = 'logged_only';
    private $id;
    public function __construct($id) { $this->id = intval($id); Fixture::$loads[] = $this->id; }
    public function getId() { return $this->id; }
    public function getType() { return self::TYPE_PUBLIC; }
    public function getUsers_id() { return 3; }
    public function getTitle() { return "Live {$this->id}"; }
    public function getLink() { return "https://media.example.test/{$this->id}/index.m3u8"; }
    public function getDescription() { return ''; }
    public function getCategories_id() { return 2; }
    public function getStart_date() { return date('Y-m-d H:i:s', time() - 60); }
}
class LiveLinks
{
    public static function decodeDinamicVideoLink()
    {
        return ['id' => -1, 'users_id' => 3, 'title' => 'Dynamic', 'link' => 'https://media.example.test/dynamic.m3u8', 'description' => ''];
    }
    public static function getImage($id) { return "https://example.test/poster{$id}.jpg"; }
    public static function getMediaSession($id) { return StoredLiveLinkMediaSession::getMediaSession($id); }
    public static function userCanViewStatus($users_id, $id) { return true; }
}
class User
{
    public static function isLogged() { return Fixture::$logged; }
    public static function getId() { return 0; }
    public static function getNameIdentificationById($id) { return "User {$id}"; }
    public static function getPhoto($id) { return "https://example.test/user{$id}.jpg"; }
    public static function getChannelLink($id) { return "https://example.test/channel/{$id}"; }
}
class AVideoPlugin
{
    public static function getModeLiveLink($id) {}
    public static function getObjectData($name) { return (new VideoLogoOverlay())->getEmptyDataObject(); }
}
class Category
{
    public static function getCategoryByName($name) { return ['id' => 0]; }
    public static function getCategory($id) { return ['name' => 'Category']; }
}
class Configuration
{
    public static function getOGImage() { return 'https://example.test/site.jpg'; }
    public function getWebSiteTitle() { return 'Site title'; }
}
class PlayerSkins
{
    public static $js;
    public static function addOnPlayerReady($js) { self::$js = $js; }
}
function convertFromDefaultTimezoneTimeToMyTimezone($date) { return $date; }
function getVideos_id() { return 0; }
function isVideo() { return true; }
function getSEOTitle($title) { return $title; }
function isChannel() { return false; }
// Same id resolution as the real getOpenGraphLiveLink(): new LiveLinksTable($id) loads intval($id).
function getOpenGraphLiveLink($liveLink_id) { Fixture::$openGraph[] = 'liveLink:' . (new LiveLinksTable($liveLink_id))->getId(); return ''; }
function getOpenGraphSite() { Fixture::$openGraph[] = 'site'; return ''; }
function getOpenGraphLiveSchedule($id) { Fixture::$openGraph[] = 'liveSchedule'; return ''; }
function getOpenGraphLive() { Fixture::$openGraph[] = 'live'; return ''; }
function getOpenGraphChannel($id) { Fixture::$openGraph[] = 'channel'; return ''; }
function getOpenGraphCategory($id) { Fixture::$openGraph[] = 'category'; return ''; }
function getOpenGraphTag($id) { Fixture::$openGraph[] = 'tag'; return ''; }
function getOpenGraphVideo($id) { Fixture::$openGraph[] = 'video'; return ''; }

class LiveLinkDynamicOpenGraphTest extends TestCase
{
    private static $ogSiteLoaded = false;
    private static $stubRoot = '';
    private $savedGet;
    private $savedRequest;
    private $savedGlobals = [];

    protected function setUp(): void
    {
        Fixture::$logged = false;
        Fixture::$openGraph = [];
        Fixture::$loads = [];
        PlayerSkins::$js = null;
        $this->savedGet = $_GET;
        $this->savedRequest = $_REQUEST;
        foreach (['global', 'config', 'isLive', 'isLiveLink', 'isDynamicLiveLink', 'video', 'poster', 'uuid', 't', 'toTime', 'liveLink', 'getLiveKey'] as $name) {
            $this->savedGlobals[$name] = array_key_exists($name, $GLOBALS) ? [$GLOBALS[$name]] : null;
        }
        unset($GLOBALS['isLive'], $GLOBALS['isLiveLink'], $GLOBALS['isDynamicLiveLink'], $GLOBALS['video'], $GLOBALS['poster'], $GLOBALS['getLiveKey']);
        if (!self::$ogSiteLoaded) {
            // ogSite() include_once's objects/functionsOpenGraph.php; give it an empty file in a temp folder.
            self::$stubRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-livelink-og-' . uniqid() . DIRECTORY_SEPARATOR;
            mkdir(self::$stubRoot . 'objects', 0777, true);
            file_put_contents(self::$stubRoot . 'objects' . DIRECTORY_SEPARATOR . 'functionsOpenGraph.php', '<?php' . PHP_EOL);
            $functions = dirname(__DIR__, 2) . '/objects/functions.php';
            foreach (['isLiveLink', 'isLive', 'getLiveKey', 'ogSite', 'getMediaSession', 'addQueryStringParameter', 'fixURLQuery'] as $name) {
                eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . self::extractFunction($functions, $name));
            }
            $pluginRoot = dirname(__DIR__, 2) . '/plugin/';
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; class StoredLiveLinkMediaSession { public static '
                . self::extractFunction($pluginRoot . 'LiveLinks/LiveLinks.php', 'getMediaSession') . ' }');
            $overlay = file_get_contents($pluginRoot . 'VideoLogoOverlay/VideoLogoOverlay.php');
            $overlay = substr($overlay, strpos($overlay, 'class VideoLogoOverlay extends PluginAbstract'));
            $overlay = str_replace('class VideoLogoOverlay extends PluginAbstract', 'class VideoLogoOverlay', $overlay);
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . $overlay);
            self::$ogSiteLoaded = true;
        }
        $GLOBALS['global'] = ['systemRootPath' => self::$stubRoot, 'webSiteRootURL' => 'https://example.test/'];
        $GLOBALS['config'] = new Configuration();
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

    public static function tearDownAfterClass(): void
    {
        if (self::$stubRoot !== '' && strpos(self::$stubRoot, sys_get_temp_dir()) === 0) {
            @unlink(self::$stubRoot . 'objects' . DIRECTORY_SEPARATOR . 'functionsOpenGraph.php');
            @rmdir(self::$stubRoot . 'objects');
            @unlink(self::$stubRoot . 'videos' . DIRECTORY_SEPARATOR . 'logoOverlay.png');
            @rmdir(self::$stubRoot . 'videos');
            @rmdir(self::$stubRoot);
        }
    }

    private static function extractFunction($file, $name)
    {
        $source = file_get_contents($file);
        $start = strpos($source, "function {$name}(");
        if ($start === false) {
            throw new \RuntimeException("Function {$name} not found in {$file}");
        }
        $open = strpos($source, '{', $start);
        $depth = 0;
        $length = strlen($source);
        for ($i = $open; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return substr($source, $start, $i - $start + 1);
            }
        }
        return '';
    }

    /** Runs the real stored/dynamic link selection of plugin/LiveLinks/view/Live.php at global scope. */
    private function runLivePageSelection(array $get)
    {
        $_GET = $get;
        $_REQUEST = $get;
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/Live.php');
        $start = strpos($source, "\$_GET['link'] = intval(\$_GET['link']);");
        $end = strpos($source, "if (empty(\$t['users_id'])) {", $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $block = substr($source, $start, $end - $start);
        // The page runs at file scope, so its $isLiveLink is the global isLiveLink() reads.
        $block = 'global $isLive, $isLiveLink, $uuid, $t, $toTime, $liveLink; $isLive = 1; ' . $block;
        // A dynamic link request has no ?link=, which the page reads as-is (undefined key warning).
        set_error_handler(function ($errno, $errstr) {
            return $errno === E_WARNING && strpos($errstr, 'Undefined array key "link"') !== false;
        });
        try {
            eval('namespace ' . __NAMESPACE__ . '; ' . $block);
        } finally {
            restore_error_handler();
        }
        return $GLOBALS['t'];
    }

    private function headOpenGraph()
    {
        Fixture::$openGraph = [];
        ogSite();
        return Fixture::$openGraph;
    }

    public function testDynamicLinkUsesTheSitePreviewInsteadOfAStoredLiveLink()
    {
        $t = $this->runLivePageSelection(['hash' => 'encrypted']);
        $this->assertSame(-1, $t['id']);
        // the player, socket and ads still see a LiveLink page
        $this->assertNotEmpty(isLiveLink());
        $this->assertSame(['site'], $this->headOpenGraph());
    }

    public function testDynamicLinkNeverResolvesTheNumericPrefixOfItsMarker()
    {
        $this->runLivePageSelection(['hash' => 'encrypted']);
        // Deterministic collision: do not depend on the current clock's uniqid() prefix.
        $GLOBALS['isLiveLink'] = '6abcdef0123456';
        $this->assertSame(6, intval(isLiveLink()));
        $this->assertSame(['site'], $this->headOpenGraph());
        $this->assertSame([], Fixture::$loads);
    }

    public function testDynamicMediaSessionUsesPageMetadataWithoutLoadingAStoredLink()
    {
        $t = $this->runLivePageSelection(['hash' => 'encrypted']);
        $GLOBALS['isLiveLink'] = '6abcdef0123456';
        $GLOBALS['video'] = ['title' => $t['title']];
        $GLOBALS['poster'] = LiveLinks::getImage($t['id']);
        $metadata = getMediaSession();
        $this->assertSame('Dynamic', $metadata->title);
        $this->assertSame($GLOBALS['poster'], $metadata->artwork[0]['src']);
        $this->assertSame([], Fixture::$loads);
    }

    public function testDynamicMediaSessionFallsBackToSiteMetadata()
    {
        $this->runLivePageSelection(['hash' => 'encrypted']);
        $metadata = getMediaSession();
        $this->assertSame('Site title', $metadata->title);
        $this->assertSame(Configuration::getOGImage(), $metadata->artwork[0]['src']);
        $this->assertSame([], Fixture::$loads);
    }

    public function testStoredMediaSessionStillLoadsItsOwnLink()
    {
        $this->runLivePageSelection(['link' => '6', 'isDynamicLiveLink' => '1']);
        $metadata = getMediaSession();
        $this->assertSame('Live 6', $metadata->title);
        $this->assertSame('User 3', $metadata->artist);
        $this->assertSame(LiveLinks::getImage(6), $metadata->artwork[0]['src']);
        $this->assertSame([6, 6], Fixture::$loads);
        $this->assertEmpty($GLOBALS['isDynamicLiveLink'] ?? null);
    }

    public function testDynamicOverlayUsesDefaultLogoWithoutLoadingAStoredLink()
    {
        $this->runLivePageSelection(['hash' => 'encrypted']);
        $GLOBALS['isLiveLink'] = '6abcdef0123456';
        $logo = $this->createSiteLogo();
        try {
            (new VideoLogoOverlay())->getFooterCode();
        } finally {
            @unlink($logo);
        }
        $this->assertIsString(PlayerSkins::$js);
        $this->assertMatchesRegularExpression('~src="https://example\.test/videos/logoOverlay\.png\?cache=\d+_\d+"~', PlayerSkins::$js);
        $this->assertStringNotContainsString('VideoLogoOverlay-User', PlayerSkins::$js);
        $this->assertSame([], Fixture::$loads);
    }

    public function testDynamicOverlayWithoutASiteLogoAddsNothingAndLoadsNoStoredLink()
    {
        $this->runLivePageSelection(['hash' => 'encrypted']);
        $GLOBALS['isLiveLink'] = '6abcdef0123456';
        $this->assertSame('', (new VideoLogoOverlay())->getFooterCode());
        $this->assertNull(PlayerSkins::$js);
        $this->assertSame([], Fixture::$loads);
    }

    private function createSiteLogo()
    {
        $dir = self::$stubRoot . 'videos' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $file = $dir . 'logoOverlay.png';
        file_put_contents($file, 'png');
        return $file;
    }

    public function testStoredOverlayStillUsesItsOwnersChannelImage()
    {
        $this->runLivePageSelection(['link' => '6']);
        (new VideoLogoOverlay())->getFooterCode();
        $this->assertStringContainsString('src="https://example.test/user3.jpg"', PlayerSkins::$js);
        $this->assertStringContainsString('href="https://example.test/channel/3"', PlayerSkins::$js);
        $this->assertSame([6, 6], Fixture::$loads);
    }

    public function testRequestParametersCannotEnableDynamicModeOnAnOrdinaryPage()
    {
        $_REQUEST = $_GET = ['isDynamicLiveLink' => '1', 'hash' => 'encrypted'];
        $this->assertFalse(isLiveLink());
        $this->assertSame(['site'], $this->headOpenGraph());
        $this->assertSame('', getMediaSession()->title);
        $this->assertEmpty($GLOBALS['isDynamicLiveLink'] ?? null);
        $this->assertSame([], Fixture::$loads);
    }

    public function testStoredLinkKeepsItsOwnPreview()
    {
        $t = $this->runLivePageSelection(['link' => '6']);
        $this->assertSame(6, $t['id']);
        $this->assertSame(6, isLiveLink());
        $this->assertSame(['liveLink:6'], $this->headOpenGraph());
    }

    public function testPagesWithoutALiveLinkAreUnchanged()
    {
        $this->assertFalse(isLiveLink());
        $this->assertSame(['site'], $this->headOpenGraph());
    }
}
