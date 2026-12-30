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
    'name' => 'PayPalYPT_log',
    'url' => 'plugin/PayPalYPT/View/PayPalYPT_log/',
    'icon' => 'fas fa-clipboard-list',
    'serverSide' => true,
    'fields' => array(
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'required' => true),
        'value' => array('label' => __('Value'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('step' => 'any')),
        'token' => array('label' => __('Token'), 'required' => true),
        'agreement_id' => array('name' => 'paypal_agreement', 'label' => __('Agreement ID')),
        'recurring_payment_id' => array('name' => 'paypal_recurring_payment', 'label' => __('Recurring Payment ID')),
        'json' => array('label' => __('Json'), 'type' => AVideoEditor::TYPE_JSON, 'required' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'users_id' => array('title' => __('User'), 'type' => 'main', 'text' => 'users_id_name', 'sub' => array('token')),
        'value' => array('title' => __('Value'), 'type' => 'price'),
        'json' => __('Json'),
        'created' => __('Created'),
    ),
));
