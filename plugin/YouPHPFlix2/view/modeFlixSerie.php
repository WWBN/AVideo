<?php
global $global, $config;

$playlists_id = intval(@$_REQUEST['playlists_id']);

if (empty($playlists_id)) {
    die('Playlist ID is empty');
}

if (!isset($global['systemRootPath'])) {
    require_once '../../../videos/configuration.php';
}
_session_write_close();
require_once $global['systemRootPath'] . 'objects/playlist.php';

// GHSA-mvgf-pqvr-74cf: same playlist check as plugin/PlayLists/embed.php and API::canSeeSeriePlaylist(). This file runs
// even when YouPHPFlix2 is disabled, so this check is the gate. Not forbiddenPage(): for a guest it redirects to the
// login page, and the caller (jQuery .load() in view/js/script.js) would insert that whole page into the tile.
if (!User::isAdmin() && !PlayList::canSee($playlists_id, User::getId())) {
    _error_log("modeFlixSerie.php: playlists_id={$playlists_id} refused for users_id=" . User::getId(), AVideoLog::$SECURITY);
    http_response_code(403);
    die(__('You cannot see this playlist'));
}

$video = Video::getVideoFromSeriePlayListsId($playlists_id);
if (empty($video)) {
    die('Video from playlist is empty ' . $playlists_id);
}

if (empty($_REQUEST['uid'])) {
    $uid = uniqid();
} else {
    $uid = preg_replace('/[^a-z0-0_]/i', '', $_REQUEST['uid']);
}
/*
 * If enable the cache the javascript fails due the uuid
  $uid = '{serie_uid}';

  $cacheName = "modeFlixSerie" . md5(json_encode($_GET)) . User::getId();
  $cache = ObjectYPT::getCache($cacheName, 600);
  if (!empty($cache)) {
  echo str_replace('{serie_uid}', uniqid(), $cache);
  return false;
  }
  ob_start();
 *
 */
$obj = AVideoPlugin::getObjectData("YouPHPFlix2");

//if ($obj->PlayList) {
$dataFlickirty = new stdClass();
$dataFlickirty->wrapAround = true;
$dataFlickirty->pageDots = !empty($obj->pageDots);
$dataFlickirty->lazyLoad = true;
$dataFlickirty->fade = true;
$dataFlickirty->setGallerySize = false;
$dataFlickirty->cellAlign = 'left';
$dataFlickirty->groupCells = true;
if ($obj->PlayListAutoPlay) {
    $dataFlickirty->autoPlay = 10000;
    $dataFlickirty->wrapAround = true;
} else {
    $dataFlickirty->wrapAround = true;
}
$videos = PlayList::getAllFromPlaylistsID($playlists_id);

if (empty($videos)) {
?>
    <div class="alert alert-info text-center" role="alert">
        <h4><?php echo __('No videos in this playlist yet'); ?>!</h4>
        <p><?php echo __('Please come back later'); ?>.</p>
    </div>
<?php
    return;
}

$uidFlickirty = uniqid();
?>
<div class="row topicRow" id="<?php echo $uidFlickirty; ?>-Flickirty">
    <!-- Serie -->
    <?php
    $rowPlayListLink = PlayLists::getLink($playlists_id);
    $rowPlayListLinkEmbed = PlayLists::getLink($playlists_id, true);
    include $global['systemRootPath'] . 'plugin/YouPHPFlix2/view/row.php';
    unset($rowPlayListLink);
    unset($rowPlayListLinkEmbed);
    ?>
</div>
<script>
    startModeFlix('#<?php echo $uidFlickirty; ?>-Flickirty ');
</script>
<?php
$rowLinkType = '';
$rowlink = false;
$rowlinkEmbed = false;
//}
/*
  $cache = ob_get_clean();

  ObjectYPT::setCache($cacheName, $cache);

  echo str_replace('{serie_uid}', uniqid(), $cache);
 *
 */
?>
