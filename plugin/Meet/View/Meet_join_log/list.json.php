<?php
require_once '../../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/Meet/Objects/Meet_join_log.php';
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
header('Content-Type: application/json');

if (!User::isAdmin()) {
    die(json_encode(['error' => true, 'msg' => "You can't do this"]));
}

$rows = Meet_join_log::getAll();
$rows = AVideoEditor::addNames($rows);
$total = Meet_join_log::getTotal();
?>
{"data": <?php echo json_encode($rows); ?>, "draw": <?php echo intval($_REQUEST['draw'] ?? 0); ?>, "recordsTotal": <?php echo $total; ?>, "recordsFiltered": <?php echo $total; ?>}
