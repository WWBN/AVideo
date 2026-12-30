<?php
require_once '../../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/BTCPayments/Objects/Btc_invoices.php';
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
header('Content-Type: application/json');

if (!User::isAdmin()) {
    forbiddenPage('Admin only', true);
}

$rows = AVideoEditor::addNames(Btc_invoices::getAll());
$total = Btc_invoices::getTotal();

$response = array(
    'data' => $rows,
    'draw' => intval($_REQUEST['draw'] ?? 0),
    'recordsTotal' => $total,
    'recordsFiltered' => $total,
);
echo _json_encode($response);
?>
