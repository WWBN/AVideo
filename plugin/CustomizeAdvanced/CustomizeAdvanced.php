<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'objects/video.php';

class CustomizeAdvanced extends PluginAbstract {

    public function getPluginDependencies() {
        return array(
            PluginDependency::create('VideoHLS', 'Optional HLS-related advanced customization options', false),
            PluginDependency::create('Scheduler', 'Optional scheduled task customization options', false),
            PluginDependency::create('Subscription', 'Optional subscription-related menu customization', false),
        );
    }

    public function getTags() {
        return array(
            PluginTags::$RECOMMENDED,
            PluginTags::$FREE
        );
    }

    public function getDescription() {
        $txt = "Fine Tuning your AVideo";
        $help = "<br><small><a href='https://github.com/WWBN/AVideo/wiki/Advanced-Customization-Plugin' target='_blank'><i class='fas fa-question-circle'></i> Help</a></small>";
        return $txt . $help;
    }

    public function getName() {
        return "CustomizeAdvanced";
    }

    public function getPluginMenu() {
        return '<button onclick="avideoModalIframeLarge(webSiteRootURL+\'plugin/CustomizeAdvanced/diditConfiguration.php\')" class="btn btn-default btn-sm btn-xs btn-block"><i class="fas fa-id-card"></i> ' . __('Didit age verification setup') . '</button>';
    }

    public function getUUID() {
        return "55a4fa56-8a30-48d4-a0fb-8aa6b3f69033";
    }

    public function getPluginVersion() {
        return "1.2";
    }

    public static function getDataObjectDeprecated() {
        return array(
            'EnableMinifyJS',
            'usePreloadLowResolutionImages',
            'useFFMPEGToGenerateThumbs',
            'makeVideosInactiveAfterEncode',
            'makeVideosUnlistedAfterEncode',
            'embedBackgroundColor',
            );
    }

    public static function getDataObjectExperimental() {
        return array(
            'autoPlayAjax',
        );
    }

    public static function getDataObjectAdvanced() {
        return array(
            'logoMenuBarURL',
            'encoderNetwork',
            'useEncoderNetworkRecomendation',
            'doNotShowEncoderNetwork',
            'doNotShowUploadButton',
            'uploadButtonDropdownIcon',
            'uploadButtonDropdownText',
            'encoderNetworkLabel',
            'doNotShowUploadMP4Button',
            'disablePDFUpload',
            'disableImageUpload',
            'disableZipUpload',
            'disableMP4Upload',
            'disableMP3Upload',
            'uploadMP4ButtonLabel',
            'doNotShowImportMP4Button',
            'importMP4ButtonLabel',
            'doNotShowEncoderButton',
            'encoderButtonLabel',
            'doNotShowEmbedButton',
            'embedButtonLabel',
            'embedCodeTemplate',
            'embedCodeTemplateObject',
            'htmlCodeTemplate',
            'BBCodeTemplate',
            'embedControls',
            'embedAutoplay',
            'embedLoop',
            'embedStartMuted',
            'embedShowinfo',
            'doNotShowEncoderHLS',
            'doNotShowEncoderResolutionLow',
            'doNotShowEncoderResolutionSD',
            'doNotShowEncoderResolutionHD',
            'openEncoderInIFrame',
            'showOnlyEncoderAutomaticResolutions',
            'doNotShowEncoderAutomaticHLS',
            'doNotShowEncoderAutomaticMP4',
            'doNotShowEncoderAutomaticWebm',
            'doNotShowEncoderAutomaticAudio',
            'saveOriginalVideoResolution',
            'doNotShowExtractAudio',
            'doNotShowCreateVideoSpectrum',
            'doNotShowLeftMenuAudioAndVideoButtons',
            'doNotShowWebsiteOnContactForm',
            'doNotUseXsendFile',
            'disableAnimatedGif',
            'doNotShowCreateVideoSpectrum',
            'disableShareAndPlaylist',
            'disableShareOnly',
            'disableEmailSharing',
            'splitBulkEmailSend',
            'commentsMaxLength',
            'commentsNoIndex',
            'disableYoutubePlayerIntegration',
            'utf8Encode',
            'utf8Decode',
            'menuBarHTMLCode',
            'underMenuBarHTMLCode',
            'footerHTMLCode',
            'signInOnRight',
            'signInOnLeft',
            'forceCategory',
            'showCategoryTopImages',
            'disablePlayLink',
            'disableAnimations',
            'disableNavbar',
            'disableNavBarInsideIframe',
            'autoHideNavbar',
            'autoHideNavbarInSeconds',
            'videosCDN',
            'thumbsWidthPortrait',
            'thumbsHeightPortrait',
            'thumbsWidthLandscape',
            'thumbsHeightLandscape',
            'showImageDownloadOption',
            'doNotDisplayCategoryLeftMenu',
            'doNotDisplayCategory',
            'showShareMenuOpenByDefault',
            'doNotShowLeftHomeButton',
            'doNotShowLeftTrendingButton',
            'CategoryLabel',
            'ShowAllVideosOnCategory',
            'hideCategoryVideosCount',
            'categoryLiveCount',
            'hideEditAdvancedFromVideosManager',
            'paidOnlyUsersTellWhatVideoIs',
            'paidOnlyShowLabels',
            'paidOnlyLabel',
            'paidOnlyFreeLabel',
            'removeSubscribeButton',
            'siteMapRowsLimit',
            'siteMapUTF8Fix',
            'showPrivateVideosOnSitemap',
            'disableSiteMapVideoDescription',
            'enableOldPassHashCheck',
            'disableShowMOreLessDescription',
            'disableVideoSwap',
            'makeSwapVideosOnlyForAdmin',
            'videosManegerRowCount',
            'videosListRowCount',
            'videosManegerBulkActionButtons',
            'twitter_site',
            'twitter_player',
            'twitter_summary_large_image',
            'footerStyle',
            'doNotAllowEncoderOverwriteStatus',
            'doNotAllowUpdateVideoId',
            'doNotSaveCacheOnFilesystem',
            'beforeNavbar',
            'trendingOnLastDays',
            'removeVideoList',
            'sortVideoListByDefault',
            'showVideoDownloadedLink',
            'showEllipsisMenuOnVideoItem',
            'showCreationTimeOnVideoItem',
            'showChannelPhotoOnVideoItem',
            'showChannelNameOnVideoItem',
            'canonicalURLType',
            'ffmpegParameters',
            'showHumanTimingOnVideoItem',
            'showHumanTimingOnVideoItemDateFormat'
            );
    }

    public function getEmptyDataObject() {
        global $global, $statusThatTheUserCanUpdate, $advancedCustom;
        $obj = new stdClass();
        $obj->enableVideoModeration = false;
        self::addDataObjectHelper('enableVideoModeration', 'Video moderation', 'When enabled, leaves all videos unpublished. Only the administrator and video moderators have the authority to activate and make these videos public');
        $obj->logoMenuBarURL = "";
        $obj->encoderNetwork = "https://network.wwbn.net/";
        $obj->useEncoderNetworkRecomendation = false;
        $obj->doNotShowEncoderNetwork = true;
        $obj->doNotShowUploadButton = false;
        $obj->uploadButtonDropdownIcon = "fas fa-video";
        $obj->uploadButtonDropdownText = "";
        $obj->encoderNetworkLabel = "";
        $obj->doNotShowUploadMP4Button = true;
        self::addDataObjectHelper('doNotShowUploadMP4Button', 'Disable direct upload', __('Users will not be able to directly upload, only use the encoder'));
        $obj->disablePDFUpload = false;
        $obj->disableImageUpload = false;
        $obj->disableZipUpload = true;
        $obj->disableMP4Upload = false;
        $obj->disableMP3Upload = false;
        $obj->uploadMP4ButtonLabel = "";
        $obj->doNotShowImportMP4Button = true;
        $obj->importMP4ButtonLabel = "";
        $obj->doNotShowEncoderButton = false;
        $obj->encoderButtonLabel = "";
        $obj->showLocalEncoder = true;
        self::addDataObjectHelper('showLocalEncoder', 'Show Local Encoder', 'Show the Local Encoder download page in upload screens and recommend it when URL imports fail. The Web Encoder remains required for AVideo media services.');
        $obj->doNotShowEmbedButton = false;
        $obj->embedBackgroundColor = "white";
        $obj->embedButtonLabel = "";
        $obj->embedCodeTemplate = '<div class="embed-responsive embed-responsive-16by9" style="position: relative;padding-bottom: 56.25% !important;"><iframe width="640" height="360" style="max-width: 100%;max-height: 100%; border:none;position: absolute;top: 0;left: 0;width: 100%; height: 100%;" src="{embedURL}" frameborder="0" '.Video::$iframeAllowAttributes.' scrolling="no" videoLengthInSeconds="{videoLengthInSeconds}">iFrame is not supported!</iframe></div>';
        $obj->embedCodeTemplateObject = '<div class="embed-responsive embed-responsive-16by9"><object width="640" height="360"><param name="movie" value="{embedURL}"></param><param name="allowFullScreen" value="true"></param><param name="allowscriptaccess" value="always"></param><embed src="{embedURL}" allowscriptaccess="always" allowfullscreen="true" width="640" height="360"></embed></object></div>';
        $obj->htmlCodeTemplate = '<a href="{permaLink}"><img src="{imgSRC}">{title}</a>';
        $obj->BBCodeTemplate = '[url={permaLink}][img]{imgSRC}[/img]{title}[/url]';

        $o = new stdClass();
        $o->type = array(-1 => __("Basic Controls"), 0 => __("No Controls"), 1 => __("All controls"));
        $o->value = 1;
        $obj->embedControls = $o;
        $obj->embedAutoplay = false;
        $obj->embedLoop = false;
        $obj->embedStartMuted = false;
        $obj->embedShowinfo = true;

        $obj->doNotShowEncoderHLS = false;
        $obj->doNotShowEncoderResolutionLow = false;
        $obj->doNotShowEncoderResolutionSD = false;
        $obj->doNotShowEncoderResolutionHD = false;
        $obj->openEncoderInIFrame = false;
        $obj->showOnlyEncoderAutomaticResolutions = true;
        $obj->doNotShowEncoderAutomaticHLS = false;
        $obj->doNotShowEncoderAutomaticMP4 = false;
        $obj->doNotShowEncoderAutomaticWebm = false;
        $obj->doNotShowEncoderAutomaticAudio = false;

        $o = new stdClass();
        $o->type = array(0 => __('Disabled'), 240 => __('Max 240p'), 360 => __('Max 360p'), 480 => __('Max 480p'), 540 => __('Max 540p'), 720 => __('Max 720p'), 1080 => __('Max 1080p'), 1440 => __('Max 1440p'), 2160 => __('Max 2160p'));
        $o->value = 0;
        $obj->singleResolution = $o;
        self::addDataObjectHelper(
            'singleResolution',
            'Save MP4 videos in a single resolution',
            'Select the maximum resolution to save each video. Videos will not be upscaled to higher resolutions (Must enable automatic resolutions)'
        );
        $obj->saveOriginalVideoResolution = false;
        self::addDataObjectHelper('saveOriginalVideoResolution', 'Save the original video resolution', 'This option will make your encoder at the end trancode the video into the original format resolution');
        $obj->doNotShowExtractAudio = false;
        $obj->doNotShowCreateVideoSpectrum = false;
        $obj->doNotShowLeftMenuAudioAndVideoButtons = false;
        $obj->doNotShowWebsiteOnContactForm = false;
        $obj->doNotUseXsendFile = false;
        $obj->makeVideosInactiveAfterEncode = false;
        $obj->makeVideosUnlistedAfterEncode = false;

        $o = new stdClass();
        $o->type = array();
        if(empty($statusThatTheUserCanUpdate)){
            $statusThatTheUserCanUpdate = array();
        }
        foreach ($statusThatTheUserCanUpdate as $value) {
            $statusIndex = $value[0];
            $statusColor = $value[1];
            $o->type[$statusIndex] = Video::$statusDesc[$statusIndex];
        }

        $dbObject = PluginAbstract::getObjectDataFromDatabase($this->getUUID());

        if (!empty($dbObject->makeVideosInactiveAfterEncode)) {
            $o->value = Video::STATUS_INACTIVE;
        } elseif (!empty($dbObject->makeVideosUnlistedAfterEncode)) {
            $o->value = Video::STATUS_UNLISTED;
        }else{
            $o->value = Video::STATUS_ACTIVE;
        }
        $obj->defaultVideoStatus = $o;
        self::addDataObjectHelper('defaultVideoStatus', 'Default video status', 'When you submit a video that will be the default status');

        $obj->usePermalinks = false;
        self::addDataObjectHelper('usePermalinks', 'Do not show video title on URL', 'This option is not good for SEO, but makes the URL clear');

        $o = new stdClass();
        $o->type = array(0 => 'Short URL', 1 => 'URL+Channel Name', 2 => 'URL+Channel+Title');
        $o->value = 1;
        $obj->canonicalURLType = $o;

        $obj->disableAnimatedGif = false;
        $obj->removeBrowserChannelLinkFromMenu = false;
        $obj->removeBrowserChannelPerGroupLinkFromMenu = true;
        $obj->browserChannelPerGroupLinkFromMenuLabel = 'Channels by Group';
        $obj->EnableMinifyJS = false;
        $obj->disableShareAndPlaylist = false;
        $obj->disableShareOnly = false;
        $obj->disableEmailSharing = false;
        $obj->splitBulkEmailSend = 50;
        $obj->disableComments = false;
        $obj->commentsMaxLength = 200;
        $obj->commentsNoIndex = false;
        $obj->disableYoutubePlayerIntegration = false;
        $obj->utf8Encode = false;
        $obj->utf8Decode = false;
        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "";
        $obj->menuBarHTMLCode = $o;
        $o->type = "textarea";
        $o->value = "";
        $obj->underMenuBarHTMLCode = $o;
        $o->type = "textarea";
        $o->value = "";
        $obj->footerHTMLCode = $o;
        $obj->signInOnRight = true;
        $obj->signInOnLeft = true;
        $obj->forceCategory = false;
        $obj->showCategoryTopImages = true;
        $obj->autoPlayAjax = false;

        $plugins = Plugin::getAllEnabled();
        //import external plugins configuration options
        foreach ($plugins as $value) {
            $p = AVideoPlugin::loadPlugin($value['dirName']);
            if (is_object($p)) {
                $foreginObjects = $p->getCustomizeAdvancedOptions();
                if ($foreginObjects) {
                    foreach ($foreginObjects as $optionName => $defaultValue)
                        $obj->{$optionName} = $defaultValue;
                }
            }
        }

        $obj->disableInstallPWAButton = false;
        $obj->disablePlayLink = false;
        $obj->disableHelpLeftMenu = false;
        $obj->disableAboutLeftMenu = false;
        $obj->disableContactLeftMenu = false;
        $obj->disableAnimations = false;
        $obj->disableNavbar = false;
        $obj->disableNavBarInsideIframe = true;
        $obj->autoHideNavbar = true;
        $obj->autoHideNavbarInSeconds = 0;
        $obj->videosCDN = "";
        $obj->useFFMPEGToGenerateThumbs = false;
        $obj->thumbsWidthPortrait = 170;
        $obj->thumbsHeightPortrait = 250;
        $obj->thumbsWidthLandscape = 640;
        $obj->thumbsHeightLandscape = 360;
        $obj->usePreloadLowResolutionImages = false;
        $obj->showImageDownloadOption = false;
        $obj->doNotDisplayViews = false;
        $obj->doNotDisplayLikes = false;
        $obj->doNotDisplayCategoryLeftMenu = false;
        $obj->doNotDisplayCategory = false;
        $obj->doNotDisplayGroupsTags = false;
        $obj->doNotDisplayPluginsTags = false;
        $obj->showNotRatedLabel = false;
        $obj->showShareMenuOpenByDefault = false;
        $obj->showEllipsisMenuOnVideoItem = true;
        $obj->showCreationTimeOnVideoItem = true;
        $obj->showChannelPhotoOnVideoItem = true;
        $obj->showChannelNameOnVideoItem = true;
        /**
         * @var mixed[] $global
         */
        foreach ($global['social_medias'] as $key => $value) {
            eval("\$obj->showShareButton_{$key} = true;");
        }

        $obj->askRRatingConfirmationBeforePlay_G = false;
        $obj->askRRatingConfirmationBeforePlay_PG = false;
        $obj->askRRatingConfirmationBeforePlay_PG13 = false;
        $obj->askRRatingConfirmationBeforePlay_R = false;
        $obj->askRRatingConfirmationBeforePlay_NC17 = true;
        $obj->askRRatingConfirmationBeforePlay_MA = true;
        $obj->filterRRating = false;

        require_once $global['systemRootPath'] . 'objects/AgeVerification.php';
        $o = new stdClass();
        $o->type = AgeVerification::getModes();
        $o->value = AgeVerification::MODE_DISABLED;
        $obj->ageVerificationMode = $o;
        self::addDataObjectHelper('ageVerificationMode', 'Age verification', 'Ask viewers to confirm their age before they watch. "Only in the categories marked as age-restricted" keeps those categories and their videos on the home page, searches and menus, with blurred thumbnails and no preview animation until the viewer is verified; the API leaves them out of its lists unless the app asks for them (ignoreAgeVerification). Mark a category in Categories > Edit > Meta Data. "Whole site" covers every page with the age check.');

        $o = new stdClass();
        $o->type = AgeVerification::getMethods();
        $o->value = AgeVerification::METHOD_BIRTHDATE;
        $obj->ageVerificationMethod = $o;
        self::addDataObjectHelper('ageVerificationMethod', 'Age verification method', 'Date of birth: the viewer selects day, month and year. Confirmation button: the viewer clicks "I am 18 or older". Sign in: the viewer must sign in and have a birth date in the profile. A signed-in viewer with a birth date in the profile is always checked with that date. These are self-declarations; some countries require a real identity check for adult content.');

        $obj->ageVerificationDiditEnabled = false;
        self::addDataObjectHelper('ageVerificationDiditEnabled', 'Use Didit age verification', 'Replaces the native age check. Viewers must sign in, then verify a government-issued ID with Didit. Profile birth dates and old browser confirmations do not unlock Didit mode. Configure the API key and workflow before enabling. Age verification must also be set to Whole site or restricted categories.');
        $obj->ageVerificationDiditAPIKey = (object) ['type' => 'encrypted', 'value' => ''];
        self::addDataObjectHelper('ageVerificationDiditAPIKey', 'Sandbox API key', 'Keep this Sandbox key saved for testing. Required: Sessions Write and Decisions Read. Optional Webhooks Write enables automatic webhook setup. Never use Sandbox approvals to admit real visitors.');
        $obj->ageVerificationDiditWorkflow = '';
        self::addDataObjectHelper('ageVerificationDiditWorkflow', 'Sandbox workflow ID', 'Copy the Sandbox workflow UUID. Require ID verification and minimum age 18 or your higher site minimum. Return the date of birth; withhold unnecessary identity fields.');
        $obj->ageVerificationDiditWebhookSecret = (object) ['type' => 'encrypted', 'value' => ''];
        self::addDataObjectHelper('ageVerificationDiditWebhookSecret', 'Sandbox webhook signing secret', 'Use the Sandbox destination signing secret, not the API key. Automatic setup saves it encrypted.');
        $obj->ageVerificationDiditLiveAPIKey = (object) ['type' => 'encrypted', 'value' => ''];
        self::addDataObjectHelper('ageVerificationDiditLiveAPIKey', 'Live API key', 'Stored separately from Sandbox. Required: Sessions Write and Decisions Read. Add Webhooks Write only if you want automatic webhook setup. This key is never sent to viewers.');
        $obj->ageVerificationDiditLiveWorkflow = '';
        self::addDataObjectHelper('ageVerificationDiditLiveWorkflow', 'Live workflow ID', 'Use a published Live document-verification workflow with the same age policy. A Sandbox workflow cannot be used with a Live key.');
        $obj->ageVerificationDiditLiveWebhookSecret = (object) ['type' => 'encrypted', 'value' => ''];
        self::addDataObjectHelper('ageVerificationDiditLiveWebhookSecret', 'Live webhook signing secret', 'Secret for the Live destination. Automatic setup saves a full returned secret encrypted. Sandbox and Live secrets are independent.');
        $obj->ageVerificationDiditLiveWebhookURL = '';
        self::addDataObjectHelper('ageVerificationDiditLiveWebhookURL', 'Live webhook URL', 'Public HTTPS address of the site that will process Live results, ending in /plugin/CustomizeAdvanced/diditWebhook.php. Leave blank to use this site. Save before automatic setup.');
        $obj->ageVerificationDiditSandbox = true;
        self::addDataObjectHelper('ageVerificationDiditSandbox', 'Use Sandbox for age checks', 'On: use the saved Sandbox credentials. Off: use the separately saved Live credentials. Switching never deletes either key. Keep On during local tests; complete the deployment review before using Live.');

        $obj->ageVerificationMinimumAge = AgeVerification::DEFAULT_MINIMUM_AGE;
        self::addDataObjectHelper('ageVerificationMinimumAge', 'Age verification minimum age', 'Minimum age, in years, to view the age-restricted content');

        $obj->ageVerificationRememberDays = AgeVerification::DEFAULT_REMEMBER_DAYS;
        self::addDataObjectHelper('ageVerificationRememberDays', 'Remember the age verification for (days)', 'Native mode remembers the browser answer for this many days; 0 uses a browser-session cookie. Completed Didit approvals are saved permanently to the user account and work across browsers and devices without periodic paid checks. This duration still applies when a Didit check shows an age below the minimum (at least one day; afterwards the viewer can check again, for example after a birthday). An unreadable or invalid ID can be retried after one minute, with at most three checks per account in 24 hours. The duration remains part of the existing verification policy. Documents and selfies are never stored by AVideo.');

        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "";
        $obj->ageVerificationMessage = $o;
        self::addDataObjectHelper('ageVerificationMessage', 'Age verification message', 'Text shown on the age check. Leave it empty to use the default text');

        $obj->ageVerificationExitURL = "";
        self::addDataObjectHelper('ageVerificationExitURL', 'Age verification exit URL', 'Where the Leave button goes (https://...). Empty: your home page, or google.com when the whole site is age-restricted');

        $obj->doNotShowLeftHomeButton = false;
        $obj->doNotShowLeftTrendingButton = false;

        $obj->CategoryLabel = "Categories";
        $obj->CategoryShowOnlySuggested = false;
        $obj->ShowAllVideosOnCategory = false;
        $obj->hideCategoryVideosCount = false;
        $obj->hideEditAdvancedFromVideosManager = false;
        $obj->categoryLiveCount = true;

        //ver 7.1
        $obj->paidOnlyUsersTellWhatVideoIs = false;
        self::addDataObjectHelper('paidOnlyUsersTellWhatVideoIs', 'Only Paid Users Can see option', 'This will create an option on videos manager to only let paid users to see this video');

        $obj->paidOnlyShowLabels = false;
        $obj->paidOnlyLabel = "Premium";
        $obj->paidOnlyFreeLabel = "Free";
        $obj->removeSubscribeButton = false;
        $obj->removeThumbsUpAndDown = false;

        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "";
        $obj->videoNotFoundText = $o;
        $obj->siteMapRowsLimit = 100;
        $obj->siteMapUTF8Fix = false;
        $obj->showPrivateVideosOnSitemap = false;
        $obj->disableSiteMapVideoDescription = false;
        $obj->enableOldPassHashCheck = true;
        $obj->disableHTMLDescription = false;
        $obj->disableShowMOreLessDescription = false;
        $obj->disableVideoSwap = false;
        $obj->makeSwapVideosOnlyForAdmin = false;
        $obj->disableCopyEmbed = false;
        $obj->disableDownloadVideosList = false;
        $obj->videosManegerRowCount = "[10, 25, 50, -1]"; //An Array of Integer which will be shown in the dropdown box to choose the row count. Default value is [10, 25, 50, -1]. -1 means all. When passing an Integer value the dropdown box will disapear.
        $obj->videosListRowCount = "[10, 20, 30, 40, 50]"; //An Array of Integer which will be shown in the dropdown box to choose the row count. Default value is [10, 25, 50, -1]. -1 means all. When passing an Integer value the dropdown box will disapear.
        $obj->videosManegerBulkActionButtons = true;

        $parse = parse_url($global['webSiteRootURL']);
        $domain = str_replace(".", "", $parse['host']);
        $obj->twitter_site = "@{$domain}";
        $obj->twitter_player = true;
        $obj->twitter_summary_large_image = false;
        $obj->footerStyle = "position: fixed;bottom: 0;width: 100%;";
        $obj->disableVideoTags = false;
        $obj->doNotAllowEncoderOverwriteStatus = false;
        $obj->doNotAllowUpdateVideoId = false;
        $obj->makeVideosIDHarderToGuess = false;
        self::addDataObjectHelper('makeVideosIDHarderToGuess', 'Make the videos ID harder to guess', 'This will change the videos_id on the URL to a crypted value. this crypt user your $global[salt] (configuration.php), so make sure you keep it save in case you need to restore your site, otherwise all the shared links will be lost');

        $o = new stdClass();
        $o->type = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
        $o->value = 0;
        $obj->timeZone = $o;

        $obj->keywords = "AVideo, videos, live, movies";
        $obj->doNotSaveCacheOnFilesystem = false;

        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "Allow: /plugin/Live/?*
Allow: /plugin/PlayLists/*.css
Allow: /plugin/PlayLists/*.js
Allow: /plugin/TopMenu/*.css
Allow: /plugin/TopMenu/*.js
Allow: /plugin/SubtitleSwitcher/*.css
Allow: /plugin/SubtitleSwitcher/*.js
Allow: /plugin/Gallery/*.css
Allow: /plugin/Gallery/*.js
Allow: /plugin/YouPHPFlix2/*.png
Allow: /plugin/Live/*.css
Allow: /plugin/Live/*.js
Allow: /plugin/LiveLink/?*
Allow: /plugin/*.css
Allow: /plugin/*.js
Allow: *.js
Allow: *.css
Disallow: /user
Disallow: /plugin
Disallow: /mvideos
Disallow: /usersGroups
Disallow: /charts
Disallow: /upload
Disallow: /comments
Disallow: /subscribes
Disallow: /update
Disallow: /locale
Disallow: /objects/*
Disallow: /view/*
Disallow: /page/*
Disallow: *?lang=*
Disallow: *&lang=*
Disallow: *handler=search*
Disallow: *action=tagsearch*
";
        $obj->robotsTXT = $o;
        self::addDataObjectHelper('robotsTXT', 'robots.txt file content', 'robots.txt is a plain text file that follows the Robots Exclusion Standard. A robots.txt file consists of one or more rules. Each rule blocks (or allows) access for a given crawler to a specified file path in that website.');

        $o = new stdClass();
        $o->type = "textarea";
        $o->value = "";
        $obj->beforeNavbar = $o;
        self::addDataObjectHelper('beforeNavbar', 'Add some code before the navbar HTML');


        $o = new stdClass();
        $o->type = array(1 => __("1 Day"), 10 => __("10 Days"), 15 => __("15 Days"), 20 => __("20 Days"), 25 => __("25 Days"), 30 => __("30 Days"), 60 => __("60 Days"));
        $o->value = 30;
        $obj->trendingOnLastDays = $o;
        self::addDataObjectHelper('trendingOnLastDays', 'Trending Days', 'For the result of trending videos, use the statistics contained in the last few days');


        $obj->removeVideoList = false;
        $o = new stdClass();
        $o->type = array(
            'titleAZ' => __("Title (A-Z)"),
            'titleZA' => __("Title (Z-A)"),
            'newest' => __("Date added (newest)"),
            'oldest' => __("Date added (oldest)"),
            'popular' => __("Most popular"),
            'views_count' => __("Most watched"),
            'suggested' => __("Suggested"),
            'trending' => __("Trending")
            );
        $o->value = 'newest';
        $obj->sortVideoListByDefault = $o;
        self::addDataObjectHelper('sortVideoListByDefault', 'Sort Video List By Default');

        $obj->showVideoDownloadedLink = false;
        self::addDataObjectHelper('showVideoDownloadedLink', 'Show video Downloaded Link', 'Show the video source URL above the video description');

        $obj->videosForKids = true;


        $obj->autoConvertVideosToMP3 = false;
        $obj->allowDownloadMP3 = true;

        $obj->disableFeeds = false;

        $o = new stdClass();
        $o->type = array(
            'Arts' => __("Arts"),
            'Business' => __("Business"),
            'Comedy' => __("Comedy"),
            'Education' => __("Education"),
            'Fiction' => __("Fiction"),
            'Government' => __("Government"),
            'Health & Fitness' => __("Health & Fitness"),
            'History' => __("History"),
            'Kids & Family' => __("Kids & Family"),
            'Leisure' => __("Leisure"),
            'Music' => __("Music"),
            'News' => __("News"),
            'Religion & Spirituality' => __("Religion & Spirituality"),
            'Science' => __("Science"),
            'Society & Culture' => __("Society & Culture"),
            'Sports' => __("Sports"),
            'Technology' => __("Technology"),
            'True Crime' => __("True Crime"),
            'TV & Film' => __("TV & Film"),
            );
        $o->value = 'Society & Culture';
        $obj->rssItunesCategory = $o;
        self::addDataObjectHelper('rssItunesCategory', 'RSS/Podcast iTunes Category', 'The Apple Podcasts / iTunes category used on the <itunes:category> tag of the RSS feed');

        $obj->ffmpegParameters = "-c:v libx264 -preset veryfast -crf 23 -c:a aac -b:a 128k";
        self::addDataObjectHelper('ffmpegParameters', 'FFmpeg conversion parameters', 'Output options used when FFmpeg converts a video (e.g. HLS to MP4 downloads). Only allowed options separated by spaces are accepted (codecs, preset, crf, bitrates, audio rate/channels, scale, faststart); anything else is rejected and the default profile is used.');

        $obj->showHumanTimingOnVideoItem = true;
        self::addDataObjectHelper('showHumanTimingOnVideoItem', 'Show human timing on video item', 'This will show the time since the video was uploaded in a human readable format, like "2 days ago" instead of the exact date and time');

        $obj->showHumanTimingOnVideoItemDateFormat = "Y-m-d H:i";
        self::addDataObjectHelper('showHumanTimingOnVideoItemDateFormat', 'Show human timing on video item date format', 'This will set the date format for the human timing, you can use any format supported by PHP date function, like "Y-m-d H:i:s"');

        $obj->verifySSLCertificates = false;
        self::addDataObjectHelper('verifySSLCertificates', 'Verify SSL certificates', 'Check the HTTPS/TLS certificates of the Encoder, SMTP server, WordPress login and CloneSite server. Leave it unchecked if any of them uses a self-signed or private certificate. $global[\'verifySSLCertificates\'] in videos/configuration.php overrides this option');

        return $obj;
    }

    static function showDirectUploadButton(){
        global $_showDirectUploadButton;
        if(!isset($_showDirectUploadButton)){
            $obj = AVideoPlugin::getDataObject('CustomizeAdvanced');
            if(empty($obj->doNotShowUploadMP4Button)){
                if(!empty(self::directUploadFiletypes())){
                    $_showDirectUploadButton = true;
                }else{
                    $_showDirectUploadButton = false;
                }
            }else{
                $_showDirectUploadButton = false;
            }
        }
        return $_showDirectUploadButton;
    }

    static function directUploadFiletypes(){
        global $_directUploadFiletypes;
        if(!isset($_directUploadFiletypes)){
            $_directUploadFiletypes = array();
            $obj = AVideoPlugin::getDataObject('CustomizeAdvanced');
            if(empty($obj->disablePDFUpload)){
                $_directUploadFiletypes[] = 'pdf';
            }
            if(empty($obj->disableImageUpload)){
                $_directUploadFiletypes[] = 'images';
            }
            if(empty($obj->disableZipUpload)){
                $_directUploadFiletypes[] = 'zip';
            }
            if(empty($obj->disableMP4Upload)){
                $_directUploadFiletypes[] = 'mp4';
            }
            if(empty($obj->disableMP3Upload)){
                $_directUploadFiletypes[] = 'mp3';
            }
        }
        return $_directUploadFiletypes;
    }

    public function navBar() {
        $obj = $this->getDataObject();
        $str = '';
        if(!emptyHTML($obj->beforeNavbar->value)){
            $str .= $obj->beforeNavbar->value;
        }
        return $str;
    }

    public function getHelp() {
        if (User::isAdmin()) {
            return "<h2 id='CustomizeAdvanced help'>CustomizeAdvanced (admin)</h2><p>" . $this->getDescription() . "</p>";
        }
        return "";
    }

    public function getModeYouTube($videos_id) {
        global $global, $config;

        // Refuse restricted category playback before redirects or conversion work.
        AgeVerification::requireForVideo($videos_id);

        $redirectVideo = self::getRedirectVideo($videos_id);
        //var_dump($redirectVideo);exit;
        if(!empty($redirectVideo) && !empty($redirectVideo->code) && isValidURL($redirectVideo->url) && getSelfURI() !== $redirectVideo->url){
            header("Location: {$redirectVideo->url}", true, $redirectVideo->code);
            exit;
        }

        $obj = $this->getDataObject();

        self::createMP3($videos_id);

        $video = Video::getVideo($videos_id, Video::SORT_TYPE_VIEWABLE, true);
        if (!empty($video['rrating']) && empty($_GET['rrating'])) {
            $suffix = strtoupper(str_replace("-", "", $video['rrating']));
            eval("\$show = \$obj->askRRatingConfirmationBeforePlay_$suffix;");
            if (!empty($show)) {
                include "{$global['systemRootPath']}plugin/CustomizeAdvanced/confirmRating.php";
                exit;
            }
        }
    }

    public function getEmbed($videos_id) {
        return $this->getModeYouTube($videos_id);
    }

    public function getModeYouTubeLive($users_id) {
        AgeVerification::requireForLive($users_id);
    }

    public function getFooterCode() {
        global $global;

        $obj = $this->getDataObject();
        $content = '';
        if ($obj->autoHideNavbar && !isEmbed()) {
            $content .= '<script>$(function () {setTimeout(function(){if(typeof $("#mainNavBar").autoHidingNavbar == "function"){$("#mainNavBar").autoHidingNavbar();}},5000);});</script>';
            $content .= '<script>' . file_get_contents($global['systemRootPath'] . 'plugin/CustomizeAdvanced/autoHideNavbar.js') . '</script>';
        }
        if ($obj->autoHideNavbarInSeconds && !isEmbed()) {
            $content .= '<script>'
                    . 'var autoHidingNavbarTimeoutMiliseconds = ' . intval($obj->autoHideNavbarInSeconds * 1000) . ';'
                    . file_get_contents($global['systemRootPath'] . 'plugin/CustomizeAdvanced/autoHideNavbarInSeconds.js')
                    . '</script>';
        }
        $content .= '<script>iframeAllowAttributes = \''. (Video::$iframeAllowAttributes).'\';</script>';
        $content .= AgeVerification::getSiteOverlayHTML();
        $content .= AgeVerification::getThumbnailGateHTML();
        return $content;
    }

    public static function getLocalEncoderURL() {
        global $global;
        $settings = AVideoPlugin::getDataObjectIfEnabled('CustomizeAdvanced');
        if (empty($settings->showLocalEncoder)) {
            return '';
        }
        return $global['webSiteRootURL'] . 'plugin/CustomizeAdvanced/localEncoder.php';
    }

    public function getUploadMenuButton() {
        if (!User::canUpload()) {
            return '';
        }
        $url = self::getLocalEncoderURL();
        if (empty($url)) {
            return '';
        }
        return '<li><a href="' . htmlspecialchars($url . '#open=1', ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-desktop" aria-hidden="true"></i> ' . __('Use Local Encoder on your computer') . '</a></li>';
    }

    public function getHTMLMenuRight() {
        global $global, $config,$advancedCustom;
        $obj = $this->getDataObject();
        if (!empty($obj->menuBarHTMLCode->value)) {
            echo $obj->menuBarHTMLCode->value;
        }
        if ($obj->filterRRating) {
            include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/menuRight.php';
        }
        if (User::canUpload() && empty($obj->doNotShowUploadButton)) {
            include $global['systemRootPath'] . 'view/include/navbarUpload.php';
        } else {
            include $global['systemRootPath'] . 'view/include/navbarNotUpload.php';
        }
    }

    public function getHTMLMenuLeft() {
        global $global;
        $obj = $this->getDataObject();
        if ($obj->filterRRating) {
            include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/menuLeft.php';
        }
    }

    public static function getVideoWhereClause() {
        $sql = "";
        $obj = AVideoPlugin::getObjectData("CustomizeAdvanced");
        if ($obj->filterRRating && isset($_GET['rrating'])) {
            if ($_GET['rrating'] === "0") {
                $sql .= " AND v.rrating = ''";
            } else if (in_array($_GET['rrating'], Video::$rratingOptions)) {
                $sql .= " AND v.rrating = '{$_GET['rrating']}'";
            }
        }
        return $sql;
    }

    public function getVideosManagerListButton() {
        $btn = "";
        if (User::isAdmin()) {
            $btn = '<button type="button" class="btn btn-default btn-light btn-sm btn-xs btn-block " onclick="updateDiskUsage(\' + row.id + \');" data-row-id="right"  data-toggle="tooltip" data-placement="left" title="' . __("Update disk usage for this media") . '"><i class="fas fa-chart-line"></i> ' . __("Update Disk Usage") . '</button>';
            $btn .= '<button type="button" class="btn btn-default btn-light btn-sm btn-xs btn-block " onclick="removeThumbs(\' + row.id + \');" data-row-id="right"  data-toggle="tooltip" data-placement="left" title="' . __("Remove thumbs for this media") . '"><i class="fas fa-images"></i> ' . __("Remove Thumbs") . '</button>';
        }
        return $btn;
    }

    public function getHeadCode() {
        global $global;
        $obj = $this->getDataObject();

        if ($obj->makeVideosIDHarderToGuess) {
            if (isVideo()) {
                if (!empty($global['makeVideosIDHarderToGuessNotDecrypted'])) {
                    unset($global['makeVideosIDHarderToGuessNotDecrypted']);
                    forbiddenPage(__('Invalid ID'));
                }
            }
        }

        $baseName = basename($_SERVER['REQUEST_URI']);

        $js = "";
        if (empty($obj->autoPlayAjax)) {
            $js .= "<script>var autoPlayAjax=false;</script>";
        } else {
            $js .= "<script>var autoPlayAjax=true;</script>";
        }
        if ($baseName === 'mvideos') {
            $js .= '<script src="'.getURL('plugin/CustomizeAdvanced/mvideo.script.js').'" type="text/javascript"></script>';
        }
        $js .= AgeVerification::getHeadHTML();
        return $js;
    }

    public function onReceiveFile($videos_id) {
        Video::updateFilesize($videos_id);
        return true;
    }

    public function afterNewVideo($videos_id) {
        self::createMP3($videos_id);
        return false;
    }

    public static function createMP3($videos_id){
        $obj = AVideoPlugin::getDataObject('CustomizeAdvanced');
        if($obj->autoConvertVideosToMP3){
            convertVideoToMP3FileIfNotExists($videos_id);
        }
    }

    public static function getManagerVideosAddNew() {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/CustomizeAdvanced/getManagerVideosAddNew.js';
        return file_get_contents($filename);
    }

    public static function getManagerVideosEdit() {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/CustomizeAdvanced/getManagerVideosEdit.js';
        return file_get_contents($filename);
    }

    public static function getManagerVideosEditField($type='Advanced') {
        global $global;
        if($type == 'Advanced'){
            include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/managerVideosEdit.php';
        }else if($type == 'SEO'){
            include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/managerVideosEditSEO.php';
        }
        return '';
    }

    public static function saveVideosAddNew($post, $videos_id) {
        if(isset($post['doNotShowAdsOnThisChannel'])){
            self::setDoNotShowAdsOnChannel($videos_id, !_empty($post['doNotShowAdsOnThisChannel']));
        }
        if(isset($post['doNotShowAdsOnThisVideo'])){
            self::setDoNotShowAds($videos_id, !_empty($post['doNotShowAdsOnThisVideo']));
        }
        if(isset($post['redirectVideoCode'])){
            self::setRedirectVideo($videos_id, @$post['redirectVideoCode'], @$post['redirectVideoURL']);
        }
        if(isset($post['ShortSummary'])){
            self::setShortSummaryAndMetaDescriptionVideo($videos_id,@$post['ShortSummary'], @$post['MetaDescription']);
        }
    }

    public static function setDoNotShowAds($videos_id, $doNotShowAdsOnThisVideo) {
        if (!Permissions::canAdminVideos()) {
            return false;
        }
        $video = new Video('', '', $videos_id, true);
        $externalOptions = _json_decode($video->getExternalOptions());
        if(!isset($externalOptions)){
            $externalOptions = new stdClass();
        }
        $externalOptions->doNotShowAdsOnThisVideo = $doNotShowAdsOnThisVideo;
        $video->setExternalOptions(json_encode($externalOptions));
        return $video->save();
    }

    public static function setDoNotShowAdsOnChannel($videos_id, $doNotShowAdsOnThisChannel) {
        if (!Permissions::canAdminVideos()) {
            return false;
        }
        $video = new Video('', '', $videos_id, true);
        $users_id = $video->getUsers_id();
        $user = new User($users_id);
        return $user->addExternalOptions('doNotShowAdsOnThisChannel', $doNotShowAdsOnThisChannel);
    }

    public static function getDoNotShowAds($videos_id): bool {
        $video = new Video('', '', $videos_id);
        $externalOptions = _json_decode($video->getExternalOptions());
        return !empty($externalOptions->doNotShowAdsOnThisVideo);
    }

    public static function getDoNotShowAdsChannel($videos_id): bool {
        $video = new Video('', '', $videos_id);
        $users_id = $video->getUsers_id();
        $user = new User($users_id);
        $externalOptions = object_to_array(_json_decode(User::decodeExternalOption($user->_getExternalOptions())));
        return !empty($externalOptions['doNotShowAdsOnThisChannel']);
    }

    public static function setRedirectVideo($videos_id, $code, $url) {
        if (!Permissions::canAdminVideos()) {
            return false;
        }
        $video = new Video('', '', $videos_id, true);
        $externalOptions = _json_decode($video->getExternalOptions());
        if(!is_object($externalOptions)){
            $externalOptions = new stdClass();
        }
        $externalOptions->redirectVideo = array('code'=>$code, 'url'=>$url);
        $video->setExternalOptions(json_encode($externalOptions));
        return $video->save();
    }

    public static function getRedirectVideo($videos_id) {
        $video = new Video('', '', $videos_id);
        $externalOptions = _json_decode($video->getExternalOptions());
        return @$externalOptions->redirectVideo;
    }

    public static function setShortSummaryAndMetaDescriptionVideo($videos_id, $ShortSummary, $MetaDescription, $checkUserPermission = true) {
        if ($checkUserPermission && !Video::canEdit($videos_id)) {
            _error_log("setShortSummaryAndMetaDescriptionVideo: User does not have permission to edit video ID {$videos_id}");
            return false;
        }
        if(empty($ShortSummary) && empty($MetaDescription)){
            _error_log("setShortSummaryAndMetaDescriptionVideo: No data to update for video ID {$videos_id}");
            return false;
        }
        $video = new Video('', '', $videos_id, true);
        $externalOptions = _json_decode($video->getExternalOptions());
        if(empty($externalOptions)){
            $externalOptions = new stdClass();
        }
        $externalOptions->SEO = array('ShortSummary'=>$ShortSummary, 'MetaDescription'=>$MetaDescription);
        $video->setExternalOptions(json_encode($externalOptions));
        return $video->save(false, !$checkUserPermission);
    }

    public static function getShortSummaryAndMetaDescriptionVideo($videos_id) {
        $video = new Video('', '', $videos_id);
        $externalOptions = _json_decode($video->getExternalOptions());
        return @$externalOptions->SEO;
    }

    public function showAds($videos_id): bool {
        return !self::getDoNotShowAdsChannel($videos_id) && !self::getDoNotShowAds($videos_id);
    }

    public function getGalleryActionButton($videos_id) {
        global $global;
        include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/actionButtonGallery.php';
    }

    public function getWatchActionButton($videos_id) {
        global $global, $video;
        include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/actionButton.php';
    }

    static function autoConvert()
    {
        global $global;
        $sql = "SELECT * FROM  videos WHERE `type` = '" . Video::$videoTypeVideo . "' ORDER BY id DESC ";
        $res = sqlDAL::readSql($sql, "", [], true);
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        $transferStatus = [];
        $transferStatus[] = Video::STATUS_ACTIVE;
        $transferStatus[] = Video::STATUS_FANS_ONLY;
        $transferStatus[] = Video::STATUS_SCHEDULED_RELEASE_DATE;
        $transferStatus[] = Video::STATUS_UNLISTED;
        $transferStatus[] = Video::STATUS_UNLISTED_BUT_SEARCHABLE;

        if ($res != false) {
            foreach ($fullData as $key => $row) {
                if (in_array($row['status'], $transferStatus)) {
                    $folderPath = "{$global['systemRootPath']}videos/{$row['filename']}/";
                    $mp3 = findMP3File($folderPath);
                    if (!empty($mp3)) {
                        _error_log("CustomizeAdvanced::autoConvert {$row['id']} to MP4 $folderPath");
                        $resp = self::createMP3($row['id']);
                    } else {
                        //_error_log('VideoHLS::autoConvert to MP4 (already converted) '.$row['id']." $mp4");
                    }
                } else {
                    //_error_log("VideoHLS::autoConvert to MP4 (wrong status [{$row['status']}]) ".$row['id']);
                }
            }
        }
    }


    function executeEveryHour() {
        $obj = AVideoPlugin::getDataObject('CustomizeAdvanced');
        if($obj->autoConvertVideosToMP3){
            self::autoConvert();
        }
    }
}

class SocialMedias {

    public $href;
    public $class;
    public $title;
    public $iclass;
    public $img;
    public $onclick;

    function __construct($iclass, $img = '') {
        $this->iclass = $iclass;
        $this->img = $img;
    }

    function getHref() {
        return $this->href;
    }

    function getClass() {
        return $this->class;
    }

    function getTitle() {
        return $this->title;
    }

    function getIclass() {
        return $this->iclass;
    }

    function getImg() {
        return $this->img;
    }

    function getOnclick() {
        return $this->onclick;
    }

    function setHref($href): void {
        $this->href = $href;
    }

    function setClass($class): void {
        $this->class = $class;
    }

    function setTitle($title): void {
        $this->title = $title;
    }

    function setIclass($iclass): void {
        $this->iclass = $iclass;
    }

    function setImg($img): void {
        $this->img = $img;
    }

    function setOnclick($onclick): void {
        $this->onclick = $onclick;
    }

}

$global['social_medias'] = array(
    'Whatsapp' => new SocialMedias('fab fa-whatsapp', ''),
    'Telegram' => new SocialMedias('fab fa-telegram-plane', ''),
    'Facebook' => new SocialMedias('fab fa-facebook-square', ''),
    'Twitter' => new SocialMedias('fa-brands fa-x-twitter', ''),
    'Tumblr' => new SocialMedias('fab fa-tumblr', ''),
    'Pinterest' => new SocialMedias('fab fa-pinterest-p', ''),
    'Reddit' => new SocialMedias('fab fa-reddit-alien', ''),
    'LinkedIn' => new SocialMedias('fab fa-linkedin-in', ''),
    'Wordpress' => new SocialMedias('fab fa-wordpress-simple', ''),
    'Pinboard' => new SocialMedias('fas fa-thumbtack', ''),
    'Gab' => new SocialMedias('', getURL('view/img/social/gab.png')),
    'CloutHub' => new SocialMedias('', getURL('view/img/social/cloutHub.png')),
);
