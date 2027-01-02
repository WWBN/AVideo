<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('');
}

$h = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$docs = 'https://github.com/WWBN/AVideo/wiki';
$root = $global['webSiteRootURL'];
$items = [];
$add = function ($id, $label, $ok, $failStatus, $okText, $failText, $fix) use (&$items) {
    $items[] = [
        'id' => $id,
        'label' => $label,
        'status' => $ok ? 'ok' : $failStatus,
        'text' => $ok ? $okText : $failText,
        'fix' => $fix,
    ];
};

$add('php_version', __('PHP version') . ' ' . PHP_VERSION, version_compare(PHP_VERSION, '8.1', '>='), version_compare(PHP_VERSION, '7.2', '>=') ? 'recommended' : 'critical',
    __('PHP is recent enough.'), __('This PHP version is old. Upgrade PHP to keep the site fast and secure.'), $docs);
foreach (['gd', 'curl', 'mbstring', 'mysqli'] as $ext) {
    $add('ext_' . $ext, __('PHP extension') . ' ' . $ext, extension_loaded($ext), 'critical',
        __('The extension is installed.'), __('The extension is missing. Install it and restart the web server.'), $docs);
}
$canWriteDirectory = function ($dir) {
    return @is_dir($dir) && @is_writable($dir)
        && (PHP_OS_FAMILY === 'Windows' || @is_executable($dir));
};
$videosDir = getVideosDir();
$add('videos_writable', __('Videos folder'), $canWriteDirectory($videosDir), 'critical',
    __('The server has write access to the videos folder.'), __('The server cannot write to the videos folder. Fix its owner or permissions.'), $docs);
$cacheDir = $global['systemRootPath'] . 'videos/cache/';
$add('cache_writable', __('Cache folder'), $canWriteDirectory($cacheDir), 'critical',
    __('The server has write access to the cache folder.'), __('The cache folder is missing or not writable. Fix its owner or permissions.'), $docs);
$ffmpeg = false;
$ffmpegDirs = array_merge(['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin', '/snap/bin'], explode(PATH_SEPARATOR, (string) getenv('PATH')));
foreach (array_unique($ffmpegDirs) as $dir) {
    if ($dir === '') {
        continue;
    }
    $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'ffmpeg.exe' : 'ffmpeg');
    if (@is_file($path) && @is_executable($path)) {
        $ffmpeg = true;
        break;
    }
}
$add('ffmpeg', __('FFmpeg'), $ffmpeg, 'recommended',
    __('FFmpeg was found on this server.'), __('FFmpeg was not found in the usual folders. It is needed to convert videos on this server.'), $docs);
$requestHttps = (!empty($_SERVER['HTTPS']) && strcasecmp($_SERVER['HTTPS'], 'off') !== 0)
    || strcasecmp($_SERVER['REQUEST_SCHEME'] ?? '', 'https') === 0;
$add('https', __('HTTPS'), $requestHttps && stripos($root, 'https://') === 0, 'recommended',
    __('The site address and this request use HTTPS.'), __('Check that the site address and this request use HTTPS. Browsers may block features such as copying and live video.'), $docs);
$dbOk = false;
try {
    $dbOk = !empty($global['mysqli']) && $global['mysqli']->query('SELECT 1') !== false;
} catch (\Throwable $th) {
    $dbOk = false;
}
$add('database', __('Database connection'), $dbOk, 'critical',
    __('The database answers.'), __('The database did not answer. Check the database settings.'), $docs);
$pending = null;
try {
    $updateFiles = @scandir($global['systemRootPath'] . 'updatedb/');
    if ($updateFiles !== false) {
        $pending = false;
        foreach ($updateFiles as $file) {
            if (preg_match('/updateDb.v([0-9.]*).sql/', $file, $match) && $config->currentVersionLowerThen($match[1])) {
                $pending = true;
                break;
            }
        }
    }
} catch (\Throwable $th) {
    $pending = null;
}
$add('db_updates', __('Database updates'), $pending === false, 'recommended',
    __('The database is up to date.'), $pending === null ? __('Could not check database updates. Check the update page and folder permissions.') : __('Database updates are waiting. Run the update page.'), $root . 'update');

$groups = ['critical' => [], 'recommended' => [], 'ok' => []];
$titles = ['critical' => __('Critical'), 'recommended' => __('Recommended'), 'ok' => __('Passed')];
$ids = ['critical' => 'health-critical', 'recommended' => 'health-recommended', 'ok' => 'health-passed'];
$icons = ['critical' => 'fa-times-circle', 'recommended' => 'fa-exclamation-triangle', 'ok' => 'fa-check-circle'];
$siteUrl = __('n/a');
$parts = parse_url($root);
if (!empty($parts['host']) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
    $siteUrl = $parts['scheme'] . '://' . $parts['host']
        . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '/');
    if (preg_match('/[@\r\n]|%40|(?:password|secret|(?:api[_-]?)?key|salt)\s*[:=]/i', $siteUrl)) {
        $siteUrl = __('n/a');
    }
}
$lines = [__('PHP') . ': ' . PHP_VERSION, __('Site URL') . ': ' . $siteUrl];
foreach ($items as $item) {
    $groups[$item['status']][] = $item;
    $lines[] = $item['id'] . ': ' . $item['status'];
}

$_page = new Page(array('Site Health'));
$_page->setExtraStyles(['view/css/siteHealth.css']);
$_page->setExtraScripts(['view/js/siteHealth.js']);
?>
<div class="container-fluid">
    <div class="panel panel-default" id="siteHealth">
        <div class="panel-heading">
            <h1 class="siteHealthTitle"><i class="fas fa-heartbeat" aria-hidden="true"></i> <?php echo $h(__('Site Health')); ?></h1>
        </div>
        <div class="panel-body">
            <?php foreach ($groups as $status => $list) { ?>
                <section class="siteHealthGroup siteHealthGroup-<?php echo $status; ?>" id="<?php echo $ids[$status]; ?>" aria-labelledby="<?php echo $ids[$status]; ?>-title">
                    <h2 id="<?php echo $ids[$status]; ?>-title"><?php echo $h($titles[$status]); ?> (<?php echo count($list); ?>)</h2>
                    <?php if (empty($list)) { ?>
                        <p class="siteHealthNone"><?php echo $h(__('None')); ?></p>
                    <?php } else { ?>
                        <ul class="siteHealthList">
                            <?php foreach ($list as $item) { ?>
                                <li class="siteHealthItem" id="health-item-<?php echo $h($item['id']); ?>" data-status="<?php echo $status; ?>">
                                    <i class="fas <?php echo $icons[$status]; ?> siteHealthIcon" aria-hidden="true"></i>
                                    <div class="siteHealthBody">
                                        <strong><?php echo $h($item['label']); ?></strong>
                                        <span class="siteHealthBadge"><?php echo $h($titles[$status]); ?></span>
                                        <p class="siteHealthText"><?php echo $h($item['text']); ?></p>
                                    </div>
                                    <a class="btn btn-default siteHealthFix" href="<?php echo $h($item['fix']); ?>" rel="noopener" aria-label="<?php echo $h(__('Fix') . ' ' . $item['label']); ?>"><?php echo $h(__('Fix')); ?></a>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </section>
            <?php } ?>
            <button type="button" class="btn btn-primary" id="siteHealthCopy">
                <i class="fas fa-copy" aria-hidden="true"></i> <?php echo $h(__('Copy diagnostics')); ?>
            </button>
            <span class="small" id="siteHealthCopied" role="status" aria-live="polite" data-success="<?php echo $h(__('Copied')); ?>" data-failure="<?php echo $h(__('Please copy the selected text manually.')); ?>"></span>
            <textarea id="siteHealthText" class="form-control" readonly hidden rows="8" aria-label="<?php echo $h(__('Site Health')); ?>"><?php echo $h(implode("\n", $lines)); ?></textarea>
        </div>
    </div>
</div>
<?php
$_page->print();
?>
