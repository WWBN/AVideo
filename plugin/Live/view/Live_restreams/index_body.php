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
    'name' => 'Live_restreams',
    'url' => 'plugin/Live/view/Live_restreams/',
    'icon' => 'fas fa-share-alt',
    'actions' => array('check' => array('fas fa-check', __('Check'))),
    'fields' => array(
        'name' => array('label' => __('Name'), 'required' => true, 'decode' => true),
        'stream_url' => array('label' => __('Stream URL'), 'required' => true),
        'stream_key' => array('label' => __('Stream Key'), 'required' => true, 'attributes' => array('autocomplete' => 'off', 'spellcheck' => 'false')),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'users_id' => array('type' => AVideoEditor::TYPE_HIDDEN),
        'parameters' => array('label' => __('Parameters'), 'type' => AVideoEditor::TYPE_JSON, 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'name' => array('title' => __('Name'), 'type' => 'main', 'sub' => array('stream_url')),
        'stream_key' => array('title' => __('Stream Key'), 'text' => 'stream_key_short'),
        'status' => __('Status'),
    ),
));
?>
<script type="text/javascript">
    avideoEditor.extend('Live_restreams', {
        onAction: function (name, row) {
            avideoModalIframe(webSiteRootURL + 'plugin/Live/view/Live_restreams/getLiveKey.json.php?token=' + encodeURIComponent(row.restreamsToken));
        }
    });
</script>
