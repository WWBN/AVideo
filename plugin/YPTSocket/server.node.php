<?php

require_once dirname(__FILE__) . '/../../videos/configuration.php';

if (!isCommandLineInterface()) {
    forbiddenPage('Command line only');
}

ob_end_flush();

// The published executable targets Linux x86-64. Other architectures run the
// official source checkout with their native Node runtime when it is available;
// otherwise fall through to the executable, which may still run under emulation.
$architecture = strtolower(php_uname('m'));
if (PHP_OS_FAMILY !== 'Linux' || !in_array($architecture, ['x86_64', 'amd64'], true)) {
    $sourceEntry = __DIR__ . '/AVideo-Socket/server.js';
    $node = trim((string) shell_exec('command -v node 2>/dev/null'));
    if (!empty($node) && is_file($sourceEntry) && is_dir(__DIR__ . '/AVideo-Socket/node_modules')) {
        killStalePhpWorkers();
        echo "🚀 Executing AVideo-Socket source with node on {$architecture}...\n";
        passthru(escapeshellarg($node) . ' ' . escapeshellarg($sourceEntry) . ' --force-kill-port', $exitCode);
        exit($exitCode);
    }
    fwrite(STDERR, "YPTSocket: the yptsocket executable targets Linux x86-64. For {$architecture}, install Node.js and the official WWBN/AVideo-Socket source with its npm dependencies in plugin/YPTSocket/AVideo-Socket. Trying the executable anyway...\n");
}

echo "📁 Checking for updates to yptsocket executable...\n";

$baseDir = __DIR__ . '/nodeSocket';
$remoteInfoURL = 'https://github.com/WWBN/AVideo-Socket/raw/refs/heads/main/dist/build-info.json';
$remoteBinaryURL = 'https://github.com/WWBN/AVideo-Socket/raw/refs/heads/main/dist/yptsocket';

$localInfoPath = $baseDir . '/build-info.json';
$localBinaryPath = $baseDir . '/yptsocket';

/**
 * Download a URL using curl (primary) with file_get_contents fallback.
 * Returns the content string or false on failure.
 */
function downloadURL($url, $timeout = 60) {
    // Try curl first (handles GitHub redirects properly)
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_USERAGENT, 'AVideo-Updater/1.0');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($result !== false && $httpCode === 200) {
            return $result;
        }
        echo "   ⚠️ curl failed (HTTP $httpCode): $error\n";
    }

    // Fallback to file_get_contents
    $context = stream_context_create([
        'http' => [
            'timeout' => $timeout,
            'follow_location' => true,
            'max_redirects' => 10,
            'user_agent' => 'AVideo-Updater/1.0',
        ],
    ]);
    $result = @file_get_contents($url, false, $context);
    if ($result === false) {
        $err = error_get_last();
        echo "   ⚠️ file_get_contents failed: " . ($err ? $err['message'] : 'unknown error') . "\n";
    }
    return $result;
}

/**
 * Kill PHP worker processes left behind by a previous socket process.
 */
function killStalePhpWorkers() {
    echo "🛑 Checking for running PHP worker processes...\n";
    $phpWorkerOutput = [];
    exec("pgrep -f 'php " . __DIR__ . "/worker.php'", $phpWorkerOutput);
    if (!empty($phpWorkerOutput)) {
        foreach ($phpWorkerOutput as $pid) {
            echo "🔪 Killing PHP worker process with PID: $pid\n";
            exec("kill -9 $pid");
        }
    } else {
        echo "✅ No running PHP worker process found.\n";
    }
}

// Ensure nodeSocket folder exists
echo "📂 Ensuring 'nodeSocket' directory exists...\n";
if (!is_dir($baseDir)) {
    mkdir($baseDir, 0755, true);
    echo "✅ 'nodeSocket' directory created.\n";
}

// 1. Download remote build-info.json
echo "🌐 Downloading remote build-info.json...\n";
$remoteInfo = downloadURL($remoteInfoURL);
$remoteData = $remoteInfo === false ? null : json_decode($remoteInfo, true);
if (isset($remoteData['version'])) {
    echo "🌐 Found remote {$remoteInfo}" . PHP_EOL;
} else {
    $remoteError = $remoteInfo === false ? 'Failed to download remote build-info.json' : 'Invalid remote build-info.json format';
    if (!is_file($localBinaryPath)) {
        die("❌ {$remoteError}\n");
    }
    // stopServer.php already stopped the running server: a failed update check must not leave the site without one.
    echo "⚠️ {$remoteError}. Starting the installed version.\n";
    $remoteData = ['version' => 0];
}

// 2. Read local build-info.json
echo "📄 Reading local build-info.json...\n";
$localData = [];
if (file_exists($localInfoPath)) {
    $localInfo = file_get_contents($localInfoPath);
    $localData = json_decode($localInfo, true);
}

$localVersion = isset($localData['version']) ? (int)$localData['version'] : 0;
$remoteVersion = (int)$remoteData['version'];

// 3. Compare and update if needed
// A locally tested build may be newer than the published release.
if ($remoteVersion > $localVersion || !is_file($localBinaryPath)) {
    echo "⬇️  New version available (local: $localVersion, remote: $remoteVersion). Starting update...\n";

    // Kill existing yptsocket process
    echo "🛑 Checking for running yptsocket process...\n";
    $pidOutput = [];
    exec("pgrep -f '$localBinaryPath'", $pidOutput);
    if (!empty($pidOutput)) {
        foreach ($pidOutput as $pid) {
            echo "🔪 Killing yptsocket process with PID: $pid\n";
            exec("kill -9 $pid");
        }
    } else {
        echo "✅ No running yptsocket process found.\n";
    }

    // Download new binary
    echo "⬇️  Downloading new yptsocket binary...\n";
    $binary = downloadURL($remoteBinaryURL, 120);
    if ($binary === false) {
        die("❌ Failed to download yptsocket binary\n");
    }
    file_put_contents($localBinaryPath, $binary);
    chmod($localBinaryPath, 0755);
    echo "✅ Binary downloaded and made executable: $localBinaryPath\n";

    // Save updated build-info.json
    file_put_contents($localInfoPath, $remoteInfo);
    echo "✅ build-info.json updated at: $localInfoPath\n";
} else {
    echo "🆗 Local version is up to date (local: $localVersion, remote: $remoteVersion)\n";
}

// 🔥 Kill PHP worker processes before starting socket
killStalePhpWorkers();

// 4. Execute the binary
echo "🚀 Executing yptsocket with --force-kill-port...\n";
passthru(escapeshellcmd($localBinaryPath) . ' --force-kill-port');
