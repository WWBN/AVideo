<?php
require_once '../../videos/configuration.php';

$plugin = AVideoPlugin::loadPluginIfEnabled('LiveLinks');

if (empty($plugin) || !$plugin->canAddLinks()) {
    forbiddenPage(__("You can not do this"));
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('LiveLinks', 'fas fa-link', array(
    'liveLinks' => array('fas fa-link', __('Live Links'), 'plugin/LiveLinks/view/panel.php'),
), array('title' => 'Live Links'));
