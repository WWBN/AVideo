<?php

namespace Tests\Security\PpvCreatorUserList;

use PHPUnit\Framework\TestCase;

class Permissions
{
    public static function canAdminUsers() { return false; }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return $name === 'PayPerView'; }
}

class PayPerView
{
    public static $creator = false;
    public static $support = false;
    public static function canSearchInfo() { return self::$support; }
    public static function canSeePPVManagementInfo() { return self::$creator || self::$support; }
}

$source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php'));
$start = strpos($source, 'function canAdminUsers()');
eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, strpos($source, "\n}", $start) + 2 - $start));

/** canAdminUsers() opens the full user list of objects/users.json.php (e-mail, phone, address). */
class PpvCreatorUserListTest extends TestCase
{
    public function testAPlanCreatorIsNotAUsersAdmin()
    {
        PayPerView::$creator = true;
        PayPerView::$support = false;
        $this->assertFalse(canAdminUsers());
    }

    public function testTheSearchUsersPermissionStillOpensTheList()
    {
        PayPerView::$creator = false;
        PayPerView::$support = true;
        $this->assertTrue(canAdminUsers());
    }
}
