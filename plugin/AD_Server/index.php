<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('You can not do this');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('AD_Server', 'fas fa-ad', array(
    'campaigns' => array('fas fa-bullhorn', __('Campaigns'), 'plugin/AD_Server/index_body.php'),
), array(
    'title' => 'Configure your Ads',
    'actions' => '<a class="btn btn-default btn-sm" href="' . $global['webSiteRootURL'] . 'plugin/AD_Server/reports.php"><i class="fas fa-chart-line" aria-hidden="true"></i> ' . __('Reports') . '</a>',
));
