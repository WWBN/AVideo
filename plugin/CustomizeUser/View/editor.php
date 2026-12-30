<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('CustomizeUser');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('CustomizeUser', 'fas fa-user', array(
    'Categories_has_users_groups' => array('fas fa-list', __('Categories and User Groups'), 'plugin/CustomizeUser/View/Categories_has_users_groups/index_body.php'),
    'Users_extra_info' => array('fas fa-address-book', __('Users Extra Info'), 'plugin/CustomizeUser/View/Users_extra_info/index_body.php'),
    'Users_affiliations' => array('fas fa-child', __('Users Affiliations'), 'plugin/CustomizeUser/View/Users_affiliations/index_body.php'),
), array('title' => 'Customize User'));
