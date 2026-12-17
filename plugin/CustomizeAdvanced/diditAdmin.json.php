<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../videos/configuration.php';
if (!User::isAdmin()) {
    forbiddenPage(__('Permission denied'), true);
}
forbidIfNotPost();
forbidIfInvalidToken();
require_once __DIR__ . '/AgeVerificationDidit.php';
$plugin = AVideoPlugin::loadPluginIfEnabled('CustomizeAdvanced');
if (!$plugin) {
    forbiddenPage(__('CustomizeAdvanced must be enabled'), true);
}
$action = $_POST['action'] ?? '';
if (!is_string($action) || !in_array($action, ['search', 'info', 'require_new', 'approve', 'block', 'configure_webhook', 'reveal_secret'], true)) {
    http_response_code(400);
    echo json_encode(['error' => true, 'msg' => __('Invalid action')]);
    exit;
}
if (in_array($action, ['configure_webhook', 'reveal_secret'], true) && !$plugin->canEditPlugin()) {
    forbiddenPage(__('Advanced configuration changes are disabled'), true);
}
$response = ['error' => true, 'msg' => __('The operation could not be completed. Check the plugin update and Didit key permissions, then try again.')];
try {
    if ($action === 'reveal_secret') {
        $field = $_POST['field'] ?? '';
        $response = ['error' => false, 'field' => $field, 'value' => AgeVerificationDidit::revealSecret($field)];
    } elseif ($action === 'search') {
        $term = $_POST['term'] ?? '';
        if (!is_string($term) || mb_strlen($term) > 100) {
            throw new InvalidArgumentException('Invalid account search');
        }
        $term = '%' . trim($term) . '%';
        $res = sqlDAL::readSql('SELECT id, user, name FROM users WHERE user LIKE ? OR name LIKE ? ORDER BY user LIMIT 15', 'ss', [$term, $term], true);
        if (!$res) {
            throw new RuntimeException('Account search unavailable');
        }
        $response = ['error' => false, 'users' => []];
        while ($row = sqlDAL::fetchAssoc($res)) {
            $response['users'][] = ['id' => intval($row['id']), 'label' => $row['name'] . ' (@' . $row['user'] . ') #' . $row['id']];
        }
        sqlDAL::close($res);
    } elseif ($action === 'configure_webhook') {
        $environment = $_POST['environment'] ?? '';
        if (!is_string($environment) || !in_array($environment, ['sandbox', 'live'], true)) {
            throw new InvalidArgumentException('Choose Sandbox or Live');
        }
        // Refresh before the provider call, then compare-and-save so concurrent edits are preserved.
        unset($GLOBALS['getPluginByUUID'][$plugin->getUUID()]);
        $row = Plugin::getPluginByUUID($plugin->getUUID(), true);
        unset($GLOBALS['pluginGetDataObject']['CustomizeAdvanced']);
        unset(PluginAbstract::$dataObject[$plugin->getUUID()]);
        AgeVerification::resetCache();
        $response = AgeVerificationDidit::configureWebhook($environment === 'sandbox', function ($secret, $config) use ($plugin, $row) {
            $stored = json_decode(stripslashes($row['object_data'] ?? ''));
            if (!is_object($stored)) {
                $stored = json_decode($row['object_data'] ?? '');
            }
            if (!is_object($stored)) {
                return false;
            }
            $field = $config['sandbox'] ? 'ageVerificationDiditWebhookSecret' : 'ageVerificationDiditLiveWebhookSecret';
            $stored->$field = (object) ['type' => 'encrypted', 'value' => $secret];
            $encoded = addcslashes(Plugin::encryptIfNeed(json_encode($stored, JSON_THROW_ON_ERROR)), '\\');
            if (!sqlDAL::writeSql('UPDATE ' . Plugin::getTableName() . " SET object_data = ? WHERE id = ? AND SHA2(COALESCE(object_data, ''), 256) = ?", 'sis', [$encoded, intval($row['id']), hash('sha256', $row['object_data'] ?? '')])) {
                return false;
            }
            $res = sqlDAL::readSql('SELECT object_data FROM ' . Plugin::getTableName() . ' WHERE id = ?', 'i', [intval($row['id'])], true);
            $saved = $res ? sqlDAL::fetchAssoc($res) : [];
            if ($res) {
                sqlDAL::close($res);
            }
            if (!isset($saved['object_data']) || !hash_equals($encoded, $saved['object_data'])) {
                return false;
            }
            Plugin::deletePluginCache($plugin->getUUID());
            unset($GLOBALS['getPluginByUUID'][$plugin->getUUID()], $GLOBALS['pluginGetDataObject']['CustomizeAdvanced']);
            unset(PluginAbstract::$dataObject[$plugin->getUUID()]);
            return true;
        });
        if (empty($response['error'])) {
            $_SESSION['diditWebhookNotice'] = $response['msg'] ?? '';
        }
    } else {
        $users_id = $_POST['users_id'] ?? '';
        if (!is_scalar($users_id) || !ctype_digit((string) $users_id) || intval($users_id) < 1) {
            throw new InvalidArgumentException('Select an existing account');
        }
        $result = $action === 'info' ? AgeVerificationDidit::adminInfo(intval($users_id))
            : AgeVerificationDidit::adminAction(intval($users_id), $action, $_POST['reason'] ?? '');
        $response = ['error' => false, 'msg' => __('Account verification updated'), 'account' => $result];
    }
} catch (InvalidArgumentException $th) {
    http_response_code(400);
    $response['msg'] = __($th->getMessage());
} catch (UnexpectedValueException $th) {
    // A Didit destination state the administrator must resolve; the fixed message carries no credential.
    http_response_code(409);
    $response['msg'] = __($th->getMessage());
} catch (Throwable $th) {
    http_response_code(503);
    _error_log('Didit administration failed: ' . get_class($th), AVideoLog::$ERROR);
}
echo json_encode($response);
