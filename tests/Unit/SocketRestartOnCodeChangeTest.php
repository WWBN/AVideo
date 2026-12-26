<?php

namespace Tests\Unit\SocketRestartOnCodeChange;

use PHPUnit\Framework\TestCase;

function hrtime($asNumber)
{
    return Clock::$seconds * 1000000000;
}

function md5_file($file)
{
    Clock::$reads++;
    return Clock::$unreadable ? false : \md5_file($file);
}

class Clock
{
    public static $seconds;
    public static $reads;
    public static $unreadable;
}

class SocketRestartOnCodeChangeTest extends TestCase
{
    private const PLUGIN = APP_ROOT . '/plugin/YPTSocket/';
    private $root;

    protected function setUp(): void
    {
        Clock::$seconds = Clock::$reads = 0;
        Clock::$unreadable = false;
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/avideo-socket-code-' . bin2hex(random_bytes(6)) . '/';
        foreach (['plugin/YPTSocket', 'objects', 'videos'] as $dir) {
            mkdir($this->root . $dir, 0777, true);
        }
        foreach (['plugin/YPTSocket/functions.php', 'plugin/YPTSocket/worker.php', 'objects/functions.php', 'objects/functionsSecurity.php', 'objects/video.php'] as $file) {
            file_put_contents($this->root . $file, '<?php // v1');
        }
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    private function watcher()
    {
        if (!class_exists(YPTSocketCodeWatcher::class, false)) {
            $source = file_get_contents(self::PLUGIN . 'YPTSocketCodeWatcher.php');
            eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, 5));
        }
        return new YPTSocketCodeWatcher($this->root);
    }

    private function tick($watcher)
    {
        Clock::$seconds += 30;
        return $watcher->hasChanged();
    }

    public function testOnlyStableContentChangesRecycleAndRespawnStartsFresh()
    {
        foreach (['objects/functions.php', 'objects/functionsSecurity.php', 'plugin/YPTSocket/functions.php', 'plugin/YPTSocket/worker.php'] as $file) {
            $watcher = $this->watcher();
            $path = $this->root . $file;
            file_put_contents($path, '<?php // v2');
            $this->assertFalse($this->tick($watcher));
            file_put_contents($path, '<?php // v3');
            $this->assertFalse($this->tick($watcher));
            $this->assertTrue($this->tick($watcher), $file);
            $watcher = $this->watcher();
            $this->assertFalse($this->tick($watcher));
            $this->assertFalse($this->tick($watcher));
        }
    }

    public function testNoPerRequestHashingOrRestartOnTouchUnrelatedFileOrRollback()
    {
        $watcher = $this->watcher();
        $this->assertSame(4, Clock::$reads);
        touch($this->root . 'objects/functions.php', 1000);
        file_put_contents($this->root . 'objects/video.php', 'unrelated');
        file_put_contents($this->root . 'plugin/YPTSocket/.draft.php', 'hidden editor file');
        Clock::$seconds += 29;
        for ($i = 0; $i < 1000; ++$i) {
            if ($watcher->hasChanged()) {
                $this->fail('A throttled request cannot confirm an update');
            }
        }
        $this->assertSame(4, Clock::$reads);
        $this->assertFalse($this->tick($watcher));
        $this->assertFalse($this->tick($watcher));
        $path = $this->root . 'objects/functionsNew.php';
        file_put_contents($path, '<?php');
        $this->assertFalse($this->tick($watcher));
        unlink($path);
        $this->assertFalse($this->tick($watcher));
        file_put_contents($path, '<?php');
        $this->assertFalse($this->tick($watcher));
        $this->assertTrue($this->tick($watcher));
        $watcher = $this->watcher();
        unlink($path);
        $this->assertFalse($this->tick($watcher));
        $this->assertTrue($this->tick($watcher));
    }

    public function testInstallationPathIsLiteralEvenWithGlobCharacters()
    {
        $literal = rtrim($this->root, '/') . '[stage]/';
        rename(rtrim($this->root, '/'), rtrim($literal, '/'));
        $this->root = $literal;
        $watcher = $this->watcher();
        $this->assertSame(4, Clock::$reads);
        file_put_contents($this->root . 'objects/functions.php', '<?php // updated');
        $this->assertFalse($this->tick($watcher));
        $this->assertTrue($this->tick($watcher));
    }

    public function testFailedReadsNeverCountAsStableSnapshots()
    {
        $watcher = $this->watcher();
        file_put_contents($this->root . 'objects/functions.php', '<?php // changed');
        $this->assertFalse($this->tick($watcher));
        Clock::$unreadable = true;
        $this->assertFalse($this->tick($watcher));
        $this->assertFalse($this->tick($watcher));
        Clock::$unreadable = false;
        $this->assertFalse($this->tick($watcher));
        $this->assertTrue($this->tick($watcher));
    }

    public function testUnreadableStartupWaitsForTwoSuccessfulScansAndThenRecoversOnce()
    {
        Clock::$unreadable = true;
        $watcher = $this->watcher();
        $this->assertFalse($this->tick($watcher));
        $this->assertFalse($this->tick($watcher));
        Clock::$unreadable = false;
        $this->assertFalse($this->tick($watcher));
        $this->assertTrue($this->tick($watcher));
        $replacement = $this->watcher();
        $this->assertFalse($this->tick($replacement));
        $this->assertFalse($this->tick($replacement));
    }

    private function installFastWatcher($plugin)
    {
        // Accelerate only the clock interval in the isolated copy.
        $source = file_get_contents(self::PLUGIN . 'YPTSocketCodeWatcher.php');
        file_put_contents($plugin . 'YPTSocketCodeWatcher.php', str_replace('CHECK_INTERVAL = 30;', 'CHECK_INTERVAL = 0;', $source));
    }

    public static function workerScenarios()
    {
        return [
            'AVideo-Socket 61 and 62 flush before retiring' => [['1789173863680-1', '1789173863680-2'], false, false],
            'Node socket requests omit headers' => [['1-1', '1-2'], false, false, false, 'no-headers'],
            'native pipe drains a queued request' => [['1-1', '1-2', '1-3'], false, false],
            'protocol 2 retires before reading the queued request' => [['1-1', '1-2', '1-3'], true, false, false, 'retire'],
            'protocol 2 retires on the native pipe' => [['1-1', '1-2', '1-3'], false, false, false, 'retire'],
            'last request selects protocol 1 drain' => [['1-1', '1-2', '1-3'], true, false, false, 'drain'],
            'digit-only ids never retire even with protocol 2' => [['1', '2', '3'], false, false, true, 'digits'],
            'action TypeError does not stop the worker' => [['1', '2'], false, true, false, 'throwable'],
            'error inside an output buffer does not hold back replies' => [['1', '2', '3'], false, false, true, 'throwable'],
            'bootstrap buffer and action state stay isolated' => [['1', '2', '3'], false, false, true, 'bootstrap'],
            'throwing bootstrap handler does not stop startup' => [['1', '2'], false, false, true, 'bootstrap-handler'],
            'cleanable locked bootstrap content is discarded' => [['1-1', '1-2', '1-3'], false, false, false, 'bootstrap-locked'],
            'non-removable buffer cannot delay replies or contaminate templates' => [['1', '2', '3'], false, false, true, 'locked'],
            'output handler failure does not kill the worker' => [['1', '2'], false, false, true, 'handler'],
            'retirement is the final line even with shutdown output' => [['1-1', '1-2', '1-3'], false, false, false, 'shutdown'],
            'exception keeps its message' => [['1', '2'], false, true, false, 'exception'],
            'plugin API errors are generic' => [['1', '2'], false, true, false, 'api-error'],
            'plugin API exceptions keep their message' => [['1', '2'], false, true, false, 'api-exception'],
            'native pipe does not block on a partial request' => [['1-1', '1-2'], false, false, false, 'partial'],
            'busy queue cannot prevent retirement' => [['1-1', '1-2', '1-3'], true, false],
            'invalid request during drain' => [['1-1', '1-2', null], true, false],
            'parent closed stdin' => [[], false, true],
            'partial line cannot stall retirement' => [['1-1', '1-2'], true, false, false, 'partial'],
            'split line is answered once' => [['1-1', '1-2', '1-3'], true, false, false, 'split'],
            'temporary read failure is not EOF' => [['1', '2'], false, true, false, 'interrupted'],
            'near misses do not enable retirement' => [['1-2x', "1-2\n", '-2', '3-', 123], false, false, true],
            'parent that never respawns keeps its worker' => [['1789173863680', '1789173863681', '1789173863682'], false, false, true],
        ];
    }

    /** @dataProvider workerScenarios */
    public function testWorkerFlushesRepliesAndExitsWithoutAnExitCommand($ids, $busy, $closeInput, $staysAlive = false, $scenario = '')
    {
        $plugin = $this->root . 'plugin/YPTSocket/';
        $worker = file_get_contents(self::PLUGIN . 'worker.php');
        if ($busy || $scenario === 'interrupted') {
            // Even on Windows, simulate a Unix pipe and a slow last request.
            $worker = str_replace('<?php', <<<'PHP'
<?php
namespace BusyWorker;
use YPTSocketCodeWatcher;
const PHP_OS_FAMILY = 'Linux';
function stream_select($read, $write, $except, $seconds, $micros) {
    static $polls = 0;
    // The next fragment arrives after 100 ms, within the 400 ms left to drain.
    if (++$polls === 2 && $GLOBALS['argv'][1] === 'split') {
        return $micros >= 100000 && $micros <= 400000 ? 1 : 0;
    }
    return 1;
}
function hrtime($asNumber) {
    static $now = 0;
    return $now += ($GLOBALS['argv'][1] === 'split' ? 600000000 : 2000000000);
}
function stream_set_blocking($stream, $blocking) {
    $GLOBALS['blocking'] = $blocking;
    return true;
}
function fwrite($stream, $line) {
    // Force short writes for startup, both replies and the final notice.
    return \fwrite($stream, $line, 7);
}
function fgets($stream) {
    static $reads = 0;
    $scenario = $GLOBALS['argv'][1];
    ++$reads;
    if ($scenario === 'retire' && $reads > 2) {
        throw new \RuntimeException('Worker read beyond the retirement point');
    }
    if ($reads === 1 && $scenario === 'interrupted') {
        return false;
    }
    if ($reads === 3 && in_array($scenario, ['partial', 'split'], true) && !$GLOBALS['blocking']) {
        // Model a pipe that only has the first bytes of a line available.
        return \fgets($stream, 5);
    }
    return \fgets($stream);
}
PHP, $worker);
        }
        file_put_contents($plugin . 'worker.php', $worker);
        $this->installFastWatcher($plugin);
        if (in_array($scenario, ['bootstrap', 'locked'], true)) {
            // Keep the real output helpers, leaving getSystemAPIs() to the fixture below.
            $helpers = file_get_contents(APP_ROOT . '/objects/functionsPHP.php');
            file_put_contents($this->root . 'objects/functionsPHP.php', substr($helpers, 0, strpos($helpers, 'function getSystemAPIs(')));
            copy(APP_ROOT . '/objects/functionsFile.php', $this->root . 'objects/functionsFile.php');
            file_put_contents($this->root . 'template.php', 'rendered');
        }
        file_put_contents($this->root . 'videos/configuration.php', <<<'PHP'
<?php
$global['systemRootPath'] = dirname(__DIR__) . '/';
ini_set('display_errors', '1');
error_reporting(E_ALL);
function _error_log($message) { file_put_contents(dirname(__DIR__) . '/worker.log', $message . PHP_EOL, FILE_APPEND); }
if (in_array($argv[1], ['bootstrap', 'locked'], true)) {
    require $global['systemRootPath'] . 'objects/functionsPHP.php';
    require $global['systemRootPath'] . 'objects/functionsFile.php';
    $advancedCustom = $advancedCustomUser = new stdClass();
}
if ($argv[1] === 'bootstrap') {
    ob_start();
    ob_start();
}
if ($argv[1] === 'bootstrap-handler') {
    ob_start(function () { throw new TypeError('bootstrap handler failed'); });
    echo 'unexpected bootstrap output';
    ob_start();
}
if ($argv[1] === 'bootstrap-locked') {
    ob_start(null, 0, PHP_OUTPUT_HANDLER_CLEANABLE);
    echo 'unexpected bootstrap output';
    ob_start();
}
if ($argv[1] === 'shutdown') {
    // PHP flushes every buffer that is still open after the shutdown functions.
    ob_start();
    echo 'unexpected bootstrap output';
    ob_start();
    register_shutdown_function(function () { ob_end_flush(); });
    register_shutdown_function(function () { echo 'unexpected shutdown output'; });
}
function getDecryptedInfo($token) {
    if ($token === 'bootstrap') {
        static $startLevel;
        $startLevel ??= ob_get_level();
        if (ob_get_level() !== $startLevel || ob_get_level() < 1 || isset($_REQUEST['APISecret'])) {
            throw new RuntimeException('Leaked action state');
        }
        $html = getIncludeFileContent(dirname(__DIR__) . '/template.php');
        ob_start();
        echo 'unused';
        $_REQUEST['APISecret'] = 'fixture';
        return $html;
    }
    if ($token === 'exception') {
        throw new RuntimeException('expected detail');
    }
    if ($token === 'locked') {
        ob_start(null, 0, 0);
    } elseif ($token === 'handler') {
        ob_start(function () { throw new TypeError('handler failed'); });
    } else {
        ob_start();
    }
    echo 'partial output';
    ob_start();
    throw new TypeError('private detail');
}
class AVideoPlugin {
    static function loadPluginIfEnabled($name) { return new self(); }
    function run() {
        if ($GLOBALS['argv'][1] === 'api-exception') {
            throw new RuntimeException('expected detail');
        }
        throw new TypeError('private detail');
    }
}
function getSystemAPIs() {
    file_put_contents(dirname(__DIR__) . '/objects/functions.php', '<?php // updated');
    if (str_starts_with($GLOBALS['argv'][1], 'api-')) {
        return ['plugins' => ['test' => ['run' => true]]];
    }
    return ['plugins' => ['test']];
}
PHP);
        $process = proc_open([PHP_BINARY, $plugin . 'worker.php', $scenario], [
            ['pipe', 'r'], ['file', $this->root . 'stdout', 'w'], ['file', $this->root . 'stderr', 'w'],
        ], $pipes);
        $this->assertIsResource($process);
        try {
            foreach ($ids as $i => $id) {
                $request = ['id' => $id, 'action' => 'APIList'];
                if (in_array($scenario, ['retire', 'digits', 'drain', 'shutdown', 'bootstrap-locked'], true)) {
                    $request['workerProtocol'] = $scenario === 'drain' && $i > 0 ? 1 : 2;
                }
                if ($scenario === 'bootstrap' || $scenario === 'locked' || ($i === 0 && in_array($scenario, ['throwable', 'handler', 'exception'], true))) {
                    $request['action'] = 'getDecryptedInfo';
                    $request['token'] = $i === 0 ? $scenario : 'bootstrap';
                }
                if (str_starts_with($scenario, 'api-') && $i === 0) {
                    $request = ['id' => $id, 'action' => 'API', 'plugin' => 'test', 'method' => 'run', 'params' => ''];
                }
                if ($scenario !== 'no-headers') {
                    $request['headers'] = [];
                }
                fwrite($pipes[0], json_encode($request) . "\n");
            }
            if ($scenario === 'partial') {
                fwrite($pipes[0], '{"id');
            }
            if ($closeInput) {
                fclose($pipes[0]);
            }
            if ($staysAlive) {
                $deadline = microtime(true) + 3;
                while (count(file($this->root . 'stdout')) < 1 + count($ids) && microtime(true) < $deadline) {
                    usleep(10000);
                }
                usleep(300000);
                $this->assertTrue(proc_get_status($process)['running'], 'Nothing would replace this worker');
                $this->assertCount(1 + count($ids), file($this->root . 'stdout'), 'Replies must arrive before EOF');
                fclose($pipes[0]);
            }
            $deadline = microtime(true) + 3;
            while (($status = proc_get_status($process))['running'] && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFalse($status['running'], 'Worker did not retire');
            $this->assertSame(0, $status['exitcode'], file_get_contents($this->root . 'stderr'));
            $lines = file($this->root . 'stdout', FILE_IGNORE_NEW_LINES);
            $this->assertSame('{"error":false,"msg":"PHP Worker started","response":null}', $lines[0]);
            if (in_array($scenario, ['retire', 'shutdown', 'bootstrap-locked'], true)) {
                $this->assertSame('{"id":null,"error":false,"msg":"Worker retiring","retiring":true,"response":null}', array_pop($lines));
                array_pop($ids); // Node will retry the unanswered third request.
            }
            $this->assertCount(1 + count($ids), $lines);
            foreach ($ids as $i => $id) {
                $reply = json_decode($lines[$i + 1], true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame($id, $reply['id']);
                if ($i === 0 && in_array($scenario, ['throwable', 'locked', 'handler', 'exception', 'api-error', 'api-exception'], true)) {
                    $this->assertTrue($reply['error']);
                    $this->assertNull($reply['response']);
                    $this->assertSame(match ($scenario) {
                        'exception' => 'Internal Server Error: expected detail',
                        'api-exception' => 'expected detail',
                        default => 'Internal Server Error',
                    }, $reply['msg']);
                    // The reply hides an Error, so the private log is the only place that can explain it.
                    $this->assertSame(!str_contains($scenario, 'exception'),
                        str_contains((string) @file_get_contents($this->root . 'worker.log'), 'TypeError: '));
                    continue;
                }
                $this->assertSame($id === null, $reply['error']);
                $expected = match ($scenario) {
                    'bootstrap', 'locked' => 'rendered',
                    'api-error', 'api-exception' => ['test' => ['run' => true]],
                    default => ['test'],
                };
                $this->assertSame($id === null ? null : $expected, $reply['response']);
            }
        } finally {
            if (is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
        }
    }

    /** A site that saved socketIO=false for the removed PHP (Ratchet) server must run the Node server. */
    public function testASavedSocketIOOptionCannotSelectARemovedServer()
    {
        $plugin = $this->root . 'plugin/YPTSocket/';
        foreach (['server.php', 'YPTSocket.php', 'functions.php'] as $file) {
            copy(self::PLUGIN . $file, $plugin . $file);
        }
        file_put_contents($plugin . 'server.node.php', '<?php echo "node server";');
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($plugin . 'server.php') . ' 2>&1', $output, $exitCode);
        $this->assertSame([0, ['node server']], [$exitCode, $output]);

        // The parent merges the saved values over the defaults, as PluginAbstract::getDataObject() does.
        file_put_contents($this->root . 'plugin/Plugin.abstract.php', <<<'PHP'
<?php
class PluginAbstract {
    static function addDataObjectHelper(...$args) {}
    function getDataObject() {
        $saved = ['socketIO' => false, 'forceNonSecure' => true, 'allow_self_signed' => true, 'port' => '2096'];
        return (object) array_merge((array) $this->getEmptyDataObject(), $saved);
    }
}
PHP);
        $script = $this->root . 'settings.php';
        file_put_contents($script, <<<'PHP'
<?php
$global = ['systemRootPath' => __DIR__ . '/', 'webSiteRootURL' => 'https://example.test/'];
require __DIR__ . '/plugin/YPTSocket/YPTSocket.php';
$plugin = new YPTSocket();
echo json_encode(['settings' => $plugin->getDataObject(), 'defaults' => $plugin->getEmptyDataObject(), 'head' => $plugin->getHeadCode()]);
PHP);
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $json, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $json));
        $result = json_decode(implode("\n", $json), true, 512, JSON_THROW_ON_ERROR);
        foreach (['socketIO', 'forceNonSecure', 'allow_self_signed'] as $name) {
            $this->assertArrayNotHasKey($name, $result['settings']);
            $this->assertArrayNotHasKey($name, $result['defaults']);
        }
        $this->assertSame('2096', $result['settings']['port'], 'other saved settings are kept');
        $this->assertSame('<script>const useSocketIO = 1;</script>', $result['head']);
    }

    public static function updateCheckScenarios()
    {
        return [
            'GitHub unreachable' => ['offline', true, true],
            'invalid answer' => ['invalid', true, true],
            'same version' => ['same', true, true],
            'unreachable and nothing installed' => ['offline', false, false],
        ];
    }

    /**
     * stopServer.php kills the running server before server.php starts, so a failed update check must start the
     * installed binary instead of leaving the site without a socket server.
     *
     * @dataProvider updateCheckScenarios
     */
    public function testAFailedUpdateCheckStartsTheInstalledServer($remote, $installed, $starts)
    {
        $plugin = $this->root . 'plugin/YPTSocket/';
        // Run the real script, replacing only the network and the processes it would start or kill.
        $stubs = <<<'PHP'
<?php
namespace OfflineStart;
function curl_exec($ch) {
    return ['offline' => false, 'invalid' => '<html>', 'same' => '{"version":64}'][$GLOBALS['argv'][1]];
}
function curl_getinfo($ch, $option) { return $GLOBALS['argv'][1] === 'offline' ? 0 : 200; }
function file_get_contents($file, ...$args) {
    return str_starts_with($file, 'https:') ? false : \file_get_contents($file);
}
function exec($command, &$output = null) { $output = []; }
function shell_exec($command) { return ''; }
function passthru($command) { echo 'STARTED ' . $command; }
PHP;
        $source = str_replace('<?php', $stubs, file_get_contents(self::PLUGIN . 'server.node.php'));
        file_put_contents($plugin . 'server.node.php', $source);
        file_put_contents($this->root . 'videos/configuration.php', '<?php ob_start(); function isCommandLineInterface() { return true; }');
        if ($installed) {
            mkdir($plugin . 'nodeSocket');
            file_put_contents($plugin . 'nodeSocket/yptsocket', 'installed binary');
            file_put_contents($plugin . 'nodeSocket/build-info.json', '{"version":64}');
        }
        \exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($plugin . 'server.node.php') . ' ' . $remote . ' 2>&1', $output);
        $output = implode("\n", $output);
        $this->assertSame($starts, str_contains($output, 'STARTED '), $output);
        if ($installed) {
            $this->assertSame('installed binary', file_get_contents($plugin . 'nodeSocket/yptsocket'));
            $this->assertSame('{"version":64}', file_get_contents($plugin . 'nodeSocket/build-info.json'));
        }
    }

    public function testMobileSettingsDoNotDependOnRemovedOptions()
    {
        foreach (['MobileManager', 'MobileYPT'] as $plugin) {
            $source = file_get_contents(APP_ROOT . "/plugin/$plugin/getConfiguration.json.php");
            $this->assertDoesNotMatchRegularExpression('/\b(socketIO|forceNonSecure|allow_self_signed)\b/', $source, $plugin);
            $this->assertStringContainsString("'server_crt_file', 'server_key_file'", $source);
        }
    }

    /** The rules must not send a reviewer to a message filter that was deleted with the PHP server. */
    public function testAgentRulesDoNotNameTheRemovedMessageFilter()
    {
        $this->assertStringNotContainsString('removeAutoEvalCodeOnHTMLRecursive', file_get_contents(APP_ROOT . '/.github/copilot-instructions.md'));
    }

    public function testLiveImageDoesNotBuildRemovedSocketScript()
    {
        $source = file_get_contents(APP_ROOT . '/plugin/Live/getImage.php');
        $this->assertStringNotContainsString('autoEvalCodeOnHTML', $source);
        $this->assertStringContainsString('ObjectYPT::setCache($name, $content)', $source);
    }

    public function testDiagnosticChecksTheSocketPortAndListensBeforeAnImmediateReadyEvent()
    {
        // Run the diagnostic after its nc/nslookup checks. Keep the real ElephantIO engine options.
        $source = file_get_contents(self::PLUGIN . 'test.php');
        $start = strpos($source, 'checkSSL($address');
        $this->assertNotFalse($start);
        $source = substr($source, $start);
        $fixture = <<<'PHP'
namespace SocketDiagnostic;
use ElephantIO\Engine\SocketIO\Version3X;
class SocketMessageType { const TESTING = 'TESTING'; }
class Client {
    public function __construct($engine) { echo 'transport=' . $engine->getOptions()->transport . PHP_EOL; }
    public function connect() {}
    public function isConnected() { return true; }
    public static $mode = 'current';
    public static $seconds = 0;
    private $probe;
    public function drain($timeout) {
        self::$seconds += $timeout;
        if (self::$mode === 'current') {
            return (object) ['event' => 'yptReady'];
        }
        if (self::$mode === 'rejected') {
            return (object) ['event' => 'error'];
        }
        if (!$this->probe) {
            return null;
        }
        if (self::$mode === 'wrong-echo') {
            return (object) ['event' => 'message', 'data' => ['type' => 'TESTING', 'msg' => 'unrelated']];
        }
        if (self::$mode === 'busy') {
            return (object) ['event' => 'message', 'data' => ['type' => 'MSG_BATCH']];
        }
        return (object) ['event' => 'message', 'data' => $this->probe];
    }
    public function emit($event, $args) {
        $probe = json_decode($args[0], true, 512, JSON_THROW_ON_ERROR);
        if ($event !== 'message' || $probe['type'] !== 'TESTING' || $probe['webSocketToken'] !== 'fixture') {
            throw new \RuntimeException('Expected a token-authenticated echo only');
        }
        $this->probe = $probe;
    }
    public function disconnect() {}
}
function hrtime($asNumber) { return Client::$seconds * 1000000000; }
function getEncryptedInfo(...$args) { return 'fixture'; }
function curl_init() { return new \ArrayObject(); }
function curl_setopt($ch, $option, $value) { $ch[$option] = $value; }
function curl_exec($ch) {
    // The HTTPS listener has no HTTP handler for /, so HEAD / never finishes.
    if (empty($ch[CURLOPT_CONNECT_ONLY]) || ($ch[CURLOPT_TIMEOUT] ?? 0) <= 0) {
        throw new \RuntimeException('Expected a bounded TLS handshake without an HTTP request');
    }
    if ($ch[CURLOPT_SSL_VERIFYPEER] && $ch[CURLOPT_SSL_VERIFYHOST] === 2) {
        echo 'probe=' . $ch[CURLOPT_URL] . PHP_EOL;
    }
    return true;
}
function curl_close($ch) {}
function ob_flush() {}
$address = 'example.test';
$port = 2096;
PHP;
        ob_start();
        try {
            eval($fixture . "\n" . $source);
        } finally {
            $output = ob_get_clean();
        }
        $this->assertSame(3, substr_count($output, 'transport=websocket'), $output);
        $this->assertStringContainsString('probe=https://example.test:2096', $output);
        $this->assertStringContainsString('probe=https://127.0.0.1:2096', $output);
        $this->assertSame(3, substr_count($output, 'CONNECTION SUCCESS'), $output);

        // Node 57 accepts the token without yptReady. Its TESTING echo proves acceptance, a broadcast does not.
        foreach (['legacy' => 2, 'busy' => 10, 'wrong-echo' => 10, 'rejected' => 1] as $mode => $seconds) {
            \SocketDiagnostic\Client::$mode = $mode;
            \SocketDiagnostic\Client::$seconds = 0;
            ob_start();
            try {
                \SocketDiagnostic\_test_connection('example.test', 2096);
            } finally {
                $output = ob_get_clean();
            }
            $this->assertStringContainsString($mode === 'legacy' ? 'CONNECTION SUCCESS' : 'CONNECTION FAIL', $output, $mode);
            $this->assertSame($seconds, \SocketDiagnostic\Client::$seconds, $mode);
        }
    }

    public function testSchedulerDoesNotRecycleTheListenerAndSendersDoNotWatch()
    {
        $plugin = file_get_contents(self::PLUGIN . 'YPTSocket.php');
        $this->assertStringNotContainsString('restartIfCodeIsOutdated', $plugin);
        $this->assertStringNotContainsString('YPTSocketCode.lock', $plugin);
        foreach (['send.json.php', 'functions.php', 'YPTSocket.php', 'server.node.php'] as $file) {
            $this->assertStringNotContainsString('YPTSocketCodeWatcher', file_get_contents(self::PLUGIN . $file));
        }
    }
}
