<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('Scheduler');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('Scheduler', 'far fa-clock', array(
    'Scheduler_commands' => array('fas fa-terminal', __('Scheduler Commands'), 'plugin/Scheduler/View/Scheduler_commands/index_body.php'),
    'Emails_messages' => array('fas fa-envelope', __('Emails Messages'), 'plugin/Scheduler/View/Emails_messages/index_body.php'),
    'Email_to_user' => array('fas fa-paper-plane', __('Email To User'), 'plugin/Scheduler/View/Email_to_user/index_body.php'),
));
