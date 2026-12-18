<?php

/** Hosted Didit sessions. Never persist an identity report, image, birth date or document number. */
class AgeVerificationDidit
{
    const API_ROOT = 'https://verification.didit.me/v3/';
    const TABLE = 'CustomizeAdvanced_age_verifications';
    // Each new check is a paid provider session: wait between checks and cap them per account and window.
    const RESTART_COOLDOWN = 60;
    const MAX_ATTEMPTS = 3;
    const ATTEMPT_WINDOW = 86400;
    // Didit warning codes for an age-policy decline (the documentation uses both spellings).
    const AGE_DECLINE_RISKS = ['MINIMUM_AGE_NOT_MET', 'MIN_AGE_NOT_REACHED', 'AGE_BELOW_MINIMUM'];

    public static function getConfig($sandbox = null)
    {
        $obj = AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced');
        $value = function ($name, $default = '') use ($obj) {
            $v = $obj->$name ?? $default;
            if (is_object($v)) {
                $plain = Plugin::decryptIfNeed((object) [$name => clone $v]);
                return $plain->$name->value ?? $default;
            }
            return $v;
        };
        $sandbox = $sandbox === null ? !empty($obj->ageVerificationDiditSandbox) : (bool) $sandbox;
        $prefix = $sandbox ? 'ageVerificationDidit' : 'ageVerificationDiditLive';
        return [
            'key' => trim((string) $value($prefix . 'APIKey')),
            'workflow' => strtolower(trim((string) $value($prefix . 'Workflow'))),
            'secret' => trim((string) $value($prefix . 'WebhookSecret')),
            'webhookURL' => $sandbox ? '' : trim((string) $value('ageVerificationDiditLiveWebhookURL')),
            'sandbox' => $sandbox,
            'minimumAge' => AgeVerification::getSettings()->minimumAge,
            'rememberDays' => AgeVerification::getSettings()->rememberDays,
        ];
    }

    /** AVideo encryptString() wraps OpenSSL's base64 output in a second base64 layer. */
    public static function looksEncrypted($value)
    {
        $encoded = base64_decode(trim($value), true);
        if ($encoded === false || strlen($encoded) < 64) {
            return false;
        }
        $bytes = base64_decode($encoded, true);
        return $bytes !== false && strlen($bytes) % 16 === 0 && base64_encode($bytes) === $encoded;
    }

    public static function policyHash(array $config)
    {
        return hash('sha256', json_encode([$config['workflow'], hash('sha256', $config['key']),
            $config['sandbox'], $config['minimumAge'], $config['rememberDays']]));
    }

    public static function isUUID($value)
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $value);
    }

    public static function isSessionURL($url)
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($url);
        return ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === 'verify.didit.me'
            && empty($parts['user']) && empty($parts['pass']) && empty($parts['port']);
    }

    private static function readRow($users_id, $policy)
    {
        $res = sqlDAL::readSql('SELECT users_id, policy_hash, session_id, vendor_data, session_url, status, provider_status, receipt, created, modified, expires FROM `' . self::TABLE . '` WHERE users_id = ? AND policy_hash = ? LIMIT 1', 'is', [$users_id, $policy], true);
        if (!$res) {
            throw new RuntimeException('Didit verification storage unavailable');
        }
        $row = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        return $row ?: [];
    }

    public static function getStatus()
    {
        if (!User::isLogged()) {
            return AgeVerification::STATUS_REQUIRED;
        }
        $config = self::getConfig();
        $policy = self::policyHash($config);
        $row = self::readRow(User::getId(), $policy);
        if (in_array($row['status'] ?? '', ['admin_verified', 'admin_denied'], true)) {
            return $row['status'] === 'admin_verified' ? AgeVerification::STATUS_VERIFIED : AgeVerification::STATUS_DENIED;
        }
        // A completed document check belongs to the account, including receipts saved before permanence was added.
        if (($row['status'] ?? '') === 'verified') {
            return AgeVerification::STATUS_VERIFIED;
        }
        $current = !empty($row['expires']) && strtotime($row['expires'] . ' UTC') > time();
        return $current && ($row['status'] ?? '') === 'denied' ? AgeVerification::STATUS_DENIED : AgeVerification::STATUS_REQUIRED;
    }

    /** Fixed origin, TLS verified, no redirects, cookies or provider error bodies in logs. */
    protected static function api($method, $path, array $config, $data = null)
    {
        if (self::looksEncrypted($config['key'])) {
            throw new RuntimeException('Re-enter the original Didit API key on this installation');
        }
        $ch = curl_init(self::API_ROOT . $path);
        $headers = ['x-api-key: ' . $config['key'], 'Content-Type: application/json', 'Accept: application/json'];
        if ($method === 'POST' && $path === 'session/' && !empty($data['vendor_data'])) {
            $headers[] = 'Idempotency-Key: avideo-age-' . $data['vendor_data'];
        }
        if ($method === 'POST' && $path === 'webhook/destinations/') {
            $headers[] = 'Idempotency-Key: avideo-age-webhook-' . hash('sha256', json_encode($data));
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false || $code < 200 || $code >= 300) {
            // A deletion retry after a successful deletion is idempotent.
            if ($method === 'DELETE' && $code === 404) {
                return ['face_retention_outcome' => 'none'];
            }
            throw new RuntimeException('Didit API request failed (HTTP ' . intval($code) . ')', intval($code));
        }
        if ($method === 'DELETE' && ($body === '' || $code === 204)) {
            return ['face_retention_outcome' => 'none'];
        }
        $result = json_decode($body, true);
        if (!is_array($result)) {
            throw new RuntimeException('Invalid Didit API response');
        }
        if ($method === 'DELETE' && empty($result)) {
            throw new RuntimeException('Incomplete Didit deletion response');
        }
        return $result;
    }

    private static function write($sql, $types, array $values)
    {
        if (!sqlDAL::writeSql($sql, $types, $values)) {
            throw new RuntimeException('Could not save Didit verification');
        }
    }

    /** Serialize creation, polling and webhooks for this account/policy. Never hold a SQL transaction over HTTP. */
    private static function locked($users_id, $policy, callable $operation)
    {
        $name = 'didit_age_' . substr(hash('sha256', $users_id . ':' . $policy), 0, 48);
        $res = sqlDAL::readSql('SELECT GET_LOCK(?, 5) AS acquired', 's', [$name], true);
        $row = $res ? sqlDAL::fetchAssoc($res) : [];
        if ($res) {
            sqlDAL::close($res);
        }
        if (intval($row['acquired'] ?? 0) !== 1) {
            throw new RuntimeException('Didit verification is busy');
        }
        try {
            return $operation();
        } finally {
            $res = sqlDAL::readSql('SELECT RELEASE_LOCK(?)', 's', [$name], true);
            if ($res) {
                sqlDAL::close($res);
            }
        }
    }

    public static function handle($action)
    {
        $config = self::getConfig();
        if (empty($config['key']) || self::looksEncrypted($config['key']) || !self::isUUID($config['workflow'])) {
            return ['error' => true, 'status' => 'required', 'msg' => __('Age verification is not ready yet. Please contact the site administrator.')];
        }
        $users_id = intval(User::getId());
        if (!$users_id) {
            throw new RuntimeException('Didit requires an account');
        }
        $policy = self::policyHash($config);
        return self::locked($users_id, $policy, function () use ($action, $config, $users_id, $policy) {
            $row = self::readRow($users_id, $policy);
            if ($action === 'start' && !empty($row['session_id']) && in_array($row['status'], ['pending', 'review', 'purging'], true)) {
                $row = self::reconcile($row, $config);
            }
            if ($action === 'status' && !empty($row['session_id'])) {
                $row = self::reconcile($row, $config);
            }
            if ($action === 'start' && (self::canStart($row) || ($row['status'] ?? '') === 'creating')) {
                global $global;
                if (($row['status'] ?? '') === 'creating') {
                    $vendor = $row['vendor_data'];
                } else {
                    $vendor = bin2hex(random_bytes(32));
                    [$attempts, $since] = self::attempts($row);
                    $counter = json_encode(['attempts' => $attempts + 1, 'attempts_since' => $since]);
                    // A timeout can happen after Didit created the session. Persist the retry identity first.
                    self::write('INSERT INTO `' . self::TABLE . '` (users_id, policy_hash, vendor_data, status, receipt, created, modified) VALUES (?, ?, ?, \'creating\', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE session_id = NULL, vendor_data = VALUES(vendor_data), session_url = NULL, status = \'creating\', provider_status = \'\', receipt = VALUES(receipt), expires = NULL, created = UTC_TIMESTAMP(), modified = UTC_TIMESTAMP()', 'isss', [$users_id, $policy, $vendor, $counter]);
                }
                $result = static::api('POST', 'session/', $config, [
                    'workflow_id' => $config['workflow'], 'vendor_data' => $vendor,
                    'callback' => $global['webSiteRootURL'] . 'plugin/CustomizeAdvanced/diditReturn.php',
                    'callback_method' => 'initiator',
                    'session_expiration_time' => 3600,
                ]);
                $session = $result['session_id'] ?? '';
                $url = $result['url'] ?? ($result['session_url'] ?? '');
                if (!self::isUUID($session) || !self::isSessionURL($url)) {
                    throw new RuntimeException('Invalid Didit hosted session');
                }
                self::write('UPDATE `' . self::TABLE . '` SET session_id = ?, session_url = ?, status = \'pending\', modified = UTC_TIMESTAMP() WHERE users_id = ? AND policy_hash = ? AND vendor_data = ?', 'ssiss', [$session, $url, $users_id, $policy, $vendor]);
                $row = self::readRow($users_id, $policy);
            }
            AgeVerification::resetCache();
            return self::publicResult($row, $config);
        });
    }

    /** [checks started in the current window, window start]; an administrator decision has no counter, so it resets. */
    private static function attempts(array $row)
    {
        $receipt = json_decode($row['receipt'] ?? '', true);
        $since = is_array($receipt) ? intval($receipt['attempts_since'] ?? 0) : 0;
        if ($since <= time() - self::ATTEMPT_WINDOW || $since > time()) {
            return [0, time()];
        }
        return [max(0, intval($receipt['attempts'] ?? 0)), $since];
    }

    /** Seconds before this account may start another check (0 = now). */
    private static function waitSeconds(array $row)
    {
        $status = $row['status'] ?? '';
        if (empty($row) || $status === 'admin_required') {
            return 0;
        }
        if ($status === 'denied') {
            $wait = empty($row['expires']) ? 0 : strtotime($row['expires'] . ' UTC') - time();
        } elseif (in_array($status, ['required', 'failed'], true)) {
            $wait = strtotime($row['modified'] . ' UTC') + self::RESTART_COOLDOWN + 1 - time();
        } else {
            return null; // Approved, blocked or a check still in progress.
        }
        [$attempts, $since] = self::attempts($row);
        if ($attempts >= self::MAX_ATTEMPTS) {
            $wait = max($wait, $since + self::ATTEMPT_WINDOW - time());
        }
        return max(0, $wait);
    }

    private static function canStart(array $row)
    {
        return self::waitSeconds($row) === 0;
    }

    private static function waitText($seconds)
    {
        if ($seconds >= 86400) {
            return sprintf(__('%d days'), ceil($seconds / 86400));
        }
        if ($seconds >= 3600) {
            return sprintf(__('%d hours'), ceil($seconds / 3600));
        }
        if ($seconds >= 60) {
            return sprintf(__('%d minutes'), ceil($seconds / 60));
        }
        return sprintf(__('%d seconds'), $seconds);
    }

    private static function publicResult(array $row, array $config)
    {
        $status = $row['status'] ?? 'required';
        $manual = in_array($status, ['admin_verified', 'admin_denied', 'admin_required'], true);
        if ($status === 'denied' && (empty($row['expires']) || strtotime($row['expires'] . ' UTC') <= time())) {
            $status = 'required';
        }
        if (in_array($status, ['creating', 'failed'], true)) {
            $status = 'required';
        }
        if ($manual) {
            $status = substr($status, 6);
        }
        // Viewer texts name no vendor; only the administrator setup mentions Didit.
        $messages = [
            'required' => __('Verify your age to continue.'),
            'pending' => __('Complete your ID check, then return here.'),
            'review' => __('Your verification needs review. Access stays locked until a decision is confirmed.'),
            'purging' => __('Your check is complete. We are finishing the privacy checks. Please try again shortly.'),
            'denied' => __('Your age could not be verified for this content. Contact the site administrator if you need help.'),
            'verified' => __('Age verified. You can continue.'),
        ];
        $response = ['error' => false, 'status' => $status, 'msg' => $messages[$status] ?? $messages['required'], 'sandbox' => $config['sandbox']];
        $wait = self::waitSeconds($row);
        [$attempts] = self::attempts($row);
        if ($status === 'denied' && !$manual) {
            $response['retryAfter'] = $wait;
            $response['msg'] = self::deniedNotice($row);
        } elseif ($wait && $attempts >= self::MAX_ATTEMPTS && in_array($row['status'] ?? '', ['required', 'failed', 'denied'], true)) {
            $response['retryAfter'] = $wait;
            $response['msg'] = sprintf(__('You have reached the limit of %d checks in 24 hours. You can try again in %s.'), self::MAX_ATTEMPTS, self::waitText($wait));
        } else {
            if (($row['status'] ?? '') === 'failed') {
                $response['msg'] = sprintf(__('We could not verify your ID. Use your original, valid ID (not a copy or a photo of a screen) in good light and try again. Checks left today: %d.'), max(0, self::MAX_ATTEMPTS - $attempts));
            }
            if ($wait && in_array($row['status'] ?? '', ['required', 'failed'], true)) {
                $response['retryAfter'] = $wait;
                $response['msg'] = trim(($row['status'] === 'failed' ? $response['msg'] . ' ' : '') . sprintf(__('Please wait %d seconds before starting a new check.'), $wait));
            }
        }
        if ($status === 'pending' && self::isSessionURL($row['session_url'] ?? '')) {
            $response['url'] = $row['session_url'];
        }
        return $response;
    }

    /** Underage result: when a new check is possible (a birthday, a misread ID) and who can help. */
    private static function deniedNotice(array $row)
    {
        $wait = self::waitSeconds($row);
        return sprintf(__('Your ID shows that you do not meet the minimum age. If this is a mistake, or you have had a birthday since, you can check again in %s. You can also contact the site administrator.'), self::waitText(max(1, intval($wait))));
    }

    /** Text for the refused card of the signed-in viewer, or '' when the account is not refused by a check. */
    public static function getDeniedNotice()
    {
        if (!User::isLogged()) {
            return '';
        }
        $config = self::getConfig();
        $row = self::readRow(User::getId(), self::policyHash($config));
        if (($row['status'] ?? '') !== 'denied' || empty($row['expires']) || strtotime($row['expires'] . ' UTC') <= time()) {
            return '';
        }
        return self::deniedNotice($row);
    }

    /** Independently check the ID result as well as the overall outcome; a manually approved empty flow is insufficient. */
    public static function evaluateDecision(array $decision, array $row, array $config)
    {
        if (($decision['session_id'] ?? '') !== $row['session_id'] || ($decision['workflow_id'] ?? '') !== $config['workflow']
            || ($decision['environment'] ?? '') !== ($config['sandbox'] ? 'sandbox' : 'live')
            || !is_string($decision['vendor_data'] ?? null) || !hash_equals($row['vendor_data'], $decision['vendor_data'])) {
            throw new RuntimeException('Didit session binding mismatch');
        }
        $provider = strtolower((string) ($decision['status'] ?? ''));
        if ($provider === 'declined') {
            // Only age evidence refuses the viewer; an unreadable, expired or copied ID can be tried again.
            return self::declinedForAge($decision, $config) ? 'denied' : 'failed';
        }
        if (in_array($provider, ['expired', 'abandoned', 'not finished', 'kyc expired'], true)) {
            return 'required';
        }
        if ($provider !== 'approved') {
            return $provider === 'in review' ? 'review' : 'pending';
        }
        foreach (($decision['id_verifications'] ?? []) as $id) {
            if (strtolower((string) ($id['status'] ?? '')) !== 'approved' || ($id['verification_method'] ?? '') !== 'document') {
                continue;
            }
            $age = AgeVerification::calculateAge($id['date_of_birth'] ?? '');
            if ($age !== null) {
                return $age >= $config['minimumAge'] ? 'verified' : 'denied';
            }
        }
        // An approval without documentary age evidence must never unlock content.
        return 'review';
    }

    /** A decline caused by the minimum age: a birth date below it, or Didit's age warning on any check. */
    private static function declinedForAge(array $decision, array $config)
    {
        foreach (['id_verifications', 'age_estimations'] as $group) {
            foreach ((is_array($decision[$group] ?? null) ? $decision[$group] : []) as $check) {
                if (!is_array($check)) {
                    continue;
                }
                $age = AgeVerification::calculateAge($check['date_of_birth'] ?? '');
                if ($age !== null && $age < $config['minimumAge']) {
                    return true;
                }
                foreach ((is_array($check['warnings'] ?? null) ? $check['warnings'] : []) as $warning) {
                    if (is_array($warning) && in_array(strtoupper((string) ($warning['risk'] ?? '')), self::AGE_DECLINE_RISKS, true)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private static function reconcile(array $row, array $config)
    {
        if (in_array($row['status'], ['verified', 'denied', 'failed', 'required', 'admin_verified', 'admin_denied', 'admin_required'], true)) {
            return $row;
        }
        if ($row['status'] !== 'purging') {
            try {
                $decision = static::api('GET', 'session/' . $row['session_id'] . '/decision/', $config);
            } catch (RuntimeException $th) {
                if ($th->getCode() !== 404) {
                    throw $th;
                }
                // Didit no longer has this session (deleted before an interrupted administrator change, or by its
                // retention). Nothing can unlock it; without this the account could never start a new check.
                $decision = null;
            }
            $status = $decision === null ? 'required' : self::evaluateDecision($decision, $row, $config);
            $provider = $decision === null ? 'Not Found' : substr((string) ($decision['status'] ?? ''), 0, 32);
            if (in_array($status, ['pending', 'review'], true)) {
                self::write('UPDATE `' . self::TABLE . '` SET status = ?, provider_status = ?, modified = UTC_TIMESTAMP() WHERE users_id = ? AND policy_hash = ?', 'ssis', [$status, $provider, $row['users_id'], $row['policy_hash']]);
                return self::readRow($row['users_id'], $row['policy_hash']);
            }
            [$attempts, $since] = self::attempts($row);
            $receipt = json_encode(['provider' => 'didit', 'outcome' => $status, 'minimum_age' => $config['minimumAge'],
                'required_method' => 'document', 'sandbox' => $config['sandbox'], 'checked_at' => gmdate('c'),
                'attempts' => $attempts, 'attempts_since' => $since]);
            // Save only the minimal decision before erasing the remote identity report. A failed erase grants no access.
            self::write('UPDATE `' . self::TABLE . '` SET status = \'purging\', provider_status = ?, receipt = ?, session_url = NULL, modified = UTC_TIMESTAMP() WHERE users_id = ? AND policy_hash = ?', 'ssis', [$provider, $receipt, $row['users_id'], $row['policy_hash']]);
            $row = self::readRow($row['users_id'], $row['policy_hash']);
        }
        $receipt = json_decode($row['receipt'], true);
        if (!in_array($receipt['outcome'] ?? '', ['verified', 'denied', 'failed', 'required'], true)) {
            throw new RuntimeException('Invalid Didit receipt');
        }
        self::purgeSession($row['session_id'], $config);
        $seconds = max(1, intval($config['rememberDays'])) * 86400;
        $expires = $receipt['outcome'] === 'verified' ? null : gmdate('Y-m-d H:i:s', time() + $seconds);
        self::write('UPDATE `' . self::TABLE . '` SET status = ?, expires = ?, vendor_data = \'\', modified = UTC_TIMESTAMP() WHERE users_id = ? AND policy_hash = ?', 'ssis', [$receipt['outcome'], $expires, $row['users_id'], $row['policy_hash']]);
        return self::readRow($row['users_id'], $row['policy_hash']);
    }

    private static function purgeSession($session, array $config)
    {
        if (!self::isUUID($session)) {
            throw new RuntimeException('Invalid tracked Didit session');
        }
        $deletion = static::api('DELETE', 'session/' . $session . '/delete/', $config, ['retain_face_embeddings' => false]);
        if (!is_array($deletion) || empty($deletion)
            || (!in_array($deletion['face_retention_outcome'] ?? '', ['deleted', 'none', 'ineligible_no_vendor_user'], true)
            || (!empty($deletion['session_id']) && $deletion['session_id'] !== $session))) {
            throw new RuntimeException('Didit deletion was not confirmed');
        }
    }

    private static function requireAdmin()
    {
        if (!User::isAdmin()) {
            throw new RuntimeException('Administrator access required');
        }
    }

    /** Explicit administrator request only; never preload decrypted credentials into the setup page. */
    public static function revealSecret($field)
    {
        self::requireAdmin();
        $fields = [
            'ageVerificationDiditAPIKey' => [true, 'key'],
            'ageVerificationDiditWebhookSecret' => [true, 'secret'],
            'ageVerificationDiditLiveAPIKey' => [false, 'key'],
            'ageVerificationDiditLiveWebhookSecret' => [false, 'secret'],
        ];
        if (!is_string($field) || !isset($fields[$field])) {
            throw new InvalidArgumentException('Invalid credential field');
        }
        [$sandbox, $name] = $fields[$field];
        return self::getConfig($sandbox)[$name];
    }

    public static function adminInfo($users_id)
    {
        self::requireAdmin();
        $res = sqlDAL::readSql('SELECT id, user, name FROM users WHERE id = ? LIMIT 1', 'i', [intval($users_id)], true);
        $user = $res ? sqlDAL::fetchAssoc($res) : [];
        if ($res) {
            sqlDAL::close($res);
        }
        if (empty($user)) {
            throw new InvalidArgumentException('Select an existing account');
        }
        $config = self::getConfig();
        $policy = self::policyHash($config);
        $row = self::readRow(intval($users_id), $policy);
        $result = self::publicResult($row, $config);
        $res = sqlDAL::readSql('SELECT admin_users_id, action, reason, created FROM `CustomizeAdvanced_age_verification_audit` WHERE users_id = ? AND policy_hash = ? ORDER BY id DESC LIMIT 10', 'is', [intval($users_id), $policy], true);
        if (!$res) {
            throw new RuntimeException('Age verification audit storage unavailable');
        }
        $history = [];
        while ($item = sqlDAL::fetchAssoc($res)) {
            $history[] = $item;
        }
        sqlDAL::close($res);
        return ['user' => $user, 'status' => $result['status'],
            'manual' => strpos($row['status'] ?? '', 'admin_') === 0,
            'sandbox' => $config['sandbox'], 'history' => $history];
    }

    public static function adminAction($users_id, $action, $reason)
    {
        self::requireAdmin();
        if (!in_array($action, ['require_new', 'approve', 'block'], true) || !is_string($reason)
            || trim($reason) === '' || mb_strlen($reason) > 500 || strpos($reason, "\0") !== false) {
            throw new InvalidArgumentException('Choose an action and enter a reason of up to 500 characters');
        }
        $users_id = intval($users_id);
        self::adminInfo($users_id); // Verify the target and audit storage before provider side effects.
        $config = self::getConfig();
        $policy = self::policyHash($config);
        return self::locked($users_id, $policy, function () use ($users_id, $action, $reason, $config, $policy) {
            $row = self::readRow($users_id, $policy);
            if (!empty($row['session_id']) && in_array($row['status'], ['pending', 'review', 'purging'], true)) {
                self::purgeSession($row['session_id'], $config);
            }
            $status = ['require_new' => 'admin_required', 'approve' => 'admin_verified', 'block' => 'admin_denied'][$action];
            $receipt = json_encode(['provider' => 'administrator', 'outcome' => $action,
                'admin_users_id' => User::getId(), 'minimum_age' => $config['minimumAge'],
                'sandbox' => $config['sandbox'], 'checked_at' => gmdate('c')]);
            if (!mysqlBeginTransaction()) {
                throw new RuntimeException('Could not start age verification update');
            }
            try {
                self::write('INSERT INTO `' . self::TABLE . '` (users_id, policy_hash, vendor_data, status, receipt, created, modified) VALUES (?, ?, \'\', ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE session_id = NULL, vendor_data = \'\', session_url = NULL, status = VALUES(status), provider_status = \'\', receipt = VALUES(receipt), expires = NULL, modified = UTC_TIMESTAMP()', 'isss', [$users_id, $policy, $status, $receipt]);
                self::write('INSERT INTO `CustomizeAdvanced_age_verification_audit` (users_id, admin_users_id, policy_hash, action, reason, created) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())', 'iisss', [$users_id, User::getId(), $policy, $action, trim($reason)]);
                if (!mysqlCommit()) {
                    throw new RuntimeException('Could not commit age verification update');
                }
            } catch (Throwable $th) {
                mysqlRollback();
                throw $th;
            }
            AgeVerification::resetCache();
            return self::adminInfo($users_id);
        });
    }

    public static function webhookURL(array $config)
    {
        global $global;
        $url = $config['webhookURL'] ?? '';
        $url = $url !== '' ? $url : $global['webSiteRootURL'] . 'plugin/CustomizeAdvanced/diditWebhook.php';
        $parts = is_string($url) ? parse_url($url) : false;
        if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host']) || !empty($parts['user']) || !empty($parts['pass'])
            || !empty($parts['query']) || !empty($parts['fragment']) || preg_match('/[\r\n\\\\]/', $url)
            || !str_ends_with($parts['path'] ?? '', '/plugin/CustomizeAdvanced/diditWebhook.php')) {
            throw new InvalidArgumentException('Use the public HTTPS Didit webhook URL shown in the setup guide');
        }
        return $url;
    }

    /** Only the admin calls this explicitly. Does not enable Live or alter another destination.
     * UnexpectedValueException = a destination state the administrator must resolve in Didit (its message is shown). */
    public static function configureWebhook($sandbox, callable $save)
    {
        self::requireAdmin();
        $config = self::getConfig($sandbox);
        if (!str_starts_with($config['key'], $config['sandbox'] ? 'sk_test_' : 'sk_live_')) {
            throw new InvalidArgumentException('Save a named API key matching this environment first');
        }
        $url = self::webhookURL($config);
        global $global;
        $receivesHere = $url === $global['webSiteRootURL'] . 'plugin/CustomizeAdvanced/diditWebhook.php';
        return self::locked(0, hash('sha256', $url . self::policyHash($config)), function () use ($config, $url, $save, $receivesHere) {
            $destinations = static::api('GET', 'webhook/destinations/', $config);
            $matches = array_values(array_filter($destinations, function ($item) use ($url) {
                return is_array($item) && ($item['url'] ?? '') === $url;
            }));
            if (count($matches) > 1) {
                throw new UnexpectedValueException('Multiple matching Didit destinations; review them in the console');
            }
            if ($matches) {
                $destination = $matches[0];
                if (($destination['environment'] ?? '') !== ($config['sandbox'] ? 'sandbox' : 'live')
                    || ($receivesHere && empty($destination['enabled'])) || ($destination['webhook_version'] ?? '') !== 'v3'
                    || !in_array('status.updated', $destination['subscribed_events'] ?? [], true)) {
                    throw new UnexpectedValueException('Existing destination needs review in Didit; it was not changed');
                }
            } else {
                $destination = static::api('POST', 'webhook/destinations/', $config, [
                    'label' => 'AVideo age verification ' . ($config['sandbox'] ? 'Sandbox' : 'Live'),
                    'url' => $url, 'webhook_version' => 'v3', 'subscribed_events' => ['status.updated'],
                    'enabled' => $receivesHere,
                ]);
            }
            if (!self::isUUID($destination['uuid'] ?? null) || ($destination['url'] ?? '') !== $url
                || ($destination['environment'] ?? '') !== ($config['sandbox'] ? 'sandbox' : 'live')
                || ($destination['webhook_version'] ?? '') !== 'v3'
                || !in_array('status.updated', $destination['subscribed_events'] ?? [], true)
                || ($receivesHere && empty($destination['enabled']))) {
                throw new UnexpectedValueException('Didit destination does not match this configuration');
            }
            $secret = $destination['secret_shared_key'] ?? '';
            // A masked/omitted API response must never replace a working signing secret.
            if (!is_string($secret) || !preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $secret)) {
                if ($config['secret'] === '') {
                    return ['error' => false, 'msg' => __('Webhook exists. Reveal its signing secret in Didit and save it here.')];
                }
                if (empty($destination['enabled'])) {
                    return ['error' => false, 'msg' => __('Webhook is prepared but disabled. Your saved signing secret was preserved. Deploy the matching plugin and credentials at the receiving site, then enable this destination in Didit.')];
                }
                return ['error' => false, 'msg' => __('Webhook exists. Your saved signing secret was preserved. Confirm a test delivery in Didit.')];
            }
            if (!$save($secret, $config)) {
                throw new UnexpectedValueException('Webhook exists, but settings changed during setup. Reveal and save its secret in Didit');
            }
            if (empty($destination['enabled'])) {
                return ['error' => false, 'msg' => __('Webhook prepared and signing secret saved encrypted. It is disabled because another site receives the events. Deploy the matching plugin and credentials there, then enable this destination in Didit.')];
            }
            return ['error' => false, 'msg' => __('Webhook is configured. Its signing secret was saved encrypted. Confirm a test delivery in Didit.')];
        });
    }

    private static function canonicalize($value)
    {
        if (is_object($value)) {
            $values = get_object_vars($value);
            ksort($values, SORT_STRING);
            $sorted = new stdClass();
            foreach ($values as $key => $item) {
                $sorted->$key = self::canonicalize($item);
            }
            return $sorted;
        }
        return is_array($value) ? array_map([self::class, 'canonicalize'], $value) : $value;
    }

    public static function validWebhook($raw, array $headers, $secret, $now = null)
    {
        $now = $now ?? time();
        $timestamp = $headers['HTTP_X_TIMESTAMP'] ?? '';
        if ($secret === '' || self::looksEncrypted($secret) || !is_string($timestamp) || !ctype_digit($timestamp) || abs($now - (int) $timestamp) > 300) {
            return false;
        }
        $body = json_decode($raw);
        if (!is_object($body) || !isset($body->timestamp) || (string) $body->timestamp !== $timestamp) {
            return false;
        }
        $canonical = json_encode(self::canonicalize($body), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach (['HTTP_X_SIGNATURE_V2' => $canonical, 'HTTP_X_SIGNATURE' => $raw] as $name => $signed) {
            $sig = $headers[$name] ?? '';
            if (is_string($sig) && preg_match('/^[a-f0-9]{64}$/D', $sig) && hash_equals(hash_hmac('sha256', $signed, $secret), $sig)) {
                return true;
            }
        }
        return false;
    }

    public static function webhook(array $event)
    {
        if (($event['webhook_type'] ?? '') !== 'status.updated' || !self::isUUID($event['session_id'] ?? null)) {
            return;
        }
        $config = self::getConfig();
        $policy = self::policyHash($config);
        $res = sqlDAL::readSql('SELECT users_id FROM `' . self::TABLE . '` WHERE session_id = ? AND policy_hash = ? LIMIT 1', 'ss', [$event['session_id'], $policy], true);
        $row = $res ? sqlDAL::fetchAssoc($res) : [];
        if ($res) {
            sqlDAL::close($res);
        }
        if (empty($row)) {
            return; // Never operate on a session created elsewhere, including console test deliveries.
        }
        self::locked($row['users_id'], $policy, function () use ($row, $policy, $config) {
            self::reconcile(self::readRow($row['users_id'], $policy), $config);
        });
    }
}
