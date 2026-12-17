<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../videos/configuration.php';
if (!User::isLogged()) {
    forbiddenPage(__('Sign in to verify your age.'), true);
}
forbidIfNotPost();
if (!isGlobalTokenValid()) {
    forbiddenPage(__('Your session has expired. Reload this page and try again.'), true);
}
if (!AgeVerification::isEnabled() || AgeVerification::getSettings()->method !== AgeVerification::METHOD_DIDIT) {
    forbiddenPage(__('ID age verification is not enabled.'));
}
$action = $_POST['action'] ?? '';
if (!is_string($action) || !in_array($action, ['start', 'status'], true)) {
    http_response_code(400);
    echo json_encode(['error' => true, 'msg' => __('Invalid verification action.')]);
    exit;
}
require_once __DIR__ . '/AgeVerificationDidit.php';
if ($action === 'start') {
    $returnTo = $_POST['returnTo'] ?? '';
    if (is_string($returnTo) && !preg_match('/[\r\n\\\\]/', $returnTo) && isSafeRedirectURL($returnTo)
        && strpos($returnTo, '/plugin/CustomizeAdvanced/diditReturn.php') === false) {
        $_SESSION['diditAgeReturnTo'] = $returnTo;
    }
}
try {
    $response = AgeVerificationDidit::handle($action);
} catch (\Throwable $th) {
    _error_log('Didit age verification: ' . $th->getMessage(), AVideoLog::$ERROR);
    http_response_code(503);
    $response = ['error' => true, 'status' => 'required', 'msg' => __('We could not check your verification. Access remains locked. Please try again.')];
}
echo json_encode($response);
