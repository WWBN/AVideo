<?php

require_once __DIR__ . '/LoginSocialPlatformsException.php';
require_once __DIR__ . '/LoginSocialPlatformsUserStoreInterface.php';

/**
 * Chooses (or creates) the local account for an identity verified by the YPT Login broker.
 *
 *  1. Existing binding: externalOptions["loginAVideo<Provider>"] = provider_user_id. The prefix differs from
 *     "socialLogin<Provider>" because Facebook, Apple and Microsoft give each app its own user ids.
 *  2. Verified email: prefer a matching username, unless its email is empty and a verified address matches.
 *     Without a preferred username, use the only verified match; refuse a tie.
 *     A username match whose users.email is a different address is ignored; if no other account matches, the login is
 *     refused (GHSA-x9jh-m628-84fg).
 *  3. That account had emailVerified = 0 or no email: its email never proved anything, so the account is secured (verified,
 *     random password, other logins revoked, other provider bindings removed) before the real owner gets in.
 *  4. No verified email: never matched by email; found or created only by the provider binding.
 *  5. Admin accounts are refused unless $global['loginAVideoAllowAdmins'] is true.
 * Every refusal happens before any change to an existing account.
 */
class LoginAVideoAccount
{
    const BINDING_PREFIX = 'loginAVideo';
    const USERNAME_MAX = 45;

    /** @var LoginAVideoUserStoreInterface */
    private $store;
    /** @var bool */
    private $allowAdmins;
    /** @var callable|null */
    private $log;
    /** @var callable */
    private $translate;

    public function __construct(LoginAVideoUserStoreInterface $store, $allowAdmins = false, $log = null, $translate = null)
    {
        $this->store = $store;
        $this->allowAdmins = !empty($allowAdmins);
        $this->log = $log;
        $this->translate = $translate ?: function ($text) {
            return $text;
        };
    }

    public static function bindingKey($provider)
    {
        $name = preg_replace('/[^a-z0-9]/i', '', (string) $provider);
        if ($name === '') {
            throw new LoginAVideoException('provider');
        }
        return self::BINDING_PREFIX . ucfirst(strtolower($name));
    }

    /** Username for an account created without a verified email ("ypt_<provider>_<id>", hashed when too long). */
    public static function boundUsername($provider, $providerUserId)
    {
        $provider = preg_replace('/[^a-z0-9]/i', '', strtolower((string) $provider));
        $username = 'ypt_' . $provider . '_' . preg_replace('/[^A-Za-z0-9._-]/', '', (string) $providerUserId);
        if (strlen($username) > self::USERNAME_MAX || $username !== 'ypt_' . $provider . '_' . $providerUserId) {
            $username = 'ypt_' . substr($provider, 0, 8) . '_' . substr(hash('sha256', $provider . ':' . $providerUserId), 0, 32);
        }
        return $username;
    }

    /**
     * @param array $identity LoginAVideoProtocol::verifyToken() result
     * @return array ['users_id' => int, 'created' => bool, 'linked' => string how the account was chosen]
     */
    public function resolve(array $identity)
    {
        $provider = (string) ($identity['provider'] ?? '');
        $providerUserId = (string) ($identity['provider_user_id'] ?? '');
        if ($provider === '' || $providerUserId === '') {
            throw new LoginAVideoException('identity', $this->t('Login failed, please try again'));
        }
        $key = self::bindingKey($provider);
        $email = (string) ($identity['email'] ?? '');
        $emailVerified = $email !== '' && ($identity['email_verified'] ?? false) === true;

        // 1. Existing binding.
        $users_id = (int) $this->store->findIdByBinding($key, $providerUserId);
        if ($users_id) {
            $accountMutationLock = $this->lockAccount($users_id, $key, $providerUserId);
            $this->loadUsable($users_id);
            $this->store->fillEmptyProfile($users_id, $this->profile($identity, $emailVerified));
            return ['users_id' => $users_id, 'created' => false, 'linked' => 'binding'];
        }

        // 2. and 3. Verified email.
        if ($emailVerified) {
            $user = $this->chooseByEmail($email);
            if ($user !== null) {
                $users_id = (int) $user['id'];
                $accountMutationLock = $this->lockAccount($users_id);
                $user = $this->loadUsable($users_id);
                // The account may have changed since findByEmail(). Check the fresh row before any write.
                $stored = trim((string) ($user['email'] ?? ''));
                if (strcasecmp($stored !== '' ? $stored : (string) $user['user'], $email) !== 0) {
                    throw new LoginAVideoException('username_email_mismatch', $this->t('Login failed, please try again'));
                }
                if (empty($user['emailVerified']) || $stored === '') {
                    if (!$this->store->secureUnverifiedAccount($users_id, $email, [$key => $providerUserId])) {
                        throw new LoginAVideoException('secure_failed', $this->t('Login failed, please try again'));
                    }
                    $this->security("account {$users_id} had an unconfirmed email; secured and claimed through {$provider}");
                } elseif (!$this->store->addBinding($users_id, $key, $providerUserId)) {
                    throw new LoginAVideoException('bind_failed', $this->t('Login failed, please try again'));
                }
                $this->store->fillEmptyProfile($users_id, $this->profile($identity, true));
                return ['users_id' => $users_id, 'created' => false, 'linked' => 'email'];
            }
            $users_id = (int) $this->store->createUser($email, $this->name($identity), $email, true, [$key => $providerUserId]);
            if (!$users_id) {
                // The username was taken between the lookup and the insert: never touch that account here.
                throw new LoginAVideoException('create_failed', $this->t('Login failed, please try again'));
            }
            $this->store->fillEmptyProfile($users_id, $this->profile($identity, true));
            return ['users_id' => $users_id, 'created' => true, 'linked' => 'new'];
        }

        // 4. No verified email: the provider binding is the only link; the unverified email is not stored.
        $username = self::boundUsername($provider, $providerUserId);
        if ($this->store->usernameExists($username)) {
            $this->security("username {$username} exists but is not bound to this {$provider} user");
            throw new LoginAVideoException('username_taken', $this->t('Login failed, please try again'));
        }
        $users_id = (int) $this->store->createUser($username, $this->name($identity), '', false, [$key => $providerUserId]);
        if (!$users_id) {
            throw new LoginAVideoException('create_failed', $this->t('Login failed, please try again'));
        }
        $this->store->fillEmptyProfile($users_id, $this->profile($identity, false));
        return ['users_id' => $users_id, 'created' => true, 'linked' => 'new'];
    }

    /** @return array|null the single account for this email, null when there is none */
    private function chooseByEmail($email)
    {
        $rows = [];
        foreach ((array) $this->store->findByEmail($email) as $row) {
            if (is_array($row) && !empty($row['id'])
                && (strcasecmp((string) ($row['user'] ?? ''), $email) === 0 || strcasecmp(trim((string) ($row['email'] ?? '')), $email) === 0)) {
                $rows[(int) $row['id']] = $row;
            }
        }
        $mismatch = false;
        foreach ($rows as $id => $row) {
            // Usernames are free text: one equal to the email does not prove that the account belongs to its owner, and it
            // must not block the account that has the email.
            $rowEmail = trim((string) ($row['email'] ?? ''));
            if (strcasecmp((string) ($row['user'] ?? ''), $email) === 0 && $rowEmail !== '' && strcasecmp($rowEmail, trim($email)) !== 0) {
                $this->security("account {$id} is named after a verified email but has another email; account ignored");
                unset($rows[$id]);
                $mismatch = true;
            }
        }
        if (!$rows && $mismatch) {
            throw new LoginAVideoException('username_email_mismatch', $this->t('An account with this username already exists. Please sign in with your username and password'));
        }
        if (count($rows) <= 1) {
            return $rows ? reset($rows) : null;
        }
        $byUsername = array_filter($rows, function ($row) use ($email) {
            return strcasecmp((string) $row['user'], $email) === 0;
        });
        $verified = array_filter($rows, function ($row) {
            // An empty address is not verified, even when the flag is set.
            return (int) $row['emailVerified'] === 1 && trim((string) $row['email']) !== '';
        });
        if (count($byUsername) === 1) {
            $named = reset($byUsername);
            if (!$verified || trim((string) $named['email']) !== '') {
                return $named;
            }
        }
        if (count($verified) === 1) {
            return reset($verified);
        }
        $this->security('several accounts share a verified email (' . implode(',', array_keys($rows)) . '); login refused');
        throw new LoginAVideoException('ambiguous_email', $this->t('More than one account uses this email. Please sign in with your username and password'));
    }

    // Keep the guard local to resolve(). Passing it to loadUsable() can retain it in an exception trace.
    private function lockAccount($users_id, $key = null, $value = null)
    {
        $lock = $this->store->lockAccount($users_id, $key, $value);
        if (!$lock) {
            throw new LoginAVideoException('user_unavailable', $this->t('Login failed, please try again'));
        }
        return $lock;
    }

    /** Refuses admins (unless allowed) and inactive accounts, before any change is made to them. */
    private function loadUsable($users_id)
    {
        $user = $this->store->getUser($users_id);
        if (!is_array($user) || empty($user['id'])) {
            throw new LoginAVideoException('user_missing', $this->t('Login failed, please try again'));
        }
        if (!empty($user['isAdmin']) && !$this->allowAdmins) {
            $this->security("admin account {$users_id} refused (set \$global['loginAVideoAllowAdmins'] to allow)");
            throw new LoginAVideoException('admin', $this->t('Administrator accounts must sign in with username and password'));
        }
        if (($user['status'] ?? 'a') !== 'a') {
            throw new LoginAVideoException('inactive', $this->t('This account is not active'));
        }
        return $user;
    }

    private function profile(array $identity, $emailVerified)
    {
        return [
            'name' => $this->name($identity),
            'first_name' => (string) ($identity['given_name'] ?? ''),
            'last_name' => (string) ($identity['family_name'] ?? ''),
            'email' => $emailVerified ? (string) ($identity['email'] ?? '') : '',
            'picture' => (string) ($identity['picture'] ?? ''),
        ];
    }

    private function name(array $identity)
    {
        $name = trim((string) ($identity['name'] ?? ''));
        if ($name === '') {
            $name = trim(($identity['given_name'] ?? '') . ' ' . ($identity['family_name'] ?? ''));
        }
        return $name;
    }

    private function t($text)
    {
        return call_user_func($this->translate, $text);
    }

    private function security($message)
    {
        if ($this->log) {
            call_user_func($this->log, 'LoginSocialPlatforms: ' . $message);
        }
    }
}
