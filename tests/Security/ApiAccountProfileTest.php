<?php
namespace Tests\Security\ApiAccountProfileFixtures;

class GuardDenied extends \RuntimeException {}
function forbiddenPage($message, $log = false) { throw new GuardDenied($message); }
function forbidIfNotPost() { if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { forbiddenPage('POST required'); } }
function _error_log(...$args) {}
class AVideoLog { public static $ERROR = 'error'; }
class ObjectYPT { public static function deleteCache($key) {} }
class UserAccountMutationLock {
    public static $works = true;
    public static function acquire($id) { return self::$works ? new self() : false; }
}
class User {
    public static $logged = true;
    public static $checks = 0;
    public static $invalidateSecond = false;
    public static $saved = 0;
    public static $emails = 0;
    public static $mailFails = false;
    public static $row;
    private $data;
    private $credential;
    public function __construct($id, $name = '', $password = '') { $this->data = self::$row; $this->credential = [$name, $password]; }
    public static function isLogged() { return self::$logged; }
    public static function getId() { return self::$logged ? 42 : 0; }
    public static function getName() { return self::$row['name']; }
    public function getVerifiedCredentialsUserId($encoded, $count) {
        self::$checks++;
        if (self::$invalidateSecond && self::$checks > 1) { return 0; }
        return !$encoded && $count && $this->credential === ['member', 'current-password'] ? 42 : 0;
    }
    public function getUser() { return 'member'; }
    public function getEmail() { return $this->data['email']; }
    public function getEmailVerified() { return $this->data['verified']; }
    public function getPhone() { return $this->data['phone']; }
    public function setEmail($value) { $this->data['email'] = $value; $this->data['verified'] = false; return true; }
    public function setName($value) { $this->data['name'] = strip_tags($value); }
    public function setPhone($value) { $this->data['phone'] = $value; }
    public function setPassword($value) { $this->data['password'] = $value; }
    public function setRecoverPass($force) { $this->data['recoverPass'] = $force ? 'changed-recovery-fixture' : 'unchanged'; }
    public function save() { self::$saved++; self::$row = $this->data; return 42; }
    public static function isEmailUniqeOrFromUser($email, $id) { return $email !== 'taken@example.invalid'; }
    public static function updateSessionInfo() {}
    public static function sendVerificationLink($id) { self::$emails++; if (self::$mailFails) { throw new \RuntimeException('Fixture mail outage'); } return true; }
}

// Execute the production method, with controlled authentication/storage/mail.
$accountProfileSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/API.php');
$accountProfileStart = strpos($accountProfileSource, 'public function set_api_account_profile(');
$accountProfileEnd = strpos($accountProfileSource, 'public function get_api_signUp(', $accountProfileStart);
if ($accountProfileStart === false || $accountProfileEnd === false) { throw new \RuntimeException('Account API method not found'); }
eval('namespace ' . __NAMESPACE__ . '; class API { private function checkRateLimit(...$args) {} '
    . substr($accountProfileSource, $accountProfileStart, $accountProfileEnd - $accountProfileStart) . '}');
unset($accountProfileSource, $accountProfileStart, $accountProfileEnd);

namespace Tests\Security;
use PHPUnit\Framework\TestCase;
use Tests\Security\ApiAccountProfileFixtures\API;
use Tests\Security\ApiAccountProfileFixtures\User;
use Tests\Security\ApiAccountProfileFixtures\GuardDenied;
use Tests\Security\ApiAccountProfileFixtures\UserAccountMutationLock;

class ApiAccountProfileTest extends TestCase
{
    protected function setUp(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        User::$logged = true; User::$checks = 0; User::$invalidateSecond = false;
        User::$saved = 0; User::$emails = 0; User::$mailFails = false; UserAccountMutationLock::$works = true;
        User::$row = ['email' => 'member@example.invalid', 'verified' => true, 'name' => 'Member Name', 'phone' => '', 'password' => 'original', 'isAdmin' => false, 'canUpload' => true];
        $GLOBALS['advancedCustomUser'] = (object) [];
    }
    private function request($extra = []) {
        return (new API())->set_api_account_profile($extra + ['user' => 'member', 'pass' => 'current-password', 'expected_users_id' => 42, 'action' => 'read']);
    }
    public function testReadReturnsOnlyOwnAllowlistedProfile(): void {
        $result = $this->request();
        $this->assertFalse($result->error);
        $this->assertSame(['error', 'msg', 'response'], array_keys((array) $result));
        $this->assertSame(['id', 'user', 'name', 'email', 'emailVerified', 'phone', 'verificationSent', 'passwordChanged'], array_keys($result->response));
        $this->assertSame(0, User::$saved);
    }
    /** @dataProvider deniedRequests */
    public function testWrongCredentialsOrAnotherAccountAreRefused($extra, $logged, $method): void {
        User::$logged = $logged; $_SERVER['REQUEST_METHOD'] = $method;
        $this->expectException(GuardDenied::class);
        $this->request($extra);
    }
    public static function deniedRequests(): array {
        return [[['pass' => 'wrong'], true, 'POST'], [['expected_users_id' => 7], true, 'POST'], [[], false, 'POST'], [[], true, 'GET'], [['pass' => '_user_hash_fixture'], true, 'POST']];
    }
    public function testEmailChangesRequireNewVerificationAndCannotSetPrivileges(): void {
        $result = $this->request(['action' => 'save', 'email' => 'new@example.invalid', 'emailVerified' => 1, 'isAdmin' => 1, 'canUpload' => 0, 'name' => 'Updated Name']);
        $this->assertFalse($result->error);
        $this->assertFalse($result->response['emailVerified']);
        $this->assertTrue($result->response['verificationSent']);
        $this->assertFalse(User::$row['isAdmin']);
        $this->assertTrue(User::$row['canUpload']);
        $this->assertSame(1, User::$emails);
        $this->assertSame('changed-recovery-fixture', User::$row['recoverPass']);
    }
    /** @dataProvider invalidFields */
    public function testInvalidFieldsDoNotSave($fields): void {
        $result = $this->request($fields + ['action' => 'save']);
        $this->assertTrue($result->error);
        $this->assertSame(0, User::$saved);
        $this->assertArrayNotHasKey('session_id', (array) $result);
    }
    public static function invalidFields(): array {
        return [[['email' => 'not-an-email']], [['email' => 'taken@example.invalid']], [['name' => []]], [['newPassword' => 'short']], [['name' => '']], [['phone' => str_repeat('x', 46)]], [['newPassword' => '_user_hash_reserved']]];
    }
    public function testCurrentEmailAndEmptyPasswordPreserveCredentials(): void {
        $result = $this->request(['action' => 'save', 'email' => 'member@example.invalid', 'newPassword' => '']);
        $this->assertFalse($result->error);
        $this->assertTrue(User::$row['verified']);
        $this->assertSame('original', User::$row['password']);
        $this->assertSame(0, User::$emails);
    }
    public function testPasswordChangeAndUnicodeName(): void {
        $result = $this->request(['action' => 'save', 'newPassword' => 'new password with spaces', 'name' => str_repeat('é', 60)]);
        $this->assertFalse($result->error);
        $this->assertTrue($result->response['passwordChanged']);
        $this->assertSame('new password with spaces', User::$row['password']);
        $this->assertSame('changed-recovery-fixture', User::$row['recoverPass']);
    }
    public function testConcurrentCredentialChangeRefusesSave(): void {
        User::$invalidateSecond = true;
        $this->assertTrue($this->request(['action' => 'save'])->error);
        $this->assertSame(0, User::$saved);
    }
    public function testUnavailableMutationLockRefusesSave(): void {
        UserAccountMutationLock::$works = false;
        $this->assertTrue($this->request(['action' => 'save'])->error);
        $this->assertSame(0, User::$saved);
    }
    public function testMailFailureDoesNotHideAnAlreadySavedPasswordChange(): void {
        User::$mailFails = true;
        $result = $this->request(['action' => 'save', 'email' => 'new@example.invalid', 'newPassword' => 'new password fixture']);
        $this->assertFalse($result->error);
        $this->assertFalse($result->response['verificationSent']);
        $this->assertTrue($result->response['passwordChanged']);
        $this->assertSame(1, User::$saved);
    }
}
