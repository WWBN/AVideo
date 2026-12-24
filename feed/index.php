<?php

$global['ignoreUserMustBeLoggedIn'] = 1;
require_once '../videos/configuration.php';
require_once '../objects/video.php';
if (!empty($_REQUEST['program_id'])) {
    require_once '../plugin/PlayLists/PlayLists.php';
}
$global['ignoreUserMustBeLoggedIn'] = 1;
$_POST['sort']["created"] = "DESC";
$_POST['current'] = 1;
$_REQUEST['rowCount'] = getRowCount();

set_time_limit(300); // 5 minutes
ini_set('max_execution_time', 300);

$advancedCustom = AVideoPlugin::getDataObject('CustomizeAdvanced');

if(!empty($advancedCustom->disableFeeds)){
    forbiddenPage('Feeds are disabled');
}

if(empty($config)){
    require_once $global['systemRootPath'] . 'objects/configuration.php';
    $config = new AVideoConf();
}

$showOnlyLoggedUserVideos = false;
$title = $config->getWebSiteTitle();
$link = $global['webSiteRootURL'];
$author = $config->getContactEmail();
$logo = getURL("videos/userPhoto/logo.png");
$description = '';

$extraPluginFile = $global['systemRootPath'] . 'plugin/Customize/Objects/ExtraConfig.php';
if (file_exists($extraPluginFile) && AVideoPlugin::isEnabledByName("Customize")) {
    require_once $extraPluginFile;
    $ec = new ExtraConfig();
    $description = $ec->getDescription();
}

if (!empty($_GET['channelName'])) {
    $user = User::getChannelOwner($_GET['channelName']);
    $showOnlyLoggedUserVideos = $user['id'];
    $title = User::getNameIdentificationById($user['id']);
    // SECURITY REVIEW (2026-11-05): GHSA-6pmm-qqqq-fp8c reported that the About text of a password-protected
    // channel is shown here without the channel password — NOT a vulnerability / DO NOT FIX: since it was added
    // (93bf6d5e82) the channel password only gates the view/channel.php page; the channel's name, photo and public
    // videos stay listed site-wide, and the About text is public profile text, not PII or a credential.
    // If re-reported, see the triage in the advisory thread instead of re-patching.
    $about = User::getDescriptionById($user['id'], true);
    // do not disclose the channel owner's personal email to unauthenticated callers; keep the site contact email set above
    if (!isHTMLEmpty($about)) {
        $description = $about;
    }
    $link = User::getChannelLink($user['id']);
    $logo = User::getPhoto($user['id']);
}

// SECURITY REVIEW (2026-12-01): GHSA-p284-grf2-h276 reported that an admin's feed fetch caches scheduled/unlisted
// rows that are then served to anonymous callers — NOT a vulnerability / DO NOT FIX: the file cache path already
// includes an admin_/user_/notlogged_ directory (ObjectYPT::getCacheDir()) and the Cache plugin adds loggedType, so
// anonymous requests never read rows built with admin privileges; scheduled ('h') rows exist only in the admin cache.
// Those directories do not separate one logged-in user from another, so the key below also varies by viewer
// (user id and user groups, GHSA-g85h-vrv4-5vfg); anonymous callers still share one entry.
// If re-reported, see the full triage in the advisory thread instead of re-patching.
$cacheName = "feedCache" . md5(json_encode($_REQUEST));
if (AgeVerification::isEnabled()) {
    $cacheName .= AgeVerification::getCacheKeySuffix() . '_u' . User::getId();
}
// The rows depend on the viewer (user groups, own unlisted videos) and on the current playlist_id filter.
$cacheName .= '_' . getVideoListVisibilityCacheKey() . '_' . Video::getFeedFilterCacheKey();
$rows = ObjectYPT::getCache($cacheName, 0);
$feedRowsFromCache = !empty($rows);
if (empty($rows)) {
    // send $_REQUEST['catName'] to be able to filter by category
    $sort = @$_POST['sort'];
    if (empty($_REQUEST['program_id'])) {
        if (empty($_POST['sort'])) {
            $_POST['sort'] = array('created' => 'DESC');
        }
        $rows = Video::getAllVideos("viewable", $showOnlyLoggedUserVideos);
    } else {
        unset($_POST['sort']);
        $playlists_id = intval($_REQUEST['program_id']);
        $videosArrayId = PlayList::getVideosIdFromPlaylist($playlists_id);
        // do not widen visibility beyond the playlist's own videos; canSee() only authorizes the container, not its contents
        $rows = Video::getAllVideos("viewable", false, false, $videosArrayId, false, false);
        $rows = PlayList::sortVideos($rows, $videosArrayId);
    }
    $_POST['sort'] = $sort;
    ObjectYPT::setCache($cacheName, $rows);
} else {
    $rows = object_to_array($rows);
}
// Feeds carry direct media URLs, so leave out titles that require a mandatory playback group
// or a video password for everyone.
if (is_array($rows)) {
    foreach ($rows as $feedRowKey => $feedRow) {
        if ($feedRowsFromCache) {
            // Cached metadata may predate a password change or omit the presence flag.
            $feedVideo = Video::getVideoLight($feedRow['id'] ?? 0, true);
            if (empty($feedVideo)) {
                unset($rows[$feedRowKey]);
                continue;
            }
            $feedRow['video_password'] = $feedVideo['video_password'] ?? '';
        }
        if (PlaybackAccess::isRestricted($feedRow['id'] ?? 0) || !empty($feedRow['video_password'])) {
            unset($rows[$feedRowKey]);
        }
    }
    $rows = array_values($rows);
}


if (!empty($_REQUEST['program_id'])) {
    $playlists_id = intval($_REQUEST['program_id']);
    if (!PlayList::canSee($playlists_id, User::getId())) {
        forbiddenPage('Permission denied');
    }
    $pl = new PlayList($playlists_id);
    $videosArrayId = PlayList::getVideosIdFromPlaylist($playlists_id);
    $title = PlayLists::getNameOrSerieTitle($playlists_id);
    $link = PlayLists::getLink($playlists_id);
    // do not disclose the playlist owner's personal email to unauthenticated callers; keep the site contact email set above
    $description = PlayLists::getDescriptionIfIsSerie($playlists_id);
    //var_dump($videosArrayId);foreach ($rows as $value) {var_dump($value['id']);}exit;
}

if (empty($description)) {
    $description = $title;
}
// Output caches (including Roku movies) must match the filtered catalog, and must not
// reuse entries generated before password/playback restrictions were applied.
// Equal IDs can still produce different content, e.g. age-marked MRSS posters.
$feedCacheSuffix = md5($cacheName) . ':filtered:' . md5(json_encode(array_column((array) $rows, 'id')));
//var_dump($title, $cacheName, $_REQUEST);exit;
if (!empty($_REQUEST['roku'])) {
    include $global['systemRootPath'] . 'feed/roku.json.php';
} elseif (!empty($_REQUEST['rokuSearch'])) {
    include $global['systemRootPath'] . 'feed/roku.search.json.php';
} elseif (!empty($_REQUEST['vizio'])) {
    include $global['systemRootPath'] . 'feed/vizio.json.php';
} elseif (empty($_REQUEST['mrss'])) {
    include $global['systemRootPath'] . 'feed/rss.php';
} else {
    include $global['systemRootPath'] . 'feed/mrss.php';
}

// Plain-text fields (title, itunes:author, etc). Always used inside <![CDATA[ ]]>,
// so no entity-escaping is needed here - CDATA already protects &, < and >.
// html_entity_decode() runs first so text that is already HTML-encoded in the DB
// (e.g. "&lt;p&gt;") is not re-escaped into "&amp;lt;p&amp;gt;" further down.
function feedText($text) {
    if ($text === null || $text === '') {
        return '';
    }
    $decoded = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $plain = strip_tags(br2nl($decoded));
    $plain = str_replace('&nbsp;', ' ', $plain);
    // collapse repeated spaces/tabs/newlines (e.g. "Bible Study  on...") into a single space
    $plain = preg_replace('/\s+/u', ' ', $plain);
    // guard against a literal "]]>" ever closing the CDATA section early
    return trim(str_replace(']]>', ']]&gt;', $plain));
}

// Rich-text fields (episode/channel <description> and <itunes:summary>). Keeps the
// underlying HTML formatting (e.g. <p class="...">) but purifies it, since
// feed/rss-style.xsl prints it unescaped; see objects/feedDescriptionHTML.php.
function feedHtmlDescription($text) {
    global $global;
    require_once $global['systemRootPath'] . 'objects/feedDescriptionHTML.php';
    return feedDescriptionHTML($text, getCacheDir());
}
