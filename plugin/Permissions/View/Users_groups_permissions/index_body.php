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
    'name' => 'Users_groups_permissions',
    'url' => 'plugin/Permissions/View/Users_groups_permissions/',
    'icon' => 'fas fa-user-lock',
    'fields' => array(
        'users_groups_id' => array('label' => __('User Group'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Users_groups_permissions::getAllUsers_groups(), 'group_name')),
        'plugins_id' => array('label' => __('Plugin'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Users_groups_permissions::getAllPlugins(), 'name')),
        'name' => array('label' => __('Name'), 'decode' => true),
        'type' => array('label' => __('Permission number'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_groups_id' => array('title' => __('User Group'), 'type' => 'main'),
        'plugins_id' => __('Plugin'),
        'name' => __('Name'),
        'type' => __('Permission number'),
        'status' => __('Status'),
    ),
));
