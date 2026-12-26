<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/LiveLinks/Objects/LiveLinksTable.php';
header('Content-Type: application/json');

$obj = new stdClass();
$obj->error = true;

$plugin = AVideoPlugin::loadPluginIfEnabled('LiveLinks');

if(!$plugin->canAddLinks()){
    $obj->msg = "You cant delete links";
    die(json_encode($obj));
}

$id = intval($_POST['id']);
$row = new LiveLinksTable($id);
if($row->getUsers_id() == User::getId() || User::isAdmin()){
    $obj->error = !$row->delete();
    if ($obj->error) {
        $obj->msg = __('Error on delete');
    }
}
die(json_encode($obj));
?>