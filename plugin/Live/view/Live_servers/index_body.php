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
    'name' => 'Live_servers',
    'url' => 'plugin/Live/view/Live_servers/',
    'icon' => 'fas fa-server',
    'actions' => array('go' => array('fas fa-broadcast-tower', __('Go Live'))),
    'fields' => array(
        'name' => array('label' => __('Name'), 'required' => true, 'decode' => true),
        'rtmp_server' => array('label' => __('RTMP Server'), 'required' => true, 'attributes' => array('type' => 'url')),
        'playerServer' => array('label' => __('Player Server'), 'required' => true, 'attributes' => array('type' => 'url')),
        'stats_url' => array('label' => __('Stats URL'), 'required' => true, 'attributes' => array('type' => 'url')),
        'getRemoteFile' => array('label' => __('Get Remote File URL'), 'required' => true, 'attributes' => array('type' => 'url')),
        'restreamerURL' => array('label' => __('Restreamer URL'), 'help' => __('Leave it blank to use the plugin settings'), 'attributes' => array('type' => 'url')),
        'controlURL' => array('label' => __('Control URL'), 'help' => __('Leave it blank to use the plugin settings'), 'attributes' => array('type' => 'url')),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'disableDVR' => array('label' => __('Disable DVR'), 'type' => AVideoEditor::TYPE_CHECKBOX),
        'disableGifThumbs' => array('label' => __('Disable Gif Thumbs'), 'type' => AVideoEditor::TYPE_CHECKBOX),
        'useAadaptiveMode' => array('label' => __('Use Adaptive Mode'), 'type' => AVideoEditor::TYPE_CHECKBOX),
        'protectLive' => array('label' => __('Protect Live'), 'type' => AVideoEditor::TYPE_CHECKBOX),
    ),
    'columns' => array(
        'id' => __('#'),
        'name' => array('title' => __('Name'), 'type' => 'main', 'sub' => array('rtmp_server')),
        'status' => __('Status'),
    ),
));
?>
<script type="text/javascript">
    avideoEditor.extend('Live_servers', {
        onAction: function (name, row) {
            document.location = webSiteRootURL + 'plugin/Live/?live_servers_id=' + row.id;
        }
    });
</script>
