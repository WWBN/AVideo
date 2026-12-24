<?php

require_once '../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/VideoTags/Objects/TagsTypes.php';
header('Content-Type: application/json');

$obj = new stdClass();
$obj->error = true;
$obj->msg = '';
$obj->tags_id = 0;
$obj->response = false;

if (empty($_REQUEST['encryptedIdAndUser'])) {
    $obj->msg = 'Encrypted info not found';
    die(json_encode($obj));
}

$decryptedIdAndUser = decryptString($_REQUEST['encryptedIdAndUser']);
$decryptedIdAndUser = empty($decryptedIdAndUser) ? null : json_decode($decryptedIdAndUser, true);

// Same answer when it does not decrypt and when it decrypts to something else, and never return what was decrypted:
// any other encryptString() value (e.g. the public globalToken) can be sent here (GHSA-h24h-wr68-cfw4).
if (!is_array($decryptedIdAndUser) || empty($decryptedIdAndUser['tags_id']) || empty($decryptedIdAndUser['users_id'])) {
    $obj->msg = 'Invalid encrypted info';
    die(json_encode($obj));
}

if ($decryptedIdAndUser['users_id'] !== User::getId()) {
    $obj->msg = 'users_id error';
    die(json_encode($obj));
}

$obj->tags_id = $decryptedIdAndUser['tags_id'];
$obj->users_id = User::getId();
$obj->notify = intval(@$_REQUEST['notify']);

if(!isset($_REQUEST['add'])){ //toggle
    if($obj->notify>=0){
        $obj->add = true;
    }else{
        $obj->isSubscribed = VideoTags::isUserSubscribed($obj->users_id, $obj->tags_id);
        $obj->add = empty($obj->isSubscribed);
    }
}else{
    $obj->add = !_empty($_REQUEST['add']);
}

if ($obj->add) {
    $obj->msg = 'Tag subscribed';
    $obj->response = Tags_subscriptions::subscribe($obj->tags_id, $obj->users_id, $obj->notify);
} else {
    $obj->msg = 'Tag unsubscribed';
    $obj->response = Tags_subscriptions::unsubscribe($obj->tags_id, $obj->users_id);
}
clearFirstPageCache();
//ObjectYPT::clearSessionCache();
//ObjectYPT::deleteAllSessionCache();
$obj->error = empty($obj->response);

die(json_encode($obj));
?>