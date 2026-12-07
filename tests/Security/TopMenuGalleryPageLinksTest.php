<?php

namespace Tests\TopMenuGalleryPageLinks;

use PHPUnit\Framework\TestCase;

class Menu
{
    public static $typeActionMenu = 3;
    public static $typeActionMenuCustomURL = 4;
    public static $typeActionMenuCustomURLForLoggedUsers = 5;
    public static $typeActionMenuCustomURLForUsersThatCanWatchVideo = 6;
    public static $typeActionMenuCustomURLForUsersThatCanNotWatchVideo = 7;

    public static function getAllActive($type)
    {
        return [['id' => $type * 10]];
    }
}

class MenuItem
{
    public static $requestedMenus = [];

    public static function getAllFromMenu($menuId, $activeOnly)
    {
        self::$requestedMenus[] = [$menuId, $activeOnly];
        // Video 999 shares its ID with an inactive menu. Its item must never be linked.
        return [[
            'id' => $menuId + 1,
            'title' => 'Page ' . $menuId,
            'icon' => '',
            'finalURL' => '/plugin/TopMenu/?id=' . ($menuId + 1),
            'target' => '',
        ]];
    }
}

class User
{
    public static $logged;
    public static $canWatch;
    public static $canWatchVideoIds = [];
    public static function isLogged() { return self::$logged; }
    public static function canWatchVideo($id)
    {
        self::$canWatchVideoIds[] = $id;
        return self::$canWatch;
    }
}

class TopMenu
{
    public static $requestedVideoURLs = [];

    public static function getVideoMenuURL($videoId, $itemId)
    {
        self::$requestedVideoURLs[] = [$videoId, $itemId];
        return '/video-option/' . $videoId . '/' . $itemId;
    }
}

function getVideos_id() { return 999; }
function __($text) { return $text; }

class TopMenuGalleryPageLinksTest extends TestCase
{
    public static function viewers()
    {
        // The last value is the $videos_id given to TopMenu::getGalleryActionButton() (one call per gallery card);
        // null means none was given and the page video (getVideos_id() = 999) is used.
        return [
            'anonymous' => [false, true, [30, 40], null],
            'logged with access' => [true, true, [30, 40, 50, 60], null],
            'logged without access' => [true, false, [30, 40, 50, 70], null],
            'anonymous, gallery card' => [false, true, [30, 40], 555],
            'logged with access, gallery card' => [true, true, [30, 40, 50, 60], 555],
            'logged without access, gallery card' => [true, false, [30, 40, 50, 70], 555],
        ];
    }

    /** @dataProvider viewers */
    public function testGalleryUsesMenuIdsForItemsAndVideoIdForCustomURLs($logged, $canWatch, $menuIds, $cardVideoId)
    {
        User::$logged = $logged;
        User::$canWatch = $canWatch;
        User::$canWatchVideoIds = [];
        MenuItem::$requestedMenus = [];
        TopMenu::$requestedVideoURLs = [];
        $expectedVideoId = $cardVideoId ?? 999;
        if ($cardVideoId !== null) {
            $videos_id = $cardVideoId;
        }
        $global = ['systemRootPath' => dirname(__DIR__, 2) . '/'];
        $source = file_get_contents($global['systemRootPath'] . 'plugin/TopMenu/actionButtonGallery.php');
        // Execute the actual renderer, replacing only its bootstrap dependencies with the stubs above.
        $source = preg_replace('/^\s*require_once[^;]*;\s*$/m', '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
        } finally {
            $html = ob_get_clean();
        }
        $this->assertSame(array_map(static function ($id) { return [$id, true]; }, $menuIds), MenuItem::$requestedMenus);
        $this->assertStringContainsString('href="/plugin/TopMenu/?id=31"', $html);
        $this->assertStringNotContainsString('id=1000', $html);
        $expectedVideoURLs = [];
        foreach (array_slice($menuIds, 1) as $menuId) {
            $expectedVideoURLs[] = [$expectedVideoId, $menuId + 1];
            $this->assertStringContainsString('href="/video-option/' . $expectedVideoId . '/' . ($menuId + 1) . '"', $html);
        }
        $this->assertSame($expectedVideoURLs, TopMenu::$requestedVideoURLs);
        // the watch-permission sections are decided for the same video as the links
        $this->assertNotEmpty(User::$canWatchVideoIds);
        $this->assertSame([$expectedVideoId], array_values(array_unique(User::$canWatchVideoIds)));
    }
}
