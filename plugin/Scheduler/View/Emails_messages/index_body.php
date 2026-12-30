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
    'name' => 'Emails_messages',
    'url' => 'plugin/Scheduler/View/Emails_messages/',
    'icon' => 'fas fa-envelope',
    'serverSide' => true,
    'fields' => array(
        'subject' => array('label' => __('Subject'), 'required' => true),
        'message' => array('label' => __('Message'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'attributes' => array('rows' => '8')),
    ),
    'columns' => array(
        'id' => __('#'),
        'subject' => array('title' => __('Subject'), 'type' => 'main', 'sub' => array('message')),
        'created' => __('Created'),
    ),
));
