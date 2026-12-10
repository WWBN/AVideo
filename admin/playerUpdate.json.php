<?php
header('Content-Type: application/json');
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isAdmin()) {
    die('{"error":"' . __("Permission denied") . '"}');
}

if (!isGlobalTokenValid()) {
    die('{"error":"' . __("Invalid Token") . '"}');
}

$pluginName = 'PlayerSkins';

require_once dirname(__DIR__) . '/objects/dangerousConfigurations.php';
if (isAdvancedConfigurationsDisabled()) {
    $pluginDB = Plugin::getPluginByName($pluginName);
    if (!empty($pluginDB) && !isPluginRowForCode($pluginName, $pluginDB)) {
        forbiddenPage('The plugin row does not belong to PlayerSkins', true);
    }
}

$pluginDO = AVideoPlugin::getObjectData($pluginName);
$pluginDB = Plugin::getOrCreatePluginByName($pluginName, 'active');

$pluginDO->skin = $_POST['skin'];

$p = new Plugin($pluginDB['id']);
$p->setObject_data(json_encode($pluginDO));

$obj = new stdClass();
$obj->save = $p->save();

echo(json_encode($obj));
