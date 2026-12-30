<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
$meetVisibility = array(2 => __('Public'), 1 => __('Logged Users Only'), 0 => __('Specific User Groups'));
AVideoEditor::printEditor(array(
    'name' => 'Meet_schedule',
    'url' => 'plugin/Meet/View/Meet_schedule/',
    'icon' => 'far fa-calendar-alt',
    'serverSide' => true,
    'fields' => array(
        'topic' => array('label' => __('Topic'), 'required' => true, 'decode' => true),
        'name' => array('label' => __('Name'), 'required' => true, 'decode' => true),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'starts' => array('label' => __('Starts'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
        'finish' => array('label' => __('Finish'), 'type' => AVideoEditor::TYPE_DATE),
        'public' => array('label' => __('Visibility'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => $meetVisibility),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'live_stream' => array('label' => __('Live Stream'), 'type' => AVideoEditor::TYPE_CHECKBOX),
        'password' => array('label' => __('Password'), 'attributes' => array('autocomplete' => 'off')),
        'meet_code' => array('label' => __('Meet Code'), 'required' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'topic' => array('title' => __('Topic'), 'type' => 'main', 'sub' => array('name')),
        'identification' => array('title' => __('User'), 'orderable' => false),
        'starts' => __('Starts'),
        'public' => __('Visibility'),
        'live_stream' => __('Live Stream'),
        'status' => __('Status'),
    ),
));
