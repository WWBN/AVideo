<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('BTCPayments');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('BTCPayments', 'fab fa-bitcoin', array(
    'Btc_invoices' => array('fas fa-file-invoice-dollar', __('Invoices'), 'plugin/BTCPayments/View/Btc_invoices/index_body.php'),
    'Btc_payments' => array('fas fa-coins', __('Payments'), 'plugin/BTCPayments/View/Btc_payments/index_body.php'),
));
