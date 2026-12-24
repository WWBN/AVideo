<?php

namespace Tests\Security;

require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsAccount.php';

use PHPUnit\Framework\TestCase;

/** In-memory users table with the semantics of LoginAVideoUserStore. */
class LoginAVideoMemoryStore implements \LoginAVideoUserStoreInterface
{
    public $rows = [];
    public $options = [];
    public $secured = [];
    public $nextId = 100;

    public function add($id, array $row, array $options = [])
    {
        $this->rows[$id] = $row + ['id' => $id, 'email' => '', 'emailVerified' => 1, 'isAdmin' => 0, 'status' => 'a', 'name' => '', 'first_name' => '', 'last_name' => '', 'photoURL' => '', 'password' => 'original'];
        $this->options[$id] = $options;
    }

    public function findIdByBinding($key, $value)
    {
        foreach ($this->options as $id => $options) {
            if (array_key_exists($key, $options) && (string) $options[$key] === (string) $value) {
                return $id;
            }
        }
        return 0;
    }

    public function lockAccount($users_id, $key = null, $value = null)
    {
        return $key === null || (string) ($this->options[$users_id][$key] ?? '') === (string) $value;
    }

    public function getUser($users_id)
    {
        return $this->rows[$users_id] ?? null;
    }

    public function findByEmail($email)
    {
        return array_values(array_filter($this->rows, function ($row) use ($email) {
            return strcasecmp($row['user'], $email) === 0 || strcasecmp(trim((string) $row['email']), $email) === 0;
        }));
    }

    public function usernameExists($username)
    {
        foreach ($this->rows as $row) {
            if (strcasecmp($row['user'], $username) === 0) {
                return true;
            }
        }
        return false;
    }

    public function createUser($username, $name, $email, $emailVerified, array $externalOptions)
    {
        if ($this->usernameExists($username)) {
            return 0;
        }
        $id = $this->nextId++;
        $this->add($id, ['user' => $username, 'name' => $name, 'email' => $email, 'emailVerified' => $emailVerified ? 1 : 0], $externalOptions);
        return $id;
    }

    public function addBinding($users_id, $key, $value)
    {
        $this->options[$users_id][$key] = (string) $value;
        return true;
    }

    public function removeBindings($users_id, array $prefixes, $keepKey)
    {
        foreach (array_keys($this->options[$users_id]) as $key) {
            foreach ($prefixes as $prefix) {
                if ($key !== $keepKey && strpos($key, $prefix) === 0) {
                    unset($this->options[$users_id][$key]);
                }
            }
        }
        return true;
    }

    public function secureUnverifiedAccount($users_id, $email = null, array $bindings = [])
    {
        if (trim((string) $this->rows[$users_id]['email']) === '') {
            $this->rows[$users_id]['email'] = $email;
        }
        $this->removeBindings($users_id, ['loginAVideo', 'socialLogin'], null);
        $this->options[$users_id] += $bindings;
        $this->rows[$users_id]['emailVerified'] = 1;
        $this->rows[$users_id]['password'] = 'random';
        $this->secured[] = $users_id;
        return true;
    }

    public function fillEmptyProfile($users_id, array $profile)
    {
        $map = ['name' => 'name', 'first_name' => 'first_name', 'last_name' => 'last_name', 'email' => 'email', 'picture' => 'photoURL'];
        foreach ($map as $from => $to) {
            if (trim((string) $this->rows[$users_id][$to]) === '' && (string) $profile[$from] !== '') {
                $this->rows[$users_id][$to] = $profile[$from];
                if ($to === 'email') {
                    $this->rows[$users_id]['emailVerified'] = 1;
                }
            }
        }
        return true;
    }
}

/**
 * LoginAVideo account linking: the same verified email lands on the same account from any provider; an unverified
 * email never selects an account; an account whose email was never confirmed is secured before its real owner gets
 * in; ambiguous emails and admin accounts are refused before anything is changed.
 */
class LoginSocialPlatformsAccountBindingTest extends TestCase
{
    /** @var LoginAVideoMemoryStore */
    private $store;
    private $logged = [];

    protected function setUp(): void
    {
        $this->store = new LoginAVideoMemoryStore();
        $this->logged = [];
    }

    private function account($allowAdmins = false)
    {
        return new \LoginAVideoAccount($this->store, $allowAdmins, function ($message) {
            $this->logged[] = $message;
        });
    }

    private function identity(array $override = [])
    {
        return $override + [
            'provider' => 'google',
            'provider_user_id' => 'g-1',
            'email' => 'ann@example.com',
            'email_verified' => true,
            'name' => 'Ann Lee',
            'given_name' => 'Ann',
            'family_name' => 'Lee',
            'picture' => 'https://images.example/ann.jpg',
        ];
    }

    private function snapshot()
    {
        return [$this->store->rows, $this->store->options];
    }

    private function assertRefusedWithoutChanges($reason, array $identity, $allowAdmins = false)
    {
        $before = $this->snapshot();
        try {
            $this->account($allowAdmins)->resolve($identity);
            $this->fail('Login was not refused');
        } catch (\LoginAVideoException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertNotSame('', $e->getMessage(), 'the user sees a message');
        }
        $this->assertSame($before, $this->snapshot(), 'nothing changed');
    }

    public function testBindingKeyHasItsOwnPrefix()
    {
        $this->assertSame('loginAVideoGoogle', \LoginAVideoAccount::bindingKey('google'));
        $this->assertSame('loginAVideoLinkedin', \LoginAVideoAccount::bindingKey('linkedin'));
        $this->assertStringStartsNotWith('socialLogin', \LoginAVideoAccount::bindingKey('facebook'));
    }

    public function testExistingBindingSelectsTheAccount()
    {
        $this->store->add(5, ['user' => 'ann', 'email' => 'other@example.com'], ['loginAVideoGoogle' => 'g-1']);
        $result = $this->account()->resolve($this->identity());
        $this->assertSame(5, $result['users_id']);
        $this->assertSame('binding', $result['linked']);
        $this->assertSame('other@example.com', $this->store->rows[5]['email'], 'email kept');
    }

    public function testSiteOwnSocialLoginBindingIsNotUsed()
    {
        // socialLoginFacebook holds the id from the site's own Facebook app: a different id space.
        $this->store->add(6, ['user' => 'Facebook_f-1'], ['socialLoginFacebook' => 'f-1']);
        $result = $this->account()->resolve($this->identity(['provider' => 'facebook', 'provider_user_id' => 'f-1', 'email' => '', 'email_verified' => false]));
        $this->assertNotSame(6, $result['users_id']);
    }

    public function testVerifiedEmailFromTwoProvidersLandsOnTheSameAccount()
    {
        $first = $this->account()->resolve($this->identity());
        $this->assertTrue($first['created']);
        $this->assertSame('ann@example.com', $this->store->rows[$first['users_id']]['user']);
        $this->assertSame(1, $this->store->rows[$first['users_id']]['emailVerified']);

        $second = $this->account()->resolve($this->identity(['provider' => 'facebook', 'provider_user_id' => 'f-9', 'email' => 'ANN@example.com']));
        $this->assertSame($first['users_id'], $second['users_id']);
        $this->assertSame('email', $second['linked']);
        $this->assertSame(['loginAVideoGoogle' => 'g-1', 'loginAVideoFacebook' => 'f-9'], $this->store->options[$first['users_id']]);

        // and the second provider is now bound by id
        $this->assertSame('binding', $this->account()->resolve($this->identity(['provider' => 'facebook', 'provider_user_id' => 'f-9', 'email' => '', 'email_verified' => false]))['linked']);
    }

    public function testVerifiedEmailFindsAnAccountByUsersEmail()
    {
        $this->store->add(7, ['user' => 'ann_streamer', 'email' => 'Ann@Example.com']);
        $this->assertSame(7, $this->account()->resolve($this->identity())['users_id']);
        $this->assertSame([], $this->store->secured);
    }

    public function testUnverifiedEmailNeverSelectsAnAccount()
    {
        $this->store->add(8, ['user' => 'ann@example.com', 'email' => 'ann@example.com']);
        $this->store->add(9, ['user' => 'ann2', 'email' => 'ann@example.com']);
        $result = $this->account()->resolve($this->identity(['provider' => 'microsoft', 'provider_user_id' => 'ms-1', 'email_verified' => false]));
        $this->assertNotContains($result['users_id'], [8, 9]);
        $created = $this->store->rows[$result['users_id']];
        $this->assertSame('ypt_microsoft_ms-1', $created['user']);
        $this->assertSame('', $created['email'], 'the unverified email is not stored');
        $this->assertSame(0, $created['emailVerified']);
        $this->assertSame([], $this->store->options[8]);
        $this->assertSame([], $this->store->options[9]);
    }

    public function testUnverifiedEmailStaysUnboundToTheExistingUsername()
    {
        // A local account that happens to have the bound username but no binding is never taken over.
        $this->store->add(10, ['user' => 'ypt_microsoft_ms-1']);
        $this->assertRefusedWithoutChanges('username_taken', $this->identity(['provider' => 'microsoft', 'provider_user_id' => 'ms-1', 'email_verified' => false]));
    }

    public function testLongProviderIdsAreHashedIntoTheUsername()
    {
        $username = \LoginAVideoAccount::boundUsername('apple', str_repeat('0', 44) . '.abc');
        $this->assertLessThanOrEqual(45, strlen($username));
        $this->assertStringStartsWith('ypt_apple_', $username);
        $this->assertNotSame($username, \LoginAVideoAccount::boundUsername('apple', str_repeat('0', 44) . '.abd'));
        $this->assertNotSame(\LoginAVideoAccount::boundUsername('x', 'a b'), \LoginAVideoAccount::boundUsername('x', 'ab'));
    }

    public function testAccountWithUnconfirmedEmailIsSecuredBeforeTheOwnerGetsIn()
    {
        $this->store->add(11, ['user' => 'squatter', 'email' => 'ann@example.com', 'emailVerified' => 0], [
            'socialLoginFacebook' => 'squatter-fb',
            'loginAVideoTwitch' => 'squatter-tw',
            'otherPluginOption' => 'kept',
        ]);
        $result = $this->account()->resolve($this->identity());
        $this->assertSame(11, $result['users_id']);
        $this->assertSame([11], $this->store->secured);
        $this->assertSame('random', $this->store->rows[11]['password']);
        $this->assertSame(1, $this->store->rows[11]['emailVerified']);
        $this->assertSame(['otherPluginOption' => 'kept', 'loginAVideoGoogle' => 'g-1'], $this->store->options[11]);
        $this->assertNotEmpty($this->logged);
    }

    public function testConfirmedAccountIsNotSecuredAgain()
    {
        $this->store->add(12, ['user' => 'ann@example.com', 'email' => 'ann@example.com', 'emailVerified' => 1], ['socialLoginGoogle' => 'own-app-id']);
        $this->account()->resolve($this->identity());
        $this->assertSame([], $this->store->secured);
        $this->assertSame('original', $this->store->rows[12]['password']);
        $this->assertSame('own-app-id', $this->store->options[12]['socialLoginGoogle']);
    }

    /** GHSA-x9jh-m628-84fg: a username equal to the verified email does not prove that the account belongs to its owner. */
    public function testUsernameMatchWithAnotherEmailIsRefusedWithoutChanges()
    {
        foreach ([1, 0] as $verified) {
            $this->store->add(30, ['user' => 'Ann@example.com', 'email' => 'other@example.org', 'emailVerified' => $verified], ['loginAVideoTwitch' => 'tw']);
            $this->assertRefusedWithoutChanges('username_email_mismatch', $this->identity());
        }
        $this->assertCount(2, $this->logged);
    }

    public function testUsernameMatchWithAnotherEmailDoesNotBlockTheAccountWithTheEmail()
    {
        foreach ([1, 0] as $verified) {
            $this->setUp();
            $this->store->add(30, ['user' => 'Ann@example.com', 'email' => 'other@example.org'], ['loginAVideoTwitch' => 'tw']);
            $this->store->add(31, ['user' => 'ann_a', 'email' => 'ann@example.com', 'emailVerified' => $verified]);
            $named = [$this->store->rows[30], $this->store->options[30]];
            $result = $this->account()->resolve($this->identity());
            $this->assertSame(31, $result['users_id']);
            $this->assertSame('email', $result['linked']);
            $this->assertSame($verified ? [] : [31], $this->store->secured);
            $this->assertSame(['loginAVideoGoogle' => 'g-1'], $this->store->options[31]);
            $this->assertSame($named, [$this->store->rows[30], $this->store->options[30]], 'the other account is untouched');
            $this->assertStringContainsString('account 30 ', $this->logged[0]);
        }
    }

    public function testSelectionRulesStillApplyAfterIgnoringTheUsernameMatch()
    {
        $this->store->add(30, ['user' => 'ann@example.com', 'email' => 'other@example.org']);
        $this->store->add(31, ['user' => 'ann_a', 'email' => 'ann@example.com', 'emailVerified' => 0]);
        $this->store->add(32, ['user' => 'ann_b', 'email' => 'ann@example.com', 'emailVerified' => 0]);
        $this->assertRefusedWithoutChanges('ambiguous_email', $this->identity());
        $this->store->rows[32]['isAdmin'] = $this->store->rows[32]['emailVerified'] = 1;
        $this->assertRefusedWithoutChanges('admin', $this->identity());
        $this->store->rows[32]['isAdmin'] = 0;
        $this->assertSame(32, $this->account()->resolve($this->identity())['users_id']);
    }

    public function testUsernameMatchWithoutEmailIsSecuredEvenWhenMarkedVerified()
    {
        $this->store->add(32, ['user' => 'ann@example.com', 'email' => ' ', 'emailVerified' => 1], ['loginAVideoTwitch' => 'tw']);
        $this->assertSame(32, $this->account()->resolve($this->identity())['users_id']);
        $this->assertSame([32], $this->store->secured);
        $this->assertSame('ann@example.com', $this->store->rows[32]['email']);
        $this->assertSame(1, $this->store->rows[32]['emailVerified']);
        $this->assertSame(['loginAVideoGoogle' => 'g-1'], $this->store->options[32]);
    }

    public function testChangedEmailIsRecheckedBeforeBindingOrSecuring()
    {
        $this->store = new class extends LoginAVideoMemoryStore {
            public function findByEmail($email)
            {
                // The lookup saw a blank email. The fresh getUser() read has the current address.
                return [['id' => 30, 'user' => $email, 'email' => '']];
            }
        };
        foreach ([0, 1] as $verified) {
            $this->store->add(30, ['user' => 'ann@example.com', 'email' => 'other@example.org', 'emailVerified' => $verified]);
            $this->assertRefusedWithoutChanges('username_email_mismatch', $this->identity());
        }
    }

    public function testSeveralAccountsPreferTheUsernameMatch()
    {
        $this->store->add(13, ['user' => 'ann_a', 'email' => 'ann@example.com', 'emailVerified' => 0]);
        $this->store->add(14, ['user' => 'ANN@example.com', 'email' => '', 'emailVerified' => 0]);
        $this->store->add(15, ['user' => 'ann_b', 'email' => 'ann@example.com', 'emailVerified' => 0]);
        $this->assertSame(14, $this->account()->resolve($this->identity())['users_id']);
    }

    public function testVerifiedEmailWinsOverEmptyUsernameMatch()
    {
        $this->store->add(13, ['user' => 'ann_a', 'email' => 'ANN@example.com', 'emailVerified' => 1]);
        $this->store->add(14, ['user' => 'ann@example.com', 'email' => ' ', 'emailVerified' => 1], ['socialLoginTwitter' => 'old']);
        $this->store->add(15, ['user' => 'ann_b', 'email' => 'ann@example.com', 'emailVerified' => 0]);
        $before = [$this->store->rows[14], $this->store->options[14]];
        $this->assertSame(13, $this->account()->resolve($this->identity())['users_id']);
        $this->assertSame(['loginAVideoGoogle' => 'g-1'], $this->store->options[13]);
        $this->assertSame([], $this->store->secured);
        $this->assertSame($before, [$this->store->rows[14], $this->store->options[14]]);
    }

    public function testTwoVerifiedEmailsRemainAmbiguousWithAnEmptyUsernameMatch()
    {
        $this->store->add(13, ['user' => 'ann_a', 'email' => 'ann@example.com']);
        $this->store->add(14, ['user' => 'ANN@example.com', 'email' => '', 'emailVerified' => 0]);
        $this->store->add(15, ['user' => 'ann_b', 'email' => 'ann@example.com']);
        $this->assertRefusedWithoutChanges('ambiguous_email', $this->identity());
    }

    public function testUsernameWithMatchingNonemptyEmailKeepsPriority()
    {
        $this->store->add(13, ['user' => 'ann_a', 'email' => 'ann@example.com']);
        $this->store->add(14, ['user' => 'ANN@example.com', 'email' => ' ann@example.com ', 'emailVerified' => 0]);
        $this->assertSame(14, $this->account()->resolve($this->identity())['users_id']);
        $this->assertSame([14], $this->store->secured);
    }

    public function testSeveralAccountsThenTheOnlyVerifiedOne()
    {
        $this->store->add(16, ['user' => 'ann_a', 'email' => 'ann@example.com', 'emailVerified' => 0]);
        $this->store->add(17, ['user' => 'ann_b', 'email' => 'ann@example.com', 'emailVerified' => 1]);
        $this->assertSame(17, $this->account()->resolve($this->identity())['users_id']);
    }

    public function testSeveralAccountsStillTiedAreRefused()
    {
        $this->store->add(18, ['user' => 'ann_a', 'email' => 'ann@example.com', 'emailVerified' => 1]);
        $this->store->add(19, ['user' => 'ann_b', 'email' => 'ann@example.com', 'emailVerified' => 1]);
        $this->assertRefusedWithoutChanges('ambiguous_email', $this->identity());
        $this->assertNotEmpty($this->logged);

        $this->store->add(20, ['user' => 'ann_c', 'email' => 'zed@example.com', 'emailVerified' => 0]);
        $this->store->add(21, ['user' => 'ann_d', 'email' => 'zed@example.com', 'emailVerified' => 0]);
        $this->assertRefusedWithoutChanges('ambiguous_email', $this->identity(['email' => 'zed@example.com']));
    }

    public function testAdminIsRefusedWithoutTheFlag()
    {
        $this->store->add(1, ['user' => 'admin', 'email' => 'ann@example.com', 'isAdmin' => 1, 'emailVerified' => 0]);
        $this->assertRefusedWithoutChanges('admin', $this->identity());

        $this->store->options[1] = ['loginAVideoGoogle' => 'g-1'];
        $this->assertRefusedWithoutChanges('admin', $this->identity());
    }

    public function testAccountLockIsReleasedEvenWhileTheRefusalExceptionIsKept()
    {
        $this->store = new class extends LoginAVideoMemoryStore {
            public $guard;

            public function lockAccount($users_id, $key = null, $value = null)
            {
                $lock = new \stdClass();
                $this->guard = \WeakReference::create($lock);
                return $lock;
            }
        };
        $this->store->add(1, ['user' => 'admin', 'email' => 'ann@example.com', 'isAdmin' => 1]);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $this->account()->resolve($this->identity());
            $this->fail('The admin account must be refused');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('admin', $e->reason);
            $this->assertNull($this->store->guard->get(), 'The exception trace retained the account lock');
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testEmailNamedAdminIsRefusedBeforeSecuringAnEmptyEmail()
    {
        $this->store->add(1, ['user' => 'ann@example.com', 'email' => '', 'isAdmin' => 1]);
        $this->assertRefusedWithoutChanges('admin', $this->identity());
        $this->assertSame([], $this->store->secured);
    }

    public function testAdminIsAllowedWithTheFlag()
    {
        $this->store->add(1, ['user' => 'admin', 'email' => 'ann@example.com', 'isAdmin' => 1]);
        $this->assertSame(1, $this->account(true)->resolve($this->identity())['users_id']);
    }

    public function testInactiveAccountIsRefusedWithoutChanges()
    {
        $this->store->add(22, ['user' => 'ann', 'email' => 'ann@example.com', 'status' => 'i', 'emailVerified' => 0]);
        $this->assertRefusedWithoutChanges('inactive', $this->identity());
    }

    public function testProfileFillsOnlyEmptyFields()
    {
        $this->store->add(23, ['user' => 'ann@example.com', 'email' => 'ann@example.com', 'name' => 'Chosen Name', 'first_name' => '', 'last_name' => 'Kept', 'photoURL' => 'videos/userPhoto/photo23.png']);
        $this->account()->resolve($this->identity());
        $row = $this->store->rows[23];
        $this->assertSame('Chosen Name', $row['name']);
        $this->assertSame('Ann', $row['first_name']);
        $this->assertSame('Kept', $row['last_name']);
        $this->assertSame('videos/userPhoto/photo23.png', $row['photoURL']);
    }

    public function testNewAccountGetsTheProfile()
    {
        $result = $this->account()->resolve($this->identity());
        $row = $this->store->rows[$result['users_id']];
        $this->assertSame('Ann Lee', $row['name']);
        $this->assertSame('Ann', $row['first_name']);
        $this->assertSame('Lee', $row['last_name']);
        $this->assertSame('https://images.example/ann.jpg', $row['photoURL']);
    }

    public function testUnverifiedEmailIsNeverFilledIntoAnAccount()
    {
        $this->store->add(24, ['user' => 'bound', 'email' => ''], ['loginAVideoMicrosoft' => 'ms-2']);
        $this->account()->resolve($this->identity(['provider' => 'microsoft', 'provider_user_id' => 'ms-2', 'email_verified' => false]));
        $this->assertSame('', $this->store->rows[24]['email']);
    }

    public function testVerifiedEmailFillsAnEmptyEmail()
    {
        $this->store->add(25, ['user' => 'bound', 'email' => '', 'emailVerified' => 0], ['loginAVideoGoogle' => 'g-1']);
        $this->account()->resolve($this->identity());
        $this->assertSame('ann@example.com', $this->store->rows[25]['email']);
    }

    public function testCreateRaceNeverTouchesTheOtherAccount()
    {
        $store = new class extends LoginAVideoMemoryStore {
            public function findByEmail($email)
            {
                return [];
            }
        };
        $store->add(26, ['user' => 'ann@example.com', 'email' => 'ann@example.com']);
        $this->store = $store;
        $this->assertRefusedWithoutChanges('create_failed', $this->identity());
    }

    public function testMissingIdentityIsRefused()
    {
        $this->assertRefusedWithoutChanges('identity', $this->identity(['provider_user_id' => '']));
    }
}
