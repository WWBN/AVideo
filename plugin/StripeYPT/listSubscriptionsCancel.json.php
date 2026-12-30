<?php
require_once '../../videos/configuration.php';
header('Content-Type: application/json');

if (!User::isLogged()) {
    forbiddenPage('Please login first');
}
$id = $_POST['id'] ?? '';
if (empty($id) || !is_string($id)) {
    forbiddenPage('Subscription not found');
}

$obj = new stdClass();
$obj->error = true;
$obj->msg = __('The subscription could not be canceled');

$stripe = AVideoPlugin::loadPlugin('StripeYPT');
// it checks the owner of the subscription (GHSA-5vrr-393p-4c2c)
$response = $stripe->cancelSubscriptions($id);
_error_log("listSubscriptionsCancel: subscription {$id} " . (empty($response) ? 'was not canceled' : 'canceled'));
if (!empty($response)) {
    $obj->error = false;
    $obj->msg = '';
    $users_id = User::isAdmin() ? intval($response->metadata->users_id ?? 0) : User::getId();
    $plans_id = intval($response->metadata->plans_id ?? 0);
    if (!empty($users_id) && !empty($plans_id) && AVideoPlugin::isEnabledByName('Subscription')) {
        $row = SubscriptionTable::getSubscription($users_id, $plans_id);
        if (!empty($row)) {
            SubscriptionTable::updateStripeCostumerId($row['id'], 'canceled');
        }
    } else {
        _error_log('listSubscriptionsCancel: plans_id or user not found');
    }
}
echo json_encode($obj);
