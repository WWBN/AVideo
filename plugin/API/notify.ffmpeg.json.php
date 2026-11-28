<?php
$configFile = __DIR__ . '/../../videos/configuration.php';
require_once $configFile;
header('Content-Type: application/json');

// Validate required parameters
if (empty($_REQUEST['notifyCode']) || empty($_REQUEST['notify'])) {
    forbiddenPage('Missing required parameters');
}

$notify = json_decode($_REQUEST['notify'], true);

// notifyCode is the HMAC token minted by getFFMPEGNotifyCode() in buildFFMPEGRemoteURL() and must be
// recent. It is no longer encryptString(time()), which any streamer could mint through the API key_v3
// value (GHSA-4jfq-4x9v-jhxq).
define('NOTIFY_FFMPEG_MAX_AGE', 86400); // encoding jobs can be long-running

if (empty($notify) || !isFFMPEGNotifyCodeValid($_REQUEST['notifyCode'], NOTIFY_FFMPEG_MAX_AGE)) {
    forbiddenPage('Invalid parameters');
}

_error_log("notify.ffmpeg start " . json_encode($_REQUEST));

// Process video file and callback
$response = processNotifyVideoFile($notify);
$callback = decryptString($_REQUEST['callback'] ?? '');
if (!empty($callback)) {
    $result = processFFMPEGCallback($callback, $notify);
    if ($result) $response['callbackResult'] = $result;
}

echo json_encode($response, JSON_PRETTY_PRINT);
