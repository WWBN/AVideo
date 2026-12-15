<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
User::loginFromRequestIfNotLogged();
// read-only from here on; release the session lock so it doesn't block other
// concurrent requests from the same browser session
_session_write_close();
header('Content-Type: application/json');
$start = microtime(true);

$TimeLogLimit = 1;
$timeLogName = TimeLogStart("videos.json.php");

$showOnlyLoggedUserVideos = true;
if (Permissions::canModerateVideos()) {
    $showOnlyLoggedUserVideos = false;
    // Management list: age-restricted videos stay listed (their watch pages still ask for the age).
    AgeVerification::setIncludeRestrictedInListings(true);
    // video manager "My videos" filter: a moderator may narrow the list to the videos they own
    if (!empty($_REQUEST['onlyMyVideos'])) {
        $showOnlyLoggedUserVideos = intval(User::getId());
    }
}
$showUnlisted = false;
$activeUsersOnly = true;
if (!empty($_REQUEST['showAll'])) {
    $showUnlisted = true;
    if (Permissions::canModerateVideos()) {
        $activeUsersOnly = false;
    }
}

TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);

$status = '';
if (!empty($_REQUEST['status'])) {
    if (!empty(Video::$statusDesc[$_REQUEST['status']])) {
        $status = $_REQUEST['status'];
    } else if($_REQUEST['status'] == Video::SORT_TYPE_PASSWORDPROTECTED){
        $status = Video::SORT_TYPE_PASSWORDPROTECTED;
    }
}
TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
//getAllVideos($status = Video::SORT_TYPE_VIEWABLE, $showOnlyLoggedUserVideos = false, $ignoreGroup = false, $videosArrayId = [], $getStatistcs = false, $showUnlisted = false, $activeUsersOnly = true, $suggestedOnly = false, $is_serie = null, $type = '', $max_duration_in_seconds = 0)
// video manager filters (suggested, audience, paid...): validated in Video::setManagerListFilters()
Video::setManagerListFilters(@$_REQUEST['managerFilter']);
try {
    // Match getAllVideos()' legacy string and DataTables search before counting.
    if (!empty($_GET['search'])) {
        $_POST['searchPhrase'] = is_array($_GET['search']) ? ($_GET['search']['value'] ?? '') : $_GET['search'];
    }
    // Row hydration can repair duration_in_seconds; count before that changes an Unknown match.
    $total = Video::getTotalVideos($status, $showOnlyLoggedUserVideos, true, $showUnlisted, $activeUsersOnly, false, @$_REQUEST['type']);
    resetCurrentPage();
    $videos = Video::getAllVideos($status, $showOnlyLoggedUserVideos, true, [], false, $showUnlisted, $activeUsersOnly, false, null, @$_REQUEST['type']);
    resetCurrentPage();
} finally {
    // Only for the two listings above, including when a caller catches a query exception.
    Video::setManagerListFilters([]);
}
TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);

$seriePlaylists = [];
$seriePlaylistsIds = [];
foreach ($videos as $video) {
    if (!empty($video['serie_playlists_id'])) {
        $seriePlaylistsIds[] = intval($video['serie_playlists_id']);
    }
}

$seriePlaylistsIds = array_values(array_unique(array_filter($seriePlaylistsIds)));
if (!empty($seriePlaylistsIds)) {
    $sql = "SELECT id, name FROM playlists WHERE id IN (" . implode(',', $seriePlaylistsIds) . ")";
    $res = sqlDAL::readSql($sql);
    $rows = sqlDAL::fetchAllAssoc($res);
    sqlDAL::close($res);
    foreach ($rows as $row) {
        $seriePlaylists[intval($row['id'])] = $row['name'];
    }
}

foreach ($videos as $key => $value) {
    /*
      $video = new Video('', '', $value['id']);
      $video->setStatus(Video::STATUS_ACTIVE);
      Video::clearCache($value['id']);continue;
     */
    unset($value['password'], $value['recoverPass']);
    $name = empty($value['name']) ? $value['user'] : $value['name'];
    $videos[$key]['creator'] = '<div class="pull-left"><img src="' . User::getPhoto($value['users_id']) . '" alt="User Photo" class="img img-responsive img-circle" style="max-width: 50px;"/></div><div class="commentDetails"><div class="commenterName"><strong>' . $name . '</strong>' . User::getEmailVerifiedIcon($value['users_id']) . ' <small>' . humanTiming(strtotime($value['videoCreation'])) . '</small></div></div>';
    $videos[$key]['next_video'] = [];
    $videos[$key]['description'] = @preg_replace('/[\x00-\x1F\x7F]/u', '', $videos[$key]['description']);
    $videos[$key]['title'] = @preg_replace('/[\x00-\x1F\x7F]/u', '', $videos[$key]['title']);
    $videos[$key]['clean_title'] = @preg_replace('/[\x00-\x1F\x7F]/u', '', $videos[$key]['clean_title']);
    $seriePlaylistsId = intval($videos[$key]['serie_playlists_id']);
    $videos[$key]['serie_playlist_name'] = $seriePlaylists[$seriePlaylistsId] ?? '';
    TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    $videos[$key]['typeLabels'] = Video::getVideoTypeLabels($videos[$key]['filename']);
    // TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    // $videos[$key]['type'] = Video::fixAudioTypeIfHasVideoFiles($videos[$key]['id']);
    TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    $videos[$key]['maxResolution'] = Video::getHigestResolution($videos[$key]['filename']);
    TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    if (!empty($videos[$key]['next_videos_id'])) {
        unset($_POST['searchPhrase']);
        $videos[$key]['next_video'] = Video::getVideo($videos[$key]['next_videos_id']);
    }
    TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    if ($videos[$key]['type'] == 'article') {
        $videos[$key]['videosURL'] = getVideosURLArticle($videos[$key]['filename']);
    } elseif ($videos[$key]['type'] == 'image') {
        $videos[$key]['videosURL'] = getVideosURLIMAGE($videos[$key]['filename']);
    } elseif ($videos[$key]['type'] == 'zip') {
        $videos[$key]['videosURL'] = getVideosURLZIP($videos[$key]['filename']);
    } elseif ($videos[$key]['type'] == 'pdf') {
        $videos[$key]['videosURL'] = getVideosURLPDF($videos[$key]['filename']);
    } elseif ($videos[$key]['type'] == 'audio') {
        TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
        $videos[$key]['videosURL'] = getVideosURLAudio($videos[$key]['filename']);
        TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
        Video::checkIfIsBroken($value['id']);
        TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    } else {
        TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
        $videos[$key]['videosURL'] = getVideosURL($videos[$key]['filename']);
        TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
        Video::checkIfIsBroken($value['id']);
        TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
    }
    unset($videos[$key]['password'], $videos[$key]['recoverPass']);
    // defense-in-depth: moderators are trusted staff and may see the joined owner's PII, but a non-moderator must not, regardless of the showOnlyLoggedUserVideos scoping above
    if (!Permissions::canModerateVideos()) {
        removeSensitiveUserFields($videos[$key]);
        // next_video may belong to another user (GHSA-f6qq-wf89-hp83)
        if (!empty($videos[$key]['next_video']) && is_array($videos[$key]['next_video'])) {
            removeSensitiveUserFields($videos[$key]['next_video']);
        }
    }
}

TimeLogEnd($timeLogName, __LINE__, $TimeLogLimit);
$obj = new stdClass();
$obj->users_id = User::getId();
$obj->showAll = @$_REQUEST['showAll'];
$obj->catName = @$_REQUEST['catName'];
$obj->current = getCurrentPage();
$obj->rowCount = getRowCount();
$obj->total = $total;
$obj->rows = $videos;
$obj->status = $status;
$obj->process_duration = microtime(true)-$start;

die(_json_encode($obj));
exit;
