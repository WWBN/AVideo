<?php

namespace Tests\Unit\UserNotificationTime;

use PHPUnit\Framework\TestCase;

class ObjectYPT
{
    public static function isTableInstalled() { return true; }
}

class sqlDAL
{
    public static $sql;
    public static function readSql($sql, $types, $values) { self::$sql = $sql; return true; }
    public static function close($result) {}
    public static function fetchAllAssoc($result)
    {
        $rows = [['id' => 2, 'created' => '2026-01-01 01:15:00'], ['id' => 1, 'created' => null]];
        if (preg_match('/UNIX_TIMESTAMP\(created\) AS created_unix/i', self::$sql)) {
            $rows[0]['created_unix'] = strtotime('2026-01-01 01:15:00 UTC');
            $rows[1]['created_unix'] = null;
        }
        return $rows;
    }
}

$notificationSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/UserNotifications/Objects/User_notifications.php');
eval('namespace ' . __NAMESPACE__ . '; ' . substr($notificationSource, strpos($notificationSource, 'class User_notifications')));

class UserNotificationTimeTest extends TestCase
{
    public function testNotificationTimeUsesTheDatabaseInstantAcrossMidnight(): void
    {
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('America/Sao_Paulo');
            $rows = User_notifications::getAllForUsers_id(7);
            $this->assertSame([1, 2], array_column($rows, 'id'));
            $this->assertNull($rows[0]['created']);
            $this->assertNull($rows[0]['created_unix']);
            // created keeps the stored database value for API clients; created_unix carries the instant
            $this->assertSame('2026-01-01 01:15:00', $rows[1]['created']);
            $this->assertSame(strtotime('2026-01-01 01:15:00 UTC'), $rows[1]['created_unix']);
            date_default_timezone_set('UTC');
            $rows = User_notifications::getAllForUsers_id(7, 10, false);
            $this->assertSame('2026-01-01 01:15:00', $rows[0]['created']);
            $this->assertSame(strtotime('2026-01-01 01:15:00 UTC'), $rows[0]['created_unix']);
            $this->assertSame('UTC', date_default_timezone_get());
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
