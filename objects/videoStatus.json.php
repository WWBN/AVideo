<?php
error_reporting(0);
header('Content-Type: application/json');
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::canUpload() || empty($_POST['id'])) {
    die('{"error":"' . __("Permission denied") . '"}');
}
forbidIfIsUntrustedRequest('videoStatus');
if (!is_array($_POST['id'])) {
    $_POST['id'] = [$_POST['id']];
}

require_once 'video.php';

$id = 0;

$obj = new stdClass();
$obj->error = true;
$obj->status = [];
$obj->msg = '';

foreach ($_POST['id'] as $value) {
    $obj2 = new stdClass();
    $obj2->error = true;
    $obj2->videos_id = $value;
    $obj2->status = $_POST['status'];
    $obj2->msg = '';
    // false when the video keeps its old status, e.g. Video::setStatus() refused it because of the moderation rules
    $obj2->statusChanged = false;

    $v = new Video("", "", $value);
    if (empty($v)) {
        $obj2->msg = __("Video NOT Found");
        $obj->status[] = $obj2;
        continue;
    }
    if (!$v->userCanManageVideo() && !Permissions::canModerateVideos()) {
        $obj2->msg = __("You can not Manage This Video");
        $obj->status[] = $obj2;
        continue;
    }
    $obj2->statusChanged = $v->setStatus($_POST['status']) !== false && !empty($v->getId());
    $obj2->error = false;
    $obj->status[] = $obj2;
}

foreach ($obj->status as $value) {
    if ($value->error) {
        break;
    }
    $obj->error = false;
}

die(json_encode($obj));
