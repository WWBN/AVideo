<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
$connectionStatus = array_map('__', Users_connections::STATUS_TEXT);
AVideoEditor::printEditor(array(
    'name' => 'Users_connections',
    'url' => 'plugin/UserConnections/View/Users_connections/',
    'icon' => 'fas fa-user-friends',
    'serverSide' => true,
    'fields' => array(
        'users_id1' => array('label' => __('User 1'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'user1_status' => array('label' => __('User 1 Status'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'value' => Users_connections::STATUS_APPROVED, 'options' => $connectionStatus),
        'user1_mute' => array('label' => __('User 1 Mute'), 'type' => AVideoEditor::TYPE_CHECKBOX),
        'users_id2' => array('label' => __('User 2'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'user2_status' => array('label' => __('User 2 Status'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'value' => Users_connections::STATUS_I_NEED_TO_APPROVE, 'options' => $connectionStatus),
        'user2_mute' => array('label' => __('User 2 Mute'), 'type' => AVideoEditor::TYPE_CHECKBOX),
        'created_php_time' => array('type' => AVideoEditor::TYPE_HIDDEN),
        'modified_php_time' => array('type' => AVideoEditor::TYPE_HIDDEN),
        'json' => array('label' => __('Json'), 'type' => AVideoEditor::TYPE_JSON, 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id1' => array('title' => __('User 1'), 'type' => 'main', 'text' => 'users_id1_name'),
        'user1_status' => __('User 1 Status'),
        'users_id2' => array('title' => __('User 2'), 'type' => 'main', 'text' => 'users_id2_name'),
        'user2_status' => __('User 2 Status'),
        'created_php_time' => array('title' => __('Created'), 'type' => 'timestamp'),
    ),
));
