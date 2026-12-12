<?php

header('Content-Type: application/json');
require_once '../../../videos/configuration.php';
// Not a .json.php, so autoCSRFGuard() does not cover it (GHSA-qc8q-rjgg-69v6).
forbidIfIsUntrustedRequest('AD_Server/addCampaignVideo.php');
require_once $global['systemRootPath'] . 'plugin/AD_Server/Objects/VastCampaignsVideos.php';

$obj = new stdClass();
$obj->error = true;
$obj->msg = "";

$plugin = AVideoPlugin::loadPluginIfEnabled('AD_Server');

if (!User::isAdmin()) {
    $obj->msg = "You can't do this";
    die(json_encode($obj));
}

$id = intval($_POST['inputVideoAd_id']);

$o = new VastCampaignsVideos($id);
$o->setVast_campaigns_id($_POST['vast_campaigns_id']);
$o->setVideos_id($_POST['videos_id']);
$o->setLink($_POST['uri']);
$o->setAd_title($_POST['title']);
$o->setStatus('a');

if ($o->save()) {
    $obj->error = false;
}
echo json_encode($obj);
