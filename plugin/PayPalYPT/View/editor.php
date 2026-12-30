<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('PayPalYPT');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('PayPalYPT', 'fab fa-paypal', array(
    'PayPalYPT_log' => array('fas fa-clipboard-list', __('PayPalYPT Log'), 'plugin/PayPalYPT/View/PayPalYPT_log/index_body.php'),
), array('title' => 'PayPal'));
