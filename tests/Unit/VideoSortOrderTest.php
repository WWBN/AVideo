<?php

namespace Tests\Unit\VideoSortOrder;

use PHPUnit\Framework\TestCase;

/**
 * Sort Videos page (view/managerVideosOrganize.php -> objects/videoSaveOrder.json.php).
 * Runs the production methods extracted from objects/video.php against a recording sqlDAL stub.
 */
class Permissions
{
    public static $canAdminVideos = true;

    public static function canAdminVideos()
    {
        return self::$canAdminVideos;
    }
}

class AVideoLog
{
    public static $ERROR = 'error';
}

class sqlDAL
{
    public static $writes = [];
    public static $failOnWrite = 0;
    public static $readSql = '';

    public static function writeSql($sql, $formats = '', $values = [])
    {
        self::$writes[] = [$sql, $values];
        return count(self::$writes) !== self::$failOnWrite;
    }

    public static function readSql($sql, $formats = '', $values = [], $refreshCache = false)
    {
        self::$readSql = $sql;
        return 'res';
    }

    public static function fetchAllAssoc($res)
    {
        return [['id' => 4, 'order' => 1], ['id' => 9, 'order' => 2]];
    }

    public static function close($res) {}
}

class Transaction
{
    public static $events = [];
}

function mysqlBeginTransaction() { Transaction::$events[] = 'begin'; }
function mysqlCommit() { Transaction::$events[] = 'commit'; }
function mysqlRollback() { Transaction::$events[] = 'rollback'; }
function _error_log($msg, $level = '') {}

$videoSortOrderExtract = function ($source, $signature) {
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Missing production method: ' . $signature);
    }
    $method = '';
    $depth = 0;
    foreach (token_get_all('<?php ' . substr($source, $start)) as $index => $token) {
        if ($index === 0) { continue; }
        $text = is_array($token) ? $token[1] : $token;
        $method .= $text;
        if ($text === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;
        } elseif ($text === '}' && --$depth === 0) {
            return $method;
        }
    }
    throw new \RuntimeException('Unclosed production method: ' . $signature);
};

$videoSortOrderSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
eval('namespace ' . __NAMESPACE__ . '; class Video { '
    . $videoSortOrderExtract($videoSortOrderSource, 'static public function resetOrder(')
    // updateOrder() logs a backtrace; the stub _error_log() above keeps it quiet
    . $videoSortOrderExtract($videoSortOrderSource, 'static public function updateOrder(')
    . $videoSortOrderExtract($videoSortOrderSource, 'static public function getVideosWithOrder(')
    . $videoSortOrderExtract($videoSortOrderSource, 'static public function normalizeOrderList(')
    . $videoSortOrderExtract($videoSortOrderSource, 'static public function saveOrderList(')
    . ' }');
unset($videoSortOrderSource, $videoSortOrderExtract);

class VideoSortOrderTest extends TestCase
{
    protected function setUp(): void
    {
        Permissions::$canAdminVideos = true;
        sqlDAL::$writes = [];
        sqlDAL::$failOnWrite = 0;
        sqlDAL::$readSql = '';
        Transaction::$events = [];
    }

    public function testNormalizeDropsInvalidAndRepeatedIdsAndRenumbers(): void
    {
        $list = Video::normalizeOrderList([
            ['videos_id' => '12', 'order' => '3'],
            ['videos_id' => '0', 'order' => '1'],
            ['videos_id' => 'abc', 'order' => '2'],
            'not an item',
            ['videos_id' => '7', 'order' => '1'],
            ['videos_id' => '12', 'order' => '9'],
            ['order' => '4'],
            ['videos_id' => '5', 'order' => '10'],
        ]);

        $this->assertSame([
            ['videos_id' => 7, 'order' => 1],
            ['videos_id' => 12, 'order' => 2],
            ['videos_id' => 5, 'order' => 3],
        ], $list);
    }

    public function testMissingOrEmptyListMeansUnpinEverything(): void
    {
        $this->assertSame([], Video::normalizeOrderList(null));
        $this->assertSame([], Video::normalizeOrderList(''));
        $this->assertSame([], Video::normalizeOrderList([]));

        $this->assertTrue(Video::saveOrderList([]));
        $this->assertCount(1, sqlDAL::$writes);
        $this->assertStringContainsString('SET `order` = NULL', sqlDAL::$writes[0][0]);
        $this->assertSame(['begin', 'commit'], Transaction::$events);
    }

    public function testSaveResetsThenWritesEachPosition(): void
    {
        $this->assertTrue(Video::saveOrderList(Video::normalizeOrderList([
            ['videos_id' => 9, 'order' => 2],
            ['videos_id' => 4, 'order' => 1],
        ])));

        $this->assertStringContainsString('SET `order` = NULL', sqlDAL::$writes[0][0]);
        $this->assertSame([1, 4], sqlDAL::$writes[1][1]);
        $this->assertSame([2, 9], sqlDAL::$writes[2][1]);
        $this->assertSame(['begin', 'commit'], Transaction::$events);
    }

    public function testAFailedWriteRollsEverythingBack(): void
    {
        sqlDAL::$failOnWrite = 2;

        $this->assertFalse(Video::saveOrderList(Video::normalizeOrderList([
            ['videos_id' => 4, 'order' => 1],
            ['videos_id' => 9, 'order' => 2],
        ])));

        $this->assertCount(2, sqlDAL::$writes, 'stops at the first failed write');
        $this->assertSame(['begin', 'rollback'], Transaction::$events);
    }

    public function testOnlyVideoAdminsCanReadOrSave(): void
    {
        Permissions::$canAdminVideos = false;

        $this->assertFalse(Video::saveOrderList([['videos_id' => 4, 'order' => 1]]));
        $this->assertSame([], Video::getVideosWithOrder());
        $this->assertSame([], sqlDAL::$writes);
        $this->assertSame('', sqlDAL::$readSql);
        $this->assertSame([], Transaction::$events);
    }

    public function testPageLoadsEveryPinnedVideoWithoutLimitOrListingFilters(): void
    {
        $rows = Video::getVideosWithOrder();

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('WHERE `order` IS NOT NULL ORDER BY `order` ASC', sqlDAL::$readSql);
        $this->assertStringNotContainsStringIgnoringCase('LIMIT', sqlDAL::$readSql);
    }
}
