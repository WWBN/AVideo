<?php
/**
 * Channel main page
 * Refactored: 2025‑07‑30
 *
 * – Simplified tab‑selection logic (single $activeTab source of truth)
 * – Replaced getChannelTabClass() with clearer helpers
 * – Preserved all original features and outputs
 */

global $global;
require_once $global['systemRootPath'] . 'objects/functionInfiniteScroll.php';

// -----------------------------------------------------------------------------
// BASIC SETUP
// -----------------------------------------------------------------------------
$isMyChannel = (User::isLogged() && $user_id == User::getId());
$user        = new User($user_id);

// Redirect if URL mismatch
if ($user->getBdId() != $user_id) {
    header("Location: {$global['webSiteRootURL']}channels");
    exit;
}

$global['isChannel']   = $user_id;
$_GET['channelName']   = $user->getChannelName();
$channelURL = $global['webSiteRootURL'] . 'channel/' . rawurlencode($_GET['channelName']);
$channelSearch = is_string($_REQUEST['search'] ?? '') ? getSearchVar() : '';
$channelSearch = is_scalar($channelSearch) ? mb_substr(trim(strip_tags((string) $channelSearch)), 0, 100, 'UTF-8') : '';

// Keep the Videos filter out of the other channel tabs.
$channelSearchRequest = [$_GET, $_POST, $_REQUEST];
unset($_GET['search'], $_POST['searchPhrase'], $_REQUEST['search'], $_REQUEST['searchPhrase']);

$timeLog = __FILE__ . " - channelName: {$_GET['channelName']}";
TimeLogStart($timeLog);

// -----------------------------------------------------------------------------
// GALLERY/PAGINATION CONFIG
// -----------------------------------------------------------------------------
$channelSortOptions = [
    'newest' => ['created', 'DESC', __('Newest')],
    'oldest' => ['created', 'ASC', __('Oldest')],
    'views' => ['views_count', 'DESC', __('Most watched')],
];
$channelSort = $_GET['sort'] ?? 'newest';
if (!is_string($channelSort) || !array_key_exists($channelSort, $channelSortOptions)) {
    $channelSort = 'newest';
}
// Shared listing helpers expect sort to be a column/direction array.
unset($_GET['sort'], $_REQUEST['sort']);
$_POST['sort'] = ['created' => 'DESC'];
$rowCount                 = 25;
$_REQUEST['rowCount']     = $rowCount;

// IMPORTANT: keep original visibility logic
if (empty($channelPassword) && !$isMyChannel) {
    $status       = 'a';
    $showUnlisted = false;
} else {
    $status       = Video::SORT_TYPE_VIEWABLE;
    $showUnlisted = true;
}

// Owner permissions
$ownerCanUplaodVideos = $user->getCanUpload() || $user->getIsAdmin() || AVideoPlugin::userCanUpload($user_id);

// -----------------------------------------------------------------------------
// TAB DATA GATHERING (preserve original behavior)
// -----------------------------------------------------------------------------
$uploadedVideos = $uploadedArticles = $uploadedAudio = $uploadedImages = [];
$uploadedTotalVideos = $uploadedTotalArticles = $uploadedTotalAudio = $uploadedTotalImages = 0;

$type = ''; // used to exclude article/audio/image when fetching "Videos"

if ($ownerCanUplaodVideos && $advancedCustomUser->showArticlesTab && AVideoPlugin::isEnabledByName('Articles')) {
    $uploadedTotalArticles = Video::getTotalVideos($status, $user_id, !isToHidePrivateVideos(), $showUnlisted, true, false, Video::$videoTypeArticle);
    if (!empty($uploadedTotalArticles)) {
        $uploadedArticles = Video::getAllVideos($status, $user_id, !isToHidePrivateVideos(), [], false, $showUnlisted, true, false, null, Video::$videoTypeArticle);
    }
    $type = 'notArticle';
}

if ($ownerCanUplaodVideos && $advancedCustomUser->showAudioTab) {
    $uploadedTotalAudio = Video::getTotalVideos($status, $user_id, !isToHidePrivateVideos(), $showUnlisted, true, false, Video::$videoTypeAudio);
    if (!empty($uploadedTotalAudio)) {
        $uploadedAudio = Video::getAllVideos($status, $user_id, !isToHidePrivateVideos(), [], false, $showUnlisted, true, false, null, Video::$videoTypeAudio);
    }
    if (empty($type)) {
        $type = 'notAudio';
    } else {
        $type = 'notArticleOrAudio';
    }
}

if ($ownerCanUplaodVideos && $advancedCustomUser->showImageTab) {
    $uploadedTotalImages = Video::getTotalVideos($status, $user_id, !isToHidePrivateVideos(), $showUnlisted, true, false, Video::$videoTypeImage);
    if (!empty($uploadedTotalImages)) {
        $uploadedImages = Video::getAllVideos($status, $user_id, !isToHidePrivateVideos(), [], false, $showUnlisted, true, false, null, Video::$videoTypeImage);
    }
}

$channelHasVideos = false;
if ($ownerCanUplaodVideos) {
    if ($channelSearch !== '') {
        // The explicit owner ID scopes both queries without the channel-name search fallback.
        unset($_GET['channelName'], $_REQUEST['channelName']);
        $_GET['search'] = $_REQUEST['search'] = $_POST['searchPhrase'] = $channelSearch;
    }
    $uploadedTotalVideos = (int) Video::getTotalVideos($status, $user_id, !isToHidePrivateVideos(), $showUnlisted, true, false, $type);
    if (!empty($uploadedTotalVideos)) {
        [$channelSortColumn, $channelSortDirection] = $channelSortOptions[$channelSort];
        $_POST['sort'] = [$channelSortColumn => $channelSortDirection];
        $uploadedVideos = Video::getAllVideos($status, $user_id, !isToHidePrivateVideos(), [], false, $showUnlisted, true, false, null, $type);
        unset($_POST['sort']);
    }
    $channelHasVideos = !empty($uploadedVideos);
    if ($channelSearch !== '') {
        unset($_GET['search'], $_REQUEST['search'], $_POST['searchPhrase'], $_REQUEST['searchPhrase']);
        $_GET['channelName'] = $channelSearchRequest[0]['channelName'];
        if (isset($channelSearchRequest[2]['channelName'])) {
            $_REQUEST['channelName'] = $channelSearchRequest[2]['channelName'];
        }
        if (!$channelHasVideos) {
            $channelHasVideos = $uploadedTotalVideos > 0 || Video::getTotalVideos($status, $user_id, !isToHidePrivateVideos(), $showUnlisted, true, false, $type) > 0;
        }
    }
}

TimeLogEnd($timeLog, __LINE__);
$totalPages = ceil($uploadedTotalVideos / $rowCount);

unset($_POST['sort']);
unset($_POST['rowCount']);
unset($_POST['current']);

$get           = ['channelName' => $_GET['channelName']];
$palyListsObj  = AVideoPlugin::getObjectDataIfEnabled('PlayLists');
TimeLogEnd($timeLog, __LINE__);
$obj           = AVideoPlugin::getObjectData("YouPHPFlix2");

if ($advancedCustomUser->showChannelLiveTab) {
    $liveVideos = getLiveVideosFromUsers_id($user_id);
}

// Determine which tabs exist
$showChannelHomeTab     = $advancedCustomUser->showChannelHomeTab   && $ownerCanUplaodVideos && $channelHasVideos;
$showChannelVideosTab   = $advancedCustomUser->showChannelVideosTab && $ownerCanUplaodVideos && $channelHasVideos;
$showChannelProgramsTab = $advancedCustomUser->showChannelProgramsTab && !empty($palyListsObj);
$totalPrograms = $showChannelProgramsTab ? PlayList::getTotalFromUser($user_id, !$isMyChannel, false, 0, 0, true) : 0;

$channelShowBranding = empty($advancedCustomUser->doNotShowTopBannerOnChannel);
$channelBackgroundType = isMobile() ? User::$channel_artDesktopMin : User::$channel_artDesktopMax;
$channelBackgroundURL = $user->getBackgroundURL($channelBackgroundType);
$channelHasCover = $channelShowBranding && is_file($global['systemRootPath'] . $channelBackgroundURL);
$channelMobileBackgroundURL = $user->getBackgroundURL(User::$channel_artDesktopMin);

// -----------------------------------------------------------------------------
// TAB LOGIC – single source of truth
// -----------------------------------------------------------------------------
require_once $global['systemRootPath'] . 'objects/functions.php'; // provides getCurrentPage(), resetCurrentPage(), etc.

// Decide default tab if none provided
$availableTabs = array_filter([
    'channelHome' => $showChannelHomeTab,
    'channelVideos' => $showChannelVideosTab,
    'channelArticles' => !empty($uploadedTotalArticles),
    'channelAudio' => !empty($uploadedTotalAudio),
    'channelImages' => !empty($uploadedTotalImages),
    'channelPlayLists' => $showChannelProgramsTab && !empty($totalPrograms),
]);
$defaultTab = key($availableTabs) ?: '';

// Keep compatibility with "Videos gets active when page > 1"
$activeTab = $_GET['tab'] ?? ((getCurrentPage() != 1 && $showChannelVideosTab) ? 'channelVideos' : $defaultTab);
if (!is_string($activeTab) || !isset($availableTabs[$activeTab])) {
    $activeTab = $defaultTab;
}

$channelFeatureId = 0;
$channelFeatureChoices = [];
$channelFeature = null;
$channelFeatureEditor = $isMyChannel && $advancedCustomUser->showChannelHomeTab && $ownerCanUplaodVideos
    && isset($channelFeaturedVideos) && is_callable($channelFeaturedVideos);
$featureResult = $_GET['featuredResult'] ?? '';
$showFeatureResult = in_array($featureResult, ['saved', 'failed'], true);
$editChannelFeature = $channelFeatureEditor && (($_GET['editFeatured'] ?? '') === '1' || $showFeatureResult);
if (isset($channelFeaturedVideos) && is_callable($channelFeaturedVideos) && ($editChannelFeature || $showChannelHomeTab)) {
    $storedFeature = $user->getExternalOption('channelFeaturedVideoId');
    if ((is_int($storedFeature) || is_string($storedFeature)) && (string) (int) $storedFeature === (string) $storedFeature && (int) $storedFeature > 0) {
        $channelFeatureId = (int) $storedFeature;
    }
    if ($editChannelFeature) {
        $channelFeatureChoices = $channelFeaturedVideos($user_id);
    } elseif ($channelFeatureId && !User::hasBLockedUser($user_id)) {
        $channelFeatureChoices = $channelFeaturedVideos($user_id, $channelFeatureId);
    }
    $channelFeature = $channelFeatureChoices[$channelFeatureId] ?? null;
}

// Helpers to produce CSS classes
function tabButtonClass(string $tab): string
{
    global $activeTab;
    return $activeTab === $tab ? ' active ' : '';
}
function tabContentClass(string $tab): string
{
    global $activeTab;
    return $activeTab === $tab ? ' active fade in ' : ' fade ';
}

?>
<link href="<?php echo getURL('view/css/social.css'); ?>" rel="stylesheet" type="text/css" />
<div class="clearfix"></div>
<div class="panel panel-default channel-layout<?php echo $channelHasCover ? ' channel-has-cover' : ''; ?>">
    <div class="panel-body">
        <div class="gallery galleryLayout">
            <div class="row clearfix">
                <div class="col-lg-12 col-sm-12 col-xs-12">
                    <center style="margin:5px;">
                        <?php
                        $getAdsChannelLeaderBoardTop = getAdsChannelLeaderBoardTop();
                        if (!empty($getAdsChannelLeaderBoardTop)) {
                            echo $getAdsChannelLeaderBoardTop;
                        } else {
                            echo "<!-- ";
                            echo "getAdsChannelLeaderBoardTop is empty ";
                            echo implode(', ', ADs::getAdsCodeReason('channelLeaderBoardTop'));
                            echo " -->";
                        }
                        ?>
                    </center>
                </div>
            </div>

            <?php if ($channelHasCover) { ?>
                <a class="channel-cover" href="<?php echo User::getWebsite($user_id); ?>" target="_blank">
                    <picture>
                        <?php if (is_file($global['systemRootPath'] . $channelMobileBackgroundURL)) { ?>
                            <source media="(max-width: 767px)" srcset="<?php echo getURL($channelMobileBackgroundURL); ?>" />
                        <?php } ?>
                        <img src="<?php echo getURL($channelBackgroundURL); ?>" alt="" />
                    </picture>
                </a>
            <?php } ?>

            <style>
                .channel-layout .channel-identity .channel-stats {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 4px 6px;
                    margin: 4px 0 8px;
                    font-size: 13px;
                    overflow-wrap: anywhere;
                }
                .channel-layout .channel-identity .social-network {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 8px;
                }
                .channel-layout .channel-identity .social-network li {
                    margin: 0;
                }
                .channel-layout .channel-identity .social-network li a {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    min-width: 44px;
                    min-height: 44px;
                }
                .channel-layout .channel-identity .social-network li a i {
                    margin: 0;
                    line-height: 1;
                }
                .channel-layout .channel-identity .social-network li a:focus-visible,
                #channelFeaturedSettings:focus-visible,
                #channelFeaturedSettings :focus-visible,
                #channelFeaturedPlayer:focus-visible {
                    outline: 2px solid currentColor;
                    outline-offset: 2px;
                }
                #channelFeaturedSettings { margin: 8px 0 16px; max-width: 100%; scroll-margin-top: calc(var(--navbar-height, 50px) + 12px); }
                a#channelFeaturedSettings, #channelFeaturedSettings summary { cursor: pointer; display: list-item; width: fit-content; max-width: 100%; padding: 12px 0; font-weight: bold; }
                a#channelFeaturedSettings { display: inline-block; min-height: 44px; }
                details#channelFeaturedSettings { min-width: 0; width: 100%; box-sizing: border-box; }
                #channelFeaturedSettings form {
                    display: block;
                    width: 100%;
                    max-width: 42em;
                    min-width: 0;
                    box-sizing: border-box;
                }
                #channelFeaturedSettings select, #channelFeaturedSettings button {
                    display: block;
                    float: none;
                    width: 100%;
                    max-width: 100%;
                    min-width: 0;
                    min-height: 44px;
                    margin: 0;
                    box-sizing: border-box;
                }
                #channelFeaturedSettings button { margin-top: 8px; }
                @media (min-width: 768px) {
                    #channelFeaturedSettings form { display: flex; align-items: center; gap: 8px; }
                    #channelFeaturedSettings select { flex: 1 1 0; }
                    #channelFeaturedSettings button { width: auto; margin-top: 0; }
                }
                #channelFeaturedHero { margin-bottom: 20px; }
                #channelFeaturedHero h2 { overflow-wrap: anywhere; }
                #channelFeaturedPlayer { display: block; width: 100%; aspect-ratio: 16 / 9; height: auto; border: 0; }
                @media (prefers-reduced-motion: reduce) {
                    #channelFeaturedSettings .form-control, #channelFeaturedSettings .btn { transition: none; }
                }
            </style>
            <div class="row channel-heading">
                <?php if ($channelShowBranding) { ?>
                    <div class="channel-avatar">
                        <img src="<?php echo User::getPhoto($user_id); ?>" alt="<?php echo htmlspecialchars($user->getNameIdentificationBd(), ENT_QUOTES, 'UTF-8'); ?>" class="img-responsive img-thumbnail" />
                    </div>
                <?php } ?>
                <div class="channel-identity">
                    <h1>
                        <?php echo $user->getNameIdentificationBd(); ?>
                        <?php echo User::getEmailVerifiedIcon($user_id); ?>
                    </h1>
                    <?php
                    $channelStats = [];
                    if ($showChannelVideosTab && !User::hasBLockedUser($user_id)) {
                        $channelStats[] = $uploadedTotalVideos . ' ' . __('Videos');
                        // Filtered or incomplete listings cannot provide a channel view total.
                        if ($channelSearch === '' && empty($advancedCustom->doNotDisplayViews) && is_array($uploadedVideos)
                            && count($uploadedVideos) === $uploadedTotalVideos) {
                            $channelViewCounts = array_column($uploadedVideos, 'views_count');
                            if (count($channelViewCounts) === $uploadedTotalVideos
                                && count(array_filter($channelViewCounts, 'is_numeric')) === $uploadedTotalVideos) {
                                $channelStats[] = number_format(array_sum($channelViewCounts)) . ' ' . __('Views');
                            }
                        }
                    }
                    $channelCreated = is_callable([$user, 'getCreated']) ? $user->getCreated() : ($user->created ?? null);
                    if (is_string($channelCreated) && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: [01]\d:[0-5]\d:[0-5]\d| 2[0-3]:[0-5]\d:[0-5]\d)?$/D', $channelCreated, $channelDate)
                        && checkdate((int) $channelDate[2], (int) $channelDate[3], (int) $channelDate[1])) {
                        $channelStats[] = __('Joined') . ' ' . $channelDate[1];
                    }
                    if (!empty($channelStats)) { ?>
                        <p class="channel-stats text-muted">
                            <?php foreach ($channelStats as $channelStatIndex => $channelStat) { ?>
                                <?php if ($channelStatIndex > 0) { ?><span aria-hidden="true">&middot;</span><?php } ?>
                                <span><?php echo htmlspecialchars($channelStat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                            <?php } ?>
                        </p>
                    <?php } ?>
                    <ul class="social-network social-circle">
                        <?php
                        $socialMedia = CustomizeUser::getSocialMedia();
                        foreach ($socialMedia as $platform => $details) {
                            if ($details['isActive']) {
                                $url = User::getSocialMediaURL($platform, $user_id);
                                if (!empty($url)) {
                        ?>
                                    <li>
                                        <a href="<?php echo $url; ?>" target="_blank" class="<?php echo $details['class']; ?>" title="<?php echo $details['label']; ?>" data-toggle="tooltip">
                                            <i class="<?php echo $details['icon']; ?>"></i>
                                        </a>
                                    </li>
                        <?php
                                }
                            }
                        }
                        ?>
                    </ul>
                </div>
                <div class="channel-actions">
                    <?php echo AVideoPlugin::getChannelPageButtons($user_id); ?>
                </div>
            </div>

            <?php if ($channelFeatureEditor) {
                $featureLabel = htmlspecialchars(__('Featured video'), ENT_QUOTES, 'UTF-8');
                if (!$editChannelFeature) { ?>
                <a id="channelFeaturedSettings" href="<?php echo htmlspecialchars($channelURL . '?editFeatured=1#channelFeaturedSettings', ENT_QUOTES, 'UTF-8'); ?>"><?php echo $featureLabel; ?></a>
                <?php } else { ?>
                <details id="channelFeaturedSettings" open>
                    <summary><?php echo $featureLabel; ?></summary>
                    <?php if ($showFeatureResult) { ?>
                        <?php if ($featureResult === 'saved') { ?>
                            <p class="alert alert-success" role="status"><?php echo htmlspecialchars(__('Featured video saved.'), ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php } else { ?>
                            <p class="alert alert-danger" role="alert"><?php echo htmlspecialchars(__('Could not save the featured video. Please try again.'), ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php } ?>
                    <?php } ?>
                    <form method="post" action="<?php echo htmlspecialchars($channelURL, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="channelAction" value="saveFeaturedVideo">
                        <input type="hidden" name="globalToken" value="<?php echo htmlspecialchars(getToken(), ENT_QUOTES, 'UTF-8'); ?>">
                        <label class="sr-only" for="channelFeaturedVideo"><?php echo $featureLabel; ?></label>
                        <select id="channelFeaturedVideo" name="featuredVideo" class="form-control">
                            <option value="0"<?php echo !$channelFeature ? ' selected' : ''; ?>><?php echo htmlspecialchars(__('None'), ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php foreach ($channelFeatureChoices as $featureId => $featureChoice) { ?>
                                <option value="<?php echo (int) $featureId; ?>"<?php echo $featureId === $channelFeatureId ? ' selected' : ''; ?>><?php echo htmlspecialchars($featureChoice['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false); ?></option>
                            <?php } ?>
                        </select>
                        <button type="submit" class="btn btn-primary"><?php echo htmlspecialchars(__('Save'), ENT_QUOTES, 'UTF-8'); ?></button>
                    </form>
                </details>
                <?php } ?>
            <?php } ?>

            <?php
            $about = html_entity_decode($user->getAbout(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!empty($about)) {
                // Decode legacy stored content, then purify it before rendering.
                require_once $global['systemRootPath'] . 'objects/channelAboutHTML.php';
                $about = purifyChannelAboutHTML($about, $global['webSiteRootURL'], getCacheDir());
            }
            if (trim($about) !== '') {
            ?>
            <div id="aboutArea" class="channel-about">
                <?php
                if (!empty($advancedCustomUser->showAllAboutTextOnChannel)) {
                    echo $about;
                } else {
                ?>
                    <style>
                        @media (max-width: 767px) {
                            #aboutAreaShowMoreBtn {
                                min-height: 44px;
                                padding: 8px 16px;
                                font-size: 14px;
                            }
                        }
                    </style>
                    <div id="aboutAreaPreContent">
                        <div id="aboutAreaContent">
                            <?php echo $about; ?>
                        </div>
                    </div>
                    <button onclick="$('#aboutArea').toggleClass('expanded');" class="btn btn-xs btn-default" id="aboutAreaShowMoreBtn">
                        <span class="showMore"><i class="fas fa-caret-down"></i> <?php echo __("Show More"); ?></span>
                        <span class="showLess"><i class="fas fa-caret-up"></i> <?php echo __("Show Less"); ?></span>
                    </button>
                <?php } ?>
            </div>
            <?php } ?>

            <script>
                $(document).ready(function() {
                    if ($('#aboutAreaContent').outerHeight() > $('#aboutAreaPreContent').height()) {
                        $('#aboutAreaShowMoreBtn').show();
                    }
                });
            </script>

            <?php if (!User::hasBLockedUser($user_id)) { ?>
                <div id="channelLive">
                    <?php if (!empty($liveVideos)) { createGallerySection($liveVideos, false); } ?>
                </div>

                <div class="tabbable-panel">
                    <div class="tabbable-line">
                        <?php if (!empty($availableTabs)) { ?>
                        <style>
                            @media (max-width: 767px) {
                                .channel-page {
                                    max-width: 100%;
                                    overflow-x: clip;
                                }
                                .channel-layout .galleryLayout > .row {
                                    margin-left: 0;
                                    margin-right: 0;
                                }
                                .channel-layout .channel-heading {
                                    display: flex;
                                    flex-wrap: wrap;
                                }
                                .channel-layout .channel-identity,
                                .channel-layout .channel-identity .channel-stats,
                                .channel-layout .channel-identity .channel-stats > span {
                                    min-width: 0;
                                    max-width: 100%;
                                    white-space: normal;
                                    overflow-wrap: anywhere;
                                }
                                .channel-layout .channel-identity {
                                    flex: 1 1 160px;
                                }
                                .channel-layout .tabbable-line > ul.nav.nav-tabs {
                                    display: flex;
                                    flex-wrap: nowrap;
                                    overflow-x: auto;
                                    -webkit-overflow-scrolling: touch;
                                }
                                .channel-layout .tabbable-line > ul.nav.nav-tabs > li.nav-item {
                                    white-space: nowrap;
                                    flex-shrink: 0;
                                }
                            }
                        </style>
                        <ul class="nav nav-tabs">
                            <?php if ($showChannelHomeTab) { ?>
                                <li class="nav-item <?php echo tabButtonClass('channelHome'); ?>">
                                    <a class="nav-link" href="#channelHome" data-toggle="tab" aria-expanded="false">
                                        <i class="fas fa-home"></i> <span class="labelUpperCase"><?php echo __('Home'); ?></span>
                                    </a>
                                </li>
                            <?php } ?>

                            <?php if ($showChannelVideosTab) { echo PHP_EOL . '<!-- showChannelVideosTab -->' . PHP_EOL; ?>
                                <li class="nav-item <?php echo tabButtonClass('channelVideos'); ?>">
                                    <a class="nav-link" href="#channelVideos" data-toggle="tab" aria-expanded="false">
                                        <i class="fas fa-file-video"></i> <span class="labelUpperCase"><?php echo __('Videos'); ?></span> <span class="badge"><?php echo $uploadedTotalVideos; ?></span>
                                    </a>
                                </li>
                            <?php } else {
                                if (!$advancedCustomUser->showChannelVideosTab) echo PHP_EOL . '<!-- NOT showChannelVideosTab -->' . PHP_EOL;
                                if (!$ownerCanUplaodVideos) echo PHP_EOL . '<!-- NOT ownerCanUplaodVideos -->' . PHP_EOL;
                                if (empty($uploadedVideos)) echo PHP_EOL . '<!-- empty uploadedVideos -->' . PHP_EOL;
                            } ?>

                            <?php if (!empty($uploadedTotalArticles)) { ?>
                                <li class="nav-item <?php echo tabButtonClass('channelArticles'); ?>">
                                    <a class="nav-link" href="#channelArticles" data-toggle="tab" aria-expanded="false">
                                        <i class="far fa-file-alt"></i> <span class="labelUpperCase"><?php echo __('Articles'); ?></span> <span class="badge"><?php echo $uploadedTotalArticles; ?></span>
                                    </a>
                                </li>
                            <?php } ?>

                            <?php if (!empty($uploadedTotalAudio)) { ?>
                                <li class="nav-item <?php echo tabButtonClass('channelAudio'); ?>">
                                    <a class="nav-link" href="#channelAudio" data-toggle="tab" aria-expanded="false">
                                        <i class="fas fa-file-audio"></i> <span class="labelUpperCase"><?php echo __('Audio'); ?></span> <span class="badge"><?php echo $uploadedTotalAudio; ?></span>
                                    </a>
                                </li>
                            <?php } ?>

                            <?php if (!empty($uploadedTotalImages)) { ?>
                                <li class="nav-item <?php echo tabButtonClass('channelImages'); ?>">
                                    <a class="nav-link" href="#channelImages" data-toggle="tab" aria-expanded="false">
                                        <i class="fa-solid fa-images"></i>
                                        <span class="labelUpperCase"><?php echo __("Images"); ?></span>
                                        <span class="badge"><?php echo $uploadedTotalImages; ?></span>
                                    </a>
                                </li>
                            <?php } ?>

                            <?php
                            if ($showChannelProgramsTab) {
                                if ($totalPrograms) {
                            ?>
                                <li class="nav-item <?php echo tabButtonClass('channelPlayLists'); ?>" id="channelPlayListsLi">
                                    <a class="nav-link" href="#channelPlayLists" data-toggle="tab" aria-expanded="true">
                                        <i class="fas fa-list"></i> <span class="labelUpperCase"><?php echo __($palyListsObj->name); ?></span> <span class="badge"><?php echo $totalPrograms; ?></span>
                                    </a>
                                </li>
                            <?php } } ?>
                        </ul>
                        <?php } ?>

                        <div class="tab-content clearfix">
                            <?php if ($showChannelHomeTab) { ?>
                                <style>#bigVideo { top: 0 !important; }</style>
                                <div class="tab-pane <?php echo tabContentClass('channelHome'); ?>" id="channelHome">
                                    <?php
                                    $featuredEmbed = '';
                                    if ($channelFeature) {
                                        $featuredEmbed = $global['webSiteRootURL'] . 'view/videoEmbeded.php?v=' . (int) $channelFeatureId . '&autoplay=0&controls=1';
                                    }
                                    if (!empty($featuredEmbed)) {
                                        $featuredTitle = htmlspecialchars($channelFeature['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
                                    ?>
                                        <section id="channelFeaturedHero" class="row clearfix" aria-labelledby="channelFeaturedTitle">
                                            <div class="col-xs-12">
                                                <h2 id="channelFeaturedTitle"><?php echo $featuredTitle; ?></h2>
                                                <iframe id="channelFeaturedPlayer" loading="lazy" title="<?php echo $featuredTitle; ?>" src="<?php echo htmlspecialchars($featuredEmbed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false); ?>" allow="fullscreen; picture-in-picture" allowfullscreen></iframe>
                                                <script>
                                                    $(document).on('hidden.bs.tab', '.channel-layout a[href="#channelHome"]', function () {
                                                        const frame = document.getElementById('channelFeaturedPlayer');
                                                        frame?.contentDocument?.querySelectorAll('video, audio').forEach(media => media.pause());
                                                    });
                                                </script>
                                            </div>
                                        </section>
                                    <?php } ?>
                                    <?php
                                    // Keep original YouPHPFlix2 setup
                                    $obj = AVideoPlugin::getObjectData("YouPHPFlix2");
                                    if (!is_object($obj)) {
                                        $obj = new stdClass();
                                    }
                                    // this plugin's own copy of the flag may be stale if the operator manages it via a different gallery plugin
                                    $obj->hidePrivateVideos = isToHidePrivateVideos();
                                    $obj->BigVideo                 = empty($featuredEmbed);
                                    $obj->PlayList                 = false;
                                    $obj->Channels                 = false;
                                    $obj->Trending                 = false;
                                    $obj->pageDots                 = false;
                                    $obj->TrendingAutoPlay         = false;
                                    $obj->maxVideos                = 12;
                                    $obj->Suggested                = false;
                                    $obj->paidOnlyLabelOverPoster  = false;
                                    $obj->DateAdded                = true;
                                    $obj->DateAddedAutoPlay        = true;
                                    $obj->MostPopular              = false;
                                    $obj->MostWatched              = false;
                                    $obj->SortByName               = false;
                                    $obj->Categories               = false;
                                    $obj->playVideoOnFullscreen    = false;
                                    $obj->titleLabel               = true;
                                    $obj->RemoveBigVideoDescription= true;

                                    include $global['systemRootPath'] . 'plugin/YouPHPFlix2/view/modeFlixBody.php';

                                    if (class_exists('PlayList') && AVideoPlugin::isEnabledByName('PlayLists')
                                        && function_exists('createGallerySection') && AVideoPlugin::loadPluginIfEnabled('PlayLists')) {
                                        $homePlaylistRequest = [$_GET, $_POST, $_REQUEST];
                                        $homePlaylistObj = $obj;
                                        unset($_GET['channelName'], $_REQUEST['channelName'], $_REQUEST['searchPlaylist']);
                                        $_GET['current'] = $_POST['current'] = $_REQUEST['current'] = 1;
                                        $_POST['sort'] = ['created' => 'DESC'];
                                        $homePlaylists = PlayList::getAllFromUser($user_id, true, false, 0, 0, false);
                                        unset($_POST['sort']);
                                        $homePlaylistCount = 0;
                                        foreach ($homePlaylists ?: [] as $homePlaylist) {
                                            $homePlaylistId = (int) ($homePlaylist['id'] ?? 0);
                                            if ($homePlaylistId < 1 || ($homePlaylist['status'] ?? '') !== 'public'
                                                || empty($homePlaylist['videos']) || !is_string($homePlaylist['name'] ?? null)
                                                || trim($homePlaylist['name']) === '') {
                                                continue;
                                            }
                                            // Shared playlist snapshots do not enforce the viewer's group and unlisted restrictions.
                                            $homeVideoIds = PlayList::getVideosIdFromPlaylist($homePlaylistId);
                                            if (empty($homeVideoIds)) {
                                                continue;
                                            }
                                            $homeVideos = Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, false, $isMyChannel, $homeVideoIds, false, $isMyChannel);
                                            if (empty($homeVideos)) {
                                                continue;
                                            }
                                            $homeSlice = array_slice(PlayList::sortVideos($homeVideos, $homeVideoIds), 0, 6);
                                            $homePlaylistURL = htmlspecialchars(PlayLists::getLink($homePlaylistId), ENT_QUOTES, 'UTF-8');
                                            if ($homePlaylistCount === 0) {
                                    ?>
                                        <style>
                                            #channelHome .channelHomePlaylistRow { clear: both; }
                                            #channelHome .channelHomePlaylistRow > header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin: 20px 0 10px; }
                                            #channelHome .channelHomePlaylistRow h3 { margin: 0; min-width: 0; overflow-wrap: anywhere; }
                                            #channelHome .channelHomePlaylistRow > header a { display: inline-flex; align-items: center; min-height: 44px; max-width: 100%; overflow-wrap: anywhere; }
                                            #channelHome .channelHomePlaylistRow > header a:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
                                            @media (prefers-reduced-motion: reduce) {
                                                #channelHome .channelHomePlaylistRow a { transition: none; }
                                            }
                                        </style>
                                    <?php } ?>
                                        <section class="channelHomePlaylistRow" aria-labelledby="chpl-<?php echo $homePlaylistId; ?>">
                                            <header>
                                                <h3 id="chpl-<?php echo $homePlaylistId; ?>">
                                                    <a href="<?php echo $homePlaylistURL; ?>"><?php echo htmlspecialchars($homePlaylist['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false); ?></a>
                                                </h3>
                                                <a href="<?php echo $homePlaylistURL; ?>" aria-labelledby="chpl-link-<?php echo $homePlaylistId; ?> chpl-<?php echo $homePlaylistId; ?>">
                                                    <span id="chpl-link-<?php echo $homePlaylistId; ?>"><?php echo htmlspecialchars(__('Playlist'), ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <i class="fas fa-angle-right fa-fw" aria-hidden="true"></i>
                                                </a>
                                            </header>
                                            <?php createGallerySection($homeSlice, false, true, 6, 4, 3, 2, false); ?>
                                        </section>
                                    <?php
                                            if (++$homePlaylistCount === 3) {
                                                break;
                                            }
                                        }
                                        [$_GET, $_POST, $_REQUEST] = $homePlaylistRequest;
                                        $obj = $homePlaylistObj;
                                    }
                                    ?>
                                </div>
                            <?php } ?>

                            <?php if ($showChannelVideosTab) { ?>
                                <div class="tab-pane <?php echo tabContentClass('channelVideos'); ?>" id="channelVideos">
                                    <style>
                                        #channelVideos .channel-video-heading { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
                                        #channelVideos .channel-video-search { order: 1; width: 24em; max-width: 100%; min-width: 0; margin: 0 0 0 auto; }
                                        #channelVideos .channel-video-search .input-group { width: 100%; }
                                        #channelVideos .channel-video-search .form-control { min-width: 0; min-height: 44px; }
                                        #channelVideos .channel-video-search .btn { min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
                                        #channelVideos .channel-video-sort { order: 2; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; max-width: 100%; min-width: 0; margin: 0; }
                                        #channelVideos .channel-video-sort label { margin: 0; }
                                        #channelVideosSort { width: auto; max-width: 100%; min-width: 0; min-height: 44px; }
                                        @media (max-width: 767px) {
                                            #channelVideos .channel-video-search, #channelVideos .channel-video-sort, #channelVideosSort { width: 100%; }
                                        }
                                        @media (prefers-reduced-motion: reduce) {
                                            #channelVideos .channel-video-search .form-control, #channelVideos .channel-video-search .btn, #channelVideosSort { transition: none; }
                                        }
                                    </style>
                                    <div class="panel panel-default">
                                        <div class="panel-heading channel-video-heading">
                                            <?php $channelSearchLabel = htmlspecialchars(__('Search'), ENT_QUOTES, 'UTF-8'); ?>
                                            <form class="channel-video-search" method="get" action="<?php echo htmlspecialchars($channelURL, ENT_QUOTES, 'UTF-8'); ?>" role="search">
                                                <input type="hidden" name="tab" value="channelVideos">
                                                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($channelSort, ENT_QUOTES, 'UTF-8'); ?>">
                                                <label class="sr-only" for="channelVideoSearch"><?php echo $channelSearchLabel; ?></label>
                                                <div class="input-group">
                                                    <input type="search" class="form-control" id="channelVideoSearch" name="search" maxlength="100" placeholder="<?php echo $channelSearchLabel; ?>" value="<?php echo htmlspecialchars($channelSearch, ENT_QUOTES, 'UTF-8'); ?>">
                                                    <span class="input-group-btn">
                                                        <button type="submit" class="btn btn-primary" aria-label="<?php echo $channelSearchLabel; ?>"><i class="fas fa-search" aria-hidden="true"></i></button>
                                                        <?php if ($channelSearch !== '') { ?>
                                                            <a class="btn btn-default" href="<?php echo htmlspecialchars($channelURL . '?tab=channelVideos&sort=' . urlencode($channelSort), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__('Clear'), ENT_QUOTES, 'UTF-8'); ?></a>
                                                        <?php } ?>
                                                    </span>
                                                </div>
                                            </form>
                                            <form class="channel-video-sort" method="get" action="<?php echo htmlspecialchars($channelURL, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="tab" value="channelVideos">
                                                <?php if ($channelSearch !== '') { ?>
                                                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($channelSearch, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php } ?>
                                                <label for="channelVideosSort"><?php echo htmlspecialchars(__('Sort by'), ENT_QUOTES, 'UTF-8'); ?></label>
                                                <select name="sort" id="channelVideosSort" class="form-control input-sm" onchange="this.form.submit()">
                                                    <?php foreach ($channelSortOptions as $channelSortKey => $channelSortOption) { ?>
                                                        <option value="<?php echo htmlspecialchars($channelSortKey, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $channelSort === $channelSortKey ? ' selected' : ''; ?>><?php echo htmlspecialchars($channelSortOption[2], ENT_QUOTES, 'UTF-8'); ?></option>
                                                    <?php } ?>
                                                </select>
                                                <noscript><button type="submit" class="btn btn-default btn-sm"><?php echo htmlspecialchars(__('Apply'), ENT_QUOTES, 'UTF-8'); ?></button></noscript>
                                            </form>
                                            <?php if ($isMyChannel) { ?>
                                                <a href="<?php echo $global['webSiteRootURL']; ?>mvideos" class="btn btn-success ">
                                                    <i class="fa-solid fa-film"></i>
                                                    <i class="fa-solid fa-headphones"></i>
                                                    <?php echo __("My videos"); ?>
                                                </a>
                                            <?php } else {
                                                echo __("Videos");
                                            }
                                            echo AVideoPlugin::getChannelButton();
                                            ?>
                                        </div>
                                        <div class="panel-body">
                                            <?php
                                            if ($channelSearch !== '' && empty($uploadedVideos)) { ?>
                                                <p class="text-muted" role="status"><?php echo htmlspecialchars(__('No results found!'), ENT_QUOTES, 'UTF-8'); ?></p>
                                            <?php }
                                            $video = false;
                                            if ($channelSearch === '' && $advancedCustomUser->showBigVideoOnChannelVideosTab && !empty($uploadedVideos[0])) {
                                                $video = $uploadedVideos[0];
                                                $obj = new stdClass();
                                                $obj->BigVideo = true;
                                                $obj->Description = false;
                                                include $global['systemRootPath'] . 'plugin/Gallery/view/BigVideo.php';
                                                if (empty($suggestedOrPinnedFound)) {
                                                    unset($uploadedVideos[0]);
                                                }
                                            }
                                            ?>
                                            <div class="row">
                                                <?php
                                                TimeLogEnd($timeLog, __LINE__);
                                                if (!empty($uploadedVideos)) {
                                                    createGallerySection($uploadedVideos, false);
                                                }
                                                TimeLogEnd($timeLog, __LINE__);
                                                ?>
                                            </div>
                                        </div>
                                        <div class="panel-footer">
                                            <?php
                                            echo getPagination(
                                                $totalPages,
                                                $channelURL . '?current=_pageNum_&tab=channelVideos&sort=' . urlencode($channelSort) . ($channelSearch !== '' ? '&search=' . urlencode($channelSearch) : ''),
                                                $rowCount,
                                                '',
                                                '#channelVideos',
                                                true,
                                                'channelVideos'
                                            );
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>

                            <?php if (!empty($uploadedTotalArticles)) { ?>
                                <div class="tab-pane <?php echo tabContentClass('channelArticles'); ?>" id="channelArticles">
                                    <div class="panel panel-default">
                                        <div class="panel-heading">
                                            <?php if ($isMyChannel) { ?>
                                                <a href="<?php echo $global['webSiteRootURL']; ?>mvideos" class="btn btn-success ">
                                                    <i class="far fa-newspaper"></i>
                                                    <?php echo __("Articles"); ?>
                                                </a>
                                            <?php } else {
                                                echo __("Articles");
                                            }
                                            echo AVideoPlugin::getChannelButton();
                                            ?>
                                        </div>
                                        <div class="panel-body">
                                            <div class="row">
                                                <?php
                                                TimeLogEnd($timeLog, __LINE__);
                                                createGallerySection($uploadedArticles, false);
                                                TimeLogEnd($timeLog, __LINE__);
                                                ?>
                                            </div>
                                        </div>
                                        <div class="panel-footer">
                                            <?php
                                            $totalPagesArticles = ceil($uploadedTotalArticles / $rowCount);
                                            echo getPagination($totalPagesArticles, "{$global['webSiteRootURL']}channel/{$_GET['channelName']}?current=_pageNum_&tab=channelArticles");
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>

                            <?php if (!empty($uploadedTotalAudio)) { ?>
                                <div class="tab-pane <?php echo tabContentClass('channelAudio'); ?>" id="channelAudio">
                                    <div class="panel panel-default">
                                        <div class="panel-heading">
                                            <?php if ($isMyChannel) { ?>
                                                <a href="<?php echo $global['webSiteRootURL']; ?>mvideos" class="btn btn-success ">
                                                    <i class="fa-solid fa-headphones"></i>
                                                    <?php echo __("Audio"); ?>
                                                </a>
                                            <?php } else {
                                                echo __("Audio");
                                            }
                                            echo AVideoPlugin::getChannelButton();
                                            ?>
                                        </div>
                                        <div class="panel-body">
                                            <div class="row">
                                                <?php
                                                TimeLogEnd($timeLog, __LINE__);
                                                createGallerySection($uploadedAudio, false);
                                                TimeLogEnd($timeLog, __LINE__);
                                                ?>
                                            </div>
                                        </div>
                                        <div class="panel-footer">
                                            <?php
                                            $totalPagesAudio = ceil($uploadedTotalAudio / $rowCount);
                                            echo getPagination($totalPagesAudio, "{$global['webSiteRootURL']}channel/{$_GET['channelName']}?current=_pageNum_&tab=channelAudio");
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>

                            <?php if (!empty($uploadedTotalImages)) { ?>
                                <div class="tab-pane <?php echo tabContentClass('channelImages'); ?>" id="channelImages">
                                    <div class="panel panel-default">
                                        <div class="panel-heading">
                                            <?php if ($isMyChannel) { ?>
                                                <a href="<?php echo $global['webSiteRootURL']; ?>mvideos" class="btn btn-success ">
                                                    <i class="fa-solid fa-images"></i>
                                                    <?php echo __("Images"); ?>
                                                </a>
                                            <?php } else {
                                                echo __("Images");
                                            }
                                            echo AVideoPlugin::getChannelButton();
                                            ?>
                                        </div>
                                        <div class="panel-body">
                                            <div class="row">
                                                <?php
                                                TimeLogEnd($timeLog, __LINE__);
                                                createGallerySection($uploadedImages, false);
                                                TimeLogEnd($timeLog, __LINE__);
                                                ?>
                                            </div>
                                        </div>
                                        <div class="panel-footer">
                                            <?php
                                            $totalPagesImages = ceil($uploadedTotalImages / $rowCount);
                                            echo getPagination($totalPagesImages, "{$global['webSiteRootURL']}channel/{$_GET['channelName']}?current=_pageNum_&tab=channelImages");
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>

                            <?php if ($showChannelProgramsTab) { ?>
                                <style>.channelPlayListsTab { min-height: 200px; }</style>
                                <div class="tab-pane channelPlayListsTab <?php echo tabContentClass('channelPlayLists'); ?>" id="channelPlayLists">
                                    <div class="panel panel-default">
                                        <div class="panel-heading text-right">
                                            <?php if ($isMyChannel) { ?>
                                                <a class="btn btn-default btn-xs " href="<?php echo $global['webSiteRootURL']; ?>plugin/PlayLists/managerPlaylists.php">
                                                    <i class="fas fa-edit"></i> <?php echo __('Organize') . ' ' . __($palyListsObj->name); ?>
                                                </a>
                                            <?php } ?>
                                        </div>
                                        <div class="panel-body">
                                            <?php
                                            if (!empty($totalPrograms)) {
                                                include $global['systemRootPath'] . 'view/channelPlaylist.php';
                                            } else {
                                                if ($isMyChannel) {
                                                    ?>
                                                    <div class="alert alert-warning" role="alert" style="margin-top: 20px;">
                                                        <h4 class="alert-heading text-center"><?php echo __('No Playlist Found'); ?></h4>
                                                        <p class="text-center">
                                                            <?php echo __('You haven\'t created any') . ' ' . __($palyListsObj->name); ?>
                                                        </p>
                                                        <hr>
                                                        <p class="mb-0 text-center">
                                                            <?php echo __('Once you\'ve created a playlist, it will appear here.'); ?>
                                                        </p>
                                                    </div>
                                                    <?php
                                                } else {
                                                    ?>
                                                    <div class="alert alert-warning" role="alert" style="margin-top: 20px;">
                                                        <h4 class="alert-heading text-center"><?php echo __('No Playlist Found'); ?></h4>
                                                        <p class="text-center">
                                                            <?php echo __('This user does not have any') . ' ' . __($palyListsObj->name); ?>
                                                        </p>
                                                    </div>
                                                    <?php
                                                }
                                            }
                                            ?>
                                        </div>
                                        <div class="panel-footer"></div>
                                    </div>
                                </div>
                            <?php } ?>
                        </div><!-- /.tab-content -->
                    </div><!-- /.tabbable-line -->
                </div><!-- /.tabbable-panel -->
            <?php } /* end if !User::hasBLockedUser */ ?>
        </div><!-- /.gallery -->
    </div><!-- /.panel-body -->
</div><!-- /.panel -->

<?php
// Restore only the search keys, preserving pagination and plugin changes.
foreach (['search', 'searchPhrase'] as $channelSearchKey) {
    if (isset($channelSearchRequest[2][$channelSearchKey])) {
        $_REQUEST[$channelSearchKey] = $channelSearchRequest[2][$channelSearchKey];
    }
}
if (isset($channelSearchRequest[0]['search'])) {
    $_GET['search'] = $channelSearchRequest[0]['search'];
}
if (isset($channelSearchRequest[1]['searchPhrase'])) {
    $_POST['searchPhrase'] = $channelSearchRequest[1]['searchPhrase'];
}
unset($channelSearchRequest);
?>
<script src="<?php echo getURL('plugin/Gallery/script.js'); ?>" type="text/javascript"></script>
<script src="<?php echo getURL('node_modules/infinite-scroll/dist/infinite-scroll.pkgd.min.js'); ?>" type="text/javascript"></script>
