<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('SocialMediaPublisher');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('SocialMediaPublisher', 'fas fa-share-square', array(
    'Publisher_social_medias' => array('fas fa-share-alt', __('Providers'), 'plugin/SocialMediaPublisher/View/Publisher_social_medias/index_body.php'),
    'Publisher_user_preferences' => array('fas fa-user-check', __('Connected accounts'), 'plugin/SocialMediaPublisher/View/Publisher_user_preferences/index_body.php'),
    'Publisher_video_publisher_logs' => array('fas fa-clipboard-list', __('Publish Logs'), 'plugin/SocialMediaPublisher/View/Publisher_video_publisher_logs/index_body.php'),
    'Publisher_schedule' => array('far fa-calendar-alt', __('Schedule'), 'plugin/SocialMediaPublisher/View/Publisher_schedule/index_body.php'),
), array('title' => 'Social Media Publisher'));
