<?php

header('Content-Type: application/json');

if (empty($global['systemRootPath'])) {
    $global['systemRootPath'] = '../../../../';
}
require_once $global['systemRootPath'] . 'videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';

$plugin = AVideoPlugin::loadPluginIfEnabled("PayPalYPT");
$pluginS = AVideoPlugin::loadPluginIfEnabled("YPTWallet");
$objS = $pluginS->getDataObject();

$obj= new stdClass();
$obj->error = true;
$obj->msg = '';

$invoiceNumber = uniqid();

//$params = array('total'=>$total, 'currency'=>$currency, 'frequency'=>$frequency, 'interval'=>$interval, 'name'=>$name, 'json'=>$json, 'trialDays'=>$trialDays);

if(empty($_REQUEST['hash'])){
    $obj->msg = 'Hash is empty';
    die(json_encode($obj));
}

$json = decryptString($_REQUEST['hash']);
$json = empty($json) ? null : _json_decode($json);

// Same answer when it does not decrypt and when it decrypts to something else, otherwise the response tells whether
// any ciphertext has valid padding (GHSA-h24h-wr68-cfw4)
if(!is_object($json) || !is_numeric($json->total ?? null) || empty(floatval($json->total))
    || !isset($json->currency, $json->frequency, $json->interval)
    || !property_exists($json, 'name') || !property_exists($json, 'json')
    || !property_exists($json, 'trialDays') || !property_exists($json, 'addFunds_Success')){
    $obj->msg = 'Invalid hash';
    die(json_encode($obj));
}

//setUpSubscriptionV2($total = '1.00', $currency = "USD", $frequency = "Month", $interval = 1, $name = '', $json = '', $trialDays = 0)
$payment = $plugin->setUpSubscriptionV2($json->total, $json->currency, $json->frequency, $json->interval, $json->name, $json->json, $json->trialDays);
if (!empty($payment)) {
    $obj->error = false;
    $obj->approvalLink = $payment->getApprovalLink();
    YPTWallet::setAddFundsSuccessRedirectURL($json->addFunds_Success);
}
die(json_encode($obj));