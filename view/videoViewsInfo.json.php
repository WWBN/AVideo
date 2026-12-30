<?php
require_once '../videos/configuration.php';
header('Content-Type: application/json');

// SECURITY REVIEW (2026-08-21): hash branch skips Video::canEdit() by design - it backs the
// "Share link" button in videoViewsInfo.php, an intentional no-login capability URL (same
// link-holder model as unlisted videos). DO NOT FIX by adding an auth check here; the real issue
// (password/session_id/PII leaking to holders of this link) was fixed in VideoStatistic::getAllFromVideos_id().
// The hash must carry the signature this site gave that link (isVideoViewsInfoShareHashValid()): other
// encrypted values given to anyone, such as the socket token, also decrypt to an object with videos_id.
if (array_key_exists('hash', $_REQUEST) && $_REQUEST['hash'] !== '') {
    $obj = is_string($_REQUEST['hash']) ? json_decode(decryptString($_REQUEST['hash'])) : null;
    if (!isVideoViewsInfoShareHashValid($obj)) {
        forbiddenPage("You cannot see this info");
    }
    $videos_id = $obj->videos_id;
} else {
    $videos_id = intval(@$_REQUEST['videos_id']);
    if (!Video::canEdit($videos_id)) {
        forbiddenPage("You cannot see this info");
    }
}
if (empty($videos_id)) {
    forbiddenPage("Videos ID is required");
}

$filters = VideoStatistic::getViewsFilters();

if (!empty($_REQUEST['summary'])) {
    // numbers and charts of videoViewsInfo.php, same access rule as the list
    $video = new Video('', '', $videos_id);
    echo json_encode(array('error' => false) + VideoStatistic::getViewsSummary($videos_id, $filters, intval($video->getDuration_in_seconds())));
    exit;
}

$rows = VideoStatistic::getAllFromVideos_id($videos_id, $filters);
$total = VideoStatistic::getTotalFromVideos_id($videos_id, $filters);
foreach (is_array($rows) ? $rows : array() as $key => $row) {
    $rows[$key]['photo'] = empty($row['users_id']) ? '' : User::getPhoto($row['users_id']);
}

?>
{"data": <?php echo json_encode($rows); ?>, "draw": <?php echo intval(@$_REQUEST['draw']); ?>, "recordsTotal":<?php echo $total; ?>, "recordsFiltered":<?php echo $total; ?>}
