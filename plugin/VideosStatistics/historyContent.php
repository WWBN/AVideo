<style>
    #video-history .videoLink, 
    #video-history .thumbsImage {
        max-height: 150px;
    }
</style>
<div class="panel panel-default">
    <?php echo Page::getPanelHeader(__('Watch History'), 'fas fa-history',
        getTourHelpButton('plugin/VideosStatistics/history.help.json') .
        '<button type="button" id="delete-all" class="btn btn-danger"><i class="fas fa-trash" aria-hidden="true"></i> ' . __('Delete All') . '</button>', true); ?>
    <div class="panel-body">
        <table id="video-history" class="table table-striped" width="100%">
            <thead>
                <tr>
                    <th><?php echo __('Date'); ?></th>
                    <th><?php echo __('Video'); ?></th>
                    <th><?php echo __('Actions'); ?></th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>
<script src="<?php echo getURL('view/css/DataTables/datatables.min.js'); ?>" type="text/javascript"></script>
<script>
    $(function () {
        var historyTable = $('#video-history').DataTable({
            dom: window.avideoTableLayout || 'lfrtip',
            processing: true,
            serverSide: true,
            ajax: webSiteRootURL + 'plugin/VideosStatistics/history.json.php',
            columns: [
                {data: 'when'},
                {data: 'title', render: function (value, type, row) {
                    return type === 'display' ? row.listItem : value;
                }, defaultContent: ''},
                {data: null, orderable: false, defaultContent:
                    '<div class="avideo-table-actions"><button type="button" class="btn btn-xs btn-danger deleteHistory" title="<?php echo htmlspecialchars(__('Delete'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-trash" aria-hidden="true"></i></button></div>'}
            ],
            order: [[0, 'desc']],
            select: true
        });

        async function deleteHistory(id, message) {
            if (!await avideoConfirm(message)) {
                return;
            }
            avideoAjaxWithResponse('plugin/VideosStatistics/history.delete.json.php', {id: id}, true, function (response) {
                if (response && response.error === false) {
                    var info = historyTable.page.info();
                    historyTable.ajax.reload(null, id === 0 || info.end - info.start <= 1);
                }
            });
        }

        $('#video-history tbody').on('click', 'button.deleteHistory', function () {
            var row = historyTable.row($(this).closest('tr')).data();
            var id = Number(row && row.id);
            // Zero is reserved for the explicit Delete All action.
            if (Number.isSafeInteger(id) && id > 0) {
                deleteHistory(id, 'Delete history?');
            }
        });

        $('#delete-all').on('click', function () {
            deleteHistory(0, 'Delete all history?');
        });
    });
</script>
