<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-w2mx-2cgm-gcv6: the live password form (plugin/Live/confirmLivePassword.php) posts back to plugin/Live/index.php,
 * view/modeYoutubeLive.php or view/videoEmbeded.php. Those are not *.json.php, so the automatic autoRateLimitGuard()
 * never covers them, and Live::passwordIsGood() compared every submitted password with no attempt limit. Now each
 * submitted password takes one enforceRateLimit() attempt keyed on the live (and the client IP inside
 * enforceRateLimit()), at most once per request, and a correct password gives it back with refundRateLimit().
 *
 * Runs the real Live::passwordIsGood() against test doubles (no database, no session store). The rate limit doubles
 * follow the contract checked against the real helpers in MeetPasswordRateLimitTest.
 */
class LivePasswordRateLimitTest extends TestCase
{
    private const HARNESS = __NAMESPACE__ . '\\LivePasswordRateLimitHarness';
    private const KEY = 'live-key-1';
    private const OTHER_KEY = 'live-key-2';
    private const OWNER_ID = 7;

    private $originalSession;
    private $originalPost;
    private $originalRequest;

    protected function setUp(): void
    {
        if (!class_exists(self::HARNESS . '\\Live', false)) {
            self::loadHarness();
        }
        $this->originalSession = $_SESSION ?? null;
        $this->originalPost = $_POST;
        $this->originalRequest = $_REQUEST;
        $_SESSION = [];
        $_POST = [];
        $_REQUEST = [];
        $state = self::HARNESS . '\\State';
        $state::reset();
        $this->newRequest();
    }

    protected function tearDown(): void
    {
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }
        $_POST = $this->originalPost;
        $_REQUEST = $this->originalRequest;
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

    private static function loadHarness(): void
    {
        $source = file_get_contents(APP_ROOT . '/plugin/Live/Live.php');
        $method = self::extractBlock($source, 'public static function passwordIsGood(');
        $limit = self::extractConstant($source, 'PASSWORD_ATTEMPTS_LIMIT', '10');
        $window = self::extractConstant($source, 'PASSWORD_ATTEMPTS_WINDOW', '300');

        $namespace = self::HARNESS;
        eval(<<<PHP
namespace {$namespace};

class RateLimited extends \\Exception {}

class State {
    public static \$admin = false;
    public static \$usersId = 0;
    public static \$rows = [];
    public static \$counts = [];
    public static \$calls = [];
    public static \$refunds = [];
    public static function reset() {
        self::\$admin = false;
        self::\$usersId = 0;
        self::\$rows = [];
        self::\$counts = [];
        self::\$calls = [];
        self::\$refunds = [];
    }
}

class User {
    public static function isAdmin() { return State::\$admin; }
    public static function isLogged() { return !empty(State::\$usersId); }
    public static function getId() { return State::\$usersId; }
}

class LiveTransmition {
    public static function getFromKey(\$key, \$checkSchedule = false) { return State::\$rows[\$key] ?? false; }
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

class Live {
    const PASSWORD_ATTEMPTS_LIMIT = {$limit};
    const PASSWORD_ATTEMPTS_WINDOW = {$window};
    public static \$passwordAttemptsCounted = [];
    {$method}
}
PHP);
    }

    private function live(): string
    {
        return self::HARNESS . '\\Live';
    }

    private function state(): string
    {
        return self::HARNESS . '\\State';
    }

    private function newRequest(?string $password = null): void
    {
        $live = $this->live();
        $live::$passwordAttemptsCounted = [];
        $_POST = [];
        $_REQUEST = [];
        if ($password !== null) {
            $_POST['live_password'] = $password;
            $_REQUEST['live_password'] = $password;
        }
    }

    private function setLive(string $key, string $livePassword, string $scheduledPassword = ''): void
    {
        $state = $this->state();
        $state::$rows[$key] = [
            'id' => 1,
            'users_id' => self::OWNER_ID,
            'live_password' => $livePassword,
            'scheduled_password' => $scheduledPassword,
        ];
    }

    private function operation(string $key): string
    {
        return 'live_password_' . md5($key);
    }

    public function testWrongPasswordsAreLimitedPerLive()
    {
        $live = $this->live();
        $state = $this->state();
        $this->setLive(self::KEY, 'right-password');
        $this->setLive(self::OTHER_KEY, 'right-password');

        for ($i = 1; $i <= $live::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $this->newRequest('wrong-' . $i);
            $this->assertFalse($live::passwordIsGood(self::KEY));
        }
        $this->assertSame([$this->operation(self::KEY), 10, 300], $state::$calls[0] ?? null, 'Limit must be keyed on the live, 10 tries per 5 minutes');

        $this->newRequest('right-password');
        try {
            $live::passwordIsGood(self::KEY);
            $this->fail('The submission after the budget is spent must be refused before the password is compared');
        } catch (\Exception $e) {
            $this->assertInstanceOf(self::HARNESS . '\\RateLimited', $e);
        }
        $this->assertArrayNotHasKey('live_password', $_SESSION, 'A refused submission must not unlock the live');

        // another live has its own budget
        $this->newRequest('right-password');
        $this->assertTrue($live::passwordIsGood(self::OTHER_KEY));
    }

    public function testCorrectPasswordGivesItsAttemptBack()
    {
        $live = $this->live();
        $state = $this->state();
        $this->setLive(self::KEY, 'right-password');

        // many viewers behind one IP, each with a fresh session, all with the right password
        for ($i = 0; $i < 3 * $live::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $_SESSION = [];
            $this->newRequest('right-password');
            $this->assertTrue($live::passwordIsGood(self::KEY));
            $this->assertSame('right-password', $_SESSION['live_password'][self::KEY]);
        }
        $this->assertCount(3 * $live::PASSWORD_ATTEMPTS_LIMIT, $state::$calls, 'Each submitted password goes through the limit');
        $this->assertSame(0, $state::$counts[$this->operation(self::KEY)] ?? null, 'Correct passwords must not use up the budget');
        $this->assertSame([$this->operation(self::KEY), 300], $state::$refunds[0] ?? null);
    }

    public function testScheduledPasswordIsLimitedAndStillWorks()
    {
        $live = $this->live();
        $state = $this->state();
        $this->setLive(self::KEY, 'live-password', 'scheduled-password');

        $this->newRequest('live-password');
        $this->assertFalse($live::passwordIsGood(self::KEY), 'The scheduled password replaces the live password');
        $this->newRequest('scheduled-password');
        $this->assertTrue($live::passwordIsGood(self::KEY));
        $this->assertCount(2, $state::$calls);
        $this->assertSame(1, $state::$counts[$this->operation(self::KEY)]);
    }

    public function testOneAttemptPerRequestEvenWhenCheckedAgain()
    {
        $live = $this->live();
        $state = $this->state();
        $this->setLive(self::KEY, 'right-password');

        // wrong password: index.php and the included view, or several lives listed in one stats request
        $this->newRequest('wrong');
        $this->assertFalse($live::passwordIsGood(self::KEY));
        $this->assertFalse($live::passwordIsGood(self::KEY));
        $this->assertFalse($live::passwordIsGood(self::KEY));
        $this->assertCount(1, $state::$calls);

        // right password: index.php checks, then modeYoutubeLive.php / videoEmbeded.php check again
        $_SESSION = [];
        $this->newRequest('right-password');
        $this->assertTrue($live::passwordIsGood(self::KEY));
        $this->assertTrue($live::passwordIsGood(self::KEY));
        $this->assertCount(2, $state::$calls);
        $this->assertSame(1, $state::$counts[$this->operation(self::KEY)], 'Only the wrong request keeps its attempt');
    }

    public function testRequestsWithoutSubmittedPasswordAreNotCounted()
    {
        $live = $this->live();
        $state = $this->state();
        $this->setLive(self::KEY, 'right-password');
        $this->setLive(self::OTHER_KEY, 'right-password');

        // page views and stats.json.php listing every password protected live, without a submitted password
        for ($i = 0; $i < 3 * $live::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $this->newRequest();
            $this->assertFalse($live::passwordIsGood(self::KEY));
            $this->assertFalse($live::passwordIsGood(self::OTHER_KEY));
            $this->newRequest('');
            $this->assertFalse($live::passwordIsGood(self::KEY));
        }

        // a password sent only in the query string is not a form submission (as before, it does not unlock)
        $live::$passwordAttemptsCounted = [];
        $_POST = [];
        $_REQUEST = ['live_password' => 'right-password'];
        $this->assertFalse($live::passwordIsGood(self::KEY));

        $this->assertSame([], $state::$calls);
        $this->newRequest('right-password');
        $this->assertTrue($live::passwordIsGood(self::KEY));
    }

    public function testOpenLiveUnlockedSessionOwnerAndAdminAreNotCounted()
    {
        $live = $this->live();
        $state = $this->state();

        $this->setLive(self::KEY, '');
        $this->newRequest('anything');
        $this->assertTrue($live::passwordIsGood(self::KEY), 'Live without a password');
        $this->assertTrue($live::passwordIsGood('unknown-key'), 'Unknown key, as before');

        $this->setLive(self::KEY, 'right-password');
        $_SESSION['live_password'][self::KEY] = 'right-password';
        $this->newRequest('wrong');
        $this->assertTrue($live::passwordIsGood(self::KEY), 'Already unlocked in this session');
        $_SESSION = [];

        // owner and admins still go through the same password check, but their own tries are not counted
        $state::$usersId = self::OWNER_ID;
        for ($i = 0; $i < 3 * $live::PASSWORD_ATTEMPTS_LIMIT; $i++) {
            $this->newRequest('wrong');
            $this->assertFalse($live::passwordIsGood(self::KEY), 'Owner with a wrong password, as before');
        }
        $this->newRequest('right-password');
        $this->assertTrue($live::passwordIsGood(self::KEY), 'Owner');
        $_SESSION = [];

        $state::$usersId = 99;
        $state::$admin = true;
        $this->newRequest('wrong');
        $this->assertFalse($live::passwordIsGood(self::KEY), 'Admin with a wrong password, as before');
        $this->newRequest('right-password');
        $this->assertTrue($live::passwordIsGood(self::KEY), 'Admin');

        $this->assertSame([], $state::$calls);
        $this->assertSame([], $state::$refunds);
    }

    public function testLoggedInViewerIsCounted()
    {
        $live = $this->live();
        $state = $this->state();
        $this->setLive(self::KEY, 'right-password');
        $state::$usersId = 99;

        $this->newRequest('wrong');
        $this->assertFalse($live::passwordIsGood(self::KEY));
        $this->assertCount(1, $state::$calls);
    }

    public function testEntryPointsUseTheLimitedCheck()
    {
        $form = file_get_contents(APP_ROOT . '/plugin/Live/confirmLivePassword.php');
        $this->assertStringContainsString('<form method="post"', $form);
        $this->assertStringContainsString("getInputPassword('live_password'", $form);

        $live = file_get_contents(APP_ROOT . '/plugin/Live/Live.php');
        $check = self::extractBlock($live, 'public static function checkIfPasswordIsGood(');
        $this->assertStringContainsString('self::passwordIsGood($key)', $check);

        foreach (['plugin/Live/index.php', 'plugin/Live/view/modeYoutubeLive.php', 'plugin/Live/view/videoEmbeded.php'] as $file) {
            $this->assertStringContainsString("Live::checkIfPasswordIsGood(\$livet['key'])", file_get_contents(APP_ROOT . '/' . $file), $file);
        }
    }
}
