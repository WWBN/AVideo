<?php
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

header('Content-Type: application/json');

$obj = new stdClass();
$obj->videos_id = '';
$obj->poster = '';
$obj->sources = '';
$obj->url = '';
$obj->friendly = '';
$obj->embed = '';
$obj->sprits = '';
$obj->nextURL = '';
$obj->nextURLEmbed = '';
$obj->error = true;
$obj->msg = '';
if (empty($_GET['url'])) {
    $obj->msg = "empty URL";
    die(json_encode($obj));
}
$obj->url = $_GET['url'];
$obj->vtt = [];

$patternURL = addcslashes($global['webSiteRootURL'], "/");
$obj->videos_id = getVideoIDFromURL($obj->url);

if (empty($obj->videos_id)) {
    $obj->msg = "videos_id NOT found";
    die(json_encode($obj));
}

$video = Video::getVideo($obj->videos_id);

if (empty($video['filename'])) {
    $obj->msg = "Video Not found";
    die(json_encode($obj));
}
if ($video['type'] !== 'video' && $video['type'] !== 'audio') {
    $obj->msg = "Must be a video [{$video['type']}]";
    die(json_encode($obj));
}

$obj->error = false;

$obj->friendly = Video::getURLFriendly($obj->videos_id);
$obj->embed = Video::getURLFriendly($obj->videos_id, true);
// Video::getVideo() does not check video_password: like the watch page (CustomizeUser::getModeYouTube()),
// a password-protected video's sources need its password (GHSA-qfhq-f5r9-5p84). The metadata stays.
$customizeUserPlugin = AVideoPlugin::loadPluginIfEnabled('CustomizeUser');
$videoPasswordIsGood = empty($customizeUserPlugin) || empty($customizeUserPlugin->getDataObject()->userCanProtectVideosWithPassword)
    || CustomizeUser::videoPasswordIsGood($video['id']);
$obj->sources = (PlaybackAccess::isAllowed($video['id']) && $videoPasswordIsGood) ? getSources($video['filename'], true) : [];
$obj->poster = "{$global['webSiteRootURL']}videos/{$video['filename']}.jpg";
$obj->sprits = "{$global['webSiteRootURL']}videos/{$video['filename']}_thumbsSprit.jpg";
$obj->title = $video['title'];
$obj->userPhoto = User::getPhoto($video['users_id']);

// next_id is set only when the next video passes this user's status/group SQL (Video::getVideo()).
if (!empty($video['next_id'])) {
    $obj->nextURL = Video::getURLFriendly($video['next_id']);
    $obj->nextURLEmbed = Video::getURLFriendly($video['next_id'], true);
} else {
    $catName = @$_REQUEST['catName'];
    $cat = new Category($video['categories_id']);
    $_REQUEST['catName'] = $cat->getClean_name();
    $next_video = Video::getVideo('', Video::SORT_TYPE_VIEWABLE, false, true);
    $_REQUEST['catName'] = $catName;
    if (!empty($next_video['id'])) {
        $obj->nextURL = Video::getURLFriendly($next_video['id']);
        $obj->nextURLEmbed = Video::getURLFriendly($next_video['id'], true);
    }
}

if (function_exists('getVTTTracks')) {
    $obj->vtt = getVTTTracks($video['filename'], true);
}

die(json_encode($obj));
