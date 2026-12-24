<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/LoginSocialPlatformsProviders.php';
require_once dirname(__DIR__, 3) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';

class AVideoPlugin
{
    public static $enabled = true;
    public static $ownLogin = false;
    public static $twitter = true;

    public static function getObjectData($name)
    {
        return (object) ['enableFacebook' => self::$enabled, 'enableTwitter' => self::$twitter];
    }

    public static function isEnabledByName($name)
    {
        return in_array($name, ['LoginFacebook', 'LoginTwitter'], true) && self::$ownLogin;
    }
}

$global['webSiteRootURL'] = 'https://review.example/';
ObjectYPT::$entry = json_decode('{"providers":[{"id":"google","label":"Google"}]}');
ObjectYPT::$response = '{"providers":[{"id":"facebook","label":"Facebook"}]}';
$result = [array_keys(LoginAVideoBroker::getReviewProviders()), ObjectYPT::$url, array_keys(LoginAVideoBroker::getButtons())];
AVideoPlugin::$enabled = false;
$result[] = LoginAVideoBroker::getReviewProviders();
AVideoPlugin::$enabled = true;
AVideoPlugin::$ownLogin = true;
$result[] = LoginAVideoBroker::getReviewProviders();
AVideoPlugin::$ownLogin = false;
ObjectYPT::$response = [false, ObjectYPT::$response];
$result[] = array_keys(LoginAVideoBroker::getReviewProviders());
ObjectYPT::$response = '{"providers":[]}';
$result[] = LoginAVideoBroker::getReviewProviders();
ObjectYPT::$response = false;
$result[] = LoginAVideoBroker::getReviewProviders();
$result[] = ObjectYPT::$requests;
$result[] = array_keys(LoginAVideoBroker::getButtons());
ObjectYPT::$entry = json_decode('{"providers":[{"id":"linkedin","label":"LinkedIn"},{"id":"twitter","label":"X (Twitter)"}]}');
$result[] = array_keys(LoginAVideoBroker::getButtons());
AVideoPlugin::$twitter = false;
$result[] = array_keys(LoginAVideoBroker::getStartProviders(false));
AVideoPlugin::$twitter = true;
AVideoPlugin::$ownLogin = true;
$result[] = array_keys(LoginAVideoBroker::getButtons());
echo json_encode($result);
