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
    'name' => 'Btc_payments',
    'url' => 'plugin/BTCPayments/View/Btc_payments/',
    'deleteMessage' => __('Delete this payment from the list? The credit already given stays in the wallet.'),
    'serverSide' => true,
    'columns' => array(
        'id' => __('#'),
        'btc_invoices_id' => __('Invoice #'),
        'transaction_identification' => array('title' => __('Transaction'), 'type' => 'main', 'sub' => array('store')),
        'amount_received_btc' => __('BTC'),
        'confirmations' => __('Confirmations'),
        'created_php_time' => array('title' => __('Created'), 'type' => 'timestamp'),
    ),
));
