<?php
/**
 * Concurrent first saves of the videos manager pinned actions on a real database (objects/VideoManagerPinnedActions.php).
 * Run inside a local test installation only:
 *   AVIDEO_VMPINS_MYSQL_TESTS=1 AVIDEO_VMPINS_USERS_ID=<test account id> php tests/video-manager-pinned-actions-mysql-regression.php
 * It saves that account's pinned-actions rows first and puts them back at the end; other users_blob types and the
 * users row are only read, to check that they did not change.
 */
if (PHP_SAPI !== 'cli' || getenv('AVIDEO_VMPINS_MYSQL_TESTS') !== '1') {
    http_response_code(404);
    exit('Set AVIDEO_VMPINS_MYSQL_TESTS=1 on a local test installation.');
}
require_once dirname(__DIR__) . '/videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/VideoManagerPinnedActions.php';
ini_set('display_errors', '1');

$vmpinsUsersId = intval(getenv('AVIDEO_VMPINS_USERS_ID'));
if ($vmpinsUsersId <= 0) {
    exit("Set AVIDEO_VMPINS_USERS_ID to a test account.\n");
}

// Child: wait for the common start time, then make one change.
if (!empty($argv[1]) && $argv[1] === '--child') {
    $vmpinsStart = floatval($argv[2]);
    while (microtime(true) < $vmpinsStart) {
        usleep(1000);
    }
    if ($argv[3] === 'naive') {
        // What a plain User::saveBlob() does: read, then insert when nothing was found.
        $vmpinsResult = User::saveBlob('{"v":1,"actions":["' . $argv[4] . '"]}', $vmpinsUsersId, VideoManagerPinnedActions::BLOB_TYPE);
        echo json_encode(['naive' => $vmpinsResult]);
    } else {
        echo json_encode(VideoManagerPinnedActions::update($vmpinsUsersId, $argv[3], $argv[4] ?? ''));
    }
    exit;
}

function vmpinsRows($users_id, $type)
{
    $res = sqlDAL::readSql('SELECT id, `blob`, `type` FROM users_blob WHERE users_id = ? AND `type` = ? ORDER BY id', 'is', [$users_id, $type], true);
    $rows = sqlDAL::fetchAllAssoc($res);
    sqlDAL::close($res);
    return $rows;
}

// Read the newest row independently of VideoManagerPinnedActions::get().
function vmpinsSaved($users_id)
{
    $rows = vmpinsRows($users_id, VideoManagerPinnedActions::BLOB_TYPE);
    return $rows ? VideoManagerPinnedActions::decode(end($rows)['blob']) : [];
}

function vmpinsOtherData($users_id)
{
    $res = sqlDAL::readSql('SELECT id, `type`, MD5(`blob`) AS h, modified FROM users_blob WHERE users_id = ? AND `type` <> ? ORDER BY id', 'is', [$users_id, VideoManagerPinnedActions::BLOB_TYPE], true);
    $rows = sqlDAL::fetchAllAssoc($res);
    sqlDAL::close($res);
    $res = sqlDAL::readSql('SELECT * FROM users WHERE id = ?', 'i', [$users_id], true);
    $user = sqlDAL::fetchAssoc($res);
    sqlDAL::close($res);
    return md5(json_encode([$rows, $user]));
}

function vmpinsClear($users_id)
{
    sqlDAL::writeSql('DELETE FROM users_blob WHERE users_id = ? AND `type` = ?', 'is', [$users_id, VideoManagerPinnedActions::BLOB_TYPE]);
}

function vmpinsRace($users_id, array $jobs)
{
    $start = microtime(true) + 1.5;
    $procs = [];
    foreach ($jobs as $job) {
        $cmd = array_merge([PHP_BINARY, __FILE__, '--child', sprintf('%.6F', $start)], $job);
        $procs[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes) ?: null;
        $GLOBALS['vmpinsPipes'][] = $pipes;
    }
    $out = [];
    foreach ($procs as $i => $proc) {
        $out[] = trim(stream_get_contents($GLOBALS['vmpinsPipes'][$i][1]));
        proc_close($proc);
    }
    $GLOBALS['vmpinsPipes'] = [];
    return $out;
}

$vmpinsFailures = 0;
function vmpinsCheck($ok, $name)
{
    global $vmpinsFailures;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        $vmpinsFailures++;
    }
}

$vmpinsBackup = vmpinsRows($vmpinsUsersId, VideoManagerPinnedActions::BLOB_TYPE);
$vmpinsOtherBefore = vmpinsOtherData($vmpinsUsersId);
try {
    // Without the lock: the plain read-then-insert can leave several rows (the reason for the lock).
    vmpinsClear($vmpinsUsersId);
    vmpinsRace($vmpinsUsersId, [['naive', 'core.a'], ['naive', 'core.b'], ['naive', 'core.c'], ['naive', 'core.d']]);
    echo 'info plain saveBlob() concurrent first saves left ' . count(vmpinsRows($vmpinsUsersId, VideoManagerPinnedActions::BLOB_TYPE)) . " row(s)\n";
    vmpinsCheck(is_array(VideoManagerPinnedActions::get($vmpinsUsersId)), 'duplicate rows still read without error');

    // With the class: several first pins at the same time keep one row with every pin.
    vmpinsClear($vmpinsUsersId);
    $results = vmpinsRace($vmpinsUsersId, [['pin', 'core.thumbnail'], ['pin', 'core.download'], ['pin', 'CustomizeUser.sourceFiles']]);
    $rows = vmpinsRows($vmpinsUsersId, VideoManagerPinnedActions::BLOB_TYPE);
    $saved = vmpinsSaved($vmpinsUsersId);
    sort($saved);
    vmpinsCheck(count($rows) === 1, 'concurrent first pins leave one row (' . count($rows) . ')');
    vmpinsCheck($saved === ['CustomizeUser.sourceFiles', 'core.download', 'core.thumbnail'], 'no pin was lost: ' . json_encode($saved));
    vmpinsCheck(count(array_filter($results, function ($r) { $r = json_decode($r, true); return is_array($r) && $r['error'] === false; })) === 3, 'every request succeeded');

    // Two sessions of the same account: a fourth pin is refused, unpin and pin at the same time both apply.
    $results = vmpinsRace($vmpinsUsersId, [['unpin', 'core.download'], ['pin', 'SubtitleSwitcher.upload']]);
    $saved = vmpinsSaved($vmpinsUsersId);
    $limited = count(array_filter($results, function ($r) { $r = json_decode($r, true); return is_array($r) && !empty($r['limitReached']) && $r['error']; }));
    vmpinsCheck(!in_array('core.download', $saved, true) && count($saved) <= 3, 'unpin applied, never more than three: ' . json_encode($saved));
    vmpinsCheck(in_array('SubtitleSwitcher.upload', $saved, true) || $limited === 1, 'the other pin was saved or refused at the limit, never lost silently');

    // Two tabs compete for the last slot. Lock acquisition order decides which one wins.
    VideoManagerPinnedActions::update($vmpinsUsersId, 'restore');
    VideoManagerPinnedActions::update($vmpinsUsersId, 'pin', 'core.thumbnail');
    VideoManagerPinnedActions::update($vmpinsUsersId, 'pin', 'core.download');
    $contenders = ['SubtitleSwitcher.create', 'SubtitleSwitcher.upload'];
    $results = vmpinsRace($vmpinsUsersId, [['pin', $contenders[0]], ['pin', $contenders[1]]]);
    $saved = vmpinsSaved($vmpinsUsersId);
    $winner = array_search($saved[2] ?? '', $contenders, true);
    vmpinsCheck(count($saved) === 3 && array_slice($saved, 0, 2) === ['core.thumbnail', 'core.download'] && $winner !== false,
        'the first two pins keep their order and only one third pin is saved');
    foreach ($results as $index => $result) {
        $reply = json_decode($result, true);
        vmpinsCheck(($reply['error'] ?? null) === ($index !== $winner) && !empty($reply['limitReached']) && ($reply['actions'] ?? []) === $saved,
            'both tabs receive the saved order and only the losing tab gets an error: ' . $contenders[$index]);
    }

    // Leftover duplicate rows (e.g. from older code) are merged into the newest one on the next change.
    sqlDAL::writeSql('INSERT INTO users_blob (`blob`, users_id, `type`, created, modified) VALUES (?, ?, ?, NOW(), NOW())', 'sis', ['{"v":1,"actions":["core.thumbnail"]}', $vmpinsUsersId, VideoManagerPinnedActions::BLOB_TYPE]);
    VideoManagerPinnedActions::update($vmpinsUsersId, VideoManagerPinnedActions::OPERATION_RESTORE);
    vmpinsCheck(count(vmpinsRows($vmpinsUsersId, VideoManagerPinnedActions::BLOB_TYPE)) === 1 && vmpinsSaved($vmpinsUsersId) === [], 'restore leaves one empty row');
    vmpinsCheck(VideoManagerPinnedActions::get($vmpinsUsersId) === [], 'a read after restore in the same request returns the new list');

    vmpinsCheck(vmpinsOtherData($vmpinsUsersId) === $vmpinsOtherBefore, 'other users_blob data and the users row did not change');
} finally {
    vmpinsClear($vmpinsUsersId);
    foreach ($vmpinsBackup as $row) {
        sqlDAL::writeSql('INSERT INTO users_blob (`blob`, users_id, `type`, created, modified) VALUES (?, ?, ?, NOW(), NOW())', 'sis', [$row['blob'], $vmpinsUsersId, $row['type']]);
    }
    echo 'restored ' . count($vmpinsBackup) . " original row(s)\n";
}
exit($vmpinsFailures ? 1 : 0);
