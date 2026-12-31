<?php
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');
require_once dirname(__FILE__) . '/../../videos/configuration.php';
/*
AVideoPlugin::getObjectData("Cache");
ObjectYPT::deleteALLCache();
ObjectYPT::deleteAllSessionCache();
Cache::deleteAllCache();
*/
allowOrigin();
$objMM = AVideoPlugin::getObjectData("MobileYPT");

$customizeUser = AVideoPlugin::getDataObject('CustomizeUser');
$firstPage = MobileYPT::getFirstPageEndpoint();
$objMM->firstPageEndpoint = $firstPage;

// Vary the internal HTTP cache without changing the endpoint returned to the app.
$firstPageURL = addQueryStringParameter($firstPage, '_listingContext', getVideoListVisibilityCacheKey(true));
$content = url_get_contents_with_cache($firstPageURL, 600, "", 0, false, true);

$objMM->firstPage = filterCachedVideoListResponse(_json_decode($content), filterComments: true, filterMenuURLs: false);

$objMM->disableNativeSignUp = $customizeUser->disableNativeSignUp;
$objMM->doNotShowPhoneOnSignup = $customizeUser->doNotShowPhoneOnSignup;

$objMM->userMustBeLoggedIn = $customizeUser->userMustBeLoggedIn || $objMM->doNotAllowAnonimusAccess;
$objMM->forceLoginToBeTheEmail = $customizeUser->forceLoginToBeTheEmail;

$chat2 = AVideoPlugin::getDataObjectIfEnabled('Chat2');
if(!empty($chat2)){
    $objMM->chat2IsEnabled = true;
    $objMM->chat2ShowOnLive = $chat2->showOnLive;
    $objMM->chat2ShowOnUserVideos = $chat2->showOnUserVideos;
}else{
    $objMM->chat2IsEnabled = false;
    $objMM->chat2ShowOnLive = false;
    $objMM->chat2ShowOnUserVideos = false;
}

// Lets the app hide features whose plugin is disabled on this site.
$objMM->plugins = array(
    'Live' => !empty(AVideoPlugin::isEnabledByName('Live')),
    'UserNotifications' => !empty(AVideoPlugin::isEnabledByName('UserNotifications')),
    'ReportVideo' => !empty(AVideoPlugin::isEnabledByName('ReportVideo')),
);

// Published contact information for the app (Settings > About). Empty when the site hides the contact page.
$advancedCustom = AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced');
if (empty($advancedCustom) || empty($advancedCustom->disableContactLeftMenu)) {
    $objMM->contactURL = "{$global['webSiteRootURL']}contact";
} else {
    $objMM->contactURL = '';
}
$objMM->privacyPolicyURL = empty($objMM->privacyPolicyURL) ? '' : trim((string) $objMM->privacyPolicyURL);
$objMM->termsOfUseURL = empty($objMM->termsOfUseURL) ? '' : trim((string) $objMM->termsOfUseURL);
// Authors the viewer blocked: the app hides their rows in every list (see MobileYPT::getBlockedUsersIds)
$objMM->blockedUsersIds = MobileYPT::getBlockedUsersIds();

// SECURITY REVIEW (2026-11-12, GHSA-h76m-5xfg-rj28): key/m3u8 of password-protected listed lives are returned here
// on purpose — DO NOT FIX here alone, see the comment in objects/notifications.json.php.
$objMM->stats = getStatsNotifications();
// never echo streams the caller isn't authorized to see (same reasoning as plugin/Live/stats.json.php)
unset($objMM->stats['hidden_applications']);

$notifications = AVideoPlugin::getDataObjectIfEnabled('Notifications');
if(!empty($notifications)){
    $objMM->oneSignalEnabled = !_empty($notifications->oneSignalEnabled);
    $objMM->oneSignalAPPID = $notifications->oneSignalAPPID;
    $objMM->oneSignalFIREBASE_SENDER_ID = $notifications->oneSignalFIREBASE_SENDER_ID;
}else{
    $objMM->oneSignalEnabled = false;
    $objMM->oneSignalAPPID = '';
    $objMM->oneSignalFIREBASE_SENDER_ID = '';
}

$objMM->homePageURL = AVideoPlugin::getMobileHomePageURL();

$objMM->logo = getURL($config->getLogo());
$objMM->favicon = $config->getFavicon(true);
$objMM->title = $config->getWebSiteTitle();
$objMM->version = $config->getVersion();
$objMM->encoder = $config->getEncoderURL(true);
$objMM->EULA_original = $objMM->EULA->value;
$objMM->EULA = nl2br($objMM->EULA->value);
$objMM->YPTSocket = AVideoPlugin::getDataObjectIfEnabled('YPTSocket');
$unset = array('debugSocket', 'debugAllUsersSocket',
'server_crt_file', 'server_key_file', 'showTotalOnlineUsersPerVideo',
'showTotalOnlineUsersPerLive', 'showTotalOnlineUsersPerLiveLink', 'enableCalls');

foreach ($unset as $value) {
    unset($objMM->YPTSocket->$value);
}

$objMM->enabledLangs = getEnabledLangs();
$objMM->flags = Layout::getAvailableFlags();
$objMM->defaultLang = getLanguage();

@include_once "{$global['systemRootPath']}locale/{$objMM->defaultLang}.php";
$objMM->translations = $t;


if (!empty($objMM->YPTSocket)) {
    $refl = new ReflectionClass('SocketMessageType');
    $objMM->webSocketTypes = json_encode($refl->getConstants());
    // Mobile clients reuse this URL and do not consume administrative presence data.
    $objMM->webSocketURL = addQueryStringParameter(YPTSocket::getWebSocketURL(false, getEncryptedInfo(0, '', 'browser', false)), 'page_title', 'Mobile APP');
}
$objMM->tabMenuItems = [];
$objMM->leftMenuItems = [];
$objMM->tabMenuItemsInABrowser = [];
$objMM->leftMenuItemsInABrowser = [];
if (AVideoPlugin::isEnabledByName("TopMenu")) {
    if (empty($_POST['sort'])) {
        $_POST['sort'] = ['item_order'=>"ASC"];
    }
    $tabMenu = Menu::getAllActive(Menu::$typeMobileTabMenu);
    foreach ($tabMenu as $key => $value) {
        $menuItems = MenuItem::getAllFromMenu($value['id'], true);
        foreach ($menuItems as $value2) {
            $objMM->tabMenuItems[] = $value2;
        }
    }
    $tabMenu = Menu::getAllActive(Menu::$typeMobileLeftMenu);
    foreach ($tabMenu as $key => $value) {
        $menuItems = MenuItem::getAllFromMenu($value['id'], true);
        foreach ($menuItems as $value2) {
            $objMM->leftMenuItems[] = $value2;
        }
    }
    $tabMenu = Menu::getAllActive(Menu::$typeMobileTabMenuInABrowser);
    foreach ($tabMenu as $key => $value) {
        $menuItems = MenuItem::getAllFromMenu($value['id'], true);
        foreach ($menuItems as $value2) {
            $value2['target'] = '_blank';
            $objMM->tabMenuItems[] = $value2;
        }
    }
    $tabMenu = Menu::getAllActive(Menu::$typeMobileLeftMenuInABrowser);
    foreach ($tabMenu as $key => $value) {
        $menuItems = MenuItem::getAllFromMenu($value['id'], true);
        foreach ($menuItems as $value2) {
            $value2['target'] = '_blank';
            $objMM->leftMenuItems[] = $value2;
        }
    }
}

$objMM->defaultIsPortrait = defaultIsPortrait();

$str = _json_encode($objMM);
_error_log('getConfiguration strlen='.strlen($str));
echo $str;
exit;
