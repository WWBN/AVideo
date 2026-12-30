<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('UserNotifications');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('UserNotifications', 'fas fa-bell', array(
    'User_notifications' => array('fas fa-bell', __('User Notifications'), 'plugin/UserNotifications/View/User_notifications/index_body.php'),
), array('title' => 'User Notifications'));
