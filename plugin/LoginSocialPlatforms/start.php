<?php
/**
 * Starts a login through the YPT Login broker: keeps a random state and nonce in the AVideo session and sends the
 * browser to https://auth.ypt.me/start. The broker always returns to plugin/LoginSocialPlatforms/callback.php of this site.
 */
require_once dirname(__FILE__) . '/../../videos/configuration.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsBroker.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsUsage.php';

if (!AVideoPlugin::isEnabledByName('LoginSocialPlatforms')) {
    forbiddenPage(__('This login is disabled'));
}
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$provider = isset($_GET['provider']) && is_string($_GET['provider']) ? $_GET['provider'] : '';
enforceRateLimit('loginAVideo_start', 30, 300);
$providers = LoginAVideoBroker::getStartProviders(($_GET['review'] ?? '') === '1');
if (!isset($providers[$provider])) {
    $error = $providers === null ? __('The login service is temporarily unavailable, please try again later') : __('This login is disabled');
    header('Location: ' . $global['webSiteRootURL'] . 'user?error=' . urlencode($error));
    exit;
}

$redirectUri = isset($_GET['redirectUri']) && is_string($_GET['redirectUri']) && isSafeRedirectURL($_GET['redirectUri'])
    ? $_GET['redirectUri']
    : $global['webSiteRootURL'];

_session_start();
if (!isset($_SESSION['loginAVideo']) || !is_array($_SESSION['loginAVideo'])) {
    $_SESSION['loginAVideo'] = [];
}
$tokens = LoginAVideoProtocol::newPending($_SESSION['loginAVideo'], $provider, $redirectUri, time());
_session_write_close();

LoginSocialPlatformsUsage::record($provider, 'starts');
header('Location: ' . LoginAVideoProtocol::startURL(LoginAVideoBroker::brokerURL(), $provider, $global['webSiteRootURL'], $tokens['state'], $tokens['nonce']));
exit;
