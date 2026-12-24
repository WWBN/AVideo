<?php
$global['skipAutoCSRFCheck'] = true;
header('Content-Type: application/json');
require_once '../../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_restreams_logs.php';

$obj = new stdClass();
$obj->error = true;
$obj->msg = "";

$plugin = AVideoPlugin::loadPluginIfEnabled('Live');


if(empty($_POST['responseToken'])){
    $request = file_get_contents("php://input");
    _error_log("restreamer log add.json.php php://input {$request}", AVideoLog::$DEBUG, true);
    $robj = json_decode($request);
    foreach ($robj as $key => $value) {
        $_POST[$key] = object_to_array($value);
    }
}

$string = decryptString($_POST['responseToken']);

$token = empty($string) ? null : json_decode($string);

// Same answer when it does not decrypt and when it decrypts to something else, otherwise the response tells whether
// any ciphertext has valid padding (GHSA-h24h-wr68-cfw4)
// Reverse restreams can carry a null history ID.
$invalidToken = !is_object($token) || !property_exists($token, 'liveTransmitionHistory_id');
if(!User::isAdmin()){
    $invalidToken = $invalidToken || empty($token->users_id) || !is_numeric($token->time ?? null);
    if(!$invalidToken && $token->time < strtotime('-10 minutes')){
        forbiddenPage('Token expired');
    }
}
if($invalidToken){
    _error_log('add.json.php restream log invalid responseToken', AVideoLog::$WARNING, true);
    forbiddenPage('Invalid responseToken');
}

_error_log('add.json.php restream log POST '.json_encode($_POST), AVideoLog::$DEBUG, true);
_error_log('add.json.php restream log token '.json_encode($token), AVideoLog::$DEBUG, true);

// The token is not bound to a destination, so only accept one this site put in it (GHSA-g8rx-7xx3-rjf4)
if (!Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($token, @$_POST['live_restreams_id'])) {
    _error_log('add.json.php restream log refused: live_restreams_id=' . intval(@$_POST['live_restreams_id']) . ' is not in the responseToken', AVideoLog::$SECURITY);
    forbiddenPage('Invalid live_restreams_id');
}

// SSRF protection: validate restreamerURL host+port against every admin-configured
// restreamer endpoint. The submitted URL is the restreamer's own self-reported address
// (built from $_SERVER['HTTP_HOST'] in restreamer.json.php), so it must match one of
// the hosts the admin explicitly configured. This prevents an authenticated streamer
// from storing an arbitrary URL and causing the server to fetch internal resources.
// We do NOT use isSSRFSafeURL() here because legitimate single-server deployments
// use http://localhost/ as the restreamer address, which that function would block.
if (!empty($_POST['restreamerURL']) && !empty($plugin)) {
    $submittedScheme = strtolower(parse_url($_POST['restreamerURL'], PHP_URL_SCHEME));
    $submittedHost   = strtolower(parse_url($_POST['restreamerURL'], PHP_URL_HOST));
    $submittedPort   = parse_url($_POST['restreamerURL'], PHP_URL_PORT) ?: ($submittedScheme === 'https' ? 443 : 80);
    $submittedKey    = "{$submittedHost}:{$submittedPort}";

    $allowedKeys = [];

    // Primary configured restreamer (Live plugin settings)
    $primaryURL = Live::getRestreamer();
    if (!empty($primaryURL)) {
        $h = strtolower(parse_url($primaryURL, PHP_URL_HOST));
        $p = parse_url($primaryURL, PHP_URL_PORT) ?: (strtolower(parse_url($primaryURL, PHP_URL_SCHEME)) === 'https' ? 443 : 80);
        $allowedKeys[] = "{$h}:{$p}";
    }

    // Per-server restreamer URLs (Live_servers plugin setting)
    $liveObj = AVideoPlugin::getObjectData('Live');
    if (!empty($liveObj->useLiveServers)) {
        require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_servers.php';
        $servers = Live_servers::getAllActive();
        if (!empty($servers)) {
            foreach ($servers as $row) {
                if (empty($row['restreamerURL'])) {
                    continue;
                }
                $h = strtolower(parse_url($row['restreamerURL'], PHP_URL_HOST));
                $p = parse_url($row['restreamerURL'], PHP_URL_PORT) ?: (strtolower(parse_url($row['restreamerURL'], PHP_URL_SCHEME)) === 'https' ? 443 : 80);
                $allowedKeys[] = "{$h}:{$p}";
            }
        }
    }

    if (empty($allowedKeys)) {
        // No restreamer configured by admin — cannot validate; block to fail-closed.
        _error_log("add.json.php: no configured restreamer URLs found, rejecting restreamerURL submission", AVideoLog::$WARNING, true);
        forbiddenPage('No restreamer configured');
    }

    if (!in_array($submittedKey, $allowedKeys, true)) {
        _error_log("add.json.php: restreamerURL host not allowed. submitted={$submittedKey} allowed=" . implode(',', $allowedKeys), AVideoLog::$WARNING, true);
        forbiddenPage('restreamerURL host not allowed');
    }
}

// The restreamer never sends an id: each callback is a new row, never an update of an existing one
$o = new Live_restreams_logs(0);
$o->setRestreamer($_POST['restreamerURL']);
$o->setM3u8($_POST['m3u8']);
$o->setLogFile(Live_restreams_logs::getLogFileAllowedByResponseToken($token, @$_POST['logFile']));
$o->setJson(json_encode($_POST));
$o->setLive_transmitions_history_id($token->liveTransmitionHistory_id);
$o->setLive_restreams_id($_POST['live_restreams_id']);

if($id = $o->save()){
    $obj->error = false;
}

echo json_encode($obj);
