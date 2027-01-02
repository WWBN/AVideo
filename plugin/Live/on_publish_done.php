<?php

require_once '../../videos/configuration.php';
require_once './Objects/LiveTransmition.php';
require_once './Objects/LiveTransmitionHistory.php';

// Security: accept only private/loopback IPs (Docker/local NGINX) or requests with the correct callbackSecret.
// Must be called before parse_str() overwrites $_GET.
Live::assertRtmpCallbackAllowed();


_error_log("NGINX ON Publish Done  POST: " . json_encode($_POST), AVideoLog::$DEBUG, true);
_error_log("NGINX ON Publish Done  GET: " . json_encode($_GET), AVideoLog::$DEBUG, true);
_error_log("NGINX ON Publish Done  php://input" . file_get_contents("php://input"), AVideoLog::$DEBUG, true);

// get GET parameters
$url = $_POST['tcurl'] ?? '';
if (empty($url)) {
    $url = $_POST['swfurl'] ?? '';
}
$parts = parse_url($url);
parse_str($parts["query"] ?? '', $_GET);
_error_log("NGINX ON Publish Done  parse_url: " . json_encode($parts), AVideoLog::$DEBUG, true);
_error_log("NGINX ON Publish Done  parse_str: " . json_encode($_GET), AVideoLog::$DEBUG, true);

$_GET = object_to_array($_GET);

if (!empty($_GET['e']) && empty($_GET['p'])) {
    [$_GET['e'], $publishName] = Live::splitPublishToken($_GET['e']);
    $publish_users_id = Live::getUsersIdFromPublishToken($_GET['e']);
    if (!empty($publish_users_id)) {
        if (empty($_POST['name']) && !empty($publishName)) {
            $_POST['name'] = $publishName;
        }
        $user = new User($publish_users_id);
        $_GET['p'] = $user->getPassword();
    }
}

if ($_POST['name'] == 'live') {
    _error_log("NGINX ON Publish Done  wrong name {$_POST['p']}", AVideoLog::$WARNING, true);
    // fix name for streamlab
    $pParts = explode("/", $_POST['p']);
    if (!empty($pParts[1])) {
        _error_log("NGINX ON Publish Done  like key fixed", AVideoLog::$DEBUG, true);
        $_POST['name'] = $pParts[1];
    }
}

if (empty($_POST['name']) && !empty($_GET['name'])) {
    $_POST['name'] = $_GET['name'];
}
if (empty($_POST['name']) && !empty($_GET['key'])) {
    $_POST['name'] = $_GET['key'];
}
if (strpos($_GET['p'] ?? '', '/') !== false) {
    $parts = explode("/", $_GET['p']);
    if (!empty($parts[1])) {
        $_GET['p'] = $parts[0];
        if (empty($_POST['name'])) {
            $_POST['name'] = $parts[1];
        }
    }
}

// Match the normalization and server selection used by on_publish.
$name = preg_replace("/[&=]/", '', $_POST['name'] ?? '');
$live_servers_id = !empty($url) ? Live_servers::getServerIdFromRTMPHost($url) : Live::getLiveServersIdRequest();
$row = LiveTransmitionHistory::getLatestFromKeyAndServer($name, $live_servers_id);
if (!empty($row) && empty($row['finished'])) {
    // The encoder reconnected: the new connection already reuses this row (on_publish), so the late end of the
    // earlier connection must not finish it, tell the pages it is offline or run the end-of-live plugin hooks.
    $ignoreReason = Live::getPublishDoneIgnoreReason($row['key'], $row['live_servers_id'],
        LiveTransmitionHistory::isPublishDoneFromAnotherConnection($row['json'], $_POST['clientid'] ?? null));
    if (!empty($ignoreReason)) {
        _error_log("NGINX ON Publish Done ignored for history id={$row['id']} live_servers_id={$row['live_servers_id']} clientid=" . LiveTransmitionHistory::normalizePublisherClientId($_POST['clientid'] ?? null) . ": {$ignoreReason}", AVideoLog::$WARNING, true);
        return;
    }
    if (!LiveTransmitionHistory::changeStatusIfCurrent($row, false, true)) {
        return;
    }
    // Only reconcile after the callback has claimed its own end, or clearCache() can beat it to the OFF event.
    Live::getStatsCacheVersion(true);
    deleteStatsNotifications(true);
    $array = setLiveKey($row['key'], $row['live_servers_id']);
    $parameters = Live::getLiveParametersFromKey($array['key']);
    $array['cleanKey'] = $parameters['cleanKey'];
    $array['stats'] = LiveTransmitionHistory::getStatsAndRemoveApplication($row['id']);
    Live::notifySocketStats("socketLiveOFFCallback", $array);
    AVideoPlugin::on_publish_done($row['id'], $row['users_id'], $row['key'], $row['live_servers_id']);
}
Live::checkAllFromStats();
