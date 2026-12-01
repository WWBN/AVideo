<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';
require_once $global['systemRootPath'] . 'objects/plugin.php';
header('Content-Type: application/json');
if (!User::isAdmin()) {
    forbiddenPage(__("You can not manager plugin logo overlay"));
}
// this file doesn't match the *.json.php pattern autoCSRFGuard() protects automatically (include_config.php)
forbidIfIsUntrustedRequest("VideoLogoOverlay::editorSave");
forbidIfNotPost();
require_once $global['systemRootPath'] . 'plugin/VideoLogoOverlay/VideoLogoOverlay.php';

$plugin = new VideoLogoOverlay();

$obj = new stdClass();

$o = $plugin->getDataObject();
$position = VideoLogoOverlay::normalizePosition($_POST['position'] ?? '');
if (!empty($position)) {
    $o->position->value = $position;
}
if (isset($_POST['opacity']) && is_numeric($_POST['opacity'])) {
    $o->opacity = max(0, min(100, intval($_POST['opacity'])));
}
$o->url = $_POST['url'];
$o->error = true;

$fileName = 'logoOverlay.png';
$photoPath = $global['systemRootPath'] . '/videos/' . $fileName;
$obj->bytes = saveCroppieImage($photoPath, "image");

$o->error = empty($obj->bytes);

$p = new Plugin(0);
$p->loadFromUUID($plugin->getUUID());
$p->setObject_data(json_encode($o));
$obj->saved = $p->save();

echo json_encode($obj);
?>