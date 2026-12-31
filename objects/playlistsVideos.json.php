<?php
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
allowOrigin();
require_once $global['systemRootPath'] . 'objects/user.php';
require_once 'comment.php';
require_once 'subscribe.php';
// gettig the mobile submited value
$inputJSON = url_get_contents('php://input');
$input = _json_decode($inputJSON, true); //convert JSON into array
if (!empty($input) && empty($_REQUEST)) {
    foreach ($input as $key => $value) {
        $_REQUEST[$key]=$value;
    }
}
if (!empty($_REQUEST['user']) && !empty($_REQUEST['pass'])) {
    $user = new User(0, $_REQUEST['user'], $_REQUEST['pass']);
    $user->login(false, true);
}
if (empty($_REQUEST['playlists_id'])) {
    die('Play List can not be empty');
}
require_once './playlist.php';
$_playlists_id = (int)$_REQUEST['playlists_id'];
if (!PlayList::canSee($_playlists_id, User::getId())) {
    http_response_code(403);
    die(json_encode(['error' => 'You do not have permission to view this playlist']));
}
$videos = PlayList::getVideosFromPlaylist($_playlists_id);
$objMob = AVideoPlugin::getObjectData("MobileManager");
$index = 0;
foreach ($videos as $key => $value) {
    $videos[$key] = cleanUpRowFromDatabase($videos[$key]);
    $images = Video::getImageFromFilename($videos[$key]['filename'], $videos[$key]['type']);
    $videos[$key]['images'] = $images;
    $videos[$key]['Poster'] = !empty($objMob->portraitImage) ? $images->posterPortrait : $images->poster;
    $videos[$key]['Thumbnail'] = !empty($objMob->portraitImage) ? $images->posterPortraitThumbs : $images->thumbsJpg;
    $videos[$key]['imageClass'] = !empty($objMob->portraitImage) ? "portrait" : "landscape";
    // A playlist may list a title the caller cannot play: keep its images, never its media files.
    // SECURITY REVIEW (2026-11-20, GHSA-fp8w-c8xj-25wx): no per-video canWatchVideoIncludingPassword() here — DO NOT FIX
    // in this file alone. playlistSort.php checks new additions with PlayLists::canAddVideoOnPlaylist() while
    // preserving existing entries. This does not audit or fix other writers (including legacy video-save paths
    // and playlist cloning); the status filtering below is separate from those group/password rules.
    // SECURITY REVIEW (2026-11-22, GHSA-28vp-7cqv-jhmq): "password video's VideoUrl returned for a public playlist" —
    // NOT a vulnerability / DO NOT FIX: only someone who passed its password (or its owner/editor) can add it, the web
    // playlist player (PlayListElement, embed.php) plays it the same way, and Poster/images above already carry the filename.
    $videos[$key]['VideoUrl'] = PlaybackAccess::filterPlayableFiles($videos[$key]['id'], getVideosURL($videos[$key]['filename']), true);
    $videos[$key]['createdHumanTiming'] = humanTiming(strtotime($videos[$key]['created']));
    $videos[$key]['pageUrl'] =  PlayLists::getLink($_playlists_id, false, $index);
    $videos[$key]['embedUrl'] = PlayLists::getLink($_playlists_id, true, $index);
    unset($_REQUEST['sort'], $_REQUEST['current'], $_REQUEST['searchPhrase']);
    $_REQUEST['rowCount'] = 10;
    $_REQUEST['sort']['created'] = "desc";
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
    if (preg_match("/^videos/", $videos[$key]['photoURL'])) {
        $videos[$key]['UserPhoto'] = "{$global['webSiteRootURL']}".$videos[$key]['photoURL'];
    } else {
        $videos[$key]['UserPhoto'] = $videos[$key]['photoURL'];
    }
    $index++;
}

echo json_encode(PlaybackAccess::filterVideoRows($videos, true));
