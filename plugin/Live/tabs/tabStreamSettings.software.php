<?php
$signalRoot = $global['webSiteRootURL'];
$signalKey = is_string($keyForStreamSettingTab ?? null) ? $keyForStreamSettingTab : '';
$signalBaseKey = $signalKey !== '' ? Live::cleanUpKey($signalKey) : '';
$signalIndex = '';
if ($signalBaseKey !== '' && str_starts_with($signalKey, $signalBaseKey . '-')) {
    $suffix = substr($signalKey, strlen($signalBaseKey) + 1);
    if (preg_match('/\A[0-9]{1,10}\z/', $suffix)) {
        $signalIndex = $suffix;
    }
}
$signalWatchURL = !empty($channelName) ? $signalRoot . 'live/' . (int) ($islive['live_servers_id'] ?? 0) . '/' . rawurlencode($channelName) : '';
if (empty($GLOBALS['liveSignalPanelAssets'])) {
    $GLOBALS['liveSignalPanelAssets'] = true;
?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($signalRoot . 'plugin/Live/view/signalPanel.css', ENT_QUOTES, 'UTF-8'); ?>">
    <script defer src="<?php echo htmlspecialchars($signalRoot . 'plugin/Live/view/signalPanel.js', ENT_QUOTES, 'UTF-8'); ?>"></script>
<?php
}
?>
<div class="liveSignalPanel well well-sm" data-state="waiting"
    data-users-id="<?php echo (int) User::getId(); ?>"
    data-key="<?php echo htmlspecialchars($signalKey, ENT_QUOTES, 'UTF-8'); ?>"
    data-watch-url="<?php echo htmlspecialchars($signalWatchURL, ENT_QUOTES, 'UTF-8'); ?>"
    data-signal-index="<?php echo htmlspecialchars($signalIndex, ENT_QUOTES, 'UTF-8'); ?>"
    data-info-url="<?php echo htmlspecialchars($signalRoot . 'plugin/Live/signalInfo.json.php', ENT_QUOTES, 'UTF-8'); ?>"
    data-stats-url="<?php echo htmlspecialchars($signalRoot . 'plugin/Live/stats.json.php?Menu', ENT_QUOTES, 'UTF-8'); ?>">
    <span class="liveSignalStatus sr-only visually-hidden" role="status" aria-live="polite" aria-atomic="true"><?php echo htmlspecialchars(__('Waiting for signal'), ENT_QUOTES, 'UTF-8'); ?></span>
    <ol>
        <li><i class="fas fa-copy" aria-hidden="true"></i> <?php echo htmlspecialchars(__('Copy the server and key'), ENT_QUOTES, 'UTF-8'); ?></li>
        <li class="liveSignalWaiting active" aria-current="step"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> <span><?php echo htmlspecialchars(__('Waiting for signal'), ENT_QUOTES, 'UTF-8'); ?></span></li>
        <li class="liveSignalDetected"><i class="fas fa-check-circle" aria-hidden="true"></i> <span><?php echo htmlspecialchars(__('Signal detected'), ENT_QUOTES, 'UTF-8'); ?></span>
            <a class="liveSignalWatch" hidden><?php echo htmlspecialchars(__('Watch your live'), ENT_QUOTES, 'UTF-8'); ?></a>
            <div class="liveSignalDetails" hidden role="status" aria-live="polite" aria-atomic="true">
                <span class="liveSignalResolution" hidden data-label="<?php echo htmlspecialchars(__('Resolution'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                <span class="liveSignalFps" hidden data-label="<?php echo htmlspecialchars(__('Frame rate'), ENT_QUOTES, 'UTF-8'); ?>" data-unit="<?php echo htmlspecialchars(__('FPS'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                <span class="liveSignalBitrate" hidden data-label="<?php echo htmlspecialchars(__('Bitrate'), ENT_QUOTES, 'UTF-8'); ?>" data-unit="<?php echo htmlspecialchars(__('Kbps'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                <div class="liveSignalWarning alert-warning" hidden data-message="<?php echo htmlspecialchars(__('Bitrate is far below the recommended settings'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span></span></div>
            </div>
        </li>
    </ol>
</div>
<div class="panel panel-default <?php echo getCSSAnimationClassAndStyle('animate__fadeInLeft', 'live'); ?>" id="RTMPSettings">
    <div class="panel-heading clearfix">
        <i class="fas fa-hdd"></i> <?php echo __("RTMP Settings"); ?> (<?php echo $channelName; ?>)
        <div class="pull-right">
            <?php
            echo getTourHelpButton('plugin/Live/tabs/help.json', 'btn btn-default btn-xs', 'Live Configuration Help');
            ?>
        </div>
    </div>
    <div class="panel-body" style="overflow: hidden;">

        <div class="form-group clearfix" id="ServerURL" style="padding-bottom: 15px; margin-bottom: 20px; border-bottom: 1px solid currentColor; border-bottom-color: color-mix(in srgb, currentColor 25%, transparent);">
            <label for="server"><i class="fa fa-server"></i> <?php echo __("Server URL"); ?>:</label>
            <?php
            getInputCopyToClipboard('server', Live::getRTMPLinkWithOutKey(User::getId()));
            ?>
        </div>
        <div class="form-group clearfix" id="ServerName" style="padding-bottom: 15px; margin-bottom: 20px; border-bottom: 1px solid currentColor; border-bottom-color: color-mix(in srgb, currentColor 25%, transparent);">
            <label for="streamkey" class="text-warning"><i class="fa fa-key"></i> <i class="fa fa-lock" aria-hidden="true"></i> <?php echo __("Stream name/key"); ?>: </label>
            <div class="input-group">
                <span class="input-group-btn">
                    <a class="btn btn-warning liveResetKeyLink" href="<?php echo htmlspecialchars($global['webSiteRootURL'], ENT_QUOTES, 'UTF-8'); ?>plugin/Live/?resetKey=1" data-toggle="tooltip" title="<?php echo htmlspecialchars(__('This also reset the Chat and views counter'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-refresh"></i> <?php echo htmlspecialchars(__('Reset Key'), ENT_QUOTES, 'UTF-8'); ?></a>
                </span>
                <script>
                    (function () {
                        if (window.liveResetKeyBound) {
                            return;
                        }
                        window.liveResetKeyBound = true;
                        var reminder = 'liveResetKeyReminder';
                        var message = [
                            <?php echo json_encode(__('Reset your stream key?'), JSON_HEX_TAG); ?>,
                            <?php echo json_encode(__('Your old stream key will stop working immediately.'), JSON_HEX_TAG); ?>,
                            <?php echo json_encode(__('Update every encoder, including OBS, with the new key.'), JSON_HEX_TAG); ?>,
                            <?php echo json_encode(__('This will also reset the chat and view counters.'), JSON_HEX_TAG); ?>
                        ].join('\n');
                        var confirming = false;

                        $(document).on('keydown keyup', '.liveResetKeyLink', function (event) {
                            if (event.key !== ' ' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ||
                                typeof avideoConfirm !== 'function') {
                                return;
                            }
                            event.preventDefault();
                            if (event.type === 'keyup') {
                                this.click();
                            }
                        });

                        $(document).on('click', '.liveResetKeyLink', async function (event) {
                            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0 ||
                                typeof avideoConfirm !== 'function') {
                                return;
                            }
                            event.preventDefault();
                            if (confirming) {
                                return;
                            }
                            confirming = true;
                            try {
                                if (!(await avideoConfirm(message))) {
                                    return;
                                }
                                try {
                                    sessionStorage.setItem(reminder, '1');
                                } catch (error) {
                                    // Storage may be blocked. The confirmed reset can still proceed.
                                }
                                window.location.href = this.href;
                            } finally {
                                confirming = false;
                            }
                        });

                        $(function () {
                            try {
                                if (sessionStorage.getItem(reminder) !== '1') {
                                    return;
                                }
                                sessionStorage.removeItem(reminder);
                            } catch (error) {
                                return;
                            }
                            if (typeof avideoToastSuccess === 'function') {
                                avideoToastSuccess(<?php echo json_encode(__('Stream key reset. Copy your new key and update your encoder.'), JSON_HEX_TAG); ?>);
                            }
                        });
                    })();
                </script>
                <?php
                getInputCopyToClipboard('streamkey', $keyForStreamSettingTab);
                ?>
            </div>
        </div>
        <?php
        if (!empty($onliveApplicationsButtons)) {
        ?>
            <div class="panel panel-default">
                <div class="panel-heading">
                    <?php echo __('Active Livestreams'); ?>
                </div>
                <div class="panel-body myUsedKeys<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo implode('', $onliveApplicationsButtons); ?>
                </div>
            </div>
        <?php
        }
        ?>

        <div class="form-group <?php echo getCSSAnimationClassAndStyle('animate__fadeInLeft', 'live'); ?>" id="ServerURLName">
            <label for="serverAndStreamkey"><i class="fa fa-key"></i> <?php echo __("Server URL"); ?> + <?php echo __("Stream name/key"); ?>:</label>
            <?php
            getInputCopyToClipboard('serverAndStreamkey', Live::getRTMPLink(User::getId()));
            ?>
        </div>
    </div>
    <div class="panel-footer">
        <!-- Insert the recommended settings panel here -->
        <?php include __DIR__ . '/recommended_stream_settings.php'; ?>
    </div>
</div>
