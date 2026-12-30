<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printEditor(array(
    'name' => 'Publisher_video_publisher_logs',
    'url' => 'plugin/SocialMediaPublisher/View/Publisher_video_publisher_logs/',
    'icon' => 'fas fa-clipboard-list',
    'serverSide' => true,
    'fields' => array(
        'videos_id' => array('label' => __('Video'), 'type' => AVideoEditor::TYPE_VIDEO, 'required' => true),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'publisher_social_medias_id' => array('label' => __('Provider'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Publisher_video_publisher_logs::getAllPublisher_social_medias(), 'name')),
        'publish_datetimestamp' => array('label' => __('Date'), 'type' => AVideoEditor::TYPE_TIMESTAMP, 'required' => true),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'details' => array('label' => __('Details'), 'type' => AVideoEditor::TYPE_JSON, 'required' => true),
        'timezone' => array('label' => __('Timezone'), 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'videos_id' => array('title' => __('Video'), 'type' => 'main', 'text' => 'videos_id_name'),
        'users_id' => array('title' => __('User'), 'text' => 'users_id_name'),
        'publisher_social_medias_id' => __('Provider'),
        'publish_datetimestamp' => __('Date'),
        'status' => __('Status'),
    ),
));
