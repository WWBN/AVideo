<?php

namespace Tests\Unit\SchedulerCacheDirectoryPermissions;

use PHPUnit\Framework\TestCase;

/**
 * Issue #10710: the Scheduler cron fixed the permissions of the fixed folder /var/www/tmp/YPTObjectCache every
 * 10 minutes. On sites whose temp folder is not /var/www/tmp (the object cache then lives in $global['tmpDir'] or
 * the Cache plugin folder, e.g. videos/cache) it logged "Failed to create cache directory" every time. It now runs
 * only when getTmpDir() is /var/www/tmp.
 */
class Fixture
{
    public static $tmpDir = '/var/www/tmp/';
}

function getTmpDir($subdir = '')
{
    return Fixture::$tmpDir;
}

class SchedulerCacheDirectoryPermissionsTest extends TestCase
{
    private static function source()
    {
        return file_get_contents(dirname(__DIR__, 2) . '/plugin/Scheduler/Scheduler.php');
    }

    private static function extractMethod($name)
    {
        $tokens = token_get_all(self::source());
        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }
            $nameIndex = $index + 1;
            while (is_array($tokens[$nameIndex]) && $tokens[$nameIndex][0] === T_WHITESPACE) {
                $nameIndex++;
            }
            if (!is_array($tokens[$nameIndex]) || $tokens[$nameIndex][1] !== $name) {
                continue;
            }
            $code = '';
            $depth = 0;
            for ($position = $index; $position < count($tokens); $position++) {
                $part = $tokens[$position];
                $code .= is_array($part) ? $part[1] : $part;
                if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($part === '}' && --$depth === 0) {
                    return $code;
                }
            }
        }
        throw new \RuntimeException("Missing production function {$name} in plugin/Scheduler/Scheduler.php");
    }

    private static function isInSiteTmpDir($directory)
    {
        $class = __NAMESPACE__ . '\\SchedulerStub';
        if (!class_exists($class, false)) {
            eval('namespace ' . __NAMESPACE__ . '; class SchedulerStub {'
                . "const DEFAULT_OBJECT_CACHE_DIR = '/var/www/tmp/YPTObjectCache';"
                . 'public static ' . self::extractMethod('isInSiteTmpDir')
                . '}');
        }
        return $class::isInSiteTmpDir($directory);
    }

    public function testDefaultCacheDirIsFixedWhenTheSiteUsesVarWwwTmp()
    {
        foreach (['/var/www/tmp/', '/var/www/tmp'] as $tmpDir) {
            Fixture::$tmpDir = $tmpDir;
            $this->assertTrue(self::isInSiteTmpDir('/var/www/tmp/YPTObjectCache'), $tmpDir);
        }
    }

    public function testDefaultCacheDirIsSkippedWhenTheSiteUsesAnotherTmpDir()
    {
        foreach (['/var/www/html/AVideo/videos/cache/', '/tmp/', 'C:\\xampp\\htdocs\\AVideo\\videos\\cache\\', ''] as $tmpDir) {
            Fixture::$tmpDir = $tmpDir;
            $this->assertFalse(self::isInSiteTmpDir('/var/www/tmp/YPTObjectCache'), $tmpDir);
        }
    }

    public function testEveryMinuteJobChecksTheTmpDirBeforeFixingPermissions()
    {
        $code = self::extractMethod('executeEveryMinute');
        $this->assertMatchesRegularExpression(
            '/self::isInSiteTmpDir\(self::DEFAULT_OBJECT_CACHE_DIR\)\)\s*\{\s*\$this->fixCacheDirectoryPermissions\(\);/',
            $code
        );
        $this->assertStringContainsString(
            'function fixCacheDirectoryPermissions($directory = self::DEFAULT_OBJECT_CACHE_DIR',
            self::source()
        );
        $this->assertStringContainsString("const DEFAULT_OBJECT_CACHE_DIR = '/var/www/tmp/YPTObjectCache';", self::source());
    }
}
