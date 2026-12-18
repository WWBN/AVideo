<?php

require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'objects/video.php';
require_once __DIR__ . '/AppDownload.php';

class MobileYPT extends PluginAbstract
{

    public function getTags()
    {
        return [
            PluginTags::$FREE,
            PluginTags::$MOBILE,
        ];
    }

    public static function getVersion()
    {
        return 2;
    }

    public function getDescription()
    {
        $desc = "Your Media Companion: YPT Mobile App";
        $desc .= "<p>Connect viewers to your Android and iOS apps. Use the standard apps or set your own store links under Edit parameters. <a href=\"https://github.com/WWBN/AVideo/wiki/MobileYPT-Plugin\">Setup guide</a>.</p>";
        $desc .= $this->isReadyLabel(['API']);
        return $desc;
    }

    public function getName()
    {
        return "MobileYPT";
    }

    public function getUUID()
    {
        return "MobileYPT-184efe715c09";
    }

    public function getPluginVersion()
    {
        return "1.0";
    }

    public function getEmptyDataObject()
    {
        global $global;
        $obj = new stdClass();
        $obj->doNotAllowAnonimusAccess = false;
        $obj->doNotAllowUpload = false;
        $obj->hideCreateAccount = false;
        $obj->approvalMode = false;
        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "This Software must be used for Good, never Evil. There is no tolerance for objectionable content or abusive users. It is expressly forbidden to use this app to build porn sites, violence, racism or anything else that affects human integrity or denigrates the image of anyone.\n"
            . "Any complaints, or through the application or any other electronic means will be analyzed and in case of any criteria established by the developer or local laws, are disrespected, we reserve the right to block and ban any site from our systems\n"
            . "The banned site will be prohibited from using any of our resources, including mobile applications, encoder, plugins, etc.";
        $obj->EULA = $o;

        $obj->enableLivePublisher = true;
        $obj->enableAudioPlayer = true;
        $obj->privacyPolicyURL = '';
        self::addDataObjectHelper('privacyPolicyURL', 'Privacy policy URL', 'Link shown in the mobile app (Settings > About). Leave it empty to hide the link');
        $obj->termsOfUseURL = '';
        self::addDataObjectHelper('termsOfUseURL', 'Terms of use URL', 'Optional link shown in the mobile app next to the EULA text. Leave it empty to hide the link');
        $obj->androidAppName = '';
        self::addDataObjectHelper('androidAppName', 'Android app name', 'Name under the Google Play badge in Connect Mobile App.');
        $obj->androidAppUrl = '';
        self::addDataObjectHelper('androidAppUrl', 'Google Play URL', 'Paste the HTTPS app listing from play.google.com. Leave blank to use MobileManager or the standard app.');
        $obj->iosAppName = '';
        self::addDataObjectHelper('iosAppName', 'iOS app name', 'Name under the App Store badge in Connect Mobile App.');
        $obj->iosAppUrl = '';
        self::addDataObjectHelper('iosAppUrl', 'App Store URL', 'Paste the HTTPS app listing from apps.apple.com. Leave blank to use MobileManager or the standard app.');

        return $obj;
    }

    public static function getAppDownloadParameters($settings)
    {
        $params = [];
        $manager = null;
        foreach (['android' => 'playStoreApp', 'ios' => 'appleStoreApp'] as $platform => $legacyField) {
            $urlField = $platform . 'AppUrl';
            $nameField = $platform . 'AppName';
            $url = $settings->$urlField ?? '';
            if (!is_string($url) || trim($url) === '') {
                $manager ??= AVideoPlugin::getDataObject('MobileManager');
                $url = $manager->$legacyField ?? '';
                // The old MobileManager defaults are not site-specific downloads.
                if (in_array($url, [
                    'https://apps.apple.com/us/app/youphptube/id1337322357',
                    'https://play.google.com/store/apps/details?id=ypt.livestreamer',
                ], true)) {
                    $url = '';
                }
            }
            if (MobileYPTAppDownload::validUrl($url, $platform) && trim($url) !== '') {
                $params[$urlField] = trim($url);
            }
            $name = $settings->$nameField ?? '';
            if (MobileYPTAppDownload::validName($name) && trim($name) !== '') {
                $params[$nameField] = trim($name);
            }
        }
        return $params;
    }

    public function getStart()
    {
        $videos_id = getVideos_id();
        self::getCheckMP3($videos_id);
    }

    /**
     * First page endpoint embedded by getConfiguration.json.php (per logged user).
     */
    public static function getFirstPageEndpoint()
    {
        global $global;
        if (AVideoPlugin::isEnabledByName('YouPHPFlix2')) {
            $firstPage = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIPlugin=YouPHPFlix2&APIName=firstPage";
        } else {
            $firstPage = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIPlugin=Gallery&APIName=firstPage";
        }
        if (User::isLogged()) {
            $firstPage = addQueryStringParameter($firstPage, 'rowCount', 50);
            $firstPage = addQueryStringParameter($firstPage, 'user', User::getUserName());
            $firstPage = addQueryStringParameter($firstPage, 'pass', User::getUserPass());
            $firstPage = addQueryStringParameter($firstPage, 'webSiteRootURL', $global['webSiteRootURL']);
        }
        return $firstPage;
    }

    /**
     * Users blocked by the logged viewer (ReportVideo plugin). The first page is
     * assembled from cached, unauthenticated section requests, so the app hides
     * these authors' rows itself; search and category lists are already filtered
     * by the server for authenticated requests.
     */
    public static function getBlockedUsersIds()
    {
        if (!User::isLogged() || !AVideoPlugin::loadPluginIfEnabled('ReportVideo')) {
            return array();
        }
        $ids = array();
        foreach (ReportVideo::getAllReportedUsersIdFromUser(User::getId()) as $id) {
            $id = intval($id);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    public function onNewVideo($videos_id)
    {
        self::getCheckMP3($videos_id);
    }

    static function getCheckMP3($videos_id)
    {
        if (!empty($videos_id)) {
            $obj = AVideoPlugin::getDataObject('MobileYPT');
            if ($obj->enableAudioPlayer) {
                return convertVideoToMP3FileIfNotExists($videos_id);
            }
        }
        return false;
    }

    public function getHTMLMenuLeft()
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/MobileYPT/HTMLMenuLeft.php';
    }

    public function getHeadCode()
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/MobileYPT/head.php';
    }

    public function getFooterCode()
    {
        include_once __DIR__ . '/open-in-app-button.php';
    }
}
