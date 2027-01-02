<?php
global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmition.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmitionHistory.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmitionHistoryLog.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_servers.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_restreams.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_restreams_logs.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_schedule.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveRestreamWatchdog.php';
// Framework-independent pure helpers (destination/FIFO profiles, isValidRecoveryRestreamRequest)
// and secret-safe structured logging, shared with the standalone restreamer.json.php and the
// watchdog. Both files declare their functions unconditionally (no function_exists guard), but
// require_once already de-duplicates by resolved path, so it is always safe to require them here
// too regardless of whether LiveRestreamWatchdog::run() also requires them later in the request.
require_once $global['systemRootPath'] . 'plugin/Live/standAloneFiles/restreamProfiles.php';
require_once $global['systemRootPath'] . 'plugin/Live/standAloneFiles/restreamLogging.php';

$getStatsObject = [];
$_getStats = [];

User::loginFromRequestIfNotLogged();

class Live extends PluginAbstract
{

    public function getPluginDependencies() {
        return array(
            PluginDependency::create('PayPerViewLive', 'Optional pay-per-view gating for live streams', false),
            PluginDependency::create('PlayLists', 'Optional scheduled/rebroadcast playlist integration', false),
            PluginDependency::create('VideoPlaylistScheduler', 'Optional calendar/scheduling integration', false),
        );
    }

    public static $posterType_regular = 0;
    public static $posterType_preroll = 1;
    public static $posterType_postroll = 2;

    const PERMISSION_CAN_RESTREAM = 0;
    const CAN_RESTREAM_All_USERS = 0;
    const CAN_RESTREAM_ONLY_SELECTED_USERGROUPS = 1;
    // wrong live passwords allowed per live and client (same budget as the Meet passcode check)
    const PASSWORD_ATTEMPTS_LIMIT = 10;
    const PASSWORD_ATTEMPTS_WINDOW = 300;
    // on_publish runs before the live server lists the stream: the statistics finish a history row only when they were
    // read at least this long after the row was last saved (getPublishedKeysFromStats())
    const PUBLISH_GRACE_SECONDS = 60;
    // application name of the statistics placeholder used when the live server could not be read (createCacheStatsObject())
    const STATS_UNAVAILABLE_NAME = 'The RTMP Server is Unavailable';
    // lives whose submitted password already took an attempt in this request (index.php checks again in the included view)
    private static $passwordAttemptsCounted = [];
    // streams published per live server in this request, see getPublishedKeysFromStats()
    private static $publishedKeysFromStats = [];

    public function getTags()
    {
        return [
            PluginTags::$LIVE,
            PluginTags::$FREE,
            PluginTags::$RECOMMENDED,
            PluginTags::$PLAYER,
        ];
    }

    public function getDescription()
    {
        global $global;
        $desc = "Broadcast a RTMP video from your computer<br> and receive HLS streaming from servers";
        $lu = AVideoPlugin::loadPlugin("LiveUsers");
        if (!empty($lu)) {
            if (version_compare($lu->getPluginVersion(), "2.0") < 0) {
                $desc .= "<div class='alert alert-danger'>You MUST update your LiveUsers plugin to version 2.0 or greater</div>";
            }
        }
        return $desc;
    }

    public function getName()
    {
        return "Live";
    }

    public function getHTMLMenuRight()
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/Live/view/menuRight.php';
    }

    public function getUUID()
    {
        return "e06b161c-cbd0-4c1d-a484-71018efa2f35";
    }

    public function getPluginVersion()
    {
        return "15.5";
    }

    public function getLivePanel()
    {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/Live/view/panel.php';
        include $filename;
    }

    public function getLiveApplicationArray()
    {
        global $global;
        $_playlists_id_live = @$_REQUEST['playlists_id_live'];
        unset($_REQUEST['playlists_id_live']);

        $obj = $this->getDataObject();

        $rows = Live_schedule::getAllActiveLimit();
        //var_dump($rows);exit;
        $array = [];
        $liveUsersEnabled = AVideoPlugin::isEnabledByName("LiveUsers");
        foreach ($rows as $value) {
            unset($_REQUEST['playlists_id_live']);
            // group-restricted transmissions must never be published in the public live listing,
            // but the stream owner must still see their own entry (canSeeLiveFromLiveKey has no owner bypass)
            $isOwnStream = User::isLogged() && !empty($value['users_id']) && ((int) User::getId() === (int) $value['users_id']);
            if (!$isOwnStream && !empty($value['key']) && !self::canSeeLiveFromLiveKey($value['key'])) {
                continue;
            }
            $isLive = LiveTransmitionHistory::getActiveLiveFromUser($value['users_id'], $value['live_servers_id'], $value['key']);
            if ($isLive) {
                //var_dump(__LINE__, $isLive);
                continue;
            }

            $timestamp = getTimestampFromTimezone($value['scheduled_time'], $value['timezone']);
            // live is already expired
            if ($timestamp < time()) {
                //var_dump(__LINE__, $timestamp);
                continue;
            }

            $callback = '';
            $link = Live::getLinkToLiveFromUsers_idAndLiveServer($value['users_id'], $value['live_servers_id']);
            // AVOID image POG
            if (preg_match('/\.jpg/', $link)) {
                //var_dump(__LINE__, $link);
                continue;
            }
            //$link = addQueryStringParameter($link, 'live_schedule', intval($value['id']));
            $link = $link . '/ls/' . intval($value['id']) . '/';
            $LiveUsersLabelLive = ($liveUsersEnabled ? getLiveUsersLabelLive($value['key'], $value['live_servers_id']) : '');

            $title = self::getTitleFromKey($value['key'], $value['title']);

            $users_id = Live_schedule::getUsers_idOrCompany($value['id']);

            $_array = array(
                'users_id' => $users_id,
                'title' => $title,
                'link' => $link,
                'imgJPG' => Live_schedule::getPosterURL($value['id'], 0),
                'imgGIF' => '',
                'type' => 'scheduleLive',
                'LiveUsersLabelLive' => $LiveUsersLabelLive,
                'uid' => 'LiveSchedule_' . $value['id'],
                'callback' => $callback,
                'startsOnDate' => "{$value['scheduled_time']} {$value['timezone']}",
                'class' => 'live_' . $value['key'],
                'description' => $value['description']
            );

            $app = self::getLiveApplicationModelArray($_array);
            $app['live_servers_id'] = $value['live_servers_id'];
            // SECURITY REVIEW (2026-11-12, GHSA-h76m-5xfg-rj28): no isPasswordProtected here, so the key of a
            // password-protected schedule is listed — DO NOT FIX alone, see objects/notifications.json.php.
            $app['key'] = $value['key'];
            $app['isPrivate'] = self::isPrivate($value['key']);
            $app['method'] = 'Live::getLiveApplicationArray::Live_schedule';
            $app['Live_schedule_timezone'] = date_default_timezone_get();
            $app['scheduled_time_timezone'] = $value['timezone'];
            $app['scheduled_time'] = $value['scheduled_time'];
            $app['live_schedule_id'] = $value['id'];
            //var_dump($app);exit;
            $array[] = $app;
        }
        //var_dump(count($array), $rows);exit;

        $rows = LiveTransmitionHistory::getActiveLives();
        $currentLives = array();

        $isLiveAndIsReadyFromKey = false;
        $isStatsAccessible = false;

        foreach ($rows as $value) {
            unset($_REQUEST['playlists_id_live']);
            // group-restricted transmissions must never be published in the public live listing,
            // but the stream owner must still see their own entry (canSeeLiveFromLiveKey has no owner bypass)
            $isOwnStream = User::isLogged() && !empty($value['users_id']) && ((int) User::getId() === (int) $value['users_id']);
            if (!$isOwnStream && !empty($value['key']) && !self::canSeeLiveFromLiveKey($value['key'])) {
                continue;
            }
            if (!empty($value['key'])) {
                $isLiveAndIsReadyFromKey = Live::isLiveAndIsReadyFromKey($value['key'], $value['live_servers_id']);
                $isStatsAccessible = self::isStatsAccessible($value['live_servers_id']);
                if (!empty($isLiveAndIsReadyFromKey) && self::getKeyPublicationState($value['key'], $value['live_servers_id']) !== false) {
                    // a cached "ready" (or the bot shortcut) must not keep alive a stream the live server stopped
                    // publishing: that postponed its end forever while the listing was being viewed
                    LiveTransmitionHistory::updateModifiedTime($value['id']);
                } elseif (self::canFinishHistoryRowFromStats($value) && self::reconcileHistoryRow($value, false)) {
                    // "not ready" (no playlist yet, or a cached result from while it was starting) is not "ended":
                    // only a stream the live server no longer publishes is finished
                    _error_log("Live::getLiveApplicationArray finishing history id={$value['id']}: the live server does not publish it");
                    continue;
                }
            }

            if ($obj->useLiveServers && empty($value['live_servers_id'])) {
                continue;
            }

            if (!LiveTransmition::keyExists($value['key'], false) && Live_schedule::keyExists($value['key'])) {
                //if (Live_schedule::keyExists($value['key'])) {
                continue;
            }

            $link = LiveTransmitionHistory::getLinkToLive($value['id']);

            if (empty($link)) {
                $link = Live::getLinkToLiveFromUsers_idAndLiveServer($value['users_id'], $value['live_servers_id']);
            }

            if (in_array($link, $currentLives)) {
                //_error_log("Live::getLiveApplicationArray LiveTransmitionHistory::finishFromTransmitionHistoryId({$value['id']}) {$value['users_id']}, {$value['live_servers_id']} [{$link}]");
                //LiveTransmitionHistory::finishFromTransmitionHistoryId($value['id']);
                continue;
            }
            $currentLives[] = $link;
            $LiveUsersLabelLive = ($liveUsersEnabled ? getLiveUsersLabelLive($value['key'], $value['live_servers_id']) : '');

            $title = self::getTitleFromKey($value['key'], $value['title']);

            $users_id = LiveTransmitionHistory::getUsers_idOrCompany($value['id']);
            $value['live_servers_id'] = intval($value['live_servers_id']);
            $_array = array(
                'users_id' => $users_id,
                'title' => $title,
                'link' => $link,
                'imgJPG' => self::getPoster($value['users_id'], $value['live_servers_id'], ''),
                'imgGIF' => '',
                'type' => 'live',
                'LiveUsersLabelLive' => $LiveUsersLabelLive,
                // SECURITY REVIEW (2026-11-13, GHSA-29qc-42m9-r5jw): key in uid/className — see plugin/Gallery/functions.php.
                'uid' => "live_{$value['live_servers_id']}_{$value['key']}",
                'callback' => '',
                'startsOnDate' => '',
                'class' => "live_{$value['key']}",
                'description' => $value['description']
            );

            $app = self::getLiveApplicationModelArray($_array);
            $app['live_servers_id'] = intval($value['live_servers_id']);
            $app['key'] = $value['key'];
            $app['live_transmitions_history_id'] = $value['id'];
            $app['isPrivate'] = LiveTransmitionHistory::isPrivate($value['id']);
            $app['isPasswordProtected'] = LiveTransmitionHistory::isPasswordProtected($value['id']);
            $app['isRebroadcast'] = LiveTransmitionHistory::isRebroadcast($value['id']);
            $app['method'] = 'Live::getLiveApplicationArray::LiveTransmitionHistory';
            $app['isLiveAndIsReadyFromKey'] = $isLiveAndIsReadyFromKey;
            $app['isStatsAccessible'] = $isStatsAccessible;
            $app['modified'] = $value['modified'];
            $app['now'] = date('Y-m-d H:i:s');

            $array[] = $app;
        }

        $_REQUEST['playlists_id_live'] = $_playlists_id_live;
        return $array;
    }

    public static function getLiveApplicationModelArray($array)
    {
        global $global, $_getLiveApplicationModelArray_counter, $_getLiveApplicationModelArray;

        if (!isset($_getLiveApplicationModelArray)) {
            $_getLiveApplicationModelArray = [];
        }

        if (empty($_getLiveApplicationModelArray_counter)) {
            $_getLiveApplicationModelArray_counter = 0;
        }

        $users_id = '';
        $title = '';
        $link = '';
        $imgJPG = '';
        $imgGIF = '';
        $type = '';
        $LiveUsersLabelLive = '';
        $uid = '';
        $callback = '';
        $startsOnDate = '';
        $class = '';
        $description = '';

        $expectedValues = array(
            'users_id',
            'title',
            'link',
            'imgJPG',
            'imgGIF',
            'type',
            'LiveUsersLabelLive',
            'uid',
            'callback',
            'startsOnDate',
            'class',
            'description'
        );

        $argsArray = array();

        $arg_list = func_get_args();
        if (count($arg_list) > 1) {
            foreach ($arg_list as $key => $value) {
                $argsArray[$expectedValues[$key]] = $value;
            }
        } else {
            $argsArray = $array;
        }

        foreach ($expectedValues as $value) {
            if (isset($argsArray[$value])) {
                eval('$' . $value . ' = $argsArray[$value];');
            } else {
                eval('$' . $value . ' = false;');
            }
        }

        $uid = str_replace(['&', '='], '', $uid);

        $_getLiveApplicationModelArray_counter++;

        $search = [
            '_unique_id_',
            '_user_photo_',
            '_title_',
            '_user_identification_',
            '_link_',
            '_imgJPG_',
            '_imgGIF_',
            '_total_on_live_links_id_',
            '_class_',
        ];

        if (empty($global['getLiveApplicationModelArray']['content'])) {
            $filenameExtra = $global['systemRootPath'] . 'plugin/Live/view/extraitems_templates/extraItem.html';
            $filenameExtraVideoPage = $global['systemRootPath'] . 'plugin/Live/view/extraitems_templates/extraItemVideoPage.html';
            $filename = $filenameListItem = $global['systemRootPath'] . 'plugin/Live/view/extraitems_templates/videoListItem.html';
            $global['getLiveApplicationModelArray']['content'] = file_get_contents($filename);
            $global['getLiveApplicationModelArray']['contentExtra'] = file_get_contents($filenameExtra);
            $global['getLiveApplicationModelArray']['contentExtraVideoPage'] = file_get_contents($filenameExtraVideoPage);
            $global['getLiveApplicationModelArray']['contentListem'] = file_get_contents($filenameListItem);
        }

        $u = new User($users_id);
        $lt = LiveTransmition::getFromDbByUser($users_id);
        $UserPhoto = User::getPhoto($users_id);
        $name = User::getNameIdentificationById($users_id);
        $comingsoon = false;
        if (!empty($startsOnDate)) {

            preg_match('/([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2})(.*)/', $startsOnDate, $matches);

            if (empty($matches) || empty($matches[2])) {
                $datetime = "'$startsOnDate'";
            } else {
                $datetime = "convertDateFromTimezoneToLocal('{$matches[1]}', '{$matches[2]}')";
            }

            $startsOnDateTime = strtotime($startsOnDate);
            if ($startsOnDateTime > time()) {
                $callback .= ';' . '$(\'.' . $uid . ' .liveNow\').attr(\'class\', \'liveNow label label-primary\');'
                    . '$(\'.' . $uid . ' .liveNow\').text(' . $datetime . ');'
                    . 'startTimerToDate(' . $datetime . ', \'.' . $uid . ' .liveNow\', false);';
                $comingsoon = $startsOnDateTime;
            }
        }
        if (empty($imgJPG)) {
            $imgJPG = getURL(Live::getPosterThumbsImage($users_id, 0, $comingsoon));
        }
        // uid and class carry the stream name chosen by the streamer. Only the markup is encoded: className stays as
        // published because socket.js and menuRight.php compare it with the decoded DOM class.
        $replace = [
            htmlspecialchars((string) $uid, ENT_QUOTES, 'UTF-8'),
            $UserPhoto,
            $title,
            $u->getNameIdentificationBd(),
            $link,
            (!empty($imgJPG) ? '<img src="' . ImagesPlaceHolders::getVideoAnimationLandscape(ImagesPlaceHolders::$RETURN_URL) . '" data-src="' . $imgJPG . '" class="thumbsJPG img-responsive" height="130">' : ''),
            (!empty($imgGIF) ? ('<img src="' . ImagesPlaceHolders::getVideoAnimationLandscape(ImagesPlaceHolders::$RETURN_URL) . '" data-src="' . $imgGIF . '" style="position: absolute; top: 0px; height: 0px; width: 0px; display: none;" class="thumbsGIF img-responsive" height="130">') : ''),
            $LiveUsersLabelLive,
            htmlspecialchars((string) $class, ENT_QUOTES, 'UTF-8'),
        ];

        // Do not expand template placeholders that occur in a title or another replacement.
        $fields = array_combine($search, $replace);
        $newContent = strtr($global['getLiveApplicationModelArray']['content'], $fields);
        $newContentExtra = strtr($global['getLiveApplicationModelArray']['contentExtra'], $fields);
        $newContentExtraVideoPage = strtr($global['getLiveApplicationModelArray']['contentExtraVideoPage'], $fields);
        $newContentVideoListItem = strtr($global['getLiveApplicationModelArray']['contentListem'], $fields);

        $hasPPVLive = false;
        if (AVideoPlugin::isEnabledByName('PayPerViewLive')) {
            $plans = PayPerViewLive::getAllPlansFromUser($users_id);
            $hasPPVLive = !empty($plans);
        }
        $array = [
            "hasPPVLive" => $hasPPVLive,
            "type" => $type,
            "photo" => $UserPhoto,
            "UserPhoto" => $UserPhoto,
            "title" => $title,
            "users_id" => $users_id,
            "name" => $name,
            "href" => $link,
            "link" => $link,
            "callback" => $callback,
            'poster' => $imgJPG,
            'imgGif' => $imgGIF,
            'categories_id' => intval($lt['categories_id']),
            'className' => $uid,
            'comingsoon' => $comingsoon,
            'description' => $description,
            'timezone' => date_default_timezone_get(),
            "html" => $newContent,
            "htmlExtra" => $newContentExtra,
            "htmlExtraVideoPage" => $newContentExtraVideoPage,
            "htmlExtraVideoListItem" => $newContentVideoListItem,
        ];

        $_getLiveApplicationModelArray[$uid] = $array;
        return $array;
    }

    public static function getDataObjectAdvanced()
    {
        return array(
            'topCopyKeysButtonTitle',
            'hideTopCopyKeysButton',
            'button_title',
            'restreamerURL',
            'controlURL',
            'controlServer',
            'disableRestream',
            'disableDVR',
            'disableGifThumbs',
            'disableLiveThumbs',
            'hideTopButton',
            'hideUserGroups',
            'hideShare',
            'hideAdvancedStreamKeys',
            'hidePublicListedOption',
            'useAadaptiveMode',
            'protectLive',
            'doNotShowLiveOnVideosList',
            'doNotShowOnlineOfflineLabel',
            'doNotShowLiveOnCategoryList',
            'doNotShowOfflineLiveOnCategoryList',
            'limitLiveOnVideosList',
            'doNotShowGoLiveButton',
            'doNotShowGoLiveButtonOnUploadMenu',
            'useLiveServers',
            'streamDeniedMsg',
            'allowMultipleLivesPerUser',
            'controllButtonsShowOnlyToAdmin_record_start',
            'controllButtonsShowOnlyToAdmin_record_stop',
            'controllButtonsShowOnlyToAdmin_drop_publisher',
            'controllButtonsShowOnlyToAdmin_drop_publisher_reset_key',
            'controllButtonsShowOnlyToAdmin_save_dvr',
            'disable_live_schedule',
            'live_schedule_label',
            'hls_path',
            'autoFishLiveEveryHour',
            'restreamStandAloneFFMPEG',
            'restream_resolution',
            'enableRestreamWatchdog',
            'restreamWatchdogCooldownSeconds',
            'restreamWatchdogMaxAttempts',
            'restreamWatchdogWindowSeconds',
            'restreamWatchdogHealthyResetSeconds',
            'restreamWatchdogBackoffSequenceSeconds',
            'restreamWatchdogBackoffJitterPercent',
            'restreamDiagnosticSnapshotIntervalSeconds',
            'restreamForceProtocolForYouTubeTest',
            'restreamFifoEnabled',
            'restreamFifoAllowedProviders',
            'restreamFifoAttemptRecovery',
            'restreamFifoRecoverAnyError',
            'restreamFifoRestartWithKeyframe',
            'restreamFifoDropPktsOnOverflow',
            'restreamFifoRecoveryWaitTime',
            'restreamFifoRecoveryWaitStreamtime',
            'restreamFifoQueueSize',
            'restreamFifoMaxRecoveryAttempts',
        );
    }

    public function getDataObject()
    {
        $obj = parent::getDataObject();
        // Old installations can still have these keys in saved plugin settings.
        unset($obj->server_type, $obj->requestStatsTimout, $obj->cacheStatsTimout);
        unset($obj->requestStatsInterval, $obj->webRTC_isDisabled, $obj->webRTC_server);
        unset($obj->webRTC_SelfHostedURL, $obj->webRTC_CertPath, $obj->webRTC_KeyPath);
        unset($obj->webRTC_ChainCertPath, $obj->webRTC_PushRTMP, $obj->experimentalWebcam);
        return $obj;
    }

    public static function getDataObjectExperimental()
    {
        return array(
            'playLiveInFullScreen',
            'playLiveInFullScreenOnIframe',
        );
    }

    public function getEmptyDataObject()
    {
        global $global;
        $server = parse_url($global['webSiteRootURL']);

        $scheme = "http";
        $port = "8080";
        if (strtolower($server["scheme"]) == "https") {
            $scheme = "https";
            $port = "8443";
        }

        $obj = new stdClass();
        $obj->topCopyKeysButtonTitle = "Copy Live Keys";
        $obj->hideTopCopyKeysButton = true;
        self::addDataObjectHelper('hideTopCopyKeysButton', 'Hide Top Copy Live Keys Button', 'This will hide the "Copy Live Keys" button on the top menu bar');

        $obj->button_title = "LIVE";
        self::addDataObjectHelper('button_title', 'Button Title', 'This is the title that will appear in your button to enter in the Live panel');
        $obj->server = "rtmp://{$server['host']}/live";
        self::addDataObjectHelper('server', 'RTMP Server URL', 'Usually it is ' . "rtmp://{$server['host']}/live");
        $obj->playerServer = "{$scheme}://{$server['host']}:{$port}/live";
        self::addDataObjectHelper('playerServer', 'Player URL', 'This is a URL to your NGINX server, this URL will be used by the HTML5 player, If your site is HTTPS your player URL MUST be HTTPS as well, usually it is ' . "{$scheme}://{$server['host']}:{$port}/live");
        $obj->stats = "{$scheme}://{$server['host']}:{$port}/stat";
        self::addDataObjectHelper('stats', 'Stats Page URL', 'When you installed the NGINX you also install the stat.xsl, we will use it to grab the information when you have livestreams running, usually it is ' . "{$scheme}://{$server['host']}:{$port}/stat");
        $obj->restreamerURL = "{$global['webSiteRootURL']}plugin/Live/standAloneFiles/restreamer.json.php";
        self::addDataObjectHelper('restreamerURL', 'Restreamer URL', 'https://github.com/WWBN/AVideo/wiki/Restream');
        $obj->controlURL = "{$global['webSiteRootURL']}plugin/Live/standAloneFiles/control.json.php";
        self::addDataObjectHelper('controlURL', 'Control URL');
        $obj->controlServer = "http://localhost:8080/";
        self::addDataObjectHelper('controlServer', 'Control Server');
        $obj->disableRestream = false;
        self::addDataObjectHelper('disableRestream', 'Disable Restream', 'If you check this, we will not send requests to your Restreamer URL');

        $o = new stdClass();
        $o->type = array(self::CAN_RESTREAM_All_USERS => ('All Users'), self::CAN_RESTREAM_ONLY_SELECTED_USERGROUPS => ('Selected user groups'));
        $o->value = self::CAN_RESTREAM_All_USERS;
        $obj->whoCanRestream = $o;
        self::addDataObjectHelper('whoCanRestream', 'Who can Restream');
        $obj->restreamStandAloneFFMPEG = '';

        $o = new stdClass();
        $o->type = array(
            'passthrough' => 'Passthrough (no transcoding — saves CPU)',
            '480' => '480p (854×480 — 1.2–2.5 Mbps by destination)',
            '720' => '720p (1280×720 — 2.8–4 Mbps by destination)',
            '1080' => '1080p (1920×1080 — 4.5–10 Mbps by destination)',
        );
        $o->value = '720';
        $obj->restream_resolution = $o;
        self::addDataObjectHelper('restream_resolution', 'Restream Output Resolution', 'Resolution used when re-encoding the live stream. Bitrate, H.264 profile and audio are selected individually for YouTube, Facebook, Twitch, LinkedIn or a generic RTMP destination. Choose "Passthrough" only when the source already complies with every destination.');

        $obj->enableRestreamWatchdog = true;
        self::addDataObjectHelper('enableRestreamWatchdog', 'Enable Restream Watchdog', 'When enabled, executeEveryMinute() will detect restreams that unexpectedly disconnected from their destination (e.g. Broken pipe, Error muxing a packet, Error writing trailer, unexpected FFmpeg termination) while the source is still live, and will automatically restart them using the existing restream start flow. Enabled by default.');
        $obj->restreamWatchdogCooldownSeconds = 30;
        self::addDataObjectHelper('restreamWatchdogCooldownSeconds', 'Restream Watchdog Cooldown (seconds)', 'Minimum time to wait between automatic restart attempts for the same restream. Default: 30 seconds.');
        $obj->restreamWatchdogMaxAttempts = 3;
        self::addDataObjectHelper('restreamWatchdogMaxAttempts', 'Restream Watchdog Max Attempts', 'Maximum number of automatic restart attempts allowed within the attempts window below before the watchdog stops retrying automatically for that restream. Default: 3.');
        $obj->restreamWatchdogWindowSeconds = 900;
        self::addDataObjectHelper('restreamWatchdogWindowSeconds', 'Restream Watchdog Attempts Window (seconds)', 'Time window used to count automatic restart attempts towards the max attempts limit above. Default: 900 seconds (15 minutes).');
        $obj->restreamWatchdogHealthyResetSeconds = 600;
        self::addDataObjectHelper('restreamWatchdogHealthyResetSeconds', 'Restream Watchdog Healthy Reset (seconds)', 'How long a restream must stay healthy (running) before the automatic restart attempt counter is reset to zero. Default: 600 seconds (10 minutes).');
        $obj->restreamWatchdogBackoffSequenceSeconds = '2,5,10,20,30';
        self::addDataObjectHelper('restreamWatchdogBackoffSequenceSeconds', 'Restream Watchdog Backoff Sequence (seconds)', 'Comma-separated reconnect delay for the 1st, 2nd, 3rd... automatic restart attempt (the last value repeats for any further attempt). Applied on top of "Restream Watchdog Cooldown" as a floor. Default: 2,5,10,20,30.');
        $obj->restreamWatchdogBackoffJitterPercent = 20;
        self::addDataObjectHelper('restreamWatchdogBackoffJitterPercent', 'Restream Watchdog Backoff Jitter (%)', 'Random +/- percentage applied to each backoff delay above, so multiple restreams reconnecting after the same outage do not all retry at the exact same instant. Default: 20.');
        $obj->restreamDiagnosticSnapshotIntervalSeconds = 300;
        self::addDataObjectHelper('restreamDiagnosticSnapshotIntervalSeconds', 'Restream Diagnostic Snapshot Interval (seconds)', 'Minimum time between best-effort system diagnostic snapshots (CPU/memory/disk/network/DNS/container limits) captured when a restream disconnects unexpectedly. Rate limited to avoid overhead on repeated failures. Default: 300 seconds (5 minutes).');
        $obj->restreamForceProtocolForYouTubeTest = '';
        $o = new stdClass();
        $o->type = array('' => 'Off (normal behavior)', 'rtmp' => 'Force RTMP', 'rtmps' => 'Force RTMPS');
        $o->value = '';
        $obj->restreamForceProtocolForYouTubeTest = $o;
        self::addDataObjectHelper('restreamForceProtocolForYouTubeTest', 'Restream: Force Protocol for YouTube (testing only)', 'DIAGNOSTIC USE ONLY, leave "Off" for normal operation. Forces every YouTube restream destination configured via the "Local" provider to use RTMP or RTMPS regardless of what was configured, without changing any encoding parameter or affecting Facebook/Twitch/other destinations. Use this temporarily to isolate whether disconnects are specific to RTMPS, then set back to Off.');

        $obj->restreamFifoEnabled = true;
        self::addDataObjectHelper('restreamFifoEnabled', 'Restream: Enable FIFO Output Recovery', 'When enabled, restream output uses FFmpeg\'s "fifo" muxer to automatically recover the OUTPUT connection to the destination (e.g. a brief network hiccup or TLS stall) without restarting the whole FFmpeg process, in addition to the existing Restream Watchdog which remains a second, unconditional recovery layer for anything the FIFO layer cannot recover on its own. Only used for destinations whose provider is in the allow-list below, and only when this host\'s FFmpeg build is confirmed (via a real capability probe, not just a version number) to support every option this feature needs; every other destination (and passthrough/stream-copy outputs) silently keeps using the previous, unmodified output path. Enabled by default for YouTube: validated with FFmpeg 6.1 against adaptive HLS sources and RTMP/RTMPS destinations that drop and come back mid-stream.');
        $obj->restreamFifoAllowedProviders = 'youtube';
        self::addDataObjectHelper('restreamFifoAllowedProviders', 'Restream: FIFO Allowed Providers', 'Comma-separated list of destination providers allowed to use the FIFO output recovery layer above (detected from the destination URL, e.g. "youtube", "facebook", "twitch", "linkedin", "generic"). Default: youtube only, the only provider validated against this feature so far. Ignored while the setting above is Off.');
        $obj->restreamFifoAttemptRecovery = true;
        self::addDataObjectHelper('restreamFifoAttemptRecovery', 'Restream: FIFO Attempt Recovery', 'Maps to FFmpeg\'s fifo muxer "attempt_recovery" option: when the output connection drops, try to reopen and resume it instead of ending the stream. Default: enabled.');
        $obj->restreamFifoRecoverAnyError = false;
        self::addDataObjectHelper('restreamFifoRecoverAnyError', 'Restream: FIFO Recover Any Error', 'Maps to FFmpeg\'s fifo muxer "recover_any_error" option: also attempt recovery for error types FFmpeg does not classify as a connection failure. More aggressive; keep Off unless a specific destination needs it.');
        $obj->restreamFifoRestartWithKeyframe = true;
        self::addDataObjectHelper('restreamFifoRestartWithKeyframe', 'Restream: FIFO Restart With Keyframe', 'Maps to FFmpeg\'s fifo muxer "restart_with_keyframe" option: after a recovered reconnect, resume output starting at the next keyframe instead of a mid-GOP frame, avoiding a visibly broken/green segment on the destination. Default: enabled.');
        $obj->restreamFifoDropPktsOnOverflow = true;
        self::addDataObjectHelper('restreamFifoDropPktsOnOverflow', 'Restream: FIFO Drop Packets on Overflow', 'Maps to FFmpeg\'s fifo muxer "drop_pkts_on_overflow" option: if the internal recovery queue fills up faster than the destination can accept data, drop the oldest queued packets instead of blocking/crashing the encoder. Default: enabled.');
        $obj->restreamFifoRecoveryWaitTime = 2;
        self::addDataObjectHelper('restreamFifoRecoveryWaitTime', 'Restream: FIFO Recovery Wait Time (seconds)', 'Maps to FFmpeg\'s fifo muxer "recovery_wait_time" option: how long to wait before each reconnect attempt. Allowed range: 0.1-30. Default: 2 seconds.');
        $obj->restreamFifoRecoveryWaitStreamtime = false;
        self::addDataObjectHelper('restreamFifoRecoveryWaitStreamtime', 'Restream: FIFO Recovery Wait Streamtime', 'Maps to FFmpeg\'s fifo muxer "recovery_wait_streamtime" option: measure the recovery wait time above using stream time instead of real (wall-clock) time. Default: Off (wall-clock).');
        $obj->restreamFifoQueueSize = 8192;
        self::addDataObjectHelper('restreamFifoQueueSize', 'Restream: FIFO Queue Size', 'Maps to FFmpeg\'s fifo muxer "queue_size" option: number of packets buffered while a reconnect is attempted. Allowed range: 8-20000. Default: 8192 (matches this codebase\'s existing -thread_queue_size input buffering).');
        $obj->restreamFifoMaxRecoveryAttempts = 30;
        self::addDataObjectHelper('restreamFifoMaxRecoveryAttempts', 'Restream: FIFO Max Recovery Attempts', 'Maps to FFmpeg\'s fifo muxer "max_recovery_attempts" option: how many consecutive output-recovery attempts FFmpeg itself makes before giving up and exiting the process. Allowed range: 0-50 (0 = FFmpeg\'s own unlimited default - not recommended, prefer a bounded value so a permanently-unreachable destination still exits promptly into the Restream Watchdog\'s own backoff/attempt-limit logic instead of retrying forever inside a single FFmpeg process). Default: 30, paired with the 2 second Recovery Wait Time default - this is a FLOOR of at least 60 seconds of internal recovery WAIT time before FFmpeg exits, not a reliable upper bound: each reconnect attempt\'s own TCP/TLS connect time adds on top with no cap, so a slow-to-respond (rather than cleanly refusing) destination can take substantially longer before the Restream Watchdog takes over.');

        $obj->disableDVR = false;
        self::addDataObjectHelper('disableDVR', 'Disable DVR', 'Enable or disable the DVR Feature, you can control the DVR length in your nginx.conf on the parameter hls_playlist_length');
        $obj->disableGifThumbs = false;
        self::addDataObjectHelper('disableGifThumbs', 'Disable Gif Thumbs', 'This option will disable the Animated Gif render, it will save some hardware capacity from your encoder and may speedup your page');
        $obj->disableLiveThumbs = false;
        self::addDataObjectHelper('disableLiveThumbs', 'Disable Live thumbnails', 'This option will disable the çive image extraction and will use the user static image, it will save some hardware capacity from your encoder and may speedup your page');
        $obj->hideTopButton = false;
        self::addDataObjectHelper('hideTopButton', 'Hide Top Button', 'This will hide the "Live Settings" button on the top menu bar');
        $obj->hideUserGroups = false;
        $obj->hideShare = false;
        $obj->hideAdvancedStreamKeys = false;
        $obj->hidePublicListedOption = false;
        $obj->publicListedIsTheDefault = true;
        $obj->hideIsRebroadcastOption = true;
        $obj->saveLiveIsTheDefault = true;
        self::addDataObjectHelper('saveLiveIsTheDefault', 'Save Live is the Default', 'https://github.com/WWBN/AVideo/wiki/Record-Live-Stream');
        $obj->useAadaptiveMode = false;
        self::addDataObjectHelper('useAadaptiveMode', 'Adaptive mode', 'https://github.com/WWBN/AVideo/wiki/Adaptive-Bitrates-on-Livestream');
        $obj->protectLive = false; // SECURITY REVIEW (2026-10-06): opt-in on purpose, do not flip the default — see the comment in LiveStreamObject::getM3U8()
        self::addDataObjectHelper('protectLive', 'Live Protection', 'With this your encryption key will be protected, and only your site player will be able to play your videos, download tools will not be able to download your video. if you want to share your live externally you can use the embed and you will still be protected. but if you want to use the m3u8 file you must disable this');
        $obj->doNotShowLiveOnVideosList = false;
        self::addDataObjectHelper('doNotShowLiveOnVideosList', 'Do not show live on videos list', 'We will not show the live thumbs on the main Gallery page');
        $obj->doNotShowOnlineOfflineLabel = false;
        self::addDataObjectHelper('doNotShowOnlineOfflineLabel', 'Hide the Online/Offline Badge on live streams');
        $obj->doNotShowLiveOnCategoryList = false;
        self::addDataObjectHelper('doNotShowLiveOnCategoryList', 'Do not show live on site category list', 'We will not show the live thumbs on the main Gallery page');
        $obj->doNotShowOfflineLiveOnCategoryList = false;
        self::addDataObjectHelper('doNotShowOfflineLiveOnCategoryList', 'Do not show offline lives on site category list', 'We will not show the live thumbs on the main Gallery page if it is offline');
        $obj->limitLiveOnVideosList = 12;
        self::addDataObjectHelper('limitLiveOnVideosList', 'Videos List Limit', 'This will limit the maximum of videos that you will see in the Videos page');
        $obj->doNotShowGoLiveButton = false;
        self::addDataObjectHelper('doNotShowGoLiveButton', 'Hide Top Live Settings Button', 'This will hide the "Go Live" button on the top menu bar');
        $obj->doNotShowGoLiveButtonOnUploadMenu = false;
        self::addDataObjectHelper('doNotShowGoLiveButtonOnUploadMenu', 'Hide Live Settings Button on Upload Menu', 'This will hide the "Live Settings" button on the right upload menu bar');
        $obj->useLiveServers = false;
        self::addDataObjectHelper('useLiveServers', 'Use Live Servers', 'Check this if you will use External Live Servers https://github.com/WWBN/AVideo/wiki/Live-Plugin#livestream-server-balance ');
        $obj->disableMeetCamera = false;
        self::addDataObjectHelper('disableMeetCamera', 'Disable Meet camera', 'This requires out Meet Server, with the Meet camera you can use your PC webcam directly in the webpage or mobile to make livestreams');
        $obj->playLiveInFullScreen = false;
        self::addDataObjectHelper('playLiveInFullScreen', 'Play Livestream in Full Screen');
        $obj->playLiveInFullScreenOnIframe = false;
        self::addDataObjectHelper('playLiveInFullScreenOnIframe', 'Play Livestream in Full Screen on IFrame');
        $obj->hls_path = "/HLS/live";
        self::addDataObjectHelper('hls_path', 'HLS Path URL', 'Used only when we stop a Live, we use this path to delete the files');
        $obj->callbackSecret = '';
        self::addDataObjectHelper('callbackSecret', 'RTMP Callback Secret', 'Required only when your NGINX server is external (not localhost/Docker). Set any strong random string here and add it to your nginx.conf callbacks: on_publish http://your-avideo.com/plugin/Live/on_publish.php?secret=YOUR_SECRET; on_publish_done http://your-avideo.com/plugin/Live/on_publish_done.php?secret=YOUR_SECRET; on_record_done http://your-avideo.com/plugin/Live/on_record_done.php?secret=YOUR_SECRET; — Leave empty if NGINX runs on localhost or Docker.');
        $obj->streamDeniedMsg = "You can not stream live videos";
        self::addDataObjectHelper('streamDeniedMsg', 'Denied Message', 'We will show this message when a user is not allowed so watch a livestream');
        $obj->allowMultipleLivesPerUser = true;
        self::addDataObjectHelper('allowMultipleLivesPerUser', 'Allow Multiple Lives Per User', 'Your users will be able to make unlimited livestreams');

        $obj->controllButtonsShowOnlyToAdmin_record_start = false;
        self::addDataObjectHelper('controllButtonsShowOnlyToAdmin_record_start', 'Show Record Start Button Only to Admin', 'Regular users will not able to see this button');
        $obj->controllButtonsShowOnlyToAdmin_record_stop = false;
        self::addDataObjectHelper('controllButtonsShowOnlyToAdmin_record_stop', 'Show Record Stop Button Only to Admin', 'Regular users will not able to see this button');
        $obj->controllButtonsShowOnlyToAdmin_drop_publisher = false;
        self::addDataObjectHelper('controllButtonsShowOnlyToAdmin_drop_publisher', 'Show Drop Publisher Button Only to Admin', 'Regular users will not able to see this button');
        $obj->controllButtonsShowOnlyToAdmin_drop_publisher_reset_key = false;
        self::addDataObjectHelper('controllButtonsShowOnlyToAdmin_drop_publisher_reset_key', 'Show Drop Publisher and Reset Key Button Only to Admin', 'Regular users will not able to see this button');
        $obj->controllButtonsShowOnlyToAdmin_save_dvr = false;
        self::addDataObjectHelper('controllButtonsShowOnlyToAdmin_save_dvr', 'Show Save DVR Button Only to Admin', 'Regular users will not able to see this button');

        $obj->disable_live_schedule = false;
        self::addDataObjectHelper('disable_live_schedule', 'Disable Live Schedule');

        $obj->live_schedule_label = 'Upcoming Events';
        self::addDataObjectHelper('live_schedule_label', 'Label for Schedule');

        $obj->live_rebroadcasts_label = 'Rebroadcasts';
        self::addDataObjectHelper('live_rebroadcasts_label', 'Label for Rebroadcasts');

        $ServerHost = getHostOnlyFromURL($global['webSiteRootURL']);

        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "Hi {UserIdentification},

This is a friendly reminder that the live <strong>{liveTitle}</strong> will start in <strong>{timeToStart}</strong>.

Click <a href=\"{link}\">here</a> to join our live.";
        $obj->reminderText = $o;
        self::addDataObjectHelper('reminderText', 'Scheduled reminder text', 'If you setup the live scheduler properly this text will be sent to your subscribers');

        $obj->autoFishLiveEveryHour = false;
        self::addDataObjectHelper('autoFishLiveEveryHour', 'Automatically end offline live sessions every hour', 'The server will verify if can access the m3u8 file, and finish the live if cannot');

        $obj->showAudioVideoToggleButton = true;
        self::addDataObjectHelper('showAudioVideoToggleButton', 'Show Audio/Video Toggle Button', 'Enable the button that allows users to switch between video and audio streams during live transmission');

        $obj->enableSendViewers = true;
        self::addDataObjectHelper('enableSendViewers', 'Enable Send Viewers Feature', 'Allow streamers to redirect all viewers to a specified URL and stop the live stream');

        return $obj;
    }

    public function getHeadCode()
    {
        global $global;
        $obj = $this->getDataObject();
        // preload image
        $js = "";
        $css = '';

        if (!empty($obj->playLiveInFullScreen)) {
            if ((isLive() || isEmbed()) && canFullScreen()) {
                $css .= '<link href="' . getURL('plugin/YouPHPFlix2/view/css/fullscreen.css') . '" rel="stylesheet" type="text/css"/>';
                $css .= '<style>.container-fluid {overflow: visible;padding: 0;}#mvideo{padding: 0 !important; position: absolute; top: 0;}</style>';
            }
            $js .= '<script>var playLiveInFullScreen = true;</script>';
            $css .= '<style>body.fullScreen{overflow: hidden;}</style>';
        }

        if ($live = isLive()) {
            $prerollPoster = 'false';
            $postrollPoster = 'false';
            $liveImgCloseTimeInSecondsPreroll = 'false';
            $liveImgTimeInSecondsPreroll = 'false';
            $liveImgCloseTimeInSecondsPostroll = 'false';
            $liveImgTimeInSecondsPostroll = 'false';
            //var_dump('',$live, self::prerollPosterExists($live['users_id'], $live['live_servers_id'], $live['live_schedule']));exit;
            if (self::prerollPosterExists($live['users_id'], $live['live_servers_id'], $live['live_schedule'], 0)) {

                $path = self::getPrerollPosterImage($live['users_id'], $live['live_servers_id'], $live['live_schedule'], 0);
                $prerollPoster = "'" . getURL($path) . "'";

                $times = self::getPrerollPosterImageTimes($live['users_id'], $live['live_servers_id'], $live['live_schedule'], 0);
                $liveImgCloseTimeInSecondsPreroll = $times->liveImgCloseTimeInSeconds;
                $liveImgTimeInSecondsPreroll = $times->liveImgTimeInSeconds;
                //var_dump($times);
            }
            if (self::postrollPosterExists($live['users_id'], $live['live_servers_id'], $live['live_schedule'], 0)) {
                $postrollPoster = "'" . getURL(self::getPostrollPosterImage($live['users_id'], $live['live_servers_id'], $live['live_schedule'], 0)) . "'";

                $times = self::getPostrollPosterImageTimes($live['users_id'], $live['live_servers_id'], $live['live_schedule'], 0);
                $liveImgCloseTimeInSecondsPostroll = $times->liveImgCloseTimeInSeconds;
                $liveImgTimeInSecondsPostroll = $times->liveImgTimeInSeconds;
                //var_dump($times);
            }
            $liveImageBGTemplate = '';
            if ($prerollPoster || $postrollPoster) {
                $liveImageBGTemplate = file_get_contents($global['systemRootPath'] . 'plugin/Live/view/imagebg.template.html');
            }
            //var_dump($liveImgCloseTimeInSecondsPreroll ,$liveImgTimeInSecondsPreroll,$liveImgCloseTimeInSecondsPostroll ,$liveImgTimeInSecondsPostroll);exit;
            $js .= '<script>'
                . 'var prerollPoster_' . $live['cleanKey'] . ' = ' . $prerollPoster . ';'
                . 'var postrollPoster_' . $live['cleanKey'] . ' = ' . $postrollPoster . ';'
                . 'var liveImgCloseTimeInSecondsPreroll_' . $live['cleanKey'] . ' = ' . $liveImgCloseTimeInSecondsPreroll . ';'
                . 'var liveImgTimeInSecondsPreroll_' . $live['cleanKey'] . ' = ' . $liveImgTimeInSecondsPreroll . ';'
                . 'var liveImgCloseTimeInSecondsPostroll_' . $live['cleanKey'] . ' = ' . $liveImgCloseTimeInSecondsPostroll . ';'
                . 'var liveImgTimeInSecondsPostroll_' . $live['cleanKey'] . ' = ' . $liveImgTimeInSecondsPostroll . ';'
                . 'var liveImageBGTemplate = ' . json_encode($liveImageBGTemplate) . ';'
                . 'var isLive = ' . json_encode(isLive(), JSON_HEX_TAG | JSON_HEX_AMP) . ';'
                . '</script>';
        }
        $js .= '<link href="' . getURL('plugin/Live/view/live.css') . '" rel="stylesheet" type="text/css"/>';

        return $js . $css;
    }

    public function getFooterCode()
    {
        $obj = $this->getDataObject();
        global $global;

        $js = '';
        if (!empty($obj->playLiveInFullScreen)) {
            $js = '<script src="' . getURL('plugin/YouPHPFlix2/view/js/fullscreen.js') . '"></script>';
            $js .= '<script>$(function () { if(typeof linksToEmbed === \'function\'){ linksToEmbed(\'.liveVideo a.galleryLink\'); } });</script>';
        } elseif (!empty($obj->playLiveInFullScreenOnIframe)) {
            $js = '<script src="' . getURL('plugin/YouPHPFlix2/view/js/fullscreen.js') . '"></script>';
            $js .= '<script>$(function () { if(typeof linksToFullscreen === \'function\'){ linksToFullscreen(\'.liveVideo a.galleryLink\'); } });</script>';
        }

        include $global['systemRootPath'] . 'plugin/Live/view/footer.php';
        include $global['systemRootPath'] . 'plugin/Live/view/audience.php';
        return $js;
    }

    public function getButtonTitle()
    {
        $o = $this->getDataObject();
        return $o->button_title;
    }

    public function getKey()
    {
        $o = $this->getDataObject();
        return $o->key;
    }

    public static function getDestinationApplicationName()
    {
        $app = self::getAPPName();
        return "{$app}?p=" . User::getUserPass();
    }

    public static function getDestinationHost()
    {
        $server = self::getServer();
        $host = parse_url($server, PHP_URL_HOST);
        return $host;
    }

    public static function getDestinationPort()
    {
        $server = self::getServer();
        $port = parse_url($server, PHP_URL_PORT);
        if (empty($port)) {
            $port = 1935;
        }
        return $port;
    }

    public static function getPlayerDestinationHost()
    {
        $obj = AVideoPlugin::getDataObjectIfEnabled('Live');
        $host = parse_url($obj->playerServer, PHP_URL_HOST);
        return $host;
    }

    public static function getPlayerDestinationPort()
    {
        $obj = AVideoPlugin::getDataObjectIfEnabled('Live');
        $port = parse_url($obj->playerServer, PHP_URL_PORT);
        if (empty($port)) {
            $port = 1935;
        }
        return $port;
    }

    public static function getServer($live_servers_id = -1)
    {
        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj->useLiveServers)) {
            if ($live_servers_id < 0) {
                $live_servers_id = self::getCurrentLiveServersId();
            }
            if (!empty($live_servers_id)) {
                $ls = new Live_servers($live_servers_id);
                if (!empty($ls->getRtmp_server())) {
                    return $ls->getRtmp_server();
                }
            }
        }
        return trim($obj->server);
    }

    public static function getAPPName($live_servers_id = -1)
    {
        // Control and stats address the same RTMP application, independent of the HLS or CDN path.
        return self::getApplicationName($live_servers_id);
    }

    private static function getControlEndpoint($live_servers_id, $nginxPath = null)
    {
        global $global;
        $control = self::getControl($live_servers_id);
        if (!isDocker()) {
            return $control;
        }
        // Only the local Docker server accepts raw nginx-rtmp control paths. It also answers for a server without
        // its own control URL: the default controller calls localhost, which is not the live container.
        // The site URL can differ between web and command line in Docker (scheme and folder), so compare without them.
        $normalize = function ($url) {
            return preg_replace('/^https?:/i', '', str_replace('/var/www/html/AVideo/', '/', (string) $url));
        };
        $defaultControl = AVideoPlugin::getObjectData('Live')->controlURL;
        if ($normalize($control) !== $normalize($defaultControl)) {
            return $control;
        }
        if ($nginxPath !== null) {
            return 'http://live:8080/control/' . $nginxPath;
        }
        // Only the PHP controller can check recording status in the shared recording directory.
        $siteControl = ($global['webSiteRootURL'] ?? '') . 'plugin/Live/standAloneFiles/control.json.php';
        return $normalize($defaultControl) === $normalize($siteControl) ? $siteControl : $defaultControl;
    }

    // Token sent to the standalone restreamer.json.php / control.json.php, which check it with
    // plugin/Live/verifyToken.json.php. It must not be a plain getToken(): every public page renders
    // one as globalToken, so anyone could start a relay or drop a live with it (GHSA-m85x-4fv7-xcwp).
    public static function getStandAloneToken()
    {
        return getToken(60, self::getStandAloneTokenSalt());
    }

    public static function isStandAloneTokenData($data)
    {
        return is_array($data) && isTokenSaltValid((object) $data, self::getStandAloneTokenSalt());
    }

    private static function getStandAloneTokenSalt()
    {
        return 'LiveStandAloneFiles';
    }

    public static function getDropURL($key, $live_servers_id = 0)
    {
        _error_log("getDropURL($key, $live_servers_id)", AVideoLog::$WARNING);
        $domain = self::getControlEndpoint($live_servers_id, 'drop/publisher');
        $app = self::getAPPName($live_servers_id);
        $domain = addQueryStringParameter($domain, 'command', 'drop_publisher');
        $domain = addQueryStringParameter($domain, 'app', $app);
        $domain = addQueryStringParameter($domain, 'name', $key);
        $domain = addQueryStringParameter($domain, 'token', self::getStandAloneToken());
        return $domain;
    }

    public static function getIsRecording($key, $live_servers_id = 0)
    {
        $domain = self::getControlEndpoint($live_servers_id);
        $app = self::getAPPName($live_servers_id);
        $domain = addQueryStringParameter($domain, 'command', 'is_recording');
        $domain = addQueryStringParameter($domain, 'app', $app);
        $domain = addQueryStringParameter($domain, 'name', $key);
        $domain = addQueryStringParameter($domain, 'token', self::getStandAloneToken());
        return $domain;
    }

    public static function getStartRecordURL($key, $live_servers_id = 0)
    {
        $domain = self::getControlEndpoint($live_servers_id, 'record/start');
        $app = self::getAPPName($live_servers_id);
        $domain = addQueryStringParameter($domain, 'command', 'record_start');
        $domain = addQueryStringParameter($domain, 'rec', 'video');
        $domain = addQueryStringParameter($domain, 'app', $app);
        $domain = addQueryStringParameter($domain, 'name', $key);
        $domain = addQueryStringParameter($domain, 'token', self::getStandAloneToken());
        return $domain;
    }

    public static function getStopRecordURL($key, $live_servers_id = 0)
    {
        $domain = self::getControlEndpoint($live_servers_id, 'record/stop');
        $app = self::getAPPName($live_servers_id);
        $domain = addQueryStringParameter($domain, 'command', 'record_stop');
        $domain = addQueryStringParameter($domain, 'rec', 'video');
        $domain = addQueryStringParameter($domain, 'app', $app);
        $domain = addQueryStringParameter($domain, 'name', $key);
        $domain = addQueryStringParameter($domain, 'token', self::getStandAloneToken());
        return $domain;
    }

    /**
     * Docker calls nginx-rtmp directly: record/start and record/stop answer the file path,
     * whereas the standalone PHP controller wraps that path in JSON.
     */
    public static function decodeControlResponse($response, $command = '')
    {
        $json = _json_decode((string) $response);
        if (is_object($json) && isset($json->error)) {
            $json->msg ??= '';
            $json->command ??= $command;
            $json->response ??= '';
            return $json;
        }
        if (!isDocker()) {
            return null;
        }
        $raw = trim((string) $response);
        if (in_array($command, ['drop_publisher', 'drop_publisher_reset_key'], true) && ctype_digit($raw)) {
            // nginx returns the number of disconnected publishers, including zero for an idle stream.
            $command = 'drop_publisher';
        } elseif (!in_array($command, ['', 'record_start', 'record_stop'], true) || !preg_match('~^/[^\r\n]+\.flv$~', $raw)) {
            return null;
        }
        return (object) ['error' => false, 'msg' => '', 'command' => $command, 'response' => $raw];
    }

    public static function controlRecording($key, $live_servers_id, $start = true, $try = 0)
    {
        _error_log("Live::controlRecording START: key={$key}, live_servers_id={$live_servers_id}, start={$start}, try={$try}");
        if ($start) {
            $url = self::getStartRecordURL($key, $live_servers_id);
        } else {
            $url = self::getStopRecordURL($key, $live_servers_id);
        }
        _error_log("Live::controlRecording: Calling url_get_contents with url={$url}");
        $response = url_get_contents($url, '', 5, true, false, false);
        _error_log("Live:controlRecording {$url} {$live_servers_id} - [{$response}]");
        $obj = new stdClass();
        $obj->error = true;
        $obj->msg = "";
        $obj->remoteResponse = false;
        if (!empty($response)) {
            $json = self::decodeControlResponse($response);
            if (!empty($json)) {
                if ($start && empty($json->error) && empty($json->response) && $try < 4) {
                    _error_log("Live:controlRecording start record is not ready trying again in 5 seconds " . (isCommandLineInterface() ? 'From Command Line' : 'Not Command Line'));
                    _error_log("Live:controlRecording " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));

                    sleep(5);
                    return self::controlRecording($key, $live_servers_id, $start, $try + 1);
                }
                _error_log("Live:controlRecording start record is ready {$json->response}");
                $obj->error = $json->error;
                $obj->msg = $json->msg;
                $obj->remoteResponse = true;
            } else {
                $obj->msg = "JSON response fail";
            }
        } else {
            $obj->msg = "Control response fail";
        }
        if ($obj->error) {
            _error_log("Live::controlRecording: [$key], [$live_servers_id], [$start] " . json_encode($obj));
        }
        return $obj;
    }

    public static function controlRecordingAsync($key, $live_servers_id, $start = true)
    {
        global $global;
        outputAndContinueInBackground();
        if (isWindowsServer()) {
            // cmd.exe does not keep the arguments escaped below: synchronous call, as in restreamInBackground()
            return self::controlRecording($key, $live_servers_id, $start);
        }
        // The streamer chooses part of the key.
        $command = get_php() . " {$global['systemRootPath']}plugin/Live/controlRecording.php"
            . ' ' . escapeshellarg((string) $key)
            . ' ' . escapeshellarg((string) $live_servers_id)
            . ' ' . escapeshellarg((string) $start);

        _error_log("NGINX Live::controlRecordingAsync start  ($command)");
        $pid = execAsync($command);
        _error_log("NGINX Live::controlRecordingAsync end " . json_encode($pid));
        return $pid;
    }

    public static function userCanRecordLive($users_id)
    {
        if (!AVideoPlugin::isEnabledByName('SendRecordedToEncoder')) {
            return false;
        }
        return SendRecordedToEncoder::canRecord($users_id);
    }

    public static function getButton($command, $key, $live_servers_id = 0, $iconsOnly = false, $label = "", $class = "", $tooltip = "")
    {
        if (!User::canStream()) {
            return '';
        }
        global $global;
        $id = "getButton" . uniqid();
        $afterLabel = "";
        $obj = AVideoPlugin::getDataObject('Live');
        switch ($command) {
            case "record_start":
                if ($obj->controllButtonsShowOnlyToAdmin_record_start && !User::isAdmin()) {
                    return '';
                }
                if (!self::userCanRecordLive(User::getId())) {
                    return '<!-- User Cannot record -->';
                }
                $buttonClass = "btn btn-success";
                $iconClass = "fas fa-video";
                if (empty($label)) {
                    $label = __("Start Record");
                }
                if (empty($tooltip)) {
                    $tooltip = __("Start Record");
                }
                $afterLabel = '<span class="fas fa-circle isRecordingIcon isRecordingIcon' . $key . '" ></span>';
                break;
            case "record_stop":
                if (!self::userCanRecordLive(User::getId())) {
                    return '<!-- User Cannot record -->';
                }
                if ($obj->controllButtonsShowOnlyToAdmin_record_stop && !User::isAdmin()) {
                    return '';
                }
                $buttonClass = "btn btn-danger";
                $iconClass = "fas fa-video-slash";
                if (empty($label)) {
                    $label = __("Stop Record");
                }
                if (empty($tooltip)) {
                    $tooltip = __("Stop Record");
                }
                break;
            case "drop_publisher":
                if ($obj->controllButtonsShowOnlyToAdmin_drop_publisher && !User::isAdmin()) {
                    return '';
                }
                $buttonClass = "btn btn-default";
                $iconClass = "fas fa-wifi";
                if (empty($label)) {
                    $label = __("Disconnect Livestream");
                }
                if (empty($tooltip)) {
                    $tooltip = __("Disconnect Livestream");
                }
                break;
            case "drop_publisher_reset_key":
                if ($obj->controllButtonsShowOnlyToAdmin_drop_publisher_reset_key && !User::isAdmin()) {
                    return '';
                }
                $buttonClass = "btn btn-default";
                $iconClass = "fas fa-key";
                if (empty($label)) {
                    $label = __("Disconnect Livestream");
                }
                if (empty($tooltip)) {
                    $tooltip = __("Disconnect Livestream") . __(" and also reset the stream name/key");
                }
                break;
            case "save_dvr":
                $obj2 = AVideoPlugin::getDataObjectIfEnabled('SendRecordedToEncoder');
                if (empty($obj2) || empty($obj2->saveDVREnable)) {
                    return '<!-- SendRecordedToEncoder saveDVREnable is not present -->';
                }
                if ($obj->controllButtonsShowOnlyToAdmin_save_dvr && !User::isAdmin()) {
                    return '<!-- User Cannot save DVR controllButtonsShowOnlyToAdmin_save_dvr -->';
                }
                if (!self::userCanRecordLive(User::getId())) {
                    return '<!-- User Cannot record -->';
                }
                return '<!-- SendRecordedToEncoder::getSaveDVRButton -->' . SendRecordedToEncoder::getSaveDVRButton($key, $live_servers_id, $class);
                break;
            case "save_the_moment":
                $obj2 = AVideoPlugin::getDataObjectIfEnabled('SendRecordedToEncoder');
                if (empty($obj2) || empty($obj2->saveTheMomentEnable)) {
                    return '<!-- SendRecordedToEncoder saveDVREnable is not present -->';
                }
                if ($obj->controllButtonsShowOnlyToAdmin_save_dvr && !User::isAdmin()) {
                    return '<!-- User Cannot save DVR controllButtonsShowOnlyToAdmin_save_dvr -->';
                }
                if (!self::userCanRecordLive(User::getId())) {
                    return '<!-- User Cannot record -->';
                }
                $class .= 'btn btn-warning ';
                return '<!-- SendRecordedToEncoder::getsaveTheMomentButton -->' . SendRecordedToEncoder::getsaveTheMomentButton($key, $live_servers_id, $class);
                break;
            case "download_the_moment":
                $obj2 = AVideoPlugin::getDataObjectIfEnabled('SendRecordedToEncoder');
                if (empty($obj2) || empty($obj2->downloadTheMomentEnable)) {
                    return '<!-- SendRecordedToEncoder saveDVREnable is not present -->';
                }
                if ($obj->controllButtonsShowOnlyToAdmin_save_dvr && !User::isAdmin()) {
                    return '<!-- User Cannot save DVR controllButtonsShowOnlyToAdmin_save_dvr -->';
                }
                if (!self::userCanRecordLive(User::getId())) {
                    return '<!-- User Cannot record -->';
                }
                $class .= 'btn btn-info ';
                return '<!-- SendRecordedToEncoder::getsaveTheMomentButton -->' . SendRecordedToEncoder::getdownloadTheMomentButton($key, $live_servers_id, $class);
                break;
            default:
                return '';
        }
        if ($iconsOnly) {
            $label = "";
        }

        $html = "<button class='{$buttonClass} {$class}' id='{$id}'  data-toggle=\"tooltip\" data-placement=\"bottom\" title=\"{$tooltip}\"><i class='{$iconClass}'></i> <span class='hidden-sm hidden-xs'>{$label}</span> {$afterLabel}";
        $html .= "<script>$(document).ready(function () {
            $('#{$id}').click(function(){
        modal.showPleaseWait();
                $.ajax({
                    url: '{$global['webSiteRootURL']}plugin/Live/control.json.php',
                    type: 'post',
                    data: {command: '$command', key: '{$key}', live_servers_id: '{$live_servers_id}', globalToken: '" . getToken(300) . "'},
                    success: function (response) {
                        console.log('getDropButton called');
                        console.log(response);

                        modal.hidePleaseWait();
                        if (response.error) {
                            avideoToastError('" . __('Error') . " '+response.msg);
                        } else{
                            $('#streamkey, .streamkey').val(response.newkey);
                            avideoToastSuccess('" . __('Success') . " '+response.msg);
                        }
                    }
                });
            });
    });</script>";
        $html .= "</button>";
        return $html;
    }

    public static function getRecordControlls($key, $live_servers_id = 0, $iconsOnly = false)
    {
        if (!User::canStream()) {
            return "";
        }

        $btn = "<div class=\"btn-group justified\">";
        $btn .= self::getButton("record_start", $key, $live_servers_id, $iconsOnly);
        $btn .= self::getButton("record_stop", $key, $live_servers_id, $iconsOnly);
        $btn .= "</div>";

        return $btn;
    }

    public static function getAllControlls($key, $live_servers_id = 0, $iconsOnly = false, $btnClass = '')
    {
        global $global;
        if (!Live::canManageLiveFromLiveKey($key, User::getId())) {
            return '';
        }

        $btn = "<div class=\"btn-group justified recordLiveControlsDiv keepLabels\" style=\"display: none;\" id=\"liveControls\">";
        //$btn .= self::getButton("drop_publisher", $live_transmition_id, $live_servers_id);
        $btn .= self::getButton("save_dvr", $key, $live_servers_id, $iconsOnly, '', $btnClass);
        $btn .= self::getButton("save_the_moment", $key, $live_servers_id, $iconsOnly, '', $btnClass);
        $btn .= self::getButton("download_the_moment", $key, $live_servers_id, $iconsOnly, '', $btnClass);
        $btn .= self::getButton("drop_publisher_reset_key", $key, $live_servers_id, $iconsOnly, '', $btnClass);
        $btn .= self::getButton("record_start", $key, $live_servers_id, $iconsOnly, '', $btnClass);
        $btn .= self::getButton("record_stop", $key, $live_servers_id, $iconsOnly, '', $btnClass);
        $btn .= "</div>";
        $btn .= "<script src=\"{$global['webSiteRootURL']}plugin/Live/view/isOnlineLabel.js\"></script>";

        return $btn;
    }

    public static function getRestreamer($live_servers_id = -1)
    {
        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj->useLiveServers)) {
            if ($live_servers_id < 0) {
                $live_servers_id = self::getCurrentLiveServersId();
            }
            $ls = new Live_servers($live_servers_id);
            if (!empty($ls->getRestreamerURL())) {
                $url = str_replace('/var/www/html/AVideo/', '/', $ls->getRestreamerURL());
                return $url;
            }
        }
        $url = str_replace('/var/www/html/AVideo/', '/', $obj->restreamerURL);
        return $url;
    }

    public static function getControl($live_servers_id = -1)
    {
        $obj = AVideoPlugin::getObjectData("Live");
        _error_log("Live::getControl: live_servers_id={$live_servers_id}, useLiveServers=" . json_encode(@$obj->useLiveServers));
        if (!empty($obj->useLiveServers) && !empty($live_servers_id)) {
            if ($live_servers_id < 0) {
                $live_servers_id = self::getCurrentLiveServersId();
                _error_log("Live::getControl: getCurrentLiveServersId returned {$live_servers_id}");
            }
            $ls = new Live_servers($live_servers_id);
            $lsControlURL = $ls->getControlURL();
            _error_log("Live::getControl: Live_servers({$live_servers_id}) controlURL={$lsControlURL}");
            if (!empty($lsControlURL)) {
                _error_log("Live::getControl: Returning Live_servers controlURL={$lsControlURL}");
                return $lsControlURL;
            }
        }
        _error_log("Live::getControl: Returning plugin controlURL={$obj->controlURL}");
        return $obj->controlURL;
    }

    public static function getRTMPLink($users_id, $forceIndex = false, $doNotCheckUser = false)
    {
        $key = self::getKeyFromUser($users_id, $doNotCheckUser);
        return self::getRTMPLinkFromKey($key, $forceIndex);
    }

    public static function getRTMPLinkFromKey($key, $forceIndex = false)
    {
        $lso = new LiveStreamObject($key);

        return $lso->getRTMPLink($forceIndex);
    }

    public static function getRTMPLinkWithOutKey($users_id, $short = true)
    {
        $lso = new LiveStreamObject(self::getKeyFromUser($users_id));

        return $lso->getRTMPLinkWithOutKey($short);
    }

    public static function getRTMPLinkWithOutKeyFromKey($key)
    {
        $lso = new LiveStreamObject($key);

        return $lso->getRTMPLinkWithOutKey();
    }

    public static function getKeyFromUser($users_id, $doNotCheckUser = false)
    {
        if (!isCommandLineInterface() && !$doNotCheckUser && (!User::isLogged() || ($users_id !== User::getId() && !User::isAdmin()))) {
            return false;
        }
        $user = new User($users_id);
        $trasnmition = LiveTransmition::createTransmitionIfNeed($users_id);
        if (empty($trasnmition)) {
            _error_log("Live::getKeyFromUser error on create live transmission {$users_id} ");
            return false;
        }
        if (empty($trasnmition['key'])) {
            _error_log("Live::getKeyFromUser error on get key " . json_encode($trasnmition));
            return false;
        }
        return $trasnmition['key'];
    }

    public static function getDynamicKey($key)
    {
        $objLive = AVideoPlugin::getDataObject("Live");
        if ($objLive->allowMultipleLivesPerUser) {
            $key .= '-' . date('His');
        }
        return $key;
    }

    public static function getPlayerServer($ignoreCDN = false, $live_servers_id = null)
    {
        $obj = AVideoPlugin::getObjectData("Live");
        /**
         * @var string $url
         */
        $url = $obj->playerServer;
        if (empty($ignoreCDN)) {
            $url = getCDNOrURL($url, 'CDN_Live');
        }
        if (!empty($obj->useLiveServers)) {
            $ls = new Live_servers($live_servers_id ?? self::getLiveServersIdRequest());
            if (!empty($ls->getPlayerServer())) {
                $url = $ls->getPlayerServer();
                if (empty($ignoreCDN)) {
                    $url = getCDNOrURL($url, 'CDN_LiveServers', $ls->getId());
                }
            }
        }
        //$url = str_replace("encoder.gdrive.local", "192.168.1.18", $url);
        return $url;
    }

    public static function getUseAadaptiveMode()
    {
        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj->useLiveServers)) {
            $ls = new Live_servers(self::getCurrentLiveServersId());
            return $ls->getUseAadaptiveMode();
        }
        return $obj->useAadaptiveMode;
    }

    public static function getRemoteFile()
    {
        return self::getRemoteFileFromLiveServersID(self::getCurrentLiveServersId());
    }

    public static function getRemoteFileFromLiveServersID($live_servers_id)
    {
        global $global;
        $obj = AVideoPlugin::getObjectData("Live");
        if (empty($live_servers_id) || !empty($obj->useLiveServers)) {
            $ls = new Live_servers($live_servers_id);
            $url = $ls->getGetRemoteFile();
            if (isValidURL($url)) {
                return $url;
            }
        }
        return "{$global['webSiteRootURL']}plugin/Live/standAloneFiles/getRecordedFile.php";
    }

    public static function getRemoteFileFromRTMPHost($rtmpHostURI)
    {
        $live_servers_id = Live_servers::getServerIdFromRTMPHost($rtmpHostURI);
        return self::getRemoteFileFromLiveServersID($live_servers_id);
    }

    /**
     * Gate for NGINX-RTMP callback endpoints (on_publish_done, on_record_done, etc.).
     * Allows the request if it comes from a private/loopback IP (Docker/local NGINX)
     * OR if it presents the correct callbackSecret configured in the Live plugin settings.
     * On rejection, logs IP/method/agent for identification and explains how to fix the config.
     * Call this at the very top of each callback file, before any parse_str() overwrites $_GET.
     *
     * NOTE: pointing your NGINX/RTMP domain to a loopback/private address via /etc/hosts is
     * NOT a supported fix — it only works because it makes REMOTE_ADDR look private/loopback
     * to this check. Use the "RTMP Callback Secret" setting instead (see log message below).
     */
    public static function assertRtmpCallbackAllowed()
    {
        $trace      = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $callerFile = basename($trace[1]['file'] ?? $trace[0]['file'] ?? 'unknown');
        $secretParam      = $_GET['secret'] ?? '';
        $liveOpts         = AVideoPlugin::getDataObject('Live');
        $secretConfigured = $liveOpts->callbackSecret ?? '';
        $fromPrivateIP    = isPrivateOrLoopbackIP($_SERVER['REMOTE_ADDR'] ?? '');
        $secretMatches    = !empty($secretConfigured) && hash_equals($secretConfigured, $secretParam);

        if ($fromPrivateIP || $secretMatches) {
            return; // allowed
        }

        $remoteIP  = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = preg_replace('/[\r\n]+/', ' ', $_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
        $method    = $_SERVER['REQUEST_METHOD'] ?? 'unknown';
        $impact = [
            'on_publish.php'      => 'the live stream will be REJECTED and will not start playing',
            'on_publish_done.php' => 'the live stream will not be marked as finished/offline',
            'on_record_done.php'  => 'the finished recording will NOT be sent to SendRecordedToEncoder and the video will NOT be saved',
        ][$callerFile] ?? 'this RTMP callback will be blocked';
        _error_log("{$callerFile}: BLOCKED an RTMP callback because it did not come from a private/loopback IP and no valid callbackSecret was presented — impact: {$impact}. ip={$remoteIP} method={$method} agent={$userAgent}", AVideoLog::$SECURITY);

        if (empty($secretConfigured)) {
            _error_log("{$callerFile}: callbackSecret is not set. If your NGINX/Live Server runs on a different host than this app (so REMOTE_ADDR={$remoteIP} is not private/loopback), go to Admin > Plugins > Live > Settings, set a strong \"RTMP Callback Secret\", then add ?secret=YOUR_SECRET to the on_publish/on_publish_done/on_record_done URLs in nginx.conf. Do NOT try to work around this via /etc/hosts — that only masks the real IP seen by this check.", AVideoLog::$SECURITY);
        } else {
            _error_log("{$callerFile}: callbackSecret is configured but the request did not present the correct secret. Check that ?secret=YOUR_SECRET is appended to {$callerFile} in nginx.conf", AVideoLog::$SECURITY);
        }

        http_response_code(403);
        die();
    }

    public static function getLiveServersIdRequest()
    {
        if (empty($_REQUEST['live_servers_id'])) {
            if (!empty($_POST['tcurl'])) {
                $url = $_POST['tcurl'];
            }
            if (empty($url)) {
                $url = @$_POST['swfurl'];
            }
            if (!empty($url)) {
                return Live_servers::getServerIdFromRTMPHost($url);
            }
            return 0;
        }
        return intval($_REQUEST['live_servers_id']);
    }

    public static function getLiveScheduleIdRequest()
    {
        if (!empty($_REQUEST['live_schedule_id'])) {
            return intval($_REQUEST['live_schedule_id']);
        }
        if (!empty($_REQUEST['live_schedule'])) {
            return intval($_REQUEST['live_schedule']);
        }
        return 0;
    }

    public static function getM3U8File($uuid, $doNotProtect = false, $ignoreCDN = false)
    {
        $live_servers_id = self::getLiveServersIdRequest();
        $lso = new LiveStreamObject($uuid, $live_servers_id, false, false);
        $parts = self::getLiveParametersFromKey($uuid);
        $allowOnlineIndex = false;
        if (!empty($parts['live_index'])) {
            $allowOnlineIndex = $parts['live_index'];
        } elseif (!empty($_REQUEST['live_index'])) {
            $allowOnlineIndex = false;
        }
        //_error_log("Live:getM3U8File($uuid) ". json_encode($parts));
        return $lso->getM3U8($doNotProtect, $allowOnlineIndex, $ignoreCDN);
    }

    public function getDisableGifThumbs()
    {
        $o = $this->getDataObject();
        return $o->disableGifThumbs;
    }

    public function getStatsURL($live_servers_id = 0)
    {
        if (isDocker() && empty($live_servers_id)) {
            return getDockerStatsURL();
        }
        if (!empty($live_servers_id)) {
            $liveServer = new Live_servers($live_servers_id);
            if ($liveServer->getStats_url()) {
                return $liveServer->getStats_url();
            }
        }
        return $this->getDataObject()->stats;
    }

    public function getStatsObject($live_servers_id = 0, $force_recreate = false, $tries = 0)
    {
        global $global, $getStatsObject;
        $live_servers_id = intval($live_servers_id);
        if ($force_recreate) {
            unset(self::$publishedKeysFromStats[$live_servers_id], $getStatsObject[$live_servers_id]);
        }

        if (!empty($global['disableGetStatsObject'])) {
            return [];
        }

        if (!function_exists('simplexml_load_file')) {
            _error_log("Live::getStatsObject: You need to install the simplexml_load_file function to be able to see the Live stats", AVideoLog::$ERROR);
            return false;
        }
        if (!isset($global['isStatsAccessible'])) {
            $global['isStatsAccessible'] = array();
        }
        $name = "live_servers_id_{$live_servers_id}_getStatsObject" . self::getStatsCacheVersion();
        $cacheHandler = new LiveCacheHandler();
        if (!isset($getStatsObject)) {
            $getStatsObject = [];
        }
        if (empty($force_recreate) && empty($_REQUEST['debug'])) {
            //_error_log("Live::getStatsObject[$live_servers_id] 1: searching for cache");
            if (isset($getStatsObject[$live_servers_id])) {
                //_error_log("Live::getStatsObject[$live_servers_id] 2: return cached result");
                return $getStatsObject[$live_servers_id];
            }
            $result = $cacheHandler->getCache($name, maxLifetime() + 90);

            if (!empty($result)) {
                //_error_log("Live::getStatsObject[$live_servers_id] 3: return cached result $name [lifetime=" . (maxLifetime() + 60) . "]");
                $xml = _json_decode($result);
                $global['isStatsAccessible'][$live_servers_id] = self::getPublishedKeysFromStatsObject($xml, self::getApplicationName($live_servers_id)) !== null;
                return $getStatsObject[$live_servers_id] = $xml;
            }
            //_error_log("Live::getStatsObject[$live_servers_id] 4: cache not found");
        } else {
            //_error_log("Live::getStatsObject[$live_servers_id] 5: forced to be recreated");
        }

        $xml = $this->createCacheStatsObject($live_servers_id, 4);
        unset(self::$publishedKeysFromStats[$live_servers_id]);
        $getStatsObject[$live_servers_id] = $xml;
        return $xml;
    }

    public function createCacheStatsObject($live_servers_id = 0, $timeout = 15)
    {
        if (!function_exists('simplexml_load_file')) {
            _error_log("Live::createCacheStatsObject: You need to install the simplexml_load_file function to be able to see the Live stats", AVideoLog::$ERROR);
            return false;
        }
        global $global, $getStatsObject;
        $live_servers_id = intval($live_servers_id);
        unset(self::$publishedKeysFromStats[$live_servers_id]);
        if (!isset($global['isStatsAccessible'])) {
            $global['isStatsAccessible'] = array();
        }

        if (!AVideoPlugin::isEnabledByName('Live')) {
            _error_log("Live::createCacheStatsObject: live plugin is disabled " . json_encode(debug_backtrace()), AVideoLog::$DEBUG);
            return false;
        }
        $name = "live_servers_id_{$live_servers_id}_getStatsObject" . self::getStatsCacheVersion();
        $cacheHandler = new LiveCacheHandler();
        $cacheHandler->setSuffix($name);
        ini_set('allow_url_fopen ', 'ON');
        $url = $this->getStatsURL($live_servers_id);

        if (!empty($_REQUEST['debug'])) {
            _error_log("Live::getStatsObject $url ");
        }

        $readStarted = time();
        $statsResponse = $this->get_data($url, $timeout);
        $data = $statsResponse['body'];
        if (isset($statsResponse['http_code']) && $statsResponse['http_code'] !== 200) {
            $data = false;
        }
        if (empty($data)) {
            _error_log("Live::getStatsObject RTMP Server ($url) is OFFLINE timeout={$timeout} we could not connect on it => live_servers_id = ($live_servers_id) ", AVideoLog::$ERROR);
            $data = '<?xml version="1.0" encoding="utf-8" ?><?xml-stylesheet type="text/xsl" href="stat.xsl" ?><rtmp><server><application><name>' . self::STATS_UNAVAILABLE_NAME . '</name><live><nclients>0</nclients></live></application></server></rtmp>';
        } else if (!empty($_REQUEST['debug'])) {
            _error_log("Live::getStatsObject $data ");
        }
        $previousLibxmlState = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data);
        if ($xml === false) {
            $this->logStatsXMLFailure($url, $live_servers_id, $timeout, $data, $statsResponse);
        }
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlState);
        $xml = json_encode($xml);
        $xml = _json_decode($xml);
        if (is_object($xml)) {
            // when it was read: the cached statistics can be older than a publish or an end (getPublishedKeysFromStats())
            $xml->avideoStatsTime = $readStarted;
        }
        $getStatsObject[$live_servers_id] = $xml;
        $cacheHandler->setCache($xml);
        // the "Unavailable" placeholder above is an object too: an unreadable live server is not a server without lives
        $global['isStatsAccessible'][$live_servers_id] = self::getPublishedKeysFromStatsObject($xml, self::getApplicationName($live_servers_id)) !== null;
        return $xml;
    }

    static function isStatsAccessible($live_servers_id)
    {
        global $global;

        $live_servers_id = intval($live_servers_id);
        if (!in_array($live_servers_id, self::getStatsServersIds(), true)) {
            return false;
        }
        if (!isset($global['isStatsAccessible'][$live_servers_id])) {
            $l = AVideoPlugin::loadPlugin('Live');
            $l->getStatsObject($live_servers_id);
        }

        return !empty($global['isStatsAccessible']) && !empty($global['isStatsAccessible'][$live_servers_id]);
    }

    public function get_data($url, $timeout)
    {
        global $global;
        $response = [
            'body' => false,
            'http_code' => null,
            'content_type' => null,
            'effective_url' => $url,
            'error' => null,
            'headers' => [],
        ];
        if (!IsValidURL($url)) {
            _error_log("Live::getStatsObject get_data($url, $timeout) invalid URL");
            $response['error'] = 'invalid URL';
            return $response;
        }

        //_error_log_debug("Live::getStatsObject get_data($url, $timeout) ");
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
            curl_setopt($ch, CURLOPT_HEADER, true);
            if (!empty($timeout)) {
                curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout + 10);
            }
            $rawResponse = curl_exec($ch);
            if ($rawResponse === false) {
                $response['error'] = curl_error($ch);
            } else {
                $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
                $response['body'] = remove_utf8_bom(substr($rawResponse, $headerSize));
                $response['http_code'] = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
                $response['content_type'] = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
                $response['effective_url'] = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $url;
                $response['headers'] = preg_split("/\r\n|\n|\r/", trim(substr($rawResponse, 0, $headerSize)));
            }
            return $response;
        }

        $body = url_get_contents($url, '', $timeout, false, false, false);
        $response['body'] = $body;
        return $response;
    }

    private function logStatsXMLFailure($url, $live_servers_id, $timeout, $data, $statsResponse)
    {
        $libxmlErrors = libxml_get_errors();
        $libxmlMessages = [];
        foreach ($libxmlErrors as $error) {
            $message = trim($error->message);
            $libxmlMessages[] = "line {$error->line}, column {$error->column}: {$message}";
        }

        $summary = [
            'requested_url' => $url,
            'effective_url' => empty($statsResponse['effective_url']) ? $url : $statsResponse['effective_url'],
            'http_code' => isset($statsResponse['http_code']) ? $statsResponse['http_code'] : null,
            'content_type' => empty($statsResponse['content_type']) ? null : $statsResponse['content_type'],
            'timeout' => $timeout,
            'live_servers_id' => $live_servers_id,
            'error' => empty($statsResponse['error']) ? null : $statsResponse['error'],
            'headers' => empty($statsResponse['headers']) ? [] : $statsResponse['headers'],
            'body_preview' => $this->sanitizeStatsLogPreview($data),
            'libxml_errors' => $libxmlMessages,
        ];

        _error_log("Live::getStatsObject invalid XML response " . json_encode($summary), AVideoLog::$ERROR);
    }

    private function sanitizeStatsLogPreview($data)
    {
        $data = preg_replace('/\s+/', ' ', trim($data));
        return substr($data, 0, 1000);
    }

    public function getChartTabs()
    {
        if (!User::canStream()) {
            return '';
        }
        return '<li><a data-toggle="tab" id="liveVideos" href="#liveVideosMenu"><i class="fas fa-play-circle"></i> ' . __('Live videos') . '</a></li>';
    }

    public function getChartContent()
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/Live/report.php';
    }

    public static function saveHistoryLog($key)
    {
        // Record viewer activity only for the current broadcast, never a finished history with the same key.
        $latest = LiveTransmitionHistory::getLatest($key, null, true);

        if (!empty($latest)) {
            LiveTransmitionHistoryLog::addLog($latest['id']);
        }
    }

    public function dataSetup()
    {
        $obj = $this->getDataObject();
        if (!isLive() || $obj->disableDVR) {
            return "";
        }
        return "liveui: true, liveTracker: {trackingThreshold: 0}";
    }

    public static function stopLive($users_id)
    {
        if (!User::isAdmin() && User::getId() != $users_id) {
            return false;
        }
        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj)) {
            $lt = new LiveTransmition(0);
            $lt->loadByUser($users_id);
            $key = $lt->getKey();
            return self::stopLiveFromkey($key);
        }
    }

    public static function stopLiveFromkey($key)
    {
        // same charset used by getLiveParametersFromKey(); blocks path traversal into hls_path concatenation below
        $key = preg_replace('/[^a-z0-9_-]/i', '', $key);

        if (!User::isAdmin()) {
            $responseObj = new stdClass();
            $responseObj->error = true;
            $responseObj->code = 0;
            $responseObj->msg = "User is not admin.";
            return $responseObj;
        }

        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj)) {
            $server = str_replace(["stats", "stat"], "", $obj->stats);
            if (isDocker()) {
                $server = 'http://live:8080/';
            }
            $appName = self::getApplicationName();
            $url = "{$server}control/drop/publisher?app={$appName}&name=$key";

            $responseObj = url_get_response($url);

            _error_log("stopLiveFromkey($key) {$url} HTTP Code: " . $responseObj->code);

            if (!$responseObj->error) {
                $dir = $obj->hls_path . "/$key";
                if (is_dir($dir)) {
                    rrmdir($dir);
                }
            }
        } else {
            $responseObj = new stdClass();
            $responseObj->error = true;
            $responseObj->code = 0;
            $responseObj->msg = "Live plugin object data is empty.";
        }

        return $responseObj;
    }




    // not implemented yet
    public static function startRecording($users_id)
    {
        if (!User::isAdmin() && User::getId() != $users_id) {
            return false;
        }
        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj)) {
            $server = str_replace("stats", "", $obj->stats);
            $lt = new LiveTransmition(0);
            $lt->loadByUser($users_id);
            $key = $lt->getKey();
            $appName = self::getApplicationName();
            $url = "{$server}control/record/start?app={$appName}&name=$key";
            url_get_contents($url, '', 0, false, false, false);
        }
    }

    public static function getApplicationName($live_servers_id = -1)
    {
        $rtmpServer = self::getServer($live_servers_id);
        $parts = explode('/', rtrim((string) parse_url($rtmpServer, PHP_URL_PATH), '/'));
        $live = end($parts);

        if (!preg_match('/^live/i', $live)) {
            $live = 'live';
        }
        return trim($live);
    }

    // not implemented yet
    public static function stopRecording($users_id)
    {
        if (!User::isAdmin() && User::getId() != $users_id) {
            return false;
        }
        $obj = AVideoPlugin::getObjectData("Live");
        if (!empty($obj)) {
            $server = str_replace("stats", "", $obj->stats);
            $lt = new LiveTransmition(0);
            $lt->loadByUser($users_id);
            $key = $lt->getKey();
            $appName = self::getApplicationName();
            $url = "{$server}control/record/stop?app={$appName}&name=$key";
            url_get_contents($url);
        }
    }

    public static function getLinkToLiveFromUsers_id($users_id, $live_schedule_id = 0)
    {
        $live_servers_id = self::getCurrentLiveServersId();
        return self::getLinkToLiveFromUsers_idAndLiveServer($users_id, $live_servers_id, null, $live_schedule_id);
    }

    public static function getLinkToLiveFromUsers_idAndLiveServer($users_id, $live_servers_id, $live_index = null, $live_schedule_id = 0)
    {
        if (empty($users_id)) {
            return false;
        }
        global $global;
        $user = new User($users_id);
        if (empty($user->getChannelName())) {
            return false;
        }
        return self::getLinkToLiveFromChannelNameAndLiveServer($user->getChannelName(), $live_servers_id, $live_index, $live_schedule_id);
    }

    public static function getLinkToLiveFromChannelNameAndLiveServer($channelName, $live_servers_id, $live_index = null, $live_schedule_id = 0)
    {
        global $global;
        $live_servers_id = intval($live_servers_id);
        $channelName = trim($channelName);
        if (empty($channelName)) {
            return false;
        }

        $obj = AVideoPlugin::getDataObject('Live');

        if (empty($obj->useLiveServers)) {
            $live_servers_id = 0;
        }

        $url = "{$global['webSiteRootURL']}live/{$live_servers_id}/" . urlencode($channelName);

        $live_schedule_id = intval($live_schedule_id);
        if (!empty($live_schedule_id)) {
            $url = "{$url}/ls/{$live_schedule_id}";
        }

        $live_index = LiveStreamTitle::normalizeIndex($live_index ?? $_REQUEST['live_index'] ?? '');
        if (!empty($live_index)) {
            $url .= '/' . urlencode($live_index);
        }

        $playlists_id_live = getLivePlaylistId();
        if (!empty($playlists_id_live)) {
            $url = addQueryStringParameter($url, 'playlists_id_live', $playlists_id_live);
        }

        //var_dump($url, $channelName, $live_servers_id, $live_index, $live_schedule_id);
        //return "{$global['webSiteRootURL']}plugin/Live/?live_servers_id={$live_servers_id}&c=" . urlencode($channelName);
        return $url;
    }

    public static function getAvailableLiveServersId()
    {
        $ls = self::getAvailableLiveServer();
        if (empty($ls)) {
            return 0;
        } else {
            return intval($ls->live_servers_id);
        }
    }

    public static function getLastServersIdFromUser($users_id)
    {
        $last = LiveTransmitionHistory::getLatestFromUser($users_id);
        if (empty($last)) {
            return 0;
        } else {
            return intval($last['live_servers_id']);
        }
    }

    public static function getLastsLiveHistoriesFromUser($users_id, $count = 10)
    {
        return LiveTransmitionHistory::getLastsLiveHistoriesFromUser($users_id, $count);
    }

    public static function getLinkToLiveFromUsers_idWithLastServersId($users_id)
    {
        $live_servers_id = self::getLastServersIdFromUser($users_id);
        return self::getLinkToLiveFromUsers_idAndLiveServer($users_id, $live_servers_id);
    }

    public static function getCurrentLiveServersId()
    {
        $live_servers_id = self::getLiveServersIdRequest();
        if ($live_servers_id) {
            return $live_servers_id;
        } else {
            return self::getAvailableLiveServersId();
        }
    }

    public function getVideosManagerListButtonTitle()
    {
        global $global;
        if (!User::isAdmin()) {
            return "";
        }
        $btn = '<button type="button" class="content-chip content-recording-chip" onclick="avideoModalIframeSmall(\\\'' . $global['webSiteRootURL'] . 'plugin/Live/view/recordingInfo.php?videos_id=\' + Number(row.id) + \'\\\');" title="' . __('View original broadcast information') . '"><i class="fas fa-broadcast-tower text-primary" aria-hidden="true"></i><span>' . __('Live recording') . '</span></button>';
        // The manager hook is inserted into a JavaScript string with access to its video row.
        return "' + (Number.isInteger(Number(row.live_transmitions_history_id)) && Number(row.live_transmitions_history_id) > 0 ? '" . $btn . "' : '') + '";
    }

    public function getPluginMenu()
    {
        global $global;

        $obj = $this->getDataObject();

        $btn = '<button onclick="avideoModalIframeLarge(\'' . $global['webSiteRootURL'] . 'plugin/Live/view/editor.php\');" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fa fa-edit"></i> ' . __('Edit Live Servers') . '</button>';
        $btn .= '<button onclick="avideoAjax(webSiteRootURL+\'plugin/Live/view/finishAll.json.php\', {globalToken: \'' . getToken(300) . '\'});" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fas fa-ban"></i> ' . __('Mark all as finished') . '</button>';
        $btn .= '<button onclick="avideoAjax(webSiteRootURL+\'plugin/Live/view/deleteHistory.json.php\', {globalToken: \'' . getToken(300) . '\'});" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fas fa-trash"></i> ' . __('Delete History') . '</button>';

        if ($obj->useLiveServers) {
            $servers = Live_servers::getAll();
            foreach ($servers as $value) {
                $btn .= '<button onclick="avideoModalIframe(\'' . $global['webSiteRootURL'] . 'plugin/Live/test.php?statsURL=' . urlencode($value['stats_url']) . '\');" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fas fa-satellite-dish"></i> ' . __('Test Server') . ' ' . $value['id'] . '</button>';
            }
        } else {
            $btn .= '<button onclick="avideoModalIframe(\'' . $global['webSiteRootURL'] . 'plugin/Live/test.php?statsURL=' . urlencode($this->getStatsURL()) . '\');" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fas fa-satellite-dish"></i> ' . __('Test Stats') . '</button>';
        }
        return $btn;
    }

    public static function checkAllFromStats($force_recreate = false)
    {
        if ($force_recreate) {
            foreach (self::getStatsServersIds() as $serverId) {
                self::getPublishedKeysFromStats($serverId, true);
            }
        }
        self::finishAllFromStats();
        self::unfinishAllFromStats();
    }

    /**
     * Finishes the history rows of streams the live server no longer publishes. Compared with the raw statistics
     * (getPublishedKeysFromStats()), never with getStatsApplications(): that list depends on who is asking (private and
     * unlisted lives are hidden from visitors and the RTMP callbacks), stops at $_REQUEST['name'] (every RTMP callback
     * sets it) and is empty when the live server could not be read, so it used to finish streams that were still live.
     */
    public static function finishAllFromStats()
    {
        $obj = AVideoPlugin::getObjectData("Live");
        foreach (self::getStatsServersIds() as $live_servers_id) {
            // without live servers every history row is on the only server, whatever live_servers_id it saved
            $lives = LiveTransmitionHistory::getActiveLives(empty($obj->useLiveServers) ? 0 : $live_servers_id, false);
            if (empty($lives)) {
                continue;
            }
            foreach ($lives as $live) {
                if (self::canFinishHistoryRowFromStats($live)) {
                    _error_log("Live::finishAllFromStats finishing history id={$live['id']} live_servers_id={$live_servers_id}: the live server does not publish it");
                    self::reconcileHistoryRow($live, false);
                }
            }
        }
    }

    /**
     * Gives back a history row to every stream the live server publishes (a missed on_publish, or a row finished by
     * mistake). A row finished after the statistics were read stays finished: those statistics are older than its end.
     */
    public static function unfinishAllFromStats($force_recreate = false)
    {
        foreach (self::getStatsServersIds() as $live_servers_id) {
            $published = self::getPublishedKeysFromStats($live_servers_id, $force_recreate);
            if (empty($published['keys']) || !is_numeric($published['age'])) {
                continue;
            }
            foreach (array_keys($published['keys']) as $key) {
                $key = (string) $key;
                $row = LiveTransmitionHistory::getLatestFromKeyAndServer($key, $live_servers_id);
                if ($row === null || isBot(false)) {
                    continue;
                }
                if (!empty($row['finished'])) {
                    $secondsSinceFinished = isset($row['seconds_since_finished']) ? intval($row['seconds_since_finished']) : null;
                    if (!self::shouldRestoreFinishedRow($secondsSinceFinished, $published['age'])) {
                        continue;
                    }
                    if ($secondsSinceFinished <= LiveTransmitionHistory::$reconnectionTimeoutInMinutes * 60) {
                        _error_log("unfinishAllFromStats the live server publishes {$key}, restoring history id={$row['id']}");
                        self::reconcileHistoryRow($row, true);
                        continue;
                    }
                    // finished long ago: this is another transmission, it gets its own row below
                } elseif (!empty($row['id'])) {
                    // already active: nothing to give back (saving it again would only write one row per stream)
                    continue;
                }
                // the live server publishes a stream that has no active row (on_publish was lost)
                $lt = LiveTransmition::keyExists($key);
                if (!empty($lt)) {
                    $lth = new LiveTransmitionHistory();
                    $lth->setTitle(self::getBroadcastTitleHTML($key, $lt));
                    $lth->setDescription($lt['description']);
                    $lth->setKey($key);
                    $lth->setUsers_id($lt['users_id']);
                    $lth->setLive_servers_id($live_servers_id);
                    $id = $lth->saveIfStillMissing($row['id'] ?? 0);
                    if ($id) {
                        _error_log("unfinishAllFromStats saved history id={$id}");
                        self::notifyHistoryStatusFromStats($id, true);
                    }
                }
            }
        }
    }

    /**
     * @return int[] live servers whose statistics are compared with the history (0 when live servers are not used)
     */
    public static function getStatsServersIds()
    {
        $obj = AVideoPlugin::getObjectData("Live");
        if (empty($obj->useLiveServers)) {
            return [0];
        }
        $ids = [];
        foreach (Live_servers::getAllActive() ?: [] as $liveS) {
            // No URL means unknown. getStatsURL() would fall back to a different server.
            if (!empty($liveS['stats_url'])) {
                $ids[] = intval($liveS['id']);
            }
        }
        return $ids;
    }

    /**
     * live_servers_id whose statistics list the stream of a history row
     */
    public static function getStatsServerIdForHistory($live_servers_id)
    {
        $obj = AVideoPlugin::getObjectData("Live");
        return empty($obj->useLiveServers) ? 0 : intval($live_servers_id);
    }

    /**
     * Streams a live server is publishing now, from its RTMP statistics. This is the source of truth for "is this
     * stream on the server": it does not depend on who is asking or on the request (getStats() does), and a stream
     * that only has players left is not published.
     *
     * @return array|null ['keys' => [stream name => true], 'age' => seconds since the statistics were read (null when
     *                    unknown)], or null when that is unknown: no statistics configured, or the live server could
     *                    not be read. Unknown never means offline.
     */
    public static function getPublishedKeysFromStats($live_servers_id = 0, $force_recreate = false)
    {
        $live_servers_id = intval($live_servers_id);
        if (empty($force_recreate) && array_key_exists($live_servers_id, self::$publishedKeysFromStats)) {
            $published = self::$publishedKeysFromStats[$live_servers_id];
            if (isset($published['age'])) {
                $published['age'] += time() - $published['measured'];
                unset($published['measured']);
            }
            return $published;
        }
        $published = null;
        if (in_array($live_servers_id, self::getStatsServersIds(), true)) {
            $live = AVideoPlugin::loadPlugin("Live");
            $xml = $live->getStatsObject($live_servers_id, $force_recreate);
            $published = self::getPublishedKeysFromStatsObject($xml, self::getApplicationName($live_servers_id));
        }
        self::$publishedKeysFromStats[$live_servers_id] = $published;
        if (isset($published['age'])) {
            self::$publishedKeysFromStats[$live_servers_id]['measured'] = time();
        }
        return $published;
    }

    /**
     * @param object $xml statistics as getStatsObject() returns them (nginx-rtmp stat XML decoded from JSON)
     * @return array|null see getPublishedKeysFromStats()
     */
    public static function getPublishedKeysFromStatsObject($xml, $applicationName = 'live')
    {
        if (empty($xml) || !is_object($xml) || empty($xml->server)) {
            return null;
        }
        $found = false;
        $servers = is_array($xml->server) ? $xml->server : [$xml->server];
        $keys = [];
        foreach ($servers as $server) {
            if (!is_object($server) || empty($server->application)) {
                continue;
            }
            $applications = is_array($server->application) ? $server->application : [$server->application];
            foreach ($applications as $application) {
                if (!is_object($application) || !isset($application->name) || !is_string($application->name)) {
                    continue;
                }
                if ($application->name === self::STATS_UNAVAILABLE_NAME) {
                    return null;
                }
                if ($application->name !== $applicationName) {
                    continue;
                }
                if (!is_object($application->live ?? null)) {
                    return null;
                }
                $found = true;
                if (empty($application->live->stream)) {
                    if (($application->live->stream ?? null) !== [] && (string) ($application->live->nclients ?? '') !== '0') {
                        return null;
                    }
                    continue;
                }
                $streams = is_array($application->live->stream) ? $application->live->stream : [$application->live->stream];
                foreach ($streams as $stream) {
                    if (!is_object($stream) || !is_string($stream->name ?? null) || $stream->name === '') {
                        return null;
                    }
                    if (property_exists($stream, 'publishing')) {
                        $keys[$stream->name] = true;
                    }
                }
            }
        }
        if (!$found) {
            return null;
        }
        $age = null;
        $now = time();
        if (is_numeric($xml->avideoStatsTime ?? null) && $xml->avideoStatsTime > 0 && $xml->avideoStatsTime <= $now) {
            $age = $now - intval($xml->avideoStatsTime);
        }
        return ['keys' => $keys, 'age' => $age];
    }

    /**
     * @return bool|null true when the live server publishes exactly this stream, false when its statistics were read and
     *                   do not list it, null when that is unknown
     */
    public static function getKeyPublicationState($key, $live_servers_id = 0, $force_recreate = false)
    {
        if (empty($key) || !is_string($key)) {
            return null;
        }
        $published = self::getPublishedKeysFromStats(self::getStatsServerIdForHistory($live_servers_id), $force_recreate);
        if ($published === null) {
            return null;
        }
        return isset($published['keys'][$key]);
    }

    /**
     * Whether the statistics prove that the stream of an active history row ended: they do not list it and were read
     * at least PUBLISH_GRACE_SECONDS after the row was saved (a stream that is starting, or statistics cached before
     * the publish, prove nothing). Not being ready to play (no HLS playlist yet) is not being offline.
     */
    public static function canFinishHistoryRowFromStats($row)
    {
        if (empty($row['id']) || empty($row['key']) || !is_string($row['key']) || !empty($row['finished'])) {
            return false;
        }
        if (!is_numeric($row['seconds_since_modified'] ?? null)) {
            return false;
        }
        $secondsSinceModified = intval($row['seconds_since_modified']);
        if ($secondsSinceModified < self::PUBLISH_GRACE_SECONDS) {
            return false;
        }
        $published = self::getPublishedKeysFromStats(self::getStatsServerIdForHistory($row['live_servers_id'] ?? 0));
        if ($published === null) {
            return false;
        }
        return self::shouldFinishHistoryRow(isset($published['keys'][$row['key']]), $secondsSinceModified, $published['age']);
    }

    public static function shouldFinishHistoryRow($isPublished, $secondsSinceModified, $statsAge)
    {
        if ($isPublished !== false || !is_numeric($secondsSinceModified) || !is_numeric($statsAge)) {
            return false;
        }
        // seconds between the last save of the row and the moment the statistics were read
        return intval($secondsSinceModified) - intval($statsAge) >= self::PUBLISH_GRACE_SECONDS;
    }

    /**
     * Whether a finished history row may be active again because the statistics list its stream: only statistics read
     * after the row was finished count (cached statistics older than the end of a live still list it).
     */
    public static function canRestoreHistoryRowFromStats($row)
    {
        if (empty($row['key']) || !is_string($row['key']) || empty($row['finished'])) {
            return false;
        }
        $published = self::getPublishedKeysFromStats(self::getStatsServerIdForHistory($row['live_servers_id'] ?? 0));
        if (empty($published) || !isset($published['keys'][$row['key']])) {
            return false;
        }
        $secondsSinceFinished = $row['seconds_since_finished'] ?? null;
        if ($secondsSinceFinished > LiveTransmitionHistory::$reconnectionTimeoutInMinutes * 60) {
            return false;
        }
        return self::shouldRestoreFinishedRow($secondsSinceFinished, $published['age']);
    }

    public static function shouldRestoreFinishedRow($secondsSinceFinished, $statsAge)
    {
        if (!is_numeric($secondsSinceFinished) || !is_numeric($statsAge)) {
            return false;
        }
        return intval($secondsSinceFinished) > intval($statsAge);
    }

    public static function reconcileHistoryRow($row, $isLive)
    {
        if (!LiveTransmitionHistory::changeStatusIfCurrent($row, $isLive)) {
            return false;
        }
        self::notifyHistoryStatusFromStats($row['id'], $isLive);
        return true;
    }

    /**
     * Tells the open pages (socket) that the reconciliation with the statistics finished or gave back a transmission:
     * no RTMP callback does it in that case. Sent from a background process (no page waits for the socket server, and
     * building the event never runs inside the listing that triggered it), directly on Windows like on_publish.
     */
    public static function notifyHistoryStatusFromStats($liveTransmitionHistory_id, $isLive)
    {
        global $global;
        $liveTransmitionHistory_id = intval($liveTransmitionHistory_id);
        if (empty($liveTransmitionHistory_id)) {
            return false;
        }
        self::getStatsCacheVersion(true);
        if (!AVideoPlugin::isEnabledByName('YPTSocket')) {
            return false;
        }
        if (isWindowsServer()) {
            // setLiveKey resolves omitted indexes from the page request and changes the current player.
            $request = $_REQUEST;
            $player = $GLOBALS['getLiveKey'] ?? null;
            try {
                unset($_REQUEST['live_index'], $_REQUEST['playlists_id_live']);
                return self::sendHistoryStatusSocketNotification($liveTransmitionHistory_id, $isLive);
            } finally {
                $_REQUEST = $request;
                $GLOBALS['getLiveKey'] = $player;
            }
        }
        $command = escapeshellarg(get_php())
            . ' ' . escapeshellarg($global['systemRootPath'] . 'plugin/Live/notifyHistoryStatus.php')
            . ' ' . escapeshellarg((string) $liveTransmitionHistory_id)
            . ' ' . escapeshellarg($isLive ? '1' : '0');
        return execAsync($command);
    }

    /**
     * The same socket event on_publish_done (OFF) and on_publish_socket_notification.php (ON) send, for one transmission.
     */
    public static function sendHistoryStatusSocketNotification($liveTransmitionHistory_id, $isLive)
    {
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id, true);
        if (empty($lth->getKey()) || empty($lth->getFinished()) !== (bool) $isLive) {
            return false;
        }
        $array = setLiveKey($lth->getKey(), $lth->getLive_servers_id());
        $parameters = self::getLiveParametersFromKey($array['key']);
        $array['cleanKey'] = $parameters['cleanKey'];
        if ($isLive) {
            $array['live_transmitions_history_id'] = intval($liveTransmitionHistory_id);
            $array['users_id'] = $lth->getUsers_id();
            $array['isPrivate'] = LiveTransmitionHistory::isPrivate($liveTransmitionHistory_id);
            $array['isPasswordProtected'] = LiveTransmitionHistory::isPasswordProtected($liveTransmitionHistory_id);
            $array['isRebroadcast'] = LiveTransmitionHistory::isRebroadcast($liveTransmitionHistory_id);
            $array['title'] = self::getTitleFromKey($array['key'], $lth->getTitle());
            $array['stats'] = LiveTransmitionHistory::getStatsAndAddApplication($liveTransmitionHistory_id);
            return self::notifySocketStats("socketLiveONCallback", $array);
        }
        $array['stats'] = LiveTransmitionHistory::getStatsAndRemoveApplication($liveTransmitionHistory_id);
        return self::notifySocketStats("socketLiveOFFCallback", $array);
    }

    /**
     * on_publish_done: true when the live server still publishes this key, so the callback belongs to an earlier
     * connection (the encoder reconnected) and must not end the transmission. Reads statistics newer than the callback.
     */
    public static function isKeyStillPublishedAfterPublishDone($key, $live_servers_id)
    {
        return self::getKeyPublicationStateAfterPublishDone($key, $live_servers_id) === true;
    }

    /**
     * @return bool|null whether the live server publishes this key, from statistics read now (null when unknown)
     */
    public static function getKeyPublicationStateAfterPublishDone($key, $live_servers_id)
    {
        // always read the live server again (one request per callback): statistics cached even a second before the
        // stream was dropped still list it
        $published = self::getPublishedKeysFromStats(self::getStatsServerIdForHistory($live_servers_id), true);
        if (empty($published) || !is_numeric($published['age'])) {
            return null;
        }
        return isset($published['keys'][$key]);
    }

    /**
     * on_publish_done: why the callback must not end the transmission ('' = it ends it). A key the live server still
     * publishes belongs to a newer connection. Another clientid alone proves nothing when the statistics say the key is
     * gone: on_publish also runs for a connection nginx then refuses ("already publishing"), which stores its clientid,
     * and a row given back by the reconciliation keeps an earlier one. Only when the statistics cannot be read does
     * the stored publisher decide.
     */
    public static function getPublishDoneIgnoreReason($key, $live_servers_id, $fromAnotherConnection)
    {
        $state = self::getKeyPublicationStateAfterPublishDone($key, $live_servers_id);
        if ($state === true) {
            return 'the live server still publishes this stream';
        }
        if ($state === null && $fromAnotherConnection) {
            return 'it comes from an earlier connection of this stream and the live server statistics are unavailable';
        }
        return '';
    }

    public static function getStatsApplications($force_recreate = false)
    {
        $applications = array();
        $stats = Live::getStats($force_recreate);
        foreach ($stats as $key => $server) {
            if (is_array($server) || is_object($server)) {
                foreach ($server as $key2 => $live) {
                    if (!empty($live->key)) {
                        $applications[] = object_to_array($live);
                    } else if (is_array($live) && !empty($live['key'])) {
                        $applications[] = $live;
                    } else {
                        if ($key2 == 'applications' && is_array($live)) {
                            foreach ($live as $key3 => $value3) {
                                $applications[] = object_to_array($value3);
                            }
                        }
                    }
                }
            }
        }
        return $applications;
    }

    public static function getStats($force_recreate = false)
    {
        global $getStatsLive, $_getStats, $getStatsObject;
        $timeName = "stats.json.php getStats";
        TimeLogStart($timeName);
        if (empty($force_recreate) && empty($_REQUEST['debug'])) {
            if (isset($getStatsLive)) {
                //_error_log('Live::getStats: return cached result');
                return $getStatsLive;
            }
        }

        TimeLogEnd($timeName, __LINE__);
        $obj = AVideoPlugin::getObjectData("Live");
        if (empty($obj->useLiveServers)) {
            if (!empty($_REQUEST['debug'])) {
                _error_log("Live::getStats empty obj->useLiveServers}");;
            }
            //
            //_error_log('getStats getStats 1: ' . ($force_recreate?'force_recreate':'DO NOT force_recreate'));
            $getStatsLive = self::_getStats(0, $force_recreate);
            TimeLogEnd($timeName, __LINE__);
            //_error_log('Live::getStats(0) 1');
            return $getStatsLive;
        } else {
            $rows = Live_servers::getAllActive();
            TimeLogEnd($timeName, __LINE__);

            if (!empty($_REQUEST['debug'])) {
                _error_log("Live::getStats Live_servers::getAllActive total=" . count($rows));
            }
            $liveServers = [];
            foreach ($rows as $key => $row) {
                if (!empty($row['playerServer'])) {
                    //_error_log("getStats getStats: self::_getStats ".json_encode($row));
                    $server = self::_getStats($row['id'], $force_recreate);
                    $server->live_servers_id = $row['id'];
                    $server->playerServer = $row['playerServer'];
                    $liveServers[] = $server;
                }
            }
            TimeLogEnd($timeName, __LINE__);
            if (!empty($liveServers)) {
                return $getStatsLive = $liveServers;
            }
        }
        $ls = Live_servers::getAllActive();
        TimeLogEnd($timeName, __LINE__);
        $liveServers = [];
        $getLiveServersIdRequest = self::getLiveServersIdRequest();
        TimeLogEnd($timeName, __LINE__);
        foreach ($ls as $value) {
            $server = Live_servers::getStatsFromId($value['id'], $force_recreate);
            if (!empty($server) && is_object($server)) {
                $server->live_servers_id = $value['id'];
                $server->playerServer = $value['playerServer'];
                $server->applications = object_to_array($server->applications);
                foreach ($server->applications as $key => $app) {
                    if (self::isAdaptive($app['key'])) {
                        continue;
                    }
                    $_REQUEST['live_servers_id'] = $value['id'];
                    if (empty($app['key'])) {
                        $app['key'] = "";
                    }
                    $server->applications[$key]['m3u8'] = self::getM3U8File($app['key']);
                    $server->applications[$key]['isURL200'] = isURL200($server->applications[$key]['m3u8']);
                }

                $liveServers[] = $server;
            } else {
                _error_log("Live::getStats Live Server NOT found {$value['id']} " . json_encode($server) . " " . json_encode($value));
            }
        }
        TimeLogEnd($timeName, __LINE__);
        if (!empty($_REQUEST['debug'])) {
            _error_log("Live::getStats return " . json_encode($liveServers));;
        }
        $_REQUEST['live_servers_id'] = $getLiveServersIdRequest;
        $getStatsLive = $liveServers;
        return $liveServers;
    }

    public static function isAdaptive($key)
    {
        if (!is_string($key)) {
            _error_log('isAdaptive ERROR ' . _json_encode($key));
            return false;
        }
        if (preg_match('/_(hi|low|mid)$/i', $key)) {
            return true;
        }
        return false;
    }

    public static function getAllServers()
    {
        $obj = AVideoPlugin::getObjectData("Live");
        if (empty($obj->useLiveServers)) {
            return ["id" => 0, "name" => __("Default"), "status" => "a", "rtmp_server" => $obj->server, 'playerServer' => $obj->playerServer, "stats_url" => $obj->stats, "disableDVR" => $obj->disableDVR, "disableGifThumbs" => $obj->disableGifThumbs, "useAadaptiveMode" => $obj->useAadaptiveMode, "protectLive" => $obj->protectLive, "getRemoteFile" => ""];
        } else {
            return Live_servers::getAllActive();
        }
    }

    public static function getAvailableLiveServer()
    {
        global $_getAvailableLiveServer__Live;
        if (isset($_getAvailableLiveServer__Live)) {
            return $_getAvailableLiveServer__Live;
        }
        // create 1 min cache
        $name = "Live::getAvailableLiveServer";
        $return = ObjectYPT::getCache($name, 60, true);
        if (empty($return)) {
            $obj = AVideoPlugin::getObjectData("Live");
            if (empty($obj->useLiveServers)) {
                $return = false;
            } else {
                $stats = getStatsNotifications();
                $liveServers = [];
                $servers = Live_servers::getAllActive();
                foreach ($servers as $value) {
                    $obj = new stdClass();
                    $obj->live_servers_id = $value['id'];
                    $obj->countLiveStream = 0;
                    $liveServers[$value['id']] = $obj;
                }
                /*
                  foreach ($stats['applications'] as $value) {
                  if (!empty($value['live_servers_id'])) {
                  $liveServers[$value['live_servers_id']]->countLiveStream++;
                  }
                  }
                 *
                 */

                usort($liveServers, function ($a, $b) {
                    if ($a->countLiveStream == $b->countLiveStream) {
                        $_getAvailableLiveServer = 0;
                        return 0;
                    }
                    $_getAvailableLiveServer = ($a->countLiveStream < $b->countLiveStream) ? -1 : 1;
                    return $_getAvailableLiveServer;
                });
                if (empty($liveServers[0])) {
                    _error_log("Live::getAvailableLiveServer we could not get server status, try to uncheck useLiveServers parameter from the Live plugin");
                    $_getAvailableLiveServer__Live = [];
                    return [];
                }
                $return = $liveServers[0];
                ObjectYPT::setCache($name, $return);
            }
        }
        $_getAvailableLiveServer__Live = $return;
        return $return;
    }

    public static function canSeeLiveFromLiveKey($key)
    {
        $lt = self::getLiveTransmitionObjectFromKey($key);
        if (empty($lt)) {
            return false;
        }
        return $lt->userCanSeeTransmition();
    }

    /**
     * Used by isLive() for a live selected by ?u=/?c=/?live_schedule=/?live_transmitions_id=: the same object and
     * userCanSeeTransmition() rule as modeYoutubeLive.php/videoEmbeded.php/videoEmbededV2.php. A live not selected
     * by the request (streamer panel, app pages, latestOrLive) keeps today's output. Cached per request; must never
     * call isLive().
     */
    public static function canSeeRequestedLive($livet = null)
    {
        global $_canSeeRequestedLive;
        if (!isset($livet)) {
            $livet = LiveTransmition::getFromRequest();
        }
        if (empty($livet)) {
            return true;
        }
        $id = $livet['id'] ?? 0;
        $isSchedule = !empty($livet['live_schedule']);
        $index = ($isSchedule ? 'schedule_' : 'transmition_') . intval($id) . '_' . intval(User::getId());
        if (!isset($_canSeeRequestedLive[$index])) {
            $lt = $isSchedule ? new Live_schedule($id) : new LiveTransmition($id);
            $_canSeeRequestedLive[$index] = $lt->userCanSeeTransmition();
        }
        return $_canSeeRequestedLive[$index];
    }

    public static function isPasswordProtected($key)
    {
        global $_isPasswordProtected;
        if (empty($key)) {
            return false;
        }
        if (!isset($_isPasswordProtected)) {
            $_isPasswordProtected = array();
        }
        if (!isset($_isPasswordProtected[$key])) {
            $lt = self::getLiveTransmitionObjectFromKey($key);
            if (empty($lt)) {
                $_isPasswordProtected[$key] = false;
            } else {
                $password = $lt->getPassword();
                if (!empty($password)) {
                    $_isPasswordProtected[$key] = true;
                } else {
                    $_isPasswordProtected[$key] = false;
                }
            }
        }
        //var_dump($key, $_isPasswordProtected[$key]);
        return $_isPasswordProtected[$key];
    }


    public static function isRebroadcast($key)
    {
        global $_isRebroadcast;
        if (empty($key)) {
            return false;
        }
        if (!isset($_isRebroadcast)) {
            $_isRebroadcast = array();
        }
        if (!isset($_isRebroadcast[$key])) {
            $lt = self::getLiveTransmitionObjectFromKey($key);
            if (empty($lt)) {
                $_isRebroadcast[$key] = false;
            } else {
                $rb = $lt->getIsRebroadcast();
                if (!empty($rb)) {
                    $_isRebroadcast[$key] = true;
                } else {
                    $_isRebroadcast[$key] = false;
                }
            }
        }
        //var_dump($key, $_isPasswordProtected[$key]);
        return $_isRebroadcast[$key];
    }

    public static function canManageLiveFromLiveKey($key, $users_id)
    {
        if (empty($users_id)) {
            return false;
        }
        $lt = self::getLiveTransmitionObjectFromKey($key);
        if (empty($lt)) {
            return false;
        }
        $user = new User($users_id);
        if ($user->getIsAdmin()) {
            return true;
        }
        $u_id = $lt->getUsers_id();
        return $u_id == $users_id;
    }

    private static function getSocketLiveObject($key, $currentLive)
    {
        // A just-saved or deleted schedule can be stale or absent in the request cache.
        if ($currentLive && self::cleanUpKey($key) === self::cleanUpKey($currentLive->getKey())) {
            return $currentLive;
        }
        return self::getLiveTransmitionObjectFromKey($key);
    }

    /**
     * Restricted to user groups regardless of who is logged in, with the group list each
     * userCanSeeTransmition() checks: a schedule its own groups, a transmission its groups unless hideUserGroups.
     */
    public static function isLiveKeyRestrictedToUserGroups($key, $currentLive = null)
    {
        $lt = self::getSocketLiveObject($key, $currentLive);
        if (empty($lt)) {
            return false;
        }
        if ($lt instanceof Live_schedule) {
            return !empty($lt->getUserGroups());
        }
        $objLive = AVideoPlugin::getDataObject("Live");
        if (!empty($objLive->hideUserGroups)) {
            return false;
        }
        return $lt === $currentLive ? !empty($lt->getGroups(true)) : $lt->isAPrivateLive();
    }

    /** Only annotate the current viewer's already filtered menu, never the shared socket snapshot. */
    public static function getSocketLiveMenuRows($applications)
    {
        foreach ($applications as $index => $app) {
            if (!empty($app['key']) && self::isLiveKeyRestrictedToUserGroups($app['key'])) {
                $applications[$index]['socket_id'] = getSocketLivePublicId($app['key']);
            }
        }
        return $applications;
    }

    public static function isAPrivateLiveFromLiveKey($key)
    {
        $lt = self::getLiveTransmitionObjectFromKey($key);
        if (empty($lt)) {
            return false;
        }
        return $lt->isAPrivateLive();
    }

    public static function getTitleFromUsers_Id($users_id)
    {
        if (empty($users_id)) {
            return '';
        }
        $lt = self::getLiveTransmitionObjectFromUsers_id($users_id);
        if (empty($lt)) {
            return '';
        }
        return self::getTitleFromKey($lt->getKey(), $lt->getTitle());
    }

    public static function getLiveTransmitionObjectFromUsers_id($users_id)
    {
        $latest = LiveTransmitionHistory::getLatestFromUser($users_id);
        if (!empty($latest)) {
            $key = $latest['key'];
        } else {
            $key = self::getLiveKey($users_id);
        }
        return self::getLiveTransmitionObjectFromKey($key);
    }

    public static function getLiveTransmitionObjectFromKey($key)
    {
        global $getLiveTransmitionObjectFromKey;
        if (empty($getLiveTransmitionObjectFromKey)) {
            $getLiveTransmitionObjectFromKey = [];
        }
        $parts = explode("_", $key);
        if (empty($parts[0])) {
            return false;
        }
        if (!isset($getLiveTransmitionObjectFromKey[$parts[0]])) {
            $livet = LiveTransmition::keyExists($parts[0]);
            if (empty($livet)) {
                $getLiveTransmitionObjectFromKey[$parts[0]] = false;
            } else {
                if (!empty($livet['live_schedule_id'])) {
                    $lt = new Live_schedule($livet['live_schedule_id']);
                } else {
                    $lt = new LiveTransmition($livet['id']);
                }

                $getLiveTransmitionObjectFromKey[$parts[0]] = $lt;
            }
        }
        return $getLiveTransmitionObjectFromKey[$parts[0]];
    }

    /*
      static function cleanUpApplication($application){
      if(!is_object($application) || empty($application->name)) {
      return $application;
      }
      $parts = explode('&', $application->name);
      if (!empty($parts[0])) {
      $application->name = $parts[0];
      }
      $parts = explode('&', $application->{$application->name}->stream->name);
      if (!empty($parts[0])) {
      $application->{$application->name}->stream->name = $parts[0];
      }
      //var_dump($application, $parts);exit;
      return $application;
      }
     *
     */

    public static function _getStats($live_servers_id = 0, $force_recreate = false)
    {
        global $global, $_getStats, $cacheNotFound;
        $timeName = "stats.json.php _getStats";
        TimeLogStart($timeName);
        if (empty($_REQUEST['name'])) {
            //_error_log("Live::_getStats {$live_servers_id} GET " . json_encode($_GET));
            //_error_log("Live::_getStats {$live_servers_id} POST " . json_encode($_POST));
            //_error_log("Live::_getStats {$live_servers_id} REQUEST " . json_encode($_REQUEST));
            $_REQUEST['name'] = "undefined";
        }
        //_error_log('Live::_getStats ' . ($force_recreate?'force_recreate':'DO NOT force_recreate'));
        $cacheName = "live_servers_id_{$live_servers_id}_{$_REQUEST['name']}_" . User::getId() . '_' . self::getStatsCacheVersion();
        $cacheHandler = new LiveCacheHandler();
        //$force_recreate = true;
        if (empty($force_recreate)) {
            if (!empty($_getStats[$live_servers_id][$_REQUEST['name']]) && is_object($_getStats[$live_servers_id][$_REQUEST['name']])) {
                //_error_log("Live::_getStats cached result 1 {$_REQUEST['name']} ");
                return $_getStats[$live_servers_id][$_REQUEST['name']];
            }
            $global['ignoreSessionCache'] = 1;
            $cacheNotFound = 0;
            $result = $cacheHandler->getCache($cacheName, 90);
            $global['ignoreSessionCache'] = 0;
            if (!empty($result)) {
                //_error_log("Live::_getStats cached result 2 {$_REQUEST['name']} {$cacheName}");
                return _json_decode($result);
            }
        }

        TimeLogEnd($timeName, __LINE__);
        _session_write_close();
        $obj = new stdClass();
        $obj->error = true;
        $obj->msg = "OFFLINE";
        $obj->nclients = 0;
        $obj->applications = [];
        $obj->hidden_applications = [];
        $obj->name = $_REQUEST['name'];
        $_getStats[$live_servers_id][$_REQUEST['name']] = $obj;
        $liveUsersEnabled = AVideoPlugin::isEnabledByName("LiveUsers");
        $p = AVideoPlugin::loadPlugin("Live");
        $xml = $p->getStatsObject($live_servers_id, $force_recreate);
        $stream = false;
        $lifeStream = [];
        $applicationName = self::getApplicationName($live_servers_id);
        TimeLogEnd($timeName, __LINE__);
        if (empty($xml) || !is_object($xml)) {
            _error_log("_getStats XML is not an object live_servers_id=$live_servers_id");
        } else {
            $applications = [];
            foreach (is_array($xml->server ?? null) ? $xml->server : [$xml->server ?? null] as $server) {
                foreach (is_array($server->application ?? null) ? $server->application : [$server->application ?? null] as $application) {
                    if (isset($application->name)) {
                        $applications[] = $application;
                    }
                }
            }
            foreach ($applications as $application) {
                //$application = self::cleanUpApplication($application);
                if ($application->name !== $applicationName && $application->name !== 'adaptive') {
                    continue;
                }
                if (!empty($application->live->stream)) {
                    if (empty($lifeStream)) {
                        $lifeStream = [];
                    }

                    $stream = $application->live->stream;
                    if (empty($application->live->stream->name) && !empty($application->live->stream[0]->name)) {
                        foreach ($application->live->stream as $stream) {
                            if (Live::isAdaptive($stream->name)) {
                                continue;
                            }
                            $lifeStream[] = $stream;
                        }
                    } else {
                        if (Live::isAdaptive($stream->name)) {
                            continue;
                        }
                        $lifeStream[] = $application->live->stream;
                    }
                }
            }
            TimeLogEnd($timeName, __LINE__);
        }
        $obj->disableGif = $p->getDisableGifThumbs();

        TimeLogEnd($timeName, __LINE__);
        $REQUEST = $_REQUEST;

        $VideoPlaylistSchedulerIsEnabled = AVideoPlugin::isEnabledByName('VideoPlaylistScheduler');

        foreach ($lifeStream as $value) {
            unset($_REQUEST['playlists_id_live']);
            unset($_REQUEST['live_index']);
            if (!empty($value->name)) {
                $_playlists_id_live = @$_REQUEST['playlists_id_live'];
                $row = LiveTransmition::keyExists($value->name);
                //var_dump($row);exit;
                if (empty($row['users_id'])) {
                    continue;
                }
                if (!empty($row) && $value->name === $obj->name) {
                    $obj->msg = "ONLINE";
                }
                $title = self::getTitleFromKey($value->name, $row['title']);
                $titleSet = __LINE__;
                $u = new User($row['users_id']);
                $hiddenName = preg_replace('/^(.{5})/', '*****', $value->name);

                //_error_log('Live::isLiveFromKey:_getStats '. json_encode($_SERVER));
                if (!self::canSeeLiveFromLiveKey($value->name)) {
                    $obj->hidden_applications[] = [
                        "key" => $hiddenName,
                        "name" => $row['channelName'],
                        "user" => $row['channelName'],
                        "title" => "{$row['channelName']} ($hiddenName} is a private live",
                    ];
                } elseif ($u->getStatus() !== 'a') {
                    $obj->hidden_applications[] = [
                        "key" => $value->name,
                        "name" => $row['channelName'],
                        "user" => $row['channelName'],
                        "title" => "{$row['channelName']} {$hiddenName} " . __("the user is inactive"),
                    ];
                    if (!User::isAdmin()) {
                        continue;
                    }
                }

                $users = false;
                if ($liveUsersEnabled) {
                    $filename = $global['systemRootPath'] . 'plugin/LiveUsers/Objects/LiveOnlineUsers.php';
                    if (file_exists($filename)) {
                        require_once $filename;
                        $liveUsers = new LiveOnlineUsers(0);
                        $users = $liveUsers->getUsersFromTransmitionKey($value->name, $live_servers_id);
                    }
                }

                $userName = $u->getNameIdentificationBd();
                $user = $u->getUser();
                $channelName = $u->getChannelName();
                $photo = $u->getPhotoDB();

                //return array('key'=>$key, 'cleanKey'=>$cleanKey, 'live_index'=>$live_index, 'playlists_id_live'=>$playlists_id_live);
                $parameters = self::getLiveParametersFromKey($value->name);
                $playlists_id_live = $parameters['playlists_id_live'];
                $live_index = $parameters['live_index'];
                if (!empty($playlists_id_live)) {
                    $_REQUEST['playlists_id_live'] = $playlists_id_live;
                    $playlists_id_live = $_REQUEST['playlists_id_live'];
                    $photo = PlayLists::getImage($_REQUEST['playlists_id_live']);
                    $title = PlayLists::getNameOrSerieTitle($_REQUEST['playlists_id_live']);
                    $titleSet = __LINE__;
                }
                if (!empty($live_index)) {
                    $_REQUEST['live_index'] = $live_index;
                }

                $LiveUsersLabelLive = ($liveUsersEnabled ? getLiveUsersLabelLive($value->name, $live_servers_id) : '');
                $uid = "live_{$live_servers_id}_{$value->name}";
                $live_schedule_id = 0;
                if (!empty($row['scheduled'])) {
                    $live_schedule_id = intval($row['id']);
                }

                $link = Live::getLinkToLiveFromChannelNameAndLiveServer($u->getChannelName(), $live_servers_id, $live_index, $live_schedule_id);
                $imgJPG = $p->getLivePosterImage($row['users_id'], $live_servers_id, $playlists_id_live, $live_index, 'jpg', $live_schedule_id);
                if ($obj->disableGif) {
                    $imgGIF = '';
                } else {
                    $imgGIF = $p->getLivePosterImage($row['users_id'], $live_servers_id, $playlists_id_live, $live_index, 'webp', $live_schedule_id);
                }

                $users_id = LiveTransmition::getUsers_idOrCompanyFromKey($value->name);

                /*
                  $array = array(
                  'users_id'=>$users_id,
                  'title'=>$title,
                  'link'=>$link,
                  'imgJPG'=> $imgJPG,
                  'imgGIF'=> $imgGIF,
                  'type'=>'live',
                  'LiveUsersLabelLive'=>$LiveUsersLabelLive,
                  'uid'=>$uid,
                  'callback'=>'',
                  'startsOnDate'=>'',
                  'class'=>'live_' . $value->name,
                  'description'=>''
                  );
                 *
                 */

                $app = self::getLiveApplicationModelArray($users_id, $title, $link, $imgJPG, $imgGIF, 'live', $LiveUsersLabelLive, $uid, '', $uid, 'live_' . $value->name);
                $app['live_servers_id'] = $live_servers_id;
                $app['key'] = $value->name;
                $app['isPrivate'] = self::isPrivate($app['key']);
                // SECURITY REVIEW (2026-11-22, GHSA-jww6-fhxq-h4x6, duplicate of GHSA-h76m-5xfg-rj28): key/m3u8 of a
                // password-protected listed live — DO NOT FIX here alone, see objects/notifications.json.php.
                $app['m3u8'] = Live::getM3U8File($app['key']);
                $app['isPasswordProtected'] = self::isPasswordProtected($app['key']);
                $app['isRebroadcast'] = self::isRebroadcast($app['key']);
                $app['method'] = 'Live::_getStats';
                $app['titleSet'] = $titleSet . ' => ' . $app['title'];
                //var_dump($app['isPrivate'],$app['key']);exit;
                if (!property_exists($value, 'publishing')) {
                    // A viewer left on nginx after the publisher stopped is not a live card.
                    if ($value->name === $obj->name) {
                        $obj->msg = "Waiting for Streamer";
                        $obj->stream = $value;
                        $obj->nclients = intval($value->nclients ?? 0);
                    }
                    continue;
                }
                if (!self::isApplicationListed($app['key']) || ($VideoPlaylistSchedulerIsEnabled && VideoPlaylistScheduler::iskeyShowScheduledHidden($app['key']))) {
                    $obj->hidden_applications[] = $app;
                } else {
                    $obj->applications[] = $app;
                }

                if ($value->name === $obj->name) {
                    $obj->error = property_exists($value, 'publishing') ? false : true;
                    $obj->msg = (!$obj->error) ? "ONLINE" : "Waiting for Streamer";
                    $obj->stream = $value;
                    $obj->nclients = intval($value->nclients);
                    break;
                }


                $_REQUEST['playlists_id_live'] = $_playlists_id_live;
            }
        }
        $_REQUEST = $REQUEST;
        TimeLogEnd($timeName, __LINE__);

        $obj->countLiveStream = count($obj->applications);
        $obj->error = false;
        $_getStats[$live_servers_id][$_REQUEST['name']] = $obj;
        //_error_log("Live::_getStats NON cached result {$_REQUEST['name']} " . json_encode($obj));
        $cache = $cacheHandler->setCache($obj);
        //_error_log("Live::_getStats NOT cached {$cacheName} ".json_encode($cache));
        TimeLogEnd($timeName, __LINE__);
        return $obj;
    }

    static function getDescriptionFromKey($key, $description = '')
    {
        if (empty($key)) {
            return $description;
        }
        $row = LiveTransmition::keyExists($key);
        if (empty($row)) {
            return $description;
        }
        if (AVideoPlugin::isEnabledByName('PlayLists')) {
            $ps = Playlists_schedules::iskeyPlayListScheduled($key);
            if (!empty($ps)) {
                return Playlists_schedules::getDynamicDescription($ps['playlists_schedules']);
            }
        }
        if (AVideoPlugin::isEnabledByName('Rebroadcaster')) {
            $rb = Rebroadcaster::isKeyARebroadcast($key);;
            if (!empty($rb) && !empty($rb['videos_id'])) {
                $video = new Video('', '', $rb['videos_id']);
                return $video->getDescription();
            }
        }
        if (empty($description)) {
            $description = $row['description'];
        }

        return $description;
    }

    /**
     * Undecorated, HTML-escaped title for history and consumers of a keyExists() row. No "(index)":
     * every single-stream user publishes on <key>-1, and recordings/restreams always got the plain title.
     */
    public static function getBroadcastTitleHTML($key, $row)
    {
        $title = (string) ($row['title'] ?? '');
        if (!empty($row['scheduled']) || !empty($row['stream_title_is_custom'])) {
            return $title;
        }
        if (LiveStreamTitle::getOrdinaryIndexFromKey($key) === '' && $key !== ($row['key'] ?? '')) {
            return $title;
        }
        if (!self::hasVisibleTitleText($title)) {
            $title = self::getChannelTitleFromLiveRow($row);
        }
        return $title;
    }

    static function getTitleFromKey($key, $title = '')
    {
        if (empty($key)) {
            return $title;
        }
        $row = LiveTransmition::keyExists($key);
        if (empty($row)) {
            return $title;
        }
        if (AVideoPlugin::isEnabledByName('PlayLists')) {
            $ps = Playlists_schedules::iskeyPlayListScheduled($key);
            if (!empty($ps)) {
                return Playlists_schedules::getDynamicTitle($ps['playlists_schedules']);
            }
        }
        if (AVideoPlugin::isEnabledByName('Rebroadcaster')) {
            $rb = Rebroadcaster::isKeyARebroadcast($key);
            if (!empty($rb['videos_id'])) {
                // keyExists() already resolves the per-stream title and falls back to the video title.
                return $row['title'];
            }
        }
        $Char = "&zwnj;";
        $isCustomStreamTitle = !empty($row['stream_title_is_custom']);
        // History can contain an earlier title or an already numbered default.
        if (empty($row['scheduled']) && LiveStreamTitle::getOrdinaryIndexFromKey($key) !== '') {
            $title = $row['title'];
        }
        if (!$isCustomStreamTitle && is_string($title) && str_contains($title, $Char)) {
            // already decorated by a previous call
            if (self::hasVisibleTitleText(preg_replace('/<small\b[^>]*>.*?<\/small>/is', '', $title))) {
                return $title;
            }
            $title = '';
        }
        // priority: the title of this stream (Individual Stream Titles), the title given by the caller
        // (usually the default one), the default title, the channel name
        if ($isCustomStreamTitle || empty($title)) {
            $title = $row['title'];
        }
        if (!self::hasVisibleTitleText($title)) {
            $title = self::getChannelTitleFromLiveRow($row);
        }
        $title = "{$Char}{$title}";
        //var_dump($title);
        if (self::isPrivate(@$row['key'])) {
            $title = " <i class=\"fas fa-eye-slash\"></i> {$title}";
        }
        if (self::isPasswordProtected(@$row['key'])) {
            $title = " <i class=\"fas fa-lock\"></i> {$title}";
        }

        if (!empty($row['users_id'])) {
            $u = new User($row['users_id']);
            $status = $u->getStatus();
            if ($status !== 'a') {
                $title = " <i class=\"fas fa-user-alt-slash\"></i><!-- user status={$status} users_id={$row['users_id']}  --> {$title}";
            }
        }

        $parameters = self::getLiveParametersFromKey($key);
        $live_index = $parameters['live_index'];
        // streams sharing the default title are told apart by their number; a stream with its own title is not
        if (!$isCustomStreamTitle && !empty($live_index) && $live_index !== 'false') {
            $title .= " <small class=\"text-muted pull-right\">(" . htmlspecialchars($live_index, ENT_QUOTES, 'UTF-8') . ")</small>";
        }

        return $title;
    }

    /**
     * Same title as getTitleFromKey(), as plain text (page title, Open Graph, share text).
     */
    public static function getTitleTextFromKey($key, $title = '')
    {
        return self::getTitleTextFromHTML(self::getTitleFromKey($key, $title));
    }

    public static function getTitleTextFromHTML($title)
    {
        $title = preg_replace('/<!--.*?-->/s', '', (string) $title);
        $title = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        $title = str_replace("\u{200C}", '', $title);
        $title = preg_replace('/\s+/u', ' ', $title);
        return trim((string) $title);
    }

    private static function hasVisibleTitleText($title)
    {
        if (!is_string($title) || $title === '') {
            return false;
        }
        $text = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        return preg_match('/[^\s\p{Cf}]/u', $text) === 1;
    }

    /**
     * Used when a live has no title at all, so it is never listed as an empty or number-only title.
     */
    private static function getChannelTitleFromLiveRow($row)
    {
        $name = '';
        if (self::hasVisibleTitleText($row['channelName'] ?? '')) {
            $name = $row['channelName'];
        } elseif (!empty($row['users_id'])) {
            $name = User::getNameIdentificationById($row['users_id']);
        }
        if (!self::hasVisibleTitleText($name)) {
            $name = __('Live');
        }
        return htmlspecialchars(html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
    }

    public static function isApplicationListed($key, $listItIfIsAdminOrOwner = true)
    {
        global $_isApplicationListed;
        if (!isset($_isApplicationListed)) {
            $_isApplicationListed = array();
        }
        // The owner's or admin's answer must not be reused for a list that other viewers receive.
        $index = $key . ($listItIfIsAdminOrOwner ? '_viewer' : '_shared');
        if (empty($key)) {
            $_isApplicationListed[$index] = __LINE__;
        }
        if ($listItIfIsAdminOrOwner && User::isAdmin()) {
            $_isApplicationListed[$index] = __LINE__;
        }
        if (!isset($_isApplicationListed[$index])) {
            // LiveTransmition::save() reads the row before writing it: a shared list must not reuse that older 'public'.
            $row = LiveTransmition::keyExists($key, true, !$listItIfIsAdminOrOwner);
            if (empty($row) && !$listItIfIsAdminOrOwner) {
                // The key was just reset: its stream can still be active, and rows cached earlier would still show it.
                $_isApplicationListed[$index] = false;
            } else if (empty($row) || empty($row['users_id'])) {
                $_isApplicationListed[$index] = __LINE__;
                //} else if (!empty($row['scheduled'])) {
                //    $_isApplicationListed[$index] = __LINE__;
            } else if (!empty($row['public'])) {
                $_isApplicationListed[$index] = __LINE__;
            } else if ($listItIfIsAdminOrOwner && User::getId() == $row['users_id']) {
                $_isApplicationListed[$index] = __LINE__;
            } else {
                $_isApplicationListed[$index] = false;
            }
        }
        return $_isApplicationListed[$index];
    }

    public static function isPrivate($key)
    {
        if (!empty($key)) {
            $lt = LiveTransmition::getFromKey($key);
            if (empty($lt['public'])) {
                return true;
            }
        }
        return false;
    }

    public static function byPass()
    {
        if (preg_match('/socket_notification/', $_SERVER['SCRIPT_FILENAME'])) {
            return true;
        }

        return false;
    }

    public static function getLiveParametersFromKey($key)
    {
        if (empty($key)) {
            return ['key' => '', 'cleanKey' => '', 'live_index' => '', 'playlists_id_live' => 0];
        }
        $key = preg_replace('/[^a-z0-9_-]/i', '', $key);
        //$obj = AVideoPlugin::getObjectData('Live');
        $playlists_id_live = false;
        if (preg_match("/.*_([0-9]+)/", $key, $matches)) {
            if (!empty($matches[1])) {
                $playlists_id_live = intval($matches[1]);
            }
        }
        $live_index = '';

        if (preg_match("/[^-]+-([0-9a-z-]+)/i", $key, $matches)) {
            if (!empty($matches[1])) {
                $live_index = strip_tags($matches[1]);
                if ($live_index === 'false') {
                    $live_index = '';
                }
            }
        }
        $cleanKey = self::cleanUpKey($key);
        return ['key' => $key, 'cleanKey' => $cleanKey, 'live_index' => $live_index, 'playlists_id_live' => $playlists_id_live];
    }

    public static function getLiveIndexFromKey($key)
    {
        $parameters = self::getLiveParametersFromKey($key);
        return $parameters['live_index'];
    }

    public static function cleanUpKey($key)
    {
        if ($adapKey = self::isAdaptiveTransmition($key)) {
            $key = $adapKey;
        }
        if ($plKey = self::isPlayListTransmition($key)) {
            $key = $plKey;
        }
        if ($subKey = self::isSubTransmition($key)) {
            $key = $subKey;
        }
        return $key;
    }

    public static function isAdaptiveTransmition($key)
    {
        // check if is a subtransmition
        $parts = explode("_", $key);
        if (!empty($parts[1])) {
            $adaptive = ['hi', 'low', 'mid'];
            if (in_array($parts[1], $adaptive)) {
                return $parts[0];;
            }
        }
        return false;
    }

    public static function isPlayListTransmition($key)
    {
        // check if is a subtransmition
        $parts = explode("_", $key);
        if (!empty($parts[1])) {
            return $parts[0];
        } else {
            return false;
        }
    }

    public static function isSubTransmition($key)
    {
        // check if is a subtransmition
        $parts = explode("-", $key);
        if (!empty($parts[1])) {
            return $parts[0];
        } else {
            return false;
        }
    }

    public static function getImage($users_id, $live_servers_id, $playlists_id_live = 0, $live_index = '')
    {
        $p = AVideoPlugin::loadPlugin("Live");
        if (self::isLive($users_id, $live_servers_id, $live_index)) {
            $url = $p->getLivePosterImage($users_id, $live_servers_id, $playlists_id_live, $live_index);
            $url = addQueryStringParameter($url, "playlists_id_live", $playlists_id_live);
        } else {
            $url = self::getOfflineImage(false);
        }
        return $url;
    }

    public static function getLatestKeyFromUser($users_id)
    {
        if (empty($users_id)) {
            return false;
        }
        $latest = LiveTransmitionHistory::getLatestFromUser($users_id);
        if (empty($latest)) {
            return false;
        }
        return $latest['key'];
    }

    public static function getLatest($active = false, $users_id = 0, $categories_id = 0)
    {
        $latest = LiveTransmitionHistory::getLatest('', null, $active, $users_id, $categories_id);
        if (empty($latest)) {
            return false;
        }
        return $latest;
    }

    public static function isLive($users_id, $live_servers_id = 0, $live_index = '', $force_recreate = false)
    {
        global $_live_is_live;
        if (empty($users_id)) {
            return false;
        }
        if (!isset($_live_is_live)) {
            $_live_is_live = [];
        }
        $name = "{$users_id}_{$live_servers_id}_{$live_index}";
        if (!$force_recreate && !empty($_live_is_live[$name])) {
            return $_live_is_live[$name];
        }
        $key = '';
        if (!empty($live_index)) {
            // that stream, not the latest stream of the user
            $key = self::cleanUpKey(self::getLiveKey($users_id)) . '-' . preg_replace('/[^0-9a-z-]/i', '', $live_index);
        }
        $lh = LiveTransmitionHistory::getActiveLiveFromUser($users_id, $live_servers_id, $key);
        if (empty($lh)) {
            //_error_log("Live::isLive we could not found any active livestream for user $users_id, $live_servers_id");
            return false;
        }
        $key = $lh['key'];
        if (self::isLiveAndIsReadyFromKey($key, $live_servers_id, $live_index, $force_recreate)) {
            $_live_is_live[$name] = $key;
        } else {
            $_live_is_live[$name] = false;
        }
        return $_live_is_live[$name];
    }


    public static function isKeyLiveInStatsV2($key, $live_servers_id = 0, $live_index = '', $force_recreate = false, $doNotCheckDatabase = true)
    {
        global $_isLiveFromKey, $global, $_isLiveFromKeyLineFound;
        $_isLiveFromKeyLineFound = __LINE__;
        if (empty($key) || $key == '-1') {
            _error_log('Live::isKeyLiveInStats key is empty');
            $_isLiveFromKeyLineFound = __LINE__;
            return false;
        }

        if (!empty($global['disableIsKeyLiveInStats'])) {
            _error_log('disableIsKeyLiveInStats');
            $_isLiveFromKeyLineFound = __LINE__;
            return true;
        }
        $index = "$key, $live_servers_id,$live_index," . (int) $doNotCheckDatabase;
        if (!isset($_isLiveFromKey)) {
            $_isLiveFromKey = [];
        }

        if (empty($force_recreate) && isset($_isLiveFromKey[$index])) {
            //_error_log('Live::isKeyLiveInStats key is already set');
            $_isLiveFromKeyLineFound = __LINE__;
            return $_isLiveFromKey[$index];
        }

        //_error_log("Live::isLiveFromKey($key, $live_servers_id, $live_index, $force_recreate )");
        $parameters = self::getLiveParametersFromKey($key);
        $live_index = $live_index ?: $parameters['live_index'];
        $keyWithIndex = $parameters['cleanKey'];
        if (!empty($live_index)) {
            $keyWithIndex .= '-' . $live_index;
        }
        if (!empty($parameters['playlists_id_live'])) {
            $keyWithIndex .= '_' . $parameters['playlists_id_live'];
        }
        if ($doNotCheckDatabase && !empty($live_servers_id)) {
            $_isLiveFromKeyLineFound = __LINE__;
            return LiveTransmitionHistory::isLive($keyWithIndex, $live_servers_id);
        }

        $stats = Live::getStatsApplications($force_recreate);
        $_isLiveFromKey[$index] = false;
        $namesFound = [];
        foreach ($stats as $value) {

            if (!is_array($value) || empty($value) || empty($value['key'])) {
                continue;
            }

            $namesFound[] = "({$value['key']})";
            if (self::isStatsKeyOfStream($value['key'], $keyWithIndex, empty($live_index))) {
                if (empty($live_servers_id)) {
                    $_isLiveFromKey[$index] = true;
                    break;
                } else {
                    if (intval(@$value['live_servers_id']) == $live_servers_id) {
                        $_isLiveFromKey[$index] = true;
                        break;
                    }
                }
            } else {
                _error_log("Live::isKeyLiveInStatsV2 /{$keyWithIndex}.*/, {$value['key']}");
            }
        }
        $_isLiveFromKeyLineFound = __LINE__;
        return $_isLiveFromKey[$index];
    }

    /**
     * Whether a stream name from the statistics is the stream asked for: the same key or one of its adaptive/playlist
     * variants (<key>_hi, <key>_12). Only a key without an index accepts any of its streams (<key>-1, <key>-2...);
     * <key>-1 never matches <key>-10.
     */
    public static function isStatsKeyOfStream($statsKey, $key, $anyIndex)
    {
        if (!is_string($statsKey) || $statsKey === '' || !is_string($key) || $key === '') {
            return false;
        }
        if ($statsKey === $key || strpos($statsKey, $key . '_') === 0) {
            return true;
        }
        return !empty($anyIndex) && strpos($statsKey, $key . '-') === 0;
    }

    public static function isKeyLiveInStats($key, $live_servers_id = 0, $live_index = '', $force_recreate = false, $doNotCheckDatabase = true)
    {
        return self::isKeyLiveInStatsv2($key, $live_servers_id, $live_index, $force_recreate, $doNotCheckDatabase);
        global $_isLiveFromKey, $global;
        if (empty($key) || $key == '-1') {
            _error_log('Live::isKeyLiveInStats key is empty');
            return false;
        }

        if (!empty($global['disableIsKeyLiveInStats'])) {
            _error_log('disableIsKeyLiveInStats');
            return true;
        }
        $index = "$key, $live_servers_id,$live_index";
        if (!isset($_isLiveFromKey)) {
            $_isLiveFromKey = [];
        }

        if (empty($force_recreate) && isset($_isLiveFromKey[$index])) {
            //_error_log('Live::isKeyLiveInStats key is already set');
            return $_isLiveFromKey[$index];
        }

        //_error_log("Live::isLiveFromKey($key, $live_servers_id, $live_index, $force_recreate )");
        if ($doNotCheckDatabase && !empty($live_servers_id)) {
            return LiveTransmitionHistory::isLive($key, $live_servers_id);
        }

        //_error_log("Live::isLiveFromKey($key, $live_servers_id, $live_index, $force_recreate )");
        //_error_log('getStats execute getStats: ' . __LINE__ . ' ' . __FILE__);
        //$json = getStatsNotifications($force_recreate);
        //_error_log('getStats execute getStats: ' . ($force_recreate?'force_recreate':'DO NOT force_recreate'));

        $json = self::getStats($force_recreate);
        //_error_log("Live::isKeyLiveInStats:self::getStats " . json_encode($json));
        //var_dump($json);
        $_isLiveFromKey[$index] = false;
        if (!empty($json)) {
            //_error_log("Live::isLiveFromKey {$key} JSON was not empty");
            if (!is_array($json)) {
                $json = [$json];
            }
            $namesFound = [];
            foreach ($json as $ki => $item) {
                //_error_log("Live::isLiveFromKey json [$ki] " . json_encode($item));
                $applications = [];
                if (empty($item->applications) && is_array($item)) {
                    $applications = $item;
                } elseif (is_object($item) && !empty($item->applications)) {
                    $applications = $item->applications;
                }

                foreach ($applications as $k => $value) {
                    $value = object_to_array($value);
                    //_error_log("Live::isLiveFromKey applications [$k] ". json_encode($value));
                    if (!is_array($value) || empty($value) || empty($value['key'])) {
                        continue;
                    }
                    $namesFound[] = "({$value['key']})";
                    if (preg_match("/{$key}.*/", $value['key'])) {
                        if (empty($live_servers_id)) {
                            $_isLiveFromKey[$index] = true;
                            break 2;
                        } else {
                            if (intval(@$value['live_servers_id']) == $live_servers_id) {
                                $_isLiveFromKey[$index] = true;
                                break 2;
                            }
                        }
                    }
                }
                //var_dump($item->hidden_applications);
                if (!empty($item->hidden_applications)) {
                    $applications = $item->hidden_applications;
                    foreach ($applications as $value) {
                        $value = object_to_array($value);
                        if (!is_array($value) || empty($value) || empty($value['key'])) {
                            continue;
                        }
                        $namesFound[] = "({$value['key']})";
                        if (preg_match("/{$key}.*/", $value['key'])) {
                            if (empty($live_servers_id)) {
                                $_isLiveFromKey[$index] = true;
                                break 2;
                            } else {
                                if (intval(@$value['live_servers_id']) == $live_servers_id) {
                                    $_isLiveFromKey[$index] = true;
                                    break 2;
                                }
                            }
                        }
                    }
                }
            }
            //_error_log("Live::isLiveFromKey namesFound " . json_encode($namesFound));
        } else {
            _error_log("Live::isLiveFromKey Stats respond empty");
        }
        if (empty($_isLiveFromKey[$index])) {
            //_error_log("Live::isLiveFromKey is NOT online [{$key}]");
            //_error_log(debug_backtrace());
        } else {
            //_error_log("Live::isLiveFromKey is online [{$key}]");
        }
        return $_isLiveFromKey[$index];
    }

    private static function isPlaylistReady($m3u8, $live_servers_id)
    {
        if (!isDocker()) {
            return isValidM3U8Link($m3u8, true);
        }
        // The web container reads the bundled live server through the internal address.
        $parts = explode('/live/', $m3u8);
        if (isset($parts[1]) && isValidM3U8Link(getDockerInternalURL() . 'live/' . $parts[1], true)) {
            return true;
        }
        if (empty($live_servers_id)) {
            return false;
        }
        // A server with its own statistics host is not the bundled one: its playlist exists only there.
        $statsHost = parse_url((string) (new Live_servers($live_servers_id))->getStats_url(), PHP_URL_HOST);
        return !empty($statsHost) && $statsHost !== parse_url(getDockerStatsURL(), PHP_URL_HOST)
            && isValidM3U8Link($m3u8, true);
    }

    public static function isLiveAndIsReadyFromKey($key, $live_servers_id = 0, $live_index = '', $force_recreate = false)
    {
        if (isBot()) {
            return true;
        }
        global $_isLiveAndIsReadyFromKey;

        if (!isset($_isLiveAndIsReadyFromKey)) {
            $_isLiveAndIsReadyFromKey = [];
        }
        // the key that is checked, with its index: <key> + live_index 2 and <key> + live_index 3 are different streams
        $key = self::getLiveKeyFromRequest($key, $live_index);
        $name = "isLiveAndIsReadyFromKey{$key}_{$live_servers_id}_" . self::getStatsCacheVersion();
        $cacheHandler = new LiveCacheHandler();
        if (empty($force_recreate)) {
            if (isset($_isLiveAndIsReadyFromKey[$name])) {
                //_error_log("isLiveAndIsReadyFromKey::key: {$key} isset");
                return $_isLiveAndIsReadyFromKey[$name];
            }
            $cache = $cacheHandler->getCache($name, 90);

            //_error_log("isLiveAndIsReadyFromKey::key: {$key} get cache  ".json_encode(array($cache, $name)));
        } else {
            //_error_log("isLiveAndIsReadyFromKey($key, $live_servers_id, $live_index, $force_recreate) force_recreate " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
            $cacheHandler->setSuffix($name);
        }
        if (!empty($cache)) {
            $json = _json_decode($cache);
        }

        if (!empty($json) && is_object($json)) {
            //_error_log("isLiveAndIsReadyFromKey::key: {$key} getCache");
            $_isLiveAndIsReadyFromKey[$name] = $json->result;
        } else {
            //_error_log("isLiveAndIsReadyFromKey::key: {$key} $name  ".json_encode(array($cache, $json)));
            $json = new stdClass();
            _error_log("isLiveAndIsReadyFromKey::key: {$key} checking live_servers_id={$live_servers_id} " . (@$_SERVER['HTTP_USER_AGENT']));
            $isLiveFromKey = self::isKeyLiveInStats($key, $live_servers_id, $live_index, $force_recreate);
            $_isLiveAndIsReadyFromKey[$name] = true;
            if (empty($isLiveFromKey)) {
                //_error_log("isLiveAndIsReadyFromKey the key {$key} is not present on the stats live_servers_id=$live_servers_id ".json_encode($isLiveFromKey));
                $_isLiveAndIsReadyFromKey[$name] = false;
            } else {
                $ls = @$_REQUEST['live_servers_id'];
                $_REQUEST['live_servers_id'] = $live_servers_id;
                $m3u8 = self::getM3U8File($key, false, true);
                $_REQUEST['live_servers_id'] = $ls;
                //_error_log('getStats execute isURL200: ' . __LINE__ . ' ' . __FILE__);
                $is200 = self::isPlaylistReady($m3u8, $live_servers_id);
                //_error_log("isLiveAndIsReadyFromKey the key {$key} m3u8=$m3u8 is200=".json_encode($is200));
                if (empty($is200)) {
                    //_error_log("isLiveAndIsReadyFromKey the m3u8 file is not present {$m3u8} " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5)));
                    $_isLiveAndIsReadyFromKey[$name] = false;
                }
            }

            $json->result = $_isLiveAndIsReadyFromKey[$name];
            $saved = $cacheHandler->setCache($json);
            //_error_log("isLiveAndIsReadyFromKey::key: {$key} end  ".json_encode(array($saved, $json)));
        }

        //_error_log("isLiveAndIsReadyFromKey the key {$key} ".json_encode($_isLiveAndIsReadyFromKey[$name]));
        return $_isLiveAndIsReadyFromKey[$name];
    }

    public static function getOnlineLivesFromUser($users_id)
    {
        $key = self::getLiveKey($users_id);
        return self::getOnlineLivesFromKey($key);
    }

    public static function getOnlineLivesFromKey($key)
    {
        $json = getStatsNotifications();
        $lives = [];
        if (!empty($json) && is_object($json) && !empty($json->applications)) {
            foreach ($json->applications as $value) {
                if (preg_match("/{$key}.*/", $value['key'])) {
                    $lives[] = $value;
                }
            }
        }
        return $lives;
    }

    public static function keyIsFromPlaylist($key)
    {
        $parts = explode("_", $key);
        if (empty($parts[1])) {
            return false;
        }
        return ['key' => $parts[0], 'playlists_id' => $parts[1]];
    }
    /**
     * @return string
     */
    public static function getLiveKey($users_id)
    {
        $lt = new LiveTransmition(0);
        $lt->loadByUser($users_id);
        return $lt->getKey();
    }

    public static function getLiveKeyFromUser($users_id, $live_index = '', $playlists_id_live = '')
    {
        $key = self::getLiveKey($users_id);
        return self::getLiveKeyFromRequest($key, $live_index, $playlists_id_live);
    }

    public static function getLiveKeyFromRequest($key, $live_index = '', $playlists_id_live = '')
    {
        if (strpos($key, '-') === false) {
            $live_index = LiveStreamTitle::normalizeIndex($live_index ?: ($_REQUEST['live_index'] ?? ''));
            if (!empty($live_index)) {
                // A playlist suffix already on the key must stay after the index.
                $key = preg_replace('/(_[0-9]+)?$/D', '-' . $live_index . '$1', $key, 1);
            }
        }
        if (strpos($key, '_') === false) {
            $playlists_id_live = $playlists_id_live ?: getLivePlaylistId();
            if (is_scalar($playlists_id_live) && intval($playlists_id_live) > 0) {
                $key .= '_' . intval($playlists_id_live);
            }
        }
        return $key;
    }

    public function getImageGif($users_id, $live_servers_id = 0, $playlists_id_live = 0, $live_index = '')
    {
        global $global;
        if (empty($live_servers_id)) {
            $live_servers_id = self::getCurrentLiveServersId();
        }
        if ($live_index === 'false') {
            $live_index = '';
        }
        $u = new User($users_id);
        $username = $u->getUser();
        $file = "plugin/Live/getImage.php";
        $url = $global['webSiteRootURL'] . $file;
        $url = addQueryStringParameter($url, "live_servers_id", $live_servers_id);
        $url = addQueryStringParameter($url, "playlists_id_live", $playlists_id_live);
        $url = addQueryStringParameter($url, "live_index", $live_index);
        $url = addQueryStringParameter($url, "u", $username);
        $url = addQueryStringParameter($url, "format", 'gif');
        return $url;
    }

    private static function getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id, $posterType)
    {
        global $global, $getPosterImageLive;

        if (empty($getPosterImageLive)) {
            $getPosterImageLive = array();
        }
        $index = "$users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id, $posterType";
        if (isset($getPosterImageLive[$index])) {
            return $getPosterImageLive[$index];
        }
        $getPosterImageLive[$index] = false;
        if (empty($users_id)) {
            $isLive = isLive();
            if (!empty($isLive)) {
                $lt = self::getLiveTransmitionObjectFromKey($isLive['key']);
                if (empty($lt)) {
                    return false;
                }
                $users_id = $lt->getUsers_id();
                if (empty($live_servers_id)) {
                    $live_servers_id = self::getLiveServersIdRequest();
                }
                if (empty($live_schedule_id)) {
                    $live_schedule_id = self::getLiveScheduleIdRequest();
                }
            }
        }

        if (empty($users_id)) {
            return false;
        }
        $file = self::_getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id, $posterType);
        //var_dump($file);
        if (!file_exists($global['systemRootPath'] . $file)) {
            if (!empty($live_schedule_id)) {
                if (Live_schedule::isLive($live_schedule_id)) {
                    $file = self::getOnAirImage(false);
                } else {
                    $file = self::getComingSoonImage(false);
                }
            } else {
                if (LiveTransmitionHistory::isLive($live_schedule_id)) {
                    $file = self::getOnAirImage(false);
                } else {
                    $file = self::getOfflineImage(false);
                }
            }
        }
        //var_dump($file);exit;
        $getPosterImageLive[$index] = $file;
        return $file;
    }

    public static function getRegularPosterImage($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        return self::getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id, self::$posterType_regular);
    }

    public static function getPrerollPosterImage($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        return self::getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id, self::$posterType_preroll);
    }
    /**
     * @return object
     */
    public static function getPrerollPosterImageTimes($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        global $global;
        $path = self::getPrerollPosterImage($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id);
        $jsonPath = $global['systemRootPath'] . str_replace('.jpg', '.json', $path);

        if (file_exists($jsonPath)) {
            $times = _json_decode($jsonPath);
        }
        if (empty($times)) {
            $times = new stdClass();
            $times->liveImgCloseTimeInSeconds = 10;
            $times->liveImgTimeInSeconds = 30;
        }
        return $times;
    }

    public static function getPostrollPosterImage($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        return self::getPosterImage($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id, self::$posterType_postroll);
    }

    public static function getPostrollPosterImageTimes($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        global $global;
        $path = self::getPostrollPosterImage($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id);
        $jsonPath = $global['systemRootPath'] . str_replace('.jpg', '.json', $path);
        if (file_exists($jsonPath)) {
            $times = _json_decode($jsonPath);
        }
        if (empty($times)) {
            $times = new stdClass();
            $times->liveImgCloseTimeInSeconds = 30;
            $times->liveImgTimeInSeconds = 30;
        }
        return $times;
    }

    public static function posterExists($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id, $posterType)
    {
        global $global;

        if (empty($users_id)) {
            $isLive = isLive();
            if (!empty($isLive)) {
                $lt = self::getLiveTransmitionObjectFromKey($isLive['key']);
                if (empty($lt)) {
                    return false;
                }
                $users_id = $lt->getUsers_id();
                if (empty($live_servers_id)) {
                    $live_servers_id = self::getLiveServersIdRequest();
                }
                if (empty($live_schedule_id)) {
                    $live_schedule_id = self::getLiveScheduleIdRequest();
                }
            }
        }

        if (empty($users_id)) {
            return false;
        }

        $file = self::_getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id, $posterType);
        return file_exists("{$global['systemRootPath']}{$file}");
    }

    public static function prerollPosterExists($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        return self::posterExists($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id, self::$posterType_preroll);
    }

    public static function postrollPosterExists($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        return self::posterExists($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id, self::$posterType_postroll);
    }

    public static function getPosterImageOrFalse($users_id, $live_servers_id)
    {
        $poster = self::getRegularPosterImage($users_id, $live_servers_id, 0, 0);
        if (preg_match('/OnAir.jpg$/', $poster)) {
            return false;
        }

        return $poster;
    }

    public function getLivePosterImage($users_id, $live_servers_id = 0, $playlists_id_live = 0, $live_index = '', $format = 'jpg', $live_schedule_id = 0)
    {
        global $global;

        return self::getLivePosterImageRelativePath($users_id, $live_servers_id, 0, $playlists_id_live, $live_index, $format, $live_schedule_id, true);
    }

    public static function getLivePosterImageRelativePath($users_id, $live_servers_id, $ppv_schedule_id, $playlists_id_live = 0, $live_index = '', $format = 'jpg', $live_schedule_id = 0, $returnURL = false, $resolveServer = true)
    {
        global $global;
        if ($resolveServer && empty($live_servers_id)) {
            $live_servers_id = self::getCurrentLiveServersId();
        }
        $live_schedule_id = intval($live_schedule_id);
        if (self::isLiveThumbsDisabled()) {
            if ($format !== 'jpg') {
                return false;
            }
            $file = self::_getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id);

            if (!file_exists($global['systemRootPath'] . $file)) {
                $file = self::getOnAirImage(false);
            }
            if ($returnURL) {
                $file = getURL($file);
            }
        } else {
            $u = new User($users_id);
            $username = $u->getUser();
            $file = "plugin/Live/getImage.php?live_servers_id={$live_servers_id}&playlists_id_live={$playlists_id_live}&live_index={$live_index}&u={$username}&format={$format}";
            if (!empty($live_schedule_id)) {
                $file .= "&live_schedule={$live_schedule_id}";
            }
            if ($returnURL) {
                $file = $global['webSiteRootURL'] . $file;
            }
        }

        return $file;
    }

    public static function isLiveThumbsDisabled()
    {
        $obj = AVideoPlugin::getDataObject("Live");
        if (!empty($obj->disableLiveThumbs)) {
            return true;
        }
        return false;
    }

    public static function getPosterThumbsImage($users_id, $live_servers_id, $cominsoon = false)
    {
        global $global;
        if (empty($_REQUEST['live_schedule'])) {
            $file = self::_getPosterThumbsImage($users_id, $live_servers_id);
        } else {
            $array = Live_schedule::getPosterPaths($_REQUEST['live_schedule'], 0);
            $file = $array['relative_path'];
        }

        if (empty($file) || !file_exists($global['systemRootPath'] . $file)) {
            $file = self::_getPosterThumbsImage($users_id, $live_servers_id);
            if (empty($file) || !file_exists($global['systemRootPath'] . $file)) {
                if ($cominsoon) {
                    $file = self::getComingSoonImage(false);
                } else {
                    $file = self::getOnAirImage(false);
                }
            }
        }
        return $file;
    }

    public static function getPoster($users_id, $live_servers_id, $key)
    {
        global $_getPoster;
        if (!isset($_getPoster)) {
            $_getPoster = array();
        }
        $index = "$users_id, $live_servers_id, $key";
        if (isset($_getPoster[$index])) {
            return $_getPoster[$index];
        }
        //_error_log("getPoster($users_id, $live_servers_id, $key)");
        $lh = LiveTransmitionHistory::getActiveLiveFromUser($users_id, $live_servers_id, $key);
        $live_index = self::getLiveIndexFromKey($lh['key']);
        $poster = self::getPosterImageOrFalse($users_id, $live_servers_id, $live_index);
        if (empty($poster)) {
            $poster = self::getOfflineImage(false);
        }
        if (empty($lh)) {
            //_error_log("getPoster empty activity");
            $_getPoster[$index] = $poster;
            return $_getPoster[$index];
        }
        $parameters = self::getLiveParametersFromKey($lh['key']);
        $live_index = $parameters['live_index'];
        $playlists_id_live = $parameters['playlists_id_live'];
        if (self::isLiveAndIsReadyFromKey($lh['key'], $lh['live_servers_id'])) {
            $_getPoster[$index] = self::getLivePosterImageRelativePath($users_id, $live_servers_id, 0, $playlists_id_live, $live_index);
            //_error_log('getImage: ' . ("[{$lh['key']}, {$lh['live_servers_id']}]") . ' is live and ready');
            return $_getPoster[$index];
        } else {
            if (self::isKeyLiveInStats($lh['key'], $lh['live_servers_id'])) {
                //_error_log('getImage: ' . ("[{$lh['key']}, {$lh['live_servers_id']}]") . ' key is in the stats');
                $_getPoster[$index] = self::getRegularPosterImage($users_id, $live_servers_id, 0, 0);
            } else {
                //_error_log('getImage: ' . ("[{$lh['key']}, {$lh['live_servers_id']}]") . ' key is NOT in the stats');
                $_getPoster[$index] = $poster;
            }
            return $_getPoster[$index];
        }
    }

    public static function getOfflineImage($includeURL = true)
    {
        global $global;
        $img = "plugin/Live/view/Offline.jpg";
        if ($includeURL) {
            $img = getURL($img);
        }
        return $img;
    }

    public static function getOnAirImage($includeURL = true)
    {
        global $global;
        $img = "plugin/Live/view/OnAir.jpg";
        if ($includeURL) {
            $img = getURL($img);
        }
        return $img;
    }

    public static function getComingSoonImage($includeURL = true)
    {
        global $global;
        $img = "plugin/Live/view/ComingSoon.jpg";
        if ($includeURL) {
            $img = getURL($img);
        }
        return $img;
    }

    public static function fixOldPosterImage($newDir, $newFile, $oldFile)
    {
        global $global;

        $oldFilePath = $global['systemRootPath'] . $oldFile;
        $newFilePath = $global['systemRootPath'] . $newFile;
        $newDirPath  = $global['systemRootPath'] . $newDir;

        // Migrate old image if new one does not exist
        if (!file_exists($newFilePath) && file_exists($oldFilePath)) {
            if (!is_dir($newDirPath)) {
                mkdir($newDirPath, 0777, true);
            }
            rename($oldFilePath, $newFilePath);
        }

        // Migrate matching .json file (metadata)
        $oldJsonPath = str_replace('.jpg', '.json', $oldFilePath);
        $newJsonPath = str_replace('.jpg', '.json', $newFilePath);

        if (!file_exists($newJsonPath) && file_exists($oldJsonPath)) {
            rename($oldJsonPath, $newJsonPath);
        }
    }


    public static function _getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id = 0, $posterType = 0)
    {
        global $global;
        $users_id = intval($users_id);
        $ppv_schedule_id = intval($ppv_schedule_id);
        $live_servers_id = intval($live_servers_id);
        $live_schedule_id = intval($live_schedule_id);
        $posterType = intval($posterType);

        if (!empty($live_schedule_id) || !empty($ppv_schedule_id)) {
            $paths = Live_schedule::getPosterPaths($live_schedule_id, $ppv_schedule_id, $posterType);
            return $paths['relative_path'];
        }

        $type = !empty($posterType) ? "_{$posterType}_" : "";
        $newDir = "videos/userPhoto/Live/user_{$users_id}";
        $newFile = "{$newDir}/bg_{$live_servers_id}{$type}.jpg";
        $oldFile = "{$newDir}_bg_{$live_servers_id}{$type}.jpg";
        self::fixOldPosterImage($newDir, $newFile, $oldFile);

        return $newFile;
    }

    public static function _getPosterThumbsImage($users_id, $live_servers_id, $posterType = 0)
    {
        global $global;
        $users_id = intval($users_id);
        $live_servers_id = intval($live_servers_id);
        $posterType = intval($posterType);

        $type = !empty($posterType) ? "_{$posterType}_" : "";
        $newDir = "videos/userPhoto/Live/user_{$users_id}";
        $newFile = "{$newDir}/thumbs_{$live_servers_id}{$type}.jpg";
        $oldFile = "{$newDir}_thumbs_{$live_servers_id}{$type}.jpg";
        self::fixOldPosterImage($newDir, $newFile, $oldFile);

        return $newFile;
    }

    private static function getRestreamReconnectStateFile($key, $live_servers_id)
    {
        $hash = md5($key . '|' . intval($live_servers_id));
        return ObjectYPT::getTmpCacheDir() . "liveRestreamReconnect/{$hash}.json";
    }

    private static function getRestreamReconnectState($key, $live_servers_id)
    {
        $file = self::getRestreamReconnectStateFile($key, $live_servers_id);
        if (empty($file) || !file_exists($file)) {
            return [];
        }

        $content = @file_get_contents($file);
        $state = json_decode($content, true);
        if (!is_array($state)) {
            return [];
        }

        return $state;
    }

    private static function saveRestreamReconnectState($key, $live_servers_id, $state)
    {
        $file = self::getRestreamReconnectStateFile($key, $live_servers_id);
        @_file_put_contents($file, json_encode($state));
    }

    private static function registerRestreamReconnectEvent($key, $live_servers_id, $liveTransmitionHistory_id, $isReconnection)
    {
        $state = self::getRestreamReconnectState($key, $live_servers_id);
        $now = time();
        $window = 600;
        $recentReconnections = [];

        if (!empty($state['recent_reconnections']) && is_array($state['recent_reconnections'])) {
            foreach ($state['recent_reconnections'] as $timestamp) {
                $timestamp = intval($timestamp);
                if ($timestamp >= ($now - $window)) {
                    $recentReconnections[] = $timestamp;
                }
            }
        }

        $state['key'] = $key;
        $state['live_servers_id'] = intval($live_servers_id);
        $state['last_liveTransmitionHistory_id'] = intval($liveTransmitionHistory_id);
        $state['updated_at'] = $now;
        $state['recent_reconnections'] = $recentReconnections;

        if (empty($isReconnection)) {
            $state['recent_reconnections'] = [];
            $state['last_auto_restream_at'] = 0;
        } else {
            $state['recent_reconnections'][] = $now;
        }

        $state['recent_reconnections_count'] = count($state['recent_reconnections']);
        $state['has_suspicious_reconnections'] = !empty($isReconnection) && $state['recent_reconnections_count'] >= 3;
        self::saveRestreamReconnectState($key, $live_servers_id, $state);

        return $state;
    }

    private static function markAutoRestreamOnReconnection($key, $live_servers_id)
    {
        $state = self::getRestreamReconnectState($key, $live_servers_id);
        $state['last_auto_restream_at'] = time();
        self::saveRestreamReconnectState($key, $live_servers_id, $state);
    }

    private static function canAutoRestreamOnReconnection($key, $live_servers_id, $cooldownSeconds = 30)
    {
        $state = self::getRestreamReconnectState($key, $live_servers_id);
        $lastAutoRestreamAt = intval(@$state['last_auto_restream_at']);

        if (empty($lastAutoRestreamAt)) {
            return true;
        }

        return $lastAutoRestreamAt <= (time() - intval($cooldownSeconds));
    }


    public static function _on_publish($liveTransmitionHistory_id, $isReconnection)
    {
        $obj = AVideoPlugin::getDataObject("Live");
        $lt = new LiveTransmitionHistory($liveTransmitionHistory_id);
        $users_id = $lt->getUsers_id();
        $live_servers_id = $lt->getLive_servers_id();
        $key = $lt->getKey();
        _error_log("on_publish: automatic restream check start liveTransmitionHistory_id={$liveTransmitionHistory_id} users_id={$users_id} live_servers_id={$live_servers_id} key={$key} isReconnection=" . json_encode($isReconnection) . " disableRestream=" . json_encode(@$obj->disableRestream));
        $reconnectState = self::registerRestreamReconnectEvent($key, $live_servers_id, $liveTransmitionHistory_id, $isReconnection);

        if (!empty($reconnectState['has_suspicious_reconnections'])) {
            _error_log("on_publish: suspicious reconnections detected key={$key} live_servers_id={$live_servers_id} liveTransmitionHistory_id={$liveTransmitionHistory_id} count={$reconnectState['recent_reconnections_count']} window=600");
        }

        if (!empty($obj->disableRestream)) {
            _error_log("on_publish: automatic restream skipped because disableRestream is enabled liveTransmitionHistory_id={$liveTransmitionHistory_id}");
        } elseif (empty($isReconnection)) {
            _error_log("on_publish: automatic restream starting for first publish liveTransmitionHistory_id={$liveTransmitionHistory_id}");
            $restreamResult = self::restreamInBackground($liveTransmitionHistory_id);
            _error_log("on_publish: automatic restream requested in background for first publish liveTransmitionHistory_id={$liveTransmitionHistory_id} result=" . json_encode($restreamResult));
        } elseif (self::canAutoRestreamOnReconnection($key, $live_servers_id)) {
            _error_log("on_publish: auto restream restart on reconnection after cooldown key={$key} live_servers_id={$live_servers_id} liveTransmitionHistory_id={$liveTransmitionHistory_id}");
            $restreamResult = self::restreamInBackground($liveTransmitionHistory_id);
            _error_log("on_publish: automatic restream restart requested in background liveTransmitionHistory_id={$liveTransmitionHistory_id} result=" . json_encode($restreamResult));
            self::markAutoRestreamOnReconnection($key, $live_servers_id);
        } elseif (!empty($isReconnection)) {
            _error_log("on_publish: skipping automatic restream restart on reconnection due cooldown key={$key} live_servers_id={$live_servers_id} liveTransmitionHistory_id={$liveTransmitionHistory_id}");
        }

        _error_log("on_publish: liveTransmitionHistory_id={$liveTransmitionHistory_id} users_id={$users_id} live_servers_id={$live_servers_id} isReconnection=$isReconnection ");
        AVideoPlugin::on_publish($users_id, $live_servers_id, $liveTransmitionHistory_id, $lt->getKey(), $isReconnection);
    }

    // A burst of callbacks can hit the Cache plugin's 10-second prefix deletion guard.
    // Rotate the suffix even then, outside live/ so a queued deletion cannot roll it back.
    public static function getStatsCacheVersion($rotate = false)
    {
        static $version;
        if (!$rotate && isset($version)) {
            return $version;
        }
        $file = ObjectYPT::getTmpCacheDir() . 'liveStatus.version';
        if ($rotate) {
            $version = _uniqid();
            make_path($file);
            if (file_put_contents($file, $version, LOCK_EX) === false) {
                _error_log('Live: could not update stats cache version', AVideoLog::$WARNING);
            }
        } else {
            $version = is_readable($file) ? (string) file_get_contents($file) : '';
        }
        return $version;
    }

    public static function deleteStatsCache($clearFirstPage = false)
    {
        global $global;
        $cacheDir = ObjectYPT::getTmpCacheDir() . 'getStats/';
        _error_log("deleteStatsCache: {$cacheDir} " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        rrmdir($cacheDir);
        if (class_exists('CachesInDB')) {
            $cacheHandler = new LiveCacheHandler();
            $cacheHandler->deleteCache();
        }
        unset($GLOBALS['__getAVideoCache'], $GLOBALS['getStatsLive'], $GLOBALS['getStatsObject'],
            $GLOBALS['_getStats'], $GLOBALS['__getStatsNotifications__'], $GLOBALS['_getStatsNotifications'],
            $GLOBALS['_isLiveFromKey'], $GLOBALS['_isLiveAndIsReadyFromKey'], $GLOBALS['_live_is_live'],
            $GLOBALS['lthIsLive'], $GLOBALS['_isApplicationListed'], $global['isStatsAccessible']);
        self::$publishedKeysFromStats = [];
        if ($clearFirstPage) {
            clearCache(true);
        }
    }

    public static function getReverseRestreamObject($m3u8, $users_id, $live_servers_id = -1, $forceIndex = false)
    {
        if (!isValidURL($m3u8)) {
            return false;
        }
        $obj = new stdClass();
        $obj->m3u8 = $m3u8;
        $obj->restreamerURL = self::getRestreamer($live_servers_id);
        $obj->restreamsDestinations = [Live::getRTMPLink($users_id, $forceIndex)];
        $obj->token = self::getStandAloneToken();
        $obj->users_id = $users_id;
        return $obj;
    }

    public static function getRestreamObject($liveTransmitionHistory_id, $live_restreams_id = 0)
    {
        if (empty($liveTransmitionHistory_id)) {
            _error_log("Live:getRestreamObject failed: liveTransmitionHistory_id is empty");
            return false;
        }
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);
        if (empty($lth->getKey())) {
            _error_log("Live:getRestreamObject failed: live key is empty liveTransmitionHistory_id={$liveTransmitionHistory_id}");
            return false;
        }

        // When a specific destination id is requested, load it directly by id instead of
        // filtering the live owner's own restreams: a restream destination can be configured on
        // a different account than the one currently streaming (e.g. an admin-configured
        // destination restreaming an operator/encoder account's live, or an automatic restart
        // from the restream watchdog).
        if (!empty($live_restreams_id)) {
            $lr = new Live_restreams($live_restreams_id);
            if (empty($lr->getId())) {
                _error_log("Live:getRestreamObject failed: live_restreams_id={$live_restreams_id} not found");
                return false;
            }
            if ($lr->getStatus() !== 'a') {
                _error_log("Live:getRestreamObject failed: live_restreams_id={$live_restreams_id} is not active (status=" . $lr->getStatus() . ")");
                return false;
            }
            $stream_url = addLastSlash($lr->getStream_url());
            $restreamsDestination = "{$stream_url}{$lr->getStream_key()}";
            $restreamRowItems = array(
                $lr->getId() => self::gettRestreamRowItem($restreamsDestination, $lr->getId(), null),
            );
            return self::_getRestreamObject($liveTransmitionHistory_id, $restreamRowItems);
        }

        $rows = Live_restreams::getAllFromUser($lth->getUsers_id());
        _error_log("Live:getRestreamObject rows found liveTransmitionHistory_id={$liveTransmitionHistory_id} users_id={$lth->getUsers_id()} count=" . count($rows));
        $restreamRowItems = array();
        foreach ($rows as $value) {
            $value['stream_url'] = addLastSlash($value['stream_url']);
            $restreamsDestination = "{$value['stream_url']}{$value['stream_key']}";
            $id = $value['id'];
            $live_url = $value['live_url'];

            $restreamRowItems[$value['id']] = self::gettRestreamRowItem($restreamsDestination, $id, $live_url);
        }

        return self::_getRestreamObject($liveTransmitionHistory_id, $restreamRowItems);
    }

    public static function _getRestreamObject($liveTransmitionHistory_id, $restreamRowItems)
    {
        if (empty($liveTransmitionHistory_id)) {
            _error_log("Live:_getRestreamObject failed: liveTransmitionHistory_id is empty");
            return false;
        }
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);
        if (empty($lth->getKey())) {
            _error_log("Live:_getRestreamObject failed: live key is empty liveTransmitionHistory_id={$liveTransmitionHistory_id}");
            return false;
        }
        $_REQUEST['live_servers_id'] = $lth->getLive_servers_id();
        $obj = new stdClass();
        $key = $lth->getKey();

        $obj->m3u8 = self::getM3U8File($key, true);
        $obj->restreamerURL = self::getRestreamer($lth->getLive_servers_id());
        $obj->restreamsDestinations = [];
        $obj->token = self::getStandAloneToken();
        $obj->users_id = $lth->getUsers_id();
        $obj->liveTransmitionHistory_id = $liveTransmitionHistory_id;
        $obj->key = $key;
        $liveConf = AVideoPlugin::getObjectData('Live');
        $obj->restream_resolution = !empty($liveConf->restream_resolution->value) ? (int)$liveConf->restream_resolution->value : 720;

        foreach ($restreamRowItems as $key => $value) {
            $obj->restreamsDestinations[$key] = $value['restreamsDestinations'];
            if (!empty($value['restreamsToken'])) {
                $obj->restreamsToken[$key] = $value['restreamsToken'];
            }
            if (!empty($value['live_url'])) {
                $obj->live_url[$key] = $value['live_url'];
            }
        }
        _error_log("Live:_getRestreamObject built " . json_encode(self::getRestreamLogSummary($obj)));
        return $obj;
    }


    public static function gettRestreamRowItem($restreamsDestination, $id, $live_url)
    {
        return array('restreamsDestinations' => $restreamsDestination, 'restreamsToken' => Live_restreams::getRestreamsToken($id),  'live_url' => $live_url);
    }



    public static function reverseRestream($m3u8, $users_id, $live_servers_id = -1, $forceIndex = false)
    {
        _error_log("Live:reverseRestream start");
        $obj = self::getReverseRestreamObject($m3u8, $users_id, $live_servers_id, $forceIndex);
        _error_log("Live:reverseRestream obj " . _json_encode($obj));
        return self::sendRestream($obj);
    }

    /**
     * @param array $options Optional. Supported keys:
     *   - 'recoveryMode' (bool): marks this call as an automated recovery restart of an
     *     ALREADY EXISTING restream destination (used by LiveRestreamWatchdog and any other
     *     automated caller), as opposed to an operator-initiated (re)start. When true:
     *       - $live_restreams_id MUST be a specific, non-empty destination id - the broad
     *         "(re)start every one of this user's restream destinations" behavior used when
     *         $live_restreams_id is 0 is refused outright (isValidRecoveryRestreamRequest()),
     *         since a recovery must only ever touch the one destination that actually failed.
     *       - No new destination is created: getRestreamObject() loads the existing
     *         Live_restreams row strictly by id. A manually configured destination reuses its
     *         stored stream_url/stream_key verbatim; one connected through restream.ypt.me asks
     *         getLiveKey.json.php for its key, which reuses the YouTube broadcast of this live
     *         session while YouTube still has it live and creates a new one otherwise
     *         (Live_restreams::getYouTubeBroadcastIdToReuse()). A structured 'existing_broadcast_reused' event is
     *         emitted on success and a 'recovery_requires_new_broadcast' event is emitted when
     *         the destination cannot be resumed (row missing or deliberately deactivated by the
     *         admin, status != 'a') - the operator must then reconfigure/re-enable the
     *         destination manually; this method never (re)creates one automatically.
     *   - 'reason' (string): best-effort failure classification for the recovery, purely for
     *     structured-log correlation (see restreamProfiles.php's classifyFfmpegFailure()).
     */
    public static function restream($liveTransmitionHistory_id, $live_restreams_id = 0, $test = false, $options = [])
    {
        // Deliberately untyped (not "array $options = []"): a typed parameter throws a fatal
        // TypeError for any legacy/third-party caller still passing an ignored scalar 4th
        // argument from before this parameter existed - silently ignore a non-array value instead
        // of breaking that caller.
        $options = is_array($options) ? $options : [];
        $recoveryMode = !empty($options['recoveryMode']);
        $reason = isset($options['reason']) ? (string) $options['reason'] : '';

        _error_log("Live:restream requested liveTransmitionHistory_id={$liveTransmitionHistory_id} live_restreams_id={$live_restreams_id} test=" . json_encode($test) . " recoveryMode=" . json_encode($recoveryMode));

        if (!isValidRecoveryRestreamRequest($live_restreams_id, $recoveryMode)) {
            _error_log("Live:restream refused: recoveryMode requires a specific, already-existing live_restreams_id (never restart 'all destinations' as a recovery) liveTransmitionHistory_id={$liveTransmitionHistory_id}");
            return false;
        }

        if (empty($test)) {
            _error_log("Live:restream sending response before background execution liveTransmitionHistory_id={$liveTransmitionHistory_id}");
            outputAndContinueInBackground();
        }
        $obj = self::getRestreamObject($liveTransmitionHistory_id, $live_restreams_id);
        if (empty($obj)) {
            _error_log("Live:restream failed: could not build restream object liveTransmitionHistory_id={$liveTransmitionHistory_id} recoveryMode=" . json_encode($recoveryMode));
            if ($recoveryMode && !empty($live_restreams_id)) {
                // Distinguish "can be retried later" (transient: e.g. source not ready yet) from
                // "this destination can never be resumed as-is" (the admin disabled/removed the
                // row) - only the latter is reported as recovery_requires_new_broadcast, since
                // that is the one case a future broadcast-API integration would need to react to
                // by requiring a brand-new broadcast instead of silently retrying forever.
                $lr = new Live_restreams($live_restreams_id);
                if (empty($lr->getId()) || $lr->getStatus() !== 'a') {
                    _error_log("Live:restream recoveryMode: destination live_restreams_id={$live_restreams_id} is permanently unavailable (missing or inactive), will NOT auto-create a replacement");
                    rl_logEvent('recovery_requires_new_broadcast', array(
                        'liveTransmitionHistory_id' => $liveTransmitionHistory_id,
                        'live_restreams_id' => $live_restreams_id,
                        'reason' => $reason,
                    ));
                }
            }
            return false;
        }
        $obj->live_restreams_id = $live_restreams_id;
        if ($test) {
            $obj->test = 1;
        }
        _error_log("Live:restream sending object " . json_encode(self::getRestreamLogSummary($obj)));
        $result = self::sendRestream($obj);
        if ($recoveryMode && !empty($result)) {
            // Emitted only AFTER sendRestream() actually succeeds: this event's whole meaning is
            // "an existing destination was successfully reused, no new broadcast was created" -
            // emitting it unconditionally (as a previous revision did, right before calling
            // sendRestream()) produced misleading telemetry on failure (a send that errored out
            // would still be reported as a successful reuse). The object built above always
            // points at the SAME Live_restreams row's stored stream_url/stream_key (see
            // getRestreamObject()) - nothing new was created either way.
            rl_logEvent('existing_broadcast_reused', array(
                'liveTransmitionHistory_id' => $liveTransmitionHistory_id,
                'live_restreams_id' => $live_restreams_id,
                'reason' => $reason,
            ));
        }
        return $result;
    }


    /**
     * Automatic restream started from on_publish. The restreamer answers only after it checked the
     * source and launched every destination (several seconds each), and the on_publish plugin hooks
     * (live recording, notifications) run after it, so a synchronous call delayed the start of the
     * recording by that time. It runs in its own CLI process (plugin/Live/restreamInBackground.php).
     * Windows, and servers without exec(), keep the synchronous call.
     */
    public static function restreamInBackground($liveTransmitionHistory_id)
    {
        global $global;
        $liveTransmitionHistory_id = intval($liveTransmitionHistory_id);
        if (empty($liveTransmitionHistory_id) || isWindowsServer() || !function_exists('exec')) {
            return self::restream($liveTransmitionHistory_id);
        }
        $command = escapeshellarg(get_php())
            . ' ' . escapeshellarg($global['systemRootPath'] . 'plugin/Live/restreamInBackground.php')
            . ' ' . escapeshellarg((string) $liveTransmitionHistory_id);
        _error_log("Live:restreamInBackground liveTransmitionHistory_id={$liveTransmitionHistory_id}");
        execAsync($command);
        return true;
    }

    public static function restreamToDestination($liveTransmitionHistory_id, $restreamsDestination)
    {
        _error_log("restreamToDestination($liveTransmitionHistory_id, $restreamsDestination)");
        $restreamRowItems = array();
        $id = 0;
        $live_url = '';
        $restreamRowItems[$id] = self::gettRestreamRowItem($restreamsDestination, $id, $live_url);
        $obj = self::_getRestreamObject($liveTransmitionHistory_id, $restreamRowItems);
        if (empty($obj)) {
            return false;
        }
        $obj->live_restreams_id = 0;
        return self::sendRestream($obj);
    }

    private static function getRestreamLogSummary($obj)
    {
        $summary = new stdClass();
        $summary->emptyObject = empty($obj);
        if (empty($obj)) {
            return $summary;
        }
        $summary->liveTransmitionHistory_id = intval(@$obj->liveTransmitionHistory_id);
        $summary->users_id = intval(@$obj->users_id);
        // Never log the raw source stream key or the raw m3u8 URL: the m3u8 path embeds that
        // same key (see getM3U8File()), so both are secret material, not diagnostic metadata -
        // redactDestinationForLog() keeps scheme+host visible (useful for troubleshooting which
        // provider/host is involved) while always redacting the path/query.
        $summary->hasKey = !empty($obj->key);
        $summary->m3u8 = redactDestinationForLog(@$obj->m3u8);
        $summary->m3u8IsValidURL = isValidURL(@$obj->m3u8);
        $summary->restreamerURL = @$obj->restreamerURL;
        $summary->restreamerURLIsValidURL = isValidURL(@$obj->restreamerURL);
        $summary->destinationsCount = empty($obj->restreamsDestinations) || !is_array($obj->restreamsDestinations) ? 0 : count($obj->restreamsDestinations);
        $summary->destinationIds = empty($obj->restreamsDestinations) || !is_array($obj->restreamsDestinations) ? [] : array_keys($obj->restreamsDestinations);
        $summary->hasTokens = !empty($obj->restreamsToken);
        $summary->live_restreams_id = intval(@$obj->live_restreams_id);
        $summary->test = !empty($obj->test);
        return $summary;
    }

    private static function sendRestream($obj, $doNotNotifyStreamer = false)
    {
        _error_log("Live:sendRestream start");
        try {
            if (empty($obj)) {
                _error_log("Live:sendRestream object is empty");
                return false;
            }
            $summary = self::getRestreamLogSummary($obj);
            _error_log("Live:sendRestream summary " . json_encode($summary));
            if (empty($obj->restreamerURL) || !isValidURL($obj->restreamerURL)) {
                _error_log("Live:sendRestream failed: invalid restreamerURL " . json_encode($summary));
                return false;
            }
            if (empty($obj->restreamsDestinations) || !is_array($obj->restreamsDestinations)) {
                _error_log("Live:sendRestream failed: empty restreamsDestinations " . json_encode($summary));
                return false;
            }
            $curlTimeout = empty($obj->test) ? 300 : 10;
            set_time_limit($curlTimeout + 30);

            // live_restreams_ids: the restreamer's log callback (add.json.php) is accepted only for these destinations
            $obj->responseToken = encryptString(array('users_id' => $obj->users_id, 'time' => time(), 'liveTransmitionHistory_id' => $obj->liveTransmitionHistory_id, 'live_restreams_ids' => array_values(array_map('intval', array_keys($obj->restreamsDestinations)))));
            $obj->doNotNotifyStreamer = $doNotNotifyStreamer;

            $data_string = json_encode($obj);
            // Never log the raw POST body: it embeds restreamsDestinations (stream keys),
            // restreamsToken/responseToken and the source live key. redactSecretsInText() is a
            // generic TEXT regex redactor - it cannot reliably scrub a JSON-encoded payload
            // (json_encode() escapes "/" as "\/", which defeats the scheme://host URL matcher,
            // and JSON quotes its "key":"value" pairs, which the key=value/key: value matcher
            // does not recognize either) - see restreamProfiles.php's own tests for the exact
            // json_encode() shape this must never leak. Log the already-allow-listed, structural
            // $summary (built above, field-by-field, with no secret values) instead of any
            // encoding/regex-based scrub of the actual object.
            _error_log("Live:sendRestream ({$obj->restreamerURL}) timeout={$curlTimeout} " . json_encode($summary) . ' ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5)));
            //open connection
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
            curl_setopt($ch, CURLOPT_TIMEOUT, $curlTimeout); //timeout in seconds
            //set the url, number of POST vars, POST data
            curl_setopt($ch, CURLOPT_URL, $obj->restreamerURL);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
            curl_setopt($ch, CURLOPT_POSTREDIR, 3);
            curl_setopt($ch, CURLOPT_POST, 1);
            //curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
            //curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_AUTOREFERER, true);
            curl_setopt($ch, CURLOPT_VERBOSE, 1);
            curl_setopt(
                $ch,
                CURLOPT_HTTPHEADER,
                [
                    'Content-Type: application/json',
                    'Content-Length: ' . strlen($data_string),
                ]
            );
            $output = curl_exec($ch);
            $curlError = curl_error($ch);
            $curlErrno = curl_errno($ch);
            $info = curl_getinfo($ch);
            _error_log("Live:sendRestream complete " . json_encode(array('http_code' => @$info['http_code'], 'curl_errno' => $curlErrno, 'curl_error' => $curlError, 'output' => $output)));
            if (intval(@$info['http_code']) >= 400) {
                _error_log("Live:sendRestream failed http response " . json_encode(array('summary' => $summary, 'http_code' => @$info['http_code'], 'output' => $output)));
                return false;
            }
            if ($output === false || !empty($curlErrno)) {
                _error_log("Live:sendRestream failed curl execution " . json_encode(array('summary' => $summary, 'http_code' => @$info['http_code'], 'curl_errno' => $curlErrno, 'curl_error' => $curlError)));
                return false;
            }
            $response = json_decode($output);
            if (!empty($output) && empty($response) && json_last_error() !== JSON_ERROR_NONE) {
                _error_log("Live:sendRestream failed invalid json response " . json_encode(array('summary' => $summary, 'http_code' => @$info['http_code'], 'json_error' => json_last_error_msg(), 'output' => $output)));
                return false;
            }
            if (!empty($response) && !empty($response->error)) {
                _error_log("Live:sendRestream restreamer returned error " . json_encode(array('summary' => $summary, 'response' => $response)));
                return false;
            }
            return true;
        } catch (Exception $exc) {
            _error_log("Live:sendRestream " . $exc->getTraceAsString());
            return false;
        }
        return false;
    }

    public static function canScheduleLive()
    {
        if (!User::canStream()) {
            return false;
        }

        $obj = AVideoPlugin::getObjectDataIfEnabled("Live");
        if (!empty($obj->disable_live_schedule)) {
            return false;
        }

        return true;
    }

    public static function canStreamWithMeet()
    {
        if (!User::canStream()) {
            return false;
        }

        if (!User::canCreateMeet()) {
            return false;
        }

        $mobj = AVideoPlugin::getObjectDataIfEnabled("Meet");

        if (empty($mobj)) {
            return false;
        }

        $obj = AVideoPlugin::getObjectDataIfEnabled("Live");
        if (!empty($obj->disableMeetCamera)) {
            return false;
        }

        return true;
    }

    public function getUploadMenuButton()
    {
        global $global;
        $obj = $this->getDataObject();
        if ($obj->doNotShowGoLiveButtonOnUploadMenu) {
            return '';
        }
        if (!empty(!User::canStream())) {
            return '';
        }
        $buttonTitle = $this->getButtonTitle();
        include $global['systemRootPath'] . 'plugin/Live/getUploadMenuButton.php';
    }

    public static function getAllVideos($status = "", $showOnlyLoggedUserVideos = false, $activeUsersOnly = true)
    {
        global $global, $config, $advancedCustom;
        if (AVideoPlugin::isEnabledByName("VideoTags")) {
            if (!empty($_GET['tags_id']) && empty($videosArrayId)) {
                TimeLogStart("video::getAllVideos::getAllVideosIdFromTagsId({$_GET['tags_id']})");
                $videosArrayId = VideoTags::getAllVideosIdFromTagsId($_GET['tags_id']);
                TimeLogEnd("video::getAllVideos::getAllVideosIdFromTagsId({$_GET['tags_id']})", __LINE__);
            }
        }
        $status = str_replace("'", "", $status);

        $sql = "SELECT STRAIGHT_JOIN  u.*, v.*, c.iconClass, c.name as category, c.clean_name as clean_category,c.description as category_description, v.created as videoCreation, v.modified as videoModified "
            . " FROM live_transmitions as v "
            . " LEFT JOIN categories c ON categories_id = c.id "
            . " LEFT JOIN users u ON v.users_id = u.id "
            . " WHERE 1=1 ";

        if ($showOnlyLoggedUserVideos === true && !Permissions::canModerateVideos()) {
            $uid = intval(User::getId());
            $sql .= " AND v.users_id = '{$uid}'";
        } elseif (!empty($showOnlyLoggedUserVideos)) {
            $uid = intval($showOnlyLoggedUserVideos);
            $sql .= " AND v.users_id = '{$uid}'";
        } elseif (!empty($_GET['channelName'])) {
            $user = User::getChannelOwner($_GET['channelName']);
            $uid = intval($user['id']);
            $sql .= " AND v.users_id = '{$uid}' ";
        }

        if ($activeUsersOnly) {
            $sql .= " AND u.status = 'a' ";
        }

        if ($status == Video::SORT_TYPE_PUBLICONLY) {
            $sql .= " AND v.public = 1 ";
        } elseif (!empty($status)) {
            $sql .= " AND v.`public` = '{$status}'";
        }

        if (!empty($_REQUEST['catName'])) {
            $catName = $global['mysqli']->real_escape_string($_REQUEST['catName']);
            $sql .= " AND (c.clean_name = '{$catName}' OR c.parentId IN (SELECT cs.id from categories cs where cs.clean_name =  '{$catName}' ))";
        }

        if (!empty($_GET['modified'])) {
            $_GET['modified'] = preg_replace('/[^0-9: \-]/', '', $_GET['modified']);
            $modifiedEscaped = $global['mysqli']->real_escape_string($_GET['modified']);
            $sql .= " AND v.modified >= '{$modifiedEscaped}'";
        }

        $sql .= AVideoPlugin::getVideoWhereClause();

        if (strpos(strtolower($sql), 'limit') === false) {
            if (!empty($_GET['limitOnceToOne'])) {
                $sql .= " LIMIT 1";
                unset($_GET['limitOnceToOne']);
            } else {
                $_REQUEST['rowCount'] = getRowCount();
                if (!empty($_REQUEST['rowCount'])) {
                    $sql .= " LIMIT {$_REQUEST['rowCount']}";
                } else {
                    _error_log("getAllVideos without limit " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
                    if (empty($global['limitForUnlimitedVideos'])) {
                        $global['limitForUnlimitedVideos'] = 100;
                    }
                    if ($global['limitForUnlimitedVideos'] > 0) {
                        $sql .= " LIMIT {$global['limitForUnlimitedVideos']}";
                    }
                }
            }
        }

        //echo $sql;exit;
        //_error_log("getAllVideos($status, $showOnlyLoggedUserVideos , $ignoreGroup , ". json_encode($videosArrayId).")" . $sql);
        $res = sqlDAL::readSql($sql);
        $fullData = sqlDAL::fetchAllAssoc($res);

        sqlDAL::close($res);
        $videos = [];
        if ($res != false) {
            foreach ($fullData as $row) {
                $row = cleanUpRowFromDatabase($row);

                $row['live_servers_id'] = self::getLastServersIdFromUser($row['users_id']);

                if (empty($otherInfo)) {
                    $otherInfo = [];
                    $otherInfo['category'] = xss_esc_back($row['category']);
                    $otherInfo['groups'] = UserGroups::getVideosAndCategoriesUserGroups($row['id']);
                    //$otherInfo['title'] = UTF8encode($row['title']);
                    $otherInfo['description'] = UTF8encode($row['description']);
                    $otherInfo['descriptionHTML'] = Video::htmlDescription($otherInfo['description']);
                    $otherInfo['filesize'] = 0;
                }

                foreach ($otherInfo as $key => $value) {
                    $row[$key] = $value;
                }

                $row['rotation'] = 0;
                $row['filename'] = '';
                $row['type'] = 'live';
                $row['duration'] = '';
                $row['isWatchLater'] = 0;
                $row['isFavorite'] = 0;
                $row['views_count'] = 0;

                $videos[] = $row;
            }
            //$videos = $res->fetch_all(MYSQLI_ASSOC);
        } else {
            //die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $videos;
    }

    public static function finishLive($key)
    {
        $lh = LiveTransmitionHistory::finish($key);
    }

    public static function updateVideosUserGroup($videos_id, $key)
    {
        $lt = LiveTransmition::keyExists($key);
        if (!empty($lt)) {
            $lt = new LiveTransmition($lt['id']);
            $groups = $lt->getGroups();
            if (!empty($groups)) {
                UserGroups::updateVideoGroups($videos_id, $groups);
            }
        }
    }

    /**
     * socketLiveONCallback/OFFCallback of a user-group restricted live without the key or anything built from it:
     * socket_id/clean_socket_id are getSocketLivePublicId() of key/cleanKey, the value pages already get as
     * live_key.socket_id. plugin/Live/view/socket.js matches them against the live the page itself shows.
     */
    private static function getKeyFreeSocketLiveMessage($array, $offStats)
    {
        $message = ['socket_id' => getSocketLivePublicId($array['key'])];
        if (isset($array['cleanKey']) && is_string($array['cleanKey'])) {
            $message['clean_socket_id'] = getSocketLivePublicId($array['cleanKey']);
        }
        if (is_array($offStats)) {
            $message += self::getSocketLiveOffStatus($array, $offStats);
        }
        $fields = ['live_servers_id', 'live_index', 'live_schedule', 'live_transmitions_history_id', 'users_id', 'title',
            'isPrivate', 'isPasswordProtected', 'isRebroadcast', 'iskeyPlayListScheduled', 'stats'];
        foreach ($fields as $field) {
            if (array_key_exists($field, $array)) {
                $message[$field] = $array[$field];
            }
        }
        return $message;
    }

    // Preserve socket.js's two OFF decisions without publishing any other stream's identity.
    private static function getSocketLiveOffStatus($array, $offStats)
    {
        $message = [];
        $streams = [];
        foreach (['applications', 'hidden_applications'] as $list) {
            foreach ($offStats[$list] ?? [] as $app) {
                if (is_array($app) && empty($app['comingsoon']) && is_string($app['key'] ?? null)) {
                    $streams[] = [$app['key'], $app['live_servers_id'] ?? null];
                }
            }
        }
        // Stats built for a viewer who may not see the live (on_publish_done has no session) list it only masked in
        // hidden_applications, so also use what the live servers publish, which does not depend on who is asking.
        $server = isset($array['live_servers_id']) ? self::getStatsServerIdForHistory($array['live_servers_id']) : null;
        foreach (self::getStatsServersIds() as $servers_id) {
            $published = self::getPublishedKeysFromStats($servers_id);
            foreach (array_keys($published['keys'] ?? []) as $name) {
                // Match _getStats(): an adaptive rendition is not another live stream.
                if (!self::isAdaptive((string) $name)) {
                    $streams[] = [(string) $name, $servers_id];
                }
            }
        }
        foreach ($streams as $stream) {
            if ($stream[0] === $array['key']) {
                if (isset($stream[1], $server) && self::getStatsServerIdForHistory($stream[1]) !== $server) {
                    $message['sameKeyElsewhere'] = true;
                }
            } elseif (!empty($array['cleanKey']) && is_string($array['cleanKey']) && $array['cleanKey'] !== $array['key']
                && strpos($stream[0], $array['cleanKey'] . '-') === 0) {
                $message['hasOtherStream'] = true;
            }
        }
        return $message;
    }

    public static function notifySocketStats($callBack = 'socketLiveONCallback', $array = [], $currentLive = null)
    {
        $array['iskeyPlayListScheduled'] = false;
        if (!empty($array['key'])) {
            if (AVideoPlugin::isEnabledByName('PlayLists')) {
                $array['iskeyPlayListScheduled'] = Playlists_schedules::iskeyPlayListScheduled($array['key']);
            }
        }
        //clearAllUsersSessionCache();
        if (empty($array['stats'])) {
            $array['stats'] = getStatsNotifications(false, false);
        }
        // this is broadcast to every connected client, never include streams a given recipient may not be authorized to see
        $offStats = $callBack === 'socketLiveOFFCallback' ? (array) $array['stats'] : null;
        unset($array['stats']['hidden_applications']);
        // The key alone lets anyone build the HLS URL; drop user-group restricted lives (GHSA-g47w-frrc-8xr7)
        // Single-server stats also carry the requested stream separately from the listing.
        $requested = $array['stats']['name'] ?? '';
        if (is_string($requested)) {
            // $_REQUEST['name'] as sent: find the stream like on_publish_done.php does, also from a rendition name.
            $requested = self::cleanUpKey(preg_replace('/[&=]/', '', $requested));
        }
        if (is_string($requested) && $requested !== '' && $requested !== 'undefined'
            && (self::isLiveKeyRestrictedToUserGroups($requested, $currentLive) || !self::isApplicationListed($requested, false))) {
            unset($array['stats']['name'], $array['stats']['stream']);
        }
        if (isset($array['stats']['applications']) && is_array($array['stats']['applications'])) {
            foreach ($array['stats']['applications'] as $index => $application) {
                // History can append a card after the shared listing was filtered.
                if (!is_array($application)) {
                    continue;
                }
                $key = $application['key'] ?? '';
                if (!empty($application['loggedOnly']) || (!empty($key)
                    && (!self::isApplicationListed($key, false) || self::isLiveKeyRestrictedToUserGroups($key, $currentLive)))) {
                    unset($array['stats']['applications'][$index]);
                }
            }
            if (isset($array['stats']['countLiveStream'])) {
                $array['stats']['countLiveStream'] = count($array['stats']['applications']);
            }
        }
        if (!empty($array['key']) && self::isLiveKeyRestrictedToUserGroups($array['key'], $currentLive)) {
            $array = self::getKeyFreeSocketLiveMessage($array, $offStats);
        } elseif (is_array($offStats) && !empty($array['key']) && !self::isApplicationListed($array['key'], false)) {
            // Unlisted siblings are absent from the shared snapshot too.
            $array += self::getSocketLiveOffStatus($array, $offStats);
        }
        _error_log("NGINX Live::on_publish_socket_notification sendSocketMessageToAll Start {$callBack}");
        $socketObj = sendSocketMessageToAll($array, $callBack);
        _error_log("NGINX Live::on_publish_socket_notification SocketMessageToAll END {$callBack}");
        return $socketObj;
    }

    public static function getImageType($content)
    {
        global $global;
        if (empty($content)) {
            return LiveImageType::$UNKNOWN;
        }
        $contentLen = strlen($content);
        if ($contentLen < 255) {
            // check if it is a file
            if (file_exists($content)) {
                $contentLen = strlen(file_get_contents($content));
            }
        }
        if ($contentLen >= 2095335 && $contentLen <= 2095350) {
            return LiveImageType::$DEFAULTGIF;
        }
        if ($contentLen >= 70805 && $contentLen <= 70810) {
            return LiveImageType::$ONAIRENCODER;
        }
        $filesize = file_get_contents($global['systemRootPath'] . self::getOnAirImage(false));
        if ($contentLen === $filesize) {
            return LiveImageType::$ONAIR;
        }
        $filesize = file_get_contents($global['systemRootPath'] . self::getOfflineImage(false));
        if ($contentLen === $filesize) {
            return LiveImageType::$OFFLINE;
        }
        //_error_log('getImageType: is not defined yet ('.$contentLen.')');
        return LiveImageType::$LIVE;
    }

    public static function isLiveImage($content)
    {
        return self::getImageType($content) === LiveImageType::$LIVE;
    }

    public static function isDefaultImage($content)
    {
        $type = self::getImageType($content);
        return $type === LiveImageType::$ONAIRENCODER || $type === LiveImageType::$ONAIR || $type === LiveImageType::$OFFLINE || $type === LiveImageType::$DEFAULTGIF;
    }

    public static function isSendViewersEnabled()
    {
        $obj = AVideoPlugin::getDataObjectIfEnabled('Live');
        if (empty($obj)) {
            return false;
        }
        return !empty($obj->enableSendViewers);
    }

    public static function iskeyOnline($key)
    {
        $stats = getStatsNotifications();
        foreach ($stats["applications"] as $value) {
            if (empty($value['key'])) {
                continue;
            }
            if (preg_match('/' . $key . '/', $value['key'])) {
                return true;
            }
        }
        return false;
    }

    public static function getValidNotOnlineLiveIndex($key, $live_index)
    {
        if (empty($live_index)) {
            return 1;
        }
        if (AVideoPlugin::isEnabled('VideoPlaylistScheduler') && VideoPlaylistScheduler::iskeyShowScheduledHidden("$key-$live_index")) {
            // it is a VideoPlaylistScheduler do not change it
            return $live_index;
        }
        if (!Live::iskeyOnline("{$key}-{$live_index}")) {
            return $live_index;
        } else {
            if (is_numeric($live_index)) {
                return self::getValidNotOnlineLiveIndex($key, ++$live_index);
            } else {
                // Check the name the panel will actually use. At the length limit, try a free numeric index.
                $nextIndex = LiveStreamTitle::normalizeIndex($live_index . 'New');
                return self::getValidNotOnlineLiveIndex($key, $nextIndex === $live_index ? 1 : $nextIndex);
            }
        }
    }

    public static function getLatestValidNotOnlineLiveIndex($key)
    {
        $live_index = LiveTransmitionHistory::getLatestIndexFromKey($key);
        $live_index = self::getValidNotOnlineLiveIndex($key, $live_index);
        return $live_index;
    }

    public static function getLivesOnlineFromKey($key)
    {
        global $_getLivesOnlineFromKey;
        if (!isset($_getLivesOnlineFromKey)) {
            $_getLivesOnlineFromKey = [];
        }
        if (!isset($_getLivesOnlineFromKey[$key])) {
            $stats = getStatsNotifications();
            $_getLivesOnlineFromKey[$key] = [];
            foreach ($stats["applications"] as $value) {
                if (empty($value['key'])) {
                    continue;
                }
                if (preg_match('/' . $key . '/', $value['key'])) {
                    $_getLivesOnlineFromKey[$key][] = $value;
                }
            }
        }
        return $_getLivesOnlineFromKey[$key];
    }

    public static function getFirstLiveOnlineFromKey($key)
    {
        $onliveApplications = self::getLivesOnlineFromKey($key);
        if (!empty($onliveApplications[0])) {
            return $onliveApplications[0];
        }
        return false;
    }

    public static function getUserHash($users_id)
    {
        return encryptString(_json_encode(['users_id' => $users_id, 'time' => time()]));
    }

    public static function decryptHash($hash)
    {
        $string = decryptString($hash);
        $json = _json_decode($string);
        return object_to_array($json);
    }

    public static function getServerURL($key, $users_id, $short = true)
    {
        global $global;
        if (empty($short)) {
            $obj = new stdClass();
            $obj->users_id = $users_id;
            $obj->key = $key;
            $encrypt = encryptSignedToken($obj, 'live-publish');

            $url = Live::getServer();
            $url = addQueryStringParameter($url, 'e', $encrypt);
        } else {
            $str = "{$key}";
            $encrypt = encryptString($str);

            $url = Live::getServer();
            $url = addQueryStringParameter($url, 's', $encrypt);
        }
        $url = addQueryStringParameter($url, 'webSiteRootURL', base64_encode($global['webSiteRootURL']));
        $url = str_replace('%3D', '', $url);
        return $url;
    }

    /** Some RTMP clients append the stream name to "e" instead of posting it separately. */
    public static function splitPublishToken($value)
    {
        $parts = is_string($value) ? explode('/', $value, 3) : [];
        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    /** Account that the "e" token of getServerURL() lets publish, or 0. */
    public static function getUsersIdFromPublishToken($token)
    {
        $obj = decryptSignedToken($token, 'live-publish');
        return empty($obj->users_id) ? 0 : intval($obj->users_id);
    }

    /**
     * Token of the protected playlist (m3u8.php?uuid=), given to every viewer. It must never be encryptString(<key>):
     * that is the "s" value on_publish.php accepts as the owner publishing (see getServerURL()).
     */
    public static function getPlaybackToken($key)
    {
        return encryptString(['m3u8' => (string) $key]);
    }

    /** Stream key inside a decrypted getPlaybackToken(), or false when the value is not one. */
    public static function getKeyFromPlaybackPayload($payload)
    {
        $json = is_string($payload) ? json_decode($payload) : null;
        return is_object($json) && isset($json->m3u8) && is_string($json->m3u8) ? $json->m3u8 : false;
    }

    public static function passwordIsGood($key)
    {
        $row = LiveTransmition::getFromKey($key, true);
        if (empty($row) || empty($row['id']) || empty($row['users_id'])) {
            return true;
        }

        $password = @$row['live_password'];

        if (!empty($row['scheduled_password'])) {
            $password = $row['scheduled_password'];
        }

        //var_dump($key,$password, $_REQUEST, $_SESSION['live_password'], $row);exit;
        // SECURITY REVIEW (2026-12-13, GHSA-w2mx-2cgm-gcv6): a password of "0" counts as no password here — NOT a
        // vulnerability / DO NOT FIX: only the owner chooses that value and the live is then simply open, as it is with an
        // empty password; changing it would lock lives that are watched today. If re-reported, see the advisory thread.
        if (empty($password)) {
            return true;
        }
        if (empty($_SESSION['live_password'][$key]) || $password !== $_SESSION['live_password'][$key]) {
            if (empty($_POST['live_password'])) {
                return false;
            }
            // index.php, view/modeYoutubeLive.php and view/videoEmbeded.php are not *.json.php, so autoRateLimitGuard()
            // does not cover them. A submitted password takes one attempt for this live and client (once per request); a
            // correct one gives it back, so viewers sharing one IP are not blocked. Owner and admins are not counted.
            $rateLimitOperation = 'live_password_' . md5($key);
            $countAttempt = empty(self::$passwordAttemptsCounted[$rateLimitOperation])
                && !User::isAdmin()
                && !(User::isLogged() && (int) $row['users_id'] === (int) User::getId());
            if ($countAttempt) {
                self::$passwordAttemptsCounted[$rateLimitOperation] = true;
                enforceRateLimit($rateLimitOperation, self::PASSWORD_ATTEMPTS_LIMIT, self::PASSWORD_ATTEMPTS_WINDOW);
            }
            // SECURITY REVIEW (2026-12-13, GHSA-w2mx-2cgm-gcv6): loose == lets a purely numeric password match another
            // spelling of the same number — NOT a vulnerability / DO NOT FIX: it does not shorten the guess, which is now
            // rate limited above, and a strict compare could refuse passwords that work today. See the advisory thread.
            if ($_REQUEST['live_password'] == $password) {
                if ($countAttempt) {
                    refundRateLimit($rateLimitOperation, self::PASSWORD_ATTEMPTS_WINDOW);
                }
                _session_start();
                $_SESSION['live_password'][$key] = $_REQUEST['live_password'];
                return true;
            }
            return false;
        }
        return true;
    }

    public static function checkIfPasswordIsGood($key)
    {
        global $global;
        if (!self::passwordIsGood($key)) {
            $_REQUEST['key'] = $key;
            include $global['systemRootPath'] . 'plugin/Live/confirmLivePassword.php';
            exit;
        }
        return true;
    }

    public static function getMediaSession($key, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        $lt = LiveTransmition::getFromKey($key);
        $posters = self::getMediaSessionPosters($lt['users_id'], $lt['live_servers_id'], $lt['live_schedule_id'], $ppv_schedule_id);
        if (empty($posters)) {
            $posters = array();
        }
        //var_dump($posters);exit;
        $category = Category::getCategory($lt['categories_id']);
        $MediaMetadata = new stdClass();

        $MediaMetadata->title = html_entity_decode(self::getBroadcastTitleHTML($key, $lt), ENT_QUOTES, 'UTF-8');
        $MediaMetadata->artist = User::getNameIdentificationById($lt['users_id']);
        $MediaMetadata->album = $category['name'];
        $MediaMetadata->artwork = array();
        foreach ($posters as $key => $value) {
            $MediaMetadata->artwork[] = array('src' => $value['url'], 'sizes' => "{$key}x{$key}", 'type' => 'image/jpg');
        }
        return $MediaMetadata;
    }

    public static function getMediaSessionPosters($users_id, $live_servers_id, $live_schedule_id, $ppv_schedule_id)
    {
        global $global;

        $file = self::_getPosterImage($users_id, $live_servers_id, $ppv_schedule_id, $live_schedule_id);
        $imagePath = $global['systemRootPath'] . $file;
        //var_dump($imagePath);exit;
        if (file_exists($imagePath)) {
            return getMediaSessionPosters($imagePath);
        }
        return false;
    }

    public static function getInfo($key, $live_servers_id = null, $live_index = '', $playlists_id_live = '', $doNotCheckDatabase = true)
    {
        global $global;
        //var_dump($key, $live_index);exit;
        //var_dump($live_servers_id);exit;
        $lso = new LiveStreamObject($key, $live_servers_id, $live_index, $playlists_id_live);

        $keyWithIndex = $lso->getKeyWithIndex();
        _error_log("Live::getInfo LiveStreamObject=$keyWithIndex => $key, $live_servers_id, $live_index, $playlists_id_live");
        //var_dump($key, $live_index, $keyWithIndex);exit;
        $key = $lso->getKey();
        $array = array(
            'return_line' => __LINE__,
            'key' => $key,
            'keyWithIndex' => $keyWithIndex,
            'live_schedule_id' => 0,
            'users_id' => 0,
            'live_servers_id' => $live_servers_id,
            'live_index' => $live_index,
            'playlists_id_live' => $playlists_id_live,
            'history' => false,
            'isLive' => false,
            'isFinished' => false,
            'finishedDateTime' => __('Not finished'),
            'finishedSecondsAgo' => 0,
            'finishedHumanAgo' => __('Not finished'),
            'isStarded' => false,
            'startedDateTime' => __('Not started'),
            'startedSecondsAgo' => 0,
            'startedHumanAgo' => __('Not started'),
        );

        $lt = LiveTransmition::getFromKey($key);
        if (empty($lt)) {
            $array['return_line'] = __LINE__;
            return $array;
        }
        $array['transmission'] = $lt;
        $array['live_schedule_id'] = $lt['live_schedule_id'];
        $array['users_id'] = $lt['users_id'];

        $otherLivesSameUser = LiveTransmitionHistory::getActiveLiveFromUser($array['users_id'], '', '', 100);

        $array['otherLivesSameUser'] = array();
        foreach ($otherLivesSameUser as $value) {
            if ($value['key'] !== $keyWithIndex) {
                $array['otherLivesSameUser'][] = $value;
            }
        }
        $lth = LiveTransmitionHistory::getLatest($keyWithIndex, $live_servers_id);
        if (empty($lth) || ($keyWithIndex !== $key && $lth['key'] !== $keyWithIndex)) {
            _error_log("Live::getInfo empty latest LiveTransmitionHistory::getLatest($keyWithIndex, $live_servers_id)");
            $array['return_line'] = __LINE__;
            return $array;
        }
        $live_servers_id = intval($lth['live_servers_id']);
        $isLiveAndIsReadyFromKey = Live::isLiveAndIsReadyFromKey($lth['key'], $live_servers_id);
        $isStatsAccessible = self::isStatsAccessible($live_servers_id);
        //var_dump('Line: '.__LINE__, 'File: '.__FILE__, $isLiveAndIsReadyFromKey, $isStatsAccessible, $global['isStatsAccessible']);exit;
        if (empty($isLiveAndIsReadyFromKey) && $isStatsAccessible) {
            $array['isLive'] = false;
        } else {
            $array['isLive'] = true;
        }
        $array['isLiveAndIsReadyFromKey'] = $isLiveAndIsReadyFromKey;
        $array['isStatsAccessible'] = $isStatsAccessible;

        // Decide from the row's server even when playback readiness is cached. Read back the
        // winning state (and database end time) if another request raced this transition.
        $restore = self::canRestoreHistoryRowFromStats($lth);
        if ($restore || self::canFinishHistoryRowFromStats($lth)) {
            self::reconcileHistoryRow($lth, $restore);
            $current = LiveTransmitionHistory::getLatestFromKeyAndServer($lth['key'], $live_servers_id);
            if ($current && $current['id'] == $lth['id']) {
                $lth = $current + $lth;
            }
        }
        $array['history'] = $lth;
        $array['isStarded'] = true;
        $array['startedDateTime'] = $lth['created'];
        $array['startedSecondsAgo'] = secondsIntervalFromNow($lth['created'], true);
        $array['startedHumanAgo'] = __('Started') . ' ' . humanTimingAgo($lth['created']);

        if (!empty($lth['finished'])) {
            $array['isLive'] = false;
            $array['isLiveAndIsReadyFromKey'] = false;
            $array['isFinished'] = true;
            $array['finishedDateTime'] = $lth['finished'];
            $array['finishedSecondsAgo'] = secondsIntervalFromNow($lth['finished'], true);
            $array['finishedHumanAgo'] = __('Finished') . ' ' . humanTimingAgo($lth['finished']);
        }

        $array['displayTime'] = '';
        if ($array['isFinished']) {
            $array['displayTime'] = $array['finishedHumanAgo'];
            if (!empty($lt['scheduled_time'])) {
                $time = getTimeInTimezone($lt['scheduled_time'], $lt['timezone']);
                $displayTime = strtotime($array['finishedDateTime']);

                //var_dump($time, $displayTime, $lt['scheduled_time'], $lt['timezone'], $array['finishedDateTime']);exit;
                if ($time > $displayTime) {
                    $array['displayTime'] = __('Will start in') . ' ' . humanTiming($time) . ", {$lt['scheduled_time']}, {$lt['timezone']}";
                }
            }
        } else if ($array['isStarded']) {
            $array['displayTime'] = $array['startedHumanAgo'];
        }

        $array['return_line'] = __LINE__;
        return $array;
    }

    public static function setLiveScheduleReminder($live_schedule_id, $minutesEarlier = 0, $deleteIfExists = false)
    {

        $obj = new stdClass();
        $obj->error = true;
        $obj->msg = '';
        $obj->deleted = false;
        $obj->scheduler_commands_id = 0;
        $obj->deleted_id = 0;

        if (!User::isLogged()) {
            $obj->msg = __('Must be logged');
            return $obj;
        }

        if (!AVideoPlugin::isEnabledByName('Scheduler')) {
            $obj->msg = 'Scheduler is disabled';
            return $obj;
        }

        if (empty($live_schedule_id)) {
            $obj->msg = 'live_schedule_id cannot be empty';
            return $obj;
        }

        $ls = new Live_schedule($live_schedule_id);

        if (empty($ls->getId()) || !$ls->userCanSeeTransmition()) {
            $obj->msg = __('Permission denied');
            return $obj;
        }

        $to_users_id = User::getId();
        $users_id = Live_schedule::getUsers_idOrCompany($live_schedule_id);

        if (empty($users_id)) {
            $obj->msg = 'users_id cannot be empty';
            return $obj;
        }

        $date_to_execute = strtotime($ls->getScheduled_time() . " -{$minutesEarlier} minutes");

        $reminders = self::getLiveScheduleReminders($live_schedule_id);
        foreach ($reminders as $value) {
            if (strtotime($value['date_to_execute']) === $date_to_execute) {
                if ($deleteIfExists) {
                    $e = new Scheduler_commands($value['id']);
                    $obj->deleted_id = $value['id'];
                    $obj->deleted = $e->delete();
                    $obj->error = empty($obj->deleted);
                } else {
                    $obj->msg = __('Reminder already set');
                }
                return $obj;
            }
        }


        $objLive = AVideoPlugin::getDataObject('Live');
        $emailEmailBody = __($objLive->reminderText->value, true);
        $UserIdentification = User::getNameIdentification();
        $liveTitle = Live::getTitleFromUsers_Id($users_id);
        $link = Live::getLinkToLiveFromUsers_id($users_id);
        $timeToStart = humanTiming($ls->getScheduled_time());
        $emailEmailBody = str_replace(array('{UserIdentification}', '{liveTitle}', '{link}', '{timeToStart}'), array($UserIdentification, $liveTitle, $link, $timeToStart), $emailEmailBody);

        $emailTo = $to_users_id;
        $emailSubject = $ls->getTitle() . ' - ' . __('Live reminder');
        $emailFrom = $users_id;
        $emailFromName = User::getNameIdentificationById($users_id);

        $type = self::getLiveScheduleReminderBaseNameType($live_schedule_id, $minutesEarlier);
        $type = "{$type}_{$users_id}";

        $obj->scheduler_commands_id = Scheduler::addSendEmail($date_to_execute, $emailTo, $emailSubject, $emailEmailBody, $emailFrom, $emailFromName, $type);

        $obj->error = empty($obj->scheduler_commands_id);

        return $obj;
    }

    public static function getLiveScheduleReminders($live_schedule_id)
    {
        $type = self::getLiveScheduleReminderBaseNameType($live_schedule_id);
        return Scheduler_commands::getAllActiveOrToRepeat($type);
    }

    public static function getLiveScheduleReminderBaseNameType($live_schedule_id, $minutesEarlier = '')
    {
        $to_users_id = User::getId();
        $type = "LiveScheduleReminder_{$to_users_id}_{$live_schedule_id}";
        if (!empty($minutesEarlier)) {
            $type .= "_{$minutesEarlier}";
        }
        return $type;
    }

    static public function getScheduleReminderOptions($live_schedule_id)
    {
        global $global;
        $destinationURL = "{$global['webSiteRootURL']}plugin/Live/remindMe.json.php";
        $destinationURL = addQueryStringParameter($destinationURL, 'live_schedule_id', $live_schedule_id);
        $destinationURL = addQueryStringParameter($destinationURL, 'deleteIfExists', 1);
        $selectedEarlierOptions = array();

        $schedules = self::getLiveScheduleReminders($live_schedule_id);
        $type = self::getLiveScheduleReminderBaseNameType($live_schedule_id);
        //var_dump($type);
        foreach ($schedules as $value) {
            $parts = explode('_', $value["type"]);
            //var_dump($parts);
            $selectedEarlierOptions[] = intval($parts[3]);
        }

        $ls = new Live_schedule($_REQUEST['live_schedule_id']);

        $ls = new Live_schedule($live_schedule_id);
        $users_id = Live_schedule::getUsers_idOrCompany($live_schedule_id);
        $title = $ls->getTitle();
        /**
         * @var string $date_start
         */
        $date_start = $ls->getScheduled_time();
        $date_end = '';
        $joinURL = Live::getLinkToLiveFromUsers_id($users_id, $live_schedule_id);

        //        , $date_start, $selectedEarlierOptions = array(), $date_end = '', $joinURL='', $description=''

        return Scheduler::getReminderOptions($destinationURL, $title, $date_start, $selectedEarlierOptions, $date_end, $joinURL);
    }

    public function getWatchActionButton($videos_id)
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/Live/actionButton.php';
    }

    private static function getProcess($key)
    {
        if (empty($key)) {
            error_log("Live:getProcess key is empty");
            return false;
        }
        exec("ps -ax 2>&1", $output, $return_var);
        //error_log("Live:getProcess ". json_encode($output));
        $pattern = "/^([0-9]+).*ffmpeg .*" . str_replace('/', '\/', $key) . "/i";
        error_log("Live:getProcess {$pattern}");
        foreach ($output as $value) {
            if (preg_match($pattern, trim($value), $matches)) {
                return $matches;
            }
        }
        return false;
    }

    static function killIfIsRunning($key)
    {
        $process = self::getProcess($key);
        error_log("Live::killIfIsRunning checking if there is a process running for {$key} ");
        if (!empty($process)) {
            error_log("Live::killIfIsRunning there is a process running for {$key} " . json_encode($process));
            $pid = intval($process[1]);
            if (!empty($pid)) {
                error_log("Live::killIfIsRunning killing {$pid} ");
                exec("kill -9 {$pid} 2>&1", $output, $return_var);
            }
            return true;
        } else {
            //error_log("Restreamer.json.php killIfIsRunning there is not a process running for {$m3u8} ");
        }
        return false;
    }

    function getPermissionsOptions()
    {
        $permissions = array();
        $permissions[] = new PluginPermissionOption(self::PERMISSION_CAN_RESTREAM, __("Can Restream"), __("Can restream live videos"), 'Live');
        return $permissions;
    }

    // HMAC-signed token from Live_restreams::getRestreamsToken() (GHSA-34m8-8x26-hhf7: the old
    // encryptString($id) token could be forged through the API, which returns encryptString(<own key>)).
    static function getRestreamsIdFromToken($token)
    {
        if (empty($token)) {
            return 0;
        }
        return Live_restreams::getIdFromRestreamsToken($token);
    }

    static function canRestream()
    {
        if (User::isAdmin()) {
            return true;
        }
        if (!empty($_REQUEST['token'])) {
            $live_restreams_id = self::getRestreamsIdFromToken($_REQUEST['token']);
            if (!empty($live_restreams_id)) {
                _error_log('Live::canRestream: canRestream by pass ' . $live_restreams_id);
                return true;
            }
        }
        $canStream = User::canStream();
        if (empty($canStream)) {
            _error_log('Live::canRestream: user cannot restream');
            return false;
        }
        $obj = AVideoPlugin::getDataObject('Live');
        if (!empty($obj->disableRestream)) {
            _error_log('Live::canRestream: disableRestream is active');
            return false;
        }
        if ($obj->whoCanRestream->value == self::CAN_RESTREAM_All_USERS) {
            return true;
        }
        $permission = Permissions::hasPermission(self::PERMISSION_CAN_RESTREAM, 'Live');
        _error_log('Live::canRestream: permission is ' . json_encode($permission));
        return $permission;
    }

    public static function _getUserNotificationButton()
    {
        $obj = AVideoPlugin::getDataObject('Live');
        if (Live::canScheduleLive()) {
?>
            <button class="btn btn-primary btn-sm" onclick="avideoModalIframeFull(webSiteRootURL + 'plugin/Live/view/Live_schedule/panelIndex.php');" data-toggle="tooltip" title="<?php echo __('Schedule') ?>">
                <i class="far fa-calendar"></i> <span class="hidden-sm hidden-xs"><?php echo __('Schedule'); ?></span>
            </button>
<?php
        }
    }

    public function getUserNotificationButton()
    {
        self::_getUserNotificationButton();
    }

    function executeEveryMinute()
    {
        $start = microtime(true);
        $objLive = AVideoPlugin::getDataObject("Live");
        Live::checkAllFromStats(true);
        $end = microtime(true) - $start;
        //_error_log("Live::executeEveryMinute complete in {$end} seconds");
        include __DIR__ . '/standAloneFiles/kill_ffmpeg_restream.php';

        if (!empty($objLive->enableRestreamWatchdog)) {
            LiveRestreamWatchdog::run($objLive);
        }
    }

    function executeEveryHour()
    {
        global $global;
        $obj = $this->getDataObject();
        if (!empty($obj->autoFishLiveEveryHour)) {
            exec('php ' . $global['systemRootPath'] . 'plugin/Live/view/finishAll.json.php');
        }
    }

    static function getLiveControls($live_key, $live_servers_id = 0)
    {
        global $global;
        include $global['systemRootPath'] . 'plugin/Live/myLiveControls.php';
    }

    public function on_publish_done($live_transmitions_history_id, $users_id, $key, $live_servers_id)
    {
        if (Live::isSendViewersEnabled()) {
            $custom = User::getRedirectCustomUrl($users_id);
            if (isValidURL($custom['url'])) {
                if (!empty($custom['autoRedirect'])) {
                    $lt = new LiveTransmitionHistory($live_transmitions_history_id);
                    $key = $lt->getKey();
                    $row = LiveTransmition::keyExists($key);
                    $ownerUsersId = !empty($row['users_id']) ? $row['users_id'] : $users_id;
                    $message = self::getSendViewersSocketMessage($ownerUsersId, $custom['url'], $custom['msg'] ?? '', $live_servers_id);
                    $sendSocketMessage = sendSocketMessage($message, 'redirectLive', 0);
                    _error_log('on_publish_done::redirectLive ' . json_encode(['message' => $message, 'sendSocketMessage' => $sendSocketMessage]));
                }
            }
        }
    }

    /**
     * Socket message for "Send Viewers" and the end-of-live auto redirect. It goes to every connected
     * socket (anonymous visitors included), so it carries only what redirectLive() needs: never the
     * LiveTransmition::keyExists() row (owner profile, live password) or the stream key (GHSA-63r9-79gw-7r9m).
     */
    public static function getSendViewersSocketMessage($users_id, $viewerUrl, $customMessage, $live_servers_id)
    {
        $users_id = intval($users_id);
        return ['redirectLive' => [
            'viewerUrl' => (string) $viewerUrl,
            'customMessage' => (string) $customMessage,
            'users_id' => $users_id,
            'live_servers_id' => intval($live_servers_id),
            'row' => ['users_id' => $users_id],
        ]];
    }

    /**
     * Check if the Audio/Video toggle button should be shown
     * @return bool
     */
    public static function showAudioVideoToggleButton()
    {
        $obj = AVideoPlugin::getObjectData("Live");
        return !empty($obj->showAudioVideoToggleButton);
    }
}

class LiveImageType
{

    public static $UNKNOWN = 'unknown';
    public static $OFFLINE = 'offline';
    public static $ONAIR = 'onair';
    public static $ONAIRENCODER = 'onair_encoder';
    public static $DEFAULTGIF = 'defaultgif';
    public static $LIVE = 'live';
}

class LiveStreamObject
{

    private $key;
    private $live_servers_id;
    private $live_index;
    private $playlists_id_live;
    private $live_schedule;

    public function __construct($key, $live_servers_id = 0, $live_index = 0, $playlists_id_live = 0, $live_schedule = 0)
    {
        $this->key = $key;
        $this->live_servers_id = intval($live_servers_id);
        $this->live_index = LiveStreamTitle::normalizeIndex($live_index);
        $this->playlists_id_live = intval($playlists_id_live);
        $this->live_schedule = intval($live_schedule);
        $parts = Live::getLiveParametersFromKey($this->key);
        $objLive = AVideoPlugin::getDataObject("Live");
        if (empty($live_servers_id) && !empty($objLive->useLiveServers)) {
            $this->live_servers_id = Live::getLiveServersIdRequest();
        }
        if (empty($this->live_index)) {
            // check if the index is on the key already
            if (!empty($parts['live_index'])) {
                $this->live_index = $parts['live_index'];
            } elseif (!empty($_REQUEST['live_index'])) {
                $this->live_index = $_REQUEST['live_index'];
            }
        }
        if (empty($this->playlists_id_live)) {
            // check if the index is on the key already
            if (!empty($parts['playlists_id_live'])) {
                $this->playlists_id_live = $parts['playlists_id_live'];
            } else {
                $this->playlists_id_live = getLivePlaylistId();
            }
        }
        $this->key = $parts['cleanKey'];
        $this->live_index = LiveStreamTitle::normalizeIndex($this->live_index);
    }
    /**
     * @return string
     */
    public function getKey()
    {
        return $this->key;
    }

    public function getKeyWithIndex($forceIndexIfEnabled = false, $allowOnlineIndex = false)
    {
        if ($forceIndexIfEnabled === true) {
            $this->live_index = LiveStreamTitle::normalizeIndex($this->getIndex($allowOnlineIndex));
        } elseif (!empty($forceIndexIfEnabled)) {
            $index = LiveStreamTitle::normalizeIndex($forceIndexIfEnabled);
            if (!empty($index)) {
                $this->live_index = $index;
            }
        }
        return Live::getLiveKeyFromRequest($this->key, $this->live_index, $this->playlists_id_live);
    }

    public function getIndex($allowOnlineIndex = false)
    {
        global $global;
        $objLive = AVideoPlugin::getDataObject("Live");
        $live_index = '';
        if (!empty($objLive->allowMultipleLivesPerUser)) {
            if (empty($allowOnlineIndex) && empty($global['getLatestValidNotOnlineLiveIndexRequested'])) {
                $global['getLatestValidNotOnlineLiveIndexRequested'] = 1;
                $live_index = Live::getLatestValidNotOnlineLiveIndex($this->key);
                $global['getLatestValidNotOnlineLiveIndexRequested'] = 0;
            } else {
                $live_index = LiveTransmitionHistory::getLatestIndexFromKey($this->key);
            }
        }
        return $live_index;
    }

    public function getLive_servers_id()
    {
        return $this->live_servers_id;
    }

    public function getLive_index()
    {
        return $this->live_index;
    }

    public function getPlaylists_id_live()
    {
        return $this->playlists_id_live;
    }

    public function getURL()
    {
        global $global;
        $lt = LiveTransmition::getFromKey($this->key);
        if (empty($lt)) {
            return false;
        }
        $user = new User($lt['users_id']);
        $channelName = $user->getChannelName();
        if (empty($channelName)) {
            return false;
        }

        $url = "{$global['webSiteRootURL']}live/{$this->live_servers_id}/" . urlencode($channelName);

        if (!empty($this->live_schedule)) {
            $url .= "/ls/{$this->live_schedule}";
        }

        if (!empty($this->live_index)) {
            $url .= '/' . urlencode($this->live_index);
        }

        if (!empty($this->playlists_id_live)) {
            $url = addQueryStringParameter($url, 'playlists_id_live', $this->playlists_id_live);
        }

        return $url;
    }

    public function getURLEmbed()
    {
        $url = $this->getURL();
        return addQueryStringParameter($url, 'embed', 1);
    }

    public function getM3U8($doNotProtect = false, $allowOnlineIndex = false, $ignoreCDN = false)
    {
        global $global;
        $o = AVideoPlugin::getObjectData("Live");
        $uuid = $this->getKeyWithIndex($allowOnlineIndex, $allowOnlineIndex);
        //_error_log("Live:getM3U8($doNotProtect , $allowOnlineIndex e, $ignoreCDN) $uuid ($allowOnlineIndex");
        $playerServer = Live::getPlayerServer($ignoreCDN, $this->live_servers_id);
        if (!empty($o->useLiveServers) && !empty($this->live_servers_id)) {
            $liveServer = new Live_servers($this->live_servers_id);
            if ($liveServer->getStats_url()) {
                // Server-specific settings must not change the cached defaults for the next stream.
                $o = clone $o;
                $o->protectLive = $liveServer->getProtectLive();
                $o->useAadaptiveMode = $liveServer->getUseAadaptiveMode();
            }
        }

        $playerServer = addLastSlash($playerServer);
        if ($playerServer == 'http://avideo:8080/live/') {
            $dockerVars = getDockerVars();
            $playerServer = "https://{$dockerVars->SERVER_NAME}:{$dockerVars->NGINX_HTTPS_PORT}/live/";
            //_error_log("getM3U8($doNotProtect, $allowOnlineIndex, $ignoreCDN) {$playerServer} ".__LINE__);
        }
        // SECURITY REVIEW (2026-10-06): reported as "PPV/private live bypass: raw HLS URL is unauthenticated and shareable when
        // protectLive=false" — NOT a vulnerability / DO NOT FIX. The URL is only rendered after the page-level checks
        // (userCanSeeTransmition() + PayPerViewLive::getModeYouTubeLive() in the live/embed pages), so only an authorized viewer
        // ever obtains it; sharing it is link-sharing by that viewer. Media-layer HLS on the live server is unauthenticated by
        // design (see the SECURITY REVIEW in deploy/nginx/nginx.conf), and even with protectLive m3u8.php rewrites segments to
        // absolute media-server URLs. protectLive stays opt-in because it breaks external m3u8 consumers (see its helper text).
        if ($o->protectLive && empty($doNotProtect)) {
            $url = "{$global['webSiteRootURL']}plugin/Live/m3u8.php?live_servers_id={$this->live_servers_id}&uuid=" . Live::getPlaybackToken($uuid);
            //_error_log("getM3U8($doNotProtect, $allowOnlineIndex, $ignoreCDN) ".__LINE__." {$url}");
        } elseif ($o->useAadaptiveMode) {
            $url = $playerServer . "{$uuid}.m3u8";
            //_error_log("getM3U8($doNotProtect, $allowOnlineIndex, $ignoreCDN) ".__LINE__." {$url}");
        } else {
            $url = $playerServer . "{$uuid}/index.m3u8";
            //_error_log("getM3U8($doNotProtect, $allowOnlineIndex, $ignoreCDN) {$playerServer} ".__LINE__." {$url}");
        }
        return $url;
    }

    public function getOnlineM3U8($users_id, $doNotProtect = false)
    {
        $li = $this->live_index;
        if (empty($this->live_index)) {
            $online = Live::getFirstLiveOnlineFromKey($this->key);
            if (!empty($online)) {
                $parameters = Live::getLiveParametersFromKey($online['key']);
                //var_dump($parameters, $this->live_index, $li, $online);exit;
            } else {
                $key = Live::getLatestKeyFromUser($users_id);
                $parameters = Live::getLiveParametersFromKey($key);
            }
            $this->live_index = $parameters['live_index'];
        }
        $m3u8 = $this->getM3U8($doNotProtect, true);
        $this->live_index = $li;
        return $m3u8;
    }

    public function getRTMPLink($forceIndex = false)
    {
        $key = $this->getKeyWithIndex(true);
        if (!empty($forceIndex)) {
            // make sure the key is unique
            $parts = explode('-', $key);
            $key = $parts[0] . "-{$forceIndex}";
        }
        $url = addLastSlash($this->getRTMPLinkWithOutKey()) . $key;
        //_error_log("getRTMPLink: {$url}");
        return $url;
    }

    public function getRTMPLinkWithOutKey($short = true)
    {
        if (empty($this->key)) {
            return '';
        }
        $lt = LiveTransmition::getFromKey($this->key);
        if (!is_array($lt)) {
            //_error_log('getRTMPLinkWithOutKey error ' . json_encode(array($this->key, $lt, debug_backtrace())));

            return '';
        }
        return Live::getServerURL($this->key, $lt['users_id'], $short);
    }
}
