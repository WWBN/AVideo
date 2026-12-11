<?php
//error_reporting(0);
header('Content-Type: application/json');
if (empty($global['systemRootPath'])) {
    $global['systemRootPath'] = '../';
}
require_once $global['systemRootPath'] . 'videos/configuration.php';

if (!Permissions::canAdminVideos()) {
    forbiddenPage('Permission denied');
}

$obj = new stdClass();

$obj->error = true;
$obj->msg = '';
$obj->responses = array();

$videosList = Video::normalizeOrderList(isset($_REQUEST['videos']) ? $_REQUEST['videos'] : array());
if (Video::saveOrderList($videosList)) {
    // listings are cached; without this the new order shows up only when the cache expires
    $videosListCache = new VideosListCacheHandler();
    $videosListCache->deleteCache();
    clearCache(true);
    $obj->error = false;
    $obj->responses = array_fill(0, count($videosList), true);
    $obj->total = count($videosList);
    $obj->msg = __('Video order saved');
} else {
    $obj->msg = __('The video order could not be saved, nothing was changed. Please try again.');
}
echo json_encode($obj);
