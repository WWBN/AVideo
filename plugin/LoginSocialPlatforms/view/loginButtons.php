<?php
/**
 * One button per YPT Login provider, included by view/userLogin.php (AVideoPlugin::getLogin() form include).
 * The list comes from https://auth.ypt.me/providers.json (cached 1 h). A provider whose own
 * AVideo login plugin is enabled (LoginGoogle, LoginFacebook...) is not shown twice.
 */
require_once dirname(__DIR__) . '/Objects/LoginSocialPlatformsBroker.php';

$loginAVideoButtons = LoginAVideoBroker::getButtons();
if (empty($loginAVideoButtons)) {
    return;
}
$loginAVideoSingle = count($loginAVideoButtons) === 1;
$loginAVideoRedirect = getRedirectUri($global['webSiteRootURL']);
if (!isSafeRedirectURL($loginAVideoRedirect)) {
    $loginAVideoRedirect = $global['webSiteRootURL'];
}
?>
<link href="<?php echo getURL('plugin/LoginSocialPlatforms/view/LoginSocialPlatforms.css'); ?>" rel="stylesheet" type="text/css" />
<div class="panel panel-default authCard loginAVideoCard">
    <div class="panel-body">
        <?php if (!$loginAVideoSingle) { ?>
            <div class="authDivider"><?php echo __('Sign in with'); ?></div>
        <?php } ?>
        <div class="authSocial loginAVideoButtons">
            <?php
            foreach ($loginAVideoButtons as $loginAVideoProvider) {
                $loginAVideoURL = $global['webSiteRootURL'] . 'plugin/LoginSocialPlatforms/start.php?' . http_build_query([
                    'provider' => $loginAVideoProvider['id'],
                    'redirectUri' => $loginAVideoRedirect,
                ], '', '&', PHP_QUERY_RFC3986);
            ?>
                <div class="authSocialItem authAnimate">
                    <a class="btn btn-block loginAVideoButton"
                       href="<?php echo htmlspecialchars($loginAVideoURL, ENT_QUOTES, 'UTF-8'); ?>"
                       data-provider="<?php echo htmlspecialchars($loginAVideoProvider['id'], ENT_QUOTES, 'UTF-8'); ?>"
                       style="--loginavideo-color: <?php echo htmlspecialchars($loginAVideoProvider['color'], ENT_QUOTES, 'UTF-8'); ?>;"
                       rel="nofollow">
                        <i class="<?php echo htmlspecialchars($loginAVideoProvider['icon'], ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></i>
                        <span><?php echo ($loginAVideoSingle ? __('Sign in with') . ' ' : '') . htmlspecialchars($loginAVideoProvider['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </a>
                </div>
            <?php
            }
            ?>
        </div>
    </div>
</div>
<script src="<?php echo getURL('plugin/LoginSocialPlatforms/view/LoginSocialPlatforms.js'); ?>"></script>
