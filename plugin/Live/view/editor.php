<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('Live');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('Live', 'fas fa-broadcast-tower', array(
    'Live_servers' => array('fas fa-server', __('Live Servers'), 'plugin/Live/view/Live_servers/index_body.php'),
    'Live_restreams' => array('fas fa-share-alt', __('Live Restreams'), 'plugin/Live/view/Live_restreams/index_body.php'),
    'Live_restreams_logs' => array('fas fa-terminal', __('Live Restreams Logs'), 'plugin/Live/view/Live_restreams_logs/index_body.php'),
));
