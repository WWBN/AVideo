<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage("You can not do this");
    exit;
}
?>

<div class="container-fluid">
    <div class="panel panel-default">
        <div class="panel-heading content-page-header">
            <h1 class="content-heading"><i class="fas fa-tags text-primary" aria-hidden="true"></i> <?php echo __('Tag Types'); ?></h1>
        </div>
        <div class="panel-body content-editor">
            <form id="panelForm">
                <input type="hidden" name="campId" id="campId" value="">
                <div class="form-group">
                    <label for="name"><?php echo __("Name"); ?></label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="<?php echo __("Name"); ?>" required>
                </div>
                <div class="content-toolbar">
                    <button type="reset" class="btn btn-default" id="newLiveLink"><i class="fas fa-plus" aria-hidden="true"></i> <?php echo __("New"); ?></button>
                    <button class="btn btn-primary" type="submit"><i class="fas fa-save" aria-hidden="true"></i> <?php echo __("Save"); ?></button>
                </div>
            </form>
            <div>
                <table id="campaignTable" class="display table table-striped table-hover table-condensed" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?php echo __("Name"); ?></th>
                            <th><?php echo __("Created"); ?></th>
                            <th><?php echo __("Modified"); ?></th>
                            <th><?php echo __("Actions"); ?></th>
                        </tr>
                    </thead>
                    <tfoot>
                        <tr>
                            <th><?php echo __("Name"); ?></th>
                            <th><?php echo __("Created"); ?></th>
                            <th><?php echo __("Modified"); ?></th>
                            <th><?php echo __("Actions"); ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="btnModelLinks" class="hidden">
    <div class="avideo-table-actions">
        <button type="button" title="<?php echo __("Edit"); ?>" class="editor_edit_link btn btn-default btn-xs">
            <i class="fa fa-edit"></i>
        </button>
        <button type="button" title="<?php echo __("Delete"); ?>" class="editor_delete_link btn btn-danger btn-xs">
            <i class="fa fa-trash"></i>
        </button>
    </div>
</div>
<script type="text/javascript" src="<?php echo getURL('view/css/DataTables/datatables.min.js'); ?>"></script>

<script type="text/javascript">
    $(document).ready(function () {
        var tableLinks = $('#campaignTable').DataTable({
            dom: window.avideoTableLayout || 'lfrtip',
            "ajax": "<?php echo $global['webSiteRootURL']; ?>plugin/VideoTags/tagTypes.json.php",
            "columns": [
                {"data": "name"},
                {"data": "created"},
                {"data": "modified"},
                {
                    sortable: false,
                    data: null,
                    defaultContent: $('#btnModelLinks').html(), "width": "80px"
                }
            ],
            select: true,
        });

        $('#campaignTable').on('click', 'button.editor_delete_link', async function (e) {
            e.preventDefault();
            var row = tableLinks.row($(this).closest('tr')).data();
            if (!row || !await avideoConfirm('You will not be able to recover this action!')) {
                return;
            }
            modal.showPleaseWait();
            $.ajax({
                type: 'post',
                url: webSiteRootURL + 'plugin/VideoTags/deleteTagTypes.json.php',
                data: {id: row.id},
                success: function (response) {
                    if (response.error) {
                        avideoAlertError(response.msg || __('Item could not be deleted!'));
                        return;
                    }
                    if ($('#campId').val() === String(row.id)) {
                        $('#panelForm')[0].reset();
                    }
                    avideoToastSuccess(__('Item deleted!'));
                    tableLinks.ajax.reload(null, false);
                },
                error: function () { avideoToastError(__('Request failed. Please check your connection.')); },
                complete: function () { modal.hidePleaseWait(); }
            });
        });

        $('#campaignTable').on('click', 'button.editor_edit_link', function (e) {
            e.preventDefault();
            var tr = $(this).closest('tr')[0];
            var data = tableLinks.row(tr).data();
            $('#campId').val(data.id);
            $('#name').val(data.name);
            $('#name').trigger('focus');
        });

        $('#panelForm').on('submit', function (e) {
            e.preventDefault();
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL+'plugin/VideoTags/addTagTypes.php',
                data: $('#panelForm').serialize(),
                type: 'post',
                success: function (response) {
                    if (response.error) {
                        avideoAlertError(response.msg || __('Request failed'));
                        return;
                    }
                    avideoToastSuccess(__('Saved'));
                    $('#panelForm')[0].reset();
                    tableLinks.ajax.reload(null, false);
                },
                error: function () { avideoToastError(__('Request failed. Please check your connection.')); },
                complete: function () {
                    modal.hidePleaseWait();
                }
            });
        });
        
        $('#panelForm').on('reset', function () {
            $('#campId').val('');
        });
    });
</script>