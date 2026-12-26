<?php

use ElephantIO\Client;
use ElephantIO\Engine\SocketIO\Version3X;

require_once dirname(__FILE__) . '/../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/YPTSocket/functions.php';
require_once $global['systemRootPath'] . 'objects/autoload.php';
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL & ~E_DEPRECATED);
if (!isCommandLineInterface()) {
    die();
}

_log('** Starting socket test **');

$_SERVER["HTTP_USER_AGENT"] = $AVideoStreamer_UA;
$socketobj = AVideoPlugin::getDataObject("YPTSocket");
$address = $socketobj->host;
$port = $socketobj->port;

if (!isPortOpen('127.0.0.1', $port)) {
    _log("Port {$port} is not open on localhost");
    die();
}else{
    _log("Sucess: Port {$port} is open on localhost");
}

if (!isDomainResolving($address)) {
    _log("Domain {$address} is not resolving");
    die();
}else{
    _log("Sucess: Domain {$address} is resolving");
}

if (!isPortOpen($address, $port)) {
    _log("Port {$port} is not open on {$address}");
    die();
}else{
    _log("Sucess: Port {$port} is open on {$address}");
}

checkSSL($address, $port);
checkSSL('127.0.0.1', $port);

_log("Testing Socket connection");

foreach (array_unique(array('localhost', '127.0.0.1', $address)) as $host) {
    _test_connection($host, $port);
}

function isPortOpen($host, $port) {
    $output = [];
    $result = null;
    exec("nc -zv " . escapeshellarg($host) . " " . intval($port) . " 2>&1", $output, $result);
    foreach ($output as $line) {
        _log($line);
    }
    return $result === 0;
}

function isDomainResolving($domain) {
    $output = [];
    $result = null;
    exec("nslookup " . escapeshellarg($domain) . " 2>&1", $output, $result);
    foreach ($output as $line) {
        _log($line);
    }
    return $result === 0;
}

// Node 61+ sends yptReady. Older versions only register the TESTING echo after accepting the token.
function waitForSocketReady($client, $token) {
    $now = hrtime(true);
    $second = 1_000_000_000;
    $deadline = $now + 10 * $second;
    $nextProbe = $now + $second;
    $probe = bin2hex(random_bytes(12));
    while ($now < $deadline && $client->isConnected()) {
        // ElephantIO wait() restarts its timeout on each unrelated broadcast.
        $packet = $client->drain(min(1, ($deadline - $now) / $second));
        if ($packet?->event === 'yptReady' || ($packet?->event === 'message'
            && ($packet->data['type'] ?? '') === SocketMessageType::TESTING && ($packet->data['msg'] ?? '') === $probe)) {
            return true;
        }
        if ($packet?->event === 'error') {
            return false;
        }
        $now = hrtime(true);
        if ($now >= $nextProbe && $now < $deadline) {
            $client->emit('message', [json_encode([
                'type' => SocketMessageType::TESTING,
                'msg' => $probe,
                'webSocketToken' => $token,
            ])]);
            $nextProbe = $now + $second;
        }
    }
    return false;
}

function _test_connection($host, $port) {
    $url = "https://{$host}:{$port}";
    try {
        $token = getEncryptedInfo(0, '', 'php');
        // Polling can consume yptReady during namespace negotiation, before we read it.
        $client = new Client(new Version3X("{$url}?webSocketToken={$token}&isCommandLine=1", array(
            'transport' => 'websocket',
            'context' => array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false))
        )));
        $client->connect();
        $ready = waitForSocketReady($client, $token);
        $client->disconnect();
        if ($ready) {
            _log("CONNECTION SUCCESS {$url}");
        } else {
            _log("CONNECTION FAIL {$url} the server did not confirm the connection");
        }
    } catch (\Throwable $th) {
        _log("CONNECTION FAIL {$url} " . $th->getMessage());
    }
}

function _log($msg) {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    ob_flush();
}

function checkSSL($host, $port) {
    $url = "https://{$host}:{$port}";
    _log("Checking SSL for {$url}");
    
    // Initialize a cURL session
    $ch = curl_init();
    
    // Set options for the cURL request
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    // Socket.IO does not answer HEAD / on this port. Stop after the TLS handshake.
    curl_setopt($ch, CURLOPT_CONNECT_ONLY, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); // verify SSL cert
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2); // verify if SSL matches hostname

    // Execute the request
    $response = curl_exec($ch);
    
    if ($response === false) {
        // Handle SSL error
        $error = curl_error($ch);
        _log("SSL issue detected: {$error}");
    } else {
        // SSL appears to be fine
        _log("SSL is valid for {$url}");
    }
    
    // Close the cURL session
    curl_close($ch);
}

