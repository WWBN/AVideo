<?php

namespace Tests\Unit\FixTimezone;

use PHPUnit\Framework\TestCase;

class sqlDAL
{
    public static $row;
    public static function readSql($sql) { return $sql; }
    public static function fetchAssoc($sql)
    {
        $row = self::$row;
        if (!str_contains($sql, '@@session.time_zone')) {
            unset($row['session_zone']);
        }
        return $row;
    }
    public static function close($result) {}
}

class FixTimezoneTest extends TestCase
{
    /** The expected name when this PHP was built without the old timezone names. */
    private static function available($zone, $otherwise)
    {
        return in_array($zone, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true) ? $zone : $otherwise;
    }

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php');
        preg_match('/^function getTimezoneIdentifier\(.*?^function getSystemTimezone\(.*?^\}/ms', $source, $match);
        eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);
        preg_match('/^function convertDateFromToTimezone\(.*?^\}/ms', $source, $match);
        eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);

        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functionsMySQL.php');
        preg_match('/^function getDatabaseClock\(.*?^function getDatabaseTime\(.*?^\}/ms', $source, $match);
        eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);

        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/Object.php');
        preg_match('/^    public static function setGlobalTimeZone\(.*?^    \}/ms', $source, $match);
        eval('namespace ' . __NAMESPACE__ . '; function object_to_array($o) { return (array) $o; } class BrowserTimezone {' . $match[0] . '}');
    }

    /** Ubuntu 24.04+ PHP reads the system timezone files, which lack the old names. */
    public function testOldZoneNamesResolveWhenPhpDoesNotHaveThem(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php');
        preg_match('/^function getTimezoneIdentifier\(.*?(?=^function getSystemTimezone\()/ms', $source, $match);
        preg_match('/^function convertDateFromToTimezone\(.*?^\}/ms', $source, $convert);
        $namespace = __NAMESPACE__ . '\SystemTzdata';
        eval('namespace ' . $namespace . '; function timezone_identifiers_list() {
            return ["UTC", "Asia/Kolkata", "Asia/Ho_Chi_Minh", "America/Argentina/Buenos_Aires", "Asia/Jerusalem"];
        } ' . $match[0] . $convert[0]);
        $fix = $namespace . '\fixTimezone';
        $this->assertSame('Asia/Kolkata', $fix('IST', 19800));
        $this->assertSame('Asia/Kolkata', $fix('Asia/Calcutta'));
        $this->assertSame('Asia/Ho_Chi_Minh', $fix('asia/saigon'));
        $this->assertSame('+09:00', $fix('JST', 32400));
        $this->assertSame('UTC', $fix('JST'));
        $convertDate = $namespace . '\convertDateFromToTimezone';
        $this->assertSame('2026-07-01 06:30:00', $convertDate('2026-07-01 12:00', 'Asia/Calcutta', 'UTC'));
        $this->assertSame('2026-07-01 15:00:00', $convertDate('2026-07-01 12:00', 'America/Buenos_Aires', 'UTC'));
    }

    public function testDatabaseDatesUseTheSessionZoneUnlessItIsSystem(): void
    {
        global $_getDatabaseClock, $_getDatabaseTimezoneName, $_getDatabaseTime;
        $saved = [$_getDatabaseClock, $_getDatabaseTimezoneName, $_getDatabaseTime];
        try {
            foreach ([
                ['+05:30', 'UTC', 19800, '+05:30'],
                ['America/New_York', 'UTC', -18000, 'America/New_York'],
                ['america/new_york', 'UTC', -18000, 'America/New_York'],
                ['EST', 'UTC', -18000, 'EST'],
                ['mst', 'UTC', -25200, 'MST'],
                ['SYSTEM', 'IST', 19800, self::available('Asia/Calcutta', 'Asia/Kolkata')],
                ['SYSTEM', 'GMT', 3600, '+01:00'],
                ['SYSTEM', '-03', -14400, '-04:00'],
                ['SYSTEM', '', 19800, '+05:30'],
            ] as [$session, $system, $offset, $expected]) {
                if (in_array($expected, ['EST', 'MST'], true) && self::available($expected, null) === null) {
                    continue;
                }
                $_getDatabaseClock = $_getDatabaseTimezoneName = $_getDatabaseTime = null;
                sqlDAL::$row = ['CURRENT_TIMESTAMP' => '2026-01-01 12:00:00', 'session_zone' => $session, 'time_zone' => $system, 'time_offset' => $offset];
                $this->assertSame(strtotime('2026-01-01 12:00:00'), getDatabaseTime());
                sqlDAL::$row = [];
                $this->assertSame($expected, getDatabaseTimezoneName());
            }
        } finally {
            [$_getDatabaseClock, $_getDatabaseTimezoneName, $_getDatabaseTime] = $saved;
        }
    }

    public function testSystemTimezonePreservesAnExplicitFixedZoneAcrossSeasons(): void
    {
        if (self::available('EST', null) === null) {
            $this->markTestSkipped('This PHP has no EST timezone');
        }
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('EST');
            $this->assertSame('EST', getSystemTimezone());
            $this->assertSame('2026-07-01 17:00:00', convertDateFromToTimezone('2026-07-01 12:00', getSystemTimezone(), 'UTC'));
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testSchedulerConvertsOffsetsWithoutChangingTheDefaultZone(): void
    {
        $previous = date_default_timezone_get();
        try {
            $this->assertSame('2026-06-30 17:30:00', convertDateFromToTimezone('2026-07-01 02:00:00', '+05:30', '-03:00'));
            $this->assertSame('2026-07-01 06:00:00', convertDateFromToTimezone('2026-07-01 02:00', 'America/New_York', 'UTC'));
            $this->assertSame('2026-07-01 06:00:00', convertDateFromToTimezone('2026-07-01 02:00', 'america/new_york', 'UTC'));
            $this->assertSame('2026-07-01 10:00:00', convertDateFromToTimezone('2026-07-01 12:00', 'CET', 'UTC'));
            $this->assertSame('2026-07-01 13:00:00', convertDateFromToTimezone('2026-07-01 12:00', 'UTC', 'WET'));
            $this->assertSame('2026-07-01 12:00:00', convertDateFromToTimezone('2026-07-01 05:00', 'PDT', 'UTC'));
            $this->assertSame($previous, date_default_timezone_get());
        } finally {
            date_default_timezone_set($previous);
        }
    }

    /** @dataProvider timezones */
    public function testResolvesTimezone($input, $expected): void
    {
        $this->assertSame($expected, fixTimezone($input));
    }

    /** @dataProvider ambiguousAbbreviations */
    public function testTheClockOffsetSelectsTheRegionOfAnAbbreviation($input, $offset, $expected): void
    {
        $this->assertSame($expected, fixTimezone($input, $offset));
    }

    public static function ambiguousAbbreviations(): array
    {
        return [
            ['IST', '19800', self::available('Asia/Calcutta', 'Asia/Kolkata')],
            ['CST', 28800, 'Asia/Chongqing'],
            ['PST', 28800, 'Asia/Manila'],
            ['JST', 32400, 'Asia/Tokyo'],
            ['JST', null, 'Asia/Tokyo'],
            ['America/Sao_Paulo', -10800, 'America/Sao_Paulo'],
            ['Asia/Calcutta', 19800, self::available('Asia/Calcutta', 'Asia/Kolkata')],
            ['-03', -10800, '-03:00'],
            ['-03', -14400, '-04:00'],
            ['+1030', '39600', '+11:00'],
            ['JST', -12600, '-03:30'],
            ['E. South America Standard Time', -10800, '-03:00'],
            ['Unknown/Zone', 0, '+00:00'],
        ];
    }

    /** MySQL keeps the abbreviation of the season it started in, so CET can come with the summer offset. */
    public function testTheCurrentOffsetOfTheUsualRegionKeepsThatRegion(): void
    {
        foreach (['CET' => 'Europe/Berlin', 'CEST' => 'Europe/Madrid', 'WEST' => 'Europe/Lisbon', 'EST' => 'America/New_York'] as $abbreviation => $zone) {
            $offset = (new \DateTime('now', new \DateTimeZone($zone)))->getOffset();
            $this->assertSame($zone, fixTimezone($abbreviation, $offset));
        }
    }

    /** @dataProvider browserTimezones */
    public function testBrowserTimezoneCookieFallsBackToTheSiteTimezone($cookie, $expected): void
    {
        global $advancedCustom, $timezoneOriginal;
        $saved = [$advancedCustom, $timezoneOriginal, $_COOKIE, date_default_timezone_get()];
        try {
            $advancedCustom = (object) ['timeZone' => (object) ['type' => ['America/Sao_Paulo'], 'value' => 0]];
            $_COOKIE['timezone'] = $cookie;
            BrowserTimezone::setGlobalTimeZone();
            $this->assertSame($expected, date_default_timezone_get());
        } finally {
            date_default_timezone_set($saved[3]);
            [$advancedCustom, $timezoneOriginal, $_COOKIE] = $saved;
        }
    }

    public static function browserTimezones(): array
    {
        return [
            ['Asia/Calcutta', self::available('Asia/Calcutta', 'Asia/Kolkata')],
            ['asia/calcutta', self::available('Asia/Calcutta', 'Asia/Kolkata')],
            ['UTC', 'UTC'],
            ['Etc/Unknown', 'America/Sao_Paulo'],
            ['+05:30', 'America/Sao_Paulo'],
            ['undefined', 'America/Sao_Paulo'],
            [['UTC'], 'America/Sao_Paulo'],
        ];
    }

    public static function timezones(): array
    {
        return [
            ['America/Sao_Paulo', 'America/Sao_Paulo'],
            ['Etc/UTC', 'Etc/UTC'],
            ['us/eastern', self::available('US/Eastern', 'UTC')],
            ['america/sao_paulo', 'America/Sao_Paulo'],
            ['GMT', 'UTC'],
            ['UTC', 'UTC'],
            ['CET', timezone_name_from_abbr('CET')],
            ['CEST', 'Europe/Madrid'],
            ['PDT', 'America/Los_Angeles'],
            ['WET', 'Europe/Lisbon'],
            ['wet', 'Europe/Lisbon'],
            ['WEST', 'Europe/Lisbon'],
            ['Etc/GMT+3', 'Etc/GMT+3'],
            ['GMT+0', self::available('GMT+0', '+00:00')],
            ['GMT-03', '-03:00'],
            ['gmt+05:30', '+05:30'],
            ['-03', '-03:00'],
            ['+05:30', '+05:30'],
            ['+0545', '+05:45'],
            ['-03:30', '-03:30'],
            ['+14', '+14:00'],
            ['+14:01', 'UTC'],
            ['+05:60', 'UTC'],
            ['+99', 'UTC'],
            ['Unknown/Zone', 'UTC'],
            [false, 'UTC'],
        ];
    }
}
