<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('Meet');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('Meet', 'fas fa-video', array(
    'Meet_schedule' => array('far fa-calendar-alt', __('Meetings'), 'plugin/Meet/View/Meet_schedule/index_body.php'),
    'Meet_schedule_has_users_groups' => array('fas fa-users', __('User Groups'), 'plugin/Meet/View/Meet_schedule_has_users_groups/index_body.php'),
    'Meet_join_log' => array('fas fa-clipboard-list', __('Join Log'), 'plugin/Meet/View/Meet_join_log/index_body.php'),
));
