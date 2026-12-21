<?php

/**
 * Saves the title of one of the user's simultaneous streams (Live panel, "Individual Stream Titles").
 * An empty title removes it, so the stream uses the default title again. It never touches the stream
 * key or a running stream.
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
forbidIfNotPost();
forbidIfInvalidToken();

$users_id = User::getId();
// same rule as saveLive.php: only an admin may change the streams of another user
if (User::isAdmin() && !empty($_POST['users_id'])) {
    $users_id = intval($_POST['users_id']);
}

$response = ['error' => true, 'msg' => ''];

try {
    $live_index = LiveStreamTitle::normalizeIndex($_POST['live_index'] ?? '');
    if ($live_index === '' || $live_index !== ($_POST['live_index'] ?? '') || !is_string($_POST['title'] ?? null)) {
        throw new InvalidArgumentException(__('This stream uses the default title'));
    }
    $transmition = LiveTransmition::getSettingsByUser($users_id, true);
    if (empty($transmition['key'])) {
        throw new InvalidArgumentException(__('Stream not found'));
    }
    $streamKey = Live::cleanUpKey($transmition['key']) . '-' . $live_index;
    if (LiveStreamTitle::getCustomizableIndexFromKey($streamKey) === '') {
        throw new InvalidArgumentException(__('The title of this stream comes from its schedule, playlist or rebroadcast'));
    }
    if (!LiveStreamTitle::isTableInstalled()) {
        _error_log('saveStreamTitle: table ' . LiveStreamTitle::TABLE . ' is missing, update the Live plugin', AVideoLog::$ERROR);
        throw new Exception('table missing');
    }

    $title = LiveStreamTitle::normalizeTitle($_POST['title'] ?? '');
    $usesDefault = $title === '';
    if ($usesDefault) {
        $owner = LiveTransmition::keyExists($transmition['key'], false);
        if ((int) ($owner['users_id'] ?? 0) === (int) $users_id) {
            $transmition['channelName'] = $owner['channelName'] ?? '';
        }
    }
    $titleHTML = $usesDefault ? Live::getBroadcastTitleHTML($streamKey, $transmition) : htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    if (!mysqlBeginTransaction()) {
        throw new Exception('Could not start title update');
    }
    try {
        if (!LiveStreamTitle::setTitle($users_id, $live_index, $title)) {
            throw new Exception('setTitle failed');
        }
        $updated = LiveStreamTitle::updateActiveHistoryTitle($users_id, $transmition['key'], $live_index, $titleHTML);
        if (!mysqlCommit()) {
            throw new Exception('Could not commit title update');
        }
    } catch (\Throwable $error) {
        mysqlRollback();
        throw $error;
    }
    if ($updated > 0) {
        // the stream is live: rebuild the cached live lists so the new title shows up. Not with
        // $clearFirstPage: clearCache() runs Live::checkAllFromStats(), which can mark streams that
        // are still starting (not ready in the stats yet) as finished.
        deleteStatsNotifications();
    }

    $response['error'] = false;
    $response['msg'] = $usesDefault ? __('This stream now uses the default title') : __('Stream title saved');
    $response['live_index'] = $live_index;
    $response['title'] = $title;
    $response['usesDefault'] = $usesDefault;
    $response['displayTitle'] = html_entity_decode($titleHTML, ENT_QUOTES, 'UTF-8');
} catch (InvalidArgumentException $e) {
    $response['msg'] = $e->getMessage();
} catch (\Throwable $th) {
    _error_log('saveStreamTitle: ' . $th->getMessage(), AVideoLog::$ERROR);
    $response['msg'] = __('Could not save the stream title. Please try again.');
}

echo json_encode($response);
