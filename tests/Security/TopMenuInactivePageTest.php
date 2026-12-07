<?php

namespace Tests\TopMenuInactivePage;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-m6fv-2j96-39j2: plugin/TopMenu/index.php (also reached through /menu/<slug> via seo.php)
 * rendered any menu item, including inactive items and items of inactive menus.
 *
 * The test runs the real PHP block that index.php executes before any output, with the real
 * Menu and MenuItem classes (from plugin/TopMenu/Objects) on top of a row fixture that loads
 * rows the same way ObjectYPT::load() does. User, AVideoPlugin and forbiddenPage() are stubs.
 */
class Fixture
{
    public static $admin = false;
    public static $pluginEnabled = true;
    public static $rows = [];
}

class ObjectYPT
{
    public function __construct($id = "", $refreshCache = false)
    {
        if (!empty($id)) {
            $this->load($id, $refreshCache);
        }
    }

    public function load($id, $refreshCache = false)
    {
        $row = Fixture::$rows[static::getTableName()][intval($id)] ?? null;
        if (empty($row)) {
            return false;
        }
        foreach ($row as $key => $value) {
            @$this->$key = $value;
        }
        return true;
    }
}

class User
{
    public static function isAdmin() { return Fixture::$admin; }
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name) { return ($name === 'TopMenu' && Fixture::$pluginEnabled) ? new \stdClass() : false; }
}

function forbiddenPage($message = '', $logMessage = false) { throw new \RuntimeException('forbidden: ' . $message); }

class TopMenuInactivePageTest extends TestCase
{
    private static function root()
    {
        return dirname(__DIR__, 2);
    }

    /** Loads the real Menu/MenuItem class bodies into this namespace, without their bootstrap includes. */
    public static function setUpBeforeClass(): void
    {
        if (class_exists(__NAMESPACE__ . '\\MenuItem', false)) {
            return;
        }
        foreach (['Menu', 'MenuItem'] as $class) {
            $source = file_get_contents(self::root() . "/plugin/TopMenu/Objects/{$class}.php");
            $source = preg_replace('/^<\?php/', '', $source);
            $source = preg_replace('/^\s*require_once[^;]*;\s*$/m', '', $source);
            eval('namespace ' . __NAMESPACE__ . '; ' . $source);
        }
    }

    protected function setUp(): void
    {
        Fixture::$admin = false;
        Fixture::$pluginEnabled = true;
        Fixture::$rows = [
            'topMenu' => [
                1 => ['id' => 1, 'menuName' => 'Main', 'status' => 'active'],
                2 => ['id' => 2, 'menuName' => 'Hidden menu', 'status' => 'inactive'],
            ],
            'topMenu_items' => [
                10 => ['id' => 10, 'title' => 'About', 'topMenu_id' => 1, 'status' => 'active', 'url' => '', 'text' => '<p>About us</p>'],
                11 => ['id' => 11, 'title' => 'Draft', 'topMenu_id' => 1, 'status' => 'inactive', 'url' => '', 'text' => '<p>Draft text</p>'],
                12 => ['id' => 12, 'title' => 'In hidden menu', 'topMenu_id' => 2, 'status' => 'active', 'url' => '', 'text' => '<p>Hidden menu text</p>'],
                13 => ['id' => 13, 'title' => 'Embedded', 'topMenu_id' => 1, 'status' => 'active', 'url' => 'iframe:https://example.test/page', 'text' => ''],
                14 => ['id' => 14, 'title' => 'Orphan', 'topMenu_id' => 99, 'status' => 'active', 'url' => '', 'text' => '<p>Orphan text</p>'],
                15 => ['id' => 15, 'title' => 'Hidden embed', 'topMenu_id' => 1, 'status' => 'inactive', 'url' => 'iframe:https://example.test/hidden', 'text' => ''],
            ],
        ];
    }

    /** The PHP block index.php runs before its first output. */
    private static function preludeSource()
    {
        $source = file_get_contents(self::root() . '/plugin/TopMenu/index.php');
        $start = strpos($source, '$menuItem = new MenuItem(');
        $end = strpos($source, '?>', (int) $start);
        if ($start === false || $end === false) {
            throw new \LogicException('index.php layout changed');
        }
        return substr($source, $start, $end - $start);
    }

    /** Runs the prelude for ?id=$id; returns the loaded item and the URL index.php would render. */
    private function openPage($id, $omitId = false)
    {
        $savedGet = $_GET;
        try {
            $_GET = $omitId ? [] : ['id' => $id];
            $menuItem = null;
            $url = null;
            ob_start();
            try {
                eval('namespace ' . __NAMESPACE__ . '; ' . self::preludeSource());
            } finally {
                $output = ob_get_clean();
            }
            $this->assertSame('', $output, 'index.php must not print anything before the check');
            return ['item' => $menuItem, 'url' => $url];
        } finally {
            $_GET = $savedGet;
        }
    }

    private function assertRefused($id)
    {
        try {
            $page = $this->openPage($id);
            $this->fail('index.php rendered item ' . var_export($id, true) . ': ' . var_export($page['item'] ? $page['item']->getTitle() : null, true));
        } catch (\RuntimeException $e) {
            $this->assertSame('forbidden: Page not found', $e->getMessage());
        }
    }

    public function testActiveItemOfActiveMenuIsShownToVisitors()
    {
        $page = $this->openPage(10);
        $this->assertSame('About', $page['item']->getTitle());
        $this->assertSame('<p>About us</p>', $page['item']->getText());
    }

    public function testActiveIframeItemOfActiveMenuIsShownToVisitors()
    {
        $page = $this->openPage(13);
        $this->assertSame('iframe:https://example.test/page', $page['url']);
    }

    public function testInactiveItemIsRefusedToVisitors()
    {
        $this->assertRefused(11);
    }

    public function testInactiveIframeItemIsRefusedToVisitors()
    {
        $this->assertRefused(15);
    }

    public function testActiveItemOfInactiveMenuIsRefusedToVisitors()
    {
        $this->assertRefused(12);
    }

    public function testItemWhoseMenuDoesNotExistIsRefused()
    {
        $this->assertRefused(14);
    }

    public function testMissingItemIsRefused()
    {
        $this->assertRefused(404);
        $this->assertRefused('');
    }

    public function testDisabledPluginIsRefused()
    {
        Fixture::$pluginEnabled = false;
        $this->assertRefused(10);
    }

    public function testAbsentIdIsRefusedWithoutAWarning()
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('forbidden: Page not found');
        $this->openPage(null, true);
    }

    public function testAdminCanPreviewHiddenItems()
    {
        Fixture::$admin = true;
        $this->assertSame('Draft', $this->openPage(11)['item']->getTitle());
        $this->assertSame('In hidden menu', $this->openPage(12)['item']->getTitle());
        $this->assertSame('iframe:https://example.test/hidden', $this->openPage(15)['url']);
    }

    public function testCheckRunsBeforeThePageHead()
    {
        $source = file_get_contents(self::root() . '/plugin/TopMenu/index.php');
        $check = strpos($source, "forbiddenPage(");
        $this->assertNotFalse($check);
        $this->assertLessThan(strpos($source, 'view/include/head.php'), $check);
        $this->assertLessThan(strpos($source, '<!DOCTYPE html>'), $check);
    }

    public function testSeoRouteReusesIndexPhp()
    {
        $seo = file_get_contents(self::root() . '/plugin/TopMenu/seo.php');
        $this->assertStringContainsString("\$_GET['id']=\$id;", $seo);
        $this->assertStringContainsString("plugin/TopMenu/index.php", $seo);
    }

    /**
     * Source check only (the query needs a database): slugs are rebuilt from titles, so an inactive
     * item can share the slug of an active one; the slug must resolve to the public item first or
     * visitors following the active item's /menu/<slug> link would be refused.
     */
    public function testSeoSlugPrefersThePublicItem()
    {
        $source = file_get_contents(self::root() . '/plugin/TopMenu/TopMenu.php');
        $start = strpos($source, 'function getidBySeoUrl(');
        $this->assertNotFalse($start);
        $method = substr($source, $start, strpos($source, 'function getPermissionsOptions(', $start) - $start);
        $this->assertStringContainsString("LEFT JOIN topMenu m ON m.id = i.topMenu_id", $method);
        $this->assertStringContainsString("ORDER BY (i.status = 'active' AND m.status = 'active') DESC, i.id ASC LIMIT 1", $method);
        $this->assertStringNotContainsString("i.status = 'active' AND", substr($method, 0, strpos($method, 'ORDER BY')), 'inactive items must still resolve for the admin preview');
    }
}
