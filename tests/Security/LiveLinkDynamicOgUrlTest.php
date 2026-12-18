<?php

namespace Tests\LiveLinkDynamicOgUrl;

use PHPUnit\Framework\TestCase;

/**
 * A dynamic LiveLink page (liveLink/0/?hash=..., no stored row) has a uniqid() marker as its LiveLink id.
 * Its <head> must point og:url / twitter:url / canonical / og:video to the site root: liveLink/<marker>/ does
 * not exist, and the page's own URL carries the encrypted source hash. A stored LiveLink keeps its own URL.
 * Runs the real link selection of plugin/LiveLinks/view/Live.php, the real ogSite() from objects/functions.php,
 * the real objects/functionsOpenGraph.php and the real LiveLinks::getLink() against stubs.
 */
class Fixture
{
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
    public function getStart_date() { return date('Y-m-d H:i:s', time() - 60); }
}
class User
{
    public static function isLogged() { return false; }
    public static function getId() { return 0; }
}
class AVideoPlugin
{
    public static function getModeLiveLink($id) {}
    public static function isEnabledByName($name) { return false; }
}
class Configuration
{
    public static function getOGImage() { return 'https://example.test/site.jpg'; }
    public static function getOGImagePath() { return ''; }
    public function getWebSiteTitle() { return 'Site title'; }
    public function getLogo() { return 'videos/userPhoto/logo.png'; }
}
class Video
{
    // Same values as objects/video.php; determineOgType() switches on them.
    public static $videoTypeAudio = 'audio';
    public static $videoTypeVideo = 'video';
    public static $videoTypeShort = 'short';
    public static $videoTypeEmbed = 'embed';
    public static $videoTypeLinkAudio = 'linkAudio';
    public static $videoTypePdf = 'pdf';
    public static $videoTypeImage = 'image';
    public static $videoTypeArticle = 'article';
    public static $videoTypeSerie = 'serie';
}
function convertFromDefaultTimezoneTimeToMyTimezone($date) { return $date; }
function getVideos_id() { return 0; }
function isChannel() { return false; }
// getOpenGraphSite() gives the home page its listing canonical; a live link page is not the home page.
function isFirstPage() { return false; }
function cleanURLName($name) { return str_replace(' ', '-', $name); }
function getURL($path) { return 'https://example.test/' . $path; }
function getSEOTitle($title) { return $title; }
function getSEODescription($text) { return $text; }
function html2plainText($html) { return $html; }

class LiveLinkDynamicOgUrlTest extends TestCase
{
    const SITE = 'https://example.test/';
    const HASH = 'encryptedSourceHash123';
    private static $loaded = false;
    private static $stubRoot = '';
    private $savedGet;
    private $savedRequest;
    private $savedGlobals = [];

    protected function setUp(): void
    {
        Fixture::$loads = [];
        $this->savedGet = $_GET;
        $this->savedRequest = $_REQUEST;
        foreach (['global', 'config', 'advancedCustom', 'isLive', 'isLiveLink', 'isDynamicLiveLink', 'uuid', 't', 'toTime', 'liveLink', 'getLiveKey'] as $name) {
            $this->savedGlobals[$name] = array_key_exists($name, $GLOBALS) ? [$GLOBALS[$name]] : null;
        }
        unset($GLOBALS['isLive'], $GLOBALS['isLiveLink'], $GLOBALS['isDynamicLiveLink'], $GLOBALS['getLiveKey']);
        if (!self::$loaded) {
            $root = dirname(__DIR__, 2);
            // ogSite() include_once's objects/functionsOpenGraph.php from systemRootPath; the real file is
            // loaded below in this namespace, so give ogSite() an empty file in a temp folder.
            self::$stubRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-livelink-ogurl-' . uniqid() . DIRECTORY_SEPARATOR;
            mkdir(self::$stubRoot . 'objects', 0777, true);
            file_put_contents(self::$stubRoot . 'objects' . DIRECTORY_SEPARATOR . 'functionsOpenGraph.php', '<?php' . PHP_EOL);
            foreach (['isLiveLink', 'isLive', 'getLiveKey', 'ogSite'] as $name) {
                eval('namespace ' . __NAMESPACE__ . '; ' . self::extractFunction($root . '/objects/functions.php', $name));
            }
            $openGraph = file_get_contents($root . '/objects/functionsOpenGraph.php');
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $openGraph);
            $liveLinks = $root . '/plugin/LiveLinks/LiveLinks.php';
            eval('namespace ' . __NAMESPACE__ . '; class LiveLinks {'
                . ' public static function decodeDinamicVideoLink() { return [\'id\' => -1, \'users_id\' => 3, \'title\' => \'Dynamic\', \'link\' => \'https://media.example.test/dynamic.m3u8\', \'description\' => \'\']; }'
                . ' public static function userCanWatch($users_id, $id) { return true; }'
                . ' public static function userCanViewStatus($users_id, $id) { return true; }'
                . ' public static function getImageDafaultOrDynamic($id) { return "https://example.test/plugin/LiveLinks/getImage.php?id={$id}"; }'
                . ' public static ' . self::extractFunction($liveLinks, 'getLinkToLiveFromId')
                . ' public static ' . self::extractFunction($liveLinks, 'getLink')
                . ' }');
            self::$loaded = true;
        }
        $GLOBALS['global'] = ['systemRootPath' => self::$stubRoot, 'webSiteRootURL' => self::SITE];
        $GLOBALS['config'] = new Configuration();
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

    public static function tearDownAfterClass(): void
    {
        if (self::$stubRoot !== '' && strpos(self::$stubRoot, sys_get_temp_dir()) === 0) {
            @unlink(self::$stubRoot . 'objects' . DIRECTORY_SEPARATOR . 'functionsOpenGraph.php');
            @rmdir(self::$stubRoot . 'objects');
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
        $block = 'global $isLive, $isLiveLink, $uuid, $t, $toTime, $liveLink; $isLive = 1; ' . substr($source, $start, $end - $start);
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

    private function headTags()
    {
        ob_start();
        ogSite();
        return ob_get_clean();
    }

    private function assertPageURL($expected, $html, $ogVideo = null)
    {
        $this->assertStringContainsString("<meta property='og:url' content='{$expected}' />", $html);
        $this->assertStringContainsString("<meta name=\"twitter:url\" content=\"{$expected}\"/>", $html);
        $this->assertStringContainsString("<link rel=\"canonical\" href=\"{$expected}\" />", $html);
        // Without a playable source, og:video is built from the same page URL.
        $ogVideo = $ogVideo === null ? $expected : $ogVideo;
        $this->assertStringContainsString("<meta property=\"og:video\"            content=\"{$ogVideo}\" />", $html);
        $this->assertStringContainsString("<meta property=\"og:video:secure_url\" content=\"{$ogVideo}\" />", $html);
    }

    public function testDynamicLinkPointsItsPageURLTagsToTheSiteRoot()
    {
        $this->runLivePageSelection(['link' => '0', 'hash' => self::HASH]);
        $this->assertNotEmpty(isLiveLink());
        $html = $this->headTags();
        $this->assertPageURL(self::SITE, $html);
        $this->assertStringNotContainsString('liveLink/', $html);
        $this->assertStringNotContainsString('liveLinkEmbed/', $html);
        $this->assertStringNotContainsString(self::HASH, $html);
        $this->assertStringNotContainsString('media.example.test', $html);
        // b9cea573b4: site title and image
        $this->assertStringContainsString("<meta property=\"og:title\" content=\"Site title\" />", $html);
        $this->assertStringContainsString("<meta property='og:image' content='https://example.test/site.jpg' />", $html);
        $this->assertSame([], Fixture::$loads);
    }

    public function testDynamicLinkMarkerWithANumericPrefixStillUsesTheSiteRoot()
    {
        $this->runLivePageSelection(['hash' => self::HASH]);
        // Deterministic collision: do not depend on the current clock's uniqid() prefix.
        $GLOBALS['isLiveLink'] = '6abcdef0123456';
        $html = $this->headTags();
        $this->assertPageURL(self::SITE, $html);
        $this->assertStringNotContainsString('liveLink/6', $html);
        $this->assertSame([], Fixture::$loads);
    }

    public function testDirectoryPageUsesTheAddressItDeclares()
    {
        // view/channels.php and view/listCategories.php declare their own address; other site pages do not.
        $GLOBALS['global']['openGraphPageURL'] = self::SITE . 'channels?user_groups_id=2';
        $html = $this->headTags();
        $this->assertPageURL(self::SITE . 'channels?user_groups_id=2', $html);
    }

    public function testSitePageWithoutADeclaredAddressKeepsTheSiteRoot()
    {
        $html = $this->headTags();
        $this->assertPageURL(self::SITE, $html);
    }

    public function testStoredLinkKeepsItsOwnPageURL()
    {
        $this->runLivePageSelection(['link' => '6']);
        $html = $this->headTags();
        $this->assertPageURL(self::SITE . 'liveLink/6/Live-6', $html, 'https://media.example.test/6/index.m3u8');
        $this->assertStringContainsString("<meta property=\"og:title\" content=\"Live 6\" />", $html);
        $this->assertStringContainsString("<meta property='og:image' content='https://example.test/plugin/LiveLinks/getImage.php?id=6' />", $html);
        $this->assertStringNotContainsString("<meta property='og:url' content='" . self::SITE . "' />", $html);
    }
}
