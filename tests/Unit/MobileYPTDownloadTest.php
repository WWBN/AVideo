<?php

namespace Tests\MobileYPTDownload;

use PHPUnit\Framework\TestCase;

class PluginAbstract
{
    public $labels = [];

    protected function addDataObjectHelper($key, $name, $help)
    {
        $this->labels[$key] = ['name' => $name, 'description' => $help];
    }
}

class AVideoPlugin
{
    public static $manager;

    public static function getDataObject($name)
    {
        return $name === 'MobileManager' ? self::$manager : false;
    }
}

final class MobileYPTDownloadTest extends TestCase
{
    private const PLAY = 'https://play.google.com/store/apps/details?id=org.example.watch&hl=en';
    private const IOS = 'https://apps.apple.com/us/app/example/id123456789';

    /** @runInSeparateProcess */
    public function testAdminFieldsAndDownloadParameters(): void
    {
        require_once APP_ROOT . '/admin/functions.php';
        require_once APP_ROOT . '/plugin/MobileYPT/AppDownload.php';
        $helpers = file_get_contents(APP_ROOT . '/objects/functions.php');
        self::assertSame(1, preg_match('/^function isValidURL\(\$url\).*?^\}/ms', $helpers, $matches));
        eval($matches[0]);
        $source = file_get_contents(APP_ROOT . '/plugin/MobileYPT/MobileYPT.php');
        eval('namespace ' . __NAMESPACE__ . '; use stdClass; use MobileYPTAppDownload; '
            . substr($source, strpos($source, 'class MobileYPT')));
        $plugin = new MobileYPT();
        $defaults = $plugin->getEmptyDataObject();
        $form = jsonToFormElements($defaults, [], $plugin->labels);
        $input = [
            'androidAppName' => 'News & Sports',
            'androidAppUrl' => self::PLAY,
            'iosAppName' => 'Sports TV',
            'iosAppUrl' => self::IOS,
        ];
        foreach ($input as $key => $value) {
            self::assertSame('', $defaults->$key);
            self::assertArrayHasKey($key, $form);
        }
        self::assertSame([], MobileYPT::getAppDownloadParameters($defaults));
        AVideoPlugin::$manager = (object) [
            'playStoreApp' => 'https://play.google.com/store/apps/details?id=ypt.livestreamer',
            'appleStoreApp' => 'https://apps.apple.com/us/app/youphptube/id1337322357',
        ];
        self::assertSame([], MobileYPT::getAppDownloadParameters((object) []));
        AVideoPlugin::$manager->playStoreApp = self::PLAY;
        AVideoPlugin::$manager->appleStoreApp = self::IOS;
        self::assertSame(['androidAppUrl' => self::PLAY, 'iosAppUrl' => self::IOS], MobileYPT::getAppDownloadParameters($defaults));
        AVideoPlugin::$manager->playStoreApp = 'https://play.google.com/store/apps/details?id=org.example.other';
        $saved = applyAdminPluginValues($defaults, $input, array_keys($input), 'MobileYPT');
        self::assertEquals($input, MobileYPT::getAppDownloadParameters($saved));
        $saved->iosAppUrl = '';
        self::assertEquals($input, MobileYPT::getAppDownloadParameters($saved));
        foreach ([
            ['androidAppUrl', self::IOS],
            ['iosAppUrl', self::PLAY],
            ['androidAppUrl', 'https://play.google.com.example.org/store/apps/details?id=org.example.tv'],
            ['iosAppUrl', 'https://example.org/'],
            ['androidAppName', str_repeat('a', 65)],
        ] as [$key, $value]) {
            self::assertFalse(validateAdminPluginValue('MobileYPT', $key, '', $value, $error));
            self::assertNotEmpty($error);
        }
    }
}
