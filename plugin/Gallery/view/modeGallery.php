<?php
$isFirstPage = 1;
include $global['systemRootPath'] . 'plugin/Gallery/view/topLogic.php';
if (empty($_REQUEST['catName'])) {
    $leaderBoardTop = getAdsLeaderBoardTop();
}
// getHTMLTitle() adds the category, listing, page number and site name itself.
$galleryTitles = empty($video) ? ['Video Not Available'] : [];
if (getSearchVar() !== '') {
    $galleryTitles = [htmlspecialchars(__('Search') . ' · ' . getSearchVar(), ENT_QUOTES, 'UTF-8')];
}
$_page = new Page($galleryTitles, 'mainPage');
$_page->setExtraStyles(['plugin/Gallery/view/discovery.css']);
$_page->setExtraScripts(['plugin/Gallery/view/discovery.js']);
// Cards print their final layout here, so the page does not change shape when the script runs.
$global['galleryDiscovery'] = true;
?>
<div class="<?php echo Gallery::getContaierClass('avideoLoadPage galleryLayout galleryCards galleryDiscovery'); ?>">
    <?php
    if (!empty($leaderBoardTop)) {
        echo '<!-- leaderBoardTop start --><div class="text-center" style="padding: 10px;">' . $leaderBoardTop . '</div><!-- leaderBoardTop end -->';
    } else {
        echo '<!-- getAdsLeaderBoardTop is empty -->';
    }
    ?>
    <div class="panel panel-default">
        <div class="panel-body">
            <?php
            include_once $global['systemRootPath'] . 'view/include/categoryTop.php';
            include $global['systemRootPath'] . 'plugin/Gallery/view/mainArea.php';
            ?>
        </div>
    </div>
</div>
<?php
$_page->print();
?>
