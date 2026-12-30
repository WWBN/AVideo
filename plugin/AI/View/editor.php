<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('AI');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('AI', 'fas fa-robot', array(
    'Ai_responses' => array('fas fa-comment-dots', __('Responses'), 'plugin/AI/View/Ai_responses/index_body.php'),
    'Ai_metatags_responses' => array('fas fa-tags', __('Metatags'), 'plugin/AI/View/Ai_metatags_responses/index_body.php'),
    'Ai_transcribe_responses' => array('fas fa-closed-captioning', __('Transcriptions'), 'plugin/AI/View/Ai_transcribe_responses/index_body.php'),
));
