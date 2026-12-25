<?php
require_once dirname(__FILE__) . '/../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/Live/Objects/Live_servers.php';

if (!User::isAdmin()) {
    forbiddenPage('Permission denied', true);
}

$timeStarted = microtime(true);
$liveStatsTestResult = null;
$liveStatsTestLogs = [];

$statsURL = isset($_REQUEST['statsURL']) ? trim((string) $_REQUEST['statsURL']) : '';
if (empty($statsURL) || $statsURL == "php://input" || !preg_match("/^https?:\/\//i", $statsURL)) {
    liveStatsTestLog('The supplied value is not an allowed HTTP or HTTPS URL.');
} elseif (!liveIsAllowedStatsTestURL($statsURL)) {
    liveStatsTestLog('This stats URL is not part of the configured Live servers.');
} else {
    $statsURL = liveNormalizeStatsTestURL($statsURL);
    liveStatsTestLog('Starting the connection test.');

    $liveStatsTestResult = liveStatsTestUrlGetContents($statsURL, 2);

    if ($liveStatsTestResult) {
        liveStatsTestLog('The Live stats endpoint responded successfully.');
    } else {
        liveStatsTestLog('The Live stats endpoint could not be reached.');
    }

    liveStatsTestLog('Connection test finished.');
}

$timeElapsed = number_format(microtime(true) - $timeStarted, 5);
if ($liveStatsTestResult === true && (float) $timeElapsed >= 2) {
    liveStatsTestLog('The endpoint took longer than 2 seconds, exceeding the Streamer timeout target.');
}
?>
<!doctype html>
<html lang="<?php echo htmlspecialchars(substr($global['locale'] ?? 'en', 0, 2), ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars(__('Live server test'), ENT_QUOTES, 'UTF-8'); ?></title>
    <style>
        :root {
            --live-accent: #5d5fef;
            --live-success: #16876a;
            --live-danger: #c83e4d;
            --live-warning: #9a6700;
            --live-text: #172033;
            --live-muted: #697386;
            --live-border: #e5e9f2;
            --live-bg: #f4f6fb;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: var(--live-text);
            background: var(--live-bg);
        }
        .live-test-shell {
            width: min(720px, calc(100% - 24px));
            margin: 12px auto;
        }
        .live-test-card {
            overflow: hidden;
            border: 1px solid var(--live-border);
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 14px 34px rgba(31, 42, 68, 0.10);
        }
        .live-test-header {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 20px;
            border-bottom: 1px solid var(--live-border);
        }
        .live-test-icon {
            display: grid;
            flex: 0 0 44px;
            width: 44px;
            height: 44px;
            place-items: center;
            border-radius: 12px;
            background: #efefff;
            color: var(--live-accent);
            font-size: 22px;
        }
        .live-test-heading { min-width: 0; flex: 1; }
        .live-test-heading h1 {
            margin: 0 0 4px;
            font-size: 21px;
            line-height: 1.25;
        }
        .live-test-heading p {
            margin: 0;
            color: var(--live-muted);
            font-size: 13px;
        }
        .live-test-body { padding: 20px; }
        .live-test-status {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px;
            border: 1px solid var(--live-border);
            border-radius: 12px;
            background: #f8f9fc;
        }
        .live-test-status.success { border-color: #bfe2d6; background: #effaf6; }
        .live-test-status.failure { border-color: #efbdc3; background: #fff4f5; }
        .live-test-status.invalid { border-color: #eed99a; background: #fff9e8; }
        .status-dot {
            width: 12px;
            height: 12px;
            flex: 0 0 12px;
            border-radius: 50%;
            background: var(--live-warning);
        }
        .success .status-dot { background: var(--live-success); }
        .failure .status-dot { background: var(--live-danger); }
        .status-copy { min-width: 0; flex: 1; }
        .status-copy strong {
            display: block;
            margin-bottom: 2px;
            font-size: 15px;
        }
        .status-copy span { color: var(--live-muted); font-size: 13px; }
        .status-time {
            flex: 0 0 auto;
            padding: 6px 9px;
            border-radius: 999px;
            background: rgba(23, 32, 51, 0.07);
            font-size: 12px;
            font-weight: 700;
        }
        .live-test-url {
            margin: 16px 0 0;
        }
        .live-test-url-label {
            display: block;
            margin-bottom: 6px;
            color: var(--live-muted);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .live-test-url code {
            display: block;
            overflow-wrap: anywhere;
            padding: 11px 12px;
            border: 1px solid var(--live-border);
            border-radius: 8px;
            background: #fbfcfe;
            color: #30394f;
            font-family: Consolas, "Courier New", monospace;
            font-size: 12px;
        }
        .live-test-details {
            margin-top: 16px;
            border-top: 1px solid var(--live-border);
            padding-top: 12px;
        }
        .live-test-details summary {
            cursor: pointer;
            color: #414b63;
            font-size: 13px;
            font-weight: 700;
        }
        .live-test-log {
            margin: 10px 0 0;
            padding: 0;
            list-style: none;
        }
        .live-test-log li {
            display: flex;
            gap: 8px;
            padding: 7px 0;
            border-bottom: 1px solid #f0f2f7;
            color: #4d576d;
            font-size: 12px;
        }
        .live-test-log li:last-child { border-bottom: 0; }
        .live-test-log time {
            flex: 0 0 auto;
            color: #939bad;
            font-variant-numeric: tabular-nums;
        }
        .live-test-actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 16px;
        }
        .live-test-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: 8px 13px;
            border: 1px solid #d9deea;
            border-radius: 8px;
            background: #fff;
            color: #374155;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }
        .live-test-button.primary {
            border-color: var(--live-accent);
            background: var(--live-accent);
            color: #fff;
        }
        @media (max-width: 480px) {
            .live-test-shell { width: calc(100% - 16px); margin: 8px auto; }
            .live-test-header, .live-test-body { padding: 14px; }
            .live-test-status { align-items: flex-start; }
            .status-time { margin-left: auto; }
        }
    </style>
</head>
<body>
<main class="live-test-shell">
    <section class="live-test-card" aria-labelledby="live-test-title">
        <header class="live-test-header">
            <div class="live-test-icon" aria-hidden="true">&#9889;</div>
            <div class="live-test-heading">
                <h1 id="live-test-title"><?php echo htmlspecialchars(__('Live server test'), ENT_QUOTES, 'UTF-8'); ?></h1>
                <p><?php echo htmlspecialchars(__('Verify that the configured stats endpoint is reachable.'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </header>
        <div class="live-test-body">
            <?php
            if ($liveStatsTestResult === true) {
                $statusClass = 'success';
                $statusTitle = __('Connection successful');
                $statusText = __('The stats endpoint is reachable.');
            } elseif ($liveStatsTestResult === false) {
                $statusClass = 'failure';
                $statusTitle = __('Connection failed');
                $statusText = __('The stats endpoint did not respond successfully.');
            } else {
                $statusClass = 'invalid';
                $statusTitle = __('Test cannot start');
                $statusText = __('No valid configured stats URL was supplied.');
            }
            ?>
            <div class="live-test-status <?php echo $statusClass; ?>" role="status" aria-live="polite">
                <span class="status-dot" aria-hidden="true"></span>
                <div class="status-copy">
                    <strong><?php echo htmlspecialchars($statusTitle, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span><?php echo htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="status-time"><?php echo htmlspecialchars($timeElapsed, ENT_QUOTES, 'UTF-8'); ?> s</div>
            </div>

            <?php if (!empty($statsURL)) { ?>
                <div class="live-test-url">
                    <span class="live-test-url-label"><?php echo htmlspecialchars(__('Stats endpoint'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <code><?php echo htmlspecialchars($statsURL, ENT_QUOTES, 'UTF-8'); ?></code>
                </div>
            <?php } ?>

            <details class="live-test-details" open>
                <summary><?php echo htmlspecialchars(__('Test details'), ENT_QUOTES, 'UTF-8'); ?></summary>
                <ol class="live-test-log">
                    <?php foreach ($liveStatsTestLogs as $log) { ?>
                        <li>
                            <time><?php echo htmlspecialchars($log['time'], ENT_QUOTES, 'UTF-8'); ?></time>
                            <span><?php echo htmlspecialchars($log['message'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </li>
                    <?php } ?>
                </ol>
            </details>

            <div class="live-test-actions">
                <?php if (!empty($statsURL)) { ?>
                    <a class="live-test-button primary" href="?statsURL=<?php echo urlencode($statsURL); ?>">
                        <?php echo htmlspecialchars(__('Test again'), ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php } ?>
            </div>
        </div>
    </section>
</main>
</body>
</html>
<?php

function liveStatsTestUrlGetContents($url, $timeout = 0)
{
    liveStatsTestLog('Connection timeout: ' . $timeout . ' seconds.');
    $agent = "AVideoStreamer";

    $opts = [
        'http' => ['header' => "User-Agent: {$agent}\r\n", 'follow_location' => 0],
        "ssl" => [
            "verify_peer" => false,
            "verify_peer_name" => false,
            "allow_self_signed" => true,
        ],
    ];
    if (!empty($timeout)) {
        ini_set('default_socket_timeout', $timeout);
        $opts['http'] = ['timeout' => $timeout, 'follow_location' => 0];
    }

    $context = stream_context_create($opts);

    if (ini_get('allow_url_fopen')) {
        try {
            $tmp = file_get_contents($url, false, $context);
            liveStatsTestLog('Response received: ' . number_format(strlen((string) $tmp)) . ' bytes.');
            if (empty($tmp)) {
                liveStatsTestLog('file_get_contents fail return an empty content');
                return false;
            } else {
                liveStatsTestLog('file_get_contents works');
                return true;
            }
        } catch (ErrorException $e) {
            liveStatsTestLog('file_get_contents failed to connect.');
            return false;
        }
    } elseif (function_exists('curl_init')) {
        liveStatsTestLog('allow_url_fopen is NOT enabled but curl_init is, we will try CURL');
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_USERAGENT, $agent);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        if (!empty($timeout)) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout + 10);
        }
        $output = curl_exec($ch);
        curl_close($ch);
        liveStatsTestLog('cURL response received: ' . number_format(strlen((string) $output)) . ' bytes.');
        if (empty($output)) {
            liveStatsTestLog('curl_init fail to download');
            return false;
        } else {
            liveStatsTestLog('curl_init success to download');
            return true;
        }
    } else {
        liveStatsTestLog('IMPORTANT: allow_url_fopen is NOT enabled also curl_init is NOT enable, please investigate it and make sure it is enabled');
    }


    liveStatsTestLog('Try wget');
    // try wget
    $tmpDir = sys_get_temp_dir();
    if (empty($tmpDir)) {
        liveStatsTestLog('IMPORTANT: your sys_get_temp_dir is empty');
        return false;
    }
    if (!is_writable($tmpDir)) {
        liveStatsTestLog('IMPORTANT: we cannot write in your temp directory ' . $tmpDir);
        return false;
    }
    $tmpDir = rtrim($tmpDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    $filename = $tmpDir . md5($url);
    if (liveStatsTestWget($url, $filename)) {
        $result = file_get_contents($filename);
        liveStatsTestLog('wget response received: ' . number_format(strlen((string) $result)) . ' bytes.');
        if (is_file($filename)) {
            unlink($filename);
        }
        if (!empty($result)) {
            liveStatsTestLog('wget works ');
            return true;
        } else {
            liveStatsTestLog('wget fail ');
        }
    }
    if (is_file($filename)) {
        unlink($filename);
    }

    return false;
}

function liveIsAllowedStatsTestURL($url)
{
    $url = liveNormalizeStatsTestURL($url);
    if (empty($url)) {
        return false;
    }

    $allowedUrls = [];
    if (isDocker()) {
        $allowedUrls[] = getDockerStatsURL();
    }

    $liveObj = AVideoPlugin::getDataObject('Live');
    if (!empty($liveObj->stats)) {
        $allowedUrls[] = $liveObj->stats;
    }

    $servers = Live_servers::getAll();
    if (is_array($servers)) {
        foreach ($servers as $server) {
            if (!empty($server['stats_url'])) {
                $allowedUrls[] = $server['stats_url'];
            }
        }
    }

    foreach ($allowedUrls as $allowedUrl) {
        if ($url === liveNormalizeStatsTestURL($allowedUrl)) {
            return true;
        }
    }

    return false;
}

function liveNormalizeStatsTestURL($url)
{
    if (!is_string($url)) {
        return '';
    }
    return rtrim(trim($url), '/');
}

function liveStatsTestWget($url, $filename)
{
    if (empty($url) || $url == "php://input" || !preg_match("/^https?:\/\//i", $url)) {
        liveStatsTestLog('this is not a URL ');
        return false;
    }
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        liveStatsTestLog('this is a windows OS ');
        return false;
    }
    $cmd = "wget --tries=1 --max-redirect=0 " . escapeshellarg($url) . " -O " . escapeshellarg($filename) . " --no-check-certificate";
    exec($cmd);
    if (!file_exists($filename)) {
        liveStatsTestLog('wget download fail, we cannot read the file: ' . $filename);
        return false;
    }
    if (empty(filesize($filename))) {
        liveStatsTestLog('wget download fail, the file is empty: ' . $filename);
        return false;
    } else {
        liveStatsTestLog('wget download success, the file is NOT empty: ' . $filename);
        return true;
    }
}

function liveStatsTestLog($msg)
{
    global $timeStarted, $liveStatsTestLogs;
    $timeElapsed = number_format(microtime(true) - $timeStarted, 5);
    $liveStatsTestLogs[] = [
        'time' => '+' . $timeElapsed . ' s',
        'message' => (string) $msg,
    ];
}
