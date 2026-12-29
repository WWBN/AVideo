<?php
require_once '../../../../videos/configuration.php';
if (!User::isLogged()) {
    forbiddenPage('Login required');
}
if (empty(AVideoPlugin::loadPluginIfEnabled('YPTWallet'))) {
    forbiddenPage(__('Checkout not found'));
}
require_once $global['systemRootPath'] . 'plugin/YPTWallet/plugins/YPTWalletNano/YPTWalletNano.php';
$quote = YPTWalletNano::getQuote(intval($_GET['id'] ?? 0), User::getId());
if (empty($quote)) {
    forbiddenPage(__('Checkout not found'));
}
$minutes = intval(round((YPTWalletNano::shownUntil($quote) - $quote['created']) / 60));
$_page = new Page([__('Nano payment')]);
$_page->setExtraStyles(['plugin/YPTWallet/plugins/YPTWalletStripe/checkout.css']);
$_page->setExtraScripts(['view/js/jquery.qrcode.min.js']);
?>
<div class="container walletCheckout" id="nanoCheckout">
    <h1><i class="fas fa-bolt" aria-hidden="true"></i> <?php echo __('Pay with Nano (XNO)'); ?></h1>
    <p class="text-muted"><?php echo __('One-time payment. Nano has no network fee.'); ?></p>
    <div class="panel panel-default">
        <div class="panel-heading">
            <dl class="dl-horizontal" style="margin: 0;">
                <dt><?php echo __('Amount to add'); ?></dt>
                <dd><?php echo xss_esc(YPTWalletNano::creditLabel($quote['value'])); ?></dd>
                <?php if ($quote['margin'] > 0) { ?>
                    <dt><?php echo __('Nano margin'); ?></dt>
                    <dd><?php echo xss_esc(sprintf(__('%s%% added to the XNO amount below'), rtrim(rtrim(number_format($quote['margin'], 2, '.', ''), '0'), '.'))); ?></dd>
                <?php } ?>
            </dl>
        </div>
        <div class="panel-body">
            <div class="alert alert-info" id="nanoCheckoutStatus" role="status" aria-live="polite"></div>
            <div class="row" id="nanoCheckoutPay">
                <div class="col-sm-5 text-center">
                    <a href="<?php echo xss_esc($quote['uri']); ?>" aria-label="<?php echo __('Open in my Nano wallet'); ?>"><span id="nanoCheckoutQR"></span></a>
                    <p class="text-muted"><?php echo __('Scan with your Nano wallet'); ?></p>
                    <a class="btn btn-default btn-block" href="<?php echo xss_esc($quote['uri']); ?>"><?php echo __('Open in my Nano wallet'); ?></a>
                </div>
                <div class="col-sm-7">
                    <div class="form-group">
                        <label for="nanoCheckoutAmount"><?php echo __('Send exactly (XNO)'); ?></label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="nanoCheckoutAmount" value="<?php echo xss_esc($quote['xno']); ?>" readonly spellcheck="false">
                            <span class="input-group-btn"><button type="button" class="btn btn-default" data-nano-copy="#nanoCheckoutAmount"><i class="far fa-copy" aria-hidden="true"></i> <?php echo __('Copy'); ?></button></span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="nanoCheckoutAccount"><?php echo __('To this Nano account'); ?></label>
                        <div class="input-group">
                            <textarea class="form-control" id="nanoCheckoutAccount" rows="3" readonly spellcheck="false"><?php echo xss_esc($quote['account']); ?></textarea>
                            <span class="input-group-btn"><button type="button" class="btn btn-default" data-nano-copy="#nanoCheckoutAccount"><i class="far fa-copy" aria-hidden="true"></i> <?php echo __('Copy'); ?></button></span>
                        </div>
                    </div>
                    <p class="text-muted small"><?php echo __('The exact amount identifies your payment. A different amount cannot be matched automatically.'); ?></p>
                </div>
            </div>
            <a class="btn btn-primary hidden" id="nanoCheckoutDone" href="<?php echo $global['webSiteRootURL']; ?>plugin/YPTWallet/view/addFunds.php"><?php echo __('Continue'); ?></a>
        </div>
    </div>
</div>
<script>
$(function () {
    var texts = <?php echo json_encode([
        'waiting' => sprintf(__('Waiting for your payment. Send it within %d minutes of starting this top-up. This page updates by itself when it arrives, usually within seconds.'), $minutes),
        'expired' => sprintf(__('This quote expired after %d minutes. If you already sent exactly this amount, it will still be credited. Do not send it now: start a new top-up for a fresh rate.'), $minutes),
        'paid' => __('Payment received. Your wallet has been credited.'),
        'canceled' => __('This quote is closed. If you sent this amount after the quote expired, please contact the site administrator. Otherwise start a new top-up.'),
    ]); ?>;
    var id = <?php echo intval($quote['id']); ?>;
    var token = <?php echo json_encode(getToken()); ?>;
    var done = false;
    $('#nanoCheckoutQR').qrcode({width: 200, height: 200, text: <?php echo json_encode($quote['uri']); ?>});
    function render(status) {
        var box = $('#nanoCheckoutStatus');
        box.text(texts[status] || texts.waiting);
        box.toggleClass('alert-success', status === 'paid').toggleClass('alert-warning', status === 'expired' || status === 'canceled').toggleClass('alert-info', status === 'waiting');
        // Payment details are shown only while the quote can still be paid.
        $('#nanoCheckoutPay').toggleClass('hidden', status !== 'waiting');
        if (status === 'paid' || status === 'canceled') {
            done = true;
            // Only a credited top-up reports success on the wallet page.
            var link = $('#nanoCheckoutDone');
            link.attr('href', link.attr('href').split('?')[0] + '?status=' + (status === 'paid' ? 'success' : 'cancel'));
            link.removeClass('hidden');
        }
    }
    function check() {
        if (done) {
            return;
        }
        $.ajax({
            url: webSiteRootURL + 'plugin/YPTWallet/plugins/YPTWalletNano/status.json.php',
            type: 'post',
            dataType: 'json',
            data: {id: id, globalToken: token}
        }).done(function (response) {
            if (response && !response.error) {
                render(response.status);
            }
        }).always(function () {
            setTimeout(check, 5000);
        });
    }
    $('[data-nano-copy]').on('click', function (evt) {
        var value = $($(this).data('nano-copy')).val();
        if (value) { copyToClipboard(value, evt.pageY); }
    });
    render(<?php echo json_encode($quote['status'] === 'success' ? 'paid' : ($quote['status'] === 'canceled' ? 'canceled' : (time() > YPTWalletNano::shownUntil($quote) ? 'expired' : 'waiting'))); ?>);
    check();
});
</script>
<?php
$_page->print();
?>
