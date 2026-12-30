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
    'name' => 'Meet_schedule_has_users_groups',
    'url' => 'plugin/Meet/View/Meet_schedule_has_users_groups/',
    'icon' => 'fas fa-users',
    'fields' => array(
        'meet_schedule_id' => array('label' => __('Meeting'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Meet_schedule_has_users_groups::getAllMeet_schedule(), function ($row) {
            return "#{$row['id']} {$row['topic']} ({$row['starts']})";
        })),
        'users_groups_id' => array('label' => __('User Group'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Meet_schedule_has_users_groups::getAllUsers_groups(), 'group_name')),
    ),
    'columns' => array(
        'id' => __('#'),
        'meet_schedule_id' => __('Meeting'),
        'users_groups_id' => __('User Group'),
    ),
));
