<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/AD_Server/Objects/VastCampaignsVideos.php';
header('Content-Type: application/json');

if (!User::isAdmin()) {
	forbiddenPage('You must be Admin');
}

$rows = VastCampaignsVideos::getAllFromCampaign(intval($_REQUEST['id'] ?? 0), true);
foreach ($rows as $key => $row) {
    $rows[$key]['thumbnail'] = $row['poster']->thumbsJpg ?? '';
}
?>
{"data": <?php echo json_encode($rows); ?>}
