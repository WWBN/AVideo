<?php
$donationWallet = AVideoPlugin::loadPluginIfEnabled('YPTWallet');
$donationSettings = AVideoPlugin::getDataObject('CustomizeUser');
if (!empty($video['users_id']) && CustomizeUser::canUseDonationLink($video['users_id'])) {
    $u = new User($video['users_id']);
    $donationLink = $u->getDonationLink();
    if (!empty($donationLink)) {
?>
        <a class="btn btn-success no-outline" href="<?php echo htmlspecialchars($donationLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" data-toggle="tooltip" data-placement="bottom" title="<?php echo xss_esc(__($donationSettings->donationButtonLabel)); ?>">
            <i class="fas fa-donate faa-tada animated"></i> <small class="hidden-sm hidden-xs"><?php echo xss_esc(__($donationSettings->donationButtonLabel)); ?> <i class="fas fa-external-link-alt"></i></small>
        </a>
    <?php
    }
}
if ($donationSettings->allowWalletDirectTransferDonation && !empty($video['users_id']) && $donationWallet) {
    if (!User::isLogged()) {
    ?>
        <a class="btn btn-warning no-outline" href="<?php echo $global['webSiteRootURL']; ?>user" data-toggle="tooltip" data-placement="bottom" title="<?php echo __("Please login to donate"); ?>">
            <i class="fas fa-donate faa-tada animated"></i> <small class="hidden-sm hidden-xs"><?php echo __("Please login to donate"); ?></small>
        </a>
    <?php
    } else {
        require_once __DIR__ . '/Objects/WalletDonation.php';
        $u = new User($video['users_id']);
        $uid = uniqid('gift');
        $live = isLive();
        $history = (int) ($_REQUEST['live_transmitions_history_id'] ?? 0);
        if (!empty($live['key'])) {
            $lt = LiveTransmitionHistory::getLatest($live['key'], $live['live_servers_id']);
            $history = (int) ($lt['id'] ?? 0);
        }
        $settings = AVideoPlugin::getObjectData('YPTWallet');
        $virtual = !empty($settings->virtual_currency_enable);
        $currency = $virtual ? $settings->virtual_currency : $settings->currency;
        $symbol = $virtual ? $settings->virtual_currency_symbol : $settings->currency_symbol;
        $limit = WalletDonation::messageLimit();
        $presets = [];
        if (!empty($donationSettings->UsersCanCustomizeWalletDirectTransferDonation)) {
            foreach (User::getDonationButtons($video['users_id']) ?: [] as $button) {
                if (isset($button->index) && is_scalar($button->index) && ctype_digit((string) $button->index) && WalletDonation::amount($button->value ?? null)) {
                    $presets[] = $button;
                }
            }
        }
        if (!$presets) {
            foreach ([2, 5, 10, 25] as $amount) {
                $presets[] = (object) ['value' => $amount];
            }
        }
        $caption = __($donationSettings->donationWalletButtonLabel);
        $donationConfig = [
            'url' => $global['webSiteRootURL'] . 'plugin/CustomizeUser/donate.json.php',
            'users_id' => (int) $video['users_id'], 'videos_id' => !empty($live['key']) ? 0 : (int) ($video['id'] ?? 0),
            'preview' => (int) User::getId() === (int) $video['users_id'] ? __('Preview only. You can only donate to other channels.') : '',
            'history' => $history, 'symbol' => $symbol, 'currency' => $currency,
            'precision' => (int) ($virtual ? $settings->virtual_currency_decimalPrecision : $settings->decimalPrecision),
            'limit' => $limit, 'message' => (string) ($donationSettings->defaultDonationMessage ?? ''),
            'unavailable' => __('Could not load your wallet. Close this window and try again.'),
            'insufficient' => __('Insufficient wallet balance'),
            'uncertain' => __('Payment status unknown. Check your wallet history before donating again.'),
            'expired' => __('Please reopen the donation window to refresh your session.'),
            'invalid' => __('Check the donation amount and message.'),
            'alreadySent' => __('This donation has already been processed.'),
        ];
        if (empty($GLOBALS['walletDonationAssetsLoaded'])) {
            $GLOBALS['walletDonationAssetsLoaded'] = true;
    ?>
            <link rel="stylesheet" href="<?php echo getURL('plugin/CustomizeUser/walletDonation.css'); ?>">
            <script src="<?php echo getURL('plugin/CustomizeUser/walletDonation.js'); ?>"></script>
        <?php } ?>
        <button type="button" class="btn btn-primary no-outline donationButton" data-gift-open="<?php echo $uid; ?>"
            title="<?php echo xss_esc($caption); ?>" aria-label="<?php echo xss_esc($caption); ?>" aria-haspopup="dialog" aria-controls="donationModal<?php echo $uid; ?>">
            <i class="fas fa-heart" aria-hidden="true"></i> <small class="hidden-sm hidden-xs"><?php echo xss_esc($caption); ?></small>
        </button>
        <div class="modal fade wallet-donation" id="donationModal<?php echo $uid; ?>"
             role="dialog" aria-modal="true" aria-labelledby="wdTitle<?php echo $uid; ?>" tabindex="-1"
             data-gift="<?php echo htmlspecialchars(json_encode($donationConfig, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <header class="wd-hero">
                        <button type="button" class="wd-close" data-dismiss="modal" aria-label="<?php echo xss_esc(__('Close')); ?>"><i class="fas fa-times"></i></button>
                        <span class="wd-avatar">
                            <img src="<?php echo xss_esc($u->getPhotoDB()); ?>" width="52" height="52" alt="">
                            <i class="fas fa-heart bg-primary" aria-hidden="true"></i>
                        </span>
                        <div class="wd-identity">
                            <span id="wdTitle<?php echo $uid; ?>"><?php echo xss_esc($caption); ?></span>
                            <strong><?php echo xss_esc($u->getNameIdentificationBd()); ?></strong>
                        </div>
                    </header>
                    <form class="wd-form" id="donationForm<?php echo $uid; ?>" autocomplete="off">
                        <div class="wd-section">
                            <div class="wd-line">
                                <label for="donationValue<?php echo $uid; ?>"><?php echo __('Amount'); ?></label>
                                <span class="wd-wallet"><i class="fas fa-wallet"></i> <?php echo __('Balance'); ?> <strong class="wd-balance">…</strong></span>
                            </div>
                            <div class="wd-field">
                                <span><?php echo xss_esc($symbol); ?></span>
                                <input type="number" lang="en" id="donationValue<?php echo $uid; ?>" name="value" inputmode="decimal" required
                                    min="<?php echo YPTWallet::getStep(); ?>" step="<?php echo YPTWallet::getStep(); ?>" placeholder="<?php echo number_format(0, $donationConfig['precision']); ?>">
                                <small><?php echo xss_esc($currency); ?></small>
                            </div>
                            <div class="wd-presets">
                                <?php foreach ($presets as $preset) { ?>
                                    <button type="button" class="wd-preset" aria-pressed="false"
                                        data-amount="<?php echo (float) $preset->value; ?>" data-index="<?php echo htmlspecialchars((string) ($preset->index ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php if (!empty($preset->label)) { ?><small><?php echo xss_esc($preset->label); ?></small><?php } ?>
                                        <?php echo xss_esc($symbol . (float) $preset->value); ?>
                                    </button>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="wd-section">
                            <div class="wd-line">
                                <label for="chatInputDonation<?php echo $uid; ?>"><?php echo __('Message'); ?> <small><?php echo __('Optional'); ?></small></label>
                                <small class="wd-count"></small>
                            </div>
                            <div class="wd-editor" id="wdEditor<?php echo $uid; ?>">
                                <textarea rows="2" name="message" id="chatInputDonation<?php echo $uid; ?>"
                                    placeholder="<?php echo xss_esc(__('Write a message')); ?>"></textarea>
                            </div>
                            <div class="wd-info"><i class="fas fa-eye"></i> <?php echo __('Your name, amount and message may appear in public chat and replay.'); ?></div>
                        </div>
                        <?php if (empty($donationSettings->disableCaptchaOnWalletDirectTransferDonation)) { ?>
                            <div class="wd-section wd-captcha">
                                <label for="<?php echo $uid; ?>Text"><?php echo __('Verification code'); ?></label>
                                <?php echo User::getCaptchaForm($uid)['content']; ?>
                            </div>
                        <?php } ?>
                        <div class="wd-problem text-danger" role="alert" hidden></div>
                        <button type="submit" class="btn btn-primary wd-send" disabled>
                            <i class="fas fa-heart"></i> <?php echo __('Confirm donation'); ?> <span></span>
                        </button>
                    </form>
                    <div class="wd-receipt" role="status" hidden>
                        <div class="wd-check"><i class="fas fa-check"></i></div>
                        <h3><?php echo __('Donation sent!'); ?></h3>
                        <strong class="wd-paid"></strong>
                        <p><?php echo __('Thank you for your support!'); ?></p>
                        <div class="wd-wallet"><i class="fas fa-wallet"></i> <?php echo __('Balance'); ?> <strong class="wd-balance"></strong></div>
                        <button class="btn btn-primary wd-done" data-dismiss="modal" type="button"><?php echo __('Done'); ?></button>
                    </div>
                </div>
            </div>
        </div>
<?php
    }
}
