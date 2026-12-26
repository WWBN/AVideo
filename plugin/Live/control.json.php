<?php

header('Content-Type: application/json');
if (!isset($global['systemRootPath'])) {
    $configFile = '../../videos/configuration.php';
    if (!file_exists($configFile)) {
        $configFile = '../videos/configuration.php';
    }
    require_once $configFile;
}

$obj = new stdClass();
$obj->error = true;
$obj->msg = "";
$obj->response = "";
$obj->commandURL = "";
$obj->command = $_REQUEST['command'];
$obj->key = $_REQUEST['key'];
$obj->live_servers_id = $_REQUEST['live_servers_id'];
$obj->newkey = "";

if(empty($obj->key) && !empty($_REQUEST['name'])){
    $obj->key = $_REQUEST['name'];
}

if (empty($obj->command)) {
    $obj->msg = __("empty command");
    die(json_encode($obj));
}

if (!User::canStream()) {
    $obj->msg = __('Permission denied');
    die(json_encode($obj));
}
forbidIfNotPost();
forbidIfInvalidToken();

if (empty($obj->key)) {
    $obj->msg = __("empty key");
    die(json_encode($obj));
}

if (!empty($obj->live_servers_id)) {
    $obj->live_servers_id = intval($obj->live_servers_id);
}

$live = AVideoPlugin::loadPluginIfEnabled("Live");
require_once './Objects/LiveTransmition.php';

if (empty($live)) {
    $obj->msg = __("Plugin disabled");
    die(json_encode($obj));
}

$parameters = Live::getLiveParametersFromKey($obj->key);
$l = new LiveTransmition(0);
$l->loadByKey($parameters["cleanKey"]);
$users_id = $l->getUsers_id();

if (empty($users_id)) {
    $obj->msg = __("Transmission not found");
    die(json_encode($obj));
}

if (!User::isAdmin()) {
    if ($users_id != User::getId()) {
        $obj->msg = __("You cannot control this live");
        die(json_encode($obj));
    }
}


$obj->newkey = $obj->key;

switch ($obj->command) {
    case "record_start":
        //http://server.com/control/record/start|stop?srv=SRV&app=APP&name=NAME&rec=REC
        $obj->commandURL = Live::getStartRecordURL($obj->key, $obj->live_servers_id);
        break;
    case "record_stop":
        //http://server.com/control/record/start|stop?srv=SRV&app=APP&name=NAME&rec=REC
        $obj->commandURL = Live::getStopRecordURL($obj->key, $obj->live_servers_id);
        break;
    case "drop_publisher_reset_key":
        $obj->newkey = LiveTransmition::resetTransmitionKey($l->getUsers_id());
        // no break
    case "drop_publisher":
        //http://server.com/control/drop/publisher|subscriber|client?srv=SRV&app=APP&name=NAME&addr=ADDR&clientid=CLIENTID
        $obj->commandURL = Live::getDropURL($obj->key, $obj->live_servers_id);
        break;
    case "is_recording":
        //http://server.com/control/drop/publisher|subscriber|client?srv=SRV&app=APP&name=NAME&addr=ADDR&clientid=CLIENTID
        $obj->commandURL = Live::getIsRecording($obj->key, $obj->live_servers_id);
        break;
    default:
        $obj->msg = "Command is invalid ($obj->command)";
        die(json_encode($obj));
        break;
}

//$obj->commandURL = Live::getDropURL($l->getKey(), $obj->live_servers_id);
error_log("control.json.php [{$obj->command}]: $obj->commandURL");
$obj->response = Live::decodeControlResponse(url_get_contents($obj->commandURL, '', 0, false, false, false), $obj->command);
error_log("control.json.php [{$obj->command}] response: " . json_encode($obj->response));

if (!empty($obj->response)) {
    if ($obj->response->error) {
        $obj->msg = $obj->response->msg;
    } else {
        $obj->error = false;
        if ($obj->response->command == 'record_start' && !empty($obj->response->response)) {
            if ($objSR = AVideoPlugin::getDataObjectIfEnabled('SendRecordedToEncoder')) {
                SendRecordedToEncoder::onStartRecorder($obj->key, $objSR->maxRecorderTimeInMinutes * 60, User::getUserName(), User::getUserPass(), $obj->live_servers_id);
            } else {
                $obj->SendRecordedToEncoder = 'Not enabled';
            }
        }
    }
}

// The standalone credential controls every live; it must stay server-to-server.
$obj->commandURL = removeQueryStringParameter($obj->commandURL, 'token');
if (is_object($obj->response) && isset($obj->response->token)) {
    $obj->response->token = '';
}

die(json_encode($obj));
