<?php
// Tells this browser whether its own session is still the device allowed by singleDeviceLogin. It never signs in or out;
// without a session it only drops the remember-me cookie of a device that was already replaced.
// onUserSocketConnect.js asks when another connection of the same user appears, and signs out only on isAllowedDevice false.
// Bootstrap must not turn a background check into a fresh login and write a new history row.
$_REQUEST['do_not_login'] = 1;
$_REQUEST['video_id_hash'] = '';
$justTryToRecreateLoginFromCookie = true;
require_once '../../videos/configuration.php';
header('Content-Type: application/json');

if (!User::isLogged()) {
    // The page reloads after this answer, and the remember-me cookie would sign a replaced device in again.
    if (!empty(AVideoPlugin::loadPluginIfEnabled('LoginControl')) && LoginControl::isRememberedLoginReplaced()) {
        User::unsetUserCookie();
    }
    forbiddenPage('Login required');
}

$obj = new stdClass();
$obj->error = false;
$obj->msg = '';
$obj->isAllowedDevice = true;

if (!empty(AVideoPlugin::loadPluginIfEnabled('LoginControl'))) {
    $obj->isAllowedDevice = !LoginControl::isSingleDeviceLoginEnforced() || LoginControl::isLoggedFromSameDevice();
    if (!$obj->isAllowedDevice) {
        // The page shows it as plain text
        $msg = str_replace('<br>', ': ', LoginControl::getSingleDeviceLogoutMessage(User::getId()));
        $obj->msg = html_entity_decode(strip_tags($msg), ENT_QUOTES, 'UTF-8');
    }
}

die(json_encode($obj));
