<?php
use OpenApi\Attributes as OA;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/AVideoPlugin.php';
class YouPHPFlix2 extends PluginAbstract
{
    const PAGE_DOTS_ALIGN_LEFT = 'left';
    const PAGE_DOTS_ALIGN_CENTER = 'center';
    const PAGE_DOTS_ALIGN_RIGHT = 'right';

    public function getPluginDependencies() {
        return array(
            PluginDependency::create('VideoTags', 'Optional video tags shown on Flix-mode listings', false),
            PluginDependency::create('PlayLists', 'Optional playlist-based Flix sections', false),
            PluginDependency::create('PayPerView', 'Optional PPV-gated content indicator', false),
        );
    }

    public function getTags()
    {
        return array(
            PluginTags::$NETFLIX,
            PluginTags::$FREE,
        );
    }
    public function getDescription()
    {
        $txt = "Make the first page looks like a Netflix site";
        $help = "<br><small><a href='https://github.com/WWBN/AVideo/wiki/Configure-a-Netflix-Clone-Page' target='_blank'><i class='fas fa-question-circle'></i> Help</a></small>";
        return $txt . $help;
    }

    public function getName()
    {
        return "YouPHPFlix2";
    }

    public function getUUID()
    {
        return "e3a568e6-ef61-4dcc-aad0-0109e9be8e36";
    }

    public function getPluginVersion()
    {
        return "1.2";
    }

    public function getEmptyDataObject()
    {
        global $global;
        $obj = new stdClass();
        $obj->hidePrivateVideos = false;
        self::addDataObjectHelper('hidePrivateVideos', 'Hide private videos', 'Hide the videos restricted to user groups the visitor is not in. When off, they are listed (with a lock) and only the allowed users can watch them.');
        $obj->pageDots = true;
        self::addDataObjectHelper('pageDots', 'Page dots', 'Show the page indicators (dots) below each carousel.');
        $o = new stdClass();
        $o->type = array(
            self::PAGE_DOTS_ALIGN_LEFT => 'Left',
            self::PAGE_DOTS_ALIGN_CENTER => 'Center',
            self::PAGE_DOTS_ALIGN_RIGHT => 'Right',
        );
        $o->value = self::PAGE_DOTS_ALIGN_RIGHT;
        $obj->pageDotsAlign = $o;
        self::addDataObjectHelper('pageDotsAlign', 'Page dots alignment', 'Where the page indicators are shown below each carousel. In right-to-left languages, left and right are swapped.');
        $obj->Suggested = true;
        self::addDataObjectHelper('Suggested', 'Suggested row', 'Show a row with the videos marked as suggested.');
        $obj->SuggestedCustomTitle = 'Suggested';
        self::addDataObjectHelper('SuggestedCustomTitle', 'Suggested row title', 'Title shown above the suggested row. It is translated when the text exists in the language files.');
        $obj->SuggestedAutoPlay = true;
        self::addDataObjectHelper('SuggestedAutoPlay', 'Slide the suggested row automatically', 'The suggested row moves to the next page every 10 seconds.');
        $obj->PlayList = true;
        self::addDataObjectHelper('PlayList', 'Series and playlists rows', 'Show one row for each series/program (needs the PlayLists plugin).');
        $obj->PlayListAutoPlay = true;
        self::addDataObjectHelper('PlayListAutoPlay', 'Slide the playlist rows automatically', 'The series, Watch Later and Favorites rows move to the next page every 10 seconds.');
        $obj->Favorites = true;
        self::addDataObjectHelper('Favorites', 'Favorites row', 'Show the logged-in user\'s Favorites playlist, when it has videos (needs the PlayLists plugin).');
        $obj->ContinueWatching = true;
        self::addDataObjectHelper('ContinueWatching', 'Continue watching', 'Show signed-in viewers a row of unfinished videos on the home page.');
        $obj->WatchLater = true;
        self::addDataObjectHelper('WatchLater', 'Watch Later row', 'Show the logged-in user\'s Watch Later playlist, when it has videos (needs the PlayLists plugin).');
        $obj->Channels = true;
        self::addDataObjectHelper('Channels', 'Channel rows', 'Show rows with the videos of the most viewed channels.');
        $obj->ChannelsAutoPlay = true;
        self::addDataObjectHelper('ChannelsAutoPlay', 'Slide the channel rows automatically', 'The channel rows move to the next page every 10 seconds.');
        $obj->Trending = true;
        self::addDataObjectHelper('Trending', 'Trending row', 'Show a row with the trending videos.');
        $obj->TrendingCustomTitle = 'Trending';
        self::addDataObjectHelper('TrendingCustomTitle', 'Trending row title', 'Title shown above the trending row.');
        $obj->TrendingAutoPlay = true;
        self::addDataObjectHelper('TrendingAutoPlay', 'Slide the trending row automatically', 'The trending row moves to the next page every 10 seconds.');
        $obj->DateAdded = true;
        self::addDataObjectHelper('DateAdded', 'Newest videos row', 'Show a row with the most recently added videos.');
        $obj->DateAddedCustomTitle = 'Date added (newest)';
        self::addDataObjectHelper('DateAddedCustomTitle', 'Newest videos row title', 'Title shown above the newest videos row.');
        $obj->DateAddedAutoPlay = true;
        self::addDataObjectHelper('DateAddedAutoPlay', 'Slide the newest videos row automatically', 'The newest videos row moves to the next page every 10 seconds.');
        $obj->MostPopular = true;
        self::addDataObjectHelper('MostPopular', 'Most popular row', 'Show a row with the most liked videos.');
        $obj->MostPopularCustomTitle = "Most popular";
        self::addDataObjectHelper('MostPopularCustomTitle', 'Most popular row title', 'Title shown above the most popular row.');
        $obj->MostPopularAutoPlay = true;
        self::addDataObjectHelper('MostPopularAutoPlay', 'Slide the most popular row automatically', 'The most popular row moves to the next page every 10 seconds.');
        $obj->MostWatched = true;
        self::addDataObjectHelper('MostWatched', 'Most watched row', 'Show a row with the videos with the most views.');
        $obj->MostWatchedCustomTitle = 'Most watched';
        self::addDataObjectHelper('MostWatchedCustomTitle', 'Most watched row title', 'Title shown above the most watched row.');
        $obj->MostWatchedAutoPlay = true;
        self::addDataObjectHelper('MostWatchedAutoPlay', 'Slide the most watched row automatically', 'The most watched row moves to the next page every 10 seconds.');
        $obj->SortByName = false;
        self::addDataObjectHelper('SortByName', 'Alphabetical row', 'Show a row with the videos sorted by title.');
        $obj->SortByNameCustomTitle = 'Alphabetical';
        self::addDataObjectHelper('SortByNameCustomTitle', 'Alphabetical row title', 'Title shown above the alphabetical row.');
        $obj->SortByNameAutoPlay = true;
        self::addDataObjectHelper('SortByNameAutoPlay', 'Slide the alphabetical row automatically', 'The alphabetical row moves to the next page every 10 seconds.');
        $obj->Categories = true;
        self::addDataObjectHelper('Categories', 'Category rows', 'Show one row for each category, below the other rows.');
        $obj->CategoriesShowOnlySuggested = false;
        self::addDataObjectHelper('CategoriesShowOnlySuggested', 'Only suggested categories', 'Show rows only for the categories marked as suggested.');
        $obj->CategoriesAutoPlay = true;
        self::addDataObjectHelper('CategoriesAutoPlay', 'Slide the category rows automatically', 'The category rows move to the next page every 10 seconds.');
        $obj->maxVideos = 20;
        self::addDataObjectHelper('maxVideos', 'Videos per row', 'Maximum number of videos loaded in each row.');
        $obj->BigVideo = true;
        self::addDataObjectHelper('BigVideo', 'Featured video at the top', 'Show a large featured video (banner) at the top of the first page.');
        $obj->RemoveBigVideoDescription = false;
        self::addDataObjectHelper('RemoveBigVideoDescription', 'Hide the featured video description', 'Show only the title and buttons over the featured video.');
        $obj->BigVideoPlayIcon = true;
        self::addDataObjectHelper('BigVideoPlayIcon', 'Play icon on the featured video', 'Show a play icon over the featured video image.');
        $obj->BigVideoMarginBottom = "-350px";
        self::addDataObjectHelper('BigVideoMarginBottom', 'Featured video bottom margin', 'Not used anymore.');
        $obj->backgroundRGB = "20,20,20";
        self::addDataObjectHelper('backgroundRGB', 'Background color (RGB)', 'Not used anymore: the colors come from the site theme.');
        $obj->landscapePosters = true;
        self::addDataObjectHelper('landscapePosters', 'Landscape posters', 'Use horizontal images in the rows. When off, the portrait poster of each video is used when it has one.');
        $obj->playVideoOnFullscreen = true;
        self::addDataObjectHelper('playVideoOnFullscreen', 'Open videos in the player-only page', 'Clicking a video opens its embed page (only the player, full window) instead of the normal video page.');
        $obj->playVideoOnFullscreenOnIframe = true;
        self::addDataObjectHelper('playVideoOnFullscreenOnIframe', 'Play videos over the first page', 'Clicking a video plays it in a full-window layer on top of the first page. When on, it takes the place of the option above.');
        $obj->youtubeModeOnFullscreen = false;
        self::addDataObjectHelper('youtubeModeOnFullscreen', 'Full-screen video page layout', 'On devices that allow full screen, the video page uses a full-screen layout with a close button.');
        $obj->paidOnlyLabelOverPoster = false;
        self::addDataObjectHelper('paidOnlyLabelOverPoster', 'Paid-only label over the poster', 'Show the paid-only label on top of the image instead of below it (needs "paidOnlyShowLabels" in CustomizeAdvanced).');
        $obj->titleLabel = true;
        self::addDataObjectHelper('titleLabel', 'Video title on posters', 'Show the video title with each poster in the rows.');
        $obj->titleLabelOverPoster = false;
        self::addDataObjectHelper('titleLabelOverPoster', 'Title over the poster', 'Show the title on top of the image instead of below it.');
        $obj->titleLabelCSS = "";
        self::addDataObjectHelper('titleLabelCSS', 'Title CSS', 'CSS declarations added to the poster titles, for example: font-size: 14px; color: #fff;');
        $obj->hidePlayButtonIfCannotWatch = false;
        self::addDataObjectHelper('hidePlayButtonIfCannotWatch', 'Hide the play button when the video cannot be watched', 'Visitors who cannot watch a video (for example, paid or restricted content) do not see its play button.');
        $obj->doNotShowSeriesInfoOnMainPage = false;
        self::addDataObjectHelper('doNotShowSeriesInfoOnMainPage', 'Hide series details', 'Do not show the series title and details when a series is opened in a row.');
        $obj->useGalleryModeOnCategory = true;
        self::addDataObjectHelper('useGalleryModeOnCategory', 'Gallery layout on category pages', 'Category pages use the Gallery layout (grid) instead of rows.');
        return $obj;
    }

    public static function getDataObjectAdvanced()
    {
        return array(
            'titleLabelCSS',
            'youtubeModeOnFullscreen',
        );
    }

    public static function getDataObjectDeprecated()
    {
        return array(
            'BigVideoMarginBottom',
            'backgroundRGB',
        );
    }

    /**
     * CSS class for the carousel page dots alignment; '' keeps the default (right) alignment.
     */
    public static function getPageDotsAlignClass($obj)
    {
        $align = '';
        if (!empty($obj->pageDotsAlign) && is_object($obj->pageDotsAlign) && isset($obj->pageDotsAlign->value)) {
            $align = $obj->pageDotsAlign->value;
        }
        if ($align === self::PAGE_DOTS_ALIGN_LEFT || $align === self::PAGE_DOTS_ALIGN_CENTER) {
            return 'flix-page-dots-' . $align;
        }
        return '';
    }

    public function getHelp()
    {
        if (User::isAdmin()) {
            return "<h2 id='YouPHPFlix help'>YouPHPFlix options (admin)</h2><table class='table'><thead><th>Option-name</th><th>Default</th><th>Description</th></thead><tbody><tr><td>DefaultDesign</td><td>checked</td><td>The original style, for each category, one row with the newest videos</td></tr><tr><td>DateAdded,MostPopular,MostWatched,SortByName</td><td>checked,checked,checked,unchecked</td><td>Metacategories</td></tr><tr><td>LiteDesign</td><td>unchecked</td> <td>All categories in one row</td></tr><tr><td>separateAudio</td><td>unchecked</td><td>Create a own row for audio</td></tr></tbody></table>";
        }
        return "";
    }

    public function getFirstPage()
    {
        global $global;

        if (!empty($_REQUEST['catName'])) {
            $obj = $this->getDataObject();
            if ($obj->useGalleryModeOnCategory) {
                return $global['systemRootPath'] . 'plugin/Gallery/view/modeGallery.php';
            }
        }

        return $global['systemRootPath'] . 'plugin/YouPHPFlix2/view/modeFlix.php';
    }

    public function getHeadCode()
    {
        global $global, $isEmbed;
        $obj = $this->getDataObject();
        $baseName = basename($_SERVER["SCRIPT_FILENAME"]);
        if ($baseName == 'channel.php') {
            return "";
        }
        $css = "";
        //$css .= "<link href=\"".getCDN()."view/css/custom/".$obj->theme.".css\" rel=\"stylesheet\" type=\"text/css\"/>";
        $css .= "<link href=\"" . getURL("plugin/YouPHPFlix2/view/css/style.css") . "\" rel=\"stylesheet\" type=\"text/css\"/>";
        if (!empty($obj->youtubeModeOnFullscreen) && canFullScreen()) {
            $isEmbed = 1;
            $css .= '<link href="' . getCDN() . 'plugin/YouPHPFlix2/view/css/fullscreen.css" rel="stylesheet" type="text/css"/>';
            $css .= '<style>.container-fluid {overflow: visible;padding: 0;}#mvideo{padding: 0 !important; position: absolute; top: 0;}</style>';
            $css .= '<style>body.fullScreen{overflow: hidden;}</style>';
        }
        return $css;
    }

    static function getLinkToVideo($videos_id, $ignoreEmbed = false)
    {
        $obj = AVideoPlugin::getObjectData("YouPHPFlix2");
        $link = Video::getLinkToVideo($videos_id);
        if (!empty($obj->playVideoOnFullscreen)) {
            if (!Video::isSerie($videos_id) && empty($ignoreEmbed)) {
                $link = parseVideos($link, 1, 0, 0, 0, 1);
            }
        }
        return $link;
    }

    public function getFooterCode()
    {
        $obj = $this->getDataObject();
        global $global;

        $js = '';

        if (!empty($obj->playVideoOnFullscreenOnIframe) && !isSerie()) {
            $js .= '<script>$(function () { if(typeof linksToFullscreen === \'function\'){ linksToFullscreen(\'a.galleryLink\'); } });</script>';
            $js .= '<script>var playVideoOnFullscreen = 1;</script>';
        } else
        if (!empty($obj->playVideoOnFullscreen) && !isSerie()) {
            $js .= '<script>$(function () { if(typeof linksToEmbed === \'function\'){ linksToEmbed(\'a.galleryLink\'); } });</script>';
            $js .= '<script>var playVideoOnFullscreen = 2;</script>';
        } else {
            $js .= '<script>var playVideoOnFullscreen = false;</script>';
        }
        if(!empty($global['channelToYouPHPFlix2'])){
            $js .= '<script src="' . getURL('plugin/YouPHPFlix2/view/js/addChannel.js') . '"></script>';
        }
        $js .= '<script src="' . getURL('plugin/YouPHPFlix2/view/js/fullscreen.js') . '"></script>';
        return $js;
    }

    /**
     * @param string $parameters
     * This will return the configuration of the first page, also the URL to retreive the videos list from each section
     * @example {webSiteRootURL}plugin/API/{getOrSet}.json.php?APIPlugin={APIPlugin}&APIName={APIName}
     * @return \ApiObject
     */
    #[OA\Get(
        path: "/api/YouPHPFlix2/firstPage",
        summary: 'Get homepage sections and their corresponding video list endpoints',
        description: 'Returns configuration for the first page from the YouPHPFlix2 plugin, including sections like Suggested, Trending, Channels, Playlists, etc. Each section includes an endpoint to fetch related videos.',
        tags: ['YouPHPFlix2'],
        security: [['APISecret' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Returns a list of sections for the homepage, each with a video list endpoint',
                content: new OA\JsonContent(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'error',
                            type: 'boolean',
                            example: false
                        ),
                        new OA\Property(
                            property: 'msg',
                            type: 'string',
                            example: ''
                        ),
                        new OA\Property(
                            property: 'response',
                            type: 'object',
                            properties: [
                                new OA\Property(
                                    property: 'sections',
                                    type: 'array',
                                    items: new OA\Items(
                                        type: 'object',
                                        properties: [
                                            new OA\Property(property: 'name', type: 'string', example: 'Suggested'),
                                            new OA\Property(property: 'title', type: 'string', example: 'Suggested Videos'),
                                            new OA\Property(property: 'endpoint', type: 'string', example: 'https://yourdomain.com/plugin/API/get.json.php?APIName=video&sort[suggested]=1'),
                                            new OA\Property(property: 'totalRows', type: 'integer', example: 20)
                                        ]
                                    )
                                ),
                                new OA\Property(property: 'countSections', type: 'integer', example: 6),
                                new OA\Property(property: 'countVideos', type: 'integer', example: 120),
                                new OA\Property(property: 'responseTime', type: 'number', format: 'float', example: 0.201),
                                new OA\Property(property: 'responseCacheTime', type: 'number', format: 'float', nullable: true)
                            ]
                        )
                    ]
                )
            )
        ]
    )]

    static function API_get_firstPage($parameters)
    {
        global $global;
        $start = microtime(true);
        $cacheName = 'YouPHPFlix2_API_get_firstPage_videoPassword_v1_nextVideo_v1_playbackAccess_v1_' . md5(json_encode($parameters)).'_'.getVideoListVisibilityCacheKey(true);
        $object = ObjectYPT::getCacheGlobal($cacheName, 3600); // 1 hour
        if (empty($object)) {
            $obj = AVideoPlugin::getObjectData("YouPHPFlix2");

            $response = new stdClass();
            $response->type = 'Flix';
            $response->sections = array();
            $countSections = 0;
            $countVideos = 0;

            $rowCount = intval($obj->maxVideos);
            if ($obj->Suggested) {
                $countSections++;
                $title = __("Suggested");
                $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&sort[suggested]=1";
                $section = new SectionFirstPage('Suggested', $title, $endpoint, $rowCount);
                $countVideos += $section->totalRows;
                $response->sections[] = $section;
            }
            if ($obj->Channels) {
                $users_id_array = VideoStatistic::getUsersIDFromChannelsWithMoreViews();
                $channels = Channel::getChannels(true, "u.id, '" . implode(",", $users_id_array) . "'");
                if (!empty($channels)) {
                    $countSections++;
                    foreach ($channels as $channel) {
                        $title = $channel["channelName"];
                        $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&channelName={$title}";
                        $section = new SectionFirstPage('Channel', $title, $endpoint, $rowCount);
                        $countVideos += $section->totalRows;
                        $response->sections[] = $section;
                    }
                }
            }
            if ($obj->PlayList) {
                $plObj = AVideoPlugin::getDataObjectIfEnabled('PlayLists');
                if (!empty($plObj)) {
                    $programs = Video::getAllVideos(Video::SORT_TYPE_VIEWABLENOTUNLISTED, false, !isToHidePrivateVideos(), array(), false, false, true, false, true);
                    cleanSearchVar();
                    if (!empty($programs)) {
                        $countSections++;
                        foreach ($programs as $serie) {
                            $title = $channel["channelName"];
                            $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video_from_program&playlists_id={$serie['serie_playlists_id']}";
                            $section = new SectionFirstPage('PlayList', $title, $endpoint, $rowCount);
                            $countVideos += $section->totalRows;
                            $response->sections[] = $section;
                        }
                    }
                    reloadSearchVar();
                }
            }
            if ($obj->Trending) {
                $countSections++;
                $title = __("Trending");
                $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&sort[trending]=1";
                $section = new SectionFirstPage('Trending', $title, $endpoint, $rowCount);
                $countVideos += $section->totalRows;
                $response->sections[] = $section;
            }
            if ($obj->DateAdded) {
                $countSections++;
                $title =  __("Date added");
                $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&sort[created]=asc";
                $section = new SectionFirstPage('DateAdded', $title, $endpoint, $rowCount);
                $countVideos += $section->totalRows;
                $response->sections[] = $section;
            }
            if ($obj->MostPopular) {
                $countSections++;
                $title = __("Most popular");
                $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&sort[likes]=desc";
                $section = new SectionFirstPage('MostPopular', $title, $endpoint, $rowCount);
                $countVideos += $section->totalRows;
                $response->sections[] = $section;
            }
            if ($obj->MostWatched) {
                $countSections++;
                $title = __("Most watched");
                $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&sort[views_count]=desc";
                $section = new SectionFirstPage('MostWatched', $title, $endpoint, $rowCount);
                $countVideos += $section->totalRows;
                $response->sections[] = $section;
            }
            if ($obj->SortByName) {
                $countSections++;
                $title = __("Sort by name");
                $rowCount = intval($obj->SortByNameRowCount);
                $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&sort[name]=asc";
                $section = new SectionFirstPage('SortByName', $title, $endpoint, $rowCount);
                $countVideos += $section->totalRows;
                $response->sections[] = $section;
            }
            if ($obj->Categories) {
                $countSections++;
                cleanSearchVar();
                $categories = Category::getAllCategories(false, true, $obj->CategoriesShowOnlySuggested);
                reloadSearchVar();
                foreach ($categories as $value2) {
                    $type = 'Category';
                    if(!empty($value2['parentId'])){
                        $type = 'SubCategory';
                    }
                    $title = $value2['name'];
                    $endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=video&catName={$value2['clean_name']}";
                    //$endpoint = "{$global['webSiteRootURL']}plugin/API/get.json.php?APIName=category&catName={$value2['clean_name']}";
                    $section = new SectionFirstPage($type, $title, $endpoint, $rowCount);
                    $countVideos += $section->totalRows;
                    $response->sections[] = $section;
                }
            }

            $response->countVideos = $countVideos;
            $response->countSections = $countSections;


            $finish = microtime(true) - $start;
            $response->responseTime = $finish;
            $object = new ApiObject("", false, $response);

            ObjectYPT::setCacheGlobal($cacheName, $object);
        } else {
            $finish = microtime(true) - $start;
            $object->response->responseCacheTime = $finish;
        }
        return $object;
    }


    public static function getAddChannelToYouPHPFlix2Button($users_id)
    {
        global $global, $config;
        $filePath = $global['systemRootPath'] . 'plugin/YouPHPFlix2/buttonChannelToYouPHPFlix2.php';
        $varsArray = array('users_id' => $users_id);
        $button = getIncludeFileContent($filePath, $varsArray);
        return $button;
    }

    public static function setAddChannelToYouPHPFlix2($users_id, $add)
    {
        global $global, $config;
        $users_id = intval($users_id);
        $add = intval($add);

        $obj = AVideoPlugin::getObjectData('YouPHPFlix2');

        $parameterName = "Channel_{$users_id}_";

        if (!empty($add)) {
            $obj->{$parameterName} = true;
            $obj->{"{$parameterName}CustomTitle"} = User::getNameIdentificationById($users_id);
            $obj->{"{$parameterName}Autoplay"} = true;
        } else {
            unset($obj->{$parameterName});
            unset($obj->{"{$parameterName}CustomTitle"});
            unset($obj->{"{$parameterName}Autoplay"});
        }
        return AVideoPlugin::setObjectData('YouPHPFlix2', $obj);
    }

    public static function isChannelToYouPHPFlix2($users_id)
    {
        $obj = AVideoPlugin::getObjectData('YouPHPFlix2');

        $parameterName = "Channel_{$users_id}_";

        return !empty($obj->{$parameterName});
    }
}
