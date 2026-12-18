<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/user.php';
require_once $global['systemRootPath'] . 'objects/Channel.php';
require_once $global['systemRootPath'] . 'objects/subscribe.php';
require_once $global['systemRootPath'] . 'objects/video.php';
require_once $global['systemRootPath'] . 'plugin/Gallery/functions.php';
require_once $global['systemRootPath'] . 'objects/functionInfiniteScroll.php';

if (isset($_SESSION['channelName'])) {
    _session_start();
    unset($_SESSION['channelName']);
}

$user_groups_id = intval(@$_REQUEST['user_groups_id']);

// Get user group name if user_groups_id is provided
$userGroupName = '';
if (!empty($user_groups_id)) {
    $userGroup = new UserGroups($user_groups_id);
    $userGroupName = $userGroup->getGroup_name();
}

$totalChannels = Channel::getTotalChannels(true, $user_groups_id);

$users_id_array = VideoStatistic::getUsersIDFromChannelsWithMoreViews();

$_REQUEST['rowCount'] = 10;
$channels = Channel::getChannels(true, "u.id, '" . implode(",", $users_id_array) . "'", [], $user_groups_id);

$totalPages = ceil($totalChannels / $_REQUEST['rowCount']);
$searchPhrase = (string) ($_GET['searchPhrase'] ?? '');
unsetSearch();
$_page = new Page(['Channels']);
$_page->setExtraStyles(['plugin/Gallery/style.css', 'plugin/Gallery/view/discovery.css', 'view/css/directory.css']);
$_page->setExtraScripts(['plugin/Gallery/view/discovery.js']);
$global['galleryDiscovery'] = true;
// Canonical address of this directory page; a search points to the unfiltered list.
$global['openGraphPageURL'] = $global['webSiteRootURL'] . 'channels';
if (!empty($user_groups_id)) {
    $global['openGraphPageURL'] = addQueryStringParameter($global['openGraphPageURL'], 'user_groups_id', $user_groups_id);
}
if (intval($_GET['page'] ?? 0) > 1 && $searchPhrase === '') {
    $global['openGraphPageURL'] = addQueryStringParameter($global['openGraphPageURL'], 'page', intval($_GET['page']));
}
?>
<main class="container-fluid directory galleryCards">
    <header class="directoryHeader">
        <h1><i class="fas fa-users" aria-hidden="true"></i> <?php echo htmlspecialchars($userGroupName ?: __('Channels'), ENT_QUOTES, 'UTF-8'); ?></h1>
        <form id="search-form" name="search-form" role="search" action="<?php echo $global['webSiteRootURL']; ?>channels" method="get">
            <div id="custom-search-input" class="directorySearch">
                <input type="search" name="searchPhrase" class="form-control" placeholder="<?php echo xss_esc(__('Search Channels')); ?>"
                       aria-label="<?php echo xss_esc(__('Search Channels')); ?>" value="<?php echo htmlspecialchars($searchPhrase, ENT_QUOTES, 'UTF-8'); ?>" />
                <input type="hidden" name="user_groups_id" value="<?php echo $user_groups_id; ?>" />
                <button class="btn btn-primary" aria-label="<?php echo xss_esc(__('Search')); ?>" type="submit"><i class="fas fa-search" aria-hidden="true"></i></button>
            </div>
        </form>
    </header>
    <?php
    foreach ($channels as $value) {
        User::getChannelPanel($value['id']);
    }
    $pageLink = "{$global['webSiteRootURL']}channels?user_groups_id={$user_groups_id}&page=_pageNum_";
    if ($searchPhrase !== '') {
        $pageLink .= '&searchPhrase=' . rawurlencode($searchPhrase);
    }
    echo getPagination($totalPages, $pageLink);
    ?>
    <p class="directoryEmpty" role="status"><?php echo __('No results found'); ?></p>
</main>
<?php
$_page->print();
