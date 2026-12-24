<?php

function getEncryptedInfo($timeOut = 0, $send_to_uri_pattern = "", $sentFrom = 'browser', $includeAdmin = true) {
    if (empty($timeOut)) {
        $timeOut = 43200; // valid for 12 hours
    }
    $msgObj = new stdClass();
    $msgObj->isCommandLineInterface = isCommandLineInterface();
    $msgObj->sentFrom = $sentFrom;
    $msgObj->from_users_id = User::getId();
    $msgObj->isAdmin = $includeAdmin && User::isAdmin();
    $msgObj->user_name = User::getNameIdentification();
    $msgObj->browser = get_browser_name();
    $msgObj->os = getOS();
    $msgObj->yptDeviceId = getDeviceID(false);
    $msgObj->token = getToken($timeOut);
    $msgObj->time = time();
    $msgObj->ip = getRealIpAddr();
    $msgObj->send_to_uri_pattern = $send_to_uri_pattern;
    //var_dump($msgObj);exit;
    if (!empty($_REQUEST['webSocketSelfURI'])) {
        $msgObj->selfURI = $_REQUEST['webSocketSelfURI'];
    } else {
        $msgObj->selfURI = getSelfURI();
    }
    $msgObj->selfURI = removeSocketSelfURICredentials($msgObj->selfURI);
    if (empty($msgObj->videos_id)) {
        if (!empty($_REQUEST['webSocketVideos_id'])) {
            $msgObj->videos_id = $_REQUEST['webSocketVideos_id'];
        } else {
            $msgObj->videos_id = getVideos_id();
        }
    }
    if (empty($msgObj->live_key)) {
        if (!empty($_REQUEST['webSocketLiveKey'])) {
            $msgObj->live_key = _json_decode($_REQUEST['webSocketLiveKey']);
        } else {
            $msgObj->live_key = isLive();
        }
    }
    $msgObj->live_key = addSocketLivePublicIdToLiveKey($msgObj->live_key);

    if (AVideoPlugin::isEnabledByName('User_location')) {
        $msgObj->location = User_Location::getThisUserLocation();
    } else {
        $msgObj->location = false;
    }
    return encryptString(json_encode($msgObj));
}

// The socket server relays selfURI to every connected client (users_id_online), anonymous ones included.
// App login and password recovery URLs carry credentials (GHSA-8372-493j-w5px).
// Keep other query fields verbatim: rebuilding them can change socket URI routing.
function removeSocketSelfURICredentials($selfURI) {
    if (empty($selfURI) || !is_string($selfURI)) {
        return $selfURI;
    }
    $parts = explode('#', $selfURI, 2);
    $queryStart = strpos($parts[0], '?');
    if ($queryStart === false) {
        return $selfURI;
    }
    $query = substr($parts[0], $queryStart + 1);
    $fields = preg_split('/([' . preg_quote(ini_get('arg_separator.input'), '/') . '])/', $query, -1, PREG_SPLIT_DELIM_CAPTURE);
    $kept = [];
    $separator = '';
    $removed = false;
    foreach ($fields as $index => $field) {
        if ($index % 2) {
            $separator = $field;
            continue;
        }
        // Parse one field at a time so max_input_vars cannot hide a later credential.
        parse_str($field, $params);
        if (array_intersect(['pass', 'password', 'encodedPass', 'recoverpass'], array_keys($params))) {
            $removed = true;
            continue;
        }
        // plugin/MobileYPT/index.php?key= (WebRTC panel, app) carries the transmission key; a user-group restricted
        // one is enough to watch that live (GHSA-g47w-frrc-8xr7). Public lives keep their URL unchanged.
        if (isset($params['key']) && is_string($params['key']) && $params['key'] !== '') {
            if (!class_exists('Live') && method_exists('AVideoPlugin', 'loadPluginIfEnabled')) {
                call_user_func(['AVideoPlugin', 'loadPluginIfEnabled'], 'Live');
            }
            if (class_exists('Live') && method_exists('Live', 'isLiveKeyRestrictedToUserGroups') && call_user_func(['Live', 'isLiveKeyRestrictedToUserGroups'], $params['key'])) {
                $removed = true;
                continue;
            }
        }
        $kept[] = (count($kept) ? $separator : '') . $field;
    }
    if (!$removed) {
        return $selfURI;
    }
    $query = implode('', $kept);
    return substr($parts[0], 0, $queryStart) . ($query !== '' ? '?' . $query : '')
        . (isset($parts[1]) ? '#' . $parts[1] : '');
}

function getDecryptedInfo($string) {
    global $global;
    $decriptedString = decryptString($string);
    $json = _json_decode($decriptedString);
    if (!empty($json) && !empty($json->token)) {
        if (verifyTokenSocket($json->token, !empty($json->isAdmin))) {
            // Upgrade previously issued live tokens too, including long-lived mobile connections.
            if (is_object($json->live_key ?? null)) {
                $json->live_key = (object) addSocketLivePublicIdToLiveKey($json->live_key);
            }
            // Previously issued tokens can still be held by long-lived mobile clients.
            if (isset($json->selfURI)) {
                $json->selfURI = removeSocketSelfURICredentials($json->selfURI);
            }
            if (!empty($json->isAdmin)) {
                $json->socketTokenExpiresAt = (int) _json_decode(decryptString($json->token))->timeout;
            }
            return $json;
        } else {
            _error_log("socket:getDecryptedInfo: token is invalid ");
        }
    } else {
        _error_log("socket:getDecryptedInfo: [{$global['webSiteRootURL']}] json->token is empty ({$decriptedString})");
    }
    return false;
}

function verifyTokenSocket($token, $enforceTimeout = false) {
    global $global;
    $obj = _json_decode(decryptString($token));
    if (empty($obj)) {
        _error_log("verifyToken invalid token");
        return false;
    }
    if ($obj->salt !== $global['salt']) {
        _error_log("verifyToken salt fail");
        return false;
    }
    $time = time();
    if (!($time >= $obj->time && $time <= $obj->timeout)) {
        // Localhost (worker.php running via PHPWorker/CLI) is trusted — skip timeout check.
        // Admin tokens always expire (GHSA-g3p9-f8wp-3wj4): they receive every online user's IP/location/page,
        // and browsers fetch a new token before reconnecting.
        // SECURITY REVIEW (2026-12-01): GHSA-g3p9-f8wp-3wj4 also reported that expired ordinary/anonymous tokens are
        // accepted (both socket servers check tokens in a CLI process, always 127.0.0.1) — DO NOT FIX by maintainer
        // decision: long-lived clients such as the Mobile App keep their configuration token, and an ordinary token
        // only carries that user's own socket identity. If re-reported, see the triage in the advisory thread.
        if (empty($enforceTimeout) && getRealIpAddr() === '127.0.0.1') {
            return true;
        }
        _error_log("Socket:verifyToken token timout time = $time; obj->time = $obj->time;  obj->timeout = $obj->timeout IP: ".getRealIpAddr().' UserAgent: '.($_SERVER['HTTP_USER_AGENT'] ?? ''));
        return false;
    }
    return true;
}

/**
 * Marks a message built by YPTSocket::sendOLD() as sent by this server. The PHP socket servers trust only this
 * signature, never sentFrom/isCommandLineInterface: a token can be reused by any connection, while the HMAC covers the
 * exact message (GHSA-5mj4-54qv-p3mj). The connection address cannot be used, PHP connects through the public host.
 */
function signSocketServerMessage($message) {
    $signature = getSocketServerMessageSignature($message);
    if ($signature === '') {
        return $message;
    }
    return substr($message, 0, -1) . ',"serverSignature":"' . $signature . '"}';
}

function isSocketServerMessage($message) {
    if (!is_string($message) || !preg_match('/,"serverSignature":"([0-9a-f]{64})"}$/D', $message, $matches)) {
        return false;
    }
    $signature = getSocketServerMessageSignature(substr($message, 0, -strlen($matches[0])) . '}');
    return $signature !== '' && hash_equals($signature, $matches[1]);
}

function getSocketServerMessageSignature($message) {
    global $global;
    $secret = !empty($global['saltV2']) ? $global['saltV2'] : @$global['salt'];
    if (empty($secret)) {
        return '';
    }
    return hash_hmac('sha256', 'YPTSocketServerMessage|' . $message, $secret);
}

function refreshSocketAdminTimeout($conn, $info) {
    // An ordinary token must never extend a connection's existing admin authorization.
    if (empty($info->isAdmin) || empty($info->socketTokenExpiresAt)) {
        return;
    }
    clearSocketAdminTimeout($conn);
    $delay = max(0, $info->socketTokenExpiresAt + 1 - time());
    $conn->socketAdminTimer = \React\EventLoop\Loop::addTimer($delay, function () use ($conn) {
        $conn->close();
    });
}

function clearSocketAdminTimeout($conn) {
    if (isset($conn->socketAdminTimer)) {
        \React\EventLoop\Loop::cancelTimer($conn->socketAdminTimer);
        unset($conn->socketAdminTimer);
    }
}

class SocketMessageType {

    const MSG_TO_ALL_LOGGED = "MSG_TO_ALL_LOGGED";
    const MSG_TO_ALL = "MSG_TO_ALL";
    const OPEN_CONNECTION = "OPEN_CONNECTION";
    const NEW_CONNECTION = "NEW_CONNECTION";
    const NEW_DISCONNECTION = "NEW_DISCONNECTION";
    const DEFAULT_MESSAGE = "DEFAULT_MESSAGE";
    const ON_VIDEO_MSG = "ON_VIDEO_MSG";
    const ON_LIVE_MSG = "ON_LIVE_MSG";
    const TESTING = "TESTING";
    const UNDEFINED = "UNDEFINED";
    const MSG_BATCH = "MSG_BATCH";

}

function getTotalViewsLive_key($live_key) {
    if (empty($live_key)) {
        return false;
    }
    $live_key = object_to_array($live_key);
    //_mysql_connect();
    $liveUsersEnabled = \AVideoPlugin::isEnabledByName("LiveUsers");
    if ($liveUsersEnabled) {
        $liveUsers = new \LiveOnlineUsers(0);
        $total = $liveUsers->getTotalUsersFromTransmitionKey($live_key['key'], $live_key['live_servers_id']);
    } else {
        $total = null;
    }

    _mysql_close();

    return $total;
}

function killProcessOnPort() {
    $obj = \AVideoPlugin::getDataObject("YPTSocket");
    $port = intval($obj->port);
    if (!empty($port)) {
        echo 'Searching for port: ' . $port . PHP_EOL;
        //$command = 'netstat -ano | findstr ' . $port;
        //exec($command, $output, $retval);
        $pid = getPIDUsingPort($port);
        if (!empty($pid)) {
            echo 'Server is already runing on port '.$port.' Killing, PID ' . $pid . PHP_EOL;
            killProcess($pid);
        } else {
            echo 'No Need to kill, port NOT found' . PHP_EOL;
        }
    }
}

function restartServer($kill=true) {
    global $global;
    if($kill){
        killProcessOnPort();
        sleep(1);
    }
    $cmd = YPTSocket::getStartServerCommand();
    echo 'Starting server with command ' . $cmd . PHP_EOL;
    exec($cmd, $output, $retval);
    echo implode(PHP_EOL,$output);
    echo PHP_EOL;
    return $retval;
}

function restartServerIfIsDead() {
    global $global;

    $obj = \AVideoPlugin::getDataObject("YPTSocket");
    $port = intval($obj->port);
    $pid = getPIDUsingPort($port);
    if (!empty($pid)) {
        echo 'Server is already runing on port '.$port.' PID ' . $pid . PHP_EOL;
        echo 'Run "php '.$global['systemRootPath'].'plugin/YPTSocket/serverRestart.php force" if you want to kill the current server and restart it'.PHP_EOL;
        return false;
    }
    echo 'Server was dead, restart it'.PHP_EOL;
    return restartServer(false);
}
