<?php
global $global, $config;
$isChannel = 1; // still workaround, for gallery-functions, please let it there.
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

if (!empty($_GET['type'])) {
    if ($_GET['type'] == 'audio') {
        $_SESSION['type'] = 'audio';
    } elseif ($_GET['type'] == 'video') {
        $_SESSION['type'] = 'video';
    } else {
        $_SESSION['type'] = '';
        unset($_SESSION['type']);
    }
} else {
    unset($_SESSION['type']);
}
_session_write_close();
require_once $global['systemRootPath'] . 'objects/video.php';

require_once $global['systemRootPath'] . 'objects/category.php';

$trendingTypes = ['video' => __('Video'), 'audio' => __('Audio')];
$trendingDays = ['today' => 1, 'week' => 7, 'month' => 30];
$trendingRanges = ['today' => __('Today'), 'week' => __('This week'), 'month' => __('This month')];
$trendingSorts = ['hot' => __('Hot'), 'views' => __('Most watched'), 'popular' => __('Most popular')];
if (!empty($advancedCustom->doNotDisplayViews)) {
    unset($trendingSorts['views']);
}
$trendingCategories = [];
foreach (Category::getAllCategories(hideNegativeOrder: true, ignorePagination: true) ?: [] as $trendingCategory) {
    if (isset($trendingCategory['clean_name'], $trendingCategory['name']) && $trendingCategory['clean_name'] !== '') {
        $trendingCategories[$trendingCategory['clean_name']] = __(xss_esc_back($trendingCategory['name']));
    }
}

$trendingChoices = [
    'type' => [__('Type'), ['' => __('All')] + $trendingTypes],
    'cat' => [__('Category'), ['' => __('All')] + $trendingCategories],
    'range' => [__('Time range'), ['' => __('Any time')] + $trendingRanges],
    'order' => [__('Sort'), $trendingSorts],
];
$trendingFilters = [];
foreach ($trendingChoices as $filterName => $choice) {
    $filterValue = $_GET[$filterName] ?? '';
    if (is_string($filterValue) && $filterValue !== array_key_first($choice[1]) && isset($choice[1][$filterValue])) {
        $trendingFilters[$filterName] = $filterValue;
    }
}
if (isset($trendingFilters['cat'])) {
    $_GET['catName'] = $_REQUEST['catName'] = $trendingFilters['cat'];
}

$_REQUEST['rowCount'] = 10;
$_REQUEST['current'] = max(1, (int) getCurrentPage());
unset($_POST['sort']);
$_GET['sort'] = match ($trendingFilters['order'] ?? 'hot') {
    'views' => ['views_count' => 'DESC'],
    'popular' => ['likes' => 'DESC'],
    default => ['trending' => 1],
};
if (isset($trendingFilters['order'])) {
    $_POST['sort'] = $_GET['sort'];
}
$trendingPageRadius = 5;

$trendingArgs = [Video::SORT_TYPE_VIEWABLE, false, !isToHidePrivateVideos()];
if (isset($trendingFilters['type'])) {
    $trendingArgs['type'] = $trendingFilters['type'] === 'audio' ? Video::$videoTypeAudio : Video::$videoTypeVideo;
}
if (isset($trendingFilters['range'])) {
    $trendingHadCreated = array_key_exists('created', $_GET);
    $trendingSavedCreated = $_GET['created'] ?? null;
    // The shared video queries count days from CURDATE(), so Today starts at yesterday's midnight.
    $_GET['created'] = (string) $trendingDays[$trendingFilters['range']];
}
try {
    $total = Video::getTotalVideos(...$trendingArgs);
    $videos = [];
    if (!isset($trendingFilters['range']) || $total > ($_REQUEST['current'] - 1) * $_REQUEST['rowCount']) {
        $videos = Video::getAllVideos(...$trendingArgs) ?: [];
    }
} finally {
    if (isset($trendingFilters['range'])) {
        if ($trendingHadCreated) {
            $_GET['created'] = $trendingSavedCreated;
        } else {
            unset($_GET['created']);
        }
    }
}
$pages = ceil($total / $_REQUEST['rowCount']);
$trendingEmpty = !empty($trendingFilters) && empty($videos);
$trendingURL = $global['webSiteRootURL'] . 'trending';
$trendingQuery = http_build_query($trendingFilters, '', '&', PHP_QUERY_RFC3986);
$trendingPageURL = static function ($page) use ($trendingURL, $trendingQuery) {
    $url = $trendingURL . '?' . ($trendingQuery === '' ? '' : $trendingQuery . '&') . 'current=' . max(1, (int) $page);
    return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
};
unset($_POST['sort']);
$metaDescription = __("Trending");
$_page = new Page(array('Trending'));
$_page->setExtraScripts(
    array(
        'plugin/Gallery/script.js',
        'node_modules/infinite-scroll/dist/infinite-scroll.pkgd.min.js'
    )
);
$_page->setExtraStyles(
    array(
        'plugin/Gallery/style.css',
        'view/css/trendingFilters.css',
    )
);
?>
<div class="container">
    <div class="panel panel-default">
        <div class="panel-body">
            <form id="trendingFilters" class="content-toolbar trending-filters" method="get" action="<?php echo xss_esc($trendingURL); ?>">
                <?php foreach ($trendingChoices as $filterName => [$filterLabel, $filterOptions]) {
                    $filterId = $filterName === 'order' ? 'trendingSort' : 'trending-' . $filterName;
                    $selectedValue = $trendingFilters[$filterName] ?? array_key_first($filterOptions);
                ?>
                    <div class="form-group">
                        <label for="<?php echo xss_esc($filterId); ?>"><?php echo xss_esc($filterLabel); ?></label>
                        <select class="form-control" id="<?php echo xss_esc($filterId); ?>" name="<?php echo xss_esc($filterName); ?>">
                            <?php foreach ($filterOptions as $optionValue => $optionLabel) { ?>
                                <option value="<?php echo xss_esc((string) $optionValue); ?>"<?php echo $selectedValue === (string) $optionValue ? ' selected' : ''; ?>><?php echo xss_esc($optionLabel); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                <?php } ?>
                <button type="submit" class="btn btn-primary"><?php echo xss_esc(__('Apply')); ?></button>
                <?php if (!empty($trendingFilters)) { ?>
                    <a class="btn btn-default" href="<?php echo xss_esc($trendingURL); ?>"><?php echo xss_esc(__('Clear filters')); ?></a>
                <?php } ?>
            </form>
            <?php if (!empty($trendingCategories)) { ?>
                <nav id="trendingCategoryChips" class="trending-category-chips" aria-label="<?php echo xss_esc($trendingChoices['cat'][0]); ?>">
                    <ul>
                        <?php foreach ($trendingChoices['cat'][1] as $categoryValue => $categoryLabel) {
                            $categoryValue = (string) $categoryValue;
                            $categoryActive = ($trendingFilters['cat'] ?? '') === $categoryValue;
                            $categoryFilters = $trendingFilters;
                            if ($categoryValue === '') {
                                unset($categoryFilters['cat']);
                            } else {
                                $categoryFilters['cat'] = $categoryValue;
                            }
                            $categoryURL = $trendingURL . ($categoryFilters ? '?' . http_build_query($categoryFilters, '', '&', PHP_QUERY_RFC3986) : '');
                        ?>
                            <li>
                                <a class="btn <?php echo $categoryActive ? 'btn-primary active' : 'btn-default'; ?>" href="<?php echo xss_esc($categoryURL); ?>"<?php echo $categoryActive ? ' aria-current="true"' : ''; ?>><?php echo xss_esc($categoryLabel); ?></a>
                            </li>
                        <?php } ?>
                    </ul>
                </nav>
            <?php } ?>
            <?php if (!empty($trendingFilters)) { ?>
                <ul id="trendingActiveFilters" class="trending-chips list-unstyled">
                    <?php foreach ($trendingFilters as $filterName => $filterValue) {
                        if (!isset($trendingChoices[$filterName][1][$filterValue])) {
                            continue;
                        }
                        $chipLabel = $trendingChoices[$filterName][1][$filterValue];
                        $remaining = $trendingFilters;
                        unset($remaining[$filterName]);
                        $removeURL = $trendingURL . ($remaining ? '?' . http_build_query($remaining, '', '&', PHP_QUERY_RFC3986) : '');
                    ?>
                        <li class="trending-chip label label-default">
                            <span><?php echo xss_esc($chipLabel); ?></span>
                            <a class="trending-chip-remove" href="<?php echo xss_esc($removeURL); ?>" aria-label="<?php echo xss_esc(__('Reset') . ' ' . $chipLabel); ?>" title="<?php echo xss_esc(__('Reset') . ' ' . $chipLabel); ?>">&times;</a>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>
            <?php if ($trendingEmpty) { ?>
                <div class="trending-empty text-center" role="status">
                    <?php if ($pages > 0 && $_REQUEST['current'] > $pages) { ?>
                        <p><?php echo xss_esc(__('No results on this page')); ?></p>
                        <a class="btn btn-primary" href="<?php echo $trendingPageURL(1); ?>"><?php echo xss_esc(__('First page')); ?></a>
                    <?php } else { ?>
                        <p><?php echo xss_esc(__('No results found')); ?></p>
                    <?php } ?>
                    <a class="btn btn-default" href="<?php echo xss_esc($trendingURL); ?>"><?php echo xss_esc(__('Clear filters')); ?></a>
                </div>
            <?php } else { ?>
            <div class="row results gallery">
                <?php
                //var_dump($rows);
                foreach ($videos as $key => $value) {
                ?>
                    <div class="col-lg-12 searchResult thumbsImage mb-2 <?php echo getCSSAnimationClassAndStyle('animate__fadeInUp', 'trending', 0.2); ?>" style="overflow: hidden;">
                        <a class="galleryLink col-sm-4 col-md-4 col-lg-4" videos_id="<?php echo $value['id']; ?>" href="<?php echo Video::getLink($value['id'], $value['clean_title']); ?>" title="<?php echo htmlspecialchars($value['title'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php
                            $images = Video::getImageFromFilename($value['filename'], $value['type']);
                            $imgGif = $images->thumbsGif;
                            $poster = $images->thumbsJpg;
                            ?>
                            <div class="aspectRatio16_9">
                                <img src="<?php echo $images->thumbsJpgSmall; ?>" data-src="<?php echo $poster; ?>" alt="<?php echo str_replace('"', '', $value['title']); ?>" class="thumbsJPG img img-responsive <?php echo @$img_portrait; ?>  rotate<?php echo $value['rotation']; ?>  <?php echo ($poster != $images->thumbsJpgSmall) ? "blur" : ""; ?>" id="thumbsJPG<?php echo $value['id']; ?>" />
                                <?php
                                if (!empty($imgGif)) {
                                ?>
                                    <img src="<?php echo ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL); ?>" data-src="<?php echo $imgGif; ?>" style="position: absolute; top: 0; display: none;" alt="<?php echo str_replace('"', '', $value['title']); ?>" id="thumbsGIF<?php echo $value['id']; ?>" class="thumbsGIF img-responsive" height="196" />
                                <?php }
                                ?>
                                <time class="duration"><?php echo htmlspecialchars(Video::getCleanDuration($value['duration']), ENT_QUOTES, 'UTF-8'); ?></time>
                            </div>
                            <div class="progress" style="height: 3px; margin-bottom: 2px;">
                                <div class="progress-bar progress-bar-danger" role="progressbar" style="width: <?php echo $value['progress']['percent'] ?>%;" aria-valuenow="<?php echo $value['progress']['percent'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </a>
                        <div class=" col-sm-8 col-md-8 col-lg-8">
                            <a class="h6 galleryLink col-lg-12" style="font-size: 1.5em; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden;" videos_id="<?php echo $value['id']; ?>" href="<?php echo Video::getLink($value['id'], $value['clean_title']); ?>" title="<?php echo htmlspecialchars($value['title'], ENT_QUOTES, 'UTF-8'); ?>">
                                <strong><?php echo htmlspecialchars($value['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </a>

                            <div class="galeryDetails col-lg-12" style="overflow: hidden;">
                                <div>
                                    <?php if (empty($_REQUEST['catName'])) { ?>
                                        <a class="label label-default" href="<?php echo $global['webSiteRootURL']; ?>cat/<?php echo $value['clean_category']; ?>/">
                                            <?php
                                            if (!empty($value['iconClass'])) {
                                            ?>
                                                <i aria-hidden="true" class="<?php echo $value['iconClass']; ?>"></i>
                                            <?php
                                            }
                                            ?>
                                            <?php echo xss_esc_once($value['category']); ?>
                                        </a>
                                    <?php } ?>
                                    <?php
                                    if (!empty($obj->showTags)) {
                                        $value['tags'] = Video::getTags($value['id']);
                                        foreach ($value['tags'] as $value2) {
                                            if (!empty($value2->label) && $value2->label === __("Group")) {
                                    ?><span class="label label-<?php echo $value2->type; ?>"><?php echo $value2->text; ?></span><?php
                                                                                                                                                }
                                                                                                                                            }
                                                                                                                                        }
                                                                                                                                                    ?>
                                </div>

                                <?php
                                if (empty($advancedCustom->doNotDisplayViews)) {
                                ?>
                                    <div>
                                        <i aria-hidden="true" class="fa fa-eye"></i>
                                        <span itemprop="interactionCount">
                                            <?php echo number_format_short($value['views_count']); ?> <?php echo __("Views"); ?>
                                        </span>
                                    </div>
                                <?php
                                }
                                if (!empty($advancedCustom->showCreationTimeOnVideoItem)) {
                                ?>
                                    <div>
                                        <i aria-hidden="true" class="far fa-clock"></i>
                                        <?php echo humanTiming(strtotime($value['videoCreation']), 0, true, true); ?>
                                    </div>
                                <?php
                                }else{
                                    echo '<!-- empty showCreationTimeOnVideoItem '.basename(__FILE__).' line='.__LINE__.'-->';
                                }
                                if (!empty($advancedCustom->showChannelNameOnVideoItem)) {
                                ?>
                                    <div>
                                        <a href="<?php echo User::getChannelLink($value['users_id']); ?>">
                                            <i aria-hidden="true" class="fa fa-user"></i>
                                            <?php echo User::getNameIdentificationById($value['users_id']); ?>
                                        </a>
                                        <?php if ((!empty($value['description'])) && !empty($obj->Description)) { ?>
                                            <button type="button" data-trigger="focus" class="label label-danger" data-toggle="popover" data-placement="top" data-html="true" title="<?php echo htmlspecialchars($value['title'], ENT_QUOTES, 'UTF-8'); ?>" data-content="<div> <?php echo str_replace('"', '&quot;', $value['description']); ?> </div>"><?php echo __("Description"); ?></button>
                                        <?php } ?>
                                    </div>
                                <?php
                                }
                                if (Video::canEdit($value['id'])) { ?>
                                    <div>
                                        <a href="<?php echo $global['webSiteRootURL']; ?>mvideos?video_id=<?php echo $value['id']; ?>">
                                            <i aria-hidden="true" class="fa fa-edit"></i> <?php echo __("Edit Video"); ?>
                                        </a>
                                    </div>
                                <?php
                                }
                                AVideoPlugin::getgalleryActionButton($value['id']);
                                ?>
                            </div>
                            <div class="mainAreaDescriptionContainer  col-lg-12">
                                <h4 class="mainAreaDescription" itemprop="description" style="display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; margin: 5px 0;"><?php echo $value['description']; ?></h4>
                            </div>
                        </div>
                    </div>
                <?php
                }
                ?>
            </div>
            <?php
            if (!empty($pages)) {
            ?>
                <nav aria-label="Page navigation">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?php
                                                if ($_REQUEST['current'] == 1) {
                                                    echo "disabled";
                                                }
                                                ?>">
                            <a class="page-link" href="<?php echo $trendingPageURL($_REQUEST['current'] - 1); ?>"<?php echo $_REQUEST['current'] == 1 ? ' tabindex="-1" aria-disabled="true"' : ''; ?>><?php echo __('Previous') ?></a>
                        </li>
                        <?php
                        $size = $trendingPageRadius;
                        $i = 1;
                        $end = $pages;

                        if ($_REQUEST['current'] - $size > $i) {
                            $i = $_REQUEST['current'] - $size;
                        }

                        if ($_REQUEST['current'] + $size < $end) {
                            $end = $_REQUEST['current'] + $size;
                        }

                        for (; $i <= $end; $i++) {
                        ?>
                            <li class="page-item  <?php
                                                    if ($_REQUEST['current'] == $i) {
                                                        echo "active";
                                                    }
                                                    ?>"><a class="page-link" href="<?php echo $trendingPageURL($i); ?>"><?php echo $i; ?></a></li>
                        <?php }
                        ?>
                        <li class="page-item <?php
                                                if ($_REQUEST['current'] == $pages) {
                                                    echo "disabled";
                                                }
                                                ?>">
                            <a class="page-link" href="<?php echo $trendingPageURL(min($pages, $_REQUEST['current'] + 1)); ?>"<?php echo $_REQUEST['current'] == $pages ? ' tabindex="-1" aria-disabled="true"' : ''; ?>><?php echo __('Next') ?></a>
                        </li>
                    </ul>
                </nav>
            <?php
            }
            }
            ?>
        </div>
    </div>
</div>
<?php if (!$trendingEmpty && $_REQUEST['current'] < $pages) { ?>
<!-- status elements -->
<div class="scroller-status">
    <div class="infinite-scroll-request loader-ellips text-center fa-2x">
        <i class="fas fa-sync fa-spin"></i>
    </div>
    <p class="infinite-scroll-last text-center text-muted"><?php echo __('End of content') ?></p>
    <p class="infinite-scroll-error text-center text-muted"><?php echo __('No more pages to load') ?></p>
</div>
    <!-- pagination has path -->
    <p class="pagination hidden">
        <a class="pagination__next" href="<?php echo $trendingPageURL($_REQUEST['current'] + 1); ?>"><?php echo __('Next page') ?></a>
    </p>
<?php
}
?>
<script>
    $(document).ready(function() {
        document.getElementById('trendingFilters').addEventListener('formdata', function(event) {
            if (event.formData.get('order') === 'hot') {
                event.formData.delete('order');
            }
        });
        $('#trendingFilters').on('change', 'select', function() {
            this.form.requestSubmit();
        });
        if (typeof mouseEffect === 'function') mouseEffect();
        if (typeof lazyImage === 'function') lazyImage();
        if (!document.querySelector('.pagination__next') || typeof $.fn.infiniteScroll !== 'function') {
            return;
        }
        var $container = $('.results').infiniteScroll({
            path: '.pagination__next',
            append: '.searchResult',
            status: '.scroller-status',
            hideNav: '.pagination',
        });
        $container.on('append.infiniteScroll', function(event, response, path, items) {
            if (typeof mouseEffect === 'function') mouseEffect();
            if (typeof lazyImage === 'function') lazyImage();
        });
    });
</script>
<?php
$_page->print();
?>
