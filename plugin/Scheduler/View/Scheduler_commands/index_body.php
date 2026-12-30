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
    'name' => 'Scheduler_commands',
    'url' => 'plugin/Scheduler/View/Scheduler_commands/',
    'icon' => 'fas fa-terminal',
    'serverSide' => true,
    'fields' => array(
        'callbackURL' => array('label' => __('Callback URL'), 'required' => true),
        'type' => array('label' => __('Type'), 'required' => true),
        'date_to_execute' => array('label' => __('Date To Execute'), 'type' => AVideoEditor::TYPE_DATE),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS, 'options' => array('a' => __('Active'), 'i' => __('Inactive'), 'c' => __('Canceled'), 'e' => __('Executed'), 'r' => __('Repeat'))),
        'repeat_help' => array('type' => AVideoEditor::TYPE_HTML, 'html' => '<p class="help-block">' . __('With the status Repeat, it runs when the fields below match the current time. Leave a field blank to match any value.') . '</p>'),
        'repeat_minute' => array('label' => __('Minute'), 'type' => AVideoEditor::TYPE_NUMBER, 'attributes' => array('min' => 0, 'max' => 59)),
        'repeat_hour' => array('label' => __('Hour'), 'type' => AVideoEditor::TYPE_NUMBER, 'attributes' => array('min' => 0, 'max' => 23)),
        'repeat_day_of_month' => array('label' => __('Day of month'), 'type' => AVideoEditor::TYPE_NUMBER, 'attributes' => array('min' => 1, 'max' => 31)),
        'repeat_month' => array('label' => __('Month'), 'type' => AVideoEditor::TYPE_NUMBER, 'attributes' => array('min' => 1, 'max' => 12)),
        'repeat_day_of_week' => array('label' => __('Day of week'), 'type' => AVideoEditor::TYPE_NUMBER, 'attributes' => array('min' => 0, 'max' => 6), 'help' => __('0 is Sunday')),
        'parameters' => array('label' => __('Parameters'), 'type' => AVideoEditor::TYPE_JSON, 'advanced' => true),
        'executed_in' => array('label' => __('Executed In'), 'type' => AVideoEditor::TYPE_DATE, 'advanced' => true),
        'callbackResponse' => array('label' => __('Callback Response'), 'type' => AVideoEditor::TYPE_JSON, 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'type' => array('title' => __('Type'), 'type' => 'main', 'sub' => array('callbackURL', 'parameters')),
        'date_to_execute' => __('Date To Execute'),
        'executed_in' => __('Executed In'),
        'repeat_minute' => __('Minute'),
        'repeat_hour' => __('Hour'),
        'repeat_day_of_month' => __('Day of month'),
        'repeat_month' => __('Month'),
        'repeat_day_of_week' => __('Day of week'),
        'status' => __('Status'),
    ),
));
