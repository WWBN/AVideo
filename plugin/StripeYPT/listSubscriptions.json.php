<?php
require_once '../../videos/configuration.php';
header('Content-Type: application/json');

if (!User::isLogged()) {
    forbiddenPage('Please login first');
}

$status = $_REQUEST['status'] ?? '';
if (!is_string($status) || !array_key_exists($status, StripeYPT::getListSubscriptionsStatus())) {
    $status = 'active';
}
_session_write_close(); // Stripe can be slow, do not hold the other requests of this user

$response = array('error' => false, 'msg' => '', 'data' => array());
try {
    $stripe = AVideoPlugin::loadPlugin('StripeYPT');
    $users_id = User::getId();
    $subscriptions = User::isAdmin() ? $stripe->getAllSubscriptions($status) : $stripe->getAllSubscriptionsSearch($users_id, 0, $status);
    $hasPlans = AVideoPlugin::isEnabledByName('Subscription');
    foreach ($subscriptions->data as $subscription) {
        $row = StripeYPT::getListSubscriptionsRow($subscription, $hasPlans);
        if (User::isAdmin() || $row['users_id'] === $users_id) {
            $response['data'][] = $row;
        }
    }
} catch (\Throwable $th) {
    _error_log('listSubscriptions.json: ' . $th->getMessage(), AVideoLog::$ERROR);
    $response['error'] = true;
    $response['msg'] = __('Stripe did not return the subscriptions. Check the plugin keys and try again.');
}
echo _json_encode($response);
