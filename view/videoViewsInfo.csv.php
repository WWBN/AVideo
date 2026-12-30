<?php
require_once '../videos/configuration.php';
header('Content-Type: application/json');

// SECURITY REVIEW (2026-08-21): see videoViewsInfo.json.php - hash branch intentionally skips
// Video::canEdit(), it is the no-login "Share link" capability URL. DO NOT FIX here.
// The hash must be signed for this link and this video (isVideoViewsInfoShareHashValid()).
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

if (empty($_REQUEST['rowCount'])) {
    $_REQUEST['rowCount'] = 10000; // the default is one page of 1000
}
if (empty($_POST['sort']) && empty($_GET['sort'])) {
    $_POST['sort'] = array('when' => 'DESC');
}
$video = new Video('', '', $videos_id);
$year = intval(@$_REQUEST['created_year']);
$month = intval(@$_REQUEST['created_month']);
$filename = (empty($year) && empty($month) ? '' : "{$year}{$month}_") . "{$videos_id}_" . $video->getClean_title();
$rows = VideoStatistic::getAllFromVideos_id($videos_id, VideoStatistic::getViewsFilters());
//var_dump($rows);exit;
$output = fopen("php://output", 'w') or die("Can't open php://output");
$fields = ['when', 'ip', 'users', 'location_name', 'seconds_watching_video', 'app'];
fputcsv($output, $fields);
foreach ($rows as $row) {
    $statistic = [];
    foreach ($fields as $value) {
        $statistic[$value] = $row[$value];
    }
    //var_dump($statistic);exit;
    fputcsv($output, csvFormulaEscape($statistic));
}
header("Content-Type:application/csv");
header("Content-Disposition:attachment;filename={$filename}.csv");
fclose($output) or die("Can't close php://output");
