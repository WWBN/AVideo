<?php
require_once __DIR__ . '/../../../videos/configuration.php';

if (!User::isAdmin()) {
    forbiddenPage('Permission denied', true);
}
if (!AVideoPlugin::isEnabledByName('Live')) {
    forbiddenPage('Plugin is disabled');
}

require_once $global['systemRootPath'] . 'plugin/Live/Objects/LiveTransmitionHistory.php';

$videoId = $_REQUEST['videos_id'] ?? 0;
$videoId = is_scalar($videoId) && is_numeric($videoId) ? intval($videoId) : 0;
$video = $videoId > 0 ? Video::getVideoLight($videoId) : [];
$historyId = intval($video['live_transmitions_history_id'] ?? 0);
$history = $historyId > 0 ? new LiveTransmitionHistory($historyId) : null;
$available = $history && $history->getId();
if (!$available) {
    http_response_code(404);
}

$_page = new Page(['Live recording'], 'recording-info-page');
$_page->setIncludeNavbar(false);
$_page->setIncludeFooter(false);
$_page->setExtraStyles(['plugin/Live/view/recordingInfo.css']);
?>
<main class="container-fluid recording-info">
    <header class="recording-info-heading">
        <i class="fas fa-broadcast-tower text-primary" aria-hidden="true"></i>
        <div>
            <h1><?php echo __('Live recording'); ?></h1>
            <p class="text-muted"><?php echo __('Original broadcast'); ?></p>
        </div>
        <?php if (!empty($_GET['avideoIframe'])) { ?>
            <button type="button" class="btn btn-default recording-info-close" onclick="window.parent.avideoModalIframeClose();" aria-label="<?php echo __('Close'); ?>" title="<?php echo __('Close'); ?>"><i class="fas fa-times" aria-hidden="true"></i></button>
        <?php } ?>
    </header>
    <?php if (!$available) { ?>
        <div class="alert alert-info" role="status"><?php echo __('Original broadcast information is no longer available.'); ?></div>
    <?php } else { ?>
        <h2><?php echo htmlspecialchars($history->getTitle(), ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="text-muted"><?php echo htmlspecialchars($video['title'], ENT_QUOTES, 'UTF-8'); ?></p>
        <dl class="recording-info-grid">
            <div><dt><i class="far fa-calendar-alt text-primary" aria-hidden="true"></i> <?php echo __('Started'); ?></dt><dd><?php echo htmlspecialchars($history->getCreated() ?: __('Not recorded'), ENT_QUOTES, 'UTF-8'); ?></dd></div>
            <div><dt><i class="fas fa-flag-checkered text-primary" aria-hidden="true"></i> <?php echo __('Ended'); ?></dt><dd><?php echo htmlspecialchars($history->getFinished() ?: __('Not recorded'), ENT_QUOTES, 'UTF-8'); ?></dd></div>
            <div><dt><i class="fas fa-stopwatch text-primary" aria-hidden="true"></i> <?php echo __('Recording duration'); ?></dt><dd><?php echo htmlspecialchars(!empty($video['duration']) && preg_match('/[1-9]/', $video['duration']) ? $video['duration'] : __('Not recorded'), ENT_QUOTES, 'UTF-8'); ?></dd></div>
            <div><dt><i class="fas fa-users text-primary" aria-hidden="true"></i> <?php echo __('Peak concurrent viewers'); ?></dt><dd><?php echo $history->getMax_viewers_sametime() > 0 ? number_format($history->getMax_viewers_sametime()) : __('Not recorded'); ?></dd></div>
        </dl>
        <p class="text-muted"><small><?php echo __('Broadcast'); ?> #<?php echo intval($history->getId()); ?> &middot; <?php echo htmlspecialchars(getDatabaseTimezoneName(), ENT_QUOTES, 'UTF-8'); ?></small></p>
    <?php } ?>
</main>
<?php
$_page->print();
