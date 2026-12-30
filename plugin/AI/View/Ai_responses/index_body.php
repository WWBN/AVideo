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
    'name' => 'Ai_responses',
    'url' => 'plugin/AI/View/Ai_responses/',
    'icon' => 'fas fa-comment-dots',
    'serverSide' => true,
    'fields' => array(
        'videos_id' => array('label' => __('Video'), 'type' => AVideoEditor::TYPE_VIDEO, 'required' => true),
        'elapsedTime' => array('label' => __('Elapsed time (seconds)'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('step' => 'any', 'min' => '0')),
    ),
    'columns' => array(
        'id' => __('#'),
        'videos_id' => array('title' => __('Video'), 'type' => 'main', 'text' => 'videos_id_name'),
        'elapsedTime' => __('Elapsed time (seconds)'),
    ),
));
