<?php
namespace Tests\Unit\HistoryList;

use PHPUnit\Framework\TestCase;

class ObjectYPT
{
    public static function isTableInstalled() { return true; }
    public static function getSqlDateFilter($alias) { return " AND YEAR($alias.created) = 2026 "; }
    public static function getSqlOrderByFromPost() { return ' ORDER BY title ASC '; }
    public static function getSqlLimit() { return ' LIMIT 10, 10 '; }
}

class BootGrid
{
    public static function getSqlSearchFromPost($fields)
    {
        return " AND " . $fields[0] . " LIKE '%academy%' ";
    }
}

class sqlDAL
{
    public static $sql;
    public static function readSql($sql) { self::$sql = $sql; return true; }
    public static function fetchAllAssoc($res) { return []; }
    public static function fetchAssoc($res) { return ['total' => '3']; }
    public static function close($res) {}
}

$source = file_get_contents(dirname(__DIR__, 2) . '/plugin/VideosStatistics/Objects/Statistics.php');
eval('namespace ' . __NAMESPACE__ . ';' . substr($source, strpos($source, 'class Statistics extends')));

class HistoryListTest extends TestCase
{
    public function testSearchIsSharedByRowsAndFilteredCount()
    {
        Statistics::getAllVideoStatistics(17);
        $list = sqlDAL::$sql;
        $this->assertSame(3, Statistics::getTotalVideoStatistics(17));
        foreach ([$list, sqlDAL::$sql] as $query) {
            $this->assertStringContainsString('JOIN videos v ON vs.videos_id = v.id', $query);
            $this->assertStringContainsString('vs.users_id = 17', $query);
            $this->assertStringContainsString("v.title LIKE '%academy%'", $query);
            $this->assertStringContainsString('YEAR(vs.created)', $query);
        }
        $this->assertStringContainsString('LIMIT 10, 10', $list);
        $this->assertStringNotContainsString('LIMIT', sqlDAL::$sql);
    }

    public function testUnfilteredCountStillBelongsToTheCurrentUser()
    {
        Statistics::getTotalVideoStatistics(17, false);
        $this->assertStringContainsString('vs.users_id = 17', sqlDAL::$sql);
        $this->assertStringNotContainsString('LIKE', sqlDAL::$sql);
        $this->assertStringNotContainsString('JOIN videos', sqlDAL::$sql);
    }

    public function testSharedHeaderKeepsButtonsAndEscapesPlainTitles()
    {
        require_once dirname(__DIR__, 2) . '/objects/Page.php';
        $html = \Page::getPanelHeader('Video & <Test>', 'fas fa-film', '<button>Save</button>', true);
        $this->assertStringContainsString('<h2 class="content-heading">', $html);
        $this->assertStringContainsString('Video &amp; &lt;Test&gt;', $html);
        $this->assertStringContainsString('<div class="content-toolbar"><button>Save</button></div>', $html);
        $this->assertStringNotContainsString('content-toolbar', \Page::getPanelHeader('Title', 'fas fa-film'));
    }
}
