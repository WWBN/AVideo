<?php
global $isLive;
$isLive = 1;
require_once '../../videos/configuration.php';

if(isBot()){
    // timeout will be max 5 seconds
    set_time_limit(5);
    ini_set('max_execution_time', 5);
}

if (!empty($_GET['embed'])) {
    include $global['systemRootPath'] . 'plugin/Live/view/videoEmbeded.php';
    return false;
}

require_once $global['systemRootPath'] . 'objects/user.php';
require_once $global['systemRootPath'] . 'objects/subscribe.php';
require_once $global['systemRootPath'] . 'objects/functions.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmition.php';

$advancedCustomUser = AVideoPlugin::getObjectDataIfEnabled("CustomizeUser");

if (!empty($_GET['c'])) {
    $user = User::getChannelOwner($_GET['c']);
    if (!empty($user)) {
        $_GET['u'] = $user['user'];
    }
}

$livet = LiveTransmition::getFromRequest();
//var_dump($livet, $_REQUEST);exit;
$playerLiveKey = setLiveKey($livet['key'], Live::getLiveServersIdRequest(), @$_REQUEST['live_index']);
// The stream the player plays (the index of the URL). $livet['key_with_index'] comes from the latest
// history row of the user, so with several simultaneous lives it can be another stream (it showed the
// title of live 1 on the page of live 4).
$playerStreamKey = !empty($playerLiveKey['key']) ? $playerLiveKey['key'] : $livet['key_with_index'];
Live::checkIfPasswordIsGood($livet['key']);

if (empty($livet['live_schedule'])) {
    $lt = new LiveTransmition($livet['id']);
} else {
    $lt = new Live_schedule($livet['id']);
}

if (!$lt->userCanSeeTransmition()) {
    $url = "{$global['webSiteRootURL']}buy";
    if (empty($livet['live_schedule'])) {
        $url = addQueryStringParameter($url, 'live_transmitions_id', $livet['id']);
    } else {
        $url = addQueryStringParameter($url, 'live_schedule', $livet['id']);
    }
    header("Location: {$url}");
    exit;
    //forbiddenPage("You are not allowed see this streaming");
}
$uuid = LiveTransmition::keyNameFix($livet['key']);

$u = new User(0, $_GET['u'], false);
$user_id = $u->getBdId();
$video['users_id'] = $user_id;

$liveTitle = Live::getTitleFromKey($playerStreamKey, $livet['title']);
$liveDescription = Live::getDescriptionFromKey($playerStreamKey, $livet['description']);
$liveImg = User::getPhoto($user_id);
$liveUrl = Live::getLinkToLiveFromUsers_id($user_id);

$img = "{$global['webSiteRootURL']}plugin/Live/getImage.php?u={$_GET['u']}&format=jpg";
$imgw = 640;
$imgh = 360;

$playlists_id_live = getLivePlaylistId();
if (!empty($playlists_id_live)) {
    $liveTitle = PlayLists::getNameOrSerieTitle($playlists_id_live);
    $liveDescription = PlayLists::getDescriptionIfIsSerie($playlists_id_live);
    //$liveImg = PlayLists::getImage($_REQUEST['playlists_id_live']);
}

if (!empty($_REQUEST['live_schedule'])) {
    $ls = new Live_schedule($_REQUEST['live_schedule']);
    $liveTitle = $ls->getTitle();
    $liveDescription = $ls->getDescription();
    //$liveImg = Live_schedule::getPosterURL($_REQUEST['live_schedule'], 0);
    $liveUrl = addQueryStringParameter($liveUrl, 'live_schedule', intval($_REQUEST['live_schedule']));
    $img = addQueryStringParameter($img, 'live_schedule', intval($_REQUEST['live_schedule']));
    $img = addQueryStringParameter($img, 'cache', uniqid());
    global $getLiveKey;
    $scheduleLiveServerId = intval($ls->getLive_servers_id());
    if (empty($scheduleLiveServerId)) {
        $scheduleLiveServerId = Live::getLiveServersIdRequest();
    }
    $getLiveKey = ['key' => $ls->getKey(), 'live_servers_id' => $scheduleLiveServerId, 'live_index' => '', 'cleanKey' => ''];

    if (!empty($ls->getUsers_id_company())) {
        $user_id = $ls->getUsers_id_company();
        //var_dump($user_id);exit;
        $u = new User($user_id);
        $video['users_id'] = $user_id;
        $liveImg = User::getPhoto($user_id);
    }
}

$video['creator'] = Video::getCreatorHTML($user_id);

$liveDO = AVideoPlugin::getObjectData("Live");
$video['type'] = 'video';
// Ask the age question before other plugins redirect (pay-per-view, subscriptions); no-op when disabled.
AgeVerification::requireForLive($user_id);
AVideoPlugin::getModeYouTubeLive($user_id);

$isCompressed = AVideoPlugin::loadPluginIfEnabled('TheaterButton') && TheaterButton::isCompressed();

$sideAd = getAdsSideRectangle();

$modeYoutubeBottomClass1 = "col-sm-7 col-md-7 col-lg-6";
$modeYoutubeBottomClass2 = "col-sm-5 col-md-5 col-lg-4 ";

if (isHTMLEmpty($sideAd)) {
    $modeYoutubeBottomClass1 = "col-sm-12 col-md-12 col-lg-10";
    $modeYoutubeBottomClass2 = "hidden ";
}
// to fix the unfinished lives
$liveInfo = Live::getInfo($livet['key'], Live::getLiveServersIdRequest());
// plain text first: safeString() (in getSEOTitle()) deletes an escaped &amp; instead of decoding it
$livePageTitle = Live::getTitleTextFromHTML($liveTitle);
$liveTitleLink = Live::getLinkToLiveFromUsers_idAndLiveServer($user_id, $playerLiveKey['live_servers_id'] ?? Live::getLiveServersIdRequest(), $playerLiveKey['live_index'] ?? '', intval(@$_REQUEST['live_schedule']));
$_page = new Page(array($livePageTitle === '' ? 'Live' : htmlspecialchars($livePageTitle, ENT_QUOTES, 'UTF-8')));
$_page->setExtraScripts(
    array(
        'view/js/webui-popover/jquery.webui-popover.min.js',
        'view/js/bootstrap-list-filter/bootstrap-list-filter.min.js'
    )
);
$_page->setExtraStyles(
    array(
        'node_modules/video.js/dist/video-js.min.css',
        'view/js/webui-popover/jquery.webui-popover.min.css'
    )
);
?>
<?php
if (!empty($advancedCustomUser->showChannelBannerOnModeYoutube)) {
    User::getBackGroundHTML($user_id);
}
?>
<!-- Live modeYoutubeLive.php -->
<div class="container-fluid principalContainer" style="padding: 0; overflow: hidden;" id="modeYoutubePrincipal">
    <?php
    if (!$isCompressed) {
    ?>
        <div class="" id="modeYoutubeTop">
            <div class="col-md-12">
                <center style="margin:5px;">
                    <?php echo getAdsLeaderBoardTop(); ?>
                </center>
            </div>
            <div class="col-md-12">
                <?php require "{$global['systemRootPath']}plugin/Live/view/liveVideo.php"; ?>
            </div>
            <div class="col-md-12">
                <center style="margin:5px;">
                    <?php echo getAdsLeaderBoardTop2(); ?>
                </center>
            </div>
        </div>
    <?php
    }
    ?>
    <div class="row" id="modeYoutubeBottom" style="margin: 0;">
        <div class="col-lg-1"></div>
        <div class="<?php echo $modeYoutubeBottomClass1; ?>" id="modeYoutubeBottomContent">
            <?php
            if ($isCompressed) {
            ?>
                <div class="" id="modeYoutubeTop">
                    <div class="col-md-12">
                        <center style="margin:5px;">
                            <?php echo getAdsLeaderBoardTop(); ?>
                        </center>
                    </div>
                    <div class="col-md-12">
                        <?php require "{$global['systemRootPath']}plugin/Live/view/liveVideo.php"; ?>
                    </div>
                    <div class="col-md-12">
                        <center style="margin:5px;">
                            <?php echo getAdsLeaderBoardTop2(); ?>
                        </center>
                    </div>
                </div>
            <?php
            }
            ?>
            <?php
            $videoDetails = array('creator' => $video['creator']);
            // Preserve the page while AVideo's shared buffer collects each slot.
            $videoDetailsPreviousContent = _ob_get_clean();
            ?>
                <h1 itemprop="name">
                    <?php if ($lt->isAPrivateLive()) { ?>
                        <i class="fas fa-lock"></i>
                    <?php } else { ?>
                        <i class="fas fa-video"></i>
                    <?php } ?>
                    <span data-live-title-link="<?php echo htmlspecialchars((string) $liveTitleLink, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($livePageTitle, ENT_QUOTES, 'UTF-8'); ?></span>
                    <small class="text-muted"><?php echo $liveInfo['displayTime']; ?></small>
                </h1>
            <?php
            $videoDetails['header'] = _ob_get_clean();
            if (isShareEnabled()) {
                include $global['systemRootPath'] . 'view/include/videoDetailsShareButton.php';
            }
            echo AVideoPlugin::getWatchActionButton(0);
            Live::getLiveControls($playerStreamKey, !empty($playerLiveKey['live_servers_id']) ? $playerLiveKey['live_servers_id'] : $livet['live_servers_id']);
            $videoDetails['actions'] = _ob_get_clean();

            $link = Live::getLinkToLiveFromUsers_id($user_id);
            if (!empty($_REQUEST['live_schedule'])) {
                $link = addQueryStringParameter($link, 'live_schedule', intval($_REQUEST['live_schedule']));
            }
            if (isShareEnabled()) {
                echo getShareMenu($liveTitle, $link, $link, addQueryStringParameter($link, 'embed', 1), $img, "row bgWhite list-group-item menusDiv");
            }
            $videoDetails['menus'] = _ob_get_clean();
            ?>
                <?php if (!isHTMLEmpty($liveDescription)) { ?>
                    <div class="row">
                        <div class="col-xs-4 col-sm-2 col-lg-2 text-right"><strong><?php echo __('Description'); ?>:</strong></div>
                        <div class="col-xs-8 col-sm-10 col-lg-10 descriptionArea" itemprop="description">
                            <?php echo nl2br(textToLink($liveDescription)); ?>
                        </div>
                    </div>
                <?php } ?>
            <?php
            $videoDetails['metadata'] = _ob_get_clean();
            echo $videoDetailsPreviousContent;
            include $global['systemRootPath'] . 'view/include/videoDetails.php';
            include $global['systemRootPath'] . 'view/include/videoDetailsShareScript.php';
            ?>
            <div class="row">
                <div class="col-lg-12 col-sm-12 col-xs-12 extraVideos nopadding"></div>
            </div>
        </div>
        <div class="<?php echo $modeYoutubeBottomClass2; ?> rightBar" id="yptRightBar">
            <div class="list-group-item ">
                <?php
                echo $sideAd;
                ?>
            </div>
        </div>
        <div class="col-lg-1"></div>
    </div>
</div>
<?php
include $global['systemRootPath'] . 'view/include/video.min.js.php';
echo AVideoPlugin::afterVideoJS();
$_page->print();
?>
