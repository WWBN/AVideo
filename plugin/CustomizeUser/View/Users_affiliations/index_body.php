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
    'name' => 'Users_affiliations',
    'url' => 'plugin/CustomizeUser/View/Users_affiliations/',
    'icon' => 'fas fa-child',
    'fields' => array(
        'users_id_company' => array('label' => __('Company'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'options' => AVideoEditor::getOptions(Users_affiliations::getAllUsers(true), function ($row) {
            return "{$row['user']} - {$row['email']}";
        })),
        'users_id_affiliate' => array('label' => __('Affiliate'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'company_agree_date' => array('label' => __('Company Agree Date'), 'type' => AVideoEditor::TYPE_DATE),
        'affiliate_agree_date' => array('label' => __('Affiliate Agree Date'), 'type' => AVideoEditor::TYPE_DATE),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
    ),
    'columns' => array(
        'id' => __('#'),
        'company' => array('title' => __('Company'), 'type' => 'main'),
        'affiliate' => array('title' => __('Affiliate'), 'type' => 'main'),
        'status' => __('Status'),
        'company_agree_date' => __('Company Agree Date'),
        'affiliate_agree_date' => __('Affiliate Agree Date'),
    ),
));
