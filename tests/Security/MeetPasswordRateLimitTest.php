<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-fpg4-6qq8-jxv2: plugin/Meet/confirmMeetPassword.php and plugin/Meet/iframe.php are not *.json.php, so the
 * automatic autoRateLimitGuard() never covers them, and Meet::validatePassword() compared every submitted passcode
 * with no attempt limit. Now each submitted passcode takes an enforceRateLimit() attempt keyed on the meeting (and the
 * client IP inside enforceRateLimit()), and a correct passcode gives it back with refundRateLimit().
 *
 * Runs the real Meet::validatePassword() and the real enforceRateLimit()/refundRateLimit() bodies against test doubles
 * (no database, no session store).
 */
class MeetPasswordRateLimitTest extends TestCase
{
    private const HARNESS = __NAMESPACE__ . '\\MeetPasswordRateLimitHarness';
    private const KEY_HARNESS = __NAMESPACE__ . '\\MeetPasswordRateLimitKeyHarness';

    private $originalSession;

    protected function setUp(): void
    {
        if (!class_exists(self::HARNESS . '\\Meet', false)) {
            self::loadMeetHarness();
        }
        $this->originalSession = $_SESSION ?? null;
        $_SESSION = [];
        $state = self::HARNESS . '\\State';
        $state::reset();
    }

    protected function tearDown(): void
    {
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }
    }

    private static function extractBlock(string $source, string $signature): string
    {
        $start = strpos($source, $signature);
        if ($start === false) {
            throw new \RuntimeException("Not found: {$signature}");
        }
        $open = strpos($source, '{', $start);
        $depth = 0;
        $length = strlen($source);
        for ($i = $open; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($source, $start, $i - $start + 1);
                }
            }
        }
        throw new \RuntimeException("Unbalanced braces after: {$signature}");
    }

    private static function extractConstant(string $source, string $name, string $default): string
    {
        // the default keeps the behavior tests meaningful on code that predates the constant
        return preg_match('/const\s+' . $name . '\s*=\s*([0-9]+)\s*;/', $source, $match) ? $match[1] : $default;
    }

    private static function loadMeetHarness(): void
    {
        $source = file_get_contents(APP_ROOT . '/plugin/Meet/Meet.php');
        $method = self::extractBlock($source, 'public static function validatePassword(');
        $limit = self::extractConstant($source, 'PASSWORD_ATTEMPTS_LIMIT', '10');
        $window = self::extractConstant($source, 'PASSWORD_ATTEMPTS_WINDOW', '300');

        $namespace = self::HARNESS;
        eval(<<<PHP
namespace {$namespace};

class RateLimited extends \\Exception {}

class State {
    public static \$admin = false;
    public static \$moderator = false;
    public static \$password = '';
    public static \$counts = [];
    public static \$calls = [];
    public static \$refunds = [];
    public static function reset() {
        self::\$admin = false;
        self::\$moderator = false;
        self::\$password = '';
        self::\$counts = [];
        self::\$calls = [];
        self::\$refunds = [];
    }
}

class User {
    public static function isAdmin() { return State::\$admin; }
}

class Meet_schedule {
    public function __construct(\$id) {}
    public function getPassword() { return State::\$password; }
}

// same contract as the real enforceRateLimit(): counts every call, stops the request once the budget is spent
function enforceRateLimit(string \$operation = '', int \$maxAttempts = 20, int \$timeWindow = 300): void {
    State::\$calls[] = [\$operation, \$maxAttempts, \$timeWindow];
    State::\$counts[\$operation] = (State::\$counts[\$operation] ?? 0) + 1;
    if (State::\$counts[\$operation] > \$maxAttempts) {
        throw new RateLimited(\$operation);
    }
}

function refundRateLimit(string \$operation, int \$timeWindow): void {
    State::\$refunds[] = [\$operation, \$timeWindow];
    if (!empty(State::\$counts[\$operation])) {
        State::\$counts[\$operation]--;
    }
}

function _session_start() {}

class Meet {
    const PASSWORD_ATTEMPTS_LIMIT = {$limit};
    const PASSWORD_ATTEMPTS_WINDOW = {$window};
    public static function isModerator(\$meet_schedule_id) { return State::\$moderator; }
    {$method}
}
PHP);
    }

    private static function loadKeyHarness(): void
    {
        $source = file_get_contents(APP_ROOT . '/objects/functionsSecurity.php');
        $enforce = self::extractBlock($source, 'function enforceRateLimit(');
        $refund = self::extractBlock($source, 'function refundRateLimit(');

        $namespace = self::KEY_HARNESS;
        eval(<<<PHP
namespace {$namespace};

class Keys {
    public static \$incremented = [];
    public static \$decremented = [];
}

function isCommandLineInterface() { return false; }
function getRealIpAddr() { return '203.0.113.7'; }
function rateLimitIncrementAndGet(string \$key, int \$timeWindow): int {
    Keys::\$incremented[] = [\$key, \$timeWindow];
    return 1;
}
function rateLimitDecrement(string \$key, int \$timeWindow): void {
    Keys::\$decremented[] = [\$key, \$timeWindow];
}

{$enforce}

{$refund}
PHP);
    }

    private function meet(): string
    {
        return self::HARNESS . '\\Meet';
    }

    private function state(): string
    {
        return self::HARNESS . '\\State';
    }

    public function testWrongPasscodesAreLimitedPerMeeting()
    {
        $meet = $this->meet();
        $state = $this->state();
        $state::$password = 'right-passcode';

        for ($i = 1; $i <= $meet::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $this->assertFalse($meet::validatePassword(5, 'wrong-' . $i));
        }
        $this->assertSame(['meet_password_5', 10, 300], $state::$calls[0] ?? null, 'Limit must be keyed on the meeting, 10 tries per 5 minutes');

        try {
            $meet::validatePassword(5, 'right-passcode');
            $this->fail('The submission after the budget is spent must be refused before the passcode is compared');
        } catch (\Exception $e) {
            $this->assertInstanceOf(self::HARNESS . '\\RateLimited', $e);
        }
        $this->assertArrayNotHasKey('meet_password', $_SESSION['user'] ?? [], 'A refused submission must not unlock the meeting');

        // another meeting has its own budget
        $this->assertTrue($meet::validatePassword(6, 'right-passcode'));
    }

    public function testCorrectPasscodeGivesItsAttemptBack()
    {
        $meet = $this->meet();
        $state = $this->state();
        $state::$password = 'right-passcode';

        // many attendees behind one IP, each with a fresh session, all with the right passcode
        for ($i = 0; $i < 3 * $meet::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $_SESSION = [];
            $this->assertTrue($meet::validatePassword(5, 'right-passcode'));
            $this->assertSame(1, $_SESSION['user']['meet_password'][5]);
        }
        $this->assertCount(3 * $meet::PASSWORD_ATTEMPTS_LIMIT, $state::$calls, 'Each submitted passcode goes through the limit');
        $this->assertSame(0, $state::$counts['meet_password_5'] ?? null, 'Correct passcodes must not use up the budget');
        $this->assertSame(['meet_password_5', 300], $state::$refunds[0] ?? null);
    }

    public function testPageViewsWithoutPasscodeAreNotCounted()
    {
        $meet = $this->meet();
        $state = $this->state();
        $state::$password = 'right-passcode';

        for ($i = 0; $i < 3 * $meet::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $this->assertFalse($meet::validatePassword(5, null));
            $this->assertFalse($meet::validatePassword(5, ''));
        }
        $this->assertSame([], $state::$calls);
        $this->assertTrue($meet::validatePassword(5, 'right-passcode'));
    }

    public function testOwnerModeratorOpenMeetingAndUnlockedSessionAreNotCounted()
    {
        $meet = $this->meet();
        $state = $this->state();

        $state::$password = '';
        $this->assertTrue($meet::validatePassword(5, 'anything'), 'Meeting without a passcode');

        $state::$password = 'right-passcode';
        $state::$moderator = true;
        $this->assertTrue($meet::validatePassword(5, 'wrong'), 'Owner/moderator');
        $state::$moderator = false;

        $state::$admin = true;
        $this->assertTrue($meet::validatePassword(5, 'wrong'), 'Admin');
        $state::$admin = false;

        $_SESSION['user']['meet_password'][5] = 1;
        $this->assertTrue($meet::validatePassword(5, 'wrong'), 'Already unlocked in this session');

        $this->assertSame([], $state::$calls);
    }

    public function testRefundUsesTheSameKeyAsEnforceRateLimit()
    {
        if (!function_exists(self::KEY_HARNESS . '\\refundRateLimit')) {
            self::loadKeyHarness();
        }
        $keys = self::KEY_HARNESS . '\\Keys';
        $enforce = self::KEY_HARNESS . '\\enforceRateLimit';
        $refund = self::KEY_HARNESS . '\\refundRateLimit';
        $keys::$incremented = [];
        $keys::$decremented = [];

        $enforce('meet_password_5', 10, 300);
        $refund('meet_password_5', 300);

        $this->assertCount(1, $keys::$incremented);
        $this->assertSame($keys::$incremented, $keys::$decremented);
        $this->assertStringContainsString('meet_password_5', $keys::$incremented[0][0]);
        $this->assertStringContainsString('203.0.113.7', $keys::$incremented[0][0]);
    }

    public function testBothEntryPointsUseTheLimitedCheck()
    {
        $confirm = file_get_contents(APP_ROOT . '/plugin/Meet/confirmMeetPassword.php');
        $iframe = file_get_contents(APP_ROOT . '/plugin/Meet/iframe.php');
        $this->assertStringContainsString("Meet::validatePassword(\$meet_schedule_id, @\$_POST['meet_password'])", $confirm);
        $this->assertStringContainsString("Meet::validatePassword(\$meet_schedule_id, @\$_REQUEST['meet_password'])", $iframe);
    }
}
