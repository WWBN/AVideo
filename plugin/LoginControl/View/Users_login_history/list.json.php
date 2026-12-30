<?php
require_once '../../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/LoginControl/Objects/logincontrol_history.php';
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
header('Content-Type: application/json');
if (!User::isAdmin()) {
    die('{"data": []}');
}
$rows = logincontrol_history::getAll();
$rows = AVideoEditor::addNames($rows);
$total = logincontrol_history::getTotal();
?>
{"data": <?php echo json_encode($rows); ?>, "draw": <?php echo intval($_REQUEST['draw'] ?? 0); ?>, "recordsTotal": <?php echo $total; ?>, "recordsFiltered": <?php echo $total; ?>}