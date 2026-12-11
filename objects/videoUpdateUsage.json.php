<?php
ini_set('memory_limit', '-1');
ini_set('max_execution_time', 3000); // 60 minutes
header('Content-Type: application/json');
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
_session_write_close();

if (!Permissions::canModerateVideos()) {
    forbiddenPage('Permission denied');
}

$obj = new stdClass();
$obj->msg = '';
$obj->error = true;

/*
 * With ?after=<videos_id> the request measures one batch and returns where to continue, so a large library
 * never runs into the proxy/PHP time limit. Without it every video is measured in this request
 * (the previous behavior, which stopped at the 1000 rows of getAllVideosLight()).
 */
$batchMode = isset($_REQUEST['after']);
$after = $batchMode ? max(0, intval($_REQUEST['after'])) : 0;
$batchSize = 25;

try {
    $obj->total = Video::getTotalWithMeasurableFilesize();
    $ids = Video::getIdsWithMeasurableFilesize($after, $batchMode ? $batchSize : 0);
    $obj->checked = 0;
    $obj->changed = 0;
    $obj->failed = 0;
    foreach ($ids as $videos_id) {
        $before = Video::getVideoLight($videos_id, true);
        $filesize = Video::updateFilesize($videos_id);
        $obj->checked++;
        if (empty($filesize)) {
            $obj->failed++;
        } elseif (empty($before) || intval($before['filesize']) !== intval($filesize)) {
            $obj->changed++;
        }
    }
    $obj->next = empty($ids) ? $after : end($ids);
    $obj->done = !$batchMode || count($ids) < $batchSize;
    $obj->error = false;
} catch (\Throwable $th) {
    _error_log('videoUpdateUsage: ' . $th->getMessage(), AVideoLog::$ERROR);
    $obj->msg = __('An error occurred');
}
die(json_encode($obj));
