<?php

/**
 * Streams of the Live panel's "Individual Stream Titles" list (live now, with a saved title, next one),
 * so the list follows streams that start or stop while the panel is open. Read-only; owner or admin.
 */
require_once '../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmition.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveStreamTitle.php';
header('Content-Type: application/json');

if (!AVideoPlugin::isEnabledByName('Live')) {
    forbiddenPage('Live plugin is disabled');
}
if (!User::canStream()) {
    forbiddenPage('Permission denied');
}

if (!User::isLogged() || empty(AVideoPlugin::getDataObject('Live')->allowMultipleLivesPerUser)) {
    forbiddenPage('Permission denied');
}

$users_id = User::getId();
if (User::isAdmin() && !empty($_GET['users_id'])) {
    $users_id = intval($_GET['users_id']);
}

$response = ['error' => true, 'msg' => '', 'streams' => []];
try {
    $transmition = LiveTransmition::getSettingsByUser($users_id);
    if (!empty($transmition['key'])) {
        $nextIndex = LiveStreamTitle::normalizeIndex($_GET['next_index'] ?? '');
        $response['streams'] = LiveStreamTitle::getPanelStreams($users_id, $transmition['key'], $nextIndex);
        $response['defaultTitle'] = html_entity_decode((string) $transmition['title'], ENT_QUOTES, 'UTF-8');
    }
    $response['error'] = false;
} catch (\Throwable $th) {
    _error_log('streamTitles.json: ' . $th->getMessage(), AVideoLog::$ERROR);
    $response['msg'] = 'An error occurred';
}
echo json_encode($response);
