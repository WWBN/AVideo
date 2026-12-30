<?php

namespace Tests\Security\AiCutVideoTimeShellArgumentFixtures;

// GHSA-p66m-wf2r-6xq3: the AI cut start/end times become part of a new video filename, which later
// reaches shell commands. Production code is extracted and run against in-memory stand-ins; nothing
// here loads the site configuration or runs a real command.

class State
{
    public static $commands = [];
    public static $shellCommands = [];
    public static $asyncCommands = [];
    public static $tmpCache = '{"mp4":[]}';
    public static $tmpModified = 1;
    public static $cacheWrites = [];
    public static $pathLookups = [];
    public static $videosDir = '/var/www/videos/';
    public static $workerDir = '/var/www/objects';
    public static $saved = [];
    public static $schedulerJson = '';
    public static $schedulerStatuses = [];
    public static $videoLightCalls = [];
    public static $newVideoFilenames = [];
    public static $sources = [];
    public static $windows = false;
    public static $requestOk = true;

    public static function reset()
    {
        self::$commands = [];
        self::$shellCommands = [];
        self::$asyncCommands = [];
        self::$tmpCache = '{"mp4":[]}';
        self::$tmpModified = 1;
        self::$cacheWrites = [];
        self::$pathLookups = [];
        self::$videosDir = '/var/www/videos/';
        self::$workerDir = '/var/www/objects';
        self::$saved = [];
        self::$schedulerJson = '';
        self::$schedulerStatuses = [];
        self::$videoLightCalls = [];
        self::$newVideoFilenames = [];
        self::$sources = [];
        self::$windows = false;
        self::$requestOk = true;
    }
}

class Forbidden extends \RuntimeException {}

// the endpoint runs inside this namespace, where its unqualified "new stdClass()" resolves here
class stdClass extends \stdClass {}

class AVideoLog
{
    public static $ERROR = 'error';
    public static $WARNING = 'warning';
    public static $SECURITY = 'security';
}

class User
{
    public static function getId() { return 2; }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return true; }
    public static function getDataObjectIfEnabled($name) { return new \stdClass(); }
    public static function onUploadIsDone($id) {}
    public static function afterNewVideo($id) {}
}

class Ai_scheduler
{
    public static $statusActive = 'a';
    public static $statusExecuted = 'e';
    public static $statusError = 'x';
    public static $typeCutVideo = 'cutVideo';
    private $json;
    private $status;

    public function __construct($id) { $this->json = State::$schedulerJson; }
    public function setAi_scheduler_type($type) {}
    public function setJson($json) { $this->json = json_encode($json); }
    public function getJson() { return $this->json; }
    public function setStatus($status) { $this->status = $status; }
    public function save()
    {
        State::$schedulerStatuses[] = $this->status;
        State::$saved[] = $this->json;
        return 1;
    }
}

class VideoCacheHandler
{
    public function __construct($filename, $id = 0, $x = false) {}
    public function getCache($suffix, $lifetime) { return ''; }
    public function setCache($videos) { State::$cacheWrites[] = $videos; }
}

// The shell argument tests capture the command before the queue adds its opaque ticket.
// The real queue and filesystem run in VideoPathsRefreshTest.
class VideoPathsRefresh
{
    public $file;
    public $stale;
    public function __construct(private $filename, private $includeS3)
    {
        $this->file = getVideosDir() . "permanentCache" . DIRECTORY_SEPARATOR . "getVideosPaths_{$filename}_" . (int)$includeS3 . ".tmp";
    }
    public function cached() { return null; }
    public function temporary()
    {
        $this->stale = time() - State::$tmpModified >= 600;
        return json_decode((string)State::$tmpCache, true);
    }
    public function enqueue($command) { execAsync($command); }
    public function rebuild($try, $force)
    {
        $paths = Video::_getVideosPaths($this->filename, $this->includeS3, $try);
        (new VideoCacheHandler($this->filename))->setCache($paths);
        State::$tmpCache = json_encode($paths);
        return $paths;
    }
}

class ObjectYPT
{
    public static function getLastUsedCacheInfo() { return []; }
}

function forbiddenPage($message, $log = false) { throw new Forbidden($message); }
function getVideos_id() { return intval($_REQUEST['videos_id'] ?? 0); }
function forbidIfIsUntrustedRequest($label = '') {}
function header($value) {}
function _error_log($message, $level = '') {}
function _json_decode($json) { return json_decode($json); }
function object_to_array($value) { return (array) $value; }
function isWindowsServer() { return State::$windows; }
function exec($command, &$output = null, &$code = null)
{
    State::$commands[] = $command;
    $output = ['4096	/dir'];
    $code = 0;
    return '';
}
function shell_exec($command)
{
    State::$shellCommands[] = $command;
    return '1920x1080';
}
function execAsync($command) { State::$asyncCommands[] = $command; }
function getSelfUserAgent() { return 'AVideoStreamer_test'; }
function make_path($path) {}
function getVideosURLOnly($filename, $x) { return State::$sources; }
function secondsToDuration($seconds) { return (string) $seconds; }
function getVideosDir() { return State::$videosDir; }
function getDeviceName($default) { return 'web'; }
function file_exists($path) { return State::$tmpCache !== null; }
function file_get_contents($path) { return State::$tmpCache; }
function file_put_contents($path, $data) { State::$tmpCache = $data; return strlen($data); }
function filemtime($path) { return State::$tmpModified; }
function sendSocketSuccessMessageToUsers_id($msg, $users_id) { return null; }

function extractBlock($file, $signature)
{
    $source = \file_get_contents($file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Missing code: ' . $signature);
    }
    $depth = 0;
    for ($i = strpos($source, '{', $start); $i < strlen($source); $i++) {
        if ($source[$i] === '{') {
            $depth++;
        } elseif ($source[$i] === '}' && --$depth === 0) {
            return substr($source, $start, $i - $start + 1);
        }
    }
    throw new \RuntimeException('Unclosed code: ' . $signature);
}

$root = dirname(__DIR__, 2);
eval('namespace ' . __NAMESPACE__ . '; '
    . extractBlock($root . '/objects/functions.php', 'function parseDurationToSeconds(')
    . extractBlock($root . '/objects/functions.php', 'function durationToSeconds(')
    . extractBlock($root . '/objects/functions.php', 'function calculateCenterCrop(')
    . extractBlock($root . '/objects/functionsFile.php', 'function foldersize(')
    . extractBlock($root . '/objects/functionsExec.php', 'function getDirSize(')
    . extractBlock($root . '/objects/functionsFFMPEG.php', 'function get_ffmpeg(')
    . extractBlock($root . '/objects/functionsFFMPEG.php', 'function get_ffprobe(')
    . extractBlock($root . '/objects/functionsFFMPEG.php', 'function removeUserAgentIfNotURL(')
    . extractBlock($root . '/objects/functionsFFMPEG.php', 'function cutVideoWithFFmpeg('));

// Control the worker directory independently of spaces or punctuation in the checkout path.
eval('namespace ' . __NAMESPACE__ . '; class Video {
    const ASPECT_RATIO_ORIGINAL = "";
    const ASPECT_RATIO_SQUARE = "1:1";
    const ASPECT_RATIO_VERTICAL = "9:16";
    const ASPECT_RATIO_HORIZONTAL = "16:9";
    public function __construct($title = "", $filename = "", $id = 0) { if ($filename !== "") { State::$newVideoFilenames[] = $filename; } }
    public static function canEdit($id) { return true; }
    public static function getVideoLight($id) { State::$videoLightCalls[] = $id; return ["filename" => "source_video"]; }
    public function setDescription($v) {}
    public function setUsers_id($v) {}
    public function setDuration_in_seconds($v) {}
    public function setDuration($v) {}
    public function save($a = false, $b = false) { return 0; }
    public static function _getVideosPaths($filename, $includeS3, $try) {
        State::$pathLookups[] = [$filename, $includeS3, $try];
        return State::$sources;
    }
    ' . str_replace('__DIR__', 'State::$workerDir', extractBlock($root . '/objects/video.php', 'public static function getVideosPaths(')) . '
}');

eval('namespace ' . __NAMESPACE__ . '; class AI {
    public static function canUseAI() { return true; }
    ' . extractBlock($root . '/plugin/AI/AI.php', 'static function getCutTimeInSeconds(') . '
    ' . extractBlock($root . '/plugin/AI/AI.php', 'function executeCutVideo(') . '
}');

// cutVideo.json.php without its configuration include; fails if the layout changes so no include is ever evaluated
$endpointSource = \file_get_contents($root . '/plugin/AI/cutVideo.json.php');
$endpointSource = str_replace("require_once '../../videos/configuration.php';", '', $endpointSource, $includeCount);
if ($includeCount !== 1 || strpos($endpointSource, '<?php') !== 0 || preg_match('/\b(require|include)(_once)?\b/i', $endpointSource)) {
    throw new \RuntimeException('Unexpected cutVideo.json.php layout');
}
$GLOBALS['aiCutVideoEndpointSource'] = 'namespace ' . __NAMESPACE__ . '; ' . substr($endpointSource, 5);
unset($root, $endpointSource, $includeCount);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\AiCutVideoTimeShellArgumentFixtures as F;

class AiCutVideoTimeShellArgumentTest extends TestCase
{
    private $request;

    protected function setUp(): void
    {
        F\State::reset();
        $this->request = $_REQUEST;
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->request;
    }

    private function postCut($start, $end)
    {
        $_REQUEST = ['videos_id' => 7, 'startTimeInSeconds' => $start, 'endTimeInSeconds' => $end, 'title' => 't', 'description' => 'd'];
        ob_start();
        try {
            eval($GLOBALS['aiCutVideoEndpointSource']);
        } finally {
            $output = ob_get_clean();
        }
        return json_decode($output);
    }

    public function testCutTimeAcceptsNumbersAndDurations()
    {
        $this->assertSame(10, F\AI::getCutTimeInSeconds('10'));
        $this->assertSame(10.5, F\AI::getCutTimeInSeconds('10.5'));
        $this->assertSame(0, F\AI::getCutTimeInSeconds('0'));
        $this->assertSame(42, F\AI::getCutTimeInSeconds(42));
        $this->assertSame(1.25, F\AI::getCutTimeInSeconds(1.25));
        $this->assertSame(90, F\AI::getCutTimeInSeconds('00:01:30'));
        $this->assertSame(90, F\AI::getCutTimeInSeconds('00:01:30.250'));
        $this->assertSame(3725, F\AI::getCutTimeInSeconds(' 01:02:05 '));
    }

    public function testCutTimeRefusesEverythingElse()
    {
        $values = ['', 'abc', '-1', -1, '1e3', 'NaN', '10;id', '10$(id)', '10|id', '00:01:30;id', '1 2', [], null, true, NAN, INF];
        foreach ($values as $value) {
            $this->assertFalse(F\AI::getCutTimeInSeconds($value), 'accepted ' . var_export($value, true));
        }
    }

    public function testEndpointStoresNormalizedNumbers()
    {
        $response = $this->postCut('30', '00:01:30');
        $this->assertSame(30, $response->startTimeInSeconds);
        $this->assertSame(90, $response->endTimeInSeconds);
        $this->assertCount(1, F\State::$saved);
        $saved = json_decode(F\State::$saved[0]);
        $this->assertSame(30, $saved->startTimeInSeconds);
        $this->assertSame(90, $saved->endTimeInSeconds);
    }

    public function testEndpointRefusesNonNumericTimesBeforeSaving()
    {
        foreach ([['10$(id)', '20'], ['10', '20;id'], ['abc', '20'], ['30', '20'], ['20', '20']] as $pair) {
            try {
                $this->postCut($pair[0], $pair[1]);
                $this->fail('accepted ' . json_encode($pair));
            } catch (F\Forbidden $e) {
                $this->assertSame('Invalid start or end time', $e->getMessage());
            }
            $this->assertSame([], F\State::$saved, 'saved ' . json_encode($pair));
        }
    }

    public function testEndpointRefusesTimesThatCollapseToTheSameFfmpegSecond()
    {
        try {
            $this->postCut('10.25', '10.75');
            $this->fail('FFmpeg would receive the same start and end second');
        } catch (F\Forbidden $e) {
            $this->assertSame('Invalid start or end time', $e->getMessage());
        }
        $this->assertSame([], F\State::$saved);
    }

    public function testFractionalCutAcrossASecondBoundaryKeepsBothValues()
    {
        $this->postCut('10.75', '11.25');
        F\State::$schedulerJson = F\State::$saved[0];
        $saved = json_decode(F\State::$schedulerJson);
        $this->assertSame(10.75, $saved->startTimeInSeconds);
        $this->assertSame(11.25, $saved->endTimeInSeconds);
        F\State::$sources = ['mp4' => ['url' => 'https://example.test/v.mp4']];
        (new F\AI())->executeCutVideo(['id' => 1]);
        $this->assertSame(['a', 'e'], F\State::$schedulerStatuses);
        $this->assertCount(1, F\State::$newVideoFilenames);
    }

    public function testEndpointRefusesOverflowBeforeSaving()
    {
        try {
            $this->postCut('0', str_repeat('9', 400));
            $this->fail('A non-finite end time cannot be stored as JSON');
        } catch (F\Forbidden $e) {
            $this->assertSame('Invalid start or end time', $e->getMessage());
        }
        $this->assertSame([], F\State::$saved);
    }

    public static function invalidStoredTimes()
    {
        return [
            'plain text' => ['1$(id)', '20'],
            'annotated start' => ['00:00:10 approx', '20'],
            'annotated end' => ['1', 'at 00:00:20'],
            'array' => [[10], '20'],
            'object' => ['1', (object) ['seconds' => 20]],
            'null time' => [null, '20'],
            'equal after conversion' => ['60', '00:01:00'],
            'equal after FFmpeg integer conversion' => [10.25, 10.75],
            'reversed' => ['00:01:00', '50'],
            'outside the integer range' => ['0', str_repeat('9', 30)],
            'duration outside the integer range' => ['0', str_repeat('9', 30) . ':00:00'],
        ];
    }

    /** @dataProvider invalidStoredTimes */
    public function testStoredJobWithInvalidTimesIsRefused($start, $end)
    {
        F\State::$schedulerJson = json_encode(['videos_id' => 7, 'startTimeInSeconds' => $start, 'endTimeInSeconds' => $end, 'users_id' => 2, 'title' => 't', 'description' => 'd', 'aspectRatio' => '']);
        F\State::$sources = ['mp4' => ['url' => 'https://example.test/v.mp4']];
        $ai = new F\AI();
        $this->assertFalse($ai->executeCutVideo(['id' => 3]));
        $this->assertSame(['e', 'x'], F\State::$schedulerStatuses);
        $this->assertSame([], F\State::$videoLightCalls);
        $this->assertSame([], F\State::$newVideoFilenames);
    }

    public function testStoredJobWithDurationsStillRuns()
    {
        F\State::$schedulerJson = json_encode(['videos_id' => 7, 'startTimeInSeconds' => '00:00:30', 'endTimeInSeconds' => '00:01:30', 'users_id' => 2, 'title' => 't', 'description' => 'd', 'aspectRatio' => '']);
        F\State::$sources = ['mp4' => ['url' => 'https://example.test/v.mp4']];
        $ai = new F\AI();
        $ai->executeCutVideo(['id' => 3]);
        $this->assertSame(['e'], F\State::$schedulerStatuses);
        $this->assertSame([7], F\State::$videoLightCalls);
        $this->assertCount(1, F\State::$newVideoFilenames);
        $this->assertMatchesRegularExpression('/^cut7_[0-9A-Za-z]+_3090$/', F\State::$newVideoFilenames[0]);
    }

    public function testShortsFormStartingAtZeroReachesTheScheduler()
    {
        $this->postCut('0', '30');
        F\State::$schedulerJson = F\State::$saved[0];
        F\State::$sources = ['m3u8' => ['url' => 'https://example.test/index.m3u8']];
        (new F\AI())->executeCutVideo(['id' => 1]);
        $this->assertSame(['a', 'e'], F\State::$schedulerStatuses);
        $this->assertMatchesRegularExpression('/^cut7_[0-9A-Za-z]+_030$/', F\State::$newVideoFilenames[0]);
    }

    public function testWindowsMeasuresAnExistingDirectoryWithoutACommand()
    {
        F\State::$windows = true;
        $this->assertGreaterThan(0, F\getDirSize(__DIR__ . '/fixtures', true));
        $this->assertSame([], F\State::$commands);
    }

    public function testGetDirSizeQuotesThePathOnLinux()
    {
        $dir = '/var/www/videos/cut7_x_1$(id)20/';
        $this->assertSame(4096, F\getDirSize($dir, true));
        $this->assertSame(['du -sb ' . escapeshellarg($dir) . ' < /dev/null 2>&1'], F\State::$commands);
    }

    public function testFfprobeQuotesTheInputAndKeepsUserAgentRule()
    {
        $local = '/var/www/videos/cut7_x_1$(id)20/index.m3u8';
        F\cutVideoWithFFmpeg($local, 1, 20, '/tmp/out.mp4', '9:16');
        $this->assertCount(1, F\State::$shellCommands);
        $this->assertStringEndsWith(' ' . escapeshellarg($local), F\State::$shellCommands[0]);
        $this->assertStringNotContainsString('-user_agent', F\State::$shellCommands[0]);
        $this->assertStringNotContainsString('-user_agent', F\State::$commands[0]);
        $this->assertStringContainsString('-i ' . escapeshellarg($local), F\State::$commands[0]);

        F\State::reset();
        $url = 'https://example.test/videos/v/index.m3u8';
        F\cutVideoWithFFmpeg($url, 1, 20, '/tmp/out.mp4', '16:9');
        $this->assertStringEndsWith(' ' . escapeshellarg($url), F\State::$shellCommands[0]);
        $this->assertStringContainsString('-user_agent "AVideoStreamer_test"', F\State::$shellCommands[0]);
        $this->assertStringContainsString('-user_agent "AVideoStreamer_test"', F\State::$commands[0]);
        $this->assertStringContainsString('-i ' . escapeshellarg($url), F\State::$commands[0]);
    }

    public function testOriginalAspectRatioDoesNotNeedAProbe()
    {
        $input = '/media/Family Trip.mp4';
        $this->assertTrue(F\cutVideoWithFFmpeg($input, 0, 10, '/tmp/out.mp4', F\Video::ASPECT_RATIO_ORIGINAL));
        $this->assertSame([], F\State::$shellCommands);
        $this->assertStringNotContainsString('-user_agent', F\State::$commands[0]);
        $this->assertStringContainsString('-i ' . escapeshellarg($input), F\State::$commands[0]);
    }

    public function testGetVideosPathsAsyncCommandQuotesArgumentsOnLinux()
    {
        F\State::$workerDir = '/var/www/my site/objects';
        $filename = 'cut7_x_1$(id)20';
        F\Video::getVideosPaths($filename, true);
        $this->assertCount(1, F\State::$asyncCommands);
        $tmp = '/var/www/videos/permanentCache' . DIRECTORY_SEPARATOR . "getVideosPaths_{$filename}_1.tmp";
        $this->assertSame('php ' . escapeshellarg(F\State::$workerDir . '/getVideoPaths.json.php') . ' ' . escapeshellarg($filename) . ' 1 web ' . escapeshellarg($tmp), F\State::$asyncCommands[0]);
    }

    public function testGetVideosPathsAsyncCommandOnWindowsKeepsPlainNamesOnly()
    {
        F\State::$windows = true;
        F\Video::getVideosPaths('video_2026_abc-1.x', false);
        $tmp = '/var/www/videos/permanentCache' . DIRECTORY_SEPARATOR . 'getVideosPaths_video_2026_abc-1.x_0.tmp';
        $this->assertCount(1, F\State::$asyncCommands);
        $this->assertStringEndsWith('/getVideoPaths.json.php video_2026_abc-1.x 0 web "' . $tmp . '"', F\State::$asyncCommands[0]);

        F\State::reset();
        F\State::$windows = true;
        F\Video::getVideosPaths('cut7_x_1&20', false);
        $this->assertSame([], F\State::$asyncCommands);
    }

    public static function windowsCacheCases()
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'stale' => ['{"mp4":["old.mp4"]}'],
        ];
    }

    /** @dataProvider windowsCacheCases */
    public function testWindowsRefreshesNonPlainNamesWithoutLaunchingACommand($cache)
    {
        F\State::$windows = true;
        F\State::$tmpCache = $cache;
        F\State::$sources = ['mp4' => ['current.mp4']];
        $paths = F\Video::getVideosPaths('Family Trip', true, 1);
        $this->assertSame([], F\State::$asyncCommands);
        $this->assertSame([['Family Trip', true, 1]], F\State::$pathLookups);
        $this->assertSame(F\State::$sources, $paths);
        $this->assertSame([$paths], F\State::$cacheWrites);
        $this->assertSame(json_encode($paths), F\State::$tmpCache);
    }

    public function testWindowsStillUsesFreshTemporaryCacheForNonPlainNames()
    {
        F\State::$windows = true;
        F\State::$tmpModified = time();
        $this->assertSame(['mp4' => []], F\Video::getVideosPaths('Family Trip'));
        $this->assertSame([], F\State::$asyncCommands);
        $this->assertSame([], F\State::$pathLookups);
    }

    public function testWindowsCacheDirectoryWithSpacesUsesTheSynchronousBuilder()
    {
        F\State::$windows = true;
        F\State::$videosDir = 'C:/My Videos/';
        F\State::$sources = ['mp4' => ['current.mp4']];
        $this->assertSame(F\State::$sources, F\Video::getVideosPaths('video_1'));
        $this->assertSame([], F\State::$asyncCommands);
        $this->assertSame([['video_1', false, 0]], F\State::$pathLookups);
    }

    public function testWindowsWorkerDirectoryWithSpacesUsesTheSynchronousBuilder()
    {
        F\State::$windows = true;
        F\State::$workerDir = 'C:/My Site/objects';
        F\State::$sources = ['mp4' => ['current.mp4']];
        $this->assertSame(F\State::$sources, F\Video::getVideosPaths('video_1'));
        $this->assertSame([], F\State::$asyncCommands);
        $this->assertSame([['video_1', false, 0]], F\State::$pathLookups);
    }

    public function testWindowsWorkerReceivesTheCachePathWithoutLiteralQuotes()
    {
        F\State::$windows = true;
        $tmp = 'C:/videos/permanentCache/getVideosPaths_video_1_0.tmp';
        // execAsync on Windows passes the surrounding quotes through to PHP.
        $argv = ['getVideoPaths.json.php', 'video_1', '0', 'web', '"' . $tmp . '"'];
        $worker = file_get_contents(dirname(__DIR__, 2) . '/objects/getVideoPaths.json.php');
        $start = strpos($worker, '$filename = $argv[1];');
        $end = strpos($worker, '// Define a unique lock file');
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);
        eval('namespace ' . __NAMESPACE__ . '\\AiCutVideoTimeShellArgumentFixtures; ' . substr($worker, $start, $end - $start));
        $this->assertSame(['video_1', 0, 'web', $tmp], [$filename, $includeS3, $forceDeviceType, $tmpCacheFile]);
    }
}
