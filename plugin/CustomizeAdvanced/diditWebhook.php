<?php
// Server callback: no browser session is used as authority. Verify the full body before any operation.
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../videos/configuration.php';
require_once __DIR__ . '/AgeVerificationDidit.php';
forbidIfNotPost();
$raw = file_get_contents('php://input', false, null, 0, 1048577);
$config = AgeVerificationDidit::getConfig();
if (strlen($raw) > 1048576 || !AgeVerification::isEnabled()
    || AgeVerification::getSettings()->method !== AgeVerification::METHOD_DIDIT
    || !AgeVerificationDidit::validWebhook($raw, $_SERVER, $config['secret'])) {
    http_response_code(401);
    echo json_encode(['error' => true]);
    exit;
}
try {
    if (empty($_SERVER['HTTP_X_DIDIT_TEST_WEBHOOK'])) {
        AgeVerificationDidit::webhook(json_decode($raw, true));
    }
    echo json_encode(['error' => false]);
} catch (\Throwable $th) {
    _error_log('Didit webhook: ' . $th->getMessage(), AVideoLog::$ERROR);
    http_response_code(503); // Ask Didit to retry; never acknowledge a failed save or purge.
    echo json_encode(['error' => true]);
}
