<?php
global $global, $config;
if (!isset($global['systemRootPath']) || !User::isAdmin()) {
    exit;
}
$adServerLocation = AVideoPlugin::loadPluginIfEnabled('AD_Server_Location');
$locationPanel = '';
if (!empty($adServerLocation)) {
    ob_start();
    $adServerLocation->getCampaignPanel();
    $locationPanel = '<div class="row">' . ob_get_clean() . '</div>';
}
?>
<div class="form-group">
    <label for="vmapLink"><?php echo __('VMAP Link'); ?></label>
    <input type="text" id="vmapLink" class="form-control" readonly value="<?php echo $global['webSiteRootURL']; ?>plugin/AD_Server/VMAP.php">
</div>
<?php
AVideoEditor::printEditor(array(
    'name' => 'campaigns',
    'url' => 'plugin/AD_Server/view/',
    'endpoints' => array('list' => 'campaigns.json.php', 'save' => 'addCampaign.php', 'remove' => 'deleteCampaign.json.php'),
    'icon' => 'fas fa-bullhorn',
    'newTitle' => __('Create Campaign'),
    'rowTitle' => '{name}',
    'formHtml' => $locationPanel,
    'actions' => array(
        'videos' => array('fas fa-video', __('Campaign videos'), 'btn-success'),
        'chart' => array('fas fa-chart-area', __('Charts')),
        'csv' => array('fas fa-file-csv', __('Download the CSV report')),
        'link' => array('fas fa-link', __('VAST link of this campaign')),
    ),
    'fields' => array(
        'id' => array('name' => 'campId', 'type' => AVideoEditor::TYPE_HIDDEN, 'id' => 'campId'),
        'name' => array('label' => __('Name'), 'required' => true, 'decode' => true),
        'start_date' => array('label' => __('Starts on'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
        'end_date' => array('label' => __('End on'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
        'cpm_max_prints' => array('name' => 'maxPrints', 'label' => __('Max Prints'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'attributes' => array('min' => 0)),
        'reward_per_impression' => array('label' => __('Reward per Impression'), 'type' => AVideoEditor::TYPE_NUMBER, 'required' => true, 'value' => 0, 'attributes' => array('step' => '0.00001', 'min' => 0), 'help' => __('Paid to the video owner when an ad plays on his channel.')),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
    ),
    'columns' => array(
        'id' => '#',
        'name' => array('title' => __('Name'), 'type' => 'main'),
        'start_date' => __('Starts on'),
        'end_date' => __('End on'),
        'status' => __('Status'),
        'printsLeft' => __('Prints Left'),
    ),
));
?>
<div id="campaignVideosModal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="campaignVideosTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo __('Close'); ?>"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="campaignVideosTitle"></h4>
            </div>
            <div class="modal-body">
                <?php
                AVideoEditor::printEditor(array(
                    'name' => 'campaignVideos',
                    'url' => 'plugin/AD_Server/view/',
                    'endpoints' => array('list' => 'campaignsVideos.json.php', 'save' => 'addCampaignVideo.php', 'remove' => 'deleteCampaignVideo.json.php'),
                    'icon' => 'fas fa-video',
                    'newTitle' => __('Add Video'),
                    'rowTitle' => '{title}',
                    'actions' => array('link' => array('fas fa-link', __('VAST URL'))),
                    'fields' => array(
                        'id' => array('name' => 'inputVideoAd_id', 'type' => AVideoEditor::TYPE_HIDDEN, 'id' => 'inputVideoAd_id'),
                        'videos_id' => array('label' => __('Video'), 'type' => AVideoEditor::TYPE_VIDEO, 'required' => true),
                        'ad_title' => array('name' => 'title', 'label' => __('Ad Title')),
                        'ad_link' => array('name' => 'uri', 'label' => __('Video Redirect URI'), 'attributes' => array('type' => 'url', 'placeholder' => 'https://')),
                    ),
                    'formHtml' => '<button type="button" class="btn btn-default btn-block" id="uploadCampaignVideo"><i class="fas fa-upload" aria-hidden="true"></i> ' . __('Upload Video') . '</button>',
                    'columns' => array(
                        'title' => array('title' => __('Title'), 'type' => 'main', 'poster' => 'thumbnail', 'sub' => array('ad_title', 'ad_link')),
                    ),
                ));
                ?>
            </div>
        </div>
    </div>
</div>
<div id="campaignChartModal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="campaignChartTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo __('Close'); ?>"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="campaignChartTitle"></h4>
            </div>
            <div class="modal-body"><canvas id="campaignChart"></canvas></div>
        </div>
    </div>
</div>
<script src="<?php echo getURL('node_modules/chart.js/dist/chart.umd.js'); ?>" type="text/javascript"></script>
<script type="text/javascript">
    (function () {
        var campaign = {id: 0};
        var chart;
        var labels = <?php echo json_encode(array('start' => __('Start'), 'firstQuartile' => __('First Quartile'), 'midpoint' => __('Midpoint'), 'thirdQuartile' => __('Third Quartile'), 'complete' => __('Complete'), 'ClickThrough' => __('ClickThrough')), AVideoEditor::JSON_FLAGS); ?>;

        function reloadVideos() {
            $('#campaignVideosTable').DataTable().ajax.reload();
        }

        function showChart(row) {
            var css = getComputedStyle(document.getElementById('campaignChart').parentNode);
            $('#campaignChartTitle').text(avideoEditor.plain(row.name));
            $('#campaignChartModal').modal().one('shown.bs.modal', function () {
                if (chart) {
                    chart.destroy();
                }
                chart = new Chart(document.getElementById('campaignChart'), {
                    type: 'bar',
                    data: {
                        labels: Object.values(labels),
                        datasets: [{data: Object.keys(labels).map(function (key) { return row.data[key]; }), backgroundColor: 'rgba(0, 100, 255, .5)'}]
                    },
                    options: {
                        color: css.color,
                        plugins: {legend: {display: false}},
                        scales: {y: {beginAtZero: true, ticks: {precision: 0, color: css.color}}, x: {ticks: {color: css.color}}}
                    }
                });
            });
        }

        avideoEditor.extend('campaigns', {
            columns: {
                status: function (status, row) {
                    if (new Date(String(row.end_date).replace(' ', 'T')) <= new Date()) {
                        return avideoEditor.label(__('Expired'), 'danger');
                    }
                    if (row.printsLeft <= 0) {
                        return avideoEditor.label(__('No Prints Left'), 'warning');
                    }
                    return status === 'a' ? avideoEditor.label(__('Active'), 'success') : avideoEditor.label(__('Inactive'), 'default');
                }
            },
            onReset: function () {
                $('#locationList').empty();
            },
            onEdit: function (row) {
                $.each(row.locations || [], function (index, location) {
                    addLocation(location.country_name, location.region_name, location.city_name);
                });
            },
            onAction: function (name, row) {
                if (name === 'videos') {
                    campaign = row;
                    $('#campaignVideosTitle').text(avideoEditor.plain(row.name));
                    $('#panelcampaignVideosForm')[0].reset();
                    $('#campaignVideosModal').modal();
                    reloadVideos();
                } else if (name === 'chart') {
                    showChart(row);
                } else if (name === 'csv') {
                    avideoModalIframe(addQueryStringParameter(webSiteRootURL + 'plugin/AD_Server/getCSV.php', 'vast_campaigns_id', row.id));
                } else {
                    openWindow(webSiteRootURL + 'plugin/AD_Server/VAST.php?campaign_id=' + row.id);
                }
            }
        });
        avideoEditor.extend('campaignVideos', {
            ajaxData: function (d) {
                d.id = campaign.id || -1; // 0 lists the videos of every campaign
            },
            beforeSubmit: function (data) {
                return data.concat({name: 'vast_campaigns_id', value: campaign.id});
            },
            onAction: function (name, row) {
                openWindow(webSiteRootURL + 'plugin/AD_Server/VAST.php?campaign_has_videos_id=' + row.id);
            }
        });
        $('#campaignVideosModal').on('shown.bs.modal', function () {
            $('#campaignVideosTable').DataTable().columns.adjust();
        });
        $('#uploadCampaignVideo').on('click', function () {
            avideoModalIframeFull(addQueryStringParameter(<?php echo json_encode($config->getEncoderURL(true), AVideoEditor::JSON_FLAGS); ?>, 'callback', JSON.stringify({vast_campaigns_id: campaign.id})));
            var interval = setInterval(function () {
                if (!avideoModalIframeIsVisible()) {
                    clearInterval(interval);
                    reloadVideos();
                }
            }, 1000);
        });
    })();
</script>
