<?php
require_once $global['systemRootPath'] . 'objects/functionInfiniteScroll.php';
function showThis($who)
{
    if (empty($_GET['showOnly'])) {
        return true;
    }
    if ($_GET['showOnly'] === $who || ($who === 'SuggestedOrder' && $_GET['showOnly'] === 'suggestedOrder')) {
        return true;
    }
    return false;
}

function gallerySearchType()
{
    global $global;
    // Gallery temporarily clears the search while building some sections.
    $type = filter_input(INPUT_GET, 'searchType') ?? ($_GET['searchType'] ?? '');
    $query = filter_input(INPUT_GET, 'search') ?? ($_GET['search'] ?? '');
    if (!empty($global['isChannel']) || !is_string($query) || trim($query) === '') {
        return '';
    }
    return in_array($type, ['video', 'audio'], true) ? $type : '';
}

function createGallery($title, $sort, $rowCount, $getName, $mostWord, $lessWord, $orderString, $defaultSort = "ASC", $ignoreGroup = false, $icon = "fas fa-bookmark", $infinityScroll = false)
{
    if (!showThis($getName)) {
        return "";
    }
    global $contentSearchFound;
    $title = __($title);
    $getName = str_replace(array("'", '"', "&quot;", "&#039;"), array('', '', '', ''), xss_esc($getName));

    global $global, $url;
    if (!preg_match('/\/page\/[0-9]+\//', $url) && !preg_match('/\/page\/_pageNum_/', $url)) {
        $url .= '_pageNum_/';
    }
    $searchType = gallerySearchType();
    $typeFilter = [];
    if ($searchType !== '') {
        $typeFilter['type'] = $searchType === 'video' ? Video::$videoTypeVideo : Video::$videoTypeAudio;
        $url = addQueryStringParameter($url, 'searchType', $searchType);
    }
    foreach ($_REQUEST as $key => $value) {
        if ($key !== 'searchType') {
            $url = addQueryStringParameter($url, $key, $value);
        }
    }
    if ((!empty($_GET['showOnly']) && !isInfiniteScroll())) {
        $rowCount = 24;
        $url = addQueryStringParameter($url, 'infiniteScrollRowCount', $rowCount);
    }
    if (!empty($_GET['infiniteScrollRowCount'])) {
        $rowCount = intval($_GET['infiniteScrollRowCount']);
    }

    $uid = "gallery" . uniqid();
?>
    <div class="clear clearfix galeryRowElement" data-gallery-row="<?php echo $getName; ?>" id="<?php echo $uid; ?>">
        <?php
        if (canPrintCategoryTitle($title)) {
            // A listing page (/recently-added...) shows only this row: its title is the page heading.
            $headingTag = !empty($_GET['showOnly']) && !isInfiniteScroll() ? 'h1' : 'h3';
        ?>
            <<?php echo $headingTag; ?> class="galleryTitle">
                <a href="<?php echo getShowOnlyURL($getName); ?>">
                    <i class="<?php echo $icon; ?>"></i>
                    <?php
                    if (empty($_GET[$getName])) {
                        $_GET[$getName] = $defaultSort;
                    }
                    if (!empty($orderString)) {
                        $info = createOrderInfo($getName, $mostWord, $lessWord, $orderString);
                        echo "{$title} (" . $info[2] . ") (Page " . $_GET['page'] . ") <a href='" . $info[0] . "' >" . $info[1] . "</a>";
                    } else {
                        echo "{$title}";
                    }
                    ?>
                </a>
            </<?php echo $headingTag; ?>>
        <?php
        }
        $countCols = 0;
        unset($_POST['sort']);
        if (empty($_GET['page'])) {
            unsetCurrentPage();
        }
        $_POST['sort'][$sort] = $_GET[$getName];
        $_REQUEST['current'] = $_GET['page'];
        $_REQUEST['rowCount'] = $rowCount;

        $videoStatus = Video::SORT_TYPE_VIEWABLENOTUNLISTED;

        if ($getName == 'privateContentOrder') {
            $videoStatus = Video::SORT_TYPE_PRIVATEONLY;
            $ignoreGroup = true;
        }
        $total = Video::getTotalVideos($videoStatus, false, $ignoreGroup, ...$typeFilter);
        resetCurrentPage();
        $totalPages = ceil($total / $_REQUEST['rowCount']);
        $videos = Video::getAllVideos($videoStatus, false, $ignoreGroup, ...$typeFilter);
        // need to add dechex because some times it return an negative value and make it fails on javascript playlists
        ?>
        <div class="gallerySectionContent<?php echo $getName; ?>">
            <?php
            $countCols = createGallerySection($videos);
            if (empty($contentSearchFound)) {
                $contentSearchFound = $searchType === '' ? !empty($total) : !empty($countCols);
            }
            ?>
        </div>
        <?php
        if ($countCols) {
        ?>
            <!-- createGallery -->
            <div class="col-sm-12 gallerySection">
                <?php
                $infinityScrollGetFromSelector = "";
                $infinityScrollAppendIntoSelector = "";
                if ($infinityScroll) {
                    $infinityScrollGetFromSelector = ".gallerySectionContent{$getName} > *";
                    $infinityScrollAppendIntoSelector = ".gallerySectionContent{$getName}";
                }
                echo getPagination($totalPages, $url, 10, $infinityScrollGetFromSelector, $infinityScrollAppendIntoSelector, false, $getName);
                echo getPagination($totalPages, $url, 10);
                ?>
            </div>
        <?php
        }
        ?>
    </div>
    <?php
    if (empty($countCols)) {
    ?>
        <style>
            #<?php echo $uid; ?> {
                display: none;
            }
        </style>
    <?php
    }
}

function getShowOnlyURL($showOnly)
{
    global $global;
    $listing = getShowOnlyListing($showOnly);
    if (!empty($listing)) {
        return $global['webSiteRootURL'] . $listing['path'];
    }

    return $global['webSiteRootURL'] . '?showOnly=' . urlencode($showOnly);
}


function createOrderInfo($getName, $mostWord, $lessWord, $orderString)
{
    $upDown = "";
    $mostLess = "";
    $tmpOrderString = $orderString;
    if ($_GET[$getName] == "DESC") {
        if (strpos($orderString, $getName . "=DESC")) {
            $tmpOrderString = substr($orderString, 0, strpos($orderString, $getName . "=DESC")) . $getName . "=ASC" . substr($orderString, strpos($orderString, $getName . "=DESC") + strlen($getName . "=DESC"), strlen($orderString));
        } else {
            $tmpOrderString .= $getName . "=ASC";
        }

        $upDown = "<span class='glyphicon glyphicon-arrow-up' >" . __("Up") . "</span>";
        $mostLess = $mostWord;
    } else {
        if (strpos($orderString, $getName . "=ASC")) {
            $tmpOrderString = substr($orderString, 0, strpos($orderString, $getName . "=ASC")) . $getName . "=DESC" . substr($orderString, strpos($orderString, $getName . "=ASC") + strlen($getName . "=ASC"), strlen($orderString));
        } else {
            $tmpOrderString .= $getName . "=DESC";
        }

        $upDown = "<span class='glyphicon glyphicon-arrow-down'>" . __("Down") . "</span>";
        $mostLess = $lessWord;
    }

    if (substr($tmpOrderString, strlen($tmpOrderString) - 1, strlen($tmpOrderString)) == "&") {
        $tmpOrderString = substr($tmpOrderString, 0, strlen($tmpOrderString) - 1);
    }

    return array($tmpOrderString, $upDown, $mostLess);
}

function createGallerySection($videos, $showChannel = true, $ignoreAds = false, $screenColsLarge = 0, $screenColsMedium = 0, $screenColsSmall = 0, $screenColsXSmall = 0, $galeryDetails = true)
{
    global $global, $config, $obj, $advancedCustom, $advancedCustomUser;
    $countCols = 0;
    $obj = AVideoPlugin::getObjectData("Gallery");
    $zindex = 1000;
    $program = AVideoPlugin::loadPluginIfEnabled('PlayLists');
    if (!is_array($videos)) {
        return '';
    }
    // Category and fallback sections can reach this renderer without createGallery().
    $searchType = gallerySearchType();
    if ($searchType !== '') {
        $wantedTypes = $searchType === 'audio' ? [Video::$videoTypeAudio, 'audio', 'linkAudio'] : [Video::$videoTypeVideo];
        $videos = array_filter($videos, function ($row) use ($wantedTypes) {
            return in_array($row['type'] ?? '', $wantedTypes, true);
        });
    }
    $videoCount = count($videos);
    $requestedCols = array($screenColsLarge, $screenColsMedium, $screenColsSmall, $screenColsXSmall);
    if ($videoCount < 5) {
        switch ($videoCount) {
            case 4:
                $screenColsLarge = 4;
                $screenColsMedium = 4;
                $screenColsSmall = 2;
                $screenColsXSmall = 1;
                break;
            case 3:
                $screenColsLarge = 3;
                $screenColsMedium = 3;
                $screenColsSmall = 2;
                $screenColsXSmall = 1;
                break;
            case 2:
                $screenColsLarge = 3;
                $screenColsMedium = 3;
                $screenColsSmall = 2;
                $screenColsXSmall = 1;
                break;
            case 1:
                $screenColsLarge = 3;
                $screenColsMedium = 3;
                $screenColsSmall = 1;
                $screenColsXSmall = 1;
                break;
        }
    }
    // Explicit per-breakpoint overrides take precedence over the small-section defaults.
    $screenColsLarge = !empty($requestedCols[0]) ? $requestedCols[0] : $screenColsLarge;
    $screenColsMedium = !empty($requestedCols[1]) ? $requestedCols[1] : $screenColsMedium;
    $screenColsSmall = !empty($requestedCols[2]) ? $requestedCols[2] : $screenColsSmall;
    $screenColsXSmall = !empty($requestedCols[3]) ? $requestedCols[3] : $screenColsXSmall;
    echo '<div class="galleryGrid clearfix">';
    foreach ($videos as $video) {
        if (!empty($video['isLive'])) {
            createGalleryLiveSectionVideo($video, $zindex, $screenColsLarge, $screenColsMedium, $screenColsSmall, $screenColsXSmall);
        } else {
            createGallerySectionVideo($video, $showChannel, $screenColsLarge, $screenColsMedium, $screenColsSmall, $screenColsXSmall, $galeryDetails, $zindex);
        }

        $countCols++;
        $zindex--;
        if ($countCols > 1) {
            if ($countCols % ($screenColsLarge ?: $obj->screenColsLarge) === 0) {
                echo "<div class='clearfix hidden-md hidden-sm hidden-xs'></div>";
            }
            if ($countCols % ($screenColsMedium ?: $obj->screenColsMedium) === 0) {
                echo "<div class='clearfix hidden-lg hidden-sm hidden-xs'></div>";
            }
            if ($countCols % ($screenColsSmall ?: $obj->screenColsSmall) === 0) {
                echo "<div class='clearfix hidden-lg hidden-md hidden-xs'></div>";
            }
            if ($countCols % ($screenColsXSmall ?: $obj->screenColsXSmall) === 0) {
                echo "<div class='clearfix hidden-lg hidden-md hidden-sm'></div>";
            }
        }
    }
    ?>
    </div>
    <?php
    $galleryAd = empty($ignoreAds) ? getAdsLeaderBoardMiddle() : '';
    if (!empty($galleryAd)) {
    ?>
        <div class="col-xs-12 text-center clear clearfix galleryAd"><?php echo $galleryAd; ?></div>
    <?php } ?>
    <?php
    unset($_POST['disableAddTo']);
    return $countCols;
}

function getLabelTags($video)
{
    global $global;
    $obj = AVideoPlugin::getObjectData("Gallery");
    if (empty($_REQUEST['catName']) && !empty($obj->showCategoryTag)) {
        $iconClass = 'fas fa-folder';
        if (!empty($video['iconClass'])) {
            $iconClass = $video['iconClass'];
        }
        $icon = '<i class="' . $iconClass . '"></i>';
    ?>
        <a class="label label-default videoCategoryLabel" href="<?php echo $global['webSiteRootURL']; ?>cat/<?php echo $video['clean_category']; ?>" data-toggle="tooltip" title="<?php echo htmlentities($icon . ' ' . xss_esc_once($video['category'])); ?>" data-html="true">
            <?php
            echo $icon;
            ?>
        </a>
    <?php } ?>
    <!-- plugins tags -->
    <?php
    echo Video::getTagsHTMLLabelIfEnable($video['id']);
    ?>
    <!-- end plugins tags -->
<?php
}

function getGalleryColsCSSClass($screenColsLarge = 0, $screenColsMedium = 0, $screenColsSmall = 0, $screenColsXSmall = 0)
{
    global $objGallery;
    if (empty($objGallery)) {
        $objGallery = AVideoPlugin::getObjectData("Gallery");
    }
    $objGalleryScreenColsLarge = $objGallery->screenColsLarge;
    $objGalleryScreenColsMedium = $objGallery->screenColsMedium;
    $objGalleryScreenColsSmall = $objGallery->screenColsSmall;
    $objGalleryScreenColsXSmall = $objGallery->screenColsXSmall;

    if (!empty($screenColsLarge)) {
        $objGalleryScreenColsLarge = $screenColsLarge;
    }
    if (!empty($screenColsMedium)) {
        $objGalleryScreenColsMedium = $screenColsMedium;
    }
    if (!empty($screenColsSmall)) {
        $objGalleryScreenColsSmall = $screenColsSmall;
    }
    if (!empty($screenColsXSmall)) {
        $objGalleryScreenColsXSmall = $screenColsXSmall;
    }
    $colsClass = "col-lg-" . (12 / $objGalleryScreenColsLarge) . " col-md-" . (12 / $objGalleryScreenColsMedium) . " col-sm-" . (12 / $objGalleryScreenColsSmall) . " col-xs-" . (12 / $objGalleryScreenColsXSmall);
    return $colsClass;
}

function createGallerySectionVideo($video, $showChannel = true, $screenColsLarge = 0, $screenColsMedium = 0, $screenColsSmall = 0, $screenColsXSmall = 0, $galeryDetails = true, $zindex = 1000)
{
    global $global, $advancedCustom, $_lastCanDownloadVideosFromVideoReason;
    $nameId = User::getNameIdentificationById($video['users_id']);
    $name = $nameId . " " . User::getEmailVerifiedIcon($video['users_id']);
    $colsClass = getGalleryColsCSSClass($screenColsLarge, $screenColsMedium, $screenColsSmall, $screenColsXSmall);
    if (!$showChannel) {
        $colsClass .= ' notShowChannel';
    }
?>
    <!-- createGallerySection -->
    <div class=" <?php echo $colsClass; ?> galleryVideo galleryVideo<?php echo $video['id']; ?> fixPadding" style="z-index: <?php echo $zindex; ?>; min-height: 175px;">
        <?php
        $titleInDetails = $galeryDetails && !empty($global['galleryDiscovery']);
        $img = Video::getVideoImagewithHoverAnimationFromVideosId($video, true, true, !$titleInDetails);
        if (empty($img)) {
            //var_dump($video);
        } else {
            echo $img;
        }
        ?>
        <?php
        if ($galeryDetails) {
        ?>
            <div class="galeryDetailsContent clearfix">
                <div class="clearfix"></div>
                <?php
                if ($titleInDetails) {
                    echo galleryCardTitle($video);
                }
                if (!empty($advancedCustom->showChannelPhotoOnVideoItem) && $showChannel) {
                ?>
                    <a href="<?php echo User::getChannelLink($video['users_id']); ?>" class=" pull-left " data-toggle="tooltip" title="<?php echo $nameId; ?>">
                        <img src="<?php echo User::getPhoto($video['users_id']); ?>" alt="<?php echo htmlspecialchars(strip_tags($nameId), ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" class="img img-responsive  img-rounded pull-left channelPhoto" />
                    </a>
                <?php
                }
                $galleryActionButtons = '';
                if (!empty($advancedCustom->showEllipsisMenuOnVideoItem)) {
                    // Plugins may echo their actions, return them, or produce only diagnostic comments.
                    ob_start();
                    try {
                        echo AVideoPlugin::getGalleryActionButton($video['id']);
                    } finally {
                        $galleryActionButtons = ob_get_clean();
                    }
                }
                if (!empty($advancedCustom->showEllipsisMenuOnVideoItem) && !isHTMLEmpty($galleryActionButtons)) {
                ?>
                    <!-- Dropdown trigger -->
                    <div class="dropdown pull-right">
                        <!-- Dropdown Menu -->
                        <div class="dropdown-menu videoButtonOptions">
                            <?php
                            echo $galleryActionButtons;
                            ?>
                        </div>
                        <!-- Trigger button -->
                        <button class="btn btn-link btn-xs dropdown-toggle" type="button" data-toggle="dropdown" title="<?php echo __('Options'); ?>" aria-label="<?php echo __('Options'); ?>" aria-haspopup="true" aria-expanded="false">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                    </div>
                <?php
                }
                ?>
                <div class="pull-left channelPhotoDescription">
                    <div class="galeryDetails pull-left">
                        <div class="galleryTags  pull-left">
                            <!-- category tags -->
                            <?php
                            getLabelTags($video);
                            ?>
                            <!-- end category tags -->
                        </div>
                        <?php
                        if (empty($advancedCustom->doNotDisplayViews)) {
                            if (AVideoPlugin::isEnabledByName('LiveUsers')) {
                                echo getLiveUsersLabelVideo($video['id'], $video['views_count'], "", "");
                            } else {
                        ?>
                                <div class="videoViews">
                                    <i class="fa fa-eye"></i>
                                    <span itemprop="interactionCount">
                                        <?php echo number_format($video['views_count'], 0); ?> <?php echo __("Views"); ?>
                                    </span>
                                </div>
                        <?php
                            }
                        }
                        ?>
                    </div>
                    <div class="clearfix"></div>

                    <?php
                    if (!empty($advancedCustom->showChannelNameOnVideoItem) && $showChannel) {
                    ?>
                        <div class="videoChannel pull-left">
                            <a href="<?php echo User::getChannelLink($video['users_id']); ?>">
                                <?php echo $name; ?>
                            </a>
                        </div>
                    <?php
                    }
                    ?>
                    <?php
                    if (empty($advancedCustom->showEllipsisMenuOnVideoItem)) {
                        echo AVideoPlugin::getGalleryActionButton($video['id']);
                    }
                    ?>
                    <?php
                    if (!empty($advancedCustom->showCreationTimeOnVideoItem)) {
                        $humanTiming = galleryDateLabel($video['videoCreation']);
                    ?>
                        <div class="videoHumanTime pull-right"><?php echo $humanTiming; ?></div>
                    <?php
                    } else {
                        echo '<!-- empty showCreationTimeOnVideoItem ' . basename(__FILE__) . ' line=' . __LINE__ . '-->';
                    }
                    ?>
                </div>
                <?php
                if (CustomizeUser::canDownloadVideosFromVideo($video['id'])) {
                    $files = getVideosURL($video['filename']);
                    if (!empty($files['mp4']) || !empty($files['mp3'])) {
                ?>
                        <div class="dropup galleryDownload">
                            <button type="button" class="btn btn-default btn-xs btn-block" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="fa fa-download" aria-hidden="true"></i> <span class="galleryDownloadLabel"><?php echo __('Download'); ?></span> <span class="caret" aria-hidden="true"></span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-left" role="menu">
                                <?php
                                //var_dump($files);exit;
                                foreach ($files as $key => $theLink) {
                                    if (($theLink['type'] !== 'video' && $theLink['type'] !== 'audio') || $key == "m3u8") {
                                        continue;
                                    }
                                    $path_parts = pathinfo($theLink['filename']);
                                    $downloadFormat = strtoupper($path_parts['extension']);
                                    $downloadQuality = $downloadFormat;
                                    $downloadLabel = __('Download') . ' ' . strtoupper(str_replace('_', ' ', $key));
                                    if ($theLink['type'] === 'video' && preg_match('/^[a-z0-9]+_([1-9][0-9]*)p?$/i', $key, $resolutionMatch)) {
                                        $downloadQuality = $resolutionMatch[1] . 'p';
                                        $resolutionText = getResolutionText($resolutionMatch[1]);
                                        $downloadLabel = __('Download') . ' ' . $downloadFormat . ' - ' . $downloadQuality;
                                        if (!empty($resolutionText)) {
                                            $downloadLabel .= ' (' . $resolutionText . ')';
                                        }
                                    }
                                ?>
                                    <li>
                                        <a href="<?php echo $theLink['url']; ?>?download=1&title=<?php echo urlencode($video['title'] . "_{$key}_.{$path_parts['extension']}"); ?>" data-toggle="tooltip" data-placement="top" data-container="body" title="<?php echo htmlspecialchars($downloadLabel, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($downloadLabel, ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="fas <?php echo $theLink['type'] === 'audio' ? 'fa-music' : 'fa-film'; ?> fa-fw galleryDownloadIcon" aria-hidden="true"></i>
                                            <span class="galleryDownloadQuality label label-default" aria-hidden="true"><?php echo htmlspecialchars($downloadQuality, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="galleryDownloadOptionLabel"><?php echo htmlspecialchars($downloadLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </a>
                                    </li>
                                <?php }
                                ?>
                            </ul>
                        </div>
                <?php
                    } else {
                        echo "<!-- canDownloadVideosFromVideo you can only download MP3 or MP4 -->";
                    }
                } else {
                    echo "<!-- canDownloadVideosFromVideo {$_lastCanDownloadVideosFromVideoReason} -->";
                }
                ?>
            </div>
        <?php
        }
        ?>
    </div>

<?php
}

// Same destination as the thumbnail link from Video::getVideoImagewithHoverAnimationFromVideosId().
function galleryCardTitle($video)
{
    if (!empty($video['playlists_id']) && isset($video['playlist_index'])) {
        if (!class_exists('PlayLists')) {
            AVideoPlugin::loadPlugin('PlayLists');
        }
        $href = PlayLists::getLink($video['playlists_id'], false, $video['playlist_index']);
        $embed = PlayLists::getLink($video['playlists_id'], true, $video['playlist_index']);
    } else {
        $href = Video::getLink($video['id'], @$video['clean_title']);
        $embed = Video::getLink($video['id'], @$video['clean_title'], true);
    }
    $title = safeString(@$video['title']);
    return '<a class="galleryCardTitle ajaxLoad" videos_id="' . intval($video['id']) . '" href="' . $href . '" embed="' . $embed
        . '" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"><strong class="title">'
        . htmlspecialchars(getSEOTitle($title), ENT_QUOTES, 'UTF-8') . '</strong></a>';
}

function galleryDateLabel($created)
{
    global $advancedCustom, $global;
    $timestamp = _strtotime($created);
    if (!$timestamp) {
        return '';
    }
    $format = $advancedCustom->showHumanTimingOnVideoItemDateFormat ?? 'Y-m-d H:i';
    $exact = htmlspecialchars(date($format ?: 'Y-m-d H:i', $timestamp), ENT_QUOTES, 'UTF-8');
    $relative = htmlspecialchars(humanTimingAgo($timestamp), ENT_QUOTES, 'UTF-8');
    $site = !empty($advancedCustom->showHumanTimingOnVideoItem) ? $relative : $exact;
    return '<time class="galleryDate" datetime="' . date('c', $timestamp) . '" title="' . $exact
        . '" data-relative="' . $relative . '" data-exact="' . $exact . '" data-date="' . date('Y-m-d', $timestamp)
        . '" data-site="' . $site . '">' . (!empty($global['galleryDiscovery']) ? $relative : $site) . '</time>';
}

function createGalleryLiveSection($videos)
{
    global $global, $config, $obj, $advancedCustom, $advancedCustomUser;
    $countCols = 0;
    $obj = AVideoPlugin::getObjectData("Gallery");
    $liveobj = AVideoPlugin::getObjectData("Live");
    $zindex = 1000;
    $program = AVideoPlugin::loadPluginIfEnabled('PlayLists');
    foreach ($videos as $video) {

        createGalleryLiveSectionVideo($video, $zindex);

        $name = User::getNameIdentificationById($video['users_id']);
        $name .= " " . User::getEmailVerifiedIcon($video['users_id']);

        $countCols++;
        $zindex--;
        if ($countCols > 1) {
            if ($countCols % $obj->screenColsLarge === 0) {
                echo "<div class='clearfix hidden-md hidden-sm hidden-xs'></div>";
            }
            if ($countCols % $obj->screenColsMedium === 0) {
                echo "<div class='clearfix hidden-lg hidden-sm hidden-xs'></div>";
            }
            if ($countCols % $obj->screenColsSmall === 0) {
                echo "<div class='clearfix hidden-lg hidden-md hidden-xs'></div>";
            }
            if ($countCols % $obj->screenColsXSmall === 0) {
                echo "<div class='clearfix hidden-lg hidden-md hidden-sm'></div>";
            }
        }
        if (!empty($video['galleryCallback'])) {
            $video['galleryCallback'] = addcslashes($video['galleryCallback'], '"');
            echo '<!-- galleryCallback --><script>$(document).ready(function () {eval("' . $video['galleryCallback'] . '")});</script>';
        }
    }
?>
    <div class="col-xs-12  text-center clear clearfix" style="padding: 10px;">
        <?php
        if (empty($ignoreAds)) {
            echo getAdsLeaderBoardMiddle();
        }
        ?>
    </div>
<?php
    unset($_POST['disableAddTo']);
    return $countCols;
}

function createGalleryLiveSectionVideo($video, $zindex, $screenColsLarge = 0, $screenColsMedium = 0, $screenColsSmall = 0, $screenColsXSmall = 0)
{
    global $global, $config, $objGallery, $advancedCustom, $advancedCustomUser;
    $objGallery = AVideoPlugin::getObjectData("Gallery");
    $name = User::getNameIdentificationById($video['users_id']);
    $name .= " " . User::getEmailVerifiedIcon($video['users_id']);

    $colsClass = getGalleryColsCSSClass($screenColsLarge, $screenColsMedium, $screenColsSmall, $screenColsXSmall);

    // SECURITY REVIEW (2026-11-13, GHSA-29qc-42m9-r5jw): className (live_<server>_<key>) shows the stream key of a
    // password-protected listed live on the channel/category pages — REAL, DO NOT FIX alone (same family as
    // GHSA-h76m-5xfg-rj28 / GHSA-75v5-gj76-crfw): the key is the selector plugin/Live/view/socket.js updates and is in
    // the socketLiveONCallback broadcast to every visitor, see objects/notifications.json.php.
    if (!empty($video['className'])) {
        // The streamer chooses part of the stream name. The browser decodes the attribute, so the socket.js selectors
        // still match.
        $colsClass .= ' ' . htmlspecialchars($video['className'], ENT_QUOTES, 'UTF-8');
        // A user-group restricted live is announced by public id instead of the key (Live::notifySocketStats()).
        if (preg_match('/^live_([0-9]+)_(.+)$/', $video['className'], $matches)) {
            $publicId = getSocketLivePublicId($matches[2]);
            if (!empty($publicId)) {
                $colsClass .= " live_{$matches[1]}_{$publicId}";
            }
        }
    }

    $liveNow = '<span class="label label-danger liveNow faa-flash faa-slow animated" style="position: absolute;
    bottom: 5px;
    right: 5px;">' . __("LIVE NOW") . '</span>';
?>
    <!-- createGalleryLiveSection start -->
    <div class=" <?php echo $colsClass; ?> galleryVideo galleryVideo<?php echo $video['id']; ?> fixPadding" style="z-index: <?php echo $zindex; ?>; min-height: 175px;">
        <a class="galleryLink" videos_id="<?php echo $video['id']; ?>" href="<?php echo $video['href']; ?>" embed="<?php echo $video['link']; ?>" alternativeLink="<?php echo @$video['alternativeLink']; ?>" title="<?php echo htmlentities($video['title']); ?>">
            <div class="aspectRatio16_9">
                <?php
                $relativePathHoverAnimation = @$video['imgGif'];
                echo getVideoImagewithHoverAnimation($video['poster'], $relativePathHoverAnimation, $video['title']);
                echo $liveNow;
                ?>
            </div>
        </a>
        <a class="h6 galleryLink" videos_id="<?php echo $video['id']; ?>" href="<?php echo $video['href']; ?>" embed="<?php echo $video['link']; ?>" alternativeLink="<?php echo @$video['alternativeLink']; ?>" title="<?php echo htmlentities(getSEOTitle($video['title'])); ?>">
            <strong class="title"><?php echo getSEOTitle($video['title']) ?></strong>
        </a>

        <div class="galeryDetails">
            <div class="galleryTags">
                <?php if (empty($_REQUEST['catName']) && !empty($objGallery->showCategoryTag)) { ?>
                    <a class="label label-default" href="<?php echo $global['webSiteRootURL']; ?>cat/<?php echo $video['clean_category']; ?>">
                        <?php
                        if (!empty($video['iconClass'])) {
                        ?>
                            <i class="<?php echo $video['iconClass']; ?>"></i>
                        <?php
                        }
                        ?>
                        <?php echo xss_esc_once($video['category']); ?>
                    </a>
                <?php } ?>
            </div>
            <div>
                <i class="fa fa-user"></i>
                <a href="<?php echo User::getChannelLink($video['users_id']); ?>">
                    <?php echo $name; ?>
                </a>
            </div>
            <?php
            if ((!empty($video['description'])) && !empty($objGallery->Description)) {
                $desc = str_replace(array('"', "'", "#", "/", "\\"), array('``', "`", "", "", ""), preg_replace("/\r|\n/", " ", nl2br(trim($video['description']))));
                if (!isHTMLEmpty($desc)) {
                    $titleAlert = str_replace(array('"', "'"), array('``', "`"), $video['title']);
            ?>
                    <div>
                        <a href="#" onclick='avideoAlert("<?php echo $titleAlert; ?>", "<div style=\"max-height: 300px; overflow-y: scroll;overflow-x: hidden;\"><?php echo $desc; ?></div>", "info");return false;' data-toggle="tooltip" title="<?php echo __("Description"); ?>"><i class="far fa-file-alt"></i> <span class="hidden-md hidden-sm hidden-xs"><?php echo __("Description"); ?></span></a>
                    </div>
            <?php
                }
            }
            ?>
        </div>
    </div>
    <!-- createGalleryLiveSection end -->
<?php
}

function createChannelItem($users_id, $photoURL = "", $identification = "", $rowCount = 12)
{
    $total = Video::getTotalVideos(Video::SORT_TYPE_VIEWABLE, $users_id);
    if (empty($total)) {
        return false;
    }
    if (empty($photoURL)) {
        $photoURL = User::getPhoto($users_id);
    }
    if (empty($identification)) {
        $identification = User::getNameIdentificationById($users_id);
    }
?>
    <div class="clear clearfix">
        <h3 class="galleryTitle">
            <img src="<?php echo $photoURL; ?>" class="img img-circle img-responsive pull-left" style="max-height: 20px;" alt="Channel Owner">
            <span style="margin: 0 5px;">
                <?php
                echo $identification;
                ?>
            </span>
            <a class="btn btn-xs btn-default" href="<?php echo User::getChannelLink($users_id); ?>" style="margin: 0 10px;">
                <i class="fas fa-external-link-alt"></i>
            </a>
            <?php
            echo Subscribe::getButton($users_id);
            ?>
        </h3>
        <div class="">
            <?php
            $countCols = 0;
            unset($_POST['sort']);
            $_POST['sort']['created'] = "DESC";
            unsetCurrentPage();
            $_REQUEST['rowCount'] = $rowCount;
            $videos = Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, $users_id);
            createGallerySection($videos);
            ?>
        </div>
    </div>
<?php
}

$search = "";
$searchPhrase = "";

function clearSearch()
{
    global $search, $searchPhrase;
    $search = $_GET['search'];
    $searchPhrase = $_POST['searchPhrase'];
    unset($_GET['search']);
    unset($_POST['searchPhrase']);
}

function reloadSearch()
{
    global $search, $searchPhrase;
    $_GET['search'] = $search;
    $_POST['searchPhrase'] = $searchPhrase;
}

function getTrendingVideos($rowCount = 12, $screenColsLarge = 0, $screenColsMedium = 0, $screenColsSmall = 0, $screenColsXSmall = 0)
{
    global $global;
    $countCols = 0;
    unset($_POST['sort']);
    $_GET['sort']['trending'] = 1;
    $_REQUEST['current'] = getCurrentPage();
    $_REQUEST['rowCount'] = $rowCount;
    $videos = Video::getAllVideos(Video::SORT_TYPE_VIEWABLENOTUNLISTED);
    // need to add dechex because some times it return an negative value and make it fails on javascript playlists
    echo "<link href=\"" . getURL('plugin/Gallery/style.css') . "\" rel=\"stylesheet\" type=\"text/css\"/><div class='row gallery '>";
    $countCols = createGallerySection($videos, true, false, $screenColsLarge, $screenColsMedium, $screenColsSmall, $screenColsXSmall);
    echo "</div>";
    return $countCols;
}

function canPrintCategoryTitle($title)
{
    global $doNotRepeatCategoryTitle;
    if (!isset($doNotRepeatCategoryTitle)) {
        $doNotRepeatCategoryTitle = array();
    }
    if (in_array($title, $doNotRepeatCategoryTitle)) {
        return false;
    }
    $doNotRepeatCategoryTitle[] = $title;
    return true;
}

// Sections that have their own listing page, with the icons mainArea.php gives their rows.
function galleryListingSections()
{
    return [
        'Suggested' => ['SuggestedOrder', 'Suggested', 'fas fa-star'],
        'Trending' => ['TrendingOrder', 'Trending', 'fas fa-chart-line'],
        'DateAdded' => ['dateAddedOrder', 'Date added', 'far fa-calendar-alt'],
        'MostWatched' => ['mostWatchedOrder', 'Most watched', 'far fa-eye'],
        'MostPopular' => ['mostPopularOrder', 'Most popular', 'fas fa-fire'],
        'SortByName' => ['sortByNameOrder', 'Sort by name', 'fas fa-font'],
        'PrivateContent' => ['privateContentOrder', 'Private Content', 'fas fa-lock'],
    ];
}

// The listings enabled in Sort Sections, in the saved order, plus the one being shown.
function galleryListingLinks($obj, $sections, $showOnly)
{
    $known = galleryListingSections();
    $links = [];
    foreach ($sections as $section) {
        $name = $section['name'] ?? '';
        if (empty($known[$name])) {
            continue;
        }
        list($key, $title, $icon) = $known[$name];
        $current = $showOnly === $key || ($key === 'SuggestedOrder' && $showOnly === 'suggestedOrder');
        if (empty($section['active']) && !$current) {
            continue;
        }
        $custom = $obj->{"{$name}CustomTitle"} ?? '';
        $links[] = [
            'url' => getShowOnlyURL($key),
            'title' => trim(strip_tags(!empty($custom) ? $custom : __($title))),
            'icon' => $icon,
            'current' => $current,
        ];
    }
    return $links;
}

// schema.org BreadcrumbList; $items are [name, url] pairs from the home page to the current page.
function galleryBreadcrumbJSON($items)
{
    $list = [];
    foreach (array_values($items) as $index => $item) {
        $list[] = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $item[0], 'item' => $item[1]];
    }
    $data = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
    return '<script type="application/ld+json" class="doNotSepareteTag">'
        . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}

// Heading of a category page: name, number of videos, description and BreadcrumbList.
function galleryCategoryHeader($category, $total)
{
    global $config;
    $url = Category::getCategoryLinkFromName($category['clean_name']);
    $name = trim(strip_tags(__($category['name'])));
    $icon = !empty($category['iconClass']) ? $category['iconClass'] : 'fas fa-folder';
    $html = '<header class="galleryPageHeader"><h1 class="galleryTitle"><a href="' . $url . '">'
        . '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i> '
        . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</a>';
    if (!empty($total)) {
        $html .= ' <span class="galleryCount">' . intval($total) . ' ' . __($total == 1 ? 'Video' : 'Videos') . '</span>';
    }
    $html .= '</h1>';
    $text = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', (string) ($category['description'] ?? '')))));
    if ($text !== '') {
        $html .= '<p class="galleryCategoryDescription">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>';
        if (mb_strlen($text) > 180) {
            // Same full-text dialog as the category rows (mainAreaCategory.php).
            $duid = uniqid();
            $titleAlert = htmlspecialchars(json_encode($category['name']), ENT_QUOTES, 'UTF-8');
            $html .= '<a href="#" class="galleryReadMore" onclick=\'avideoAlertHTML(' . $titleAlert . ', "<div style=\"max-height: 300px; overflow-y: scroll;overflow-x: hidden;\" id=\"categoryDescriptionAlertContent' . $duid . '\" ></div>", "");$("#categoryDescriptionAlertContent' . $duid . '").html($("#categoryDescription' . $duid . '").html());return false;\'>'
                . '<i class="far fa-file-alt" aria-hidden="true"></i> ' . __('Read more') . '</a>'
                . '<div id="categoryDescription' . $duid . '" style="display: none;">' . textToLink(htmlentities($category['description'])) . '</div>';
        }
    }
    $html .= '</header>';
    $crumbs = [[$config->getWebSiteTitle(), getHomePageURL()]];
    if (!empty($category['parentId']) && $category['parentId'] > 0) {
        $parent = Category::getCategory($category['parentId']);
        if (!empty($parent['clean_name'])) {
            $crumbs[] = [trim(strip_tags(__($parent['name']))), Category::getCategoryLinkFromName($parent['clean_name'])];
        }
    }
    $crumbs[] = [$name, $url];
    return $html . galleryBreadcrumbJSON($crumbs);
}

// Header links of a listing page (/recently-added, /most-watched...): back to the home page and the other listings.
function galleryListingNav($obj)
{
    global $config;
    $showOnly = (string) ($_GET['showOnly'] ?? '');
    $links = galleryListingLinks($obj, Gallery::getSectionsOrder(), $showOnly);
    $html = '<nav class="galleryListingNav" aria-label="' . __('Sort') . '">'
        . '<a href="' . getHomePageURL() . '" class="btn btn-default galleryBack"><i class="fa fa-arrow-left" aria-hidden="true"></i> ' . __('Go Back') . '</a>';
    if (count($links) > 1) {
        $html .= '<div class="galleryChips">';
        foreach ($links as $link) {
            $html .= '<a class="galleryChip' . ($link['current'] ? ' btn-primary" aria-current="page"' : '"') . ' href="' . $link['url'] . '">'
                . '<i class="' . $link['icon'] . '" aria-hidden="true"></i> ' . htmlspecialchars($link['title'], ENT_QUOTES, 'UTF-8') . '</a>';
        }
        $html .= '</div>';
    }
    $html .= '</nav>';
    foreach ($links as $link) {
        if ($link['current']) {
            $html .= galleryBreadcrumbJSON([
                [$config->getWebSiteTitle(), getHomePageURL()],
                [$link['title'], $link['url']],
            ]);
        }
    }
    return $html;
}
?>
