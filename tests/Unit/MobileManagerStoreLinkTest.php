<?php

namespace Tests\MobileManagerStoreLink;

use PHPUnit\Framework\TestCase;

class PluginAbstract
{
    public $saved;

    public function getDataObject()
    {
        return (object) array_merge((array) $this->getEmptyDataObject(), $this->saved);
    }
}

final class MobileManagerStoreLinkTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/MobileManager/MobileManager.php');
        eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . substr($source, strpos($source, 'class MobileManager')));
    }

    public function testNewAndSavedStoreLinks(): void
    {
        $plugin = new MobileManager();
        $store = 'https://play.google.com/store/apps/details?id=';
        $current = $store . 'ypt.livestreamer';
        self::assertSame($current, $plugin->getEmptyDataObject()->playStoreApp);

        foreach (['mobile.streamphp.com', 'platform.avideo.com', 'ypt.media'] as $package) {
            $plugin->saved = ['playStoreApp' => $store . $package];
            self::assertSame($current, $plugin->getDataObject()->playStoreApp);
        }

        foreach (['', $store . 'com.example.branded', $store . 'mobile.youphptube.com', $current] as $url) {
            $plugin->saved = ['playStoreApp' => $url, 'appleStoreApp' => 'https://example.org/ios'];
            $settings = $plugin->getDataObject();
            self::assertSame($url, $settings->playStoreApp);
            self::assertSame('https://example.org/ios', $settings->appleStoreApp);
        }
    }
}
