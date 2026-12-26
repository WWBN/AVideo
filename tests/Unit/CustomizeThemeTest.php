<?php

namespace Tests\Unit\CustomizeTheme;

use PHPUnit\Framework\TestCase;

class AVideoPlugin
{
    public static $settings;

    public static function getObjectDataIfEnabled($name)
    {
        return $name === 'Customize' ? self::$settings : false;
    }
}

class Video
{
    public static $root;

    public static function getStoragePath()
    {
        return self::$root;
    }
}

function getURL($path)
{
    return '/' . $path . '?cache=updated';
}

class CustomizeThemeTest extends TestCase
{
    private function renderLink($theme, $latest = false)
    {
        // Page::getHead() includes the header in a method without a local $customizePlugin.
        $global = ['userBootstrapLatest' => $latest];
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/include/head.php');
        $start = strpos($source, '$customizeTheme =');
        $end = strpos($source, '?>', $start);
        $this->assertNotFalse($start);
        ob_start();
        eval('namespace ' . __NAMESPACE__ . ';' . substr($source, $start, $end - $start));
        return ob_get_clean();
    }

    public function testPageLoadsOnlyAnEnabledNonemptyDefaultThemeStylesheet()
    {
        Video::$root = sys_get_temp_dir() . '/avideo-theme-' . bin2hex(random_bytes(6)) . '/';
        mkdir(Video::$root . 'cache', 0700, true);
        $file = Video::$root . 'cache/custom.css';
        try {
            AVideoPlugin::$settings = (object) ['showCustomCSS' => true];
            touch($file);
            $this->assertStringNotContainsString('custom.css', $this->renderLink('default'));
            file_put_contents($file, 'body {color:#123456}');
            clearstatcache(true, $file);
            $this->assertStringContainsString('/videos/cache/custom.css?cache=updated', $this->renderLink('default'));
            $this->assertStringNotContainsString('custom.css', $this->renderLink('netflix'));
            $this->assertStringNotContainsString('custom.css', $this->renderLink('default', true));
            AVideoPlugin::$settings->showCustomCSS = false;
            $this->assertStringNotContainsString('custom.css', $this->renderLink('default'));
            AVideoPlugin::$settings = false;
            $this->assertStringNotContainsString('custom.css', $this->renderLink('default'));
        } finally {
            unlink($file);
            rmdir(Video::$root . 'cache');
            rmdir(Video::$root);
        }
    }
}
