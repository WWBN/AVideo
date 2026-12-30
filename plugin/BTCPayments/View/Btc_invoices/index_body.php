<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printEditor(array(
    'name' => 'Btc_invoices',
    'url' => 'plugin/BTCPayments/View/Btc_invoices/',
    'endpoints' => array('list' => 'listAll.json.php'),
    'deleteMessage' => __('Delete this invoice from the list? A payment that is still on its way will not be credited.'),
    'serverSide' => true,
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name', 'sub' => array('invoice_identification')),
        'amount_currency' => array('title' => __('Value'), 'type' => 'price'),
        'currency' => __('Currency'),
        'amount_btc' => __('BTC'),
        'status' => __('Status'),
        'created_php_time' => array('title' => __('Created'), 'type' => 'timestamp'),
    ),
));
