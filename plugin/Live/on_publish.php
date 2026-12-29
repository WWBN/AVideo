<?php

require_once '../../videos/configuration.php';
require_once './Objects/LiveTransmition.php';
require_once './Objects/LiveTransmitionHistory.php';
require_once './Objects/StreamAuthCache.php';

// Security: accept only private/loopback IPs (Docker/local NGINX) or requests with the correct callbackSecret.
// Must be called before parse_str() overwrites $_GET.
Live::assertRtmpCallbackAllowed();

$obj = new stdClass();
$obj->error = true;
$obj->liveTransmitionHistory_id = 0;

// Diagnostics never log the password, encrypted tokens or the full stream key (only a masked prefix).
$tcurlParts = parse_url((string) (empty($_POST['tcurl']) ? @$_POST['swfurl'] : $_POST['tcurl']));
_error_log("Live publish: request received name=" . LiveRestreamWatchdog::maskSecret(@$_POST['name'])
    . " app=" . @$_POST['app'] . " addr=" . @$_POST['addr']
    . " url=" . @$tcurlParts['scheme'] . "://" . @$tcurlParts['host'] . (empty($tcurlParts['port']) ? '' : ":{$tcurlParts['port']}") . @$tcurlParts['path']
    . " post_params=" . implode(',', array_keys($_POST)), AVideoLog::$DEBUG, true);

// get GET parameters
$url = $_POST['tcurl'];
if (empty($url)) {
    $url = $_POST['swfurl'];
}
$parts = parse_url($url);
if (!empty($parts["query"])) {
    parse_str($parts["query"], $_GET);
    parse_str($parts["query"], $_REQUEST);
}

if (empty($_GET['p'])) {
    if (!empty($_GET['e'])) {
        if (strpos($_GET['e'], '/') !== false) {
            $parts = explode("/", $_GET['e']);
            if (!empty($parts[1])) {
                if (empty($_POST['name'])) {
                    $_POST['name'] = $parts[1];
                }
            }
            $_GET['e'] = $parts[0];
        }
        $objE = _json_decode(decryptString($_GET['e']));
        if (empty($objE)) {
            $objE = _json_decode(decryptString(base64_decode($_GET['e'])));
        }

        if (!empty($objE->users_id)) {
            $user = new User($objE->users_id);
            $_GET['p'] = $user->getPassword();
            _error_log("Live publish: encrypted token accepted users_id=" . intval($objE->users_id), AVideoLog::$DEBUG, true);
        } else {
            _error_log("Live publish: invalid encrypted token", AVideoLog::$WARNING, true);
        }
    }else if (!empty($_REQUEST['s'])) {
        if (strpos($_REQUEST['s'], '/') !== false) {
            $parts = explode("/", $_REQUEST['s']);
            if (!empty($parts[1])) {
                if (empty($_POST['name'])) {
                    $_POST['name'] = $parts[1];
                }
            }
            $_REQUEST['s'] = $parts[0];
        }
        $name = decryptString($_REQUEST['s']);
        if (Live::getKeyFromPlaybackPayload($name) !== false) {
            // every viewer of a protected live has this token: it plays, it never publishes
            _error_log("Live publish: playback token refused as publish token addr=" . @$_POST['addr'], AVideoLog::$SECURITY);
            $name = '';
        }

        if(!empty($name)){
            $lt = LiveTransmition::getFromKey($name);
            _error_log("Live publish: looking up decrypted stream key " . LiveRestreamWatchdog::maskSecret($name), AVideoLog::$DEBUG, true);
            if(!empty($lt) && !empty($lt['users_id'])){
                $name = Live::cleanUpKey($_POST['name']);
                if($name == $lt['key']){
                    $user = new User($lt['users_id']);
                    $_GET['p'] = $user->getPassword();
                    _error_log("Live publish: encrypted token matched stream users_id=" . intval($lt['users_id']), AVideoLog::$DEBUG, true);
                }else{
                    _error_log("Live publish: encrypted token does not match stream users_id=" . intval($lt['users_id'])
                        . " name=" . LiveRestreamWatchdog::maskSecret($name) . " expected=" . LiveRestreamWatchdog::maskSecret($lt['key']), AVideoLog::$WARNING, true);
                }
            }else{
                _error_log("Live publish: stream not found for encrypted token key=" . LiveRestreamWatchdog::maskSecret($name), AVideoLog::$WARNING, true);
            }
        }else{
            _error_log("Live publish: could not decrypt token", AVideoLog::$WARNING, true);
        }

    }
}

if (empty($_GET['p']) && !empty($_POST['p'])) {
    $_GET['p'] = $_POST['p'];
}

_error_log("Live publish: parsed publishing parameters query_params=" . implode(',', array_keys((array) $_GET))
    . " hasPassword=" . (empty($_GET['p']) ? 0 : 1), AVideoLog::$DEBUG, true);

$_GET = object_to_array($_GET);

if ($_POST['name'] == 'live') {
    _error_log("Live publish: normalizing publishing name", AVideoLog::$WARNING, true);
    // fix name for streamlab
    $pParts = explode("/", $_POST['p']);
    if (!empty($pParts[1])) {
        _error_log("NGINX ON Publish like key fixed", AVideoLog::$DEBUG, true);
        $_POST['name'] = $pParts[1];
    }
}

if (empty($_POST['name']) && !empty($_GET['name'])) {
    $_POST['name'] = $_GET['name'];
}
if (empty($_POST['name']) && !empty($_GET['key'])) {
    $_POST['name'] = $_GET['key'];
}
if (!empty($_GET['p']) && strpos($_GET['p'], '/') !== false) {
    $parts = explode("/", $_GET['p']);
    if (!empty($parts[1])) {
        $_GET['p'] = $parts[0];
        if (empty($_POST['name'])) {
            $_POST['name'] = $parts[1];
        }
    }
}

$_POST['name'] = preg_replace("/[&=]/", '', $_POST['name']);

$live_servers_id = Live_servers::getServerIdFromRTMPHost($url);
$activeLive = LiveTransmitionHistory::getLatestFromKeyAndServer($_POST['name'], $live_servers_id);
if (!empty($activeLive['finished']) && $activeLive['seconds_since_finished'] > LiveTransmitionHistory::$reconnectionTimeoutInMinutes * 60) {
    $activeLive = false;
}

$isReconnection = false;
if (!empty($activeLive)) {
    $createdTime = strtotime($activeLive['created']);
    $now = time();
    $secondsSinceCreation = $now - $createdTime;

    // Only consider it a reconnection if the stream wasn't created very recently (e.g., more than 5 seconds ago)
    if ($secondsSinceCreation > 5) {
        $isReconnection = true;
    }
}

_error_log("Live publish: isReconnection=" . json_encode($isReconnection)
    . " active_history_id=" . intval(@$activeLive['id']) . " live_servers_id=" . intval($live_servers_id)
    . " name=" . LiveRestreamWatchdog::maskSecret($_POST['name']), AVideoLog::$DEBUG, true);
/*
    $code = 301;
    header("Location: {$_POST['name']}");
    http_response_code($code);
    header("HTTP/1.1 {$code} OK");
 *
 */

if (!empty($_GET['p'])) {
    $_GET['p'] = str_replace("/", "", $_GET['p']);
    _error_log("Live publish: checking stream key " . LiveRestreamWatchdog::maskSecret($_POST['name']));
    $obj->row = LiveTransmition::keyExists($_POST['name']);
    //_error_log("NGINX ON Publish key exists return " . json_encode($obj->row));
    if (!empty($obj->row)) {
        _error_log("NGINX ON Publish new User({$obj->row['users_id']})");
        $user = new User($obj->row['users_id']);
        if (!$user->thisUserCanStream() && !User::isAdmin($obj->row['users_id'])) {
            _error_log("NGINX ON Publish User [{$obj->row['users_id']}] can not stream ".User::getLastUserCanStreamReason());
        } elseif (!empty($_GET['p']) && $_GET['p'] === $user->getPassword()) {
            _error_log("NGINX ON Publish get LiveTransmitionHistory");
            $lth = new LiveTransmitionHistory();
            $lth->setTitle(Live::getBroadcastTitleHTML($_POST['name'], $obj->row));
            $lth->setDescription($obj->row['description']);
            $lth->setKey($_POST['name']);
            $lth->setUsers_id($user->getBdId());
            $lth->setLive_servers_id($live_servers_id);
            $lth->setPublisherClientId($_POST['clientid'] ?? null);
            _error_log("NGINX ON Publish saving LiveTransmitionHistory");
            $obj->liveTransmitionHistory_id = $lth->save();

            _error_log("NGINX ON Publish saved LiveTransmitionHistory");
            $obj->error = false;
        } elseif (empty($_GET['p'])) {
            _error_log("NGINX ON Publish error, Password is empty");
        } else {
            _error_log("Live publish: password mismatch users_id=" . intval($obj->row['users_id'])
                . " name=" . LiveRestreamWatchdog::maskSecret($_POST['name']) . " addr=" . @$_POST['addr']);
        }
    } else {
        _error_log("Live publish: stream not found name=" . LiveRestreamWatchdog::maskSecret($_POST['name'])
            . " addr=" . @$_POST['addr'], AVideoLog::$SECURITY);
    }
} else {
    _error_log("NGINX ON Publish error, Password not found ", AVideoLog::$SECURITY);

    // Check pre-authorization before rejecting
    $streamKey = Live::cleanUpKey($_POST['name']);
    $clientIp = $_POST['addr']; // Get real client IP from NGINX

    _error_log("Live publish: checking pre-authorization key=" . LiveRestreamWatchdog::maskSecret($streamKey) . " addr={$clientIp}");

    $preAuth = StreamAuthCache::get($streamKey, $clientIp);

    if (!empty($preAuth)) {
        _error_log("NGINX ON Publish pre-authorization found, processing...");

        // The authorization cache uses the base key. Even playlist and schedule callbacks use the full name.
        $publishedKey = $_POST['name'];
        $obj->row = LiveTransmition::keyExists($publishedKey);

        if (!empty($obj->row) && $obj->row['users_id'] == $preAuth['users_id']) {
            _error_log("NGINX ON Publish pre-authorization valid for user: {$preAuth['users_id']}");

            $user = new User($obj->row['users_id']);

            if (!$user->thisUserCanStream() && !User::isAdmin($obj->row['users_id'])) {
                _error_log("NGINX ON Publish User [{$obj->row['users_id']}] can not stream (pre-auth check) ".User::getLastUserCanStreamReason());
                // Remove invalid authorization
                StreamAuthCache::delete($streamKey, $clientIp);
            } else {
                // Valid authorization - create LiveTransmitionHistory
                _error_log("NGINX ON Publish creating LiveTransmitionHistory from pre-auth");
                $lth = new LiveTransmitionHistory();
                $lth->setTitle(Live::getBroadcastTitleHTML($publishedKey, $obj->row));
                $lth->setDescription($obj->row['description']);
                $lth->setKey($publishedKey);
                $lth->setUsers_id($user->getBdId());
                $lth->setLive_servers_id($live_servers_id);
                $lth->setPublisherClientId($_POST['clientid'] ?? null);
                _error_log("NGINX ON Publish saving LiveTransmitionHistory (pre-auth)");
                $obj->liveTransmitionHistory_id = $lth->save();

                // Remove authorization (single-use)
                StreamAuthCache::delete($streamKey, $clientIp);

                _error_log("NGINX ON Publish pre-authorization used and removed");
                $obj->error = false;
            }
        } else {
            _error_log("NGINX ON Publish pre-authorization invalid: key or user mismatch");
            StreamAuthCache::delete($streamKey);
        }
    } else {
        _error_log("NGINX ON Publish no valid pre-authorization found");
    }
}
_error_log("NGINX ON Publish deciding ...");
if (!empty($obj) && empty($obj->error)) {
    /*
    if(strpos($_POST['name'], '-')===false){
        _error_log("NGINX ON Publish redirect");
        http_response_code(302);
        header("HTTP/1.0 302 Publish Here");
        $newKey = $_POST['name'].'-'. uniqid();
        header("Location: rtmp://192.168.1.18/live/$newKey/?p={$_GET['p']}");
        exit;
    }
     *
     */
    _error_log("Live publish: publishing accepted history_id=" . intval($obj->liveTransmitionHistory_id)
        . " users_id=" . intval($obj->row['users_id'] ?? 0) . " name=" . LiveRestreamWatchdog::maskSecret($_POST['name'])
        . " live_servers_id=" . intval($live_servers_id) . " isReconnection=" . json_encode($isReconnection));
    /*$dropURL = Live::getDropURL($_POST['name'], $live_servers_id);

    $dropResponse = url_get_contents($dropURL);
    _error_log("NGINX ON Publish dropURL={$dropURL}");*/

    $code = 200;
    http_response_code($code);
    header("HTTP/1.1 {$code} OK");

    outputAndContinueInBackground();
    // Invalidate before the socket worker, including Windows (the included worker exits) and socket-free sites.
    Live::getStatsCacheVersion(true);
    deleteStatsNotifications(true);
    if (empty($obj->liveTransmitionHistory_id)) {
        _error_log('Live publish: no history id for publish hooks', AVideoLog::$ERROR);
        return;
    }
    _error_log("NGINX Live::on_publish start");
    Live::_on_publish($obj->liveTransmitionHistory_id, $isReconnection);
    _error_log("NGINX Live::on_publish end");
    if (AVideoPlugin::isEnabledByName('YPTSocket')) {
        $array = setLiveKey($lth->getKey(), $lth->getLive_servers_id());
        @ob_clean();
        _ob_start();
        $lth = new LiveTransmitionHistory($obj->liveTransmitionHistory_id);
        $m3u8 = Live::getM3U8File($lth->getKey(), false,true);
        $users_id = $obj->row['users_id'];
        $liveTransmitionHistory_id = $obj->liveTransmitionHistory_id;
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            include "{$global['systemRootPath']}plugin/Live/on_publish_socket_notification.php";
        } else {
            $command = get_php()
                . ' ' . escapeshellarg($global['systemRootPath'] . 'plugin/Live/on_publish_socket_notification.php')
                . ' ' . escapeshellarg((string) $users_id)
                . ' ' . escapeshellarg((string) $m3u8)
                . ' ' . escapeshellarg((string) $obj->liveTransmitionHistory_id);
            _error_log("Live publish: sending socket notification users_id=" . intval($users_id) . " history_id=" . intval($liveTransmitionHistory_id));
            $pid = execAsync($command);
            _error_log("NGINX Live::on_publish YPTSocket end ".json_encode($pid));
        }
    }else{
        _error_log("NGINX Live::on_publish YPTSocket not enabled");
    }
    //exit;
} else {
    AVideoPlugin::on_publish_denied($_POST['name']);
    _error_log("Live publish: publishing denied name=" . LiveRestreamWatchdog::maskSecret($_POST['name'])
        . " users_id=" . intval($obj->row['users_id'] ?? 0) . " addr=" . @$_POST['addr']
        . " hasPassword=" . (empty($_GET['p']) ? 0 : 1) . " reason=" . User::getLastUserCanStreamReason(), AVideoLog::$SECURITY);
    http_response_code(401);
    header("HTTP/1.1 401 Unauthorized Error");
    exit;
}
//_error_log(print_r($_POST, true));
//_error_log(print_r($obj, true));
//echo json_encode($obj);
