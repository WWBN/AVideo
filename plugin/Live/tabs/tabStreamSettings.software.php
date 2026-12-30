<?php
$signalRoot = $global['webSiteRootURL'];
$signalKey = is_string($keyForStreamSettingTab ?? null) ? $keyForStreamSettingTab : '';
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
    data-stats-url="<?php echo htmlspecialchars($signalRoot . 'plugin/Live/stats.json.php?Menu', ENT_QUOTES, 'UTF-8'); ?>">
    <span class="liveSignalStatus sr-only visually-hidden" role="status" aria-live="polite" aria-atomic="true"><?php echo htmlspecialchars(__('Waiting for signal'), ENT_QUOTES, 'UTF-8'); ?></span>
    <ol>
        <li><i class="fas fa-copy" aria-hidden="true"></i> <?php echo htmlspecialchars(__('Copy the server and key'), ENT_QUOTES, 'UTF-8'); ?></li>
        <li class="liveSignalWaiting active" aria-current="step"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> <span><?php echo htmlspecialchars(__('Waiting for signal'), ENT_QUOTES, 'UTF-8'); ?></span></li>
        <li class="liveSignalDetected"><i class="fas fa-check-circle" aria-hidden="true"></i> <span><?php echo htmlspecialchars(__('Signal detected'), ENT_QUOTES, 'UTF-8'); ?></span>
            <a class="liveSignalWatch" hidden><?php echo htmlspecialchars(__('Watch your live'), ENT_QUOTES, 'UTF-8'); ?></a>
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

        <div class="form-group" id="ServerURL">
            <label for="server"><i class="fa fa-server"></i> <?php echo __("Server URL"); ?>:</label>
            <?php
            getInputCopyToClipboard('server', Live::getRTMPLinkWithOutKey(User::getId()));
            ?>
        </div>
        <div class="form-group" id="ServerName">
            <label for="streamkey"><i class="fa fa-key"></i> <?php echo __("Stream name/key"); ?>: </label>
            <div class="input-group">
                <span class="input-group-btn">
                    <a class="btn btn-warning" href="<?php echo $global['webSiteRootURL']; ?>plugin/Live/?resetKey=1" data-toggle="tooltip" title="<?php echo __("This also reset the Chat and views counter"); ?>"><i class="fa fa-refresh"></i> <?php echo __("Reset Key"); ?></a>
                </span>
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
