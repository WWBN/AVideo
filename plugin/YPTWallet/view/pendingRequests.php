<?php
require_once '../../../videos/configuration.php';

if (!User::isAdmin()) {
    forbiddenPage('You can not do this');
}
AVideoPlugin::loadPluginIfEnabled('YPTWallet');
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('YPTWallet', 'fas fa-hourglass-half', array(
    'pendingRequests' => array('fas fa-hourglass-half', __('Pending Requests'), function () {
        AVideoEditor::printEditor(array(
            'name' => 'walletPending',
            'url' => 'plugin/YPTWallet/view/',
            'endpoints' => array('list' => 'pendingRequests.json.php'),
            'legacyResponse' => true,
            'serverSide' => true,
            'canDelete' => false,
            'order' => array(array(4, 'desc')),
            'actions' => array(
                'success' => array('fas fa-check', __('Confirm'), 'btn-success'),
                'canceled' => array('fas fa-times', __('Cancel'), 'btn-danger'),
            ),
            'columns' => array(
                'user' => array('title' => __('User'), 'type' => 'main', 'orderable' => false),
                'type' => __('Type'),
                'value' => array('title' => __('Value'), 'text' => 'valueText', 'className' => 'content-editor-price'),
                // the endpoint escapes what the user typed, the rest is markup of the plugin
                'description' => array('title' => __('Description'), 'type' => 'html', 'text' => 'information'),
                'created' => __('Date'),
            ),
        ));
        include __DIR__ . '/walletStatus.js.php';
    }),
), array('title' => 'Pending Requests'));
