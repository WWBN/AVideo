<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('AutoPostOnSocialMedia');
AVideoPlugin::loadPlugin('Scheduler');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('AutoPostOnSocialMedia', 'fas fa-share-alt', array(
    'autoPostSchedule' => array('fas fa-calendar-alt', __('Schedule'), 'plugin/AutoPostOnSocialMedia/View/schedule.php'),
), array(
    'title' => 'Auto Post On Social Media',
    'actions' => '<button type="button" class="btn btn-default btn-sm" id="autoPostAll"><i class="fas fa-check-double" aria-hidden="true"></i> ' . __('Select All') . '</button>'
        . '<button type="button" class="btn btn-primary btn-sm" id="autoPostSave"><i class="fas fa-save" aria-hidden="true"></i> ' . __('Save') . '</button>',
));
