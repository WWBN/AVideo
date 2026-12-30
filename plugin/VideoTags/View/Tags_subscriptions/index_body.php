<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
require_once $global['systemRootPath'] . 'plugin/VideoTags/Objects/Tags.php';
AVideoEditor::printEditor(array(
    'name' => 'Tags_subscriptions',
    'url' => 'plugin/VideoTags/View/Tags_subscriptions/',
    'icon' => 'fas fa-bell',
    'serverSide' => true,
    'fields' => array(
        'tags_id' => array('label' => __('Tag'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Tags::getAll(), 'name')),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name'),
        'tags_id' => __('Tag'),
    ),
));
