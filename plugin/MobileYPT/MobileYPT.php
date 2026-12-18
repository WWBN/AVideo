<?php

require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'objects/video.php';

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
        $desc .= "<p>Use Live Streamer by YPT on Android or YPT Media on iOS to watch videos, listen to audio, manage playlists, access PPV content and stream live. Enjoy an ad-free experience with our server hosting. <a href=\"https://github.com/WWBN/AVideo/wiki/YPT-Media-Mobile-app#download\">Download the app</a>.</p>";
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

        return $obj;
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
