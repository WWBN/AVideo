<?php

namespace Tests\Security\LiveRecordingCommandArgument;

use PHPUnit\Framework\TestCase;

function get_php() { return escapeshellarg(PHP_BINARY); }
function outputAndContinueInBackground() {}
function _error_log(...$args) {}
function isWindowsServer() { return LiveRecordingCommandArgumentTest::$windowsServer; }
function execAsync($command)
{
    exec($command . ' 2>&1', $output);
    return implode("\n", $output);
}

/** Runs the real Live::controlRecordingAsync() command with a script that prints the arguments it receives. */
class LiveRecordingCommandArgumentTest extends TestCase
{
    public static $windowsServer = false;
    private $root;

    protected function setUp(): void
    {
        if (!class_exists(__NAMESPACE__ . '\\LiveCommand', false)) {
            $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/Live.php'));
            self::assertSame(1, preg_match('/public static function controlRecordingAsync\(.*?\n    }\n/s', $source, $match));
            eval('namespace ' . __NAMESPACE__ . '; class LiveCommand { ' . $match[0]
                . ' public static function controlRecording(...$args) { return $args; } }');
        }
        self::$windowsServer = false;
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/' . uniqid('liveRecordingCommand') . '/';
        mkdir($this->root . 'plugin/Live', 0700, true);
        file_put_contents($this->root . 'plugin/Live/controlRecording.php', '<?php echo json_encode(array_slice($argv, 1));');
        $GLOBALS['global']['systemRootPath'] = $this->root;
    }

    protected function tearDown(): void
    {
        unlink($this->root . 'plugin/Live/controlRecording.php');
        rmdir($this->root . 'plugin/Live');
        rmdir($this->root . 'plugin');
        rmdir($this->root);
    }

    /** @dataProvider publishedNames */
    public function testThePublishedNameStaysOneArgument($key)
    {
        self::assertSame(json_encode([$key, '3', '1']), LiveCommand::controlRecordingAsync($key, 3));
        self::assertSame(json_encode([$key, '3', '']), LiveCommand::controlRecordingAsync($key, 3, false));
    }

    /** cmd.exe does not keep the escaped arguments: no command is built there. */
    public function testWindowsRecordsWithoutACommand()
    {
        self::$windowsServer = true;
        self::assertSame(["abc123-Ann's | cam", 3, true], LiveCommand::controlRecordingAsync("abc123-Ann's | cam", 3));
        self::assertSame(['abc123', 3, false], LiveCommand::controlRecordingAsync('abc123', 3, false));
    }

    /**
     * Runs the adaptive block of saveDVR.json.php on a copied directory named after the published stream.
     * @dataProvider publishedNames
     */
    public function testTheAdaptiveDvrDirectoryStaysOneArgument($key)
    {
        $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/standAloneFiles/saveDVR.json.php'));
        self::assertSame(1, preg_match('/^    \$dir = \$tmpDVRDir \..*?^    }\n(?=}\n)/ms', $source, $match));
        $tmpDVRDir = $this->root . 'dvr';
        $howManySegments = 0;
        $streamDir = "{$tmpDVRDir}/{$key}_low";
        mkdir($streamDir, 0700, true);
        file_put_contents("{$streamDir}/index.m3u8", "#EXTM3U\n");
        $commands = [];
        $run = function ($command, &$output, &$return_var) use (&$commands) {
            $commands[] = $command;
            $return_var = 0;
            if (PHP_OS_FAMILY !== 'Windows') {
                exec($command . ' 2>&1', $output, $return_var);
            }
        };
        $errorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        try {
            eval(str_replace('exec(', '$run(', $match[0]));
            $playlist = file_get_contents("{$streamDir}/index.m3u8");
        } finally {
            ini_set('error_log', (string) $errorLog);
            unlink("{$streamDir}/index.m3u8");
            rmdir($streamDir);
            rmdir($tmpDVRDir);
        }

        $indexFile = $tmpDVRDir . DIRECTORY_SEPARATOR . "{$key}_low" . DIRECTORY_SEPARATOR . 'index.m3u8';
        self::assertCount(1, $commands);
        self::assertStringEndsWith(' >> ' . escapeshellarg($indexFile), $commands[0]);
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertStringContainsString('#EXT-X-ENDLIST', $playlist);
        }
    }

    public function publishedNames(): array
    {
        return [
            'key' => ['abc123'],
            'live index' => ['abc123-2'],
            'playlist' => ['abc123-ps-7'],
            'rebroadcast' => ['abc123-RB-15-1'],
            'space' => ['abc123-Main stage'],
            'apostrophe' => ["abc123-Ann's cam"],
            'two apostrophes and a separator' => ["abc123-Ann's; Bob's"],
        ];
    }
}
