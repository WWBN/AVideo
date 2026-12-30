<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('UserConnections');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('UserConnections', 'fas fa-user-friends', array(
    'Users_connections' => array('fas fa-user-friends', __('Users Connections'), 'plugin/UserConnections/View/Users_connections/index_body.php'),
), array('title' => 'User Connections'));
