<?php
// Nano pays a wallet top-up only: on plan, pay-per-view and live pages, fund the wallet first,
// then buy with the balance.
if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/plugin/YPTWallet/view/addFunds.php') === false) {
    return;
}
if (empty(YPTWalletNano::settings()['account'])) {
    return;
}
try {
    // Credits a payment whose checkout page was closed before it arrived.
    YPTWalletNano::reconcileUser(User::getId());
} catch (\Throwable $th) {
    _error_log('YPTWalletNano: reconcile failed: ' . $th->getMessage(), AVideoLog::$WARNING);
}
$nanoUid = uniqid();
?>
<button type="button" class="btn btn-primary" id="YPTWalletNanoButton<?php echo $nanoUid; ?>"><i class="fas fa-bolt" aria-hidden="true"></i> <?php echo __('Pay With Nano (XNO)'); ?></button>
<div class="alert alert-danger hidden" id="YPTWalletNanoError<?php echo $nanoUid; ?>" role="alert"></div>
<script>
    $(document).ready(function () {
        var button = $('#YPTWalletNanoButton<?php echo $nanoUid; ?>');
        var errorBox = $('#YPTWalletNanoError<?php echo $nanoUid; ?>');
        button.click(function (evt) {
            evt.preventDefault();
            button.prop('disabled', true);
            errorBox.addClass('hidden').text('');
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'plugin/YPTWallet/plugins/YPTWalletNano/requestPayment.json.php',
                data: {
                    "value": $('#value').val(),
                    "globalToken": <?php echo json_encode(getToken()); ?>
                },
                type: 'post',
                dataType: 'json',
                timeout: 60000,
                success: function (response) {
                    if (!response.error && response.checkoutURL) {
                        window.top.location.href = response.checkoutURL;
                        return;
                    }
                    modal.hidePleaseWait();
                    button.prop('disabled', false);
                    errorBox.removeClass('hidden').text(response.msg || <?php echo json_encode(__('Nano payments are not available right now. Please try again.')); ?>);
                },
                error: function () {
                    modal.hidePleaseWait();
                    button.prop('disabled', false);
                    errorBox.removeClass('hidden').text(<?php echo json_encode(__('Could not start the Nano payment. Please try again.')); ?>);
                }
            });
            return false;
        });
    });
</script>
