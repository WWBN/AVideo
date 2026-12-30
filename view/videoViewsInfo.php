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
$_page = new Page(array('Videos View info'));
$_page->loadBasicCSSAndJS();
//var_dump($total);exit;
?>
<div class="container-fluid">
    <br>
    <div class="panel panel-default">
        <div class="panel-heading clearfix" id="viewInfoTitle">
            <div class="videoImagesAndInfo">
                <?php
                echo Video::getVideosListItem($_videos_id);
                //echo Video::getVideoImagewithHoverAnimationFromVideosId($_videos_id);
                //echo $v->getTitle();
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
                ?>
            </div>
            <div class="btn-group" role="group" aria-label="video views info Buttons" id="buttonsGroup">
                <button type="button" class="btn btn-default" onclick="copyToClipboard(webSiteRootURL + 'view/videoViewsInfo.php?hash=<?php echo $hash; ?>');"><i class="fas fa-copy"></i> <?php echo __('Share link'); ?></button>
                <button onclick="getVideoViewsCSV();" class="btn btn-primary">
                    <i class="fas fa-file-csv"></i> <?php echo __('CSV File'); ?>
                </button>
            </div>
        </div>
        <div class="panel-body">
            <div class="form-inline">
                <div class="form-group">
                    <label for="month">Month:</label>
                    <select class="form-control" id="month">
                        <?php
                        $currMonth = date('m');
                        echo "<option value='0'>All</option>";
                        for ($i = 1; $i <= 12; $i++) {
                            echo "<option value='{$i}'>{$i}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="year">Year:</label>
                    <select class="form-control" id="year">
                        <?php
                        $currYear = date('Y');
                        echo "<option value='0'>All</option>";
                        for ($i = $currYear; $i > $currYear - 20; $i--) {
                            echo "<option value='{$i}'>{$i}</option>";
                        }
                        ?>
                    </select>
                </div>
                <button class="btn btn-default" onclick="$('#month').val(<?php echo $currMonth; ?>);$('#year').val(<?php echo $currYear; ?>);$('#year').trigger('change');"><?php echo __('Current Month'); ?></button>
                <button class="btn btn-default" onclick="$('#month').val(0);$('#year').val(0);$('#year').trigger('change');"><?php echo __('All'); ?></button>
            </div>
            <hr>
            <h3>
                <?php
                echo number_format_short($v->getViews_count());
                ?>
                Views and watched
                <?php
                echo seconds2human($v->getTotal_seconds_watching());
                ?>
            </h3>
            <table class="table table-hover" id="VideoViewsInfo">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>When</th>
                        <th>Time</th>
                        <th>Location</th>
                        <th>Device</th>
                    </tr>
                </thead>
                <tfoot>
                    <tr>
                        <th>User</th>
                        <th>When</th>
                        <th>Time</th>
                        <th>Location</th>
                        <th>Device</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<?php
// Use the share hash built above, never the request value: decryptString() ignores characters outside
// the base64 alphabet, so a request hash with extra characters still opens this page.
// Encode the query value so addGetParam() preserves the hash's trailing '=' when adding date filters.
$_viewsInfoHashJS = json_encode(empty($_REQUEST['hash']) ? '' : rawurlencode($hash), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<script type="text/javascript">
    function getVideoViewsAjaxURL() {
        var url = webSiteRootURL + "view/videoViewsInfo.json.php?videos_id=<?php echo $_videos_id; ?>&hash=" + <?php echo $_viewsInfoHashJS; ?>;
        url = addGetParam(url, 'created_year', $('#year').val());
        url = addGetParam(url, 'created_month', $('#month').val());
        return url;
    }

    function getVideoViewsCSV() {
        var url = webSiteRootURL + "view/videoViewsInfo.csv.php?videos_id=<?php echo $_videos_id; ?>&hash=" + <?php echo $_viewsInfoHashJS; ?>;
        url = addGetParam(url, 'created_year', $('#year').val());
        url = addGetParam(url, 'created_month', $('#month').val());
        document.location = url;
    }
    var VideoViewsInfo;
    $(document).ready(function() {
        VideoViewsInfo = $('#VideoViewsInfo').DataTable({
            "order": [
                [1, "desc"]
            ],
            serverSide: true,
            "ajax": getVideoViewsAjaxURL(),
            "columns": [{
                    data: 'users_id',
                    render: function(data, type, row) {
                        return row.users
                    }
                },
                {
                    data: 'when',
                    render: function(data, type, row) {
                        return row.when_human
                    }
                },
                {
                    data: 'seconds_watching_video',
                    render: function(data, type, row) {
                        return row.seconds_watching_video_human
                    }
                },
                {
                    orderable: false,
                    render: function(data, type, row) {
                        return row.location_name
                    }
                },
                {
                    // app is derived from the client User-Agent and is not sanitized on write, escape on render
                    data: 'app',
                    render: $.fn.dataTable.render.text()
                }
            ],
            select: true,
        });
        $('#year, #month').change(function() {
            VideoViewsInfo.ajax.url(getVideoViewsAjaxURL()).load();
        });
    });
</script>
<?php
$_page->print();
?>
