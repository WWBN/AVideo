<?php
/**
 * Age gate answer (view/ageVerification/gateCard.php -> view/js/ageVerification.js).
 * Saves the result for the current visitor only (a cookie and, for a signed-in viewer without one, the
 * profile birth date). Cross-site posts are refused by autoCSRFGuard(), like every *.json.php.
 */
header('Content-Type: application/json');
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once dirname(__FILE__) . '/../videos/configuration.php';
}
forbidIfNotPost();

$response = ['error' => true, 'msg' => '', 'status' => AgeVerification::STATUS_REQUIRED];
try {
    $response = AgeVerification::processVerificationRequest($_POST);
} catch (\Throwable $th) {
    $response['msg'] = __('Something went wrong. Please try again.');
    _error_log('ageVerification.json.php ' . $th->getMessage(), AVideoLog::$ERROR);
}
echo json_encode($response);
