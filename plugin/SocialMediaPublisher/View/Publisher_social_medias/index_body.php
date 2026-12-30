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
    'name' => 'Publisher_social_medias',
    'url' => 'plugin/SocialMediaPublisher/View/Publisher_social_medias/',
    'serverSide' => true,
    'columns' => array(
        'id' => __('#'),
        'name' => array('title' => __('Provider'), 'type' => 'main'),
        'status' => __('Status'),
        'created' => __('Created'),
        'modified' => __('Modified'),
    ),
));
?>
<script type="text/javascript">
    avideoEditor.extend('Publisher_social_medias', {
        onDeleted: function () {
            if (typeof Publisher_user_preferencestableVar !== 'undefined') {
                Publisher_user_preferencestableVar.ajax.reload();
            }
        }
    });
</script>
