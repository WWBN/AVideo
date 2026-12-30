<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('You can not do this');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printPage('CloneSite', 'fas fa-clone', array(
    'clones' => array('fas fa-clone', __('Manage Clones'), function () {
        AVideoEditor::printEditor(array(
            'name' => 'clones',
            'url' => 'plugin/CloneSite/',
            'endpoints' => array('list' => 'clones.json.php'),
            'deleteMessage' => '{url}: ' . __('You will not be able to recover this action!'),
            'order' => array(array(2, 'desc')),
            'actions' => array(
                'activate' => array('fas fa-check-square', __('Activate'), 'btn-success'),
                'deactivate' => array('fas fa-ban', __('Deactivate'), 'btn-default'),
            ),
            'columns' => array(
                'url' => array('title' => __('URL'), 'type' => 'main'),
                'key' => array('title' => __('Key'), 'type' => 'clamp'),
                'last_clone_request' => __('Last Clone'),
                'status' => array('title' => __('Status'), 'options' => AVideoEditor::getStatusOptions()),
            ),
        ));
        ?>
        <script type="text/javascript">
            avideoEditor.extend('clones', {
                canActionRow: function (name, row) {
                    return (row.status === 'i') === (name === 'activate');
                },
                onAction: function (name, row, table) {
                    avideoEditor.post('plugin/CloneSite/changeStatus.json.php', {id: row.id}, function () {
                        table.ajax.reload(null, false);
                    });
                }
            });
        </script>
        <?php
    }),
), array('title' => 'Clone Site'));
