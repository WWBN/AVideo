<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
$_POST['sort']['pl.name'] = 'ASC';
AVideoEditor::printEditor(array(
    'name' => 'Playlists_schedules',
    'url' => 'plugin/PlayLists/View/Playlists_schedules/',
    'icon' => 'far fa-calendar-alt',
    'fields' => array(
        'name' => array('label' => __('Name'), 'required' => true, 'decode' => true),
        'description' => array('label' => __('Description'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'playlists_id' => array('label' => __('Program'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(PlayList::getAllToShowOnTV(), function ($row) {
            return "{$row['name']} ({$row['user']})";
        })),
        'start_datetime' => array('label' => __('Start'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
        'finish_datetime' => array('label' => __('Finish'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
        'repeat' => array('label' => __('Repeat'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => array_map('__', Playlists_schedules::$REPEAT_TEXT)),
        'loop' => array('label' => __('Loop'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => AVideoEditor::getYesNoOptions()),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'parameters' => array('label' => __('Parameters'), 'type' => AVideoEditor::TYPE_JSON, 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'name' => array('title' => __('Name'), 'type' => 'main', 'sub' => array('description')),
        'start_datetime' => __('Start'),
        'finish_datetime' => __('Finish'),
        'repeat' => array('title' => __('Repeat'), 'text' => 'repeatText'),
        'loop' => array('title' => __('Loop'), 'type' => 'bool'),
        'status' => array('title' => __('Status'), 'text' => 'statusText'),
    ),
));
