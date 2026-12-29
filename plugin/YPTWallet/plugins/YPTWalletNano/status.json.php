<?php

header('Content-Type: application/json');
header('Cache-Control: no-store');

if (empty($global['systemRootPath'])) {
    $global['systemRootPath'] = '../../../../';
}
require_once $global['systemRootPath'] . 'videos/configuration.php';

if (!User::isLogged()) {
    forbiddenPage('Login required');
}
forbidIfNotPost();
forbidIfInvalidToken();

$response = ['error' => true, 'msg' => __('An error occurred')];
if (empty(AVideoPlugin::loadPluginIfEnabled('YPTWallet'))) {
    die(json_encode($response));
}
require_once $global['systemRootPath'] . 'plugin/YPTWallet/plugins/YPTWalletNano/YPTWalletNano.php';
$quote = YPTWalletNano::getQuote(intval($_POST['id'] ?? 0), User::getId());
if (empty($quote)) {
    forbiddenPage('Checkout not found');
}
try {
    $response['status'] = YPTWalletNano::check($quote, User::getId());
    if ($response['status'] === 'paid') {
        // The session may have cached the old balance.
        ObjectYPT::deleteAllSessionCache();
    }
    $response['error'] = false;
    $response['msg'] = '';
} catch (\Throwable $th) {
    // The node could not be read: nothing is decided, the page asks again.
    _error_log("YPTWalletNano status {$quote['id']}: " . $th->getMessage(), AVideoLog::$WARNING);
    $response['error'] = false;
    $response['msg'] = '';
    // The quote's own deadline still applies: an expired quote is never shown as payable.
    $response['status'] = time() > YPTWalletNano::shownUntil($quote) ? 'expired' : 'waiting';
    $response['retry'] = true;
}
echo json_encode($response);
