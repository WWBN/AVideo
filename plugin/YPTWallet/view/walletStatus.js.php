<?php
// Actions of the wallet requests, shared by history.php and pendingRequests.php
if (!class_exists('AVideoEditor')) {
    exit;
}
?>
<script type="text/javascript">
    (function () {
        var texts = <?php echo json_encode(array(
            'success' => __('Confirm this request? The balance of the user is updated now.'),
            'pending' => __('Set this request back to pending?'),
            'canceled' => __('Cancel this request?'),
        ), AVideoEditor::JSON_FLAGS); ?>;
        var manualTypes = <?php echo json_encode(array(YPTWallet::MANUAL_ADD, YPTWallet::MANUAL_WITHDRAW), AVideoEditor::JSON_FLAGS); ?>;
        var extension = {
            canActionRow: function (name, row) {
                return name !== row.status && manualTypes.indexOf(avideoEditor.plain(row.type)) >= 0;
            },
            onAction: async function (name, row, table) {
                if (!await avideoConfirm(avideoEditor.plain((row.user ? row.user + ', ' : '') + row.valueText + '. ' + texts[name]))) {
                    return;
                }
                avideoEditor.post('plugin/YPTWallet/view/changeLogStatus.json.php', {status: name, wallet_log_id: row.id}, function (response) {
                    $('.walletBalance').text(response.walletBalance);
                    table.ajax.reload(null, false);
                });
            }
        };
        avideoEditor.extend('walletPending', extension);
        avideoEditor.extend('walletHistory', extension);
    })();
</script>
