<?php
//error_reporting(0);
//php get_videos_paths.php example_video 0
header('Content-Type: application/json');

require_once __DIR__ . '/../videos/configuration.php';

if (!isCommandLineInterface()) {
    forbiddenPage('Command line only');
}

if ($argc < 2) {
    die("Usage: php get_videos_paths.php <filename> [includeS3]\n");
}

// Get the command-line arguments
$filename = $argv[1];
$includeS3 = isset($argv[2]) ? (int)$argv[2] : 0;
$forceDeviceType = isset($argv[3]) ? $argv[3] : getDeviceName('web');
$tmpCacheFile = isset($argv[4]) ? $argv[4] : '';
if (isWindowsServer()) {
    // execAsync() passes the surrounding quotes as part of argv on Windows.
    $tmpCacheFile = trim($tmpCacheFile, '"');
}

// Define a unique lock file per queue, shared by every refresh assigned to it.
if (empty($_SERVER['HTTP_USER_AGENT'])) {
    $_SERVER['HTTP_USER_AGENT'] = 'firefox';
}
if (isset($argv[5])) {
    $counts = VideoPathsRefresh::drain($argv[5]);
    if (is_array($counts)) {
        // Retain worker diagnostics without recording request parameters or media URLs.
        $logFile = __DIR__.'/../videos/cache/getVideoPaths.json.php.log';
        file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . json_encode($counts) . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
    exit;
}

// Older CLI callers can still request a single rebuild without a queue ticket.
$refresh = new VideoPathsRefresh($filename, $includeS3);
$videos = $refresh->rebuild(0, true);
if (!empty($tmpCacheFile) && $tmpCacheFile !== $refresh->file) {
    $refresh->saveLegacy($tmpCacheFile, $videos);
}
echo json_encode([is_array($videos)]);
