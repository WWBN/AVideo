<?php

header('Content-Type: application/json');
$closeSessionEarlyIncludeConfig = 1;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
// The home page Shorts row: age-restricted shorts stay listed with the blurred image, like the other site rows
if (method_exists('AgeVerification', 'setBlurThumbnailsInJson')) {
    AgeVerification::setBlurThumbnailsInJson(true);
}

$ShortsObj = AVideoPlugin::getDataObjectIfEnabled("Shorts");
$videos = ['data'=>[], 'draw'=>0, 'recordsTotal'=>0, 'recordsFiltered'=>0];
if(!empty($ShortsObj)){
    $shortMaxDurationInSeconds = intval($ShortsObj->shortMaxDurationInSeconds);
    if(empty($shortMaxDurationInSeconds)){
        $shortMaxDurationInSeconds = 60;
    }

    $shortMinDurationInSeconds = intval($ShortsObj->shortMinDurationInSeconds);
    if(empty($shortMinDurationInSeconds)){
        $shortMinDurationInSeconds = 2;
    }

    $sort = @$_POST['sort'];
    $rowCount = @$_REQUEST['rowCount'];

    $videos['draw'] = getCurrentPage();

    //$_POST['sort']['created'] = 'DESC';
    $_POST['sort']['trending'] = 1;
    $_REQUEST['rowCount'] = 12;

    $videos['recordsTotal'] = Video::getTotalVideos(Video::SORT_TYPE_VIEWABLE, false, false, false, true, false,'audio_and_video', $shortMaxDurationInSeconds, $shortMinDurationInSeconds);
    //getAllVideos($status = Video::SORT_TYPE_VIEWABLE, $showOnlyLoggedUserVideos = false, $ignoreGroup = false, $videosArrayId = [], $getStatistcs = false, $showUnlisted = false, $activeUsersOnly = true, $suggestedOnly = false, $is_serie = null, $type = '', $max_duration_in_seconds=0, $min_duration_in_seconds=0) {
    $videos['data'] = Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, false, false, [], false, false, true, false, null, 'audio_and_video', $shortMaxDurationInSeconds, $shortMinDurationInSeconds);
    foreach ($videos['data'] as $key => $video) {
        // Public feed: rows carry the owner's joined users columns (GHSA-f6qq-wf89-hp83); the player only reads title/images/embedlink
        removeSensitiveUserFields($videos['data'][$key]);
        $images = object_to_array(Video::getImageFromFilename($video['filename'], $video['type']));
        $videos['data'][$key]['images'] = $images;
    }
    $videos['recordsFiltered'] = count($videos['data']);

    $_POST['sort'] = $sort;
    $_REQUEST['rowCount'] = $rowCount;

}
//var_dump($videos);exit;
echo _json_encode($videos);
