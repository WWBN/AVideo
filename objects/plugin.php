<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once __DIR__.'/../videos/configuration.php';
}
require_once __DIR__.'/Object.php';
require_once __DIR__.'/mysql_dal.php';
require_once __DIR__.'/user.php';

class Plugin extends ObjectYPT
{
    private const SOCIAL_LOGIN_UUID = 'f55a724a-cc5c-4c47-aaf3-d29f44695aee';

    protected $id;
    protected $status;
    protected $object_data;
    protected $name;
    protected $uuid;
    protected $dirName;
    protected $pluginversion;

    public static function getSearchFieldsNames()
    {
        return ['name'];
    }

    public static function getTableName()
    {
        return 'plugins';
    }

    public function getId()
    {
        return $this->id;
    }

    public function getStatus()
    {
        return $this->status;
    }

    public function getObject_data()
    {
        return $this->object_data;
    }

    public function getPluginVersion()
    {
        return $this->pluginversion;
    }

    public function getName()
    {
        return $this->name;
    }

    public function setId($id)
    {
        $this->id = $id;
    }

    public function setStatus($status)
    {
        $this->status = $status;
    }

    public function setObject_data($object_data)
    {
        $this->object_data = $object_data;
    }

    public function setName($name)
    {
        $name = preg_replace("/[^A-Za-z0-9 _-]/", '', $name);
        $this->name = $name;
    }

    public function getUuid()
    {
        return $this->uuid;
    }

    public function getDirName()
    {
        return $this->dirName;
    }

    public function setUuid($uuid)
    {
        $this->uuid = $uuid;
        $this->loadFromUUID($uuid);
    }

    public function setDirName($dirName)
    {
        $dirName = preg_replace("/[^A-Za-z0-9 _-]/", '', $dirName);
        $this->dirName = $dirName;
    }

    public function setPluginversion($pluginVersion)
    {
        $this->pluginversion = $pluginVersion;
    }

    public static function setCurrentVersionByUuid($uuid, $currentVersion)
    {
        _error_log("plugin::setCurrentVersionByUuid $uuid, $currentVersion");
        $p = static::getPluginByUUID($uuid, true);
        if (!$p) {
            _error_log("plugin::setCurrentVersionByUuid error on get plugin");
            return false;
        }
        //pluginversion isn't an object property so we must explicity update it using this function
        $sql = "update " . static::getTableName() . " set pluginversion='$currentVersion' where uuid='$uuid'";

        $name = "plugin$uuid";
        ObjectYPT::deleteCache($name);
        $res = sqlDal::writeSql($sql);
    }

    public static function getCurrentVersionByUuid($uuid)
    {
        $p = static::getPluginByUUID($uuid);
        if (!$p) {
            return false;
        }
        //pluginversion isn't an object property so we must explicity update it using this function
        $sql = "SELECT pluginversion FROM " . static::getTableName() . " WHERE uuid=? LIMIT 1 ";
        $res = sqlDAL::readSql($sql, "s", [$uuid]);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if (!empty($data)) {
            return $data['pluginversion'];
        }
        return false;
    }

    // Restored databases and cached hook lists can predate the plugin rename.
    private static function canonicalPluginRow($row)
    {
        if (($row['uuid'] ?? '') === self::SOCIAL_LOGIN_UUID) {
            $row['name'] = $row['dirName'] = 'LoginSocialPlatforms';
        }
        return $row;
    }

    public static function getPluginByName($name)
    {
        if ($name === 'LoginSocialPlatforms') {
            return static::getPluginByUUID(self::SOCIAL_LOGIN_UUID);
        }
        global $global, $getPluginByName;
        if (empty($getPluginByName)) {
            $getPluginByName = [];
        }
        if (empty($getPluginByName[$name])) {
            $sql = "SELECT * FROM " . static::getTableName() . " WHERE name = ? LIMIT 1";
            $res = sqlDAL::readSql($sql, "s", [$name]);
            $data = sqlDAL::fetchAssoc($res);
            sqlDAL::close($res);
            if (!empty($data)) {
                $getPluginByName[$name] = $data;
            } else {
                $getPluginByName[$name] = false;
            }
        }
        return $getPluginByName[$name];
    }

    public static function getPluginByUUID($uuid, $refreshCache=false)
    {
        global $global, $getPluginByUUID, $pluginJustInstalled;
        $name = "plugin$uuid";
        if (!isset($getPluginByUUID)) {
            $getPluginByUUID = [];
        }
        if (!isset($pluginJustInstalled)) {
            $pluginJustInstalled = [];
        }
        if (empty($getPluginByUUID[$uuid])) {
            $sql = "SELECT * FROM " . static::getTableName() . " WHERE uuid = ? LIMIT 1";
            $res = sqlDAL::readSql($sql, "s", [$uuid], $refreshCache);
            $data = sqlDAL::fetchAssoc($res);
            sqlDAL::close($res);
            if (!empty($data)) {
                if (empty($data['pluginversion'])) {
                    $data['pluginversion'] = "1.0";
                }
                if (AVideoPlugin::isPluginOnByDefault($uuid)) {
                    $data['status'] = 'active';
                }
                $getPluginByUUID[$uuid] = self::canonicalPluginRow($data);
            } else {
                $name = AVideoPlugin::getPluginsNameOnByDefaultFromUUID($uuid);
                if (!sqlDAL::wasSTMTError() && $name !== false && empty($pluginJustInstalled[$uuid])) {
                    $pluginJustInstalled[$uuid] = 1;
                    _error_log("plugin::getPluginByUUID {$name} {$uuid} this plugin is On By Default we will install it ($sql)");
                    self::deleteByUUID($uuid);
                    self::deleteByName($name);
                    unset($getPluginByUUID[$uuid]);
                    $getPluginByUUID[$uuid] = self::getOrCreatePluginByName($name, 'active');
                } else {
                    $getPluginByUUID[$uuid] = false;
                }
            }
        }
        return $getPluginByUUID[$uuid];
    }

    public function loadFromUUID($uuid)
    {
        $uuid = preg_replace("/[^A-Za-z0-9 _-]/", '', $uuid);
        $this->uuid = $uuid;
        $row = static::getPluginByUUID($uuid);
        if (!empty($row)) {
            $this->load($row['id']);
        }
    }

    public static function isEnabledByName($name)
    {
        $row = static::getPluginByName($name);
        if ($row) {
            return $row['status'] == 'active' && AVideoPlugin::isPluginTablesInstalled($name, true);
        }
        return false;
    }

    public static function isEnabledByUUID($uuid)
    {
        $row = static::getPluginByUUID($uuid);
        if ($row) {
            return $row['status'] == 'active' && AVideoPlugin::isPluginTablesInstalled($row['name'], true);
        }
        return false;
    }

    public static function getAvailablePlugins($comparePluginVersion = false)
    {
        global $global, $getAvailablePlugins;
        $pluginsMarketplace = [];
        if ($comparePluginVersion) {
            $pluginsMarketplace = ObjectYPT::getSessionCache('getAvailablePlugins', 600); // 10 min cache
            if (empty($pluginsMarketplace)) {
                //$pluginsMarketplace = _json_decode(url_get_contents("https://tutorials.wwbn.net/info?version=1", "", 2));
                $pluginsMarketplace = _json_decode(url_get_contents("https://streamphp.com/marketplace/plugins.json.php", "", 2));
                if (!empty($pluginsMarketplace)) {
                    ObjectYPT::setSessionCache('getAvailablePlugins', $pluginsMarketplace);
                }
            }
        }
        if (empty($getAvailablePlugins)) {
            $dir = $global['systemRootPath'] . "plugin";
            $getAvailablePlugins = [];
            $cdir = scandir($dir);
            foreach ($cdir as $key => $value) {
                if (!in_array($value, [".", ".."])) {
                    if (is_dir($dir . DIRECTORY_SEPARATOR . $value)) {
                        $p = AVideoPlugin::loadPlugin($value);
                        if (!is_object($p) || $p->hidePlugin()) {
                            if ($value !== "Statistics") { // avoid error while this plugin is not ready
                                if (!is_object($p)) {
                                    _error_log("Plugin Not Found 1: {$value}");
                                }else{
                                    _error_log("Plugin Not Found 1 hide: {$value}");
                                }
                            }else{
                                _error_log("Plugin Not loaded: {$value}");
                            }
                            continue;
                        }
                        $obj = new stdClass();
                        $obj->name = $p->getName();
                        $obj->dir = $value;
                        $obj->uuid = $p->getUUID();
                        $obj->description = $p->getDescription();
                        $obj->wikiURL = static::getWikiURL($value);
                        $obj->installedPlugin = static::getPluginByUUID($obj->uuid);
                        $obj->enabled = (!empty($obj->installedPlugin['status']) && $obj->installedPlugin['status'] === "active") ? true : false;
                        $obj->id = (!empty($obj->installedPlugin['id'])) ? $obj->installedPlugin['id'] : 0;
                        $obj->created = (!empty($obj->installedPlugin['created'])) ? $obj->installedPlugin['created'] : '';
                        $obj->modified = (!empty($obj->installedPlugin['modified'])) ? $obj->installedPlugin['modified'] : '';
                        $obj->data_object = $p->getDataObject();
                        $obj->data_object_helper = $p->getDataObjectHelper();
                        $obj->data_object_info = $p->getDataObjectInfo();
                        $obj->databaseScript = !empty(static::getDatabaseFile($value));
                        $obj->pluginMenu = $p->getPluginMenu();
                        $obj->tags = static::getDistributionTags($value, $p->getTags());
                        $obj->isCorePlugin = static::isCorePlugin($value);
                        $obj->isDeprecated = static::hasTag($obj->tags, PluginTags::$DEPRECATED);
                        $obj->dependencies = static::getDependenciesInfo($p);
                        $obj->pluginversion = $p->getPluginVersion();
                        $obj->pluginversionMarketPlace = (!empty($pluginsMarketplace->{$obj->name}) ? $pluginsMarketplace->{$obj->name}->version : 0);
                        $obj->pluginversionCompare = (!empty($obj->pluginversionMarketPlace) ? version_compare($obj->pluginversion, $obj->pluginversionMarketPlace) : 0);
                        $obj->permissions = $obj->enabled ? Permissions::getPluginPermissions($obj->id) : [];
                        if (User::isAdmin()) {
                            $obj->isPluginTablesInstalled = AVideoPlugin::isPluginTablesInstalled($obj->name, false);
                        }
                        if ($obj->pluginversionCompare < 0) {
                            $obj->tags[] = "update";
                        }
                        $getAvailablePlugins[] = $obj;
                    }else{

                    }
                }
            }
        }
        return $getAvailablePlugins;
    }

    /**
     * Plugin folders distributed with AVideo itself (tracked in the main repository). Every other folder is a premium
     * plugin with its own repository (or a third-party plugin). Keep in sync with the repository:
     * tests/Unit/PluginDistributionTagsTest.php compares this list with the plugin folders tracked by git.
     */
    public static $corePluginDirs = [
        'AD_Overlay', 'AD_Server', 'AD_Server_Location', 'AdBlockerDetector', 'ADs', 'AdsForJesus', 'AI', 'API',
        'Articles', 'Audit', 'AuthorizeNet', 'AutoPostOnSocialMedia', 'BitLy', 'BlockonomicsYPT', 'Bookmark',
        'BTCPayments', 'BulkEmbed', 'Cache', 'CDN', 'CloneSite', 'CookieAlert', 'CustomizeAdvanced', 'CustomizeUser',
        'DiscordNotify', 'FirstPageChannelList', 'FloatVideo', 'Gallery', 'Hotkeys', 'ImageGallery', 'JustWatch',
        'Layout', 'Live', 'LiveLinks', 'LoginApple', 'LoginControl', 'LoginFacebook', 'LoginGoogle', 'LoginLinkedin',
        'LoginSocialPlatforms', 'LoginTwitter', 'LoginWordPress', 'LoginYahoo', 'MaintenanceMode', 'Meet', 'MobileManager', 'MobileYPT',
        'MonetizeUsers', 'NextButton', 'OptionsTest', 'PayPalYPT', 'Permissions', 'PHPBB3', 'PlayerSkins', 'PlayLists',
        'PredefinedCategory', 'RazorPayYPT', 'ReportVideo', 'Scheduler', 'SeekButton', 'Shorts', 'SlackBot',
        'SlackNotify', 'SocialMediaPublisher', 'StripeYPT', 'TheaterButton', 'TopMenu', 'User_Location',
        'UserConnections', 'UserNotifications', 'VideoLandscapeFullscreen', 'VideoLogoOverlay', 'VideosStatistics',
        'VideoTags', 'VimeoAPI', 'VR360', 'WebRTC', 'WWBNIndex', 'YouPHPFlix2', 'YouTubeAPI', 'YPTSocket', 'YPTWallet',
    ];

    const WIKI_URL = 'https://github.com/WWBN/AVideo/wiki/';

    /**
     * Setup guide (wiki page name) of each public or Marketplace plugin, by folder. Customer-specific, test and
     * unsold plugins have none. The same guides are listed in the wiki page Plugin-Documentation-Index.
     */
    public static $wikiGuides = [
        'AD_Overlay' => 'AD_Overlay-Plugin',
        'AD_Server' => 'AD_Server-Plugin',
        'AD_Server_Location' => 'AD_Server_Location-Plugin',
        'AdBlockerDetector' => 'AdBlockerDetector-Plugin',
        'ADs' => 'ADs-plugin',
        'AdsForJesus' => 'AdsForJesus-Plugin',
        'AI' => 'AI-Plugin',
        'API' => 'API-Plugin',
        'Articles' => 'Articles-Plugin',
        'Audit' => 'Audit-Plugin',
        'AuthorizeNet' => 'AuthorizeNet-Plugin',
        'AutoPostOnSocialMedia' => 'AutoPostOnSocialMedia-Plugin',
        'AWS_S3' => 'AWS_S3-Plugin',
        'Backup' => 'Backup-Plugin',
        'BitLy' => 'BitLy-Plugin',
        'Blackblaze_B2' => 'BackBlaze-B2-plugin',
        'BlockonomicsYPT' => 'BlockonomicsYPT-Plugin-(Deprecated)',
        'Bookmark' => 'Bookmark-Plugin',
        'BTCPayments' => 'BTCPayments-Plugin',
        'BulkEmbed' => 'BulkEmbed-Plugin',
        'Cache' => 'Cache-Plugin',
        'CDN' => 'CDN-Plugin',
        'CertifyComplete' => 'CertifyComplete-Plugin',
        'Chat2' => 'Chat2-Plugin',
        'CloneSite' => 'Clone-Site-Plugin',
        'CookieAlert' => 'CookieAlert-Plugin',
        'Customize' => 'Customize-Plugin',
        'CustomizeAdvanced' => 'Advanced-Customization-Plugin',
        'CustomizeUser' => 'CustomizeUser-Plugin',
        'DiscordNotify' => 'DiscordNotify-Plugin',
        'DiskUploadQuota' => 'DiskUploadQuota-plugin',
        'FansSubscriptions' => 'FansSubscriptions-Plugin',
        'FirstPageChannelList' => 'FirstPageChannelList-Plugin',
        'FloatVideo' => 'FloatVideo-Plugin',
        'FTP_Storage' => 'FTP_Storage-Plugin',
        'Gallery' => 'Gallery-Plugin',
        'Gift' => 'Gift-Plugin',
        'GoogleAds_IMA' => 'GoogleAds_IMA---Videos-Ads-on-your-page',
        'Hotkeys' => 'Hotkeys-Plugin',
        'ImageGallery' => 'ImageGallery-Plugin',
        'InteractiveVideo' => 'InteractiveVideo-Plugin',
        'JustWatch' => 'JustWatch-Plugin',
        'Layout' => 'Layout-Plugin',
        'Live' => 'Live-Plugin',
        'LiveLinks' => 'LiveLinks-Plugin',
        'Livesearch' => 'LiveSearch-Plugin',
        'LiveUsers' => 'LiveUsers-Plugin',
        'LoginApple' => 'LoginApple-Plugin',
        'LoginControl' => 'LoginControl-Plugin',
        'LoginFacebook' => 'LoginFacebook-Plugin',
        'LoginGoogle' => 'LoginGoogle-Plugin',
        'LoginLDAP' => 'Configure-LDAP-Plugin',
        'LoginLinkedin' => 'LoginLinkedin-Plugin',
        'LoginSocialPlatforms' => 'LoginSocialPlatforms-Plugin',
        'LoginTwitter' => 'LoginTwitter-Plugin',
        'LoginWordPress' => 'LoginWordPress-Plugin',
        'LoginYahoo' => 'LoginYahoo-Plugin',
        'MaintenanceMode' => 'MaintenanceMode-Plugin',
        'Meet' => 'Meet-Plugin',
        'MessageOfTheDay' => 'MessageOfTheDay-Plugin',
        'MobileManager' => 'MobileManager-Plugin',
        'MobileYPT' => 'MobileYPT-Plugin',
        'MonetizeUsers' => 'MonetizeUsers-Plugin',
        'MP4ThumbsAndGif' => 'MP4ThumbsAndGif-Plugin',
        'NextButton' => 'NextButton-Plugin',
        'Notifications' => 'Notifications-Plugin',
        'PayPalYPT' => 'PayPalYPT-Plugin',
        'PayPerView' => 'PayPerView-Plugin',
        'PayPerViewLive' => 'PayPerView-Live-Plugin',
        'Permissions' => 'Permissions-Plugin',
        'PHPBB3' => 'PHPBB3-Plugin',
        'PlayerSkins' => 'Player-and-PlayerSkins-Plugin',
        'PlayLists' => 'PlayLists-Plugin',
        'PredefinedCategory' => 'PredefinedCategory-Plugin',
        'PromoteVideos' => 'Promoted-Videos-And-Channels-Plugin',
        'RazorPayYPT' => 'RazorPayYPT-Plugin',
        'Rebroadcaster' => 'Rebroadcaster-Plugin',
        'ReportVideo' => 'ReportVideo-Plugin',
        'Scheduler' => 'Scheduler-Plugin',
        'SecureVideosDirectory' => 'SecureVideosDirectory-Plugin',
        'SeekButton' => 'SeekButton-Plugin',
        'SendRecordedToEncoder' => 'SendRecordedToEncoder-Plugin',
        'Shorts' => 'Shorts-Plugin',
        'SignUpAgreement' => 'SignUpAgreement-Plugin',
        'SlackBot' => 'SlackBot-Plugin',
        'SlackNotify' => 'SlackNotify-Plugin',
        'SocialMediaPublisher' => 'SocialMediaPublisher-Plugin',
        'StripeYPT' => 'StripeYPT-Plugin',
        'Subscription' => 'Subscription-Plugin',
        'SubtitleSwitcher' => 'SubtitleSwitcher-Plugin',
        'TheaterButton' => 'TheaterButton-Plugin',
        'TopMenu' => 'How-to-use-TopMenu-Plug-in',
        'User_Controll' => 'User_Controll-plugin',
        'User_Location' => 'User_location-Plugin',
        'UserConnections' => 'UserConnections-Plugin',
        'UserNotifications' => 'UserNotifications-Plugin',
        'UserOTPLogin' => 'UserOTPLogin-Plugin',
        'Video_Location_Block' => 'Video_Location_Block-Plugin',
        'VideoDocuments' => 'VideoDocuments-Plugin',
        'VideoHLS' => 'VideoHLS-Plugin',
        'VideoLandscapeFullscreen' => 'VideoLandscapeFullscreen-Plugin',
        'VideoLogoOverlay' => 'VideoLogoOverlay-Plugin',
        'VideoOffline' => 'VideoOffline-Plugin',
        'VideoPlaylistScheduler' => 'VideoPlaylistScheduler-plugin',
        'VideoResolutionSwitcher' => 'VideoResolutionSwitcher-Plugin',
        'VideosStatistics' => 'VideosStatistics-Plugin',
        'VideoTags' => 'VideoTags-Plugin',
        'VideoThumbnails' => 'VideoThumbnails-Plugin',
        'VideoVoteSystem' => 'VideoVoteSystem-Plugin',
        'VimeoAPI' => 'VimeoAPI-Plugin',
        'VR360' => 'VR360-Plugin',
        'WebRTC' => 'WebRTC-plugin',
        'WWBNIndex' => 'WWBNIndex-Plugin',
        'YouPHPFlix2' => 'YouPHPFlix2-Plugin',
        'YouTubeAPI' => 'YouTubeAPI-Plugin',
        'YPTSocket' => 'Socket-Plugin',
        'YPTStorage' => 'YPTStorage-Plugin',
        'YPTWallet' => 'YPTWallet-Usage',
        'ZoomMeetingRecorder' => 'ZoomMeetingRecorder-Plugin',
    ];

    public static function getWikiURL($dir)
    {
        return empty(static::$wikiGuides[$dir]) ? '' : self::WIKI_URL . static::$wikiGuides[$dir];
    }

    public static function isCorePlugin($dir)
    {
        return in_array($dir, static::$corePluginDirs, true);
    }

    public static function hasTag($tags, $tag)
    {
        foreach ((array) $tags as $value) {
            if (is_array($value) && isset($value[3]) && $value[3] === $tag[3]) {
                return true;
            }
        }
        return false;
    }

    /**
     * Replaces the Free/Premium tags a plugin declares (often outdated) with the real one: Free when the plugin is
     * distributed with AVideo, Premium otherwise. Every other tag (Deprecated included) is kept.
     */
    public static function getDistributionTags($dir, $tags)
    {
        $return = [static::isCorePlugin($dir) ? PluginTags::$FREE : PluginTags::$PREMIUM];
        foreach ((array) $tags as $value) {
            if (static::hasTag([$value], PluginTags::$FREE) || static::hasTag([$value], PluginTags::$PREMIUM)) {
                continue;
            }
            $return[] = $value;
        }
        return $return;
    }

    /**
     * JSON-friendly view of $p->getPluginDependencies(), with each dependency's current enabled
     * state resolved - so the Plugins admin panel can render a warning without extra requests.
     */
    public static function getDependenciesInfo(PluginAbstract $p)
    {
        $info = [];
        foreach ($p->getPluginDependencies() as $dependency) {
            if (!($dependency instanceof PluginDependency)) {
                continue;
            }
            $info[] = [
                'pluginName' => $dependency->pluginName,
                'reason' => $dependency->reason,
                'required' => $dependency->required,
                'enabled' => AVideoPlugin::isEnabledByName($dependency->pluginName),
            ];
        }
        return $info;
    }

    public static function getAvailablePluginsBasic()
    {
        global $global, $getAvailablePlugins;
        if (empty($getAvailablePlugins)) {
            $dir = $global['systemRootPath'] . "plugin";
            $getAvailablePlugins = [];
            $cdir = scandir($dir);
            foreach ($cdir as $key => $value) {
                if (!in_array($value, [".", ".."])) {
                    if (is_dir($dir . DIRECTORY_SEPARATOR . $value)) {
                        $p = AVideoPlugin::loadPlugin($value);
                        if (!is_object($p) || $p->hidePlugin()) {
                            if ($value !== "Statistics") { // avoid error while this plugin is not ready
                                _error_log("Plugin Not Found 2: {$value}");
                            }
                            continue;
                        }
                        $row = self::getPluginByUUID($p->getUUID());
                        if(empty($row)){
                            continue;
                        }
                        $obj = new stdClass();
                        $obj->name = $p->getName();
                        $obj->pluginversion = $p->getPluginVersion();
                        $obj->status = $row['status'];

                        $pinfoFile = $dir . DIRECTORY_SEPARATOR . $value . DIRECTORY_SEPARATOR . 'pinfo.json';
                        if (file_exists($pinfoFile)) {
                            $obj->pinfo = json_decode(file_get_contents($pinfoFile));
                        } else {
                            $obj->pinfo = false;
                        }
                        $getAvailablePlugins[$p->getUUID()] = $obj;
                    }
                }
            }
        }
        return $getAvailablePlugins;
    }

    public static function getDatabaseFile($pluginName)
    {
        $filename = static::getDatabaseFileName($pluginName);
        if (!$filename) {
            return false;
        }
        return url_get_contents($filename);
    }

    public static function getDatabaseFileName($pluginName)
    {
        global $global;

        $pluginName = AVideoPlugin::fixName($pluginName);
        $pluginName = trim(preg_replace('/[^0-9a-z_]/i', '', $pluginName));
        if (empty($pluginName)) {
            return false;
        }
        $dir = $global['systemRootPath'] . "plugin";
        $filename = $dir . DIRECTORY_SEPARATOR . $pluginName . DIRECTORY_SEPARATOR . "install" . DIRECTORY_SEPARATOR . "install.sql";
        if (!file_exists($filename)) {
            return false;
        }
        return $filename;
    }

    public static function getAllEnabled($try = 0)
    {
        global $global, $getAllEnabledRows;
        if (empty($getAllEnabledRows)) {
            $cacheName = 'plugin::getAllEnabled';
            $allowPersistentCache = !isCommandLineInterface() || !empty($global['forceGetCache']);
            if ($allowPersistentCache) {
                $cachedRows = ObjectYPT::getCache($cacheName, 30, true, false);
                if (is_array($cachedRows) && !empty($cachedRows)) {
                    $getAllEnabledRows = [];
                    foreach ($cachedRows as $row) {
                        if (is_object($row)) {
                            $row = (array) $row;
                        }
                        if (is_array($row)) {
                            $getAllEnabledRows[] = self::canonicalPluginRow($row);
                        }
                    }
                    if (!empty($getAllEnabledRows)) {
                        return $getAllEnabledRows;
                    }
                }
            }

            $sql = "SELECT * FROM  " . static::getTableName() . " WHERE status='active' ";

            $defaultEnabledUUIDs = AVideoPlugin::getPluginsOnByDefault(true);
            $defaultEnabledNames = AVideoPlugin::getPluginsOnByDefault(false);
            $sql .= " OR uuid IN ('" . implode("','", $defaultEnabledUUIDs) . "')";

            $res = sqlDAL::readSql($sql);
            $fullData = sqlDAL::fetchAllAssoc($res);
            sqlDAL::close($res);
            $getAllEnabledRows = [];
            foreach ($fullData as $row) {
                $getAllEnabledRows[] = self::canonicalPluginRow($row);
                if (($key = array_search($row['uuid'], $defaultEnabledUUIDs)) !== false) {
                    unset($defaultEnabledUUIDs[$key], $defaultEnabledNames[$key]);
                }
            }

            $addedNewPlugin = false;
            foreach ($defaultEnabledUUIDs as $key => $value) {
                $obj = new Plugin(0);
                $obj->loadFromUUID($defaultEnabledUUIDs[$key]);
                $obj->setName($defaultEnabledNames[$key]);
                $obj->setDirName($defaultEnabledNames[$key]);
                $obj->setStatus("active");
                if ($obj->save()) {
                    $addedNewPlugin = true;
                }
            }

            if ($addedNewPlugin && empty($try)) {
                //ObjectYPT::deleteALLCache();
                return self::getAllEnabled(1);
            }

            uasort($getAllEnabledRows, 'cmpPlugin');
            $getAllEnabledRows = array_values($getAllEnabledRows);
            $getAllEnabledRows = array_map(function ($row) {
                return is_object($row) ? (array) $row : $row;
            }, $getAllEnabledRows);
            if ($allowPersistentCache) {
                ObjectYPT::setCache($cacheName, $getAllEnabledRows, false);
            }
        }
        return $getAllEnabledRows;
    }

    public static function getAllDisabled()
    {
        global $global, $getAllDisabledRows;
        if (empty($getAllDisabledRows)) {
            $sql = "SELECT * FROM  " . static::getTableName() . " WHERE status='inactive' ";
            $res = sqlDAL::readSql($sql);
            $fullData = sqlDAL::fetchAllAssoc($res);
            sqlDAL::close($res);
            $getAllDisabledRows = [];
            foreach ($fullData as $row) {
                $getAllDisabledRows[] = self::canonicalPluginRow($row);
            }
            uasort($getAllDisabledRows, 'cmpPlugin');
        }
        return $getAllDisabledRows;
    }

    public static function getEnabled($uuid)
    {
        global $global, $getEnabled;
        if(!class_exists('sqlDAL')){
            return array();
        }
        if (empty($getEnabled)) {
            $getEnabled = [];
        }

        if (in_array($uuid, AVideoPlugin::getPluginsOnByDefault())) {
            // make sure the OnByDefault plugins are enabled
            return self::getOrCreatePluginByName(AVideoPlugin::getPluginsNameOnByDefaultFromUUID($uuid));
        }

        if (empty($getEnabled[$uuid])) {
            $getEnabled[$uuid] = [];
            $sql = "SELECT * FROM  " . static::getTableName() . " WHERE status='active' AND uuid = '" . $uuid . "' ;";
            $res = sqlDAL::readSql($sql);
            $pluginRows = sqlDAL::fetchAllAssoc($res);
            sqlDAL::close($res);
            if ($pluginRows !== false) {
                foreach ($pluginRows as $row) {
                    $getEnabled[$uuid][] = self::canonicalPluginRow($row);
                }
            }
        }

        return $getEnabled[$uuid];
    }

    public static function deleteByUUID($uuid)
    {
        global $global;
        $uuid = ($uuid);
        if (!empty($uuid)) {
            _error_log("Plugin:deleteByUUID {$uuid}");
            $sql = "DELETE FROM " . static::getTableName() . " ";
            $sql .= " WHERE uuid = ?";
            $global['lastQuery'] = $sql;
            //_error_log("Delete Query: ".$sql);
            return sqlDAL::writeSql($sql, "s", [$uuid]);
        }
        return false;
    }

    public static function deleteByName($name)
    {
        global $global;
        $name = ($name);
        if (!empty($name)) {
            _error_log("Plugin:deleteByName {$name}");
            $sql = "DELETE FROM " . static::getTableName() . " ";
            $sql .= " WHERE name = ?";
            $global['lastQuery'] = $sql;
            //_error_log("Delete Query: ".$sql);
            return sqlDAL::writeSql($sql, "s", [$name]);
        }
        return false;
    }

    public static function getOrCreatePluginByName($name, $statusIfCreate = 'inactive')
    {
        global $global;
        if (self::getPluginByName($name) === false) {
            $pluginFile = $global['systemRootPath'] . "plugin/{$name}/{$name}.php";
            if (file_exists($pluginFile)) {
                require_once $pluginFile;
                $code = "\$p = new {$name}();";
                eval($code);
                $plugin = new Plugin(0);
                $plugin->setUuid($p->getUUID());
                $plugin->setDirName($name);
                $plugin->setName($name);
                $plugin->setObject_data(json_encode($p->getDataObject()));
                $plugin->setStatus($statusIfCreate);
                $plugin->setPluginversion($p->getPluginVersion());
                $plugin->save();
            }
        }
        return self::getPluginByName($name);
    }

    public function save()
    {
        if (empty($this->uuid)) {
            return false;
        }
        global $global;
        $this->object_data = ($this->object_data);
        if (empty($this->object_data)) {
            $this->object_data = 'null';
        }
        self::deletePluginCache($this->uuid);
        //ObjectYPT::deleteALLCache();
        return parent::save();
    }

    public static function deletePluginCache($uuid)
    {
        $name = "plugin{$uuid}";
        ObjectYPT::deleteCache($name);
        ObjectYPT::deleteCache("plugin::getAllEnabled", false);
    }

    public static function encryptIfNeed($object_data)
    {
        $isString = false;
        if (!is_object($object_data)) {
            $object_data = _json_decode($object_data);
            $isString = true;
        }
        if (!empty($object_data)) {
            foreach ($object_data as $key => $value) {
                if (!empty($value->type) && !empty($value->value) && is_string($value->type) && strtolower($value->type) === "encrypted") {
                    if (!self::isEncrypted($value->value)) {
                        $obj2 = new stdClass();
                        $obj2->dateEncrypted = time();
                        $obj2->value = $value->value;
                        $object_data->$key->value = encryptString($obj2);
                    }
                }
            }
            if ($isString) {
                $object_data = json_encode($object_data);
            }
            return $object_data;
        } else {
            return '';
        }
    }

    public static function decryptIfNeed($object_data)
    {
        $isString = false;
        if (!is_object($object_data)) {
            $object_data = _json_decode($object_data);
            $isString = true;
        }
        if (!empty($object_data)) {
            foreach ($object_data as $key => $value) {
                if (!empty($value->type) && !empty($value->value) && strtolower($value->type) === "encrypted") {
                    $isEncrypted = self::isEncrypted($value->value);
                    if ($isEncrypted) {
                        $object_data->$key->value = $isEncrypted;
                    }
                }
            }
            if ($isString) {
                $object_data = json_encode($object_data);
            }
            return $object_data;
        } else {
            return '';
        }
    }

    public static function isEncrypted($object_data_element_value)
    {
        if (!empty($object_data_element_value)) {
            $object_data_element_value_json = decryptString($object_data_element_value);
            $object_data_element_value_json = _json_decode($object_data_element_value_json);
            if (!empty($object_data_element_value_json) && !empty($object_data_element_value_json->dateEncrypted)) {
                return $object_data_element_value_json->value;
            }
        }
        return false;
    }
}

class PluginTags
{
    public static $RECOMMENDED = ['success', 'Recommended', '<i class="fas fa-heart"></i>', 'RECOMMENDED'];
    public static $SECURITY = ['warning', 'Security', '<i class="fas fa-user-shield"></i>', 'SECURITY'];
    public static $LIVE = ['primary', 'Live', '<i class="fas fa-broadcast-tower"></i>', 'LIVE'];
    public static $MONETIZATION = ['primary', 'Monetization', '<i class="fas fa-dollar-sign"></i>', 'MONETIZATION'];
    public static $ADS = ['primary', 'ADS', '<i class="fas fa-camera-retro"></i>', 'ADS'];
    public static $STORAGE = ['primary', 'Storage', '<i class="fas fa-archive"></i>', 'STORAGE'];
    public static $GALLERY = ['primary', 'Gallery', '<i class="fas fa-images"></i>', 'GALLERY'];
    public static $NETFLIX = ['primary', 'Netflix', '<i class="fas fa-film"></i>', 'NETFLIX'];
    public static $LAYOUT = ['primary', 'Layout', '<i class="fas fa-sitemap"></i>', 'LAYOUT'];
    public static $LOGIN = ['primary', 'Login', '<i class="fas fa-lock"></i>', 'LOGIN'];
    public static $MOBILE = ['primary', 'Mobile', '<i class="fas fa-mobile-alt"></i>', 'MOBILE'];
    public static $PLAYER = ['primary', 'Player', '<i class="fas fa-play-circle"></i>', 'PLAYER'];
    public static $FREE = ['success', 'Free', '<i class="fas fa-check"></i>', 'FREE'];
    public static $PREMIUM = ['warning', 'Premium', '<i class="fas fa-crown"></i>', 'PREMIUM'];
    public static $DEPRECATED = ['danger', 'Deprecated', '<i class="fas fa-times-circle"></i>', 'DEPRECATED'];
    public static $UNDERDEVELOPMENT = ['warning', 'Under Development', '<i class="fa-solid fa-terminal"></i>', 'UNDERDEVELOPMENT'];
}

/**
 * Declarative dependency between two plugins, returned from PluginAbstract::getPluginDependencies().
 * A missing $required=true dependency means the plugin cannot work correctly; $required=false is an
 * optional/enhanced-feature dependency. $reason is shown to the admin to explain why it's needed.
 */
class PluginDependency
{
    public $pluginName;
    public $reason;
    public $required;

    public function __construct($pluginName, $reason = '', $required = true)
    {
        $this->pluginName = $pluginName;
        $this->reason = $reason;
        $this->required = $required;
    }

    public static function create($pluginName, $reason = '', $required = true)
    {
        return new self($pluginName, $reason, $required);
    }
}
