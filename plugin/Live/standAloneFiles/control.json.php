<?php

/**
 * This file intent to control some features from NGINX based on the control module https://github.com/arut/nginx-rtmp-module/wiki/Control-module
 *
 * This file suppose to sit on the same server as the live stream, and for security reasons you may want to setup your control module in a different port, listning only localhost o port 8080
 *
  http {
    ...
    server {
        listen       8080;
        server_name  localhost;
        location /control {
            rtmp_control all;
        }
    }
  }
 * For more information please check this https://github.com/WWBN/AVideo/wiki/Live-Plugin#control
 */

$streamerURL = "http://192.168.0.2/YouPHPTube/"; // change it to your streamer URL
$record_path = "/var/www/tmp/"; //update this URL
$controlServer = "http://localhost:8080/";

/*
 * DO NOT EDIT AFTER THIS LINE
 */

error_log("control.json.php: === START ===");
error_log("control.json.php: REQUEST=" . json_encode($_REQUEST));
error_log("control.json.php: GET=" . json_encode($_GET));

header('Content-Type: application/json');
$configFile = '../../../videos/configuration.php';
$standAloneFile = '../../../objects/functionsStandAlone.php';

error_log("control.json.php: Checking config file: " . realpath(dirname(__FILE__) . '/../../../videos/') . '/configuration.php');

// First try to use functionsStandAlone.php for standalone servers
if (file_exists($standAloneFile)) {
    error_log("control.json.php: Using functionsStandAlone.php");
    require_once $standAloneFile;
    error_log("control.json.php: functionsStandAlone loaded, streamerURL={$streamerURL}");

    if (!empty($global['webSiteRootURL'])) {
        $streamerURL = $global['webSiteRootURL'];
    }

    // Try to get Live plugin data if available
    if (class_exists('AVideoPlugin')) {
        $live = AVideoPlugin::getObjectDataIfEnabled('Live');
        if (!empty($live)) {
            $controlServer = $live->controlServer;
            $controlServer = addLastSlash($controlServer);
            error_log("control.json.php: Got Live plugin controlServer={$controlServer}");
        } else {
            error_log("control.json.php: Live plugin not enabled or not available");
        }
    }
} elseif (file_exists($configFile)) {
    error_log("control.json.php: Config file exists, including it");
    include_once $configFile;
    error_log("control.json.php: Config loaded, webSiteRootURL=" . @$global['webSiteRootURL']);
    $streamerURL = $global['webSiteRootURL'];
    $live = AVideoPlugin::getObjectDataIfEnabled('Live');
    if (empty($live)) {
        error_log("control.json.php: ERROR - Live plugin not enabled");
        return false;
    }
    $controlServer = $live->controlServer;
    $controlServer = addLastSlash($controlServer);
    error_log("control.json.php: controlServer={$controlServer}");
} else {
    error_log("control.json.php: Config file NOT found");
}

// SECURITY: User-supplied streamerURL is intentionally NOT accepted.
// Allowing it would enable authentication bypass and SSRF via file_get_contents
// on an attacker-controlled host. streamerURL MUST come from the configuration
// file or be hard-coded in this file above.

error_log("Control.json.php start ".json_encode($_REQUEST));

$obj = new stdClass();
$obj->error = true;
$obj->msg = "";
$obj->streamerURL = $streamerURL;
$obj->token = $_REQUEST['token'];
$obj->command = $_REQUEST['command'];
$obj->app = $_REQUEST['app'];
$obj->name = $_REQUEST['name'];
$obj->response = "";
$obj->requestedURL = "";

if (!preg_match('/^live/i', $obj->app)) {
    $obj->app = 'live';
}

// check the token
if (empty($obj->token)) {
    $obj->msg = "Token is empty";
    error_log("Control.json.php ERROR {$obj->msg}");
    die(json_encode($obj));
}
if (empty($obj->command)) {
    $obj->msg = "command is empty";
    error_log("Control.json.php ERROR {$obj->msg}");
    die(json_encode($obj));
}
if (empty($obj->name)) {
    $obj->msg = "name is empty";
    error_log("Control.json.php ERROR {$obj->msg}");
    die(json_encode($obj));
}

$verifyTokenURL = "{$obj->streamerURL}plugin/Live/verifyToken.json.php?token={$obj->token}";

error_log("Control.json.php verifying token {$verifyTokenURL}");

$arrContextOptions=[
    "ssl"=>[
        "verify_peer"=>false,
        "verify_peer_name"=>false,
    ],
];

$content = file_get_contents($verifyTokenURL, false, stream_context_create($arrContextOptions));

error_log("Control.json.php verification respond content {$content}");
$json = json_decode($content);

if (empty($json)) {
    $obj->msg = "Could not verify token";
    error_log("Control.json.php ERROR {$obj->msg} ({$verifyTokenURL}) ");
    die(json_encode($obj));
} elseif (!empty($json->error)) {
    $obj->msg = "Token is invalid";
    error_log("Control.json.php ERROR {$obj->msg} ({$verifyTokenURL}) " . json_encode($json));
    die(json_encode($obj));
}
error_log("Control.json.php token is correct");
/*
ignore_user_abort(true);
ob_start();
header("Connection: close");
@header("Content-Length: " . ob_get_length());
ob_end_flush();
flush();
*/

switch ($obj->command) {
    case "record_start":
        //http://server.com/control/record/start|stop?srv=SRV&app=APP&name=NAME&rec=REC
        $obj->requestedURL = "{$controlServer}control/record/start?app={$obj->app}&name={$obj->name}&rec=video";
        $obj->response = @file_get_contents($obj->requestedURL);
        $obj->error = false;
        break;
    case "record_stop":
        //http://server.com/control/record/start|stop?srv=SRV&app=APP&name=NAME&rec=REC
        $obj->requestedURL = "{$controlServer}control/record/stop?app={$obj->app}&name={$obj->name}&rec=video";
        $obj->response = @file_get_contents($obj->requestedURL);
        $obj->error = false;
        break;
    case "drop_publisher":
        //http://server.com/control/drop/publisher|subscriber|client?srv=SRV&app=APP&name=NAME&addr=ADDR&clientid=CLIENTID
        $obj->requestedURL = "{$controlServer}control/drop/publisher?app={$obj->app}&name={$obj->name}";
        $obj->response = @file_get_contents($obj->requestedURL);
        $obj->error = false;
        break;
    case "is_recording":
        $tolerance = 10; // 10 seconds
        $obj->response = false;
        // check the last file change time, if is less then x seconds it is recording
        // Sanitize name to prevent path-traversal characters from escaping $record_path.
        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '', $obj->name);
        $files = glob("$record_path/{$safeName}*.flv");
        foreach ($files as $value) {
            // With the bundled record_suffix -%d-%b-%y-%T.flv, compare the entire stream name.
            // Keep the previous lookup for installations with a custom suffix.
            if (preg_match('/^(.+)-\d{2}-[A-Za-z]{3}-\d{2}-\d{2}:\d{2}:\d{2}\.flv$/D', basename($value), $recording)
                && $recording[1] !== $safeName) {
                continue;
            }
            if (time()<=filemtime($value)+$tolerance) {
                $obj->response = true;
                break;
            }
        }
        $obj->error = false;
        break;

    default:
        $obj->msg = "Command is invalid ($obj->command)";
        die(json_encode($obj));
        break;
}


error_log("Control.json.php finish " . json_encode($obj));
die(json_encode($obj));
