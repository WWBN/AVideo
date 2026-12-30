<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('Permissions');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('Permissions', 'fas fa-user-lock', array(
    'Users_groups_permissions' => array('fas fa-users', __('Users Groups Permissions'), 'plugin/Permissions/View/Users_groups_permissions/index_body.php'),
));
