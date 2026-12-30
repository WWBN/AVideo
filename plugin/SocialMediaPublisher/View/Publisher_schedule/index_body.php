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
    'name' => 'Publisher_schedule',
    'url' => 'plugin/SocialMediaPublisher/View/Publisher_schedule/',
    'icon' => 'far fa-calendar-alt',
    'serverSide' => true,
    'fields' => array(
        'videos_id' => array('label' => __('Video'), 'type' => AVideoEditor::TYPE_VIDEO, 'required' => true),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'publisher_social_medias_id' => array('label' => __('Provider'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Publisher_schedule::getAllPublisher_social_medias(), 'name')),
        'scheduled_timestamp' => array('label' => __('Date'), 'type' => AVideoEditor::TYPE_TIMESTAMP, 'required' => true),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'timezone' => array('label' => __('Timezone'), 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'videos_id' => array('title' => __('Video'), 'type' => 'main', 'text' => 'videos_id_name'),
        'users_id' => array('title' => __('User'), 'text' => 'users_id_name'),
        'publisher_social_medias_id' => __('Provider'),
        'scheduled_timestamp' => __('Date'),
        'status' => __('Status'),
    ),
));
