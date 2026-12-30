<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('PlayLists');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('PlayLists', 'fas fa-list', array(
    'Playlists_schedules' => array('far fa-calendar-alt', __('Playlists Schedules'), 'plugin/PlayLists/View/Playlists_schedules/index_body.php'),
));
