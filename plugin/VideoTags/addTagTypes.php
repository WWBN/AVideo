<?php
header('Content-Type: application/json');
require_once '../../videos/configuration.php';
// Not a .json.php, so autoCSRFGuard() does not cover it (GHSA-qc8q-rjgg-69v6).
forbidIfIsUntrustedRequest('VideoTags/addTagTypes.php');
require_once $global['systemRootPath'] . 'plugin/VideoTags/Objects/TagsTypes.php';

$obj = new stdClass();
$obj->error = true;
$obj->msg = "";
                                                
if(!User::isAdmin()){
    $obj->msg = "You cant do this";
    die(json_encode($obj));
}

$o = new TagsTypes(@$_POST['campId']);
$o->setName($_POST['name']);

if($id = $o->save()){
    $obj->error = false;
}

echo json_encode($obj);
