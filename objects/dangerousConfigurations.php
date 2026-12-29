<?php

/**
 * Plugin settings whose value reaches a shell command, a server-side file path or a server-side
 * network request. On sites with $global['disableAdvancedConfigurations'] (an admin account open
 * on purpose, e.g. a demo) the web UI cannot change them: a submitted value is dropped and the
 * stored value is kept (admin/save.json.php, objects/pluginAddDataObject.json.php), and the
 * fields are not shown in the admin settings forms (createTable()).
 *
 * The stored value is still used, so a site whose live server, storage or standalone FFmpeg
 * differs from the plugin default keeps working. Settings that are only FFmpeg options
 * (CustomizeAdvanced/Rebroadcaster ffmpegParameters) are also replaced by their default at the
 * point of use while the flag is on. List a setting here by plugin name and property name.
 */
function getDangerousPluginSettings()
{
    return [
        'API' => ['standAloneFFMPEG'],
        'AWS_S3' => ['endpoint'],
        'Backup' => ['directory', 'ftpServer', 'backupAllSufix', 'authKey'],
        'Cache' => ['cacheDir'],
        'CDN' => ['storage_hostname'],
        'CloneSite' => ['cloneSiteURL', 'cloneSiteSSHIP', 'cloneSiteSSHUser', 'cloneSiteSSHPort'],
        'CustomizeAdvanced' => ['ffmpegParameters', 'encoderNetwork', 'ageVerificationDiditLiveWebhookURL'],
        'DiscordNotify' => ['webhook_url'],
        'FTP_Storage' => ['hostname', 'path', 'endpoint'],
        'Live' => ['server', 'playerServer', 'stats', 'controlURL', 'controlServer', 'restreamerURL', 'restreamStandAloneFFMPEG', 'hls_path'],
        'LoginLDAP' => ['server'],
        'LoginWordPress' => ['customWordPressSite'],
        'Notifications' => ['notifyVideoUploadWebhook'],
        'Rebroadcaster' => ['ffmpegParameters'],
        'SecureVideosDirectory' => ['videosAbsolutePath'],
        'SendRecordedToEncoder' => ['webSiteRootURL'],
        'SlackNotify' => ['webhook_url'],
        'User_Controll' => ['hls_path'],
        'YPTSocket' => ['host', 'port', 'server_crt_file', 'server_key_file'],
        'YPTWallet' => ['NanoRPCURL'],
    ];
}

function isAdvancedConfigurationsDisabled()
{
    global $global;
    return !empty($global['disableAdvancedConfigurations']);
}

// Plugin names are matched without case, like the database lookup that loads the plugin.
function getDangerousConfigKeys($pluginName)
{
    foreach (getDangerousPluginSettings() as $name => $keys) {
        if (strcasecmp($name, (string) $pluginName) === 0) {
            return $keys;
        }
    }
    return [];
}

function isDangerousConfigKey($pluginName, $key)
{
    return in_array((string) $key, getDangerousConfigKeys($pluginName), true);
}

/**
 * UUID of the plugin whose code is plugin/<name>/<name>.php, or '' when it is not there. The plugin
 * reads its settings from the database row with this UUID (AVideoPlugin::getObjectData()), whatever
 * that row's name column says.
 */
function getPluginUUIDFromCode($pluginName)
{
    static $uuids = [];
    $pluginName = (string) $pluginName;
    if (!array_key_exists($pluginName, $uuids)) {
        $uuids[$pluginName] = '';
        if (class_exists('AVideoPlugin') && method_exists('AVideoPlugin', 'loadPlugin')) {
            $p = AVideoPlugin::loadPlugin($pluginName);
            if (is_object($p) && method_exists($p, 'getUUID')) {
                $uuids[$pluginName] = (string) $p->getUUID();
            }
        }
    }
    return $uuids[$pluginName];
}

function isPluginRowForCode($pluginName, $row)
{
    $uuid = getPluginUUIDFromCode($pluginName);
    if ($uuid === '' || empty($row['id'])) {
        return false;
    }
    // Honor the installed UUID collation, including case and padding. Do not use
    // getPluginByUUID(): its auto-install path can delete the name-selected row.
    $res = sqlDAL::readSql('SELECT id FROM ' . Plugin::getTableName() . ' WHERE uuid = ? LIMIT 1', 's', [$uuid]);
    $runtimeRow = sqlDAL::fetchAssoc($res);
    sqlDAL::close($res);
    return !empty($runtimeRow['id']) && (int) $runtimeRow['id'] === (int) $row['id'];
}

/**
 * Dangerous settings of a plugin database row. The row name can be changed by an admin
 * (objects/pluginSwitch.json.php), so the row UUID also selects the list (GHSA-9r87-63qx-hmv2).
 * $uuidOf (name => UUID) defaults to getPluginUUIDFromCode().
 */
function getDangerousConfigKeysForPlugin($pluginName, $uuid = '', $uuidOf = null)
{
    $keys = getDangerousConfigKeys($pluginName);
    $uuid = rtrim((string) $uuid, ' ');
    if ($uuid !== '') {
        $uuidOf = is_callable($uuidOf) ? $uuidOf : 'getPluginUUIDFromCode';
        foreach (getDangerousPluginSettings() as $name => $list) {
            if (strcasecmp(rtrim((string) call_user_func($uuidOf, $name), ' '), $uuid) === 0) {
                $keys = array_merge($keys, $list);
            }
        }
    }
    return array_values(array_unique($keys));
}

/**
 * Returns $submitted with every dangerous setting of $pluginName put back to its value in $stored
 * (or removed, when $stored does not have it, so the plugin default applies). Does nothing unless
 * disableAdvancedConfigurations is on. $changedKeys receives the settings whose submitted value
 * was dropped. $uuid is the plugin row's UUID (see getDangerousConfigKeysForPlugin()).
 */
function keepStoredDangerousPluginSettings($pluginName, $submitted, $stored, &$changedKeys = [], $uuid = '', $uuidOf = null)
{
    $changedKeys = [];
    if (!isAdvancedConfigurationsDisabled() || !is_object($submitted)) {
        return $submitted;
    }
    $result = clone $submitted;
    foreach (getDangerousConfigKeysForPlugin($pluginName, $uuid, $uuidOf) as $key) {
        $hasStored = is_object($stored) && property_exists($stored, $key);
        if (!property_exists($result, $key) && !$hasStored) {
            continue;
        }
        if (property_exists($result, $key) && (!$hasStored || json_encode($result->$key) !== json_encode($stored->$key))) {
            $changedKeys[] = $key;
        }
        if ($hasStored) {
            $result->$key = $stored->$key;
        } else {
            unset($result->$key);
        }
    }
    return $result;
}
