<?php
//streamer config
require_once '../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/functionsUpdate.php';

if (!isCommandLineInterface()) {
    return die('Command Line only');
}
ob_end_flush();
set_time_limit(300);
ini_set('max_execution_time', 300);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

function currentVersionLowerThen($currentversion, $oldversion)
{
    return version_compare($currentversion, $oldversion) > 0;
}

$updateDir = $global['systemRootPath'] . "updatedb/";
$currentVersion = $config->getVersion();

echo "Searching on ({$updateDir}) for updates greater then {$currentVersion}" . PHP_EOL;
global $global;
$files1 = scandir($updateDir);
$updateFiles = [];
foreach ($files1 as $value) {
    preg_match("/updateDb.v([0-9.]*).sql/", $value, $match);
    if (!empty($match)) {
        if (currentVersionLowerThen($match[1], $currentVersion)) {
            $updateFiles[] = ['filename' => $match[0], 'version' => $match[1]];
        }
    }
}

if (empty($updateFiles)) {
    echo "No new update files found on ({$updateDir})" . PHP_EOL;
} else {
    echo "Found ".count($updateFiles)." updaets" . PHP_EOL;
}

usort($updateFiles, function ($a, $b) {
    return version_compare($a['version'], $b['version']);
});

foreach ($updateFiles as $value) {
    echo "Updating version " . $value['version'] . PHP_EOL;

    try {
        executeAVideoDatabaseUpdate("{$updateDir}{$value['filename']}");
    } catch (\Throwable $th) {
        _error_log('Database update ' . $value['filename'] . ' failed: ' . $th->getMessage(), AVideoLog::$ERROR);
        fwrite(STDERR, 'Database update failed for ' . $value['filename'] . '. Check videos/avideo.log before retrying.' . PHP_EOL);
        exit(1);
    }
}

echo PHP_EOL . " Done! " . PHP_EOL;
die();
