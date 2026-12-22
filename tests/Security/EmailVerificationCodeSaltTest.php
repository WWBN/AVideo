<?php

namespace Tests\Security\EmailVerificationSaltFixtures;

function _error_log($message, $type = '') {}

function _json_decode($object, $associative = false)
{
    return json_decode($object, $associative);
}

class UserStore
{
    public static $rows = [];
}

// Runs the production User::verifyCode()/createVerificationCode()/decodeVerificationCode() bodies against an
// in-memory user table, without loading the configuration or the database (same harness as EmailVerificationCodeTest).
$emailVerificationSaltSource = file_get_contents(dirname(__DIR__, 2) . '/objects/user.php');
$emailVerificationSaltMethods = '';
foreach (['public static function verifyCode(', 'public static function createVerificationCode(', 'public static function decodeVerificationCode('] as $emailVerificationSaltSignature) {
    $emailVerificationSaltStart = strpos($emailVerificationSaltSource, $emailVerificationSaltSignature);
    $emailVerificationSaltDepth = 0;
    for ($emailVerificationSaltIndex = strpos($emailVerificationSaltSource, '{', $emailVerificationSaltStart); $emailVerificationSaltIndex < strlen($emailVerificationSaltSource); $emailVerificationSaltIndex++) {
        if ($emailVerificationSaltSource[$emailVerificationSaltIndex] === '{') {
            $emailVerificationSaltDepth++;
        } elseif ($emailVerificationSaltSource[$emailVerificationSaltIndex] === '}' && --$emailVerificationSaltDepth === 0) {
            break;
        }
    }
    $emailVerificationSaltMethods .= substr($emailVerificationSaltSource, $emailVerificationSaltStart, $emailVerificationSaltIndex - $emailVerificationSaltStart + 1) . "\n";
}
eval('namespace ' . __NAMESPACE__ . '; use stdClass;
class User {
    private $id; private $recoverPass; private $emailVerified;
    public function __construct($id) {
        $this->id = (int) $id;
        $this->recoverPass = UserStore::$rows[$this->id]["recoverPass"] ?? null;
        $this->emailVerified = UserStore::$rows[$this->id]["emailVerified"] ?? 0;
    }
    public function getRecoverPass() { return strip_tags($this->recoverPass ?? ""); }
    public function setRecoverPass($forceChange = false) { $this->recoverPass = "token" . bin2hex(random_bytes(16)); return $this->recoverPass; }
    public function setEmailVerified($emailVerified) { $this->emailVerified = $emailVerified; }
    public function save() { UserStore::$rows[$this->id] = ["recoverPass" => $this->recoverPass, "emailVerified" => $this->emailVerified]; return $this->id; }
    ' . $emailVerificationSaltMethods . '
}');
unset($emailVerificationSaltSource, $emailVerificationSaltMethods, $emailVerificationSaltSignature, $emailVerificationSaltStart, $emailVerificationSaltDepth, $emailVerificationSaltIndex);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\EmailVerificationSaltFixtures\User;
use Tests\Security\EmailVerificationSaltFixtures\UserStore;

/**
 * GHSA-cgxg-w55c-w2m3: verification links carried sha256($global['salt']), the same value for every user. New links
 * must not contain it; links sent before the change (with the salt field) must keep working, and the per-user
 * recoverPass stays the only secret either way.
 */
class EmailVerificationCodeSaltTest extends TestCase
{
    private $previousSalt;
    private $hadSalt;

    protected function setUp(): void
    {
        $this->hadSalt = isset($GLOBALS['global']['salt']);
        $this->previousSalt = $this->hadSalt ? $GLOBALS['global']['salt'] : null;
        $GLOBALS['global']['salt'] = 'test-salt-' . bin2hex(random_bytes(8));
        unset($GLOBALS['_createVerificationCode']);
        UserStore::$rows = [
            21 => ['recoverPass' => null, 'emailVerified' => 0],
            22 => ['recoverPass' => 'stored-' . bin2hex(random_bytes(16)), 'emailVerified' => 0],
            23 => ['recoverPass' => null, 'emailVerified' => 0],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_createVerificationCode']);
        if ($this->hadSalt) {
            $GLOBALS['global']['salt'] = $this->previousSalt;
        } else {
            unset($GLOBALS['global']['salt']);
        }
    }

    private function saltHash()
    {
        return hash('sha256', $GLOBALS['global']['salt']);
    }

    private function code(array $fields)
    {
        return base64_encode(json_encode($fields));
    }

    public function testNewCodeDoesNotContainTheSaltHash()
    {
        $code = User::createVerificationCode(21);
        $json = base64_decode($code);
        $this->assertStringNotContainsString($this->saltHash(), $json);
        $this->assertStringNotContainsString($this->saltHash(), urlencode($code));
        $decoded = json_decode($json, true);
        $this->assertArrayNotHasKey('salt', $decoded);
        $this->assertSame(['users_id', 'recoverPass'], array_keys($decoded));
        $this->assertSame(UserStore::$rows[21]['recoverPass'], $decoded['recoverPass']);
    }

    public function testNewCodeFromTheEmailLinkVerifies()
    {
        // the email link is urlencode(code); the browser request gives the decoded value back in $_GET
        $code = urldecode(urlencode(User::createVerificationCode(21)));
        // same request: the cached code is returned again and still matches the stored token
        $this->assertSame($code, User::createVerificationCode(21));
        $this->assertTrue(User::verifyCode($code));
        $this->assertSame(1, UserStore::$rows[21]['emailVerified']);
    }

    public function testCodeWithoutSaltAndTheStoredTokenVerifies()
    {
        $this->assertTrue(User::verifyCode($this->code(['users_id' => 22, 'recoverPass' => UserStore::$rows[22]['recoverPass']])));
        $this->assertSame(1, UserStore::$rows[22]['emailVerified']);
    }

    public function testLinkSentBeforeTheChangeStillVerifies()
    {
        $code = $this->code(['users_id' => 22, 'salt' => $this->saltHash(), 'recoverPass' => UserStore::$rows[22]['recoverPass']]);
        $this->assertTrue(User::verifyCode($code));
        $this->assertSame(1, UserStore::$rows[22]['emailVerified']);
    }

    public function testMissingUserIdIsRefusedWithAndWithoutSalt()
    {
        $fields = ['recoverPass' => UserStore::$rows[22]['recoverPass']];
        $this->assertFalse(User::verifyCode($this->code($fields)));
        $fields['salt'] = $this->saltHash();
        $this->assertFalse(User::verifyCode($this->code($fields)));
        $this->assertSame(0, UserStore::$rows[22]['emailVerified']);
    }

    public function testWrongSaltIsStillRefused()
    {
        $recoverPass = UserStore::$rows[22]['recoverPass'];
        foreach (['wrong', '', null, 0, true, [], hash('sha256', 'other-salt')] as $salt) {
            $this->assertFalse(User::verifyCode($this->code(['users_id' => 22, 'salt' => $salt, 'recoverPass' => $recoverPass])), json_encode($salt));
            $this->assertSame(0, UserStore::$rows[22]['emailVerified'], json_encode($salt));
        }
    }

    public function testWrongOrEmptyTokenIsRefusedWithAndWithoutSalt()
    {
        $cases = [[22, 'wrong'], [22, ''], [22, true], [22, 1], [22, 0], [22, null], [22, []], [23, ''], [23, false], [23, null], [23, 0]];
        foreach ($cases as [$usersId, $recoverPass]) {
            foreach ([false, true] as $withSalt) {
                $fields = ['users_id' => $usersId, 'recoverPass' => $recoverPass];
                if ($withSalt) {
                    $fields['salt'] = $this->saltHash();
                }
                $label = json_encode([$usersId, $recoverPass, $withSalt]);
                $this->assertFalse(User::verifyCode($this->code($fields)), $label);
                $this->assertSame(0, UserStore::$rows[$usersId]['emailVerified'], $label);
            }
        }
        // no token at all, and another user's token
        $this->assertFalse(User::verifyCode($this->code(['users_id' => 23])));
        $this->assertFalse(User::verifyCode($this->code(['users_id' => 22])));
        $this->assertFalse(User::verifyCode($this->code(['users_id' => 23, 'recoverPass' => UserStore::$rows[22]['recoverPass']])));
        $this->assertSame(0, UserStore::$rows[23]['emailVerified']);
    }
}
