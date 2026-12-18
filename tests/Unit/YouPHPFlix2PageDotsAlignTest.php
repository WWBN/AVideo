<?php

namespace Tests\Unit\YouPHPFlix2PageDotsFixtures;

class stdClass extends \stdClass
{
}

class PluginAbstract
{
    public $helpers = [];

    protected function addDataObjectHelper($property, $name, $description = '')
    {
        $this->helpers[$property] = ['name' => $name, 'description' => $description];
    }
}

class AVideoPlugin
{
    public static $data;

    public static function getObjectData($name)
    {
        return self::$data;
    }
}

class ObjectYPT
{
    public static $cache = [];
    public static $lastKey;

    public static function getCache($key, $lifetime)
    {
        self::$lastKey = $key;
        return self::$cache[$key] ?? '';
    }
}

class User
{
    public static function isLogged()
    {
        return false;
    }
}

function _session_write_close() {}
function unsetCurrentPage() {}
function getVideoListVisibilityCacheKey() { return 'same-viewer'; }
function isForKidsSet() { return false; }
function TimeLogStart($name) {}
function TimeLogEnd($name, $line) {}

function renderRow($obj, $pluginLoaded = true)
{
    $videos = [];
    $dataFlickirty = new \stdClass();
    $rowSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/YouPHPFlix2/view/row.php');
    ob_start();
    try {
        $rowNamespace = __NAMESPACE__ . ($pluginLoaded ? '' : '\\WithoutPlugin');
        eval('namespace ' . $rowNamespace . ';'
            . 'use function ' . __NAMESPACE__ . '\\TimeLogStart;'
            . 'use function ' . __NAMESPACE__ . '\\TimeLogEnd; ?>' . $rowSource);
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function readCategoryCache($obj)
{
    global $global, $config;
    $previousGlobal = $global;
    $previousGet = $_GET;
    $previousRequest = $_REQUEST;
    $global['systemRootPath'] = dirname(__DIR__, 2) . '/';
    $_GET = $_REQUEST = [];
    AVideoPlugin::$data = $obj;
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/YouPHPFlix2/view/modeFlixCategory.php');
    // Run the real lookup and cache-hit return, without bootstrapping the site or rendering the catalog.
    $source = substr($source, 0, strpos($source, '_ob_start();'));
    $source = preg_replace('/^<\?php\s*/', '', $source);
    $source = preg_replace('/^\s*require_once [^;]+;\s*$/m', '', $source);
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . ';' . $source);
        return ob_get_contents();
    } finally {
        ob_end_clean();
        $global = $previousGlobal;
        $_GET = $previousGet;
        $_REQUEST = $previousRequest;
    }
}

// Runs the production class against the stubs above (no configuration.php, no plugin loader).
$youPHPFlix2Source = file_get_contents(dirname(__DIR__, 2) . '/plugin/YouPHPFlix2/YouPHPFlix2.php');
$youPHPFlix2Source = preg_replace('/^<\?php\s*/', '', $youPHPFlix2Source);
$youPHPFlix2Source = preg_replace('/^require_once [^;]+;\s*$/m', '', $youPHPFlix2Source);
eval('namespace ' . __NAMESPACE__ . ';' . $youPHPFlix2Source);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Unit\YouPHPFlix2PageDotsFixtures\YouPHPFlix2;
use Tests\Unit\YouPHPFlix2PageDotsFixtures\ObjectYPT;
use function Tests\Unit\YouPHPFlix2PageDotsFixtures\renderRow;
use function Tests\Unit\YouPHPFlix2PageDotsFixtures\readCategoryCache;

/**
 * Issue #10673: the Flix carousel page dots are right-aligned; the pageDotsAlign option lets the
 * admin choose left/center/right while keeping the current (right) look as the default.
 */
class YouPHPFlix2PageDotsAlignTest extends TestCase
{
    private static function root()
    {
        return dirname(__DIR__, 2);
    }

    private function objectWithAlign($value)
    {
        $obj = (new YouPHPFlix2())->getEmptyDataObject();
        $obj->pageDotsAlign->value = $value;
        return $obj;
    }

    public function testContinueWatchingIsOptionalAndUsesTheSharedPersonalRowsBeforePaginationReset()
    {
        $plugin = new YouPHPFlix2();
        $this->assertTrue($plugin->getEmptyDataObject()->ContinueWatching);
        $this->assertArrayHasKey('ContinueWatching', $plugin->helpers);
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/YouPHPFlix2/view/modeFlixBody.php');
        $scope = strpos($source, 'galleryIsDiscoveryHome()');
        $this->assertNotFalse($scope);
        $this->assertLessThan(strpos($source, 'unsetCurrentPage()'), $scope);
        $this->assertStringContainsString("galleryPersonalRows(\$obj)['ContinueWatching']", $source);
        $this->assertStringContainsString('data-gallery-row="ContinueWatching"', $source);
        $this->assertStringNotContainsString('videos_statistics', $source);
    }

    public function testOptionDefaultsToTheCurrentRightAlignment()
    {
        $plugin = new YouPHPFlix2();
        $obj = $plugin->getEmptyDataObject();

        $this->assertSame(
            [YouPHPFlix2::PAGE_DOTS_ALIGN_LEFT, YouPHPFlix2::PAGE_DOTS_ALIGN_CENTER, YouPHPFlix2::PAGE_DOTS_ALIGN_RIGHT],
            array_keys($obj->pageDotsAlign->type)
        );
        $this->assertSame(YouPHPFlix2::PAGE_DOTS_ALIGN_RIGHT, $obj->pageDotsAlign->value);
        $this->assertArrayHasKey('pageDotsAlign', $plugin->helpers);
        // Default keeps the markup exactly as before (no extra class).
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass($obj));
    }

    public function testLeftAndCenterAddTheirClass()
    {
        $this->assertSame('flix-page-dots-left', YouPHPFlix2::getPageDotsAlignClass($this->objectWithAlign('left')));
        $this->assertSame('flix-page-dots-center', YouPHPFlix2::getPageDotsAlignClass($this->objectWithAlign('center')));
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass($this->objectWithAlign('right')));
    }

    public function testMissingOrUnknownValuesKeepTheDefault()
    {
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass($this->objectWithAlign('Center')));
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass($this->objectWithAlign('" onclick="x')));
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass($this->objectWithAlign(['center'])));
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass(new \stdClass()));
        $legacy = new \stdClass();
        $legacy->pageDotsAlign = 'center';
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass($legacy));
        $this->assertSame('', YouPHPFlix2::getPageDotsAlignClass(false));
    }

    public function testSharedRowAndStylesheetApplyTheClass()
    {
        $row = file_get_contents(self::root() . '/plugin/YouPHPFlix2/view/row.php');
        $this->assertStringContainsString('YouPHPFlix2::getPageDotsAlignClass($obj)', $row);
        $this->assertMatchesRegularExpression('/class="carousel flix-carousel <\?php echo \$landscape; \?>"/', $row);

        $css = file_get_contents(self::root() . '/plugin/YouPHPFlix2/view/css/style.css');
        $this->assertMatchesRegularExpression('/\.flix-carousel \.flickity-page-dots \{[^}]*justify-content: flex-end;/', $css);
        $this->assertStringContainsString('.flix-carousel.flix-page-dots-left .flickity-page-dots { justify-content: flex-start; }', $css);
        $this->assertStringContainsString('.flix-carousel.flix-page-dots-center .flickity-page-dots { justify-content: center; }', $css);
        // Single-page rows still hide their dots.
        $this->assertStringContainsString('.flix-carousel .flickity-page-dots:has(> :only-child) { display: none; }', $css);
    }

    public function testRenderedCarouselReceivesTheModifierForBothPosterModes()
    {
        foreach ([false, true] as $landscape) {
            foreach (['left', 'center', 'right'] as $align) {
                $obj = $this->objectWithAlign($align);
                $obj->landscapePosters = $landscape;
                $obj->titleLabelOverPoster = true;
                $document = new \DOMDocument();
                $document->loadHTML(renderRow($obj));
                $carousel = $document->getElementsByTagName('div')->item(0);
                $classes = explode(' ', $carousel->getAttribute('class'));
                $this->assertContains('flix-carousel', $classes);
                $this->assertContains($landscape ? 'landscapeTile' : 'rowPortrait', $classes);
                $this->assertContains('title-over-poster', $classes);
                if ($align === 'right') {
                    $this->assertCount(4, $classes);
                } else {
                    $this->assertContains('flix-page-dots-' . $align, $classes);
                }
            }
        }
        $this->assertStringNotContainsString('flix-page-dots-', renderRow(new \stdClass()));
    }

    public function testEmptySharedRowRendersWithoutLoadingYouPHPFlix2()
    {
        $pluginClass = 'Tests\\Unit\\YouPHPFlix2PageDotsFixtures\\WithoutPlugin\\YouPHPFlix2';
        $this->assertFalse(class_exists($pluginClass, false));
        foreach ([false, true] as $landscape) {
            $obj = new \stdClass();
            $obj->landscapePosters = $landscape;
            $document = new \DOMDocument();
            $document->loadHTML(renderRow($obj, false));
            $carousel = $document->getElementsByTagName('div')->item(0);
            $this->assertSame(
                'carousel flix-carousel ' . ($landscape ? 'landscapeTile' : 'rowPortrait'),
                $carousel->getAttribute('class')
            );
        }
        $this->assertFalse(class_exists($pluginClass, false));
    }

    public function testCategoryCacheCannotReuseAnotherAlignmentAfterSettingsChange()
    {
        ObjectYPT::$cache = [];
        try {
            readCategoryCache($this->objectWithAlign('right'));
            $rightKey = ObjectYPT::$lastKey;
            ObjectYPT::$cache[$rightKey] = 'previous right-aligned category HTML';
            $this->assertSame('', readCategoryCache($this->objectWithAlign('center')));
            $centerKey = ObjectYPT::$lastKey;
            $this->assertNotSame($rightKey, $centerKey);
            ObjectYPT::$cache[$centerKey] = 'center-aligned category HTML';
            $this->assertSame('center-aligned category HTML', readCategoryCache($this->objectWithAlign('center')));
            $this->assertSame('', readCategoryCache($this->objectWithAlign('left')));
            $this->assertSame('previous right-aligned category HTML', readCategoryCache(new \stdClass()));
        } finally {
            ObjectYPT::$cache = [];
        }
    }
}
