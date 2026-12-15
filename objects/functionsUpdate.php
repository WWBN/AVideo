<?php

function getAVideoUpdateFileState($root, $filename, array $pendingUpdates, $currentVersion)
{
    if (!is_string($filename) || !preg_match('/\AupdateDb\.v([0-9]+(?:\.[0-9]+)*)\.sql\z/', $filename, $matches)) {
        return 'invalid';
    }
    if (in_array($filename, array_column($pendingUpdates, 'filename'), true)) {
        return 'pending';
    }
    // An old form may be submitted after this migration completed in another tab
    // or through the CLI. Recognize it without executing that SQL again.
    if (is_file(rtrim($root, '/\\') . '/updatedb/' . $filename) && version_compare($matches[1], $currentVersion, '<=')) {
        return 'applied';
    }
    return 'invalid';
}

// Only a single ADD COLUMN can be skipped when the column already exists.
// Do not mistake commas inside ENUM/DECIMAL/default strings for another ALTER action.
function getAVideoUpdateConditionalColumn($statement)
{
    if (!preg_match('/\A(\s*ALTER\s+TABLE\s+(`[a-z0-9_]+`|[a-z0-9_]+)\s+ADD\s+(?:COLUMN\s+)?)IF\s+NOT\s+EXISTS\s+((`[a-z0-9_]+`|[a-z0-9_]+)\s+(.+?))\s*;\s*\z/is', $statement, $matches)) {
        return null;
    }
    $definition = $matches[5];
    $quote = '';
    $depth = 0;
    for ($i = 0, $length = strlen($definition); $i < $length; ++$i) {
        $character = $definition[$i];
        if ($quote !== '') {
            if ($character === '\\') { ++$i; }
            elseif ($character === $quote) {
                if (($definition[$i + 1] ?? '') === $quote) { ++$i; }
                else { $quote = ''; }
            }
        } elseif (in_array($character, ["'", '"', '`'], true)) {
            $quote = $character;
        } elseif ($character === '(') {
            ++$depth;
        } elseif ($character === ')') {
            --$depth;
            if ($depth < 0) { return null; }
        } elseif ($character === ';' || ($character === ',' && $depth === 0) ||
            $character === '#' || substr($definition, $i, 2) === '--' || substr($definition, $i, 2) === '/*') {
            return null;
        }
    }
    if ($quote !== '' || $depth !== 0) { return null; }
    return ['table' => trim($matches[2], '`'), 'column' => trim($matches[4], '`'),
        'sql' => $matches[1] . $matches[3] . ';'];
}

function avideoUpdateColumnExists($table, $column)
{
    // Refresh because this request can have already added the column.
    $result = sqlDAL::readSql('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', 'ss', [$table, $column], true);
    if ($result === false) { throw new RuntimeException('Cannot check the database column before updating.'); }
    $exists = (bool) sqlDAL::fetchAssoc($result);
    sqlDAL::close($result);
    return $exists;
}

function executeAVideoUpdateStatement($statement)
{
    global $global;
    $column = getAVideoUpdateConditionalColumn($statement);
    if ($column) {
        if (avideoUpdateColumnExists($column['table'], $column['column'])) { return; }
        // MySQL does not support MariaDB's ADD COLUMN IF NOT EXISTS syntax.
        $statement = $column['sql'];
    }
    try {
        // Migrations also contain session SET/PREPARE/EXECUTE statements. Preserve
        // their existing connection and query protocol instead of preparing the SQL.
        if ($global['mysqli']->query($statement) === false) {
            throw new RuntimeException($global['mysqli']->error, $global['mysqli']->errno);
        }
    } catch (\Throwable $th) {
        // Another updater may have added this exact column after our lookup.
        if (!$column || (int) $th->getCode() !== 1060 || !avideoUpdateColumnExists($column['table'], $column['column'])) {
            throw $th;
        }
    }
}

function executeAVideoDatabaseUpdate($filename)
{
    $lines = file($filename);
    if ($lines === false) { throw new RuntimeException('Cannot read the database update file.'); }
    $statement = '';
    foreach ($lines as $line) {
        if (strpos(ltrim($line), '--') === 0 || trim($line) === '') { continue; }
        $statement .= $line;
        if (substr(rtrim($line), -1) === ';') {
            executeAVideoUpdateStatement($statement);
            $statement = '';
        }
    }
    if (trim($statement) !== '') { throw new RuntimeException('Incomplete database update statement.'); }
}

// Shared update and health-check metadata; database migrations keep their own versioning.
function getAVideoUpdateGitInfo($root)
{
    $info = ['sha' => '', 'date' => '', 'branch' => '', 'tag' => ''];
    if (!file_exists($root . '/.git') || !function_exists('exec')) {
        return $info;
    }
    // Docker bind mounts can have a different owner from the PHP worker. Trust
    // only this installation for these read-only commands, not all repositories.
    $command = 'git -c ' . escapeshellarg('safe.directory=' . rtrim($root, '/\\')) . ' -C ' . escapeshellarg($root) . ' ';
    $output = [];
    exec($command . 'log -1 --format=%H%n%cI 2>' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $output, $code);
    if ($code !== 0 || !preg_match('/^[a-f0-9]{40}$/', $output[0] ?? '')) {
        return $info;
    }
    $info['sha'] = $output[0];
    $info['date'] = $output[1] ?? '';
    foreach (['branch' => 'symbolic-ref --quiet --short HEAD', 'tag' => 'describe --tags --exact-match HEAD'] as $key => $args) {
        $output = [];
        exec($command . $args . ' 2>' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $output, $code);
        if ($code === 0) {
            $info[$key] = $output[0] ?? '';
        }
    }
    return $info;
}

function getAVideoUpdateGitHubData($path, $installedSha = '')
{
    $key = 'avideoUpdateGitHub_' . md5($path . ($installedSha !== '' ? '|' . $installedSha : ''));
    $cached = ObjectYPT::getCacheGlobal($key, 3600, true);
    if (is_object($cached)) {
        $cached = object_to_array($cached);
    }
    if (is_array($cached) && isset($cached['checked_at']) && time() - $cached['checked_at'] < 3600) {
        return $cached;
    }
    $data = json_decode((string) url_get_contents('https://api.github.com/repos/WWBN/AVideo/' . $path, '', 4), true);
    if (!is_array($data) || isset($data['message'])) {
        _error_log('Update page: GitHub version information unavailable for ' . $path);
        $data = null;
    }
    // Cache failed checks too, so a rate limit does not slow every page load.
    $result = ['data' => $data, 'checked_at' => time()];
    ObjectYPT::setCacheGlobal($key, $result);
    return $result;
}

function getAVideoUpdateCommitStatus($localSha, $remoteSha, $comparison = null)
{
    if (empty($localSha) || empty($remoteSha)) {
        return 'unknown';
    }
    if ($localSha === $remoteSha) {
        return 'identical';
    }
    if (is_array($comparison) && in_array($comparison['status'] ?? '', ['ahead', 'behind', 'diverged'], true)) {
        return $comparison['status'];
    }
    return 'unknown';
}

function getAVideoUpdateOverview($root, $fetch = null)
{
    $local = getAVideoUpdateGitInfo($root);
    // Refresh remote metadata once after a local code update, even within its TTL.
    $fetch = $fetch ?: function ($path) use ($local) {
        return getAVideoUpdateGitHubData($path, $local['sha']);
    };
    $releaseResponse = $fetch('releases/latest');
    $release = $releaseResponse['data'];
    if (empty($release['tag_name']) || !empty($release['draft']) || !empty($release['prerelease'])) {
        $release = null;
    }
    $releaseSha = '';
    if ($release) {
        // target_commitish can be a moving branch. Resolve the tag itself.
        $tag = $fetch('commits/' . rawurlencode($release['tag_name']));
        if (preg_match('/^[a-f0-9]{40}$/', $tag['data']['sha'] ?? '')) {
            $releaseSha = $tag['data']['sha'];
        }
    }
    $masterResponse = $fetch('commits/master');
    $master = $masterResponse['data'];
    if (!preg_match('/^[a-f0-9]{40}$/', $master['sha'] ?? '')) {
        $master = null;
    }
    $checkedAt = min($releaseResponse['checked_at'], $masterResponse['checked_at']);
    $comparisons = [];
    $statuses = [];
    foreach (['status' => $releaseSha, 'repository_status' => ($master['sha'] ?? '')] as $key => $remoteSha) {
        if ($remoteSha && $local['sha'] && $remoteSha !== $local['sha'] && !array_key_exists($remoteSha, $comparisons)) {
            // GitHub describes the HEAD relative to BASE: installed HEAD behind
            // the remote BASE means outdated. Never compare version numbers or dates.
            $response = $fetch('compare/' . $remoteSha . '...' . $local['sha'] . '?per_page=1');
            $comparisons[$remoteSha] = $response['data'];
            $checkedAt = min($checkedAt, $response['checked_at']);
        }
        $statuses[$key] = getAVideoUpdateCommitStatus($local['sha'], $remoteSha, $comparisons[$remoteSha] ?? null);
    }
    return [
        'local' => $local, 'release' => $release, 'release_sha' => $releaseSha,
        'master' => $master,
        'status' => $statuses['status'],
        'repository_status' => $statuses['repository_status'],
        'checked_at' => $checkedAt
    ];
}
