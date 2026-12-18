<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
$_page = new Page(array('List Categories'));
$_page->setExtraStyles(['view/css/directory.css']);
$global['openGraphPageURL'] = $global['webSiteRootURL'] . 'listCategories';
?>
<main class="container-fluid directory">
    <header class="directoryHeader">
        <h1><i class="fas fa-layer-group" aria-hidden="true"></i> <?php echo __('Categories'); ?></h1>
        <label class="directorySearch">
            <span class="sr-only"><?php echo __('Search Categories'); ?></span>
            <input class="form-control" type="search" id="categorySearch" placeholder="<?php echo xss_esc(__('Search Categories')); ?>" />
            <i class="fas fa-search input-group-addon" aria-hidden="true"></i>
        </label>
    </header>
    <div class="directoryGrid">
        <?php
        $_GET['parentsOnly'] = 1;
        $categories = Category::getAllCategories(false, true);
        foreach ($categories as $value) {
            if (!empty($value['parentId'])) {
                continue;
            }
            if ($advancedCustom->ShowAllVideosOnCategory && !isToHidePrivateVideos()) {
                $total = $value['fullTotal'];
            } else {
                $total = $value['total'];
            }
            if (empty($total)) {
                continue;
            }

            $image = '';
            $video = !empty($value['fullTotal_videos']) ? Category::getLatestVideoFromCategory($value['id'], false, !isToHidePrivateVideos()) : false;
            if (!empty($video['id'])) {
                $images = Video::getImageFromID($video['id']);
                $image = $images->default['url'];
            } elseif (!empty($value['fullTotal_lives'])) {
                $live = Category::getLatestLiveFromCategory($value['id'], true, true);
                $image = Live::getImage($live['users_id'], $live['live_servers_id']);
            } elseif (!empty($value['fullTotal_livelinks'])) {
                $liveLinks = Category::getLatestLiveLinksFromCategory($value['id'], true, true);
                $image = LiveLinks::getImage($liveLinks['id']);
            }

            $photo = Category::getCategoryPhotoPath($value['id']);
            $hasPhoto = !empty($photo['url']) && !isImageNotFound($photo['url']) && Category::isAssetsValids($value['id']);
            $link = $global['webSiteRootURL'] . 'cat/' . $value['clean_name'];
            ?>
            <a class="categoryItem categoryItem<?php echo (int) $value['id']; ?>" href="<?php echo xss_esc($link); ?>">
                <?php if (!empty($image) && !isImageNotFound($image)) { ?>
                    <img class="categoryCover" alt="" loading="lazy" src="<?php echo htmlspecialchars($image, ENT_QUOTES, 'UTF-8'); ?>" />
                <?php } ?>
                <div class="categoryCaption">
                    <?php if ($hasPhoto) { ?>
                        <img class="categoryBadge" alt="" loading="lazy" src="<?php echo htmlspecialchars($photo['url+timestamp'], ENT_QUOTES, 'UTF-8'); ?>" />
                    <?php } else { ?>
                        <i class="categoryBadge <?php echo xss_esc($value['iconClass'] ?: 'fa fa-folder'); ?>" aria-hidden="true"></i>
                    <?php } ?>
                    <span class="categoryName"><?php echo htmlspecialchars($value['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="categoryCount"><?php echo number_format_short($total); ?></span>
                </div>
            </a>
        <?php } ?>
    </div>
    <p class="directoryEmpty" role="status"><?php echo __('No results found'); ?></p>
</main>
<script>
    $(function () {
        const cards = document.querySelectorAll('.directoryGrid .categoryItem');
        $('#categorySearch').on('input', function () {
            const query = this.value.trim().toLocaleLowerCase();
            cards.forEach(card => {
                card.hidden = !card.querySelector('.categoryName').textContent.toLocaleLowerCase().includes(query);
            });
        }).trigger('input');
    });
</script>
<?php
$_page->print();
