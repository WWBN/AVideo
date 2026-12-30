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
    'name' => 'Ai_transcribe_responses',
    'url' => 'plugin/AI/View/Ai_transcribe_responses/',
    'icon' => 'fas fa-closed-captioning',
    'serverSide' => true,
    'fields' => array(
        'ai_responses_id' => array('label' => __('Response'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Ai_transcribe_responses::getAllAi_responses(), function ($row) {
            return "#{$row['id']} (" . __('Video') . " {$row['videos_id']})";
        })),
        'language' => array('label' => __('Language')),
        'text' => array('label' => __('Text'), 'type' => AVideoEditor::TYPE_TEXTAREA), // list.json.php already decodes it
        'vtt' => array('label' => __('VTT'), 'type' => AVideoEditor::TYPE_TEXTAREA),
        'duration' => array('label' => __('Duration'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('step' => 'any')),
        'total_price' => array('label' => __('Total price'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('step' => 'any')),
        'size_in_bytes' => array('label' => __('Size in bytes'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'mp3_url' => array('label' => __('MP3 URL')),
    ),
    'columns' => array(
        'id' => __('#'),
        'language' => __('Language'),
        'text' => __('Text'),
        'duration' => __('Duration'),
        'total_price' => __('Total price'),
        'size_in_bytes' => __('Size in bytes'),
    ),
));
