<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

// SECURITY REVIEW (2026-08-21): see videoViewsInfo.json.php - hash branch intentionally skips
// Video::canEdit(), it is the no-login "Share link" capability URL. DO NOT FIX here.
// The hash must be signed for this link and this video (isVideoViewsInfoShareHashValid()).
if (array_key_exists('hash', $_REQUEST) && $_REQUEST['hash'] !== '') {
    $obj = is_string($_REQUEST['hash']) ? json_decode(decryptString($_REQUEST['hash'])) : null;
    if (!isVideoViewsInfoShareHashValid($obj)) {
        forbiddenPage("You cannot see this info");
    }
    $_videos_id = $obj->videos_id;
} else {
    $_videos_id = intval(@$_REQUEST['videos_id']);
    if (!Video::canEdit($_videos_id)) {
        forbiddenPage("You cannot see this info");
    }
}
if (empty($_videos_id)) {
    forbiddenPage("Videos ID is required");
}
$v = new Video('', '', $_videos_id);
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
// SECURITY REVIEW (2026-08-21): this {videos_id, signature} blob was reported as reusable
// as an encoder video_id_hash (full owner login). NOT reproducible - Video::getVideoIdFromHash()
// requires a timeout+ownerFingerprint that this blob doesn't carry, so it decrypts fine here
// but is rejected wherever video_id_hash is used for auth (useVideoHashOrLogin(), canEncoderEdit()).
// Do not "fix" by adding those fields here - that would just make this link an auth credential.
// The signature only proves that this site issued this link for this video's statistics.
$obj = new stdClass();
$obj->videos_id = $_videos_id;
$obj->signature = getVideoViewsInfoShareSignature($_videos_id);
$hash = encryptString($obj);
// Use the share hash built above, never the request value: decryptString() ignores characters outside
// the base64 alphabet, so a request hash with extra characters still opens this page.
// It is deterministic, so for a share link it is the same value the link carries.
$_viewsInfoParams = array('videos_id' => $_videos_id, 'hash' => empty($_REQUEST['hash']) ? '' : $hash);
$_viewsInfoTitle = htmlspecialchars((string) $v->getTitle(), ENT_QUOTES, 'UTF-8', false);
$_viewsInfoHasLocation = AVideoPlugin::isEnabledByName('User_Location');
$_viewsInfoTexts = array(
    'views' => __('Views'), 'seconds' => __('Watch time'), 'minutes' => __('Watch time (minutes)'), 'guest' => __('Guest'), 'unknown' => __('Unknown'),
    'watched' => array(__('Did not start'), '1-25%', '26-50%', '51-75%', '76-100%'), 'failed' => __('Request failed. Please check your connection.'),
    'invalidDates' => __('The start date must be on or before the end date.'), 'empty' => __('No activity in this period. Try a longer date range.'),
);
$_viewsInfoCards = array(
    'views' => array('fas fa-eye', __('Views')),
    'viewers' => array('fas fa-users', __('Viewers')),
    'seconds' => array('fas fa-clock', __('Watch time')),
    'average' => array('fas fa-stopwatch', __('Average per view')),
    'usersPercent' => array('fas fa-user-check', __('Views by logged in users')),
);
$_viewsInfoCharts = array(
    'apps' => __('Devices'),
    'viewers' => __('Who watched the most (minutes)'),
    'hours' => __('Hour of the day'),
);
$_page = new Page(array('Videos Views Info'));
$_page->loadBasicCSSAndJS(
    array('node_modules/chart.js/dist/chart.umd.js', 'view/js/reportDashboard.js', 'view/js/videoViewsInfo.js'),
    array('view/css/reportDashboard.css')
);
?>
<div class="container-fluid report-tabs" id="videoViewsInfo">
    <div class="report-page-heading">
        <div>
            <h1><i class="fas fa-chart-line" aria-hidden="true"></i> <?php echo __('Views Info'); ?></h1>
            <p><a href="<?php echo Video::getLinkToVideo($_videos_id); ?>" target="_blank"><?php echo $_viewsInfoTitle; ?></a></p>
        </div>
        <div class="report-actions">
            <button type="button" class="btn btn-default" onclick="copyToClipboard(webSiteRootURL + 'view/videoViewsInfo.php?hash=<?php echo $hash; ?>');"><i class="fas fa-copy" aria-hidden="true"></i> <?php echo __('Share link'); ?></button>
            <button type="button" class="btn btn-primary" id="videoViewsInfoCSV"><i class="fas fa-file-csv" aria-hidden="true"></i> <?php echo __('CSV File'); ?></button>
        </div>
    </div>

    <!-- the table reads this form too: avideoEditor looks for #{name}Filters -->
    <form class="panel panel-default" id="VideoViewsInfoFilters">
        <input type="hidden" name="utcOffset" value="0">
        <div class="panel-body report-filter-grid">
            <div class="form-group">
                <label for="viewsInfoPeriod"><?php echo __('Period'); ?></label>
                <select id="viewsInfoPeriod" class="form-control">
                    <option value="0"><?php echo __('All time'); ?></option>
                    <option value="7"><?php echo __('Last 7 Days'); ?></option>
                    <option value="30"><?php echo __('Last 30 Days'); ?></option>
                    <option value="90"><?php echo __('Last 90 Days'); ?></option>
                    <option value="365"><?php echo __('Last 12 Months'); ?></option>
                    <option value="custom"><?php echo __('Custom dates'); ?></option>
                </select>
            </div>
            <div class="form-group">
                <label for="viewsInfoFrom"><?php echo __('From'); ?></label>
                <input type="date" id="viewsInfoFrom" name="dateFrom" class="form-control">
            </div>
            <div class="form-group">
                <label for="viewsInfoTo"><?php echo __('To'); ?></label>
                <input type="date" id="viewsInfoTo" name="dateTo" class="form-control">
            </div>
            <div class="form-group">
                <label for="viewsInfoViewer"><?php echo __('Viewers'); ?></label>
                <select id="viewsInfoViewer" name="viewer" class="form-control">
                    <option value=""><?php echo __('All'); ?></option>
                    <option value="<?php echo VideoStatistic::VIEWER_USERS; ?>"><?php echo __('Logged in users'); ?></option>
                    <option value="<?php echo VideoStatistic::VIEWER_GUESTS; ?>"><?php echo __('Guests'); ?></option>
                </select>
            </div>
            <div class="form-group">
                <label for="viewsInfoApp"><?php echo __('Device'); ?></label>
                <select id="viewsInfoApp" name="app" class="form-control">
                    <option value=""><?php echo __('All'); ?></option>
                    <?php
                    foreach (VideoStatistic::getViewsApps($_videos_id) as $_app) {
                        // app comes from the User-Agent of the viewer
                        $_appName = (string) $_app['app'];
                        echo '<option value="' . htmlspecialchars($_appName === '' ? VideoStatistic::APP_UNKNOWN : $_appName, ENT_QUOTES, 'UTF-8') . '">'
                            . htmlspecialchars($_appName === '' ? __('Unknown') : $_appName, ENT_QUOTES, 'UTF-8') . ' (' . intval($_app['views']) . ')</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="report-actions">
                <button type="reset" class="btn btn-default"><i class="fas fa-times" aria-hidden="true"></i> <?php echo __('Reset'); ?></button>
            </div>
        </div>
    </form>

    <div class="report-summary" aria-live="polite">
        <?php foreach ($_viewsInfoCards as $_key => $_card) { ?>
            <div class="panel panel-default report-summary-item panel-reveal">
                <i class="<?php echo $_card[0]; ?> report-metric-icon" aria-hidden="true"></i>
                <span><?php echo $_card[1]; ?></span>
                <strong data-total="<?php echo $_key; ?>">&ndash;</strong>
            </div>
        <?php } ?>
    </div>

    <div class="row">
        <div class="col-md-8">
            <div class="panel panel-default">
                <div class="panel-heading report-page-heading">
                    <h2><?php echo __('Views over time'); ?></h2>
                    <div class="btn-group btn-group-sm" id="viewsInfoMetric">
                        <button type="button" class="btn btn-default active" data-metric="views" aria-pressed="true"><?php echo __('Views'); ?></button>
                        <button type="button" class="btn btn-default" data-metric="seconds" aria-pressed="false"><?php echo __('Watch time'); ?></button>
                    </div>
                </div>
                <div class="panel-body">
                    <div class="report-chart-body"><canvas id="viewsInfoChartDaily" role="img" aria-label="<?php echo __('Views over time'); ?>"></canvas></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="panel panel-default">
                <div class="panel-heading"><h2><?php echo __('How much was watched'); ?></h2></div>
                <div class="panel-body">
                    <div class="report-chart-body"><canvas id="viewsInfoChartWatched" role="img" aria-label="<?php echo __('How much was watched'); ?>"></canvas></div>
                </div>
            </div>
        </div>
    </div>
    <div class="row">
        <?php foreach ($_viewsInfoCharts as $_key => $_label) { ?>
            <div class="col-md-4">
                <div class="panel panel-default">
                    <div class="panel-heading"><h2><?php echo $_label; ?></h2></div>
                    <div class="panel-body">
                        <div class="report-chart-body"><canvas id="viewsInfoChart<?php echo ucfirst($_key); ?>" role="img" aria-label="<?php echo $_label; ?>"></canvas></div>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading"><h2><?php echo __('Each view'); ?></h2></div>
        <div class="panel-body">
            <?php
            AVideoEditor::printEditor(array(
                'name' => 'VideoViewsInfo',
                'url' => 'view/',
                'endpoints' => array('list' => 'videoViewsInfo.json.php'),
                'data' => $_viewsInfoParams,
                'serverSide' => true,
                'canDelete' => false,
                'order' => array(array(1, 'desc')),
                'columns' => array(
                    'users_id' => array('title' => __('User'), 'photo' => 'photo'),
                    'when' => array('title' => __('When'), 'className' => 'text-nowrap'),
                    'seconds_watching_video' => __('Watch time'),
                    // without User_Location the address is all there is to know about the place
                    $_viewsInfoHasLocation ? 'location_name' : 'ip' => array('title' => $_viewsInfoHasLocation ? __('Location') : __('IP'), 'orderable' => !$_viewsInfoHasLocation),
                    'app' => __('Device'),
                ),
            ));
            ?>
        </div>
    </div>
</div>
<script type="text/javascript">
    videoViewsInfo(<?php echo json_encode(array('params' => $_viewsInfoParams, 'duration' => intval($v->getDuration_in_seconds()), 'texts' => $_viewsInfoTexts), AVideoEditor::JSON_FLAGS); ?>);
</script>
<?php
$_page->print();
?>
