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
    'name' => 'Anet_webhook_log',
    'url' => 'plugin/AuthorizeNet/View/Anet_webhook_log/',
    'canDelete' => false,
    'serverSide' => true,
    'columns' => array(
        'id' => __('#'),
        'event_type' => array('title' => __('Event Type'), 'type' => 'main'),
        'payload_id' => array('title' => __('Trans ID'), 'orderable' => false),
        'payload_amount' => array('title' => __('Amount'), 'orderable' => false),
        'payload_code' => array('title' => __('Auth Code'), 'orderable' => false),
        'processed' => array('title' => __('Processed'), 'type' => 'bool'),
        'error_text' => array('title' => __('Error'), 'type' => 'clamp'),
        'created_php_time' => array('title' => __('Created'), 'type' => 'timestamp'),
    ),
));
?>
<script type="text/javascript">
    (function () {
        function payload(key) {
            return function (value, row) {
                try {
                    value = JSON.parse(row.payload_json)[key];
                    return value === null || typeof value === 'undefined' ? '' : avideoEditor.esc(value);
                } catch (e) {
                    return '';
                }
            };
        }
        avideoEditor.extend('Anet_webhook_log', {
            columns: {payload_id: payload('id'), payload_amount: payload('authAmount'), payload_code: payload('authCode')}
        });
    })();
</script>
