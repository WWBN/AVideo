<?php
require_once '../../../videos/configuration.php';
AVideoPlugin::loadPlugin('AuthorizeNet');
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('AuthorizeNet', 'fas fa-credit-card', array(
    'Anet_webhook_log' => array('fas fa-list', __('Webhook Log'), 'plugin/AuthorizeNet/View/Anet_webhook_log/index_body.php'),
));
