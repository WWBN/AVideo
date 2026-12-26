<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isAdmin()) {
    forbiddenPage("You can not manager plugin Audit");
    exit;
}
$_page = new Page(array('Audit'));
$_page->loadBasicCSSAndJS();
?>
<div class="container-fluid">
    <div class="panel panel-default">
        <?php echo Page::getPanelHeader(__('Audit'), 'fas fa-clipboard-list', getTourHelpButton('plugin/Audit/page/editor.help.json')); ?>
        <div class="panel-body">
            <table id="auditTable" class="table table-striped table-condensed" width="100%">
                <thead>
                    <tr>
                        <th><?php echo __('Class'); ?></th>
                        <th><?php echo __('Method'); ?></th>
                        <th><?php echo __('Statement'); ?></th>
                        <th><?php echo __('Format'); ?></th>
                        <th><?php echo __('Values'); ?></th>
                        <th><?php echo __('Created'); ?></th>
                        <th><?php echo __('User'); ?></th>
                        <th><?php echo __('IP'); ?></th>
                    </tr>
                </thead>
                <tfoot>
                    <tr>
                        <th><?php echo __('Class'); ?></th>
                        <th><?php echo __('Method'); ?></th>
                        <th><?php echo __('Statement'); ?></th>
                        <th><?php echo __('Format'); ?></th>
                        <th><?php echo __('Values'); ?></th>
                        <th><?php echo __('Created'); ?></th>
                        <th><?php echo __('User'); ?></th>
                        <th><?php echo __('IP'); ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<script>
    $(document).ready(function() {
        var auditTable = $('#auditTable').DataTable({
            dom: window.avideoTableLayout || 'lfrtip',
            "processing": true,
            "serverSide": true,
            "ajax": {
                "url": "<?php echo $global['webSiteRootURL']; ?>plugin/Audit/page/audits.json.php",
            },
            "columns": [{
                    "data": "class"
                },
                {
                    "data": "method"
                },
                {
                    "data": "statement"
                },
                {
                    "data": "formats"
                },
                {
                    "data": "values"
                },
                {
                    "data": "created"
                },
                {
                    "data": "user"
                },
                {
                    "data": "ip"
                },
            ],
            select: true,
            "order": [
                [5, "desc"]
            ]
        });
    });
</script>
<?php
$_page->print();
?>