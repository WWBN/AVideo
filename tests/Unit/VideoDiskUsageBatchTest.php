<?php

namespace Tests\Unit\VideoDiskUsageBatch;

use PHPUnit\Framework\TestCase;

/**
 * "Update all videos disk usage" (objects/videoUpdateUsage.json.php) measures video/audio in batches.
 * Runs the production query methods extracted from objects/video.php against a recording sqlDAL stub.
 */
class sqlDAL
{
    public static $calls = [];
    public static $rows = [];

    public static function readSql($sql, $formats = '', $values = [], $refreshCache = false)
    {
        self::$calls[] = [$sql, $formats, $values, $refreshCache];
        return 'res';
    }

    public static function fetchAllAssoc($res) { return self::$rows; }
    public static function fetchAssoc($res) { return ['total' => '1234']; }
    public static function close($res) {}
}

$videoDiskUsageExtract = function ($source, $signature) {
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

$videoDiskUsageSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
eval('namespace ' . __NAMESPACE__ . '; class Video { '
    . $videoDiskUsageExtract($videoDiskUsageSource, 'public static function getIdsWithMeasurableFilesize(')
    . $videoDiskUsageExtract($videoDiskUsageSource, 'public static function getTotalWithMeasurableFilesize(')
    . ' }');
unset($videoDiskUsageSource, $videoDiskUsageExtract);

class VideoDiskUsageBatchTest extends TestCase
{
    protected function setUp(): void
    {
        sqlDAL::$calls = [];
        sqlDAL::$rows = [];
    }

    public function testBatchContinuesAfterTheLastIdInsteadOfAnOffset(): void
    {
        sqlDAL::$rows = [['id' => '26'], ['id' => '31']];

        $this->assertSame([26, 31], Video::getIdsWithMeasurableFilesize('25', 25));

        [$sql, $formats, $values, $refreshCache] = sqlDAL::$calls[0];
        $this->assertStringContainsString("type IN ('video', 'audio') AND id > ? ORDER BY id ASC LIMIT ?", $sql);
        $this->assertSame('ii', $formats);
        $this->assertSame([25, 25], $values);
        $this->assertTrue($refreshCache, 'a batch must not reuse the per-request query cache');
    }

    public function testWithoutLimitEveryMeasurableVideoIsReturned(): void
    {
        Video::getIdsWithMeasurableFilesize();

        [$sql, $formats, $values] = sqlDAL::$calls[0];
        $this->assertStringNotContainsStringIgnoringCase('LIMIT', $sql, 'the old endpoint stopped at 1000 rows');
        $this->assertSame('i', $formats);
        $this->assertSame([0], $values);
    }

    public function testInvalidCursorValuesAreClamped(): void
    {
        Video::getIdsWithMeasurableFilesize(-9, -3);

        $this->assertSame([0, 1], sqlDAL::$calls[0][2]);
    }

    public function testTotalCountsOnlyMeasurableTypes(): void
    {
        $this->assertSame(1234, Video::getTotalWithMeasurableFilesize());
        $this->assertStringContainsString("WHERE type IN ('video', 'audio')", sqlDAL::$calls[0][0]);
    }
}
