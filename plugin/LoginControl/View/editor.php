<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('LoginControl');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('LoginControl', 'fas fa-sign-in-alt', array(
    'logincontrol_history' => array('fas fa-history', __('Users Login History'), 'plugin/LoginControl/View/Users_login_history/index_body.php'),
), array('title' => 'Login Control'));
