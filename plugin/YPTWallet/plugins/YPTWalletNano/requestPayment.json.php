<?php

header('Content-Type: application/json');
header('Cache-Control: no-store');

if (empty($global['systemRootPath'])) {
    $global['systemRootPath'] = '../../../../';
}
require_once $global['systemRootPath'] . 'videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';

if (!User::isLogged()) {
    forbiddenPage('Login required');
}
forbidIfIsUntrustedRequest('YPTWalletNano::requestPayment');
forbidIfNotPost();
forbidIfInvalidToken();

$obj = new stdClass();
$obj->error = true;
$obj->msg = __('Nano payments are not available right now. Please try again.');
if (empty(AVideoPlugin::loadPluginIfEnabled('YPTWallet'))) {
    die(json_encode($obj));
}
require_once $global['systemRootPath'] . 'plugin/YPTWallet/plugins/YPTWalletNano/YPTWalletNano.php';
if (!in_array('YPTWalletNano', YPTWallet::getEnabledPlugins(), true)) {
    die(json_encode($obj));
}
try {
    $id = YPTWalletNano::createQuote(User::getId(), is_string($_POST['value'] ?? null) ? $_POST['value'] : 0);
    $obj->error = false;
    $obj->msg = '';
    $obj->checkoutURL = "{$global['webSiteRootURL']}plugin/YPTWallet/plugins/YPTWalletNano/checkout.php?id={$id}";
} catch (\Throwable $th) {
    _error_log('YPTWalletNano::requestPayment failed: ' . $th->getMessage(), AVideoLog::$ERROR);
    // Node, rate and database errors stay in the log: the buyer gets the generic message.
    if ($th instanceof YPTWalletNanoUserError) {
        $obj->msg = $th->getMessage();
    }
}
die(json_encode($obj));
