<?php
/** Run inside a local test installation: php tests/didit-age-mysql-regression.php. No provider requests. */
namespace DiditAgeRegression;

if (PHP_SAPI !== 'cli' || getenv('AVIDEO_DIDIT_MYSQL_TESTS') !== '1') {
    http_response_code(404);
    exit('Set AVIDEO_DIDIT_MYSQL_TESTS=1 on a local test installation.');
}
register_shutdown_function(function () {
    $last = error_get_last();
    if ($last && in_array($last['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, $last['message'] . ' at ' . basename($last['file']) . ':' . $last['line'] . "\n");
    }
});
require_once dirname(__DIR__) . '/videos/configuration.php';
ini_set('display_errors', '1');
ini_set('error_log', '/dev/stderr');

class sqlDAL extends \sqlDAL
{
    public static $failAudit = false;
    public static function writeSql($sql, $formats = '', $values = [], $try = 0)
    {
        if (self::$failAudit && str_starts_with($sql, 'INSERT INTO `CustomizeAdvanced_age_verification_audit`')) {
            return false;
        }
        return parent::writeSql($sql, $formats, $values, $try);
    }
}
class Plugin extends \Plugin {}
class User
{
    public static $id = 987654321;
    public static $admin = false;
    public static function isAdmin() { return self::$admin; }
    public static function getId() { return self::$id; }
    public static function isLogged() { return self::$id > 0; }
}
class AgeVerification extends \AgeVerification
{
    public static $remember = 30;
    public static function getSettings() { return (object) ['minimumAge' => 18, 'rememberDays' => self::$remember]; }
    public static function resetCache() {}
}
class AVideoPlugin
{
    public static $encryptedObject = null;
    public static $sandbox = true;
    public static $secret = '';
    public static $keyModeMismatch = false;
    public static $liveWebhookURL = '';
    public static function getDataObjectIfEnabled($name)
    {
        if (self::$encryptedObject !== null) { return self::$encryptedObject; }
        return (object) ['ageVerificationDiditAPIKey' => self::$keyModeMismatch ? 'sk_live_wrong-key' : 'sk_test_synthetic-key',
            'ageVerificationDiditWebhookSecret' => self::$secret,
            'ageVerificationDiditWorkflow' => '11111111-2222-4333-8444-555555555555',
            'ageVerificationDiditLiveAPIKey' => 'sk_live_synthetic-key',
            'ageVerificationDiditLiveWebhookSecret' => self::$secret,
            'ageVerificationDiditLiveWorkflow' => '22222222-2222-4333-8444-555555555555',
            'ageVerificationDiditLiveWebhookURL' => self::$liveWebhookURL,
            'ageVerificationDiditSandbox' => self::$sandbox];
    }
}

$diditRegressionSource = file_get_contents(dirname(__DIR__) . '/plugin/CustomizeAdvanced/AgeVerificationDidit.php');
eval('namespace ' . __NAMESPACE__ . '; use \\RuntimeException; use \\InvalidArgumentException; use \\UnexpectedValueException; use \\Throwable; use \\stdClass; ' . substr($diditRegressionSource, 5));

class Provider extends AgeVerificationDidit
{
    public static $calls = [];
    public static $failDelete = false;
    public static $failCreate = false;
    public static $date = '1990-01-01';
    public static $decision = 'Approved';
    public static $method = 'document';
    public static $lastCreate;
    public static $mismatch = false;
    public static $destinations = [];
    public static $webhookConfig;
    public static $missing = false;
    public static $warnings = [];
    protected static function api($method, $path, array $config, $data = null)
    {
        self::$calls[] = [$method, $path];
        if (self::$missing && str_starts_with($path, 'session/')) {
            // Same outcome as the real client for a session Didit no longer has.
            if ($method === 'DELETE') { return ['face_retention_outcome' => 'none']; }
            throw new \RuntimeException('Didit API request failed (HTTP 404)', 404);
        }
        if ($path === 'webhook/destinations/') {
            if ($method === 'GET') { return self::$destinations; }
            self::$webhookConfig = $data;
            return ['uuid' => 'bbbbbbbb-2222-4333-8444-555555555555', 'url' => $data['url'],
                'environment' => $config['sandbox'] ? 'sandbox' : 'live', 'enabled' => $data['enabled'],
                'webhook_version' => 'v3', 'subscribed_events' => ['status.updated'],
                'secret_shared_key' => str_repeat('synthetic', 5)];
        }
        if ($method === 'POST') {
            self::$lastCreate = $data;
            if (self::$failCreate) { throw new \RuntimeException('Synthetic creation timeout'); }
            return ['session_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-' . bin2hex(random_bytes(6)), 'url' => 'https://verify.didit.me/synthetic-test'];
        }
        if ($method === 'DELETE') {
            if (self::$failDelete) { throw new \RuntimeException('Synthetic deletion failure'); }
            if ($data !== ['retain_face_embeddings' => false]) { throw new \RuntimeException('Incorrect purge instruction'); }
            return ['face_retention_outcome' => 'deleted'];
        }
        preg_match('~/session/([a-f0-9-]+)/~', '/' . $path, $matches);
        return ['session_id' => $matches[1], 'workflow_id' => $config['workflow'],
            'environment' => $config['sandbox'] ? 'sandbox' : 'live',
            'vendor_data' => self::$mismatch ? 'other-account' : self::$lastCreate['vendor_data'],
            'status' => self::$decision, 'id_verifications' => [['status' => 'Approved',
                'verification_method' => self::$method, 'date_of_birth' => self::$date, 'full_name' => 'Synthetic private name',
                'warnings' => self::$warnings]]];
    }
}

$diditRegressionChecks = 0;
function check($condition, $label)
{
    global $diditRegressionChecks;
    $diditRegressionChecks++;
    if (!$condition) { throw new \RuntimeException('FAILED: ' . $label); }
}
function saved()
{
    $res = sqlDAL::readSql('SELECT * FROM `CustomizeAdvanced_age_verifications` WHERE users_id = ? AND policy_hash = ?', 'is', [User::$id, Provider::policyHash(Provider::getConfig())], true);
    $row = sqlDAL::fetchAssoc($res);
    sqlDAL::close($res);
    return $row;
}

// Temporary tables shadow the installation table on this connection and disappear when PHP exits.
$installPath = dirname(__DIR__) . '/plugin/CustomizeAdvanced/install/install.sql';
check(is_readable($installPath), 'fresh installation schema exists');
$installStatements = array_values(array_filter(array_map('trim', explode(';', file_get_contents($installPath)))));
$installTables = ['CustomizeAdvanced_age_verifications', 'CustomizeAdvanced_age_verification_audit'];
check(count($installStatements) === count($installTables), 'fresh installation contains both plugin tables');
$freshSchemas = [];
foreach ($installTables as $index => $table) {
    // Refuse anything except these guarded creates before adapting them to temporary test tables.
    check(str_starts_with($installStatements[$index], 'CREATE TABLE IF NOT EXISTS `' . $table . '` ('), 'fresh installation uses guarded plugin table creation');
    $sql = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE IF NOT EXISTS', $installStatements[$index]);
    check(sqlDAL::writeSql($sql), 'fresh installation creates the temporary table');
    check(sqlDAL::writeSql($sql), 'fresh installation can be repeated');
    $res = sqlDAL::readSql('SHOW CREATE TABLE `' . $table . '`', '', [], true);
    $freshSchemas[$table] = sqlDAL::fetchAssoc($res)['Create Table'];
    sqlDAL::close($res);
    check(sqlDAL::writeSql('DROP TEMPORARY TABLE `' . $table . '`'), 'only the fresh-install temporary table is removed');
}
$diditRegressionSchema = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', file_get_contents(dirname(__DIR__) . '/plugin/CustomizeAdvanced/install/updateV1.1.sql'));
check(sqlDAL::writeSql($diditRegressionSchema), 'portable migration creates the temporary table');
$response = Provider::handle('start');
check($response['status'] === 'pending', 'start stays locked');
check($response['url'] === 'https://verify.didit.me/synthetic-test', 'hosted session URL');
check(strlen(Provider::$lastCreate['vendor_data']) === 64 && !str_contains(Provider::$lastCreate['vendor_data'], (string) User::$id), 'opaque account binding');
$calls = count(Provider::$calls);
Provider::$decision = 'In Progress';
Provider::handle('start');
check(count(Provider::$calls) === $calls + 1 && Provider::$calls[$calls][0] === 'GET', 'double click reuses the session without creating another');
Provider::$decision = 'Approved';
Provider::$failDelete = true;
try { Provider::handle('status'); check(false, 'deletion failure must be reported'); } catch (\RuntimeException $e) { check($e->getMessage() === 'Synthetic deletion failure', 'expected deletion failure'); }
check(saved()['status'] === 'purging', 'a deletion failure does not grant access');
check(Provider::getStatus() === 'required', 'purging stays locked');
check(!str_contains(saved()['receipt'], Provider::$date) && !str_contains(saved()['receipt'], 'Synthetic private name'), 'no birth date or identity stored');
Provider::$failDelete = false;
$calls = count(Provider::$calls);
$response = Provider::handle('status');
check($response['status'] === 'verified', 'verified only after successful deletion');
check(count(Provider::$calls) === $calls + 1 && Provider::$calls[$calls][0] === 'DELETE', 'retry uses durable minimal receipt without re-reading a purged report');
check(saved()['session_url'] === null && saved()['vendor_data'] === '', 'transient provider data removed');
check(Provider::getStatus() === 'verified', 'result persists for the account');
check(saved()['expires'] === null, 'document approval is stored on the account without an expiration');
$calls = count(Provider::$calls);
check(sqlDAL::writeSql('UPDATE `CustomizeAdvanced_age_verifications` SET expires = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3650 DAY) WHERE users_id = ? AND policy_hash = ?', 'is', [User::$id, Provider::policyHash(Provider::getConfig())]), 'simulate an expired receipt from the earlier implementation');
$_SESSION['diditAgeVerification'] = [];
$_SESSION['diditAgeInitiated'] = [];
check(Provider::getStatus() === 'verified' && Provider::handle('status')['status'] === 'verified', 'earlier completed approvals stay valid after the old expiry and a new login');
check(Provider::handle('start')['status'] === 'verified' && count(Provider::$calls) === $calls, 'an old approval never creates another paid session merely because time passed');
$calls = count(Provider::$calls);
Provider::handle('status');
check(count(Provider::$calls) === $calls, 'repeated results do not repeat remote operations');
User::$id++;
check(Provider::getStatus() === 'required', 'another account is not verified');
Provider::handle('start');
Provider::$date = date('Y-m-d', strtotime('-10 years'));
check(Provider::handle('status')['status'] === 'denied', 'verified document of minor is denied');
check(Provider::getStatus() === 'denied', 'denial persists on the account');
User::$id++;
Provider::$date = '1990-01-01';
Provider::$method = 'id_lookup';
Provider::handle('start');
check(Provider::handle('status')['status'] === 'review', 'non-document evidence is not approved');
User::$id++;
Provider::$method = 'document';
Provider::handle('start');
Provider::$mismatch = true;
try { Provider::handle('status'); check(false, 'cross-account result refused'); } catch (\RuntimeException $e) { check($e->getMessage() === 'Didit session binding mismatch', 'account binding is checked'); }
check(Provider::getStatus() === 'required', 'binding mismatch does not grant access');
Provider::$mismatch = false;
check(Provider::handle('status')['status'] === 'verified', 'correct bound result works');
AVideoPlugin::$sandbox = false;
check(Provider::getStatus() === 'required', 'sandbox receipt does not carry into live');
AVideoPlugin::$sandbox = true;
AgeVerification::$remember = 0;
Provider::handle('start');
check(Provider::handle('status')['status'] === 'verified', 'verification completes even when native remember duration is zero');
$_SESSION['diditAgeVerification'] = [];
$_SESSION['diditAgeInitiated'] = [];
check(Provider::getStatus() === 'verified', 'account approval authorizes a new browser session without another document check');
$calls = count(Provider::$calls);
check(Provider::handle('status')['status'] === 'verified', 'another browser reads the permanent account approval');
check(Provider::handle('start')['status'] === 'verified' && count(Provider::$calls) === $calls, 'reopening verification cannot charge an already verified account again');
User::$id++;
check(Provider::handle('start')['status'] === 'pending', 'an account without a receipt still needs a document check');
$session = saved()['session_id'];
Provider::webhook(['webhook_type' => 'status.updated', 'session_id' => $session]);
check(saved()['status'] === 'verified' && saved()['expires'] === null, 'webhook stores a permanent account approval before browser return');
check(Provider::handle('status')['status'] === 'verified', 'initiating browser reads webhook completion');
$_SESSION['diditAgeVerification'] = [];
$_SESSION['diditAgeInitiated'] = [];
check(Provider::handle('status')['status'] === 'verified', 'another browser reads the same completed account approval');
$secrets = (object) ['key' => (object) ['type' => 'encrypted', 'value' => 'synthetic-not-a-real-key']];
$encoded = \Plugin::encryptIfNeed(json_encode($secrets));
check(!str_contains($encoded, 'synthetic-not-a-real-key'), 'admin save encrypts secrets');
check($secrets->key->value === 'synthetic-not-a-real-key', 'encryption does not mutate caller settings');
check(\Plugin::decryptIfNeed(json_decode($encoded))->key->value === 'synthetic-not-a-real-key', 'encrypted settings round trip');
User::$id++;
Provider::$failCreate = true;
try { Provider::handle('start'); check(false, 'creation timeout reported'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Synthetic creation timeout', 'expected creation timeout'); }
$vendor = Provider::$lastCreate['vendor_data'];
check(saved()['status'] === 'creating' && saved()['vendor_data'] === $vendor, 'retry identity survives a creation timeout');
Provider::$failCreate = false;
check(Provider::handle('start')['status'] === 'pending', 'timed-out creation can be retried');
check(Provider::$lastCreate['vendor_data'] === $vendor, 'retry preserves the idempotency identity');

$auditSchema = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', file_get_contents(dirname(__DIR__) . '/plugin/CustomizeAdvanced/install/updateV1.2.sql'));
check(sqlDAL::writeSql($auditSchema), 'audit migration creates the temporary table');
$receiptBeforeInstall = saved();
foreach ($installTables as $index => $table) {
    $res = sqlDAL::readSql('SHOW CREATE TABLE `' . $table . '`', '', [], true);
    $upgradedSchema = sqlDAL::fetchAssoc($res)['Create Table'];
    sqlDAL::close($res);
    check($upgradedSchema === $freshSchemas[$table], 'fresh and upgraded schemas have identical columns and indexes');
    $sql = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE IF NOT EXISTS', $installStatements[$index]);
    check(sqlDAL::writeSql($sql), 'installer safely accepts an upgraded table');
}
check(saved() === $receiptBeforeInstall, 'installer preserves existing verification data');
check(sqlDAL::writeSql('CREATE TEMPORARY TABLE users (id INT PRIMARY KEY, user VARCHAR(100), name VARCHAR(100))'), 'temporary account table shadows installation users');
check(sqlDAL::writeSql('INSERT INTO users (id, user, name) VALUES (?, ?, ?)', 'iss', [User::$id, 'age_test', 'Age verification test']), 'temporary test account');
try { Provider::adminAction(User::$id, 'approve', 'Test'); check(false, 'non-admin must be refused'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Administrator access required', 'non-admin cannot change account age state'); }
User::$admin = true;
Provider::adminAction(User::$id, 'block', 'Synthetic administrator block');
check(Provider::getStatus() === 'denied' && Provider::handle('start')['status'] === 'denied', 'manual block cannot be replaced by a viewer start');
check(Provider::adminInfo(User::$id)['history'][0]['action'] === 'block', 'admin action has a durable audit record');
Provider::adminAction(User::$id, 'approve', 'Synthetic administrator approval');
$_SESSION['diditAgeVerification'] = [];
$_SESSION['diditAgeInitiated'] = [];
check(Provider::getStatus() === 'verified' && Provider::handle('status')['status'] === 'verified', 'manual approval is an account override even with session-only duration');
check(json_decode(saved()['receipt'], true)['provider'] === 'administrator', 'manual approval does not claim Didit document evidence');
Provider::adminAction(User::$id, 'require_new', 'Synthetic recheck');
check(Provider::getStatus() === 'required', 'administrator can revoke approval');
check(Provider::handle('start')['status'] === 'pending', 'administrator recheck allows immediate fresh creation');
$previous = saved()['session_id'];
Provider::adminAction(User::$id, 'require_new', 'Replace the current test session');
check(Provider::handle('start')['status'] === 'pending' && saved()['session_id'] !== $previous, 'recheck replaces an unfinished session');
Provider::$failDelete = true;
try { Provider::adminAction(User::$id, 'approve', 'Deletion failure test'); check(false, 'failed purge refuses manual change'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Synthetic deletion failure', 'expected failed purge'); }
check(saved()['status'] === 'pending', 'failed purge does not grant a manual approval');
Provider::$failDelete = false;
sqlDAL::$failAudit = true;
try { Provider::adminAction(User::$id, 'approve', 'Audit failure test'); check(false, 'failed audit refuses manual change'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Could not save Didit verification', 'expected audit failure'); }
check(saved()['status'] === 'pending', 'receipt change rolls back when audit insert fails');
sqlDAL::$failAudit = false;
try { Provider::adminAction(User::$id, 'approve', ''); check(false, 'empty reason refused'); }
catch (\InvalidArgumentException $e) { check(saved()['status'] === 'pending', 'invalid reason has no state side effect'); }
User::$admin = false;
$active = AVideoPlugin::$sandbox;
User::$admin = true;
$savedSecrets = [];
$saveSecret = function ($secret, $config) use (&$savedSecrets) { $savedSecrets[] = [$secret, $config['sandbox']]; return true; };
$setup = Provider::configureWebhook(true, $saveSecret);
check(!$setup['error'] && count($savedSecrets) === 1 && $savedSecrets[0][1], 'automatic Sandbox setup returns and saves its signing secret');
check(Provider::$webhookConfig['subscribed_events'] === ['status.updated'], 'automatic setup subscribes only to required status events');
check(AVideoPlugin::$sandbox === $active, 'webhook setup does not switch the active verification environment');
$url = Provider::webhookURL(Provider::getConfig(true));
Provider::$destinations = [['uuid'=>'bbbbbbbb-2222-4333-8444-555555555555', 'url'=>$url, 'environment'=>'sandbox',
    'enabled'=>true, 'webhook_version'=>'v3', 'subscribed_events'=>['status.updated'], 'secret_shared_key'=>'••••masked']];
$calls = count(Provider::$calls);
$setup = Provider::configureWebhook(true, $saveSecret);
check(!$setup['error'] && count($savedSecrets) === 1 && count(Provider::$calls) === $calls + 1, 'existing masked secret never replaces saved credentials or creates duplicates');
Provider::$destinations[0]['environment'] = 'live';
try { Provider::configureWebhook(true, $saveSecret); check(false, 'wrong destination environment refused'); }
catch (\RuntimeException $e) { check(count($savedSecrets) === 1 && $e instanceof \UnexpectedValueException, 'wrong environment cannot change saved secrets and is shown to the administrator'); }
AVideoPlugin::$keyModeMismatch = true;
$calls = count(Provider::$calls);
try { Provider::configureWebhook(true, $saveSecret); check(false, 'wrong key environment refused'); }
catch (\InvalidArgumentException $e) { check(count(Provider::$calls) === $calls, 'wrong key environment refused before any remote work'); }
AVideoPlugin::$keyModeMismatch = false;
Provider::$destinations = [];
try { Provider::configureWebhook(true, function () { return false; }); check(false, 'failed secret save reported'); }
catch (\RuntimeException $e) { check(str_contains($e->getMessage(), 'settings changed') && $e instanceof \UnexpectedValueException, 'concurrent settings change is not reported as success and is shown to the administrator'); }
User::$admin = false;
try { Provider::configureWebhook(true, $saveSecret); check(false, 'non-admin setup refused'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Administrator access required', 'ordinary viewers cannot configure webhooks'); }
User::$admin = true;
AVideoPlugin::$liveWebhookURL = 'https://production.example/plugin/CustomizeAdvanced/diditWebhook.php';
$setup = Provider::configureWebhook(false, $saveSecret);
check(!$setup['error'] && Provider::$webhookConfig['enabled'] === false, 'offsite Live webhook stays disabled until deployment');
check(Provider::$webhookConfig['url'] === AVideoPlugin::$liveWebhookURL && end($savedSecrets)[1] === false, 'Live setup uses only the Live URL and signing-secret slot');
check(AVideoPlugin::$sandbox === $active && str_starts_with(Provider::getConfig()['key'], 'sk_test_'), 'preparing Live leaves the saved Sandbox key active');
AVideoPlugin::$secret = str_repeat('saved-secret', 4);
Provider::$destinations = [['uuid'=>'bbbbbbbb-2222-4333-8444-555555555555', 'url'=>AVideoPlugin::$liveWebhookURL, 'environment'=>'live',
    'enabled'=>false, 'webhook_version'=>'v3', 'subscribed_events'=>['status.updated'], 'secret_shared_key'=>'masked']];
$setup = Provider::configureWebhook(false, $saveSecret);
check(str_contains($setup['msg'], 'disabled') && !str_contains($setup['msg'], 'Confirm a test delivery'), 'masked-secret reconnect clearly reports the offsite disabled state');

// An administrator change deletes the unfinished provider session before its database transaction. If that
// transaction fails, the row still tracks a session Didit no longer has; the account must not stay stuck on errors.
User::$id++;
check(sqlDAL::writeSql('INSERT INTO users (id, user, name) VALUES (?, ?, ?)', 'iss', [User::$id, 'age_test_missing', 'Age verification missing session']), 'temporary account for a missing provider session');
check(Provider::handle('start')['status'] === 'pending', 'unfinished check before the interrupted change');
sqlDAL::$failAudit = true;
try { Provider::adminAction(User::$id, 'block', 'Interrupted change after remote deletion'); check(false, 'failed audit refuses manual change'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Could not save Didit verification', 'expected audit failure after remote deletion'); }
sqlDAL::$failAudit = false;
check(saved()['status'] === 'pending', 'interrupted change leaves the deleted session tracked');
Provider::$missing = true;
try { $response = Provider::handle('status'); }
catch (\RuntimeException $e) { $response = ['status' => 'error: ' . $e->getMessage()]; }
check($response['status'] === 'required' && saved()['status'] === 'required', 'a session Didit no longer has ends in a locked new-check state, not a permanent error');
check(json_decode(saved()['receipt'], true)['outcome'] === 'required' && saved()['vendor_data'] === '', 'missing session keeps only the minimal receipt');
check(Provider::getStatus() === 'required', 'a missing provider session never unlocks');
Provider::$missing = false;
$calls = count(Provider::$calls);
$response = Provider::handle('start');
check($response['status'] === 'required' && count(Provider::$calls) === $calls, 'restart cooldown remains locked without another provider request');
check(str_contains($response['msg'], 'Please wait') && ($response['retryAfter'] ?? 0) > 0 && $response['retryAfter'] <= 61, 'restart cooldown explains when the viewer can try again');
check(sqlDAL::writeSql('UPDATE `CustomizeAdvanced_age_verifications` SET modified = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 SECOND) WHERE users_id = ? AND policy_hash = ?', 'is', [User::$id, Provider::policyHash(Provider::getConfig())]), 'advance only the temporary receipt past the restart cooldown');
check(Provider::handle('start')['status'] === 'pending', 'a missing-session receipt can restart after the cooldown');
User::$admin = false;

// Credential reveal is read-only and uses an explicit environment/field allowlist.
$calls = count(Provider::$calls);
$beforeReveal = saved();
try { Provider::revealSecret('ageVerificationDiditAPIKey'); check(false, 'viewer reveal refused'); }
catch (\RuntimeException $e) { check($e->getMessage() === 'Administrator access required', 'ordinary viewer cannot reveal any credential'); }
User::$admin = true;
check(Provider::revealSecret('ageVerificationDiditAPIKey') === 'sk_test_synthetic-key', 'administrator reveals the Sandbox key');
check(Provider::revealSecret('ageVerificationDiditLiveAPIKey') === 'sk_live_synthetic-key', 'administrator reveals the independent Live slot without using Live');
check(Provider::revealSecret('ageVerificationDiditWebhookSecret') === AVideoPlugin::$secret, 'Sandbox signing secret can be revealed');
check(Provider::revealSecret('ageVerificationDiditLiveWebhookSecret') === AVideoPlugin::$secret, 'Live signing secret can be revealed');
$encrypted = AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced');
foreach (['ageVerificationDiditAPIKey', 'ageVerificationDiditLiveAPIKey', 'ageVerificationDiditWebhookSecret', 'ageVerificationDiditLiveWebhookSecret'] as $field) {
    $encrypted->$field = (object) ['type' => 'encrypted', 'value' => $encrypted->$field];
}
AVideoPlugin::$encryptedObject = \Plugin::encryptIfNeed($encrypted);
$encryptedSnapshot = json_encode(AVideoPlugin::$encryptedObject);
check(Provider::revealSecret('ageVerificationDiditAPIKey') === 'sk_test_synthetic-key', 'saved encrypted Sandbox key is decrypted only for the reveal');
check(Provider::revealSecret('ageVerificationDiditLiveAPIKey') === 'sk_live_synthetic-key', 'saved encrypted Live key is decrypted independently');
check(Provider::revealSecret('ageVerificationDiditWebhookSecret') === AVideoPlugin::$secret, 'saved encrypted Sandbox signing secret is decrypted');
check(Provider::revealSecret('ageVerificationDiditLiveWebhookSecret') === AVideoPlugin::$secret, 'saved encrypted Live signing secret is decrypted');
check(json_encode(AVideoPlugin::$encryptedObject) === $encryptedSnapshot, 'revealing does not replace cached ciphertext with plaintext');
require_once dirname(__DIR__) . '/admin/functions.php';
// Simulate a masked field copied from a different installation, without ever using real keys.
$originalSalt = $global['saltV2'];
try {
    $global['saltV2'] = bin2hex(random_bytes(32));
    $foreign = \Plugin::encryptIfNeed((object) ['key' => (object) ['type' => 'encrypted', 'value' => 'sk_test_synthetic-key']])->key;
} finally {
    $global['saltV2'] = $originalSalt;
}
$validators = getAdminPluginFieldValidators()['CustomizeAdvanced'];
foreach (['ageVerificationDiditAPIKey', 'ageVerificationDiditLiveAPIKey', 'ageVerificationDiditWebhookSecret', 'ageVerificationDiditLiveWebhookSecret'] as $field) {
    $local = $encrypted->$field;
    $error = '';
    check(isset($validators[$field]) && $validators[$field]($local, $error), 'plugin editor accepts this site\'s encrypted credential');
    check(!$validators[$field]($foreign, $error) && !str_contains($error, $foreign->value), 'plugin editor rejects foreign ciphertext without echoing it');
    foreach ([$local->value, Provider::revealSecret($field), ''] as $value) {
        $saved = applyAdminPluginValues($encrypted, [$field => $value], [$field], 'CustomizeAdvanced');
        check($saved->$field->value === $value, 'settings accept unchanged, revealed and cleared credentials');
    }
    try {
        applyAdminPluginValues($encrypted, [$field => $foreign->value], [$field], 'CustomizeAdvanced');
        check(false, 'settings must reject foreign ciphertext');
    } catch (\AdminPluginSettingsValidationException $e) {
        check(!str_contains($e->getMessage(), $foreign->value), 'no foreign credential in validation error');
    }
}
$encrypted->ageVerificationDiditAPIKey = clone $foreign;
AVideoPlugin::$encryptedObject = \Plugin::encryptIfNeed($encrypted);
check(Provider::getConfig()['key'] === $foreign->value, 'one local decryption leaves the foreign ciphertext');
check(!$validators['ageVerificationDiditAPIKey']($encrypted->ageVerificationDiditAPIKey, $error), 'nested ciphertext cannot be saved again');
$result = Provider::handle('start');
check($result['error'] && $result['status'] === 'required' && count(Provider::$calls) === $calls, 'a previously double-encrypted key never reaches the provider');
AVideoPlugin::$encryptedObject = null;
foreach (['ageVerificationDiditWorkflow', 'unrelatedPassword', [], null] as $invalid) {
    try { Provider::revealSecret($invalid); check(false, 'invalid credential field refused'); }
    catch (\InvalidArgumentException $e) { check($e->getMessage() === 'Invalid credential field', 'only the four allowed credential fields can be revealed'); }
}
check(count(Provider::$calls) === $calls && saved() === $beforeReveal && AVideoPlugin::$sandbox === $active, 'reveal never calls the provider, changes receipts or switches the active environment');
User::$admin = false;

// Retry policy: a document problem can be retried after the cooldown, at most MAX_ATTEMPTS checks per window;
// only an age result locks the account until its lock ends; an administrator recheck resets the counter.
function advance($sql)
{
    check(sqlDAL::writeSql('UPDATE `CustomizeAdvanced_age_verifications` SET ' . $sql . ' WHERE users_id = ? AND policy_hash = ?', 'is', [User::$id, Provider::policyHash(Provider::getConfig())]), 'advance only the temporary receipt');
}
function creates()
{
    return count(array_filter(Provider::$calls, function ($call) { return $call[0] === 'POST' && $call[1] === 'session/'; }));
}
User::$id++;
check(sqlDAL::writeSql('INSERT INTO users (id, user, name) VALUES (?, ?, ?)', 'iss', [User::$id, 'age_test_retry', 'Age verification retry']), 'temporary account for the retry policy');
Provider::$decision = 'Declined';
Provider::$warnings = [['risk' => 'DOCUMENT_EXPIRED']];
for ($attempt = 1; $attempt <= Provider::MAX_ATTEMPTS; $attempt++) {
    check(Provider::handle('start')['status'] === 'pending', 'check ' . $attempt . ' starts');
    $response = Provider::handle('status');
    check($response['status'] === 'required' && saved()['status'] === 'failed', 'a document problem is retryable, not an age refusal');
    check(json_decode(saved()['receipt'], true)['attempts'] === $attempt && saved()['vendor_data'] === '', 'the minimal receipt counts checks');
    check(Provider::getStatus() === 'required', 'a failed document check never unlocks');
    if ($attempt === 1) {
        $calls = creates();
        $response = Provider::handle('start');
        check(creates() === $calls && ($response['retryAfter'] ?? 0) > 0 && str_contains($response['msg'], 'Please wait'), 'a retry waits for the cooldown');
    }
    advance('modified = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 SECOND)');
}
$calls = creates();
$response = Provider::handle('start');
check($response['status'] === 'required' && creates() === $calls, 'the check limit creates no further paid session');
check(($response['retryAfter'] ?? 0) > 80000 && str_contains($response['msg'], 'limit of'), 'the limit explains when checks are possible again');
advance("receipt = JSON_SET(receipt, '$.attempts_since', UNIX_TIMESTAMP() - 90000)");
check(Provider::handle('start')['status'] === 'pending' && json_decode(saved()['receipt'], true)['attempts'] === 1, 'a new window allows checks again');
Provider::$warnings = [['risk' => 'MINIMUM_AGE_NOT_MET']];
$response = Provider::handle('status');
check($response['status'] === 'denied' && saved()['status'] === 'denied' && saved()['expires'] !== null, 'an age result refuses the account until its lock ends');
check(str_contains($response['msg'], 'administrator') && ($response['retryAfter'] ?? 0) > 86000, 'the refusal says when a new check is possible and who can help');
$calls = creates();
check(Provider::handle('start')['status'] === 'denied' && creates() === $calls, 'an age refusal cannot be retried before its lock ends');
advance('expires = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND)');
Provider::$decision = 'Approved';
Provider::$warnings = [];
check(Provider::handle('start')['status'] === 'pending' && Provider::handle('status')['status'] === 'verified', 'after the lock, a viewer who has had a birthday can be verified');
check(saved()['expires'] === null, 'that approval is permanent');
Provider::$decision = 'Declined';
Provider::$warnings = [['risk' => 'DOCUMENT_EXPIRED']];
User::$id++;
check(sqlDAL::writeSql('INSERT INTO users (id, user, name) VALUES (?, ?, ?)', 'iss', [User::$id, 'age_test_reset', 'Age verification reset']), 'temporary account for the administrator reset');
for ($attempt = 1; $attempt <= Provider::MAX_ATTEMPTS; $attempt++) {
    Provider::handle('start');
    Provider::handle('status');
    advance('modified = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 SECOND)');
}
check(isset(Provider::handle('start')['retryAfter']), 'the account reached the limit');
User::$admin = true;
Provider::adminAction(User::$id, 'require_new', 'Synthetic limit reset');
User::$admin = false;
check(Provider::handle('start')['status'] === 'pending', 'an administrator recheck resets the limit');
Provider::$decision = 'Approved';
Provider::$warnings = [];

echo 'OK: ' . $diditRegressionChecks . " Didit state/SQL checks; temporary table only; provider simulated.\n";
