<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
_session_write_close();
require_once $global['systemRootPath'] . 'objects/video.php';
require_once $global['systemRootPath'] . 'objects/comment.php';
require_once $global['systemRootPath'] . 'objects/subscribe.php';
require_once $global['systemRootPath'] . 'objects/functions.php';
allowOrigin();
header('Content-Type: application/json');
if (empty($_POST['current']) && !empty($_GET['current'])) {
    $_POST['current'] = $_GET['current'];
}
if (empty($_POST['rowCount']) && !empty($_GET['rowCount'])) {
    $_REQUEST['rowCount'] = $_GET['rowCount'];
}
if (empty($_POST['sort']) && !empty($_GET['sort'])) {
    $_POST['sort'] = $_GET['sort'];
}
if (empty($_POST['searchPhrase']) && !empty($_GET['searchPhrase'])) {
    $_POST['searchPhrase'] = $_GET['searchPhrase'];
}
if (!empty($_GET['user']) && !empty($_GET['pass'])) {
    $user = new User(0, $_GET['user'], $_GET['pass']);
    $user->login(false, true);
}

$objMob = AVideoPlugin::getObjectData("MobileManager");
$ignoreGroup = !isToHidePrivateVideos();
if (!empty($random)) {
    $video = Video::getVideo("", Video::SORT_TYPE_VIEWABLENOTUNLISTED, $ignoreGroup, false, true);
    if (empty($video)) {
        $video = Video::getVideo("", Video::SORT_TYPE_VIEWABLENOTUNLISTED, $ignoreGroup, true);
    }
    $videos = empty($video) ? [] : [$video];
    $total = count($videos);
} elseif ($objMob->netflixStyle) {
    $videos = Video::getAllVideos(Video::SORT_TYPE_VIEWABLENOTUNLISTED, false, $ignoreGroup);
    $total = Video::getTotalVideos(Video::SORT_TYPE_VIEWABLENOTUNLISTED, false, $ignoreGroup);
} else {
    $videos = Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, false, $ignoreGroup);
    $total = Video::getTotalVideos(Video::SORT_TYPE_VIEWABLE, false, $ignoreGroup);
}

foreach ($videos as $key => $value) {
    unset($videos[$key]['password'], $videos[$key]['recoverPass']);
    // unauthenticated endpoint - never leak the joined owner's PII (email, lastLogin, etc)
    removeSensitiveUserFields($videos[$key]);
    $images = Video::getImageFromFilename($videos[$key]['filename'], $videos[$key]['type']);
    $videos[$key]['images'] = $images;
    $videos[$key]['Poster'] = !empty($objMob->portraitImage) ? $images->posterPortrait : $images->poster;
    $videos[$key]['Thumbnail'] = !empty($objMob->portraitImage) ? $images->posterPortraitThumbs : $images->thumbsJpg;
    $videos[$key]['imageClass'] = !empty($objMob->portraitImage) ? "portrait" : "landscape";
    $canWatch = canWatchVideoIncludingPassword($value['id']);
    $videos[$key]['VideoUrl'] = $canWatch ? getVideosURL($videos[$key]['filename']) : [];
    if (!$canWatch) {
        $videos[$key]['videoLink'] = '';
        $videos[$key]['videoDownloadedLink'] = '';
    }
    $videos[$key]['createdHumanTiming'] = humanTiming(strtotime($videos[$key]['created']));
    $videos[$key]['pageUrl'] = "{$global['webSiteRootURL']}video/" . $videos[$key]['clean_title'];
    $videos[$key]['embedUrl'] = "{$global['webSiteRootURL']}videoEmbed/" . $videos[$key]['clean_title'];
    unset($_POST['sort'], $_POST['current'], $_POST['searchPhrase']);
    $_REQUEST['rowCount'] = 10;
    $_POST['sort']['created'] = "desc";
    // Match get_api_comment(): group restrictions apply, a video password alone does not hide comments (GHSA-cj8c-xh77-c6mp).
    $videos[$key]['comments'] = User::canWatchVideo($videos[$key]['id'], null, true) ? Comment::getAllComments($videos[$key]['id']) : [];
    $videos[$key]['commentsTotal'] = Comment::getTotalComments($videos[$key]['id']);
    $videos[$key]['comments'] = Comment::addExtraInfo($videos[$key]['comments']);
    $videos[$key]['subscribers'] = Subscribe::getTotalSubscribes($videos[$key]['users_id']);

    $videos[$key]['firstVideo'] = '';
    foreach ($videos[$key]['VideoUrl'] as $value2) {
        if ($value2["type"] === 'video') {
            $videos[$key]['firstVideo'] = $value2["url"];
            break;
        }
    }
    $videos[$key]['UserPhoto'] = User::getPhoto($videos[$key]['users_id']);
}

$obj = new stdClass();
$obj->current = $_POST['current'];
$obj->rowCount = $_POST['rowCount'];
$obj->total = $total;
$obj->videos = $videos;
echo json_encode($obj);
//AVideoPlugin::getEnd();
