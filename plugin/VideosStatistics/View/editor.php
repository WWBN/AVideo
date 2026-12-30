<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('VideosStatistics');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('VideosStatistics', 'fas fa-chart-bar', array(
    'Statistics' => array('fas fa-chart-bar', __('Statistics'), 'plugin/VideosStatistics/View/Statistics/index_body.php'),
), array('title' => 'Videos Statistics'));
