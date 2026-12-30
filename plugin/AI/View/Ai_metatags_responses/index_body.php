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
    'name' => 'Ai_metatags_responses',
    'url' => 'plugin/AI/View/Ai_metatags_responses/',
    'icon' => 'fas fa-tags',
    'serverSide' => true,
    'fields' => array(
        'ai_responses_id' => array('label' => __('Response'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Ai_metatags_responses::getAllAi_responses(), function ($row) {
            return "#{$row['id']} (" . __('Video') . " {$row['videos_id']})";
        })),
        'videoTitles' => array('label' => __('Titles'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'keywords' => array('label' => __('Keywords'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'professionalDescription' => array('label' => __('Professional description'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'casualDescription' => array('label' => __('Casual description'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'shortSummary' => array('label' => __('Short summary'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'metaDescription' => array('label' => __('Meta description'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'rrating' => array('label' => __('Rating'), 'required' => true, 'decode' => true),
        'rratingJustification' => array('label' => __('Rating justification'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
        'prompt_tokens' => array('label' => __('Prompt tokens'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'completion_tokens' => array('label' => __('Completion tokens'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => '0')),
        'price_prompt_tokens' => array('label' => __('Prompt price'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('step' => 'any')),
        'price_completion_tokens' => array('label' => __('Completion price'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('step' => 'any')),
    ),
    'columns' => array(
        'id' => __('#'),
        'videoTitles' => __('Titles'),
        'shortSummary' => __('Short summary'),
        'keywords' => __('Keywords'),
        'rrating' => __('Rating'),
        'prompt_tokens' => __('Prompt tokens'),
        'completion_tokens' => __('Completion tokens'),
    ),
));
