<?php

require_once __DIR__ . '/LoginSocialPlatformsUserStoreInterface.php';

/** LoginAVideoUserStoreInterface over the AVideo users table (User and sqlDAL). */
class LoginAVideoUserStore implements LoginAVideoUserStoreInterface
{
    const PHOTO_MAX_BYTES = 5242880;

    public function findIdByBinding($key, $value)
    {
        // Same lookup as User::getSocialLoginUserId(): match the serialized pair, then trust only the decoded value.
        $needle = serialize((string) $key) . serialize((string) $value);
        $res = sqlDAL::readSql('SELECT id FROM users WHERE LOCATE(?, FROM_BASE64(externalOptions)) > 0', 's', [$needle], true);
        if ($res === false) {
            return 0;
        }
        $found = 0;
        while ($row = sqlDAL::fetchAssoc($res)) {
            $user = new User($row['id']);
            if ((string) $user->getExternalOption($key) === (string) $value) {
                $found = (int) $row['id'];
                break;
            }
        }
        sqlDAL::close($res);
        return $found;
    }

    public function lockAccount($users_id, $key = null, $value = null)
    {
        $lock = UserAccountMutationLock::acquire($users_id);
        if ($lock && $key !== null && (string) (new User($users_id))->getExternalOption($key) !== (string) $value) {
            return false;
        }
        return $lock;
    }

    public function getUser($users_id)
    {
        $res = sqlDAL::readSql('SELECT id, user, email, emailVerified, isAdmin, status, name, first_name, last_name, photoURL FROM users WHERE id = ? LIMIT 1', 'i', [(int) $users_id], true);
        $row = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        return $row ?: null;
    }

    public function findByEmail($email)
    {
        $email = trim((string) $email);
        if ($email === '') {
            return [];
        }
        // Keep the username and verified matches in the candidate set before applying the limit.
        $sql = 'SELECT id, user, email, emailVerified, isAdmin, status FROM users WHERE LOWER(user) = LOWER(?) OR ' . User::socialLoginEmailSql() . ' = LOWER(?)
                ORDER BY LOWER(user) = LOWER(?) DESC, (emailVerified = 1) DESC LIMIT 20';
        $res = sqlDAL::readSql($sql, 'sss', [$email, $email, $email], true);
        $rows = $res === false ? [] : sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        return is_array($rows) ? $rows : [];
    }

    public function usernameExists($username)
    {
        return (bool) User::userExists($username);
    }

    public function createUser($username, $name, $email, $emailVerified, array $externalOptions)
    {
        // onlyCreate: an account that already has this username is never changed here.
        $users_id = User::createUserIfNotExists($username, '', $name, $email, '', false, $emailVerified, $externalOptions, true, requireEmail: $email !== '');
        return (int) $users_id;
    }

    public function addBinding($users_id, $key, $value)
    {
        $user = new User($users_id);
        if ((string) $user->getExternalOption($key) === (string) $value) {
            return true;
        }
        return (bool) $user->addExternalOptions($key, (string) $value);
    }

    public function removeBindings($users_id, array $prefixes, $keepKey)
    {
        $user = new User($users_id);
        $options = User::decodeExternalOption($user->_getExternalOptions());
        if (!is_array($options)) {
            return true;
        }
        $changed = false;
        foreach (array_keys($options) as $key) {
            if ($key === $keepKey) {
                continue;
            }
            foreach ($prefixes as $prefix) {
                if (is_string($key) && strpos($key, $prefix) === 0) {
                    unset($options[$key]);
                    $changed = true;
                    break;
                }
            }
        }
        if (!$changed) {
            return true;
        }
        $user->setExternalOptions($options);
        return (bool) $user->save();
    }

    public function secureUnverifiedAccount($users_id, $email = null, array $bindings = [])
    {
        $user = new User($users_id);
        // Known and accepted limitation (maintainer, 2026-12-22): AVideo has no helper to end the account's other PHP
        // sessions that are already open; they stay valid until they expire.
        return $user->secureSocialLoginAccount($email ?? $user->getEmail(), $bindings);
    }

    public function fillEmptyProfile($users_id, array $profile)
    {
        global $global;
        $user = new User($users_id);
        $changed = false;
        if (trim((string) $user->_getName()) === '' && $profile['name'] !== '') {
            $user->setName($profile['name']);
            $changed = true;
        }
        if (trim((string) $user->getFirst_name()) === '' && $profile['first_name'] !== '') {
            $user->setFirst_name($profile['first_name']);
            $changed = true;
        }
        if (trim((string) $user->getLast_name()) === '' && $profile['last_name'] !== '') {
            $user->setLast_name($profile['last_name']);
            $changed = true;
        }
        // Only a provider-confirmed email, only when the account has none. setEmail() resets emailVerified, so set it after.
        if (trim((string) $user->getEmail()) === '' && $profile['email'] !== '' && $user->setEmail($profile['email'])) {
            $user->setEmailVerified(1);
            $changed = true;
        }
        if (trim((string) $user->getPhotoURL()) === '' && $profile['picture'] !== '') {
            $photo = $this->savePhoto($users_id, $profile['picture']);
            if ($photo !== '') {
                $user->setPhotoURL($photo);
                $changed = true;
            }
        }
        return $changed ? (bool) $user->save() : true;
    }

    /**
     * Provider photo URLs expire (Facebook's are signed), so the image is copied to videos/userPhoto/ like
     * User::updateUserImages() does, after checking that it really is an image. Returns the relative path or ''.
     */
    private function savePhoto($users_id, $url)
    {
        global $global;
        $bytes = url_get_contents($url, '', 10, false, false, true, true, true, 3, self::PHOTO_MAX_BYTES, false);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::PHOTO_MAX_BYTES) {
            return '';
        }
        $info = @getimagesizefromstring($bytes);
        if (empty($info) || !in_array($info[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return '';
        }
        $relative = 'videos/userPhoto/photo' . intval($users_id) . '.png';
        $dir = $global['systemRootPath'] . 'videos/userPhoto/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $global['systemRootPath'] . $relative;
        if (file_exists($file) || @file_put_contents($file, $bytes) === false) {
            return '';
        }
        return $relative;
    }
}
