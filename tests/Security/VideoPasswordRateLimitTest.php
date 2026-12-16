<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-m5w4-rq8j-3g49: the video password form (plugin/CustomizeUser/confirmVideoPassword.php) posts back to the watch
 * page (view/modeYoutube.php) or the embed. Those are not *.json.php, so autoRateLimitGuard() never covers them, and
 * CustomizeUser::videoPasswordIsGood() compared every submitted video_password with no attempt limit (the API path,
 * API::get_api_video_password_is_correct(), already had one). Now each submitted password takes one attempt for that
 * video and client IP from the rate_limits counter (rateLimitIncrementAndGet(), the counter behind enforceRateLimit()
 * and the login limit), at most once per request, and a correct password gives it back with rateLimitDecrement().
 * Over the limit the password is not compared and the check answers false without ending the request. The counter is
 * Video::verifyVideoPasswordAttempt(), shared with the plugin/API methods that compare video_password themselves
 * (get_api_adsInfo, get_api_video_file, the listing source filter and get_api_likes), so the API is not a way around it.
 *
 * Runs the real CustomizeUser::videoPasswordIsGood(), Video::verifyVideoPasswordAttempt()/verifyVideoPassword() and
 * the API method bodies against test doubles (no database, no session store).
 */
class VideoPasswordRateLimitTest extends TestCase
{
    private const HARNESS = __NAMESPACE__ . '\\VideoPasswordRateLimitHarness';
    private const VIDEO = 5;
    private const OTHER_VIDEO = 6;
    private const LEGACY_VIDEO = 7;
    private const OPEN_VIDEO = 8;
    private const IP = '203.0.113.10';

    private $originalSession;
    private $originalRequest;

    protected function setUp(): void
    {
        if (!class_exists(self::HARNESS . '\\CustomizeUser', false)) {
            self::loadHarness();
        }
        $this->originalSession = $_SESSION ?? null;
        $this->originalRequest = $_REQUEST;
        $_SESSION = [];
        $state = $this->state();
        $state::reset();
        $state::$ip = self::IP;
        $state::$passwords = [
            self::VIDEO => password_hash('right-password', PASSWORD_BCRYPT, ['cost' => 4]),
            self::OTHER_VIDEO => password_hash('right-password', PASSWORD_BCRYPT, ['cost' => 4]),
            self::LEGACY_VIDEO => 'legacy-password',
            self::OPEN_VIDEO => '',
        ];
        $this->newRequest();
    }

    protected function tearDown(): void
    {
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }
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
        $source = file_get_contents(APP_ROOT . '/plugin/CustomizeUser/CustomizeUser.php');
        $method = self::extractBlock($source, 'public static function videoPasswordIsGood($videos_id)');
        $videoSource = file_get_contents(APP_ROOT . '/objects/video.php');
        $getter = self::extractBlock($videoSource, 'public function getVideo_password()');
        $limit = self::extractConstant($videoSource, 'VIDEO_PASSWORD_ATTEMPTS_LIMIT', '10');
        $window = self::extractConstant($videoSource, 'VIDEO_PASSWORD_ATTEMPTS_WINDOW', '300');
        $verify = self::extractBlock($videoSource, 'public static function verifyVideoPassword(');
        $attempt = self::extractBlock($videoSource, 'public static function verifyVideoPasswordAttempt(');
        $apiSource = file_get_contents(APP_ROOT . '/plugin/API/API.php');
        $apiObject = self::extractBlock($apiSource, 'class ApiObject');
        $apiMethods = '';
        foreach ([
            'public function get_api_adsInfo($parameters)',
            'public function get_api_video_file($parameters)',
            'public function get_api_video_password_is_correct($parameters)',
            'private static function filterVideoSources(&$row, $parameters, $hasAPISecret)',
            'public function get_api_likes($parameters)',
        ] as $signature) {
            // get_api_likes() loads objects/like.php and objects/video.php; the doubles below replace them
            $apiMethods .= preg_replace('/^[ \t]*require_once [^\r\n]*;\r?$/m', '', self::extractBlock($apiSource, $signature)) . "\n";
        }

        $namespace = self::HARNESS;
        eval(<<<PHP
namespace {$namespace};

use stdClass;

class State {
    public static \$ip = '';
    public static \$cli = false;
    public static \$passwords = [];
    public static \$counts = [];
    public static \$increments = [];
    public static \$decrements = [];
    public static \$verified = [];
    public static \$securityLogs = 0;
    public static \$apiRateLimits = [];
    public static function reset() {
        self::\$ip = '';
        self::\$cli = false;
        self::\$passwords = [];
        self::\$counts = [];
        self::\$increments = [];
        self::\$decrements = [];
        self::\$verified = [];
        self::\$securityLogs = 0;
        self::\$apiRateLimits = [];
    }
}

class AVideoLog {
    public static \$SECURITY = 'SECURITY';
}

class VideoBase {
    private \$id;
    protected \$video_password;
    public function __construct(\$title = '', \$filename = '', \$id = 0) {
        \$this->id = (int) \$id;
        \$this->video_password = State::\$passwords[\$this->id] ?? null;
    }
    {$getter}
    public function getFilename() { return 'fixture'; }
    public function getDuration_in_seconds() { return 60; }
    public function getTitle() { return 'Fixture'; }
    public static function getHigherVideoPathFromID(\$id) { return 'fixture.mp4'; }
    public static function getImageFromFilename(\$filename) { return ['poster' => 'fixture.jpg']; }
}

class PasswordVerifier {
    {$verify}
}

class Video extends VideoBase {
    const VIDEO_PASSWORD_ATTEMPTS_LIMIT = {$limit};
    const VIDEO_PASSWORD_ATTEMPTS_WINDOW = {$window};
    public static \$videoPasswordFailedChecks = [];
    public static function verifyVideoPassword(string \$entered, string \$stored): bool {
        State::\$verified[] = [\$entered, \$stored];
        return PasswordVerifier::verifyVideoPassword(\$entered, \$stored);
    }
    {$attempt}
    public static function canViewStatus(\$videos_id) { return true; }
    public static function getOwner(\$videos_id) { return 77; }
}

class User {
    public static function canWatchVideoWithAds(\$videos_id) { return true; }
    public static function getId() { return 0; }
    public static function getAge() { return 0; }
}

{$apiObject}

class AVideoPlugin {
    public static function loadPluginIfEnabled(\$name) { return new \\stdClass(); }
    public static function getObjectDataIfEnabled(\$name) { return new \\stdClass(); }
    public static function isEnabledByName(\$name) { return false; }
}

class ADs {
    const AdsPositions = [];
}

class Like {
    public static function getLikes(\$videos_id) { return ['likes' => 3, 'dislikes' => 1]; }
}

class API {
    public static function isAPISecretValid() { return false; }
    private function startResponseObject(\$parameters) { return new \\stdClass(); }
    private function checkRateLimit(\$operation, \$maxAttempts, \$timeWindow) { State::\$apiRateLimits[] = [\$operation, \$maxAttempts, \$timeWindow]; }
    public static function filter(&\$row, \$parameters) { return self::filterVideoSources(\$row, \$parameters, false); }
    {$apiMethods}
}

// same contract as the real atomic counter: one more attempt for the key, returns the new total
function rateLimitIncrementAndGet(string \$key, int \$timeWindow): int {
    State::\$increments[] = [\$key, \$timeWindow];
    State::\$counts[\$key] = (State::\$counts[\$key] ?? 0) + 1;
    return State::\$counts[\$key];
}

function rateLimitDecrement(string \$key, int \$timeWindow): void {
    State::\$decrements[] = [\$key, \$timeWindow];
    if (!empty(State::\$counts[\$key])) {
        State::\$counts[\$key]--;
    }
}

function getRealIpAddr() { return State::\$ip; }
function getSources(\$filename, \$returnArray = false) { return [['src' => 'fixture.mp4']]; }
function cleanUpRowFromDatabase(\$row) { return \$row; }
function isCommandLineInterface() { return State::\$cli; }
function _session_start() {}
function _error_log(\$message, \$type = 0) {
    if (\$type === AVideoLog::\$SECURITY) {
        State::\$securityLogs++;
    }
}

class CustomizeUser {
    {$method}
}
PHP);
    }

    private function customizeUser(): string
    {
        return self::HARNESS . '\\CustomizeUser';
    }

    private function state(): string
    {
        return self::HARNESS . '\\State';
    }

    private function video(): string
    {
        return self::HARNESS . '\\Video';
    }

    private function limit(): int
    {
        return constant($this->video() . '::VIDEO_PASSWORD_ATTEMPTS_LIMIT');
    }

    private function api()
    {
        $api = self::HARNESS . '\\API';
        return new $api();
    }

    private function newRequest(?string $password = null): void
    {
        $video = $this->video();
        $video::$videoPasswordFailedChecks = [];
        $_REQUEST = [];
        if ($password !== null) {
            $_REQUEST['video_password'] = $password;
        }
    }

    private function key(int $videos_id): string
    {
        return 'ratelimit_video_password_' . $videos_id . '_' . self::IP;
    }

    public function testWrongPasswordsAreLimitedPerVideoAndClient()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();

        for ($i = 1; $i <= $this->limit(); $i++) {
            $this->newRequest('wrong-' . $i);
            $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        }
        $this->assertSame([$this->key(self::VIDEO), 300], $state::$increments[0] ?? null, 'Limit keyed on the video and client IP, 5 minute window');
        $this->assertSame(10, $this->limit(), 'Same 10 attempts as API video_password_is_correct');

        // the next submission is refused before the password is compared, even the right one, without ending the request
        $this->newRequest('right-password');
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertArrayNotHasKey('video_password_token', $_SESSION, 'A refused submission must not unlock the video');
        $this->assertSame(1, $state::$securityLogs);
        $this->assertCount(10, $state::$verified, 'Over-budget submissions must not reach the real verifier');

        // another video has its own budget, and another client IP has its own budget
        $this->newRequest('right-password');
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::OTHER_VIDEO));
        $_SESSION = [];
        $state::$ip = '198.51.100.20';
        $this->newRequest('right-password');
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
    }

    public function testCorrectPasswordGivesItsAttemptBack()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();

        // many viewers behind one IP, each with a fresh session, all with the right password
        $runs = 3 * $this->limit();
        for ($i = 0; $i < $runs; $i++) {
            $_SESSION = [];
            $this->newRequest('right-password');
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
            $this->assertSame(hash('sha256', $state::$passwords[self::VIDEO]), $_SESSION['video_password_token'][self::VIDEO]);
        }
        $this->assertCount($runs, $state::$increments, 'Each submitted password goes through the limit');
        $this->assertCount($runs, $state::$decrements);
        $this->assertSame(0, $state::$counts[$this->key(self::VIDEO)], 'Correct passwords must not use up the budget');

        // legacy plaintext passwords keep working the same way
        $this->newRequest('legacy-password');
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::LEGACY_VIDEO));
        $this->assertSame(0, $state::$counts[$this->key(self::LEGACY_VIDEO)]);

        // a viewer who mistypes once is still let in
        $_SESSION = [];
        $this->newRequest('typo');
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->newRequest('right-password');
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertSame(1, $state::$counts[$this->key(self::VIDEO)], 'Only the wrong submission keeps its attempt');
    }

    public function testOneAttemptPerVideoPerRequest()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();

        // wrong password: getModeYouTube(), seo.php, forbiddenPageIfCannotWatchVideo() ... check the same video
        $this->newRequest('wrong');
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
            $this->assertFalse($customizeUser::videoPasswordIsGood((string) self::VIDEO), 'The id may arrive as a string');
        }
        $this->assertCount(1, $state::$increments);
        $this->assertSame(1, $state::$counts[$this->key(self::VIDEO)]);

        // right password: the first check stores the session token, the later checks use it
        $this->newRequest('right-password');
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        }
        $this->assertCount(2, $state::$increments);
        $this->assertSame(1, $state::$counts[$this->key(self::VIDEO)]);

        // the same password checked against two different videos counts once for each video
        $_SESSION = [];
        $this->newRequest('wrong-again');
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::OTHER_VIDEO));
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::OTHER_VIDEO));
        $this->assertSame(2, $state::$counts[$this->key(self::VIDEO)]);
        $this->assertSame(1, $state::$counts[$this->key(self::OTHER_VIDEO)]);

        // a different password in a later request is a new attempt
        $this->newRequest('wrong');
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertSame(3, $state::$counts[$this->key(self::VIDEO)]);
    }

    public function testCorrectTenthAttemptIsAcceptedAndRefundedWithoutASession()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();
        for ($i = 0; $i < 9; $i++) {
            $this->newRequest('wrong-' . $i);
            $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        }
        for ($i = 0; $i < 12; $i++) {
            $_SESSION = [];
            $this->newRequest('right-password');
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
            $this->assertSame(9, $state::$counts[$this->key(self::VIDEO)]);
        }
    }

    public function testChecksWithoutAnAttemptAreNotCounted()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();

        for ($i = 0; $i < 3 * $this->limit(); $i++) {
            // page views without a submitted password
            $this->newRequest();
            $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
            $this->newRequest('');
            $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
            // a video without a password, whatever is submitted
            $this->newRequest('anything');
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::OPEN_VIDEO));
        }

        // a session that already holds the valid token, with or without a (wrong) submitted password
        $_SESSION['video_password_token'][self::VIDEO] = hash('sha256', $state::$passwords[self::VIDEO]);
        for ($i = 0; $i < 3 * $this->limit(); $i++) {
            $this->newRequest('wrong');
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
            $this->newRequest();
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        }

        $this->assertSame([], $state::$increments);
        $this->assertSame([], $state::$decrements);

        // a token from before a password change is not valid, so that submission counts
        $state::$passwords[self::VIDEO] = password_hash('new-password', PASSWORD_BCRYPT, ['cost' => 4]);
        $this->newRequest('right-password');
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertCount(1, $state::$increments);
    }

    public function invalidPasswordProvider(): array
    {
        return [
            'array' => [['right-password']],
            'nested array' => [[['right-password']]],
            'object' => [(object) ['password' => 'right-password']],
        ];
    }

    /** @dataProvider invalidPasswordProvider */
    public function testInvalidPasswordTypesAreRefusedWithoutWarningsOrCounting($password)
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();
        $_REQUEST['video_password'] = $password;
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertSame([], $state::$increments);
        $this->assertSame([], $state::$verified);
        $this->assertArrayNotHasKey('video_password_token', $_SESSION);

        // A malformed submission must not discard an already valid session or affect an open video.
        $_SESSION['video_password_token'][self::VIDEO] = hash('sha256', $state::$passwords[self::VIDEO]);
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::OPEN_VIDEO));
    }

    public function scalarPasswordProvider(): array
    {
        return ['integer' => [123], 'float' => [12.5], 'boolean' => [true]];
    }

    /** @dataProvider scalarPasswordProvider */
    public function testScalarPasswordsKeepTheExistingStringCoercion($password)
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();
        $state::$passwords[self::LEGACY_VIDEO] = (string) $password;
        $_REQUEST['video_password'] = $password;
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::LEGACY_VIDEO));
        $this->assertSame(0, $state::$counts[$this->key(self::LEGACY_VIDEO)]);
        $this->assertSame((string) $password, $state::$verified[0][0]);
    }

    public function testCliChecksDoNotUseTheCounter()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();
        $state::$cli = true;
        for ($i = 0; $i < 12; $i++) {
            $this->newRequest('wrong-' . $i);
            $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        }
        $this->newRequest('right-password');
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertSame([], $state::$increments);
        $this->assertSame([], $state::$decrements);
        $this->assertCount(13, $state::$verified);
    }

    public function testChangedCandidateAndStoredPasswordAreCheckedAgainInTheSameRequest()
    {
        $customizeUser = $this->customizeUser();
        $state = $this->state();
        $this->newRequest('wrong');
        $this->assertFalse($customizeUser::videoPasswordIsGood('05'));
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertCount(1, $state::$increments);
        $_REQUEST['video_password'] = 'right-password';
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertCount(2, $state::$increments);

        $_REQUEST['video_password'] = 'wrong';
        $state::$passwords[self::VIDEO] = 'wrong';
        $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertCount(3, $state::$increments, 'A changed stored password invalidates the failed-check memo');
        $this->assertSame(1, $state::$counts[$this->key(self::VIDEO)]);
    }

    private static function loadCounterHarness(): string
    {
        $namespace = self::HARNESS . '\\CounterFallback';
        if (class_exists($namespace . '\\ObjectYPT', false)) {
            return $namespace;
        }
        $source = file_get_contents(APP_ROOT . '/objects/functionsSecurity.php');
        $increment = self::extractBlock($source, 'function rateLimitIncrementAndGet(');
        $decrement = self::extractBlock($source, 'function rateLimitDecrement(');
        eval(<<<PHP
namespace {$namespace};
class sqlDAL {
    public static function writeSql(...\$args) { return false; }
}
class ObjectYPT {
    public static \$cache = [];
    public static \$available = true;
    public static function getCacheGlobal(\$key, ...\$args) {
        return self::\$available ? (self::\$cache[\$key] ?? null) : null;
    }
    public static function setCacheGlobal(\$key, \$value, ...\$args) {
        if (!self::\$available) { return false; }
        self::\$cache[\$key] = \$value;
        return true;
    }
}
class AVideoLog { public static \$ERROR = 'ERROR'; }
function _error_log(...\$args) {}
{$increment}
{$decrement}
PHP);
        return $namespace;
    }

    public function testRealCounterFallsBackToCacheAndRefundsWhenSqlReturnsFalse()
    {
        $namespace = self::loadCounterHarness();
        $cache = $namespace . '\\ObjectYPT';
        $cache::$available = true;
        $cache::$cache = [];
        $increment = $namespace . '\\rateLimitIncrementAndGet';
        $decrement = $namespace . '\\rateLimitDecrement';
        for ($i = 1; $i <= 11; $i++) {
            $this->assertSame($i, $increment('video-password-fallback', 300));
        }
        $decrement('video-password-fallback', 300);
        $this->assertSame(10, $cache::$cache['video-password-fallback']);
    }

    public function testRealCounterIsBestEffortWhenNeitherStorageBackendPersists()
    {
        $namespace = self::loadCounterHarness();
        $cache = $namespace . '\\ObjectYPT';
        $cache::$available = false;
        $cache::$cache = [];
        $increment = $namespace . '\\rateLimitIncrementAndGet';
        $decrement = $namespace . '\\rateLimitDecrement';
        for ($i = 0; $i < 12; $i++) {
            $this->assertSame(1, $increment('video-password-no-storage', 300));
        }
        $decrement('video-password-no-storage', 300);
        $this->assertSame([], $cache::$cache);
    }

    public function apiMethodProvider(): array
    {
        return [
            'adsInfo' => ['get_api_adsInfo', true],
            'video_file' => ['get_api_video_file', false], // its success path needs the file helpers, covered elsewhere
            'likes' => ['get_api_likes', true],
        ];
    }

    /** @dataProvider apiMethodProvider */
    public function testApiMethodsUseThePerVideoLimit(string $method, bool $runSuccessPath)
    {
        $state = $this->state();
        $api = $this->api();
        for ($i = 1; $i <= $this->limit(); $i++) {
            $this->newRequest();
            $response = $api->$method(['videos_id' => self::VIDEO, 'video_password' => 'wrong-' . $i]);
            $this->assertSame('Video password required', $response->message);
            $this->assertTrue($response->error);
        }
        $this->assertSame($this->limit(), $state::$counts[$this->key(self::VIDEO)], 'Every wrong API password takes an attempt');

        // over the limit, even the right password is refused without being compared, with the same response
        $this->newRequest();
        $response = $api->$method(['videos_id' => self::VIDEO, 'video_password' => 'right-password']);
        $this->assertSame('Video password required', $response->message);
        $this->assertCount($this->limit(), $state::$verified);
        $this->assertSame(1, $state::$securityLogs);
        $this->assertArrayNotHasKey('video_password_token', $_SESSION, 'The API never stores the watch page token');

        // the budget is shared with the watch page
        $this->newRequest('right-password');
        $customizeUser = $this->customizeUser();
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));

        if ($runSuccessPath) {
            // another video keeps its own budget and the success response is unchanged
            $this->newRequest();
            $response = $api->$method(['videos_id' => self::OTHER_VIDEO, 'video_password' => 'right-password']);
            $this->assertFalse($response->error);
            $this->assertSame('', $response->message);
        }
    }

    public function testApiClientResendingTheRightPasswordIsNeverBlocked()
    {
        $state = $this->state();
        $api = $this->api();
        for ($i = 0; $i < 9; $i++) {
            $this->newRequest();
            $this->assertTrue($api->get_api_likes(['videos_id' => self::VIDEO, 'video_password' => 'typo-' . $i])->error);
        }
        // sessionless app calls, each sending the right password
        for ($i = 0; $i < 3 * $this->limit(); $i++) {
            $_SESSION = [];
            $this->newRequest();
            $response = $api->get_api_likes(['videos_id' => self::VIDEO, 'video_password' => 'right-password']);
            $this->assertFalse($response->error);
            $this->assertSame(['likes' => 3, 'dislikes' => 1], $response->response);
            $row = ['id' => self::VIDEO, 'video_password' => '1', 'sources' => ['src'], 'videoLink' => 'link'];
            $this->assertTrue($api::filter($row, ['video_password' => 'right-password']));
            $this->assertSame(['src'], $row['sources']);
        }
        $this->assertSame(9, $state::$counts[$this->key(self::VIDEO)]);
    }

    public function testApiChecksWithoutAnAttemptAreNotCounted()
    {
        $state = $this->state();
        $api = $this->api();
        for ($i = 0; $i < 3 * $this->limit(); $i++) {
            $this->newRequest();
            $this->assertSame('Video password required', $api->get_api_likes(['videos_id' => self::VIDEO])->message);
            $this->assertSame('Video password required', $api->get_api_likes(['videos_id' => self::VIDEO, 'video_password' => ''])->message);
            $this->assertFalse($api->get_api_likes(['videos_id' => self::OPEN_VIDEO, 'video_password' => 'anything'])->error);
            $row = ['id' => self::OPEN_VIDEO, 'video_password' => '', 'sources' => ['src']];
            $this->assertTrue($api::filter($row, ['video_password' => 'anything']));
        }
        $this->assertSame([], $state::$increments);
        $this->assertSame([], $state::$decrements);
    }

    public function testListingCountsEachProtectedVideoOncePerRequest()
    {
        $state = $this->state();
        $api = $this->api();
        $this->newRequest();
        // the same rows can be filtered more than once in one response (rows, sections ...)
        foreach ([1, 2] as $pass) {
            foreach ([self::VIDEO, self::OTHER_VIDEO, self::LEGACY_VIDEO] as $videos_id) {
                $row = ['id' => $videos_id, 'video_password' => '1', 'sources' => ['src'], 'videoLink' => 'link', 'videoDownloadedLink' => 'dl'];
                $allowed = $api::filter($row, ['video_password' => 'right-password']);
                $this->assertSame($videos_id !== self::LEGACY_VIDEO, $allowed);
                if (!$allowed) {
                    $this->assertSame([], $row['sources']);
                    $this->assertSame('', $row['videoLink']);
                }
            }
        }
        $this->assertSame(0, $state::$counts[$this->key(self::VIDEO)]);
        $this->assertSame(0, $state::$counts[$this->key(self::OTHER_VIDEO)]);
        $this->assertSame(1, $state::$counts[$this->key(self::LEGACY_VIDEO)], 'A wrong password counts once per video per request');

        // listings are an oracle too: guessing through them uses the same budget
        for ($i = 2; $i <= $this->limit(); $i++) {
            $this->newRequest();
            $row = ['id' => self::LEGACY_VIDEO, 'video_password' => '1', 'sources' => ['src']];
            $this->assertFalse($api::filter($row, ['video_password' => 'guess-' . $i]));
        }
        $this->newRequest();
        $row = ['id' => self::LEGACY_VIDEO, 'video_password' => '1', 'sources' => ['src']];
        $this->assertFalse($api::filter($row, ['video_password' => 'legacy-password']));
        $this->assertSame([], $row['sources']);
    }

    public function testWatchPageAndApiInTheSameRequestCountOnce()
    {
        $state = $this->state();
        $api = $this->api();
        $customizeUser = $this->customizeUser();
        $this->newRequest('wrong');
        $this->assertFalse($customizeUser::videoPasswordIsGood(self::VIDEO));
        $this->assertTrue($api->get_api_likes(['videos_id' => self::VIDEO, 'video_password' => 'wrong'])->error);
        $this->assertTrue($api->get_api_adsInfo(['videos_id' => self::VIDEO, 'video_password' => 'wrong'])->error);
        $row = ['id' => self::VIDEO, 'video_password' => '1', 'sources' => ['src']];
        $this->assertFalse($api::filter($row, ['video_password' => 'wrong']));
        $this->assertCount(1, $state::$increments);
        $this->assertSame(1, $state::$counts[$this->key(self::VIDEO)]);
    }

    public function testPasswordCheckEndpointKeepsOnlyItsOwnLimit()
    {
        $state = $this->state();
        $api = $this->api();
        for ($i = 0; $i < 12; $i++) {
            $this->newRequest();
            $response = $api->get_api_video_password_is_correct(['videos_id' => self::VIDEO, 'video_password' => 'wrong-' . $i]);
            $this->assertFalse($response->response->passwordIsCorrect);
        }
        $this->newRequest();
        $this->assertTrue($api->get_api_video_password_is_correct(['videos_id' => self::VIDEO, 'video_password' => 'right-password'])->response->passwordIsCorrect);
        $this->assertCount(13, $state::$apiRateLimits);
        $this->assertSame(['video_password_check', 10, 300], $state::$apiRateLimits[0]);
        $this->assertSame([], $state::$increments, 'One API request must not be counted twice');
    }

    /** @dataProvider invalidPasswordProvider */
    public function testApiRejectsNonScalarPasswordsWithoutWarningsOrCounting($password)
    {
        $api = $this->api();
        $state = $this->state();
        // An array must not be coerced into a valid legacy password named "Array".
        $state::$passwords[self::LEGACY_VIDEO] = 'Array';
        $parameters = ['videos_id' => self::LEGACY_VIDEO, 'video_password' => $password];
        foreach (['get_api_adsInfo', 'get_api_video_file', 'get_api_likes'] as $method) {
            $response = $api->$method($parameters);
            $this->assertTrue($response->error);
            $this->assertSame('Video password required', $response->message);
        }
        $row = ['id' => self::LEGACY_VIDEO, 'video_password' => '1', 'sources' => ['src']];
        $this->assertFalse($api::filter($row, $parameters));
        $this->assertSame([], $row['sources']);
        $this->assertFalse($api->get_api_video_password_is_correct($parameters)->response->passwordIsCorrect);
        $this->assertCount(1, $state::$apiRateLimits, 'The dedicated endpoint retains its own request limit');
        $this->assertSame([], $state::$increments);
        $this->assertSame([], $state::$verified);
    }

    public function testApiResponseBytesForCorrectWrongAndMissingPasswords()
    {
        $api = $this->api();
        $expectedSuccess = [
            'get_api_adsInfo' => ['users_id' => 77, 'ads' => []],
            'get_api_video_file' => (object) [
                'videos_id' => self::VIDEO, 'filename' => 'fixture', 'duration_in_seconds' => 60,
                'title' => 'Fixture', 'video_file' => 'fixture.mp4',
                'sources' => [['src' => 'fixture.mp4']], 'images' => ['poster' => 'fixture.jpg'],
            ],
            'get_api_likes' => ['likes' => 3, 'dislikes' => 1],
        ];
        foreach ($expectedSuccess as $method => $success) {
            foreach (['right-password', 'wrong', null] as $password) {
                $this->newRequest();
                $parameters = ['videos_id' => self::VIDEO];
                if ($password !== null) {
                    $parameters['video_password'] = $password;
                }
                $allowed = $password === 'right-password';
                // ApiObject's unchanged production constructor is used by the method harness.
                // finalize() adds a variable execution_time in real HTTP responses, so that value cannot be byte-identical.
                $expected = [
                    'error' => !$allowed, 'message' => $allowed ? '' : 'Video password required',
                    'response' => $allowed ? $success : [], 'msg' => $allowed ? '' : 'Video password required',
                    'users_id' => 0, 'user_age' => 0, 'session_id' => session_id(), 'execution_time' => null,
                ];
                $this->assertSame(json_encode($expected), json_encode($api->$method($parameters)), $method);
            }
        }
    }

    public function testRealGetterNormalizesMissingNullAndNumericStoredValues()
    {
        $state = $this->state();
        $customizeUser = $this->customizeUser();
        $api = $this->api();
        foreach ([null, '', 0, 123] as $stored) {
            $state::$passwords[self::VIDEO] = $stored;
            $this->newRequest('123');
            $this->assertTrue($customizeUser::videoPasswordIsGood(self::VIDEO));
            // Force the listing to load the getter, even for a stale password flag.
            $row = ['id' => self::VIDEO, 'video_password' => '1', 'sources' => ['src']];
            $this->assertTrue($api::filter($row, ['video_password' => '123']));
        }
        unset($state::$passwords[self::VIDEO]);
        $this->assertFalse($api->get_api_video_file(['videos_id' => self::VIDEO])->error);
    }

    public function testSuccessfulApiChecksReserveAndRefundOnlyOncePerRequest()
    {
        $api = $this->api();
        $state = $this->state();
        $parameters = ['videos_id' => self::VIDEO, 'video_password' => 'right-password'];
        foreach (['get_api_likes', 'get_api_adsInfo', 'get_api_video_file'] as $method) {
            $this->assertFalse($api->$method($parameters)->error);
        }
        $row = ['id' => (string) self::VIDEO, 'video_password' => '1', 'sources' => ['src']];
        $this->assertTrue($api::filter($row, $parameters));
        $this->assertCount(1, $state::$increments);
        $this->assertCount(1, $state::$decrements);
        $this->assertCount(1, $state::$verified);
        $this->assertSame(0, $state::$counts[$this->key(self::VIDEO)]);

        // A changed candidate or stored password must invalidate a successful memo too.
        $this->assertTrue($api->get_api_likes(['videos_id' => self::VIDEO, 'video_password' => 'wrong'])->error);
        $state::$passwords[self::VIDEO] = 'changed';
        $this->assertTrue($api->get_api_likes($parameters)->error);
        $this->assertSame(2, $state::$counts[$this->key(self::VIDEO)]);
        $this->assertCount(3, $state::$increments);
    }
}
