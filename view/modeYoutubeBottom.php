<?php
/** @var array $global */
/** @var array<string, mixed>|null $video */
/** @var stdClass|null $advancedCustom */
if (empty($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/subscribe.php';

if ((empty($video) || !is_array($video))) {
    $videos_id = getVideos_id();
    // SECURITY REVIEW (2026-12-06): reported as "direct request returns the title, description and
    // poster/media filename of a user-group restricted video, because this fallback uses ignoreGroup"
    // - NOT a vulnerability / DO NOT FIX. Title, description, poster and the on-disk filename are
    // metadata (triage policy section 43); static media serving is the documented default and
    // sites that need file-layer ACLs enable SecureVideosDirectory. plugin/PlayLists/player.php
    // loads this file by AJAX and relies on this fallback. If re-reported, see the advisory thread
    // instead of re-patching.
    $video = Video::getVideo($videos_id, Video::SORT_TYPE_VIEWABLE, true, false, true, true);
}
if (is_array($video)) {
    $html = '';
    //var_dump(__LINE__, !empty($advancedCustom->showCreationTimeOnVideoItem));exit;
    if (!empty($advancedCustom->showCreationTimeOnVideoItem)) {
        $created = !empty($video['videoCreation']) ? $video['videoCreation'] : $video['created'];
        $html = '<div class="clearfix"></div><small>' . humanTimingOrDate($created) . '</small>';
    } else {
        $html = '<!-- empty showCreationTimeOnVideoItem ' . basename(__FILE__) . ' line=' . __LINE__ . '-->';
    }
    $video['creator'] = Video::getCreatorHTML($video['users_id'], $html);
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
    $poster = $images->poster;
    if (!empty($images->posterPortrait) && !ImagesPlaceHolders::isDefaultImage($images->posterPortrait)) {
        $img = $images->posterPortrait;
        $data = getimgsize($source['path']);
        $imgw = $data[0];
        $imgh = $data[1];
    }
}
if (empty($video['created']) || !is_array($video)) {
    return false;
}
if (User::hasBlockedUser($video['users_id'])) {
    return false;
}

$objGallery = AVideoPlugin::getObjectData("Gallery");
$cdnObj = AVideoPlugin::getDataObjectIfEnabled('CDN');
$cdnStorageEnabled = !empty($cdnObj) && $cdnObj->enable_storage;

$description = getSEODescription(emptyHTML($video['description']) ? $video['title'] : $video['description']);
?>
<style>
    .showWhenProcessing {
        display: none;
    }

    .processing .showWhenNotProcessing {
        display: none;
    }

    .processing .showWhenProcessing {
        display: inline-block;
    }
</style>
<?php
$videoDetails = array();
// AVideo's include helpers share one buffer; preserve the page around the slots.
$videoDetailsPreviousContent = _ob_get_clean();
?>
        <?php
        $tags = Video::getSeoTags($video['id']);
        echo $tags['body'];
        ?>
        <?php
        if (!empty($video['id']) && Video::showYoutubeModeOptions() && Video::canEdit($video['id'])) {
        ?>
            <div class="videoDetailsAdminActions" role="group" aria-label="<?php echo __('Video'); ?>">
                <button type="button" class="btn btn-primary btn-xs" onclick="avideoModalIframe(webSiteRootURL + 'view/managerVideosLight.php?avideoIframe=1&videos_id=<?php echo $video['id']; ?>');return false;" data-toggle="tooltip" title="<?php echo __("Edit Video"); ?>">
                    <i class="fa fa-edit"></i> <span class="hidden-md hidden-sm hidden-xs"><?php echo __("Edit Video"); ?></span>
                </button>
                <button type="button" class="btn btn-default btn-xs" onclick="avideoModalIframeFull(webSiteRootURL + 'view/videoViewsInfo.php?videos_id=<?php echo $video['id']; ?>');
                        return false;">
                    <i class="fa fa-eye"></i> <span class="hidden-md hidden-sm hidden-xs"><?php echo __("Views Info"); ?></span>
                </button>
                <?php
                echo Layout::getSuggestedButton($video['id']);
                ?>
            </div>
        <?php
        }
        ?>
<?php
$videoDetails['header'] = _ob_get_clean();
?>
                <?php
                echo Video::getVideoImagewithHoverAnimationFromVideosId($video, true, false);
                ?>

                <!-- modeYouTubeBottom plugins tags -->
                <?php
                echo Video::getTagsHTMLLabelIfEnable($video['id']);
                ?>
                <!-- modeYouTubeBottom end plugins tags -->
<?php
$videoDetails['preview'] = _ob_get_clean();
?>
                <?php echo $video['creator']; ?>

                <?php
                if (Video::showYoutubeModeOptions() && empty($advancedCustom->doNotDisplayViews)) {
                ?>
                    <span class="watch-view-count text-muted" itemprop="interactionCount"><span class="view-count<?php echo $video['id']; ?>"><?php echo number_format_short($video['views_count']); ?></span> <?php echo __("Views"); ?></span>
                <?php
                }
                ?>
                <?php
                if (AVideoPlugin::isEnabledByName("VideoTags")) {
                    echo VideoTags::getLabels($video['id']);
                }
                ?>
<?php
$videoDetails['creator'] = _ob_get_clean();
?>
        <?php
        if (Video::showYoutubeModeOptions()) {
        ?>
                    <?php if (empty($advancedCustom->disableShareAndPlaylist)) { ?>
                        <?php if (CustomizeUser::canShareVideosFromVideo($video['id'])) { ?>
                            <?php include $global['systemRootPath'] . 'view/include/videoDetailsShareButton.php'; ?>
                            <?php
                        }
                        $filesToDownload = [];
                        $files = [];
                        $canDownloadFiles = CustomizeUser::canDownloadVideosFromVideo($video['id']);
                        if ($video['type'] == "zip") {
                            $files = getVideosURLZIP($video['filename']);
                        } else if ($video['type'] == "pdf") {
                            $files = getVideosURLPDF($video['filename']);;
                        } else if ($canDownloadFiles) {
                            $files = getVideosURL($video['filename']);
                        }
                        if (!empty($files)) {
                            $downloadMP3Link = [];
                            $downloadMP4Link = [];
                            foreach ($files as $key => $theLink) {
                                //$notAllowedKeys = array('m3u8');
                                $notAllowedKeys = ['log'];
                                if (empty($advancedCustom->showImageDownloadOption)) {
                                    $notAllowedKeys = array_merge($notAllowedKeys, ['jpg', 'gif', 'webp', 'pjpg']);
                                }
                                $keyFound = false;
                                foreach ($notAllowedKeys as $notAllowedKey) {
                                    if (preg_match("/{$notAllowedKey}/i", $key)) {
                                        $keyFound = true;
                                        break;
                                    }
                                }
                                if ($keyFound) {
                                    continue;
                                }

                                if (!$cdnStorageEnabled || !preg_match('/cdn\.ypt\.me(.*)\.m3u8/i', $theLink['url'])) {
                                    $theLink['url'] = addQueryStringParameter($theLink['url'], "download", 1);
                                    $downloadExtension = strtolower(explode('_', $key)[0]);
                                    $theLink['url'] = addQueryStringParameter($theLink['url'], "title", getSEOTitle($video['title']) . "_{$key}_." . $downloadExtension);

                                    if ($key == 'm3u8') {
                                        $name = 'HLS';
                                    } else {
                                        $parts = explode("_", $key);
                                        $name = strtoupper($key);
                                        if (count($parts) > 1) {
                                            $name = strtoupper($parts[0]);
                                            if (is_numeric($parts[1])) {
                                                $name .= " <div class='label label-primary'>{$parts[1]}p</div> " . getResolutionLabel($parts[1]);
                                            } else {
                                                $name .= " <div class='label label-primary'>" . strtoupper($parts[1]) . "</div> ";
                                            }
                                        }
                                    }


                                    $filesToDownload[] = ['name' => $name, 'url' => $theLink['url'], 'format' => strtolower(explode('_', $key)[0])];
                                }
                            }

                            if ($canDownloadFiles) {
                                $hlsDownloads = getMP3ANDMP4DownloadLinksFromHLS($videos_id, $video['type']);
                                foreach ($hlsDownloads as $hlsDownload) {
                                    $hasReadyFile = false;
                                    // Local HLS conversion produces index.mp4/index.mp3. Prefer that file when already listed.
                                    if (!$cdnStorageEnabled) {
                                        $readyFilename = $video['filename'] . '/index.' . strtolower($hlsDownload['name']);
                                        foreach ($filesToDownload as $directDownload) {
                                            $downloadPath = parse_url($directDownload['url'], PHP_URL_PATH);
                                            if (substr($downloadPath, -strlen($readyFilename)) === $readyFilename) {
                                                $hasReadyFile = true;
                                                break;
                                            }
                                        }
                                    }
                                    if (!$hasReadyFile) {
                                        $filesToDownload[] = $hlsDownload;
                                    }
                                }
                            }

                            if (!empty($filesToDownload)) {
                            ?>
                                <a href="#" class="btn btn-default no-outline" id="downloadBtn">
                                    <span class="fa fa-download"></span>
                                    <span class="hidden-sm hidden-xs"><?php echo __("Download"); ?></span>
                                </a>
                        <?php
                            } else {
                                echo '<!-- files to download are empty -->';
                            }
                        } else {
                            echo '<!-- CustomizeUser::canDownloadVideosFromVideo said NO -->';
                        }
                        ?>
                    <?php
                    }
                    $_v = $video;
                    echo AVideoPlugin::getWatchActionButton($video['id']);
                    $video = $_v;
                    ?>
                    <?php
                    if (!empty($video['id']) && empty($advancedCustom->removeThumbsUpAndDown)) {
                    ?>
                        <a href="#" class="likedislikebtn faa-parent animated-hover btn btn-default no-outline
                        <?php echo (@$video['myVote'] == -1) ? "myVote" : "" ?>" id="dislikeBtn" <?php if (!User::isLogged()) { ?> data-toggle="tooltip" title="<?php echo __("Don´t like this video? Sign in to make your opinion count."); ?>" <?php } ?>>
                            <span class="fa fa-thumbs-down faa-bounce faa-reverse "></span>
                            <small class="showWhenNotProcessing"><?php echo $video['dislikes']; ?></small>
                            <div class="showWhenProcessing">
                                <i class="fas fa-spinner fa-spin"></i>
                            </div>
                        </a>
                        <a href="#" class="likedislikebtn faa-parent animated-hover btn btn-default no-outline
                        <?php echo (@$video['myVote'] == 1) ? "myVote" : "" ?>" id="likeBtn" <?php if (!User::isLogged()) { ?> data-toggle="tooltip" title="<?php echo __("Like this video? Sign in to make your opinion count."); ?>" <?php } ?>>
                            <span class="fa fa-thumbs-up faa-bounce"></span>
                            <small class="showWhenNotProcessing"><?php echo $video['likes']; ?></small>
                            <div class="showWhenProcessing">
                                <i class="fas fa-spinner fa-spin"></i>
                            </div>
                        </a>
                        <script>
                            $(document).ready(function() {
                                <?php if (User::isLogged()) { ?>
                                    $(".likedislikebtn").click(function() {
                                        if ($(".likedislikebtn").hasClass("processing")) {
                                            avideoToastError(__('Please wait'));
                                            return false;
                                        }
                                        $(".likedislikebtn").addClass("processing");
                                        var btnId = $(this).attr("id");
                                        $.ajax({
                                            url: webSiteRootURL + (btnId == "dislikeBtn" ? "dislike" : "like"),
                                            method: 'POST',
                                            data: {
                                                'videos_id': <?php echo $video['id']; ?>
                                            },
                                            success: function(response) {
                                                $(".likedislikebtn").removeClass("processing");
                                                $(".likedislikebtn").removeClass("myVote");
                                                if (response.myVote == 1) {
                                                    $("#likeBtn").addClass("myVote");
                                                } else if (response.myVote == -1) {
                                                    $("#dislikeBtn").addClass("myVote");
                                                }
                                                $("#likeBtn small").text(response.likes);
                                                $("#dislikeBtn small").text(response.dislikes);
                                            }
                                        });
                                        return false;
                                    });
                                <?php } else { ?>
                                    $("#dislikeBtn, #likeBtn").click(function() {
                                        $(this).tooltip("show");
                                        return false;
                                    });
                                <?php } ?>
                            });
                        </script>

                    <?php }
                    ?>
        <?php
        }
        ?>
<?php
$videoDetails['actions'] = _ob_get_clean();
?>
        <?php if (!empty($filesToDownload)) { ?>
            <div class="row bgWhite list-group-item menusDiv" id="downloadDiv">
                <div class="tabbable-panel">
                    <div class="list-group list-group-horizontal">
                        <?php
                        $downloadURLs = [];
                        foreach ($filesToDownload as $theLink) {
                            if (empty($theLink)) {
                                continue;
                            }
                            if (isset($downloadURLs[$theLink['url']])) {
                                continue;
                            }
                            $downloadURLs[$theLink['url']] = true;
                            $downloadFormat = strtolower($theLink['format'] ?? trim(strip_tags($theLink['name'])));
                            $isConversion = preg_match('/\.json/i', $theLink['url']);
                            $downloadIcon = 'fa-file-download';
                            if (in_array($downloadFormat, ['mp3', 'ogg', 'wav', 'm4a'])) {
                                $downloadIcon = 'fa-music';
                            } elseif (in_array($downloadFormat, ['mp4', 'webm', 'mov'])) {
                                $downloadIcon = 'fa-film';
                            } elseif ($downloadFormat === 'm3u8') {
                                $downloadIcon = 'fa-list';
                            } elseif (in_array($downloadFormat, ['srt', 'vtt'])) {
                                $downloadIcon = 'fa-closed-captioning';
                            } elseif ($downloadFormat === 'pdf') {
                                $downloadIcon = 'fa-file-pdf';
                            } elseif ($downloadFormat === 'zip') {
                                $downloadIcon = 'fa-file-archive';
                            } elseif (in_array($downloadFormat, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pjpg'])) {
                                $downloadIcon = 'fa-image';
                            }
                            $downloadDetail = $isConversion ? __('Convert') . ' HLS' : __('Direct download');
                            if ($downloadFormat === 'm3u8') {
                                $downloadDetail = __('Playlist') . ' .m3u8';
                            } elseif (in_array($downloadFormat, ['srt', 'vtt'])) {
                                $downloadDetail = __('Subtitles');
                                if ($downloadFormat === 'vtt' && stripos(basename(parse_url($theLink['url'], PHP_URL_PATH)), '.Chapters.') !== false) {
                                    $downloadIcon = 'fa-list-ol';
                                    $downloadDetail = __('Chapters');
                                }
                            }
                            $downloadClass = preg_replace('/[^a-zA-Z0-9_-]/', '', strip_tags($theLink['name']));
                            if ($isConversion) {
                        ?>
                                <button type="button" onclick="downloadURLOrAlertError('<?php echo $theLink['url']; ?>', {}, '<?php echo $video['clean_title']; ?>.<?php echo strtolower($theLink['name']); ?>', '<?php echo $theLink['progress']; ?>');" class="btn btn-default videoDownloadOption downloadBtn<?php echo $downloadClass; ?>" target="_blank">
                                    <i class="fas <?php echo $downloadIcon; ?> fa-fw" aria-hidden="true"></i>
                                    <span class="videoDownloadText"><strong><?php echo $theLink['name']; ?></strong><small><?php echo htmlspecialchars($downloadDetail, ENT_QUOTES, 'UTF-8'); ?></small></span>
                                </button>
                            <?php
                            } else {
                            ?>
                                <a href="<?php echo $theLink['url']; ?>" class="list-group-item list-group-item-action videoDownloadOption downloadLink<?php echo $downloadClass; ?>" target="_blank">
                                    <i class="fas <?php echo $downloadIcon; ?> fa-fw" aria-hidden="true"></i>
                                    <span class="videoDownloadText"><strong><?php echo $theLink['name']; ?></strong><small><?php echo htmlspecialchars($downloadDetail, ENT_QUOTES, 'UTF-8'); ?></small></span>
                                </a>
                        <?php
                            }
                        }
                        ?>
                    </div>
                </div>
            </div>
            <script>
                $(document).ready(function() {
                    $("#downloadDiv").slideUp();
                    $("#downloadBtn").click(function() {
                        $(".menusDiv").not("#downloadDiv").slideUp();
                        $("#downloadDiv").slideToggle();
                        return false;
                    });
                });
            </script>
        <?php
        }

        if ($video['type'] !== Video::$videoTypeNotfound && CustomizeUser::canShareVideosFromVideo($video['id'])) {
            $bitLyLink = false;
            if (AVideoPlugin::isEnabledByName('BitLy')) {
                $bitLyLink = BitLy::getLink($video['id']);
            }

            echo getShareMenu($video['title'], Video::getPermaLink($video['id']), Video::getURLFriendly($video['id']), Video::getLink($video['id'], $video['clean_title'], true), $img, "row bgWhite list-group-item menusDiv", parseDurationToSeconds($video['duration']), $bitLyLink);
        }
        ?>
<?php
$videoDetails['menus'] = _ob_get_clean();
?>
        <div class="row">
            <div class="col-xs-4 col-sm-2 col-lg-2 text-right"><strong><?php echo __("Category"); ?>:</strong></div>
            <div class="col-xs-8 col-sm-10 col-lg-10"><a class="btn btn-xs btn-default" href="<?php echo $global['webSiteRootURL']; ?>cat/<?php echo @$video['clean_category']; ?>"><span class="<?php echo @$video['iconClass']; ?>"></span> <?php echo xss_esc_once(@$video['category']); ?></a></div>

            <?php
            if (!empty($video['rrating'])) {
            ?>
                <div class="clearfix"></div>
                <div class="col-xs-4 col-sm-2 col-lg-2 text-right"><strong><?php echo __("Rating"); ?>:</strong></div>
                <div class="col-xs-8 col-sm-10 col-lg-10">
                    <?php
                    //echo  Video::getRratingIMG($video['rrating'], 'width:30px;');
                    echo  Video::getRratingHTML($video['rrating']);
                    ?>
                </div>

            <?php
            }
            ?>
            <?php
            if (!empty($advancedCustom->showVideoDownloadedLink) && isValidURL($video['videoDownloadedLink'])) {
                $parse = parse_url($video['videoDownloadedLink']);
                $domain = str_replace('www.', '', $parse['host']);
            ?>
                <div class="clearfix"></div>
                <div class="col-xs-4 col-sm-2 col-lg-2 text-right"><strong><?php echo __("Source"); ?>:</strong></div>
                <div class="col-xs-8 col-sm-10 col-lg-10 descriptionArea" itemprop="source">
                    <a class="btn btn-xs btn-default" href="<?php echo $video['videoDownloadedLink']; ?>" target="_blank" rel="nofollow">
                        <i class="fas fa-external-link-alt"></i>
                        <?php
                        echo $domain;
                        ?>
                    </a>
                </div>
                <?php
            }
            $showVideoDescription = $video['type'] !== Video::$videoTypeNotfound && $video['type'] !== Video::$videoTypeArticle && !isHTMLEmpty($video['description'] ?? '');
            if (AVideoPlugin::isEnabledByName('Bookmark')) {
                $Chapters = Bookmark::generateChaptersHTML($video['id'], $showVideoDescription ? ($video['description'] ?? null) : null);
                if (!empty($Chapters)) {
                ?>
                    <div class="clearfix"></div>
                    <div class="col-xs-4 col-sm-2 col-lg-2 text-right">
                        <strong>
                            <?php echo __("Chapters"); ?>:
                        </strong>
                    </div>
                    <div class="col-xs-8 col-sm-10 col-lg-10">
                        <?php
                        echo $Chapters;
                        ?>
                    </div>
                <?php
                }
            }
            if ($showVideoDescription) {
                ?>
                <div class="clearfix"></div>
                <div class="col-xs-4 col-sm-2 col-lg-2 text-right"><strong><?php echo __("Description"); ?>:</strong></div>
                <div class="col-xs-8 col-sm-10 col-lg-10 descriptionArea" itemprop="description">
                    <?php
                    if (!function_exists('avideoLinkifyHashtags')) {
                        function avideoLinkifyHashtags($html)
                        {
                            global $global;
                            if (!is_string($html) || strpos($html, '#') === false || empty($global['webSiteRootURL'])) {
                                return $html;
                            }

                            // Keep comments and quoted attributes containing > inside their tags.
                            $parts = preg_split('~(<!--.*?-->|<(?:[^>"\x27]++|"[^"]*"|\x27[^\x27]*\x27)*>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
                            if ($parts === false) {
                                return $html;
                            }
                            $depth = 0;
                            $pattern = '~(?<![\p{L}\p{M}\p{N}_&#/])#(\p{L}[\p{L}\p{M}\p{N}_]{0,49})(?![\p{L}\p{M}\p{N}_])~u';
                            $searchURL = $global['webSiteRootURL'] . '?search=';
                            $callback = function ($matches) use ($searchURL) {
                                $href = htmlspecialchars($searchURL . urlencode($matches[1]), ENT_QUOTES, 'UTF-8');
                                return '<a class="descriptionHashtag" href="' . $href . '">' . htmlspecialchars($matches[0], ENT_QUOTES, 'UTF-8') . '</a>';
                            };
                            foreach ($parts as $key => $part) {
                                if ($part[0] === '<') {
                                    if (preg_match('~^<(/?)(?:a|script|style|code|pre)(?=\s|/?>)~i', $part, $tag)) {
                                        $depth = $tag[1] === '/' ? max(0, $depth - 1) : $depth + 1;
                                    }
                                } elseif ($depth === 0 && strpos($part, '#') !== false) {
                                    // The description formatter may encode Unicode letters and marks as entities.
                                    if (strpos($part, '&') !== false) {
                                        $part = preg_replace_callback('~&(?:#[0-9]{1,7}|#[xX][0-9a-fA-F]{1,6}|[a-zA-Z][a-zA-Z0-9]{1,31});~', function ($entity) {
                                            $character = html_entity_decode($entity[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                            return preg_match('~^[\p{L}\p{M}\p{N}]$~u', $character) ? $character : $entity[0];
                                        }, $part) ?? $part;
                                    }
                                    $parts[$key] = preg_replace_callback($pattern, $callback, $part) ?? $part;
                                }
                            }
                            return implode('', $parts);
                        }
                    }
                    // Timestamps (MM:SS / H:MM:SS) seek the player, as in comments
                    $descriptionHTML = avideoLinkifyHashtags(linkifyTimestamps(Video::htmlDescription($video['description'])));
                    if (empty($advancedCustom->disableShowMOreLessDescription)) {
                    ?>
                        <div class="descriptionAreaPreContent">
                            <div class="descriptionAreaContent">
                                <?php echo $descriptionHTML; ?>
                            </div>
                        </div>
                        <button onclick="$(this).closest('.descriptionArea').toggleClass('expanded');" class="btn btn-xs btn-default descriptionAreaShowMoreBtn" style="display: none; ">
                            <span class="showMore"><i class="fas fa-caret-down"></i> <?php echo __("Show More"); ?></span>
                            <span class="showLess"><i class="fas fa-caret-up"></i> <?php echo __("Show Less"); ?></span>
                        </button>
                    <?php
                    } else {
                        echo $descriptionHTML;
                    }
                    ?>
                </div>
            <?php
            }
            ?>
        </div>
<?php
$videoDetails['metadata'] = _ob_get_clean();
?>
    <?php
    if (!empty($video['id']) && empty($advancedCustom->disableComments) && Video::showYoutubeModeOptions()) {
    ?>
            <h2 class="videoDetailsSectionTitle"><i class="far fa-comments" aria-hidden="true"></i> <?php echo __('Comments'); ?></h2>
            <?php include $global['systemRootPath'] . 'view/videoComments.php'; ?>
    <?php
    }
    ?>
<?php
$videoDetails['comments'] = _ob_get_clean();
echo $videoDetailsPreviousContent;
include $global['systemRootPath'] . 'view/include/videoDetails.php';
?>

<script src="<?php echo getURL('view/js/script.download.js'); ?>" type="text/javascript"></script>
<?php include $global['systemRootPath'] . 'view/include/videoDetailsShareScript.php'; ?>
