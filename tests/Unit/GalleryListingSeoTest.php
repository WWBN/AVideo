<?php

namespace Tests\GalleryListingSeo;

use PHPUnit\Framework\TestCase;

class Category
{
    public static $byName = [];
    public static $byId = [];

    public static function getCategoryByName($name) { return self::$byName[$name] ?? false; }
    public static function getCategory($id) { return self::$byId[$id] ?? false; }
    public static function getCategoryLinkFromName($cleanName) { return 'https://site.test/cat/' . $cleanName; }
}

class Video
{
    public static function getLink($id, $cleanTitle, $embed = false) { return 'https://site.test/' . ($embed ? 'videoEmbed/' : 'video/') . $id; }
}

class PlayLists
{
    public static function getLink($playlistsId, $embed, $index) { return 'https://site.test/program/' . $playlistsId . '/' . $index . ($embed ? '/embed' : ''); }
}

class AVideoPlugin
{
    // galleryCardTitle() checks the global PlayLists class; the namespaced stub above answers the call.
    public static function loadPlugin($name) {}
}

class SiteConfig
{
    public function getWebSiteTitle() { return 'My Site'; }
    public function getPageTitleSeparator() { return ' | '; }
}

function __($text) { return $text; }
function addQueryStringParameter($url, $name, $value) { return $url . (strpos($url, '?') === false ? '?' : '&') . $name . '=' . $value; }
function getSEOComplement($parameters = []) { return GalleryListingSeoTest::$complement; }
function getHomePageURL() { return 'https://site.test/'; }
function safeString($text) { return trim(strip_tags(html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8'))); }
function getSEOTitle($text) { return $text; }
function textToLink($text) { return $text; }

class GalleryListingSeoTest extends TestCase
{
    public static $complement = '';
    private $previousGlobals;
    private $previousGet;
    private $previousRequest;

    public static function setUpBeforeClass(): void
    {
        // Real helpers in this namespace, so the stubs above stand in for the site and database.
        foreach (['xss_esc_back', 'xss_esc_once'] as $name) {
            self::loadFunction('/objects/functionsSecurity.php', $name);
        }
        foreach (['getShowOnlyListing', 'getListingCanonicalURL', 'getHTMLTitle'] as $name) {
            self::loadFunction('/objects/functions.php', $name);
        }
        foreach (['getShowOnlyURL', 'galleryCardTitle', 'galleryListingSections', 'galleryListingLinks', 'galleryBreadcrumbJSON', 'galleryCategoryHeader'] as $name) {
            self::loadFunction('/plugin/Gallery/functions.php', $name);
        }
    }

    private static function loadFunction($path, $name)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . $path);
        $start = strpos($source, "\nfunction {$name}(");
        if ($start === false) {
            throw new \RuntimeException("Function {$name} not found");
        }
        $end = strpos($source, "\nfunction ", $start + 1);
        if ($end === false) {
            throw new \RuntimeException("End of function {$name} not found");
        }
        eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
    }

    protected function setUp(): void
    {
        $this->previousGlobals = [];
        foreach (['global', 'config'] as $key) {
            $this->previousGlobals[$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
        }
        $this->previousGet = $_GET;
        $this->previousRequest = $_REQUEST;
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.test/'];
        $GLOBALS['config'] = new SiteConfig();
        $_GET = [];
        $_REQUEST = [];
        self::$complement = '';
        Category::$byName = [];
        Category::$byId = [];
    }

    protected function tearDown(): void
    {
        $_GET = $this->previousGet;
        $_REQUEST = $this->previousRequest;
        foreach ($this->previousGlobals as $key => [$existed, $value]) {
            if ($existed) {
                $GLOBALS[$key] = $value;
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }

    public function testListingKeysMapToTheirRewrittenPaths()
    {
        self::assertSame(['path' => 'recently-added', 'title' => 'Date added'], getShowOnlyListing('dateAddedOrder'));
        self::assertSame('suggested', getShowOnlyListing('SuggestedOrder')['path']);
        self::assertSame('suggested', getShowOnlyListing('suggestedOrder')['path']);
        self::assertSame([], getShowOnlyListing('unknownOrder'));
        self::assertSame([], getShowOnlyListing(['dateAddedOrder']));
        self::assertSame('https://site.test/most-watched', getShowOnlyURL('mostWatchedOrder'));
        self::assertSame('https://site.test/?showOnly=custom+row', getShowOnlyURL('custom row'));
    }

    public function testCanonicalKeepsEachListingAndPageSeparate()
    {
        $_GET = ['showOnly' => 'dateAddedOrder'];
        self::assertSame('https://site.test/recently-added', getListingCanonicalURL('https://site.test/'));
        $_GET['page'] = '3';
        self::assertSame('https://site.test/recently-added?page=3', getListingCanonicalURL('https://site.test/'));

        $_GET = ['page' => '2'];
        self::assertSame('https://site.test/page/2', getListingCanonicalURL('https://site.test/'));
        self::assertSame('https://site.test/cat/news/page/2', getListingCanonicalURL('https://site.test/cat/news'));

        $_GET = ['showOnly' => 'unknownOrder', 'page' => '1'];
        self::assertSame('https://site.test/cat/news', getListingCanonicalURL('https://site.test/cat/news'));
    }

    public function testTitleAddsCategoryOnceAndSkipsEmptyParts()
    {
        $_REQUEST['catName'] = 'news';
        Category::$byName['news'] = ['name' => 'News'];
        self::$complement = 'Page 2';
        self::assertSame('<title>news | Page 2 | My Site</title>', getHTMLTitle(['news']));
        self::assertSame('<title>News | Page 2 | My Site</title>', getHTMLTitle('not an array'));

        $_REQUEST = [];
        self::$complement = '';
        // The first spelling of a repeated part is kept.
        self::assertSame('<title>Date added | my site</title>', getHTMLTitle(['Date added', ' ', 'my site']));
    }

    public function testCategoryTitleMatchesPlainAndEncodedPageTitles()
    {
        $_REQUEST['catName'] = 'music';
        Category::$byName['music'] = ['name' => 'Rock & Roll'];
        self::$complement = 'Page 2';
        $expected = '<title>ROCK &amp; Roll | Page 2 | My Site</title>';
        self::assertSame($expected, getHTMLTitle(['ROCK & Roll']));
        self::assertSame($expected, getHTMLTitle(['ROCK &amp; Roll']));
    }

    public function testListingLinksFollowSortSectionsAndMarkTheCurrentPage()
    {
        $settings = (object) ['DateAddedCustomTitle' => '<b>Newest</b>', 'MostWatchedCustomTitle' => ''];
        $sections = [
            ['name' => 'MostWatched', 'active' => true],
            ['name' => 'Shorts', 'active' => true],
            ['name' => 'Trending', 'active' => false],
            ['name' => 'DateAdded', 'active' => true],
            ['name' => 'Suggested', 'active' => false],
        ];
        $links = galleryListingLinks($settings, $sections, 'suggestedOrder');
        self::assertSame(['Most watched', 'Newest', 'Suggested'], array_column($links, 'title'));
        self::assertSame([false, false, true], array_column($links, 'current'));
        self::assertSame('https://site.test/suggested', $links[2]['url']);
    }

    public function testBreadcrumbIsValidJsonThatCannotCloseTheScript()
    {
        $html = galleryBreadcrumbJSON([['Home', 'https://site.test/'], ['</script><b>x</b>', 'https://site.test/cat/x?a=1&b=2']]);
        self::assertStringNotContainsString('</script><b>', $html);
        self::assertSame(1, substr_count($html, '</script>'));
        $data = json_decode(strip_tags($html), true);
        self::assertSame('BreadcrumbList', $data['@type']);
        self::assertSame([1, 2], array_column($data['itemListElement'], 'position'));
        self::assertSame('</script><b>x</b>', $data['itemListElement'][1]['name']);
    }

    public function testCardTitleUsesTheThumbnailDestinationAndEscapes()
    {
        $html = galleryCardTitle(['id' => 7, 'clean_title' => 'a', 'title' => 'Tom &amp; "Jerry"']);
        self::assertStringContainsString('href="https://site.test/video/7"', $html);
        self::assertStringContainsString('embed="https://site.test/videoEmbed/7"', $html);
        self::assertStringContainsString('title="Tom &amp; &quot;Jerry&quot;"', $html);
        self::assertStringContainsString('videos_id="7"', $html);

        $html = galleryCardTitle(['id' => 7, 'title' => 'x', 'playlists_id' => 3, 'playlist_index' => 0]);
        self::assertStringContainsString('href="https://site.test/program/3/0"', $html);
    }

    public function testCategoryHeaderEscapesTextAndListsParent()
    {
        Category::$byId[2] = ['name' => 'Parent', 'clean_name' => 'parent'];
        $category = [
            'name' => 'News <i>', 'clean_name' => 'news', 'iconClass' => 'fas fa-newspaper', 'parentId' => 2,
            'description' => "<p>First</p><p>line \"quoted\"</p>",
        ];
        $html = galleryCategoryHeader($category, 1);
        self::assertStringContainsString('<h1 class="galleryTitle">', $html);
        self::assertStringContainsString('1 Video</span>', $html);
        self::assertStringContainsString('First line &quot;quoted&quot;', $html);
        self::assertStringNotContainsString('News <i>', $html);
        self::assertStringNotContainsString('galleryReadMore', $html);
        $data = json_decode(preg_replace('/^.*<script[^>]*>|<\/script>$/s', '', $html), true);
        self::assertSame(['My Site', 'Parent', 'News'], array_column($data['itemListElement'], 'name'));

        $category['description'] = str_repeat('word ', 50);
        $category['parentId'] = 0;
        $html = galleryCategoryHeader($category, 12);
        self::assertStringContainsString('12 Videos</span>', $html);
        self::assertStringContainsString('galleryReadMore', $html);

        $category['description'] = '';
        self::assertStringNotContainsString('galleryCategoryDescription', galleryCategoryHeader($category, 0));
    }
}
