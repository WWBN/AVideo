<?php
require_once dirname(__DIR__, 2) . '/videos/configuration.php';
if (!User::isAdmin() || !AVideoPlugin::isEnabledByName('LoginSocialPlatforms')) {
    forbiddenPage(__('Permission denied'));
}
header('Cache-Control: private, no-store');
require_once __DIR__ . '/Objects/LoginSocialPlatformsBroker.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsUsage.php';
$filters = LoginSocialPlatformsUsage::filters($_GET, time());
if (!$filters) {
    http_response_code(400);
    exit(__('Select a valid period within the last 90 days.'));
}
if (!LoginSocialPlatformsUsage::ensureTable()) {
    http_response_code(503);
    exit(__('Update LoginSocialPlatforms in the plugin manager to start collecting statistics.'));
}
try {
    $groups = LoginSocialPlatformsUsage::report($filters);
} catch (Throwable $e) {
    _error_log('LoginSocialPlatforms: report unavailable (' . get_class($e) . ')', AVideoLog::$ERROR);
    http_response_code(503);
    exit(__('Report unavailable'));
}
if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="social-login-' . $filters['from'] . '-' . $filters['to'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    LoginSocialPlatformsUsage::csv($out, $filters, $groups);
    fclose($out);
    exit;
}
$esc = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$names = ['twitter' => 'X (Twitter)'] + LoginAVideoBroker::PROVIDER_LABELS;
foreach (array_keys($groups['provider']) as $id) {
    $names[$id] ??= $id;
}
if ($filters['provider'] !== '') {
    $names[$filters['provider']] ??= $filters['provider'];
}
$labels = [
    'signins' => __('Sign-ins'), 'accounts' => __('Unique accounts'), 'registrations' => __('New accounts'),
    'linked' => __('New links'), 'starts' => __('Starts'), 'canceled' => __('Canceled'),
    'errors' => __('Errors'), 'incomplete' => __('Incomplete'),
];
$total = $groups['total']['total'];
$base = $global['webSiteRootURL'] . 'plugin/LoginSocialPlatforms/report.php';
$query = array_intersect_key($filters, array_flip(['from', 'to', 'provider']));
$page = new Page(['Social login', 'Usage report']);
$page->setExtraStyles(['plugin/LoginSocialPlatforms/view/report.css']);
$page->setExtraScripts(['node_modules/chart.js/dist/chart.umd.js', 'plugin/LoginSocialPlatforms/view/report.js']);
?>
<main class="container-fluid socialUsage">
    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="pull-right"><?php echo getTourHelpButton('plugin/LoginSocialPlatforms/report.help.json', 'btn btn-default btn-xs'); ?></div>
            <strong><i class="fas fa-chart-bar"></i> <?php echo __('Social login'); ?> · <?php echo __('Usage report'); ?></strong>
        </div>
        <div class="panel-body">
            <form action="<?php echo $esc($base); ?>" method="get" id="socialUsageFilters">
                <?php foreach (['from' => __('From'), 'to' => __('To')] as $field => $caption) { ?>
                    <label><?php echo $esc($caption); ?> (UTC)
                        <input type="date" required class="form-control" name="<?php echo $field; ?>" min="<?php echo $filters['oldest']; ?>" max="<?php echo $filters['today']; ?>" value="<?php echo $filters[$field]; ?>">
                    </label>
                <?php } ?>
                <label><?php echo __('Provider'); ?>
                    <select class="form-control" name="provider">
                        <option value=""><?php echo __('All providers'); ?></option>
                        <?php foreach ($names as $id => $name) { ?>
                            <option value="<?php echo $esc($id); ?>" <?php echo (string) $id === $filters['provider'] ? 'selected' : ''; ?>><?php echo $esc($name); ?></option>
                        <?php } ?>
                    </select>
                </label>
                <button class="btn btn-primary" type="submit"><?php echo __('Apply'); ?></button>
                <a class="btn btn-default" href="<?php echo $esc($base); ?>"><?php echo __('Reset'); ?></a>
                <a id="socialUsageCsv" class="btn btn-default" href="<?php echo $esc($base . '?' . http_build_query($query + ['format' => 'csv'])); ?>"><i class="fas fa-download"></i> CSV</a>
            </form>
            <div id="socialUsageTotals">
                <?php foreach (array_slice($labels, 0, 4) as $key => $caption) { ?>
                    <div class="well well-sm"><span><?php echo $esc($caption); ?></span><strong><?php echo number_format($total[$key]); ?></strong></div>
                <?php } ?>
            </div>
            <p class="text-muted"><?php echo __('This site only. Each account counts once across providers in the selected period. A new account or a new link can require further verification before sign-in.'); ?></p>
            <?php if (!$groups['provider']) { ?>
                <div class="alert alert-info"><?php echo __('No social login activity for this selection. Data collection starts when the plugin is updated.'); ?></div>
            <?php } else { ?>
                <div class="row" id="socialUsageCharts">
                    <?php foreach (['day' => __('Daily activity'), 'provider' => __('Sign-ins by provider')] as $dimension => $heading) {
                        $rows = $groups[$dimension];
                        $data = ['labels' => array_map(static fn ($key) => $names[$key] ?? $key, array_keys($rows)), 'datasets' => []];
                        foreach ($dimension === 'day' ? ['signins', 'registrations'] : ['signins'] as $key) {
                            $data['datasets'][] = ['label' => $labels[$key], 'data' => array_column($rows, $key)];
                        } ?>
                        <section class="col-md-<?php echo $dimension === 'day' ? '7' : '5'; ?>">
                            <h4><?php echo $esc($heading); ?></h4>
                            <div class="usageCanvas">
                                <canvas role="img" aria-label="<?php echo $esc($heading); ?>" data-series="<?php echo $esc(json_encode($data)); ?>" data-group="<?php echo $dimension; ?>"></canvas>
                            </div>
                        </section>
                    <?php } ?>
                </div>
            <?php } ?>
            <?php foreach (['provider' => __('Providers'), 'day' => __('Daily breakdown')] as $dimension => $heading) { ?>
                <details <?php echo $dimension === 'provider' ? 'open' : ''; ?>>
                    <summary><?php echo $esc($heading); ?></summary>
                    <div class="table-responsive">
                        <table class="table table-striped table-condensed">
                            <thead><tr><th><?php echo $esc($heading); ?></th>
                                <?php foreach ($labels as $caption) { ?><th><?php echo $esc($caption); ?></th><?php } ?>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($groups[$dimension] as $name => $row) { ?>
                                    <tr><th scope="row"><?php echo $esc($names[$name] ?? $name); ?></th>
                                        <?php foreach ($labels as $key => $_) { ?><td><?php echo number_format($row[$key]); ?></td><?php } ?>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            <?php } ?>
        </div>
    </div>
</main>
<?php $page->print();
