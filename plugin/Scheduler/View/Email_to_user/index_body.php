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
    'name' => 'Email_to_user',
    'url' => 'plugin/Scheduler/View/Email_to_user/',
    'icon' => 'fas fa-paper-plane',
    'serverSide' => true,
    'fields' => array(
        'emails_messages_id' => array('label' => __('Message'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Email_to_user::getAllEmails_messages(), 'subject')),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'sent_at' => array('label' => __('Sent At'), 'type' => AVideoEditor::TYPE_DATE),
        'timezone' => array('label' => __('Timezone'), 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name'),
        'emails_messages_id' => __('Message'),
        'sent_at' => __('Sent At'),
    ),
));
