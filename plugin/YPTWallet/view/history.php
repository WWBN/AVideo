<?php
require_once '../../../videos/configuration.php';

if (!User::isLogged()) {
    forbiddenPage('You can not do this');
}

// Only admins may open another user's history header, same rule as log.json.php (GHSA-cpjq-fvhr-pj69).
if (!empty($_GET['users_id']) && User::isAdmin()) {
    $users_id = intval($_GET['users_id']);
} else {
    $users_id = User::getId();
}
AVideoPlugin::loadPluginIfEnabled('YPTWallet');
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('YPTWallet', 'fas fa-history', array(
    'walletHistory' => array('fas fa-history', __('History'), function () use ($users_id) {
        global $global;
        AVideoEditor::printEditor(array(
            'name' => 'walletHistory',
            'url' => 'plugin/YPTWallet/view/',
            'endpoints' => array('list' => 'log.json.php?users_id=' . $users_id),
            'legacyResponse' => true,
            'serverSide' => true,
            'canDelete' => false,
            'actions' => !User::isAdmin() ? array() : array(
                'success' => array('fas fa-check', __('Confirm'), 'btn-success'),
                'pending' => array('fas fa-hourglass-half', __('Pending'), 'btn-default'),
                'canceled' => array('fas fa-times', __('Cancel'), 'btn-danger'),
            ),
            'columns' => array(
                'created' => __('Date'),
                'value' => array('title' => __('Amount'), 'text' => 'valueText', 'className' => 'content-editor-price'),
                'previous_wallet_balance' => array('title' => __('Previous Balance'), 'text' => 'previous_wallet_balance_formated'),
                'balance' => array('title' => __('Balance'), 'text' => 'balance_formated', 'orderable' => false),
                'type' => __('Type'),
                // the endpoint escapes what the user typed, the rest is markup of the plugin
                'description' => array('title' => __('Description'), 'type' => 'html', 'text' => 'information'),
                'status' => array('title' => __('Status'), 'options' => array('success' => __('Success'), 'pending' => __('Pending'), 'canceled' => __('Canceled'))),
            ),
        ));
        if (User::isAdmin()) {
            include __DIR__ . '/walletStatus.js.php';
        }
        if (AVideoPlugin::isEnabledByName('MonetizeUsers')) {
            include $global['systemRootPath'] . 'plugin/MonetizeUsers/View/report.php';
        }
    }),
), array(
    'title' => 'History',
    'actions' => '<img src="' . User::getPhoto($users_id) . '" class="img-circle" width="34" height="34" alt=""><strong>'
        . htmlspecialchars((string) User::getNameIdentificationById($users_id), ENT_QUOTES, 'UTF-8', false) . '</strong>',
));
