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
    'name' => 'Live_restreams_logs',
    'url' => 'plugin/Live/view/Live_restreams_logs/',
    'actions' => array('log' => array('fas fa-terminal', __('Log'))),
    'serverSide' => true,
    'columns' => array(
        'id' => __('#'),
        'logFile' => __('Log'),
        'live_transmitions_history_id' => __('Live History #'),
        'live_restreams_id' => __('Restream #'),
        'created' => __('Created'),
    ),
));
?>
<script type="text/javascript">
    avideoEditor.extend('Live_restreams_logs', {
        onAction: function (name, row) {
            avideoModalIframe(webSiteRootURL + 'plugin/Live/view/Live_restreams/logViewer.php?live_restreams_logs_id=' + encodeURIComponent(row.id));
        }
    });
</script>
