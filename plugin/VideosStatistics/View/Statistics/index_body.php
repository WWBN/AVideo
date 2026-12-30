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
    'name' => 'Statistics',
    'url' => 'plugin/VideosStatistics/View/Statistics/',
    'icon' => 'fas fa-chart-bar',
    'serverSide' => true,
    'fields' => array(
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'total_videos' => array('label' => __('Total Videos'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'total_video_views' => array('label' => __('Total Video Views'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'total_subscriptions' => array('label' => __('Total Subscriptions'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'total_comments' => array('label' => __('Total Comments'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'total_likes' => array('label' => __('Total Likes'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'total_dislikes' => array('label' => __('Total Dislikes'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'total_duration_seconds' => array('label' => __('Total Duration Seconds'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'collected_date' => array('label' => __('Collected Date'), 'required' => true, 'attributes' => array('type' => 'date')),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name'),
        'total_videos' => __('Total Videos'),
        'total_video_views' => __('Total Video Views'),
        'total_subscriptions' => __('Total Subscriptions'),
        'total_comments' => __('Total Comments'),
        'total_likes' => __('Total Likes'),
        'total_dislikes' => __('Total Dislikes'),
        'total_duration_seconds' => __('Total Duration Seconds'),
        'collected_date' => __('Collected Date'),
    ),
));
