
<table id="bookmarkTable" class="table table-striped" width="100%">
    <thead>
        <tr>
            <th>Bookmark</th>
            <th><?php echo __("Seconds"); ?></th>
            <th>Video ID</th>
            <th>Video Title</th>
            <th><?php echo __("Actions"); ?></th>
        </tr>
    </thead>
    <tfoot>
        <tr>
            <th>Bookmark</th>
            <th><?php echo __("Seconds"); ?></th>
            <th>Video ID</th>
            <th>Video Title</th>
            <th><?php echo __("Actions"); ?></th>
        </tr>
    </tfoot>
</table>
<script>
    $(document).ready(function () {
        bookmarkTable = $('#bookmarkTable').DataTable({
            dom: window.avideoTableLayout || 'lfrtip',
            "processing": true,
            "serverSide": true,
            "ajax": {
                "url": "<?php echo $global['webSiteRootURL']; ?>plugin/Bookmark/page/bookmarks.json.php",
            },
            "columns": [
                {"data": "name"},
                {"data": "timeInSeconds"},
                {"data": "videos_id"},
                {"data": "title"},
                {"data": null, "orderable": false, "defaultContent": "<div class='avideo-table-actions'><button class='btn btn-xs btn-default editPlan' title='Edit'><i class='fa fa-edit'></i></button><button class='btn btn-xs btn-danger deletePlan' title='Delete'><i class='fa fa-trash'></i></button></div>"}
            ],
            select: true,
            //"order": [[5, "desc"]]
        });
        
        
        $('#bookmarkTable tbody').on('click', 'button.deletePlan', async function () {
            var data = bookmarkTable.row($(this).parents('tr')).data();
            if (!await avideoConfirm('You will not be able to recover this action!')) {
                return;
            }
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL+'plugin/Bookmark/page/bookmarkDelete.json.php',
                data: {'id': data.id},
                type: 'post',
                success: function (response) {
                    if (response.error) {
                        avideoAlertError(response.msg || __('Item could not be deleted!'));
                        return;
                    }
                    avideoToastSuccess(__('Item deleted!'));
                    bookmarkTable.ajax.reload(null, false);
                    if (String(data.id) === $('#inputId').val()) {
                        clearBookmarkForm();
                    }
                },
                error: function () { avideoToastError(__('Request failed. Please check your connection.')); },
                complete: function () { modal.hidePleaseWait(); }
            });
        });

        $('#bookmarkTable tbody').on('click', 'button.editPlan', function () {
            var data = bookmarkTable.row($(this).parents('tr')).data();
            clearBookmarkForm();
            $('#inputId').val(data.id);
            $('#inputBookmark').val(data.name);
            $('#videos_id').val(data.videos_id);
            $('#videoAutocompletevideos_id').val(data.title);
            $('#inputTime').val(data.timeInSeconds);
            $('#inputBookmark').trigger('focus');
        });

    });
</script>