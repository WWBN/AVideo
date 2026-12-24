<?php

namespace Tests\Security;

require_once dirname(__DIR__) . '/fixtures/social-login-user.php';
require_once dirname(__DIR__, 2) . '/objects/SessionSignIn.php';

use PHPUnit\Framework\TestCase;
use Tests\Security\SocialLoginFixtures\User;
use Tests\Security\SocialLoginFixtures\UserStore;

/**
 * GHSA-9rvm-cfc4-q9g9: when the provider returns no email, the display name (chosen by the provider's user) selected
 * an existing local account and logged in to it without a password. It must never select an account; the account is
 * bound to the provider's user id.
 */
class SocialLoginAccountBindingTest extends TestCase
{
    private $savedGlobals = [];

    protected function setUp(): void
    {
        foreach (['global', 'config', 'advancedCustomUser', 'advancedCustom', '_SESSION', '_COOKIE', '_REQUEST', '_SERVER'] as $key) {
            $this->savedGlobals[$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
        }
        $GLOBALS['global'] = ['mysqli' => (object) ['insert_id' => 0, 'errno' => 1, 'error' => 'fixture failure']];
        $GLOBALS['config'] = null;
        $GLOBALS['advancedCustomUser'] = (object) ['forceLoginToBeTheEmail' => false, 'emailMustBeUnique' => false];
        $GLOBALS['advancedCustom'] = new \stdClass();
        $_SESSION = $_COOKIE = $_REQUEST = [];
        $_SERVER['HTTP_USER_AGENT'] = 'social-login-fixture';
        UserStore::$writes = UserStore::$groups = UserStore::$signIns = UserStore::$verifications = [];
        UserStore::$failWrite = UserStore::$regenerated = 0;
        UserStore::$cookie = null;
        UserStore::$rows = [
            1 => ['user' => 'admin', 'email' => '', 'isAdmin' => 1, 'photoURL' => 'https://graph.facebook.com/111/picture', 'externalOptions' => []],
            2 => ['user' => 'alice_streamer', 'email' => 'alice@example.net', 'isAdmin' => 0, 'photoURL' => '', 'externalOptions' => []],
            // created by a Facebook login without email before the binding existed
            3 => ['user' => 'John Smith', 'email' => '', 'isAdmin' => 0, 'photoURL' => 'https://graph.facebook.com/333/picture?width=150&height=150', 'externalOptions' => []],
            // created by an X login without email that used the default avatar
            4 => ['user' => 'bob', 'email' => '', 'isAdmin' => 0, 'photoURL' => 'https://abs.twimg.com/sticky/default_profile_images/default_profile_normal.png', 'externalOptions' => []],
        ];
        foreach (UserStore::$rows as $id => &$row) {
            $row += ['id' => $id, 'password' => str_repeat('a', 32), 'status' => 'a', 'channelName' => $row['user'], 'emailVerified' => 1];
        }
        unset($row);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $key => [$exists, $value]) {
            if ($exists) {
                $GLOBALS[$key] = $value;
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }

    private function profile($identifier, $displayName, $photoURL = '', $email = null)
    {
        return (object) ['identifier' => $identifier, 'displayName' => $displayName, 'photoURL' => $photoURL, 'email' => $email];
    }

    public function testDisplayNameNeverSelectsAnExistingAccount()
    {
        foreach ([['alice_streamer', 2], ['Alice_Streamer', 2], ['admin', 1], ['John Smith', 3], ['bob', 4]] as [$displayName, $victim]) {
            $id = User::getSocialLoginUserId('Twitter', $this->profile('999' . $victim, $displayName, 'https://pbs.twimg.com/profile_images/1/a_normal.jpg'));
            $this->assertNotSame($victim, $id, $displayName);
            $this->assertSame('Twitter_999' . $victim, UserStore::$rows[$id]['user'], $displayName);
        }
        // a default avatar is shared by many users and never proves identity
        $id = User::getSocialLoginUserId('Twitter', $this->profile('555', 'bob', UserStore::$rows[4]['photoURL']));
        $this->assertNotSame(4, $id);
        $this->assertSame([], UserStore::$rows[4]['externalOptions']);
        // an admin is never reattached, even with the same photo
        $this->assertNotSame(1, User::getSocialLoginUserId('Facebook', $this->profile('111', 'admin', UserStore::$rows[1]['photoURL'])));
    }

    public function testSameProviderUserGetsTheSameAccountBack()
    {
        $first = User::getSocialLoginUserId('Twitter', $this->profile('42', 'alice_streamer', 'https://pbs.twimg.com/profile_images/7/x.jpg'));
        $again = User::getSocialLoginUserId('Twitter', $this->profile('42', 'renamed_handle', 'https://pbs.twimg.com/profile_images/8/y.jpg'));
        $this->assertSame($first, $again);
        $this->assertSame('42', UserStore::$rows[$first]['externalOptions']['socialLoginTwitter']);
        // another provider user with the same display name gets its own account
        $this->assertNotSame($first, User::getSocialLoginUserId('Twitter', $this->profile('43', 'alice_streamer')));
    }

    public function testLegacyAccountIsReattachedOnlyWithItsOwnPhoto()
    {
        // another Facebook "John Smith" has a different id, so a different photo URL
        $other = User::getSocialLoginUserId('Facebook', $this->profile('444', 'John Smith', 'https://graph.facebook.com/444/picture?width=150&height=150'));
        $this->assertNotSame(3, $other);
        $this->assertSame([], UserStore::$rows[3]['externalOptions']);

        $owner = User::getSocialLoginUserId('Facebook', $this->profile('333', 'John Smith', UserStore::$rows[3]['photoURL']));
        $this->assertSame(3, $owner);
        $this->assertSame('333', UserStore::$rows[3]['externalOptions']['socialLoginFacebook']);

        // once bound, the photo no longer matters and nobody else can take it
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'John Smith', 'https://graph.facebook.com/333/picture?width=200')));
        $this->assertNotSame(3, User::getSocialLoginUserId('Facebook', $this->profile('445', 'John Smith', UserStore::$rows[3]['photoURL'])));
    }

    public function testUsernameSquattingTheBoundNameIsRefused()
    {
        UserStore::$rows[5] = ['user' => 'Twitter_77', 'email' => 'squatter@example.org', 'isAdmin' => 0, 'photoURL' => '', 'externalOptions' => []];
        $this->assertFalse(User::getSocialLoginUserId('Twitter', $this->profile('77', 'someone')));
    }

    public function testReattachedLegacyAccountSurvivesDisplayNameAndPhotoChanges()
    {
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'John Smith', UserStore::$rows[3]['photoURL'])));
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'Renamed Owner', 'https://graph.facebook.com/333/picture?width=200')));
        $this->assertCount(4, UserStore::$rows);
    }

    public function testNestedUnrelatedOptionCannotShadowTheRealBinding()
    {
        UserStore::$rows[1]['externalOptions'] = ['nested' => ['socialLoginFacebook' => '333']];
        UserStore::$rows[3]['externalOptions'] = ['socialLoginFacebook' => '333'];
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'Renamed')));
    }

    public function testBindingIsWrittenWithTheNewAccountAndPreservesDefaultGroups()
    {
        $GLOBALS['advancedCustomUser']->userDefaultUserGroup = (object) ['value' => 7];
        // A second write would fail, leaving an orphaned username in the original implementation.
        UserStore::$failWrite = 2;
        $id = User::getSocialLoginUserId('Twitter', $this->profile('42', 'Alice'), true);
        $this->assertNotFalse($id);
        $this->assertSame('42', UserStore::$rows[$id]['externalOptions']['socialLoginTwitter'] ?? null);
        $this->assertCount(1, UserStore::$writes);
        $this->assertSame([7], UserStore::$groups[$id]);
        $this->assertSame(1, UserStore::$rows[$id]['emailVerified']);
        $this->assertSame($id, User::getSocialLoginUserId('Twitter', $this->profile('42', 'Renamed')));
    }

    public function testFailedLegacyBindingIsRefusedAndCanBeRetried()
    {
        UserStore::$failWrite = 1;
        $profile = $this->profile('333', 'John Smith', UserStore::$rows[3]['photoURL']);
        $this->assertFalse(User::getSocialLoginUserId('Facebook', $profile));
        $this->assertSame([], UserStore::$rows[3]['externalOptions']);
        UserStore::$failWrite = 0;
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $profile));
    }

    public function testLongProviderIdentifierFitsTheUsernameColumnWithoutLosingIdentity()
    {
        $identifier = str_repeat('a', 64);
        $id = User::getSocialLoginUserId('Apple', $this->profile($identifier, 'Alice'));
        $this->assertNotFalse($id);
        $this->assertLessThanOrEqual(45, strlen(UserStore::$rows[$id]['user']));
        $this->assertSame($identifier, UserStore::$rows[$id]['externalOptions']['socialLoginApple']);
        $this->assertSame($id, User::getSocialLoginUserId('Apple', $this->profile($identifier, 'Renamed')));
        $other = User::getSocialLoginUserId('Apple', $this->profile(str_repeat('a', 63) . 'b', 'Alice'));
        $this->assertNotSame($id, $other);
    }

    public function testLegacyBindingPreservesOtherOptionsAndAccountFields()
    {
        UserStore::$rows[3]['externalOptions'] = ['verified' => true, 'otherPlugin' => ['enabled' => 1]];
        UserStore::$rows[3]['canUpload'] = 1;
        $before = UserStore::$rows[3];
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'John Smith', $before['photoURL'])));
        foreach (['password', 'isAdmin', 'status', 'channelName', 'canUpload'] as $field) {
            $this->assertSame($before[$field], UserStore::$rows[3][$field], $field);
        }
        $this->assertSame($before['externalOptions'] + ['socialLoginFacebook' => '333'], UserStore::$rows[3]['externalOptions']);
    }

    public function testSignInLabelBelongsOnlyToTheAuthenticatedSession()
    {
        $user = new User(2);
        $user->setSignInMethod(\SessionSignIn::social('github', 'verified@example.org', true));
        $this->assertSame(User::USER_LOGGED, $user->login(true));
        $label = \SessionSignIn::current($_SESSION);
        $this->assertSame('GitHub', $label['provider']);
        $this->assertSame('v***@example.org', $label['email']);
        $this->assertStringNotContainsString('verified@example.org', json_encode($_SESSION['signInMethod']));
        $this->assertNull(\SessionSignIn::current(['swapUser' => ['id' => 1]] + $_SESSION));
        $this->assertNull(\SessionSignIn::current(['user' => ['id' => 3]] + $_SESSION));
        $this->assertNull(\SessionSignIn::current(['user' => ['id' => 2]]));

        // A no-op login on an existing session cannot replace its sign-in source.
        $other = new User(3);
        $other->setSignInMethod(['method' => 'password']);
        $other->login(true);
        $this->assertSame($label, \SessionSignIn::current($_SESSION));
        unset($_SESSION['user']);
        $this->assertSame(User::USER_LOGGED, (new User(2))->login(true));
        $this->assertNull(\SessionSignIn::current($_SESSION));
    }

    public function testPasswordLoginOnlySetsTheIndicatorOnSuccess()
    {
        $GLOBALS['advancedCustom']->enableOldPassHashCheck = false;
        UserStore::$rows[2]['password'] = md5('sample');
        foreach (['wrong', 'sample'] as $pass) {
            $user = new User(0, 'alice_streamer', $pass);
            $user->login();
            $label = \SessionSignIn::current($_SESSION);
            if ($pass === 'wrong') {
                $this->assertNull($label);
            } else {
                $this->assertSame(['provider' => null, 'icon' => 'fas fa-key', 'email' => ''], $label);
            }
        }
    }

    public function testSocialLabelRequiresVerifiedEmailAndKnownProvider()
    {
        $profile = (object) ['email' => 'alex@example.org'];
        foreach ([null, false, 'different@example.org'] as $flag) {
            $profile->emailVerified = $flag;
            $this->assertSame('', \SessionSignIn::fromProfile('Google', $profile)['maskedEmail']);
        }
        $profile->emailVerified = $profile->email;
        $this->assertSame('a***@example.org', \SessionSignIn::fromProfile('Google', $profile)['maskedEmail']);
        $this->assertSame('***@example.org', \SessionSignIn::social('facebook', 'a@example.org', true)['maskedEmail']);
        $this->assertNull(\SessionSignIn::fromProfile('password', $profile));
        $this->assertNull(\SessionSignIn::social('unknown', '', false));
        $this->assertSame('', \SessionSignIn::social('facebook', 'alex@example.org', false)['maskedEmail']);
        $this->assertSame('', \SessionSignIn::social('facebook', 'invalid', true)['maskedEmail']);
    }

    public function testRestoredOrExternalCredentialsDoNotClaimPasswordSignIn()
    {
        foreach ([['sample', true, false], ['sample', false, true], ['_user_hash_sample', false, false]] as $case) {
            [$credential, $encoded, $external] = $case;
            $_SESSION = ['signInMethod' => ['users_id' => 2, 'method' => 'facebook']];
            UserStore::$rows[2]['password'] = md5($credential);
            $user = new User(0, 'alice_streamer', $credential);
            $this->assertSame(User::USER_LOGGED, $user->login(false, $encoded, $external));
            $this->assertNull(\SessionSignIn::current($_SESSION));
        }
    }

    public function testPasswordlessLoginKeepsTheSelectedIdDespiteEmailAliasCollision()
    {
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        UserStore::$rows[3]['user'] = 'alice@example.net';
        UserStore::$rows[4]['email'] = 'alice@example.net';
        UserStore::$rows[4]['isAdmin'] = 1;
        $id = User::getSocialLoginUserId('Facebook', $this->profile('333', 'alice@example.net', UserStore::$rows[3]['photoURL']));
        $this->assertSame(3, $id);
        $user = new User($id);
        $this->assertSame(User::USER_LOGGED, $user->login(true));
        $this->assertSame(3, $_SESSION['user']['id']);
        $this->assertSame(3, UserStore::$cookie);
        $this->assertSame([3], UserStore::$signIns);
        $this->assertSame(1, UserStore::$regenerated);
    }

    public function testPasswordlessLoginWithoutAnIdStillUsesTheExistingUsernamePath()
    {
        $this->assertSame(User::USER_LOGGED, (new User(0, 'John Smith'))->login(true));
        $this->assertSame(3, $_SESSION['user']['id']);
    }

    public function testPasswordlessLoginByIdStillRejectsInactiveAndUnverifiedAccounts()
    {
        UserStore::$rows[3]['status'] = 'i';
        $this->assertSame(User::USER_NOT_FOUND, (new User(3))->login(true));
        $this->assertArrayNotHasKey('user', $_SESSION);
        UserStore::$rows[3]['status'] = 'a';
        UserStore::$rows[3]['emailVerified'] = 0;
        $GLOBALS['advancedCustomUser']->unverifiedEmailsCanNOTLogin = true;
        $this->assertSame(User::USER_NOT_VERIFIED, (new User(3))->login(true));
        $this->assertSame([3], UserStore::$verifications);
        $this->assertNull(UserStore::$cookie);
    }

    public function testWebLoginRetainsVerificationOfAccountsCreatedByMobile()
    {
        $GLOBALS['advancedCustomUser']->unverifiedEmailsCanNOTLogin = true;
        $profile = $this->profile('42', 'Alice');
        $id = User::getSocialLoginUserId('Twitter', $profile);
        $this->assertSame(0, UserStore::$rows[$id]['emailVerified']);
        $this->assertSame($id, User::getSocialLoginUserId('Twitter', $profile, true));
        $this->assertSame(1, UserStore::$rows[$id]['emailVerified']);
        $this->assertSame(User::USER_LOGGED, (new User($id))->login(true));
    }

    /** The provider returned no email, so it confirmed nothing about an address the owner typed later in the profile. */
    public function testProviderIdSignInDoesNotConfirmATypedEmail()
    {
        $profile = $this->profile('42', 'Alice');
        $id = User::getSocialLoginUserId('Twitter', $profile);
        $user = new User($id);
        $user->setEmail('typed@example.net');
        $user->save();
        // The second account is found by the stored binding, not by its username.
        UserStore::$rows[3] = ['email' => ' typed2@example.net ', 'emailVerified' => 0, 'externalOptions' => ['socialLoginFacebook' => '333']] + UserStore::$rows[3];
        UserStore::$writes = [];
        $before = UserStore::$rows;
        $this->assertSame($id, User::getSocialLoginUserId('Twitter', $profile, true));
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'Renamed'), true));
        $this->assertSame($before, UserStore::$rows);
        $this->assertSame([], UserStore::$writes);

        // The usual rules for an unconfirmed address apply, and its own link still confirms it.
        $GLOBALS['advancedCustomUser']->unverifiedEmailsCanNOTLogin = true;
        $this->assertSame(User::USER_NOT_VERIFIED, (new User($id))->login(true));
        unset($GLOBALS['_createVerificationCode']);
        $code = User::createVerificationCode($id);
        unset($GLOBALS['_createVerificationCode']);
        $this->assertTrue(User::verifyCode($code));
        $this->assertSame($id, User::getSocialLoginUserId('Twitter', $profile, true));
        $this->assertSame(User::USER_LOGGED, (new User($id))->login(true));
    }

    public function testProviderIdSignInStillVerifiesABoundAccountWithoutEmail()
    {
        foreach (['', ' '] as $email) {
            UserStore::$rows[3] = ['email' => $email, 'emailVerified' => 0, 'externalOptions' => ['socialLoginFacebook' => '333']] + UserStore::$rows[3];
            $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'Renamed'), true));
            $this->assertSame(1, UserStore::$rows[3]['emailVerified']);
        }
    }

    /** LoginLDAP calls createUserIfNotExists() on every sign-in with the username as email. */
    public function testReturningExternalUserDoesNotConfirmATypedEmail()
    {
        foreach (['typed@example.net' => 0, '' => 1, ' ' => 1, ' Ldap_User ' => 1] as $email => $verified) {
            UserStore::$rows[3] = ['user' => 'ldap_user', 'email' => $email, 'emailVerified' => 0] + UserStore::$rows[3];
            $this->assertSame(3, User::createUserIfNotExists('ldap_user', 'x', 'ldap_user', 'ldap_user', '', false, true));
            $this->assertSame($email, UserStore::$rows[3]['email']);
            $this->assertSame($verified, UserStore::$rows[3]['emailVerified']);
        }
        // An address that was already confirmed stays confirmed.
        UserStore::$rows[3] = ['email' => 'typed@example.net', 'emailVerified' => 1] + UserStore::$rows[3];
        $this->assertSame(3, User::createUserIfNotExists('ldap_user', 'x', 'ldap_user', 'ldap_user', '', false, true));
        $this->assertSame(1, UserStore::$rows[3]['emailVerified']);
    }

    public function testReturningExternalUserPreservesAnEmailEditedWhileWaitingForTheLock()
    {
        UserStore::$rows[3] = ['user' => 'ldap_user', 'email' => '', 'emailVerified' => 0] + UserStore::$rows[3];
        UserStore::$beforeLock = static function ($id) {
            UserStore::$rows[$id]['email'] = 'typed@example.net';
        };
        try {
            $this->assertSame(3, User::createUserIfNotExists('ldap_user', 'x', 'ldap_user', 'ldap_user', '', false, true));
        } finally {
            UserStore::$beforeLock = null;
        }
        $this->assertSame('typed@example.net', UserStore::$rows[3]['email']);
        $this->assertSame(0, UserStore::$rows[3]['emailVerified']);
    }

    public function testProviderIdSignInRechecksTheEmailAfterWaitingForAnEdit()
    {
        UserStore::$rows[3] = ['emailVerified' => 0, 'externalOptions' => ['socialLoginFacebook' => '333']] + UserStore::$rows[3];
        UserStore::$beforeLock = static function ($id) {
            UserStore::$rows[$id]['email'] = 'typed@example.net';
        };
        try {
            $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'Renamed'), true));
        } finally {
            UserStore::$beforeLock = null;
        }
        $this->assertSame('typed@example.net', UserStore::$rows[3]['email']);
        $this->assertSame(0, UserStore::$rows[3]['emailVerified']);
        $this->assertSame([], UserStore::$writes);
    }

    public function testBrokerSecuresAnAccountWhoseTypedEmailWasNeverConfirmed()
    {
        UserStore::$rows[3] = ['email' => 'owner@example.net', 'emailVerified' => 0, 'externalOptions' => ['socialLoginFacebook' => '333']] + UserStore::$rows[3];
        UserStore::$rows[3] += ['first_name' => '', 'last_name' => ''];
        $password = UserStore::$rows[3]['password'];
        $profile = $this->profile('333', 'Renamed');
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $profile, true));

        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'owner@example.net', 'email_verified' => true];
        $this->assertSame(3, $this->brokerAccount()->resolve($identity)['users_id']);
        $this->assertSame(1, UserStore::$rows[3]['emailVerified']);
        $this->assertNotSame($password, UserStore::$rows[3]['password']);
        $this->assertSame(['loginAVideoGoogle' => 'g1'], UserStore::$rows[3]['externalOptions']);
        // The binding made before the address was confirmed no longer opens this account.
        $this->assertNotSame(3, User::getSocialLoginUserId('Facebook', $profile, true));
    }

    public function testWebLoginRetainsVerificationWhenReattachingLegacyAccounts()
    {
        UserStore::$rows[3]['emailVerified'] = 0;
        $this->assertSame(3, User::getSocialLoginUserId('Facebook', $this->profile('333', 'John Smith', UserStore::$rows[3]['photoURL']), true));
        $this->assertSame(1, UserStore::$rows[3]['emailVerified']);
    }

    public function testFailedWebVerificationSaveDoesNotAuthorizeAnUnpersistedChange()
    {
        $profile = $this->profile('42', 'Alice');
        $id = User::getSocialLoginUserId('Twitter', $profile);
        UserStore::$failWrite = count(UserStore::$writes) + 1;
        $this->assertFalse(User::getSocialLoginUserId('Twitter', $profile, true));
        $this->assertSame(0, UserStore::$rows[$id]['emailVerified']);
    }

    public function testProfileWithoutEmailOrIdIsRefused()
    {
        $this->assertFalse(User::getSocialLoginUserId('Twitter', $this->profile('', 'alice_streamer')));
        $this->assertFalse(User::getSocialLoginUserId('', $this->profile('1', 'alice_streamer')));
    }

    public function testLoginEndpointsUseTheBinding()
    {
        foreach (['objects/login.json.php', 'plugin/MobileManager/oauth2.php'] as $file) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
            $this->assertStringContainsString('User::getSocialLoginUserId($_GET[\'type\'], $userProfile', $source, $file);
            $this->assertStringNotContainsString('$user = $userProfile->displayName', $source, $file);
            $this->assertStringNotContainsString('User::createUserIfNotExists(', $source, $file);
        }
    }

    public function testEmailProfilesKeepTheirAccount()
    {
        $id = User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'));
        $this->assertSame('alice@example.net', UserStore::$rows[$id]['user']);
        $this->assertSame('alice@example.net', UserStore::$rows[$id]['email']);
        $this->assertSame(0, UserStore::$rows[$id]['emailVerified']);
        $this->assertSame($id, User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net')));
    }

    /** GHSA-x9jh-m628-84fg: a username equal to the provider email does not prove that the account belongs to its owner. */
    public function testAccountNamedAfterTheEmailWithAnotherEmailIsRefusedUntouched()
    {
        foreach ([1, 0] as $verified) {
            UserStore::$rows[2] = ['user' => 'owner@example.net', 'email' => 'other@example.org', 'emailVerified' => $verified] + UserStore::$rows[2];
            $before = UserStore::$rows;
            foreach ([true, false] as $webCall) {
                $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Owner', '', 'owner@example.net'), $webCall));
            }
            $this->assertSame($before, UserStore::$rows);
            $this->assertSame([], UserStore::$writes);
        }
    }

    public function testAccountWithTheSameUnconfirmedOrEmptyEmailIsSecuredFirst()
    {
        foreach (['Owner@Example.net ' => 0, '' => 1, ' ' => 0] as $email => $verified) {
            UserStore::$rows[2] = ['user' => 'owner@example.net', 'email' => $email, 'emailVerified' => $verified, 'recoverPass' => 'pending',
                'password' => str_repeat('a', 32), 'externalOptions' => ['socialLoginTwitter' => '7', 'loginAVideoGoogle' => '8', 'loginWordPressUser' => 'wp1', 'other' => 'kept']] + UserStore::$rows[2];
            // the mobile call leaves $emailVerified false; the provider's confirmation is what counts
            $this->assertSame(2, User::getSocialLoginUserId('Google', $this->profile('g1', 'Owner', '', 'owner@example.net')));
            $row = UserStore::$rows[2];
            $this->assertNotSame(str_repeat('a', 32), $row['password']);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $row['password']);
            $this->assertNotSame('pending', $row['recoverPass']);
            $this->assertNotEmpty($row['recoverPass']);
            $this->assertSame(1, $row['emailVerified']);
            $this->assertSame(0, strcasecmp('owner@example.net', trim($row['email'])));
            $this->assertSame(['loginWordPressUser' => 'wp1', 'other' => 'kept'], $row['externalOptions']);
            // confirmed now: the next sign-in changes nothing
            $this->assertSame(2, User::getSocialLoginUserId('Google', $this->profile('g1', 'Owner', '', 'owner@example.net'), true));
            $this->assertSame($row, UserStore::$rows[2]);
        }
    }

    public function testEmailNamedAdminRequiresTheSameAddressInCore()
    {
        UserStore::$rows[1]['user'] = 'admin@example.net';
        UserStore::$rows[1]['email'] = 'ADMIN@example.net';
        $profile = $this->profile('g1', 'Admin', '', 'admin@example.net');
        $this->assertSame(1, User::getSocialLoginUserId('Google', $profile, true));
        UserStore::$rows[1]['email'] = 'other@example.net';
        $this->assertFalse(User::getSocialLoginUserId('Google', $profile, true));
        $this->assertSame([], UserStore::$writes);
    }

    public function testRejectedEmailDoesNotChangeAnEmptyAccount()
    {
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        UserStore::$rows[3]['user'] = 'alice@example.net'; // Already stored as account 2's email.
        $before = UserStore::$rows;
        $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'), true));
        $this->assertSame([], UserStore::$writes);
        $this->assertSame($before, UserStore::$rows);
    }

    public function testUniqueEmailCanBeSetOnAnEmptyAccount()
    {
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        UserStore::$rows[3]['user'] = 'owner@example.net';
        $this->assertSame(3, User::getSocialLoginUserId('Google', $this->profile('g1', 'Owner', '', 'owner@example.net')));
        $this->assertSame('owner@example.net', UserStore::$rows[3]['email']);
        $this->assertSame(1, UserStore::$rows[3]['emailVerified']);
    }

    public function testInactiveAccountIsNotChangedBeforeLoginRejectsIt()
    {
        UserStore::$rows[2] = ['user' => 'alice@example.net', 'emailVerified' => 0, 'status' => 'i'] + UserStore::$rows[2];
        $before = UserStore::$rows;
        $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'), true));
        $this->assertSame($before, UserStore::$rows);
        $this->assertSame([], UserStore::$writes);
    }

    public function testProviderUsernameTakenBeforeInsertIsNotModified()
    {
        UserStore::$beforeRead = function ($sql) {
            if (str_contains($sql, 'LOCATE(')) {
                UserStore::$rows[5] = ['id' => 5, 'user' => 'Twitter_42', 'status' => 'i', 'emailVerified' => 0] + UserStore::$rows[2];
            }
        };
        try {
            $this->assertFalse(User::getSocialLoginUserId('Twitter', $this->profile('42', 'Alice'), true));
        } finally {
            UserStore::$beforeRead = null;
        }
        $this->assertCount(0, UserStore::$writes);
        $this->assertSame(0, UserStore::$rows[5]['emailVerified']);
    }

    public function testInactiveProviderBindingsAndLegacyAccountsAreUntouched()
    {
        UserStore::$rows[3]['status'] = 'i';
        UserStore::$rows[3]['emailVerified'] = 0;
        $profile = $this->profile('333', 'John Smith', UserStore::$rows[3]['photoURL']);
        foreach ([[], ['socialLoginFacebook' => '333']] as $options) {
            UserStore::$rows[3]['externalOptions'] = $options;
            $before = UserStore::$rows;
            $this->assertFalse(User::getSocialLoginUserId('Facebook', $profile, true));
            $this->assertSame([], UserStore::$writes);
            $this->assertSame($before, UserStore::$rows);
        }
    }

    public function testMobileEmailAccountIsSecuredOnlyOnceOnReturnThroughWeb()
    {
        $profile = $this->profile('g1', 'Owner', '', 'owner@example.net');
        $id = User::getSocialLoginUserId('Google', $profile);
        $original = UserStore::$rows[$id]['password'];
        $this->assertSame(0, UserStore::$rows[$id]['emailVerified']);
        $this->assertSame($id, User::getSocialLoginUserId('Google', $profile, true));
        $this->assertNotSame($original, UserStore::$rows[$id]['password']);
        $this->assertSame(1, UserStore::$rows[$id]['emailVerified']);
        $this->assertSame($id, User::getSocialLoginUserId('Google', $profile, true));
        $this->assertCount(2, UserStore::$writes, 'only the insert and one update');
    }

    public function testRejectedUniqueEmailDoesNotCreateAnEmailNamedAccountWithoutItsEmail()
    {
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        $before = UserStore::$rows;
        $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'), true));
        $this->assertSame([], UserStore::$writes);
        $this->assertSame($before, UserStore::$rows);
    }

    private function brokerAccount()
    {
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsAccount.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsUserStore.php';
        // Run the production store with the same User and sqlDAL fixture as the web/mobile tests.
        $methods = SocialLoginFixtures\extractProductionMethods('plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsUserStore.php',
            ['findIdByBinding', 'findByEmail', 'lockAccount', 'getUser', 'usernameExists', 'createUser', 'removeBindings', 'secureUnverifiedAccount', 'addBinding', 'fillEmptyProfile', 'savePhoto']);
        $store = eval('namespace Tests\Security\SocialLoginFixtures; return new class extends \LoginAVideoUserStore {' . $methods . '};');
        return new \LoginAVideoAccount($store);
    }

    public function testBrokerChecksTheGeneratedUsernameWithoutAVerifiedEmail()
    {
        UserStore::$rows[3]['user'] = 'ypt_google_g1';
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'alice@example.net', 'email_verified' => false];
        try {
            $this->brokerAccount()->resolve($identity);
            $this->fail('The generated username is already taken');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('username_taken', $e->reason);
        }
        $this->assertSame([], UserStore::$writes);
    }

    public function testBrokerKeepsTheBindingWhenTheProfilePhotoIsUnavailable()
    {
        UserStore::$rows[2] += ['first_name' => '', 'last_name' => ''];
        UserStore::$rows[2]['externalOptions'] = ['loginAVideoGoogle' => 'g1'];
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'picture' => 'https://images.example/profile.png'];
        $result = $this->brokerAccount()->resolve($identity);
        $this->assertSame(['users_id' => 2, 'created' => false, 'linked' => 'binding'], $result);
        $this->assertSame([], UserStore::$writes);
    }

    public function testCoreProviderIdWritesRespectDeactivationDuringAnEdit()
    {
        foreach ([[], ['socialLoginFacebook' => '333']] as $options) {
            UserStore::$rows[3]['externalOptions'] = $options;
            UserStore::$rows[3]['emailVerified'] = 0;
            UserStore::$rows[3]['status'] = 'a';
            UserStore::$beforeLock = static function ($id) {
                UserStore::$rows[$id]['status'] = 'i';
            };
            try {
                $profile = $this->profile('333', 'John Smith', UserStore::$rows[3]['photoURL']);
                $this->assertFalse(User::getSocialLoginUserId('Facebook', $profile, true));
            } finally {
                UserStore::$beforeLock = null;
            }
            $this->assertSame('i', UserStore::$rows[3]['status']);
            $this->assertSame([], UserStore::$writes);
        }
    }

    public function testBrokerRechecksAnExistingBindingAfterWaitingForAnEdit()
    {
        UserStore::$rows[2] += ['first_name' => '', 'last_name' => ''];
        UserStore::$rows[2]['externalOptions'] = ['loginAVideoGoogle' => 'g1'];
        UserStore::$beforeLock = static function ($id) {
            UserStore::$rows[$id]['externalOptions'] = [];
        };
        try {
            $this->brokerAccount()->resolve(['provider' => 'google', 'provider_user_id' => 'g1', 'name' => 'Alice']);
            $this->fail('The earlier binding is no longer present');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('user_unavailable', $e->reason);
        } finally {
            UserStore::$beforeLock = null;
        }
        $this->assertSame([], UserStore::$writes);
    }

    public function testCoreRechecksActivityAfterWaitingForAnEdit()
    {
        UserStore::$rows[2]['user'] = 'alice@example.net';
        UserStore::$rows[2]['emailVerified'] = 0;
        UserStore::$beforeLock = static function ($id) {
            UserStore::$rows[$id]['status'] = 'i';
        };
        try {
            $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'), true));
        } finally {
            UserStore::$beforeLock = null;
        }
        $this->assertSame('i', UserStore::$rows[2]['status']);
        $this->assertSame([], UserStore::$writes);
    }

    public function testBrokerRechecksEmailAfterWaitingForAnEdit()
    {
        UserStore::$rows[2] += ['first_name' => '', 'last_name' => ''];
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'alice@example.net', 'email_verified' => true];
        UserStore::$beforeLock = static function ($id) {
            UserStore::$rows[$id]['email'] = 'changed@example.net';
        };
        try {
            $this->brokerAccount()->resolve($identity);
            $this->fail('The changed email must be checked before adding a binding');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('username_email_mismatch', $e->reason);
        } finally {
            UserStore::$beforeLock = null;
        }
        $this->assertSame('changed@example.net', UserStore::$rows[2]['email']);
        $this->assertSame([], UserStore::$writes);
    }

    public function testBrokerRefusesRejectedEmailDuringFirstRegistration()
    {
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'new@example.net', 'email_verified' => true];
        UserStore::$beforeRead = static function ($sql) {
            if (str_contains($sql, 'WHERE user = ? LIMIT 1')) {
                // A different username acquired the address after the broker's candidate lookup.
                UserStore::$rows[2]['email'] = 'new@example.net';
            }
        };
        try {
            $this->brokerAccount()->resolve($identity);
            $this->fail('A rejected address must not create a verified account without its email');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('create_failed', $e->reason);
        } finally {
            UserStore::$beforeRead = null;
        }
        $this->assertSame([], UserStore::$writes);
    }

    public function testBrokerFindsVerifiedEmailWithSurroundingWhitespace()
    {
        UserStore::$rows[2]['email'] = "\t Alice@Example.net\r\n";
        UserStore::$rows[2] += ['first_name' => '', 'last_name' => ''];
        UserStore::$rows[3]['user'] = 'alice@example.net';
        $before = UserStore::$rows[3];
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'alice@example.net', 'email_verified' => true];
        $result = $this->brokerAccount()->resolve($identity);
        $this->assertSame(2, $result['users_id']);
        $this->assertSame($before, UserStore::$rows[3]);
    }

    public function testEmptyAccountCannotClaimAnAddressStoredWithLeadingSpacesWhenUnique()
    {
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        UserStore::$rows[2]['email'] = ' Alice@example.net ';
        UserStore::$rows[3]['user'] = 'alice@example.net';
        $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'), true));
        $this->assertSame([], UserStore::$writes);
    }

    public function testConfirmedProviderAddressIsTrimmedBeforeUsernameLookup()
    {
        UserStore::$rows[2]['user'] = 'alice@example.net';
        $profile = $this->profile('g1', 'Alice', '', ' Alice@example.net ');
        $profile->emailVerified = $profile->email;
        $this->assertSame(2, User::getSocialLoginUserId('Google', $profile, true));
        $this->assertSame([], UserStore::$writes);
    }

    public function testBrokerPrefersVerifiedStoredEmailWithSpacesBeforeSecuringUsername()
    {
        UserStore::$rows[2]['email'] = ' Alice@Example.net ';
        UserStore::$rows[2] += ['first_name' => '', 'last_name' => ''];
        UserStore::$rows[3]['user'] = 'alice@example.net';
        UserStore::$rows[3] += ['first_name' => '', 'last_name' => ''];
        $before = UserStore::$rows[3];
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'alice@example.net', 'email_verified' => true];
        $result = $this->brokerAccount()->resolve($identity);
        $this->assertSame(2, $result['users_id']);
        $this->assertSame($before, UserStore::$rows[3]);
        $this->assertSame(['loginAVideoGoogle' => 'g1'], UserStore::$rows[2]['externalOptions']);
        $this->assertCount(1, UserStore::$writes);
    }

    public function testBrokerCandidateLimitKeepsTheUsernameAndVerifiedMatches()
    {
        UserStore::$rows[3]['user'] = 'ann@example.net';
        UserStore::$rows[3]['emailVerified'] = 0;
        UserStore::$rows[3] += ['first_name' => '', 'last_name' => ''];
        for ($id = 5; $id <= 25; $id++) {
            UserStore::$rows[$id] = ['id' => $id, 'user' => 'alias' . $id, 'email' => 'ann@example.net',
                'emailVerified' => $id === 25 ? 1 : 0] + UserStore::$rows[3];
        }
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'ann@example.net', 'email_verified' => true];
        $result = $this->brokerAccount()->resolve($identity);
        $this->assertSame(25, $result['users_id']);
        $this->assertSame('', UserStore::$rows[3]['email']);
        $this->assertSame(['loginAVideoGoogle' => 'g1'], UserStore::$rows[25]['externalOptions']);
    }

    public function testBrokerCannotSecureAnAccountWhenTheUniqueEmailIsTaken()
    {
        $account = $this->brokerAccount();
        $identity = ['provider' => 'google', 'provider_user_id' => 'g1', 'email' => 'alice@example.net', 'email_verified' => true];
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        // Only an unverified competing address leaves the empty username match first.
        UserStore::$rows[2]['emailVerified'] = 0;
        UserStore::$rows[3]['user'] = 'alice@example.net';
        UserStore::$rows[3] += ['first_name' => '', 'last_name' => ''];
        UserStore::$rows[3]['externalOptions'] = ['socialLoginTwitter' => 'old', 'loginAVideoGoogle' => 'previous', 'other' => 1];
        $before = UserStore::$rows;
        try {
            $account->resolve($identity);
            $this->fail('The broker must refuse a rejected email assignment');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('secure_failed', $e->reason);
        }
        $this->assertSame($before, UserStore::$rows);
        $this->assertSame([], UserStore::$writes);

        // Once the address is free, a failed save must leave even the old bindings unchanged.
        UserStore::$rows[2]['email'] = 'different@example.net';
        $before = UserStore::$rows;
        UserStore::$failWrite = 1;
        try {
            $account->resolve($identity);
            $this->fail('The broker must refuse a failed claim');
        } catch (\LoginAVideoException $e) {
            $this->assertSame('secure_failed', $e->reason);
        }
        $this->assertSame($before, UserStore::$rows);
        UserStore::$writes = [];
        UserStore::$failWrite = 0;
        $result = $account->resolve($identity);
        $this->assertSame(3, $result['users_id']);
        $this->assertCount(1, UserStore::$writes);
        $this->assertSame('alice@example.net', UserStore::$rows[3]['email']);
        $this->assertSame(1, UserStore::$rows[3]['emailVerified']);
        $this->assertNotSame($before[3]['password'], UserStore::$rows[3]['password']);
        $this->assertNotEmpty(UserStore::$rows[3]['recoverPass']);
        $this->assertSame(['other' => 1, 'loginAVideoGoogle' => 'g1'], UserStore::$rows[3]['externalOptions']);
    }

    /** A link mailed to the previous address proves nothing about the new one, so the account must still be secured. */
    public function testVerificationLinkOfThePreviousEmailDoesNotConfirmTheNewOne()
    {
        UserStore::$rows[2] = ['user' => 'owner@example.net', 'email' => 'first@example.org', 'emailVerified' => 0] + UserStore::$rows[2];
        unset($GLOBALS['_createVerificationCode']);
        $code = User::createVerificationCode(2);
        unset($GLOBALS['_createVerificationCode']);

        $user = new User(2);
        $user->setEmail('owner@example.net');
        $user->save();
        $this->assertFalse(User::verifyCode($code));
        $this->assertSame(0, UserStore::$rows[2]['emailVerified']);
        $this->assertSame(2, User::getSocialLoginUserId('Google', $this->profile('g1', 'Owner', '', 'owner@example.net'), true));
        $this->assertNotSame(str_repeat('a', 32), UserStore::$rows[2]['password'], 'secured before use');
    }

    public function testSavingTheSameEmailKeepsThePendingVerificationLink()
    {
        UserStore::$rows[2]['emailVerified'] = 0;
        unset($GLOBALS['_createVerificationCode']);
        $code = User::createVerificationCode(2);
        unset($GLOBALS['_createVerificationCode']);
        $user = new User(2);
        $user->setEmail('alice@example.net');
        $user->save();
        $this->assertTrue(User::verifyCode($code));
        $this->assertSame(1, UserStore::$rows[2]['emailVerified']);
    }

    public function testRecoverySurvivesUnchangedAndRejectedAddressesAndCanRestartAfterAChange()
    {
        $user = new User(2);
        $original = $user->setRecoverPass(true);
        $this->assertTrue($user->setEmail('alice@example.net'));
        $GLOBALS['advancedCustomUser']->emailMustBeUnique = true;
        $this->assertFalse($user->setEmail('invalid'));
        $this->assertSame(2, $user->save());
        $this->assertTrue((new User(2))->checkRecoverPass($original));

        $this->assertTrue($user->setEmail('new@example.net'));
        $this->assertSame(2, $user->save());
        $user = new User(2);
        $this->assertFalse($user->checkRecoverPass($original));
        $replacement = $user->setRecoverPass(true);
        $this->assertSame(2, $user->save());
        $this->assertTrue((new User(2))->checkRecoverPass($replacement));
    }

    public function testFailedSecuringRefusesTheSignIn()
    {
        UserStore::$rows[2] = ['user' => 'alice@example.net', 'emailVerified' => 0] + UserStore::$rows[2];
        $before = UserStore::$rows;
        UserStore::$failWrite = 1;
        $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'alice@example.net'), true));
        $this->assertSame($before, UserStore::$rows);
    }

    public function testAccountWithTheSameConfirmedEmailIsReturnedUnchanged()
    {
        UserStore::$rows[2]['user'] = 'alice@example.net';
        $before = UserStore::$rows;
        $this->assertSame(2, User::getSocialLoginUserId('Google', $this->profile('g1', 'Alice', '', 'Alice@Example.net'), true));
        $this->assertSame($before, UserStore::$rows);
    }

    public function testDuplicateUsernameInsertAfterACachedMissIsRefused()
    {
        // With mysqlnd the second userExists() may reuse the first miss. The unique index then rejects the INSERT.
        UserStore::$rows[5] = ['id' => 5, 'user' => 'new@example.net', 'email' => 'other@example.org'] + UserStore::$rows[2];
        $before = UserStore::$rows;
        UserStore::$cachedMissingUsername = 'new@example.net';
        try {
            $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'New', '', 'new@example.net'), true));
        } finally {
            UserStore::$cachedMissingUsername = null;
        }
        $this->assertCount(1, UserStore::$writes);
        $this->assertStringStartsWith('INSERT INTO users ', UserStore::$writes[0][0]);
        $this->assertSame($before, UserStore::$rows);
    }

    public function testUsernameTakenBetweenTheLookupAndTheInsertIsRefusedUntouched()
    {
        $reads = 0;
        UserStore::$beforeRead = function () use (&$reads) {
            if (++$reads === 2) {
                UserStore::$rows[5] = ['id' => 5, 'user' => 'new@example.net', 'email' => 'other@example.org', 'emailVerified' => 0] + UserStore::$rows[2];
            }
        };
        try {
            $this->assertFalse(User::getSocialLoginUserId('Google', $this->profile('g1', 'New', '', 'new@example.net'), true));
        } finally {
            UserStore::$beforeRead = null;
        }
        $this->assertSame([], UserStore::$writes);
        $this->assertSame(0, UserStore::$rows[5]['emailVerified']);
    }

    /**
     * GHSA-286v-rxqx-v42r: an email the provider reports as unverified (Hybridauth leaves emailVerified empty) must not
     * select the account named after that email; a verified one, or a provider that does not report it, still does.
     */
    public function testUnverifiedProviderEmailNeverSelectsAnExistingAccount()
    {
        UserStore::$rows[2]['user'] = 'alice@example.net';
        $unverified = $this->profile('g9', 'Alice', '', 'alice@example.net');
        $unverified->emailVerified = '';
        $id = User::getSocialLoginUserId('Google', $unverified, true);
        $this->assertNotSame(2, $id);
        $this->assertSame('Google_g9', UserStore::$rows[$id]['user']);
        $this->assertSame('', UserStore::$rows[$id]['email']);
        $this->assertSame($id, User::getSocialLoginUserId('Google', $unverified, true));

        $verified = $this->profile('g2', 'Alice', '', 'alice@example.net');
        $verified->emailVerified = 'alice@example.net';
        $this->assertSame(2, User::getSocialLoginUserId('Google', $verified, true));
        // Apple and other adapters leave emailVerified null: unchanged behavior
        $this->assertSame(2, User::getSocialLoginUserId('Apple', $this->profile('a1', 'Alice', '', 'alice@example.net')));
    }
}
