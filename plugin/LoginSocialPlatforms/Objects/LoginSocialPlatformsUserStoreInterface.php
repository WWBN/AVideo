<?php

/**
 * Account storage used by LoginAVideoAccount. LoginAVideoUserStore implements it over User/sqlDAL; tests use an
 * in-memory store. A user row has at least: id, user, email, emailVerified, isAdmin, status, name, first_name,
 * last_name, photoURL.
 */
interface LoginAVideoUserStoreInterface
{
    /** users_id whose externalOptions[$key] === $value (decoded and compared, not just matched), or 0. */
    public function findIdByBinding($key, $value);

    /** Hold the guard through reads and writes. Refuse a missing account or a binding removed while waiting. */
    public function lockAccount($users_id, $key = null, $value = null);

    /** @return array|null */
    public function getUser($users_id);

    /** Rows whose username or users.email equals $email, case-insensitive. @return array[] */
    public function findByEmail($email);

    public function usernameExists($username);

    /**
     * Creates a non-admin account only when $username is free (never touches an existing account). Returns the new
     * users_id or 0.
     */
    public function createUser($username, $name, $email, $emailVerified, array $externalOptions);

    public function addBinding($users_id, $key, $value);

    /** Removes every externalOptions binding whose key starts with one of $prefixes, except $keepKey. */
    public function removeBindings($users_id, array $prefixes, $keepKey);

    /**
     * The email of this account was never confirmed and its real owner just proved it: mark it verified, replace the
     * password and old provider bindings, and save the confirmed email and new binding in the same write.
     */
    public function secureUnverifiedAccount($users_id, $email = null, array $bindings = []);

    /** Sets only the fields that are empty on the account: name, first_name, last_name, email, photo. */
    public function fillEmptyProfile($users_id, array $profile);
}
