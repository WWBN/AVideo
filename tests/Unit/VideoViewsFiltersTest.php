<?php

namespace Tests\Unit\VideoViewsFilters;

use PHPUnit\Framework\TestCase;

class VideoViewsFiltersTest extends TestCase
{
    private static $class;

    public static function setUpBeforeClass(): void
    {
        $source = str_replace("\r\n", "\n", file_get_contents(APP_ROOT . '/objects/video_statistic.php'));
        $start = strpos($source, '    const VIEWER_USERS');
        $code = substr($source, $start, strpos($source, '    /** Devices that watched', $start) - $start);
        self::$class = get_class(eval('namespace ' . __NAMESPACE__ . "; return new class { {$code} public static function sql(\$filters) { return self::getViewsFiltersSQL(\$filters); } };"));
    }

    protected function tearDown(): void
    {
        $_REQUEST = [];
    }

    private function filters(array $request)
    {
        $_REQUEST = $request;
        return self::$class::getViewsFilters();
    }

    public function testInvalidValuesAreIgnored(): void
    {
        $expected = ['utcOffset' => 0];
        $this->assertSame($expected, $this->filters([]));
        $this->assertSame($expected, $this->filters(['dateFrom' => "2026-01-01' OR 1=1", 'dateTo' => '2026-02-31', 'viewer' => 'admin', 'app' => ['x'], 'utcOffset' => 'abc']));
        $this->assertSame(['utcOffset' => 50400], $this->filters(['utcOffset' => '999999', 'dateFrom' => ['2026-01-01']]));
    }

    public function testDatesAreWholeDaysOfTheBrowserTimeZone(): void
    {
        [$sql, $formats, $values] = self::$class::sql($this->filters(['dateFrom' => '2026-12-01', 'dateTo' => '2026-12-01', 'utcOffset' => '-10800']));
        $this->assertSame('iiii', $formats);
        $midnight = gmmktime(0, 0, 0, 12, 1, 2026);
        $this->assertSame([-10800, $midnight, -10800, $midnight + 86400], $values);
        $this->assertSame(4, substr_count($sql, '?'));
    }

    public function testDeviceIsAlwaysAParameter(): void
    {
        $app = "x' OR '1'='1";
        [$sql, $formats, $values] = self::$class::sql($this->filters(['app' => $app, 'viewer' => 'guests']));
        $this->assertStringNotContainsString($app, $sql);
        $this->assertSame(['s', [$app]], [$formats, $values]);
        $this->assertStringContainsString('vs.users_id IS NULL', $sql);
        $this->assertSame([" AND (vs.app IS NULL OR vs.app = '') ", '', []], self::$class::sql($this->filters(['app' => '-'])));
    }
}
