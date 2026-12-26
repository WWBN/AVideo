<?php

namespace Tests\Security\LiveLinkGroupLookup;

use PHPUnit\Framework\TestCase;

/** livelinks_has_users_groups has two groups for link 4. Applies the LIMIT and rejects unknown columns like MySQL. */
class sqlDAL
{
    public static function readSql($sql, $formats = '', $values = [])
    {
        if (strpos($sql, '`title`') !== false) {
            return false;
        }
        $rows = $values === [4] ? [['id' => 11], ['id' => 12]] : [];
        return preg_match('/LIMIT (\d+), (\d+)/', $sql, $limit) ? array_slice($rows, (int) $limit[1], (int) $limit[2]) : $rows;
    }
    public static function fetchAllAssoc($result) { return $result ?: []; }
    public static function close($result) {}
}
class User
{
    public static function isAdmin() { return false; }
    public static function userGroupsMatch($groups, $users_id) { return $users_id === 8 && in_array(11, $groups, true); }
}
function getCurrentPage() { return intval($_REQUEST['current'] ?? 1); }
function getRowCount() { return intval($_REQUEST['rowCount'] ?? 10); }
function xss_esc($text) { return $text; }

/** The groups of a Live Link decide who may see it, so the request's own search or paging must not filter them. */
class LiveLinkGroupLookupTest extends TestCase
{
    private $saved;

    private static function extract($file, $signature)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
        $start = strpos($source, $signature);
        self::assertNotFalse($start, "missing {$signature}");
        $depth = 0;
        for ($i = strpos($source, '{', $start); $i < strlen($source); $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return substr($source, $start, $i - $start + 1);
            }
        }
        self::fail("unbalanced {$signature}");
    }

    public static function setUpBeforeClass(): void
    {
        if (class_exists(__NAMESPACE__ . '\\LiveLinks', false)) {
            return;
        }
        $object = 'objects/Object.php';
        $table = 'plugin/LiveLinks/Objects/LiveLinksTable.php';
        eval('namespace ' . __NAMESPACE__ . ';
            class LiveLinksTable {
                const STATUS_ACTIVE = "a";
                public function __construct($id) {}
                public function getUsers_id() { return 3; }
                public function getStatus() { return self::STATUS_ACTIVE; }
                static function isTableInstalled($name = "") { return true; }
                static function getSearchFieldsNames() { return ["title", "description"]; }
                ' . self::extract($object, 'public static function getSqlFromPost(')
                . self::extract($object, 'public static function getSqlOrderByFromPost(')
                . self::extract($object, 'public static function getSqlLimit(')
                . self::extract($object, 'public static function getSqlDateFilter(')
                . self::extract($object, 'public static function getSqlSearchFromPost(')
                . self::extract($table, 'static public function userGroupsMatch(')
                . self::extract($table, 'static function getUserGorups(')
                . self::extract($table, 'static function getUserGorupsIds(') . '
            }
            class LiveLinks {
                ' . self::extract('plugin/LiveLinks/LiveLinks.php', 'static function userCanWatch(') . '
            }');
    }

    protected function setUp(): void
    {
        $this->saved = [$_GET, $_POST, $_REQUEST, $GLOBALS['global'] ?? null];
        $GLOBALS['global'] = ['mysqli' => new class { public function real_escape_string($text) { return addslashes($text); } }];
    }

    protected function tearDown(): void
    {
        list($_GET, $_POST, $_REQUEST, $GLOBALS['global']) = $this->saved;
    }

    public function testRequestSearchAndPagingDoNotHideTheGroups()
    {
        foreach ([[], ['current' => 2], ['q' => 'news'], ['current' => 1, 'rowCount' => 1]] as $request) {
            foreach ([8 => true, 7 => false, 0 => false] as $users_id => $allowed) {
                $_POST = [];
                $_GET = $_REQUEST = $request;
                $this->assertSame($allowed, LiveLinks::userCanWatch($users_id, 4), json_encode($request) . " user {$users_id}");
            }
            $this->assertSame([11, 12], LiveLinksTable::getUserGorupsIds(4), json_encode($request));
            $this->assertTrue(LiveLinks::userCanWatch(0, 5), 'a link without groups stays public');
        }
    }
}
