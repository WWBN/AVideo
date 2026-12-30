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
    'name' => 'Meet_join_log',
    'url' => 'plugin/Meet/View/Meet_join_log/',
    'icon' => 'fas fa-clipboard-list',
    'serverSide' => true,
    'fields' => array(
        'meet_schedule_id' => array('label' => __('Meeting'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Meet_join_log::getAllMeet_schedule(), function ($row) {
            return "#{$row['id']} {$row['topic']} ({$row['starts']})";
        })),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER),
        'ip' => array('label' => __('IP'), 'required' => true),
        'user_agent' => array('label' => __('User Agent'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name', 'sub' => array('user_agent')),
        'meet_schedule_id' => __('Meeting'),
        'ip' => __('IP'),
        'created' => __('Created'),
    ),
));
