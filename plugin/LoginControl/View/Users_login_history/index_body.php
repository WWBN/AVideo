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
    'name' => 'logincontrol_history',
    'url' => 'plugin/LoginControl/View/Users_login_history/',
    'icon' => 'fas fa-history',
    'serverSide' => true,
    'fields' => array(
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'ip' => array('label' => __('IP'), 'required' => true),
        'uniqidV4' => array('label' => __('Device ID'), 'required' => true),
        'user_agent' => array('label' => __('User Agent'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'confirmation_code' => array('label' => __('Confirmation Code'), 'required' => true),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name', 'sub' => array('user_agent')),
        'ip' => __('IP'),
        'confirmation_code' => __('Confirmation Code'),
        'status' => __('Status'),
        'created' => __('Created'),
    ),
));
