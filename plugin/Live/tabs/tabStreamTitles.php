<?php
/**
 * "Individual Stream Titles" in the Live panel: one row per simultaneous stream of the user, so each
 * one can have its own title (LiveStreamTitle). Shown only when the site allows several lives per user.
 *
 * Expects from plugin/Live/tabs/tabStreamSettings.php: $objLive, $trasnmition, $users_id and
 * $keyForStreamSettingTab (the key of the next stream). Rows never carry the stream key.
 */
if (empty($objLive->allowMultipleLivesPerUser) || empty($trasnmition['key']) || !LiveStreamTitle::isTableInstalled()) {
    return;
}
$streamTitlesUsersId = !empty($users_id) ? intval($users_id) : User::getId();
$streamTitlesNextIndex = LiveStreamTitle::getCustomizableIndexFromKey($keyForStreamSettingTab);
$streamTitlesRows = LiveStreamTitle::getPanelStreams($streamTitlesUsersId, $trasnmition['key'], $streamTitlesNextIndex);
$streamTitlesDefault = html_entity_decode((string) $trasnmition['title'], ENT_QUOTES, 'UTF-8');
$streamTitlesListURL = addQueryStringParameter($global['webSiteRootURL'] . 'plugin/Live/streamTitles.json.php', 'users_id', $streamTitlesUsersId);
$streamTitlesListURL = addQueryStringParameter($streamTitlesListURL, 'next_index', $streamTitlesNextIndex);
$streamTitlesConfig = [
    'saveURL' => $global['webSiteRootURL'] . 'plugin/Live/saveStreamTitle.json.php',
    'listURL' => $streamTitlesListURL,
    'token' => getToken(),
    'usersId' => $streamTitlesUsersId,
    'defaultTitle' => $streamTitlesDefault,
    'maxLength' => LiveStreamTitle::MAX_TITLE_LENGTH,
    'streams' => $streamTitlesRows,
    'i18n' => [
        'live' => __('LIVE'),
        'offline' => __('Offline'),
        'next' => __('Next stream'),
        'main' => __('Main stream'),
        'edit' => __('Edit'),
        'save' => __('Save'),
        'cancel' => __('Cancel'),
        'useDefault' => __('Use default title'),
        'usingDefault' => __('Using the default title'),
        'customTitle' => __('Own title'),
        'mainHint' => __('Uses the default title above'),
        'nextHint' => __('The next stream you start'),
        'noDefaultTitle' => __('No default title: the channel name is shown'),
        'titleOf' => __('Title of'),
        'watch' => __('Watch'),
        'saveError' => __('Could not save the stream title. Please try again.'),
    ],
];
?>
<div class="panel panel-default liveStreamTitles" id="liveStreamTitles" data-config="<?php echo htmlspecialchars(json_encode($streamTitlesConfig), ENT_QUOTES, 'UTF-8'); ?>">
    <div class="panel-heading clearfix">
        <i class="fas fa-layer-group" aria-hidden="true"></i> <?php echo __('Individual Stream Titles'); ?>
        <span class="badge pull-right liveStreamTitles-count" aria-hidden="true"><?php echo count($streamTitlesRows); ?></span>
    </div>
    <div class="panel-body">
        <p class="help-block liveStreamTitles-help">
            <?php echo __('Each simultaneous stream can have its own title. Streams without one use the default title.'); ?>
        </p>
        <ul class="list-unstyled liveStreamTitles-list" aria-live="polite"></ul>
    </div>
</div>
