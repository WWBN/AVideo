<?php

namespace Tests\Security\CategoryOutputEncoding;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-5784-w8jh-ww5m: Category::setName() stores the name encoded and setDescription() stores its text as it is, but
 * the readers return the decoded name, so each template has to encode it. The real setters, readers and templates run
 * here against one in-memory table.
 */
class sqlDAL
{
    public static $rows = [];

    public static function readSql($sql, $formats = '', $values = [], $refresh = false)
    {
        if (strpos($sql, 'COUNT(title)') !== false) {
            return [[1]];
        }
        $rows = array_values(self::$rows);
        if (strpos($sql, 'WHERE clean_name') !== false) {
            return array_values(array_filter($rows, function ($row) use ($values) { return $row['clean_name'] === $values[0]; }));
        }
        if (strpos($sql, 'WHERE parentId') !== false) {
            return array_values(array_filter($rows, function ($row) use ($values) { return $row['parentId'] == $values[0]; }));
        }
        if (strpos($sql, 'WHERE id') !== false) {
            return array_values(array_filter($rows, function ($row) use ($values) { return $row['id'] == $values[0]; }));
        }
        return $rows;
    }
    public static function fetchAssoc($res) { return $res[0] ?? false; }
    public static function fetchArray($res) { return $res[0] ?? false; }
    public static function fetchAllAssoc($res) { return $res; }
    public static function close($res) {}
}
class Config
{
    public function currentVersionLowerThen($version) { return false; }
    public function currentVersionGreaterThen($version) { return true; }
    public function getLogo() { return 'logo.png'; }
    public function getWebSiteTitle() { return 'My Site'; }
    public function getPageTitleSeparator() { return ' - '; }
}
class Configuration
{
    public static function getOGImage() { return ''; }
    public static function getOGImagePath() { return ''; }
}
class AgeVerification { public static function getCategoriesSQLFilter($alias) { return ''; } }
class BootGrid { public static function getSqlFromPost() { return ''; } }
class ImagesPlaceHolders
{
    public static $RETURN_URL = 1;
    public static function getVideoPlaceholder($type) { return 'https://site.test/placeholder.jpg'; }
}
class AVideoPlugin
{
    public static function getObjectData($name) { return (object) ['showCategoryTag' => true]; }
    public static function isEnabledByName($name) { return false; }
}
class User { public static function isLogged() { return false; } }

function isToHidePrivateVideos() { return false; }
function getRowCount() { return 10; }
function getCurrentPage() { return 1; }
function getHomePageURL() { return 'https://site.test/'; }
function getBackURL() { return 'https://site.test/'; }
function getSEOComplement($parameters = []) { return ''; }
function getListingCanonicalURL($url) { return $url; }
function determineOgType($type) { return 'website'; }
function getURL($path) { return 'https://site.test/' . $path; }
function getPagination() { return ''; }
function createGallerySection() {}
function isHTMLEmpty($html) { return trim((string) $html) === ''; }
function isCommandLineInterface() { return true; }

/** Loads the real code once, in this namespace. */
class Source
{
    public static function read($path)
    {
        return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $path));
    }

    /** The code from $start up to and including the next $end. */
    public static function slice($path, $start, $end, $offset = 0)
    {
        $source = self::read($path);
        $from = strpos($source, $start, $offset);
        $to = $from === false ? false : strpos($source, $end, $from + strlen($start));
        if ($to === false) {
            throw new \RuntimeException("Code not found in {$path}: {$start}");
        }
        return substr($source, $from, $to + strlen($end) - $from);
    }

    public static function load($code)
    {
        eval('namespace ' . __NAMESPACE__ . '; ' . $code);
    }

    public static function loadAll()
    {
        foreach (['xss_esc_back', 'xss_esc_once'] as $name) {
            if (strpos(self::read('objects/functionsSecurity.php'), "\nfunction {$name}(") !== false) {
                self::load(self::slice('objects/functionsSecurity.php', "\nfunction {$name}(", "\n}\n"));
            }
        }
        self::load(self::slice('objects/functionsSecurity.php', "    function xss_esc(\$text)", "\n    }\n"));
        self::load(self::slice('locale/function.php', "\nfunction __(", "\n}\n"));
        self::load(self::slice('locale/function.php', "\nfunction textToLink(", "\n}\n"));
        foreach (['_substr', '_strlen'] as $name) {
            self::load(self::slice('objects/functionsPHP.php', "\nfunction {$name}(", "\n}\n"));
        }
        foreach (['getHTMLTitle', 'getSEOTitle', 'getSEODescription', 'safeString', 'html2plainText'] as $name) {
            self::load(self::slice('objects/functions.php', "\nfunction {$name}(", "\n}\n"));
        }
        foreach (['getOpenGraphCategory', 'generateMetaTags'] as $name) {
            self::load(self::slice('objects/functionsOpenGraph.php', "\nfunction {$name}(", "\n}\n"));
        }

        // The counts need the video tables: every category has one video here.
        $category = substr(self::read('objects/category.php'), strpos(self::read('objects/category.php'), "\nclass Category\n"));
        self::load(str_replace(
            'public static function getTotalFromCategory(',
            "public static function getTotalFromCategory() { return ['total' => 1]; }\n    public static function getTotalFromCategoryDB(",
            $category
        ));
        self::load('class Video {
            const SORT_TYPE_VIEWABLENOTUNLISTED = 1;
            public static function getVideoLight($id) { return ["id" => $id, "clean_title" => "t", "title" => "Title", "categories_id" => 2, "views_count" => 0, "users_id" => 1]; }
            public static function getLink() { return "https://site.test/v/1"; }
            public static function getVideoImagewithHoverAnimationFromVideosId() { return ""; }
            public static function getTagsHTMLLabelIfEnable($id) { return ""; }
            public static function getCreatorHTML() { return ""; }
            public static function getAllVideos() { return []; }
            public static function getTotalVideos() { return 1; }
            ' . self::slice('objects/video.php', '        public static function getVideosListItem(', "\n        }\n") . '}');

        foreach (['getLabelTags', 'canPrintCategoryTitle', 'galleryBreadcrumbJSON', 'galleryCategoryHeader'] as $name) {
            self::load(self::slice('plugin/Gallery/functions.php', "\nfunction {$name}(", "\n}\n"));
        }
        self::load(self::slice('plugin/Gallery/view/mainAreaCategory.php', "\nfunction createCategorySection(", "\n}\n"));

        // The two blocks of ADs::getHeadCode() that fill {Category}, with the class method they use.
        $ads = self::read('plugin/ADs/ADs.php');
        $method = strpos($ads, 'function getTagScriptText(') === false ? ''
            : self::slice('plugin/ADs/ADs.php', '    private static function getTagScriptText(', "\n    }\n");
        self::load('class ADs { public static function category($obj) { $head = ""; '
            . self::slice('plugin/ADs/ADs.php', "        if (!empty(\$_REQUEST['catName'])) {", "\n        }\n") . ' } '
            . 'public static function video($obj, $v) { $head = ""; $channelName = "channel"; '
            . self::slice('plugin/ADs/ADs.php', '                    $category = $v["category"];', 'return $head;') . ' } ' . $method . '}');
    }
}

class CategoryOutputEncodingTest extends TestCase
{
    // Markup and both quotes, short enough for the 45 characters of the encoded column.
    const NAME = 'é\'"&<u data-probe>';
    const DESCRIPTION = 'Notes "é" & \'more\' <u data-probe=\'1\'>text</u>';
    const COMMON_NAME = 'Música & Kids\' "Fun"';

    private $backup;

    public static function setUpBeforeClass(): void
    {
        Source::loadAll();
    }

    protected function setUp(): void
    {
        $this->backup = [$GLOBALS['global'] ?? null, $GLOBALS['config'] ?? null, $_REQUEST, $_GET, $_POST];
        $GLOBALS['global'] = ['systemRootPath' => dirname(__DIR__, 2) . '/', 'webSiteRootURL' => 'https://site.test/'];
        $GLOBALS['config'] = new Config();
        $_REQUEST = $_GET = $_POST = [];
        unset($GLOBALS['doNotRepeatCategoryTitle']);
    }

    protected function tearDown(): void
    {
        list($GLOBALS['global'], $GLOBALS['config'], $_REQUEST, $_GET, $_POST) = $this->backup;
        unset($GLOBALS['doNotRepeatCategoryTitle']);
    }

    public static function names()
    {
        return [
            'markup and quotes' => [self::NAME, false],
            'accents, ampersand and quotes' => [self::COMMON_NAME, false],
            'non-Latin scripts' => ['東京 & أخبار', false],
            'saved before setName() encoded it' => [self::NAME, true],
        ];
    }

    /** Parent, category and child with the same name and description, through the real setters. */
    private function store($name, $plain = false)
    {
        sqlDAL::$rows = [];
        foreach ([1 => 0, 2 => 1, 3 => 2] as $id => $parentId) {
            $category = new Category(0);
            $category->setName($name);
            $category->setDescription(self::DESCRIPTION);
            sqlDAL::$rows[$id] = [
                'id' => $id, 'parentId' => $parentId, 'clean_name' => "cat{$id}", 'iconClass' => 'fas fa-folder',
                'name' => $plain ? $name : $category->getName(), 'description' => $category->getDescription(),
            ];
        }
    }

    /** Renders template code the way PHP includes it. */
    private function render($code, array $vars = [])
    {
        $global = $GLOBALS['global'];
        extract($vars);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $code);
        } finally {
            $html = ob_get_clean();
        }
        return $html;
    }

    /** $holdsHTML: an attribute of $html is HTML itself, so its text is correctly encoded once more. */
    private function dom($html, $context, $holdsHTML = false)
    {
        $dom = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        $xpath = new \DOMXPath($dom);
        self::assertSame(0, $xpath->query('//u|//*[@data-probe]')->length, "{$context}: the text became markup\n{$html}");
        if (!$holdsHTML) {
            self::assertStringNotContainsString('&amp;amp;', $html, "{$context}: encoded twice");
            self::assertStringNotContainsString('&amp;lt;', $html, "{$context}: encoded twice");
        }
        return $xpath;
    }

    private function assertShown($expected, $html, $query, $context)
    {
        $nodes = $this->dom($html, $context)->query($query);
        self::assertGreaterThan(0, $nodes->length, "{$context}: {$query} not found\n{$html}");
        foreach ($nodes as $node) {
            self::assertSame($expected, trim(preg_replace('/\s+/u', ' ', $node->nodeValue)), $context);
        }
    }

    /** The first argument of avideoAlertHTML() in the onclick attribute, after the browser decodes the attribute. */
    private function assertAlertTitle($name, $html, $context, $holdsHTML = false)
    {
        $nodes = $this->dom($html, $context, $holdsHTML)->query('//a[contains(@onclick,"avideoAlertHTML")]/@onclick');
        self::assertSame(1, $nodes->length, $context);
        self::assertSame(1, preg_match('/^avideoAlertHTML\(("(?:[^"\\\\]|\\\\.)*"), "<div style=/', $nodes->item(0)->nodeValue, $match), $context);
        self::assertSame($name, json_decode($match[1]), $context);
    }

    public function testStoredAndApiValuesAreUnchanged()
    {
        $this->store(self::NAME);
        self::assertSame(htmlspecialchars(self::NAME, ENT_QUOTES, 'UTF-8'), sqlDAL::$rows[2]['name']);
        self::assertSame(self::DESCRIPTION, sqlDAL::$rows[2]['description']);
        foreach ([Category::getCategory(2), Category::getCategoryByName('cat2'), Category::getCategoryDefault(), Category::getChildCategories(1)[0]] as $row) {
            self::assertSame(self::NAME, $row['name']);
            self::assertSame(self::DESCRIPTION, $row['description']);
        }
        self::assertSame(self::NAME, (new Category(2))->getName());
        // Printed as it is by the managers: __() encodes the quotes and angle brackets.
        $this->dom(Category::getHierarchyString(2), 'getHierarchyString');
    }

    /** @dataProvider names */
    public function testTemplatesPrintTheNameAsText($name, $plain)
    {
        $this->store($name, $plain);
        $category = new Category(2);
        $raw = sqlDAL::$rows[2];
        $video = ['id' => 1, 'category' => $category->getName(), 'clean_category' => 'cat2', 'iconClass' => 'fas fa-folder'];
        $label = '<a class="label label-default" href="';
        $gallery = 'plugin/Gallery/';
        $flix = 'plugin/YouPHPFlix2/view/';
        $templates = [
            [$gallery . 'view/BigVideo.php', $label, '</a>', ['videoRow' => $video], '//a|//a/@title'],
            [$gallery . 'functions.php', $label, '</a>', ['video' => $video], '//a'],
            [$gallery . 'view/modeGalleryCategoryInclude.php', '<h3', '</h3>', ['_cat' => $raw], '//h3'],
            [$gallery . 'view/modeGalleryCategoryLive.php', '<h3', '</h3>', ['currentCat' => Category::getCategory(2)], '//h3'],
            [$flix . 'modeFlixCategory.php', '<h2>', '</h2>', ['value' => $raw], '//h2'],
            [$flix . 'BigVideoInfoDetails.php', '<span class="label label-success"><a', '</span>', ['video' => $video], '//a'],
            [$flix . 'row_info.php', '<span class="label label-success"><a', '</span>', ['value' => $video], '//a'],
            ['plugin/PredefinedCategory/page/editor.php', '<label for="radio<?php', '</label>', ['value' => $raw], '//label'],
            ['plugin/PredefinedCategory/page/editor.php', '<label for="radioUserCat<?php', '</label>', ['value' => $raw], '//label'],
            ['view/channelPlaylistItems.php', $label, '</a>', ['category' => $category, 'serie' => ['id' => 1], 'get' => []], '//a'],
            ['view/modeYoutubeBottom.php', '<a class="btn btn-xs btn-default" href="<?php echo $global[\'webSiteRootURL\']; ?>cat/', '</a>', ['video' => $video], '//a'],
            ['view/trending.php', $label, '</a>', ['value' => $video], '//a'],
        ];
        foreach ($templates as $template) {
            list($path, $start, $end, $vars, $query) = $template;
            $this->assertShown($name, $this->render(Source::slice($path, $start, $end), $vars), $query, $path);
        }

        $this->assertShown($name, Video::getVideosListItem(1), '//a[@data-toggle="tooltip"]/@title', 'videosListItem.html');

        ob_start();
        getLabelTags($video);
        $tooltip = $this->dom(ob_get_clean(), 'getLabelTags', true)->query('//a/@title')->item(0)->nodeValue;
        // data-html="true": the decoded attribute is HTML again.
        $this->assertShown($name, "<p>{$tooltip}</p>", '//p', 'getLabelTags tooltip');
    }

    /** @dataProvider names */
    public function testGalleryCategoryPage($name, $plain)
    {
        $this->store($name, $plain);
        $_REQUEST['catName'] = 'cat2';
        $html = $this->render(Source::read('plugin/Gallery/view/Category.php'), [
            'obj' => (object) ['SubCategorys' => true, 'CategoryDescription' => true],
            'currentCat' => Category::getCategoryByName('cat2'),
            'videos' => [],
        ]);
        $this->assertShown($name, $html, '//h1', 'Category.php heading');
        $this->assertShown('Back to ' . $name, $html, '//a[contains(@href,"cat/cat1?")]', 'Category.php parent');
        $this->assertShown($name, $html, '//div[contains(@class,"subCategoryName")]|//div[contains(@class,"subCategoryName")]/@title', 'Category.php child');
        $this->assertShown(self::DESCRIPTION, $html, '//img/@title', 'Category.php description');
    }

    /** @dataProvider names */
    public function testDescriptionDialogTitles($name, $plain)
    {
        $this->store($name, $plain);
        $video = ['id' => 1, 'category' => Category::getCategory(2)['name'], 'clean_category' => 'cat2', 'iconClass' => '',
            'category_description' => self::DESCRIPTION];
        ob_start();
        createCategorySection([$video]);
        $html = ob_get_clean();
        $this->assertShown($name, $html, '//h3/a[1]', 'mainAreaCategory.php');
        $this->assertAlertTitle($name, $html, 'mainAreaCategory.php');

        $category = Category::getCategoryByName('cat2');
        $category['description'] = str_repeat(self::DESCRIPTION . ' ', 10);
        $html = galleryCategoryHeader($category, 1);
        $this->assertAlertTitle($name, $html, 'galleryCategoryHeader', true);
        // The heading and the breadcrumb were already safe: __() encodes quotes and angle brackets first.
        $dom = $this->dom($html, 'galleryCategoryHeader', true);
        self::assertSame(__($name), trim($dom->query('//h1/a')->item(0)->nodeValue));
        $json = json_decode($dom->query('//script')->item(0)->nodeValue, true);
        self::assertSame(__($name), $json['itemListElement'][1]['name']);
    }

    /** @dataProvider names */
    public function testPageHead($name, $plain)
    {
        $this->store($name, $plain);
        $_REQUEST['catName'] = 'cat2';
        self::assertSame('<title>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ' - My Site</title>', getHTMLTitle([]));

        ob_start();
        $html = getOpenGraphCategory(2);
        ob_end_clean();
        $this->assertShown($name, $html, '//meta[@property="og:site_name"]/@content', 'og:site_name');
        // generateMetaTags() already cleans its titles: no tags and no double quotes, as on the other pages.
        foreach (['@property="og:title"', '@name="twitter:title"'] as $attribute) {
            $this->assertShown(trim(str_replace('"', '', strip_tags($name))), $html, "//meta[{$attribute}]/@content", $attribute);
        }
        $this->assertShown('https://site.test/cat/cat2', $html, '//link[@rel="canonical"]/@href', 'category link');

        $settings = (object) ['tags3rdParty' => "<script> window.abkw = '{Category}'; </script>"];
        foreach (['category' => ADs::category($settings), 'video' => ADs::video($settings, ['category' => $name])] as $context => $script) {
            self::assertSame(1, preg_match("/^<script> window\\.abkw = '([^'<>\"]*)'; <\\/script>$/u", $script, $match), "{$context}: {$script}");
            self::assertSame($name, json_decode('"' . $match[1] . '"'), $context);
        }
    }

    /** @dataProvider names */
    public function testVideosManagerCategoryFilter($name, $plain)
    {
        $this->store($name, $plain);
        // Same value as Category::getAllCategories().
        $value = sqlDAL::$rows[2];
        $value['hierarchyAndName'] = Category::getHierarchyString($value['parentId']) . __($value['name']);
        $code = Source::slice('view/managerVideos_body.php', "\$text = \"<i class='{\$value['iconClass']}'></i>", "'</a></li>';");
        $onclick = $this->dom($this->render('<?php ' . $code, ['value' => $value]), 'category filter', true)->query('//a/@onclick')->item(0)->nodeValue;
        self::assertSame(1, preg_match("/^filterCategory='cat2'; \\$\\('\\.activeFilterCategory'\\)\\.html\\((\"(?:[^\"\\\\]|\\\\.)*\")\\); \\$\\('\\.tooltip'\\)/", $onclick, $match), $onclick);
        $this->dom(json_decode($match[1]), 'selected category');
    }

    public function testAdScriptsKeepLiteralEntityTextFromDecodedReaders()
    {
        $name = 'Rock &quot; Roll';
        $this->store($name);
        $_REQUEST['catName'] = 'cat2';
        $settings = (object) ['tags3rdParty' => "<script> window.abkw = '{ChannelName},{Category}'; </script>"];
        $video = ['category' => Category::getCategory(2)['name']];
        self::assertSame("<script> window.abkw = 'channel,{$name}'; </script>", ADs::video($settings, $video));
        self::assertSame("<script> window.abkw = '{$name}'; </script>", ADs::category($settings));
        // A final backslash must not escape the quote that closes the string.
        self::assertSame("<script> window.abkw = 'channel,Rock \\\\'; </script>", ADs::video($settings, ['category' => 'Rock \\']));
    }

    public function testDialogTitlesKeepLiteralEntityTextFromDecodedReaders()
    {
        $name = 'Rock &quot; Roll';
        $this->store($name);
        $category = Category::getCategoryByName('cat2');
        $category['description'] = str_repeat('More information. ', 12);
        $video = ['category' => $category['name'], 'clean_category' => 'cat2', 'iconClass' => '',
            'category_description' => $category['description']];
        ob_start();
        createCategorySection([$video]);
        $this->assertAlertTitle($name, ob_get_clean(), 'mainAreaCategory.php');
        $this->assertAlertTitle($name, galleryCategoryHeader($category, 1), 'galleryCategoryHeader');
    }

    public function testVideosManagerCategoryTag()
    {
        $js = $this->render(Source::slice('view/managerVideos_body.php', 'var text = row.tags[i].text;', "text = row.tags[i].tooltipIcon + ' ' + text;\n                        }"));
        $tags = [['label' => 'Category', 'text' => self::NAME], ['label' => 'Group', 'text' => '<i class="fas fa-lock"></i>']];
        $script = 'var value; function $() { return { text: function (t) { value = t; return this; }, html: function () {'
            . ' return value.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;"); } }; }'
            . 'var row = {tags: ' . json_encode($tags) . '}, result = []; for (var i in row.tags) {' . $js . ' result.push(text); }'
            . 'console.log(JSON.stringify(result));';
        $output = $this->runNode($script);
        $result = json_decode($output, true);
        self::assertIsArray($result, $output);
        self::assertSame(htmlspecialchars(self::NAME, ENT_NOQUOTES, 'UTF-8'), $result[0]);
        self::assertSame($tags[1]['text'], $result[1]);
    }

    private function runNode($script)
    {
        $node = trim((string) @shell_exec(stripos(PHP_OS, 'WIN') === 0 ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('node is not available');
        }
        $process = proc_open(['node', '-'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        return $output;
    }
}
