<?php
require_once '../../videos/configuration.php';

// Same access checks as plugin/AI/page.php, which includes the same tab.
$videos_id = getVideos_id();
if (!User::isLogged()) {
    forbiddenPage('You must login first');
}
if (empty($videos_id)) {
    forbiddenPage('Videos ID is required');
}
$objAI = AVideoPlugin::getObjectDataIfEnabled('AI');
if (empty($objAI)) {
    forbiddenPage('AI plugin is disabled');
}
if (!AI::canUseAI()) {
    forbiddenPage('You cannot use AI');
}
if (!Video::canEdit($videos_id)) {
    forbiddenPage('You cannot edit this video');
}

// Keep the tab's second resolution on the video authorized above.
setVideos_id($videos_id);
$_page = new Page(['Shorts']);
?>
<div class="container-fluid">
    <?php
    $doNotGetShorts = true;
    require_once $global['systemRootPath'] . 'plugin/AI/tabs/shorts.php';
    ?>
</div>
<?php
$_page->print();
?>