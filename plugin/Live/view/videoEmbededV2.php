<?php
global $isLive;
$isLive = 1;
$isEmbed = 1;
require_once '../../videos/configuration.php';
/**
 * this was made to mask the main URL
 * Only the player logo button uses it (maskedWebSiteRootURL, plugin/PlayerSkins/logo.js). $global['webSiteRootURL'] must
 * stay the real site URL: scripts, styles, images, AJAX calls, plugin checks, the other links and the URLs getURL()
 * saves in the session are all built from it.
 */
$maskedWebSiteRootURL = '';
if (!empty($_GET['webSiteRootURL']) && is_string($_GET['webSiteRootURL'])) {
    $webSiteRootURL = $_GET['webSiteRootURL'];
    if (isValidURL($webSiteRootURL)) {
        $maskedWebSiteRootURL = $webSiteRootURL;
    } else {
        $decodedWebSiteRootURL = base64_decode($webSiteRootURL, true);
        if ($decodedWebSiteRootURL !== false && isValidURL($decodedWebSiteRootURL)) {
            $maskedWebSiteRootURL = $decodedWebSiteRootURL;
        }
    }
}
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmition.php';

if (!empty($_GET['c'])) {
    $user = User::getChannelOwner($_GET['c']);
    if (!empty($user)) {
        $_GET['u'] = $user['user'];
    }
}
$customizedAdvanced = AVideoPlugin::getObjectDataIfEnabled('CustomizeAdvanced');

$livet = LiveTransmition::getFromRequest();
setLiveKey($livet['key'], Live::getLiveServersIdRequest(), @$_REQUEST['live_index']);

// same user-group check as videoEmbeded.php and modeYoutubeLive.php (GHSA-xp3r-273q-6hmv)
if (empty($livet['live_schedule'])) {
    $lt = new LiveTransmition($livet['id']);
} else {
    $lt = new Live_schedule($livet['id']);
}
if (!$lt->userCanSeeTransmition()) {
    forbiddenPage("You are not allowed see this streaming");
}
$uuid = LiveTransmition::keyNameFix($livet['key']);
$p = AVideoPlugin::loadPlugin("Live");

$objSecure = AVideoPlugin::loadPluginIfEnabled('SecureVideosDirectory');
if (!empty($objSecure)) {
    $objSecure->verifyEmbedSecurity();
}
$u = new User(0, $_GET['u'], false);
$user_id = $u->getBdId();
$video['users_id'] = $user_id;
// Ask the age question before other plugins redirect (pay-per-view, subscriptions); no-op when disabled.
AgeVerification::requireForLive($user_id);
AVideoPlugin::getModeYouTubeLive($user_id);
$_REQUEST['live_servers_id'] = Live::getLiveServersIdRequest();
$poster = Live::getRegularPosterImage($livet['users_id'], $_REQUEST['live_servers_id'], @$_REQUEST['live_schedule'], @$_REQUEST['ppv_schedule_id']);
?>
<!DOCTYPE html>
<html lang="<?php echo getLanguage(); ?>">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" href="<?php echo getURL('view/img/favicon.ico'); ?>">
        <title><?php echo $config->getWebSiteTitle(); ?> </title>
        <link href="<?php echo getURL('bootstrap/css/bootstrap.min.css'); ?>" rel="stylesheet" type="text/css"/>
        <script src="<?php echo getURL('node_modules/jquery/dist/jquery.min.js'); ?>" type="text/javascript"></script>
        <link href="<?php echo getURL('node_modules/video.js/dist/video-js.min.css'); ?>" rel="stylesheet" type="text/css"/>
        <?php
        echo AVideoPlugin::afterVideoJS();
        ?>
        <?php
        echo AVideoPlugin::getHeadCode();
        ?>
        <style>
            #chatOnline {
                width: 25vw !important;
                position: relative !important;
                margin: 0;
                padding: 0;
            }
            .container-fluid {
                padding-right: 0 !important;
                padding-left: 0 !important;
            }
            #embedVideo-content .embed-responsive{
                max-height: 98vh;
            }
            body {
                padding: 0 !important;
                margin: 0 !important;
            }
        </style>
        <script>
            var webSiteRootURL = <?php echo json_encode($global['webSiteRootURL'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
<?php if (!empty($maskedWebSiteRootURL)) { ?>
            var maskedWebSiteRootURL = <?php echo json_encode($maskedWebSiteRootURL, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
<?php } ?>
            var player;
        </script>
    </head>

    <body style="background-color: black; overflow-x: hidden;">
        <div class="container">
            <div class="col-md-9 col-sm-9 col-xs-9" style="margin: 0; padding: 0;" id="embedVideo-content">
                <?php
                echo getAdsLeaderBoardTop();
                ?>
                <div class="embed-responsive  embed-responsive-16by9" >
                    <video poster="<?php echo getURL($poster); ?>" controls  <?php echo PlayerSkins::getPlaysinline(); ?> controls controlsList="nodownload" autoplay="autoplay" 
                           class="embed-responsive-item video-js vjs-default-skin vjs-big-play-centered"
                           id="mainVideo" data-setup='{ "aspectRatio": "16:9" }'>
                        <source src="<?php echo Live::getM3U8File($uuid); ?>" type='application/x-mpegURL'>
                    </video>

                    <div style="z-index: 999; position: absolute; top:5px; left: 5px; opacity: 0.8; filter: alpha(opacity=80);" class="LiveEmbed2">
                        <?php
                        $streamName = $uuid;
                        include $global['systemRootPath'] . 'plugin/Live/view/onlineLabel.php';
                        echo getLiveUsersLabel();
                        ?>
                    </div>
                </div>

                <?php
                echo getAdsLeaderBoardFooter();
                ?>
            </div>
        </div>
        <?php
        include $global['systemRootPath'] . 'view/include/video.min.js.php';
        ?>
        <script src="<?php echo getCDN(); ?>view/js/script.js" type="text/javascript"></script>
        <script>

<?php
echo PlayerSkins::getStartPlayerJS();
?>
        </script>
        <?php
        require_once $global['systemRootPath'] . 'plugin/AVideoPlugin.php';
        echo AVideoPlugin::getFooterCode();
        showCloseButton();
        ?>  
    </body>
</html>
