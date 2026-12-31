<?php
//var_dump($_GET);exit;
global $global, $config, $isEmbed;
$modeYouTubeTime = microtime(true);
$isChannel = 1; // still workaround, for gallery-functions, please let it there.
$isModeYouTube = 1;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}


if(isBot()){
    // timeout will be max 5 seconds
    set_time_limit(5);
    ini_set('max_execution_time', 5);
}


//var_dump(Video::getVideo(73, Video::SORT_TYPE_VIEWABLE, false, false, false, true));
//var_dump(Video::userGroupAndVideoGroupMatch(User::getId(), 73));exit;
//var_dump(Video::getUserGroups());
$TimeLogLimitMY = 0.5;
$timeLogNameMY = TimeLogStart("modeYoutube.php");
//_error_log("modeYoutube: session_id = " . session_id() . " IP = " . getRealIpAddr());
/*
if (useIframe() && !isIframe() && empty($_REQUEST['inMainIframe'])) {
    $paths = getIframePaths();
    //var_dump($paths);exit;
    header('Location: '.$paths['url']);
    exit;
}
 *
 */
//var_dump(__LINE__, __FILE__);exit;

// getVideos_id() resolves clean titles through getVideo(), including its category and media type filters.
if (in_array($_GET['type'] ?? '', ['audio', 'video', 'pdf'], true)) {
    $_SESSION['type'] = $_GET['type'];
} else {
    unset($_SESSION['type']);
}
$catName = $_REQUEST['catName'] ?? '';
$isPlaylistRequest = !empty($_GET['playlist_id']) || !empty($_GET['playlists_id']) || !empty($_GET['playlist_name']);
$ignoreWatchCategory = !empty($catName) && empty($_GET['clean_title']) && ($advancedCustom->forceCategory ?? null) === false
    && !$isPlaylistRequest;
if ($ignoreWatchCategory) {
    $_REQUEST['catName'] = '';
}

// Any way of asking for one video (see .htaccess), also when its id/hash/title resolves to nothing.
$requestedVideoId = $_REQUEST['videos_id'] ?? '';
if ($requestedVideoId === 0) {
    // security.php converts both an empty field and an invalid id to 0. Only check for a blank here.
    $requestedVideoId = filter_input(INPUT_POST, 'videos_id') ?? filter_input(INPUT_GET, 'videos_id') ?? 0;
}
$isVideoRequested = ($_REQUEST['v'] ?? '') !== '' || $requestedVideoId !== '' || ($_REQUEST['videoName'] ?? '') !== '';
$videos_id = getVideos_id(!empty($_REQUEST['playlist_id']));
$isTagPlaylist = !empty($_REQUEST['tags_id']) && isset($_REQUEST['playlist_index']);
if ($videos_id && !$isVideoRequested && !$isPlaylistRequest && !$isTagPlaylist) {
    // On the home page getVideos_id() can mistake /?tv=8 for video 8. Discard that lookup before any playback checks.
    $videos_id = 0;
    setVideos_id($videos_id);
}
// A denied requested video must not turn into a different playable fallback video.
if ($videos_id && !PlaybackAccess::isAllowed($videos_id)) {
    // Shows the plans that grant a required group (or the plain 403) and stops here.
    PlaybackAccess::showUnlockPage($videos_id);
}
// Only the free-with-ads catalog filter (only_for_paid = 0) hides a paid-only title here; without
// that mode the SQL filter is the ordinary user-group check and must stay in place, except for a
// renter of the restricted title (PayPerView allowRentalOfGroupRestrictedVideos), who has no group.
$ignoreGroupForRestrictedTitle = false;
if ($videos_id && PlaybackAccess::isRestricted($videos_id)
    && (Video::allowFreePlayWithAdsIsEnabled() || PlaybackAccess::isAllowedByTitlePurchase($videos_id))) {
    // Resolve the requested title; the existing payment/password checks still run below.
    $video = Video::getVideo($videos_id, Video::SORT_TYPE_VIEWABLE, true, false, false, true);
    $ignoreGroupForRestrictedTitle = true;
}
TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
$playlist_index = 0;
    TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
    require_once $global['systemRootPath'] . 'objects/user.php';
    require_once $global['systemRootPath'] . 'objects/category.php';
    require_once $global['systemRootPath'] . 'objects/subscribe.php';
    require_once $global['systemRootPath'] . 'objects/functions.php';

    $img = ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL);
    $poster =  $img;
    $imgw = 1280;
    $imgh = 720;

    _session_write_close();
    TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
    if (empty($_GET['playlist_id']) && !empty($_GET['playlist_name'])) {
        $_GET['playlist_id'] = $_GET['playlist_name'];
    } else if (empty($_GET['playlist_id']) && !empty($_GET['playlists_id'])) {
        $_GET['playlist_id'] = $_GET['playlists_id'];
    }/*
    else{
        $video_ =  Video::getVideoLight($_GET['videos_id']);
        if(!empty($video_['serie_playlists_id'])){
            $_GET['playlist_id'] = $video_['serie_playlists_id'];
        }
    }*/
    if (!empty($_GET['playlist_id'])) {
        $isSerie = 1;
        $plp = new PlayListPlayer(@$_GET['playlist_id'], @$_GET['playlists_tags_id']);
        $playListData = $plp->getPlayListData();
        //var_dump($_GET['playlist_id'], $_GET['playlists_tags_id'], $playListData, $messagesFromPlayList);exit;
        if (!$plp->canSee()) {
            forbiddenPage(_('You cannot see this playlist') . ' ' . basename(__FILE__));
        }
        $playListData = $plp->getPlayListData();
        //var_dump($playListData);exit;
        if (empty($playListData)) {

            // check if in the playlist there is some media in the playlist_index and reditect it direct to the media
            $video = $plp->getCurrentVideo();
            if (!empty($video)) {
                $url = Video::getURL($video['id']);;
                if (!empty($url)) {
                    header('Location: ' . $url);
                    exit;
                }
            }

            if (empty($messagesFromPlayList)) {
                $messagesFromPlayList = array();
            }
            _error_log(implode(PHP_EOL . "Playlist error: playlist_id={$_GET['playlist_id']}, playlists_tags_id={$_GET['playlists_tags_id']} - ", $messagesFromPlayList));

            $notFoundMessage = PlayLists::getPlaylistNotFoundMessage($_GET['playlist_id']);
            videoNotFound($notFoundMessage);
        }

        $video = $plp->getCurrentVideo();
        if (!empty($video)) {
            // This page renders the original row, not the redacted PlayListElement.
            if (!Video::canViewStatus($video['id'])) {
                videoNotFound('');
            }
            $videos_id = $_getVideos_id = intval($video['id']);
            $playlist_index = $plp->getIndex();
            $videosPlayList = $plp->getVideos();
            $autoPlayVideo = $plp->getNextVideo();
            $playlist_id = $plp->getPlaylists_id();
            //var_dump($video);exit;
        }
    } else {
        $catLink = '';
        if (!empty($catName)) {
            $catLink = "cat/{$catName}/";
        }

        TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
        $attemptLog = []; // Initialize the log tracker
        $lastGetVideoSQL = empty($lastGetVideoSQL) ? '' : $lastGetVideoSQL;
        $videoLookupStart = microtime(true);
        $videoLookupSteps = [];
        $logVideoLookupStep = function ($label, $startTime, $loadedVideo = null) use (&$videoLookupSteps, &$lastGetVideoSQL) {
            $videoLookupSteps[] = [
                'label' => $label,
                'seconds' => round(microtime(true) - $startTime, 4),
                'found' => !empty($loadedVideo['id']),
                'videos_id' => empty($loadedVideo['id']) ? 0 : intval($loadedVideo['id']),
                'sql' => empty($lastGetVideoSQL) ? '' : substr(preg_replace('/\s+/', ' ', $lastGetVideoSQL), 0, 2000),
            ];
        };

        if (empty($video) && !empty($videos_id)) {
            $stepStart = microtime(true);
            $video = Video::getVideo($videos_id, Video::SORT_TYPE_VIEWABLE, false, false, false, true);
            $logVideoLookupStep("Video::getVideo by videos_id={$videos_id}", $stepStart, $video);
            if (!empty($video)) {
                $attemptLog[] = "Video loaded successfully line=" . __LINE__;
            } else {
                $attemptLog[] = "No video found using Video::getVideo with videos_id = $videos_id and show unlisted $lastGetVideoSQL ";
            }
            //var_dump($_GET, $video);exit;
            //var_dump('Line: '.__LINE__, $_REQUEST['v'], $video);exit;
        }

        // Who can edit the requested video also opens it while its status hides it from the others (#10776).
        // Keep the same title's rental exception above. In free-with-ads mode the catalog SQL only filters
        // paid-only titles. Otherwise the editor still needs the visibility group.
        if (empty($video) && $isVideoRequested && !empty($videos_id) && Video::canEdit($videos_id) && Video::canViewStatus($videos_id)) {
            $stepStart = microtime(true);
            $video = Video::getVideo($videos_id, '', $ignoreGroupForRestrictedTitle || Video::allowFreePlayWithAdsIsEnabled(), false, false, true);
            $logVideoLookupStep("Video::getVideo any status for an editor videos_id={$videos_id}", $stepStart, $video);
            $recoverBrokenVideo = !empty($video) && $video['status'] === Video::STATUS_BROKEN_MISSING_FILES;
        }

        // Without a requested video (site home) pick one, never an unlisted one. A requested video that cannot
        // be shown must end in the error/login path below instead of playing a different video.
        $unlistedStatuses = [Video::STATUS_UNLISTED, Video::STATUS_UNLISTED_BUT_SEARCHABLE];
        // Add log details as you attempt to load the video
        if (empty($video) && !$isVideoRequested) {
            $stepStart = microtime(true);
            $video = Video::getVideo("", Video::SORT_TYPE_VIEWABLE, false, false, true, false);
            $logVideoLookupStep("Video::getVideo suggested fallback", $stepStart, $video);
            if (!empty($video)) {
                $attemptLog[] = "Video loaded successfully line=" . __LINE__;
            } else {
                $attemptLog[] = "No video found using Video::getVideo Suggested only $lastGetVideoSQL ";
            }
        }

        if (empty($video) && !$isVideoRequested) {
            $stepStart = microtime(true);
            $video = Video::getVideo("", Video::SORT_TYPE_VIEWABLE);
            if (!empty($video) && in_array($video['status'], $unlistedStatuses, true)) {
                // With a search text the viewable statuses include "unlisted but searchable": try only the listed ones.
                foreach (array_diff(Video::getViewableStatus(), $unlistedStatuses) as $listedStatus) {
                    $video = Video::getVideo("", $listedStatus);
                    if (!empty($video)) {
                        break;
                    }
                }
            }
            $logVideoLookupStep("Video::getVideo any video fallback", $stepStart, $video);
            if (!empty($video)) {
                $attemptLog[] = "Video loaded successfully line=" . __LINE__;
            } else {
                $attemptLog[] = "Fallback attempt using Video::getVideo search all videos  $lastGetVideoSQL";
            }
        }

        if (empty($video)) {
            $stepStart = microtime(true);
            // PayPerView resolves here a title its buyer cannot get through the group SQL. Its Video::getVideo("")
            // finds the requested video by $_GET['v'], which /video/{id} (videos_id) does not have.
            $addRequestedV = $isVideoRequested && !empty($videos_id) && empty($_GET['v']);
            if ($addRequestedV) {
                $hadV = array_key_exists('v', $_GET);
                $previousV = $_GET['v'] ?? null;
                $_GET['v'] = $videos_id;
            }
            try {
                $video = AVideoPlugin::getVideo();
            } finally {
                if ($addRequestedV && $hadV) {
                    $_GET['v'] = $previousV;
                } elseif ($addRequestedV) {
                    unset($_GET['v']);
                }
            }
            if (!$isVideoRequested && !empty($video['id'])) {
                // A plugin may have cached its pick before the video was unlisted.
                $currentStatus = Video::getVideoLight($video['id'], true)['status'] ?? '';
                if (in_array($video['status'] ?? '', $unlistedStatuses, true) || in_array($currentStatus, $unlistedStatuses, true)) {
                    $video = false;
                }
            }
            $logVideoLookupStep("AVideoPlugin::getVideo fallback", $stepStart, $video);
            if (!empty($video)) {
                $attemptLog[] = "Video loaded successfully line=" . __LINE__;
            } else {
                $attemptLog[] = "Not found attempt with AVideoPlugin::getVideo failed.  $lastGetVideoSQL";
            }
        }

        $videoLookupTotal = microtime(true) - $videoLookupStart;
        if ($videoLookupTotal > $TimeLogLimitMY) {
            _error_log("modeYoutube.php slow video lookup total=" . round($videoLookupTotal, 4)
                . " videos_id=" . json_encode($videos_id)
                . " found_id=" . json_encode(empty($video['id']) ? 0 : intval($video['id']))
                . " request=" . json_encode([
                    'v' => @$_GET['v'],
                    'videos_id' => @$_REQUEST['videos_id'],
                    'videoName' => @$_REQUEST['videoName'],
                    'clean_title' => @$_GET['clean_title'],
                    'playlist_id' => @$_GET['playlist_id'],
                    'catName' => @$_REQUEST['catName'],
                    'channelName' => @$_GET['channelName'],
                    'tags_id' => @$_REQUEST['tags_id'],
                    'search' => @$_GET['search'],
                    'videoType' => @$_REQUEST['videoType'],
                ])
                . " steps=" . json_encode($videoLookupSteps),
                AVideoLog::$WARNING);
        }

        TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
        if (!empty($_GET['v']) && (empty($video) || $video['id'] != $_GET['v'])) {
            $video = false;
        }
        if ($isVideoRequested && (empty($video) || $video['id'] != $videos_id)) {
            $video = false;
        }
        if (!empty($video['id'])) {
            // allow users to count a view again in case it is refreshed
            Video::unsetAddView($video['id']);

            // add this because if you change the video category the video was not loading anymore
            $_REQUEST['catName'] = $catName;

            $_GET['isMediaPlaySite'] = $video['id'];
            $obj = new Video("", "", $video['id']);
        }

        $get = ['channelName' => @$_GET['channelName'], 'catName' => @$_REQUEST['catName']];

        $modeYouTubeTimeLog['Code part 1.1'] = microtime(true) - $modeYouTubeTime;
        $modeYouTubeTime = microtime(true);
        if (!empty($video['next_videos_id'])) {
            $modeYouTubeTimeLog['Code part 1.2'] = microtime(true) - $modeYouTubeTime;
            $modeYouTubeTime = microtime(true);
            $autoPlayVideo = Video::getVideo($video['next_videos_id']);
            if (!empty($_GET['debug'])) {
                //var_dump(__FILE__, __LINE__);
            }
        } else {
            $modeYouTubeTimeLog['Code part 1.3'] = microtime(true) - $modeYouTubeTime;
            $modeYouTubeTime = microtime(true);
            $modeYouTubeTimeLog['Code part 1.5'] = microtime(true) - $modeYouTubeTime;
            $modeYouTubeTime = microtime(true);
            if (!empty($video['id'])) {
                //$numRows = Video::getTotalVideos(Video::SORT_TYPE_SUGGESTED, false, false, false, true, true);
                /*
                $autoPlayVideo = Video::getRandom($video['id'], Video::SORT_TYPE_SUGGESTED);
                if(!empty($_GET['debug'])){
                    var_dump(__FILE__, __LINE__, $lastGetVideoSQL, $lastGetTotalVideos);
                }
                */
                if (empty($autoPlayVideo) || empty($autoPlayVideo['id'])) {
                    $autoPlayVideo = Video::getRandom($video['id']);
                }
            }
            //}
        }

        TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
        $modeYouTubeTimeLog['Code part 1.6'] = microtime(true) - $modeYouTubeTime;
        $modeYouTubeTime = microtime(true);
        if (!empty($autoPlayVideo)) {
            $autoPlayVideo['creator'] = Video::getCreatorHTML($autoPlayVideo['users_id']);
            $autoPlayVideo['tags'] = Video::getTags($autoPlayVideo['id'], '<br /><small>' . humanTiming(strtotime($autoPlayVideo['videoCreation'])) . '</small>');
            $autoPlayVideo['url'] = Video::getLink($autoPlayVideo['id'], $autoPlayVideo['clean_title'], false, $get);
        }
        TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
    }
    $modeYouTubeTimeLog['Code part 2'] = microtime(true) - $modeYouTubeTime;
    $modeYouTubeTime = microtime(true);
    if (!empty($video) && !empty($video['users_id'])) {
        $name = User::getNameIdentificationById($video['users_id']);
        $name = "<a href='" . User::getChannelLink($video['users_id']) . "' class='btn btn-xs btn-default'>{$name} " . User::getEmailVerifiedIcon($video['users_id']) . "</a>";
        $subscribe = Subscribe::getButton($video['users_id']);
        $html = '';
        if (!empty($advancedCustom->showCreationTimeOnVideoItem)) {
            $created = !empty($video['videoCreation']) ? $video['videoCreation'] : $video['created'];
            $html = '<div class="clearfix"></div><small>' . humanTiming(_strtotime($created)) . '</small>';
        } else {
            $html = '<!-- empty showCreationTimeOnVideoItem ' . basename(__FILE__) . ' line=' . __LINE__ . '-->';
        }
        $video['creator'] = Video::getCreatorHTML($video['users_id'], $html);

        $obj = new Video("", "", $video['id']);
    }

    TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
    if (!empty($video) && $video['type'] == Video::$videoTypeVideo) {
        $poster = "{$global['webSiteRootURL']}videos/{$video['filename']}.jpg";
    } else {
        $poster = ImagesPlaceHolders::getAudioLandscape(ImagesPlaceHolders::$RETURN_URL);
    }

    if (!empty($video)) {
        $source = Video::getSourceFile($video['filename'], '.jpg', false, true);
        if (($video['type'] !== "audio") && ($video['type'] !== "linkAudio") && !empty($source['url'])) {
            $img = $source['url'];
            $data = getimgsize($source['path']);
            $imgw = $data[0];
            $imgh = $data[1];
        } elseif ($video['type'] == "audio") {
            $img = ImagesPlaceHolders::getAudioLandscape(ImagesPlaceHolders::$RETURN_URL);
        }
        $type = 'video';
        if ($video['type'] === 'pdf') {
            $type = 'pdf';
        } elseif ($video['type'] === 'zip') {
            $type = 'zip';
        } elseif ($video['type'] === 'article') {
            $type = 'article';
        }
        $images = Video::getImageFromFilename($video['filename'], $type);
        $poster = isMobile() ? $images->thumbsJpg : $images->poster;
        if (!empty($images->posterPortrait) && !ImagesPlaceHolders::isDefaultImage($images->posterPortrait)) {
            $img = $images->posterPortrait;
            $data = getimgsize($source['path']);
            $imgw = $data[0];
            $imgh = $data[1];
        } else {
            $img = isMobile() ? $images->thumbsJpg : $images->poster;
        }
    } else {
        $poster = ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL);
    }
    TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
    $objSecure = AVideoPlugin::getObjectDataIfEnabled('SecureVideosDirectory');
    $modeYouTubeTimeLog['Code part 3'] = microtime(true) - $modeYouTubeTime;
    $modeYouTubeTime = microtime(true);
    if (!empty($autoPlayVideo) && !empty($autoPlayVideo['filename']) && Video::canViewStatus($autoPlayVideo['id']) && PlaybackAccess::isAllowed($autoPlayVideo['id']) && !AgeVerification::videoRequiresVerification($autoPlayVideo['id'])) {
        $s = getVideosURL_V2($autoPlayVideo['filename']);
        // Video::getVideo() does not check the next video's video_password: like its watch page
        // (CustomizeUser::getModeYouTube()), its sources need that password (GHSA-qfhq-f5r9-5p84).
        // The link stays, so autoplay still opens its page, which asks for the password.
        $customizeUserPlugin = AVideoPlugin::loadPluginIfEnabled('CustomizeUser');
        $autoPlayPasswordIsGood = empty($customizeUserPlugin) || empty($customizeUserPlugin->getDataObject()->userCanProtectVideosWithPassword)
            || CustomizeUser::videoPasswordIsGood($autoPlayVideo['id']);
        $autoPlaySources = $autoPlayPasswordIsGood ? getSources($autoPlayVideo['filename'], true) : [];
        $autoPlayURL = $autoPlayVideo['url'];
        $autoPlayPoster = empty($s['jpg_thumbsV2']) ? (empty($s['jpg']) ? '' : $s['jpg']['url']) : $s['jpg_thumbsV2']['url'];
        $autoPlayThumbsSprit = empty($s['jpg_thumbsSprit']) ? '' : $s['jpg_thumbsSprit']['url'];
    } else {
        $autoPlaySources = [];
        $autoPlayURL = '';
        $autoPlayPoster = '';
        $autoPlayThumbsSprit = '';
    }
    TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);

    if (empty($_GET['videoName']) && !empty($video) && !empty($video['clean_title'])) {
        $_GET['videoName'] = $video['clean_title'];
    }
    if (!empty($video)) {
        // Related videos use the original category. Confirm the title with the same filter as its lookup.
        if ($ignoreWatchCategory) {
            $_REQUEST['catName'] = '';
        }
        try {
            $v = Video::getVideo($video['id'], "", true, false, false, true);
        } finally {
            if ($ignoreWatchCategory) {
                $_REQUEST['catName'] = $catName;
            }
        }
    } else if (!empty($_GET['videoName'])) {
        $v = Video::getVideoFromCleanTitle($_GET['videoName']);
    }
    // Final check before forbiddenPage
    if (empty($v) && empty($videosPlayList[$playlist_index]['id'])) {
        if (in_array($_GET['playlist_id'] ?? '', ['favorite', 'watch-later'], true)) {
            $attemptLog[] = "Playlist ID '{$_GET['playlist_id']}' is either 'favorite' or 'watch-later' but no videos were found.";
        } else if (!empty($video['id'])) {
            $response = Video::whyUserCannotWatchVideo(User::getId(), @$video['id']);
            $html = "<ul><li>" . implode('</li><li>', $response->why) . "</li></ul>";
            $attemptLog[] = "User is not allowed to watch video ID: {$video['id']}. Reasons: " . implode(', ', $response->why);
            videoNotFound($html);
        } else {
            $attemptLog[] = "Final fallback attempt in AVideoPlugin::getModeYouTube failed for video ID: {$videos_id}";
            AVideoPlugin::getModeYouTube($videos_id);
        }

        // Log the actions before calling forbiddenPage
        foreach ($attemptLog as $key => $value) {
            _error_log("Video load attempts: {$value}");
        }
        forbiddenPage(__('We could not load the video') . " Video ID = {$videos_id}");
    }
    TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);

//_error_log('AVideoPlugin::getModeYouTube');
// Ask the age question before other plugins redirect (pay-per-view, subscriptions); no-op when disabled.
AgeVerification::requireForVideo($videos_id);
AVideoPlugin::getModeYouTube($videos_id);
// Check a different shown video's access/password without repeating other plugins' redirects or side effects.
if (!empty($video['id']) && intval($video['id']) !== intval($videos_id)) {
    $customizeUserPlugin = AVideoPlugin::loadPluginIfEnabled('CustomizeUser');
    if (!empty($customizeUserPlugin)) {
        $customizeUserPlugin->getModeYouTube(intval($video['id']));
    }
    // The shown video can differ from the requested one (playlists, fallbacks): ask its age gate too.
    AgeVerification::requireForVideo(intval($video['id']));
}
//var_dump(__LINE__);exit;
TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);

// video not found
if (empty($video)) {
    if (!empty($_GET['v'])) {
        $vid = new Video('', '', $_GET['v']);
        if ($vid->getStatus() === Video::STATUS_BROKEN_MISSING_FILES) {
            if (Video::isMediaFileMissing($vid->getFilename())) {
                if (!User::isLogged()) {
                    gotToLoginAndComeBackHere();
                } else {
                    $msg = 'ERROR 1: The video ID [' . $vid->getId() . '] is not available: status=' . Video::$statusDesc[$vid->getStatus()];
                    _error_log($msg . ' filename=' . $vid->getFilename());
                    videoNotFound($msg);
                }
                exit;
            }
        } else if ($vid->getStatus() === Video::STATUS_UNPUBLISHED) {
            $msg = 'This video is currently unpublished. Please contact an administrator to review and approve it for publication. Thank you for your patience and understanding.';
            videoNotFound($msg);
            exit;
        } else {
            if (!User::isLogged()) {
                gotToLoginAndComeBackHere();
            } else {
                $status = $vid->getStatus();

                switch ($status) {
                    case 'i':
                        $msg = "The video ID [" . htmlspecialchars($_GET['v'], ENT_QUOTES, 'UTF-8') . "] is currently inactive. Please check back later or contact support.";
                        break;
                    case 'b':
                        $msg = "There seems to be an issue with your video ID [" . htmlspecialchars($_GET['v'], ENT_QUOTES, 'UTF-8') . "]: Broken or missing files. Please contact support for assistance.";
                        break;
                    case 'p':
                        $msg = "The video ID [" . htmlspecialchars($_GET['v'], ENT_QUOTES, 'UTF-8') . "] is unpublished. If this is unexpected, please reach out to support for more information.";
                        break;
                    default:
                        $msg = "The video ID [" . htmlspecialchars($_GET['v'], ENT_QUOTES, 'UTF-8') . "] status " . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . ". Please contact support for further assistance.";
                        break;
                }
                videoNotFound($msg);
            }
            exit;
        }
    } else {
        videoNotFound('ERROR 3: The video is not available video ID is empty');
    }
}

if (empty($video)) {
    videoNotFound('Please try again');
    exit;
}

if (!User::canWatchVideoWithAds($video['id'])) {
    forbiddenPage('This video is private');
    exit;
}

// Refresh the editor's cached sources after playback checks. A broken status does not tell us the original visibility.
if (!empty($recoverBrokenVideo)) {
    Video::isMediaFileMissing($video['filename']);
}

// load the funcitons for chapters
AVideoPlugin::loadPluginIfEnabled('Bookmark');

$metaDescription = " {$video['id']}";

// make sure the title tag stays within the SEO length limit
$titleTag = getSEOTitle($video['title']);
//$titleTag .= getSEOComplement(["allowedTypes" => ["audio", "video", "pdf"]]) . $config->getPageTitleSeparator() . $config->getWebSiteTitle();

if (!empty($video['users_id']) && User::hasBlockedUser($video['users_id'])) {
    $video['type'] = "blockedUser";
}

TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
global $nonCriticalCSS;

$_page = new Page(array($titleTag));
$_page->setExtraStyles(
    array(
        'node_modules/video.js/dist/video-js.min.css',
        'plugin/Gallery/style.css'
    )
);
?>
<?php
if (!empty($advancedCustomUser->showChannelBannerOnModeYoutube)) {
    if(empty($user_id) && !empty($video['users_id'])){
        $user_id = $video['users_id'];
    }
    User::getBackGroundHTML($user_id);
}
?>
<!-- view modeYoutube.php -->
<div class="container-fluid principalContainer avideoLoadPage" id="modeYoutubePrincipal" style="overflow: hidden;">
    <?php
    if (!empty($video)) {
        if (empty($video['type'])) {
            $video['type'] = "video";
        }

        TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
        require "{$global['systemRootPath']}view/modeYoutubeBundle.php";
        TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
    } else {
    ?>
        <br>
        <br>
        <br>
        <br>
        <div class="alert alert-warning">
            <i class="fa-solid fa-video"></i>
            <strong><?php echo __("Attention"); ?>!</strong> <?php echo empty($advancedCustom->videoNotFoundText->value) ? __("We have not found any videos or audios to show") : $advancedCustom->videoNotFoundText->value; ?>.
        </div>
    <?php
    }
    ?>
</div>
<?php
include $global['systemRootPath'] . 'view/include/video.min.js.php';
echo AVideoPlugin::afterVideoJS();
TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
?>
<script>
    var fading = false;
</script>
<?php
showCloseButton();

TimeLogEnd($timeLogNameMY, __LINE__, $TimeLogLimitMY);
?>
<?php
$_page->print();
?>
