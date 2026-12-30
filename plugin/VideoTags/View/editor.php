<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('VideoTags');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('VideoTags', 'fas fa-tags', array(
    'Tags_subscriptions' => array('fas fa-bell', __('Tags Subscriptions'), 'plugin/VideoTags/View/Tags_subscriptions/index_body.php'),
), array('title' => 'Video Tags'));
