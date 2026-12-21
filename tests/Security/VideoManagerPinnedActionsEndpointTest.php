<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * objects/videosManagerPinnedActions.json.php: only a logged-in account that can open the videos manager changes its
 * own pinned actions, by POST with globalToken. The account is always the session's; a page opened for another
 * account (logout/login in the same browser) is refused instead of changing the new account's choice.
 *
 * Each request runs the real endpoint and the real VideoManagerPinnedActions class in its own PHP process. The
 * framework pieces come from a stub configuration.php in a temporary folder (never the repository's videos/), and
 * users_blob is an in-memory table saved to a temporary file between requests.
 */
class VideoManagerPinnedActionsEndpointTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-vmpins-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/site/videos', 0777, true);
        mkdir($this->dir . '/site/objects', 0777, true);
        $root = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';
        $security = str_replace("\r\n", "\n", file_get_contents($root . 'objects/functionsSecurity.php'));
        $functions = '';
        foreach (['forbidIfNotPost', 'forbidIfInvalidToken'] as $name) {
            $this->assertSame(1, preg_match('/\nfunction ' . $name . '\(.*?\n}\n/s', $security, $match), $name);
            $functions .= $match[0];
        }
        $state = var_export(str_replace('\\', '/', $this->dir . '/state.json'), true);
        $config = <<<PHP
<?php
// Test stub of videos/configuration.php for objects/videosManagerPinnedActions.json.php.
\$global = ['systemRootPath' => '{$root}', 'webSiteRootURL' => 'https://site.test/'];
\$mysqlDatabase = 'avideo_test';
\$scenario = json_decode(getenv('VMPINS_SCENARIO'), true);
class AVideoLog { public static \$ERROR = 'error'; public static \$SECURITY = 'security'; }
function _error_log(\$message, \$level = '') {}
function __(\$text, \$allowHTML = false) { return \$text; }
function isGlobalTokenValid() { return (\$_REQUEST['globalToken'] ?? '') === 'valid-token'; }
function forbiddenPage(\$message = '') { http_response_code(403); echo json_encode(['error' => true, 'msg' => \$message, 'forbiddenPage' => true]); exit; }
{$functions}
class User
{
    public static function isLogged() { return !empty(\$GLOBALS['scenario']['session']); }
    public static function getId() { return intval(\$GLOBALS['scenario']['session'] ?? 0); }
    public static function canUpload(\$doNotCheckPlugins = false) { return !empty(\$GLOBALS['scenario']['canUpload']) && \$doNotCheckPlugins === true; }
}
class sqlDAL
{
    private static function load() { return is_file({$state}) ? json_decode(file_get_contents({$state}), true) : ['rows' => [], 'next' => 1, 'writes' => 0]; }
    private static function save(\$data) { file_put_contents({$state}, json_encode(\$data)); }
    public static function readSql(\$sql, \$types = '', \$values = [], \$refresh = false)
    {
        if (strpos(\$sql, '_LOCK(') !== false) { return new ArrayIterator([['locked' => 1, 'released' => 1]]); }
        \$data = self::load();
        \$rows = array_reverse(array_values(array_filter(\$data['rows'], function (\$row) use (\$values) { return \$row['users_id'] === \$values[0] && \$row['type'] === \$values[1]; })));
        return new ArrayIterator(\$rows);
    }
    public static function fetchAssoc(\$res) { if (!\$res->valid()) { return false; } \$row = \$res->current(); \$res->next(); return \$row; }
    public static function close(\$res) {}
    public static function writeSql(\$sql, \$types = '', \$values = [])
    {
        \$data = self::load();
        \$data['writes']++;
        if (strpos(\$sql, 'INSERT') === 0) {
            \$data['rows'][] = ['id' => \$data['next']++, 'blob' => \$values[0], 'users_id' => \$values[1], 'type' => \$values[2]];
        } elseif (strpos(\$sql, 'UPDATE') === 0) {
            foreach (\$data['rows'] as \$i => \$row) { if (\$row['id'] === \$values[1]) { \$data['rows'][\$i]['blob'] = \$values[0]; } }
        }
        self::save(\$data);
        return true;
    }
}
PHP;
        file_put_contents($this->dir . '/site/videos/configuration.php', $config);
        $runner = <<<'PHP'
<?php
$scenario = json_decode(getenv('VMPINS_SCENARIO'), true);
$_SERVER['REQUEST_METHOD'] = $scenario['method'];
$_POST = $scenario['method'] === 'POST' ? $scenario['data'] : [];
$_GET = $scenario['method'] === 'GET' ? $scenario['data'] : [];
$_REQUEST = array_merge($_GET, $_POST);
chdir($scenario['cwd']);
require $scenario['endpoint'];
PHP;
        file_put_contents($this->dir . '/runner.php', $runner);
    }

    protected function tearDown(): void
    {
        $base = realpath(sys_get_temp_dir());
        $dir = realpath($this->dir);
        if ($dir === false || strpos($dir, $base) !== 0 || strpos(basename($dir), 'avideo-vmpins-') !== 0) {
            $this->fail('Unexpected fixture path');
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    private function request(array $scenario)
    {
        $scenario += ['method' => 'POST', 'session' => 7, 'canUpload' => true, 'data' => []];
        $scenario['cwd'] = $this->dir . '/site/objects';
        $scenario['endpoint'] = dirname(__DIR__, 2) . '/objects/videosManagerPinnedActions.json.php';
        $env = getenv();
        $env['VMPINS_SCENARIO'] = json_encode($scenario);
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=1', $this->dir . '/runner.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->dir, $env);
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $json = json_decode($output, true);
        $this->assertIsArray($json, $output . $errors);
        return $json;
    }

    private function pin($key, $session = 7, $pageUser = null, $operation = 'pin')
    {
        return $this->request(['session' => $session, 'data' => ['operation' => $operation, 'pinKey' => $key,
            'users_id' => $pageUser === null ? $session : $pageUser, 'globalToken' => 'valid-token']]);
    }

    private function state()
    {
        $file = $this->dir . '/state.json';
        return is_file($file) ? json_decode(file_get_contents($file), true) : ['rows' => [], 'writes' => 0];
    }

    private function storedFor($users_id)
    {
        $rows = array_values(array_filter($this->state()['rows'], function ($row) use ($users_id) {
            return $row['users_id'] === $users_id;
        }));
        return array_map(function ($row) {
            return [$row['type'], json_decode($row['blob'], true)['actions']];
        }, $rows);
    }

    public function testAccessMethodAndTokenAreCheckedBeforeAnythingIsSaved(): void
    {
        $valid = ['operation' => 'pin', 'pinKey' => 'core.thumbnail', 'users_id' => 7, 'globalToken' => 'valid-token'];
        $this->assertTrue($this->request(['session' => 0, 'data' => $valid])['forbiddenPage'] ?? false, 'logged out');
        $this->assertTrue($this->request(['canUpload' => false, 'data' => $valid])['forbiddenPage'] ?? false, 'cannot open the videos manager');
        $this->assertSame('Method not allowed', $this->request(['method' => 'GET', 'data' => $valid])['msg']);
        $this->assertSame('Invalid or missing CSRF token', $this->request(['data' => ['globalToken' => 'wrong'] + $valid])['msg']);
        $this->assertSame('Invalid or missing CSRF token', $this->request(['data' => array_diff_key($valid, ['globalToken' => 1])])['msg']);
        $this->assertSame(0, $this->state()['writes']);
    }

    public function testTheSessionAccountIsSavedWithTheFixedType(): void
    {
        $response = $this->request(['data' => ['operation' => 'pin', 'pinKey' => 'core.thumbnail', 'users_id' => 7,
            'globalToken' => 'valid-token', 'type' => 'documentImage', 'blob_type' => 'x', 'users_id_target' => 8]]);
        $this->assertFalse($response['error']);
        $this->assertSame(['core.thumbnail'], $response['actions']);
        $this->assertSame([['videosManagerPinnedActions', ['core.thumbnail']]], $this->storedFor(7));
        $this->assertSame([], $this->storedFor(8));
    }

    public function testAPageOpenedForAnotherAccountChangesNothing(): void
    {
        // Same browser: account 7 opened the page, then logged out and account 8 logged in.
        $this->pin('core.download', 8);
        $response = $this->pin('core.thumbnail', 8, 7);
        $this->assertTrue($response['error']);
        $this->assertTrue($response['sessionChanged']);
        $this->assertSame([['videosManagerPinnedActions', ['core.download']]], $this->storedFor(8));
        $this->assertSame([], $this->storedFor(7));
        $this->assertTrue($this->pin('core.thumbnail', 8, 0)['sessionChanged'], 'a request without the page account is refused');
    }

    public function testTwoAccountsKeepTheirOwnChoice(): void
    {
        $this->pin('core.thumbnail', 7);
        $this->pin('SubtitleSwitcher.upload', 8);
        $this->assertSame([['videosManagerPinnedActions', ['core.thumbnail']]], $this->storedFor(7));
        $this->assertSame([['videosManagerPinnedActions', ['SubtitleSwitcher.upload']]], $this->storedFor(8));
    }

    public function testAnotherBrowserOfTheSameAccountKeepsBothChanges(): void
    {
        // Both pages started with an empty list; each sends only its own change.
        $this->assertSame(['core.thumbnail'], $this->pin('core.thumbnail')['actions']);
        $this->assertSame(['core.thumbnail', 'core.download'], $this->pin('core.download')['actions']);
        $this->assertSame(['core.download'], $this->pin('core.thumbnail', 7, null, 'unpin')['actions']);
        $this->assertCount(1, $this->storedFor(7));
    }

    public function testLimitAndInvalidKeysAreRefused(): void
    {
        foreach (['core.thumbnail', 'core.download', 'core.titleDescription'] as $key) {
            $this->assertFalse($this->pin($key)['error']);
        }
        $limit = $this->pin('CustomizeUser.sourceFiles');
        $this->assertTrue($limit['error']);
        $this->assertTrue($limit['limitReached']);
        $this->assertSame(['core.thumbnail', 'core.download', 'core.titleDescription'], $limit['actions']);
        $writes = $this->state()['writes'];
        foreach (['Custom Thumbnail', '<b>x</b>.y', ''] as $key) {
            $this->assertTrue($this->pin($key)['error'], $key);
        }
        $this->assertTrue($this->request(['data' => ['operation' => 'pin', 'pinKey' => ['core.x'], 'users_id' => 7, 'globalToken' => 'valid-token']])['error']);
        $this->assertSame($writes, $this->state()['writes']);
        $this->assertSame([], $this->pin('', 7, null, 'restore')['actions']);
    }

    public function testEndpointSourceKeepsTheChecksOutsideTheTryBlock(): void
    {
        $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/objects/videosManagerPinnedActions.json.php'));
        $try = strpos($source, 'try {');
        foreach (["if (!User::isLogged()) {\n    forbiddenPage(", "if (!User::canUpload(true)) {\n    forbiddenPage(", 'forbidIfNotPost();', 'forbidIfInvalidToken();'] as $check) {
            $this->assertNotFalse(strpos($source, $check), $check);
            $this->assertLessThan($try, strpos($source, $check), $check);
        }
        $this->assertStringContainsString('VideoManagerPinnedActions::update(User::getId(), $operation, $key)', $source);
        $this->assertSame(1, substr_count($source, "\$_POST['users_id']"), 'users_id is only compared with the session');
    }
}
