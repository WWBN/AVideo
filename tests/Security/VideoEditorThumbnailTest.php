<?php

namespace Tests\Security\VideoEditorThumbnail;

use PHPUnit\Framework\TestCase;

class State
{
    public static $allowed = true, $placeholder = true, $convert = true, $writes = [], $thumbs = 0, $saves = 0;
}
class Response extends \RuntimeException
{
    public $response;
    public function __construct($response) { $this->response = $response; }
}
class Denied extends \RuntimeException {}
class stdClass extends \stdClass {}
function header($value) {}
function __($value) { return $value; }
function forbidIfNotPost() { if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new Denied('method'); } }
function forbiddenPage(...$args) { throw new Denied('origin'); }
function getCDN() { return 'https://cdn.example/'; }
function _error_log(...$args) {}
function clearFirstPageCache() { return true; }
function move_uploaded_file($from, $to) { State::$writes[$to] = file_get_contents($from); return true; }
function _file_put_contents($path, $data) { State::$writes[$path] = $data; return strlen($data); }
function unlink($path) { unset(State::$writes[$path]); return true; }
function convertImage($from, $to, $quality) { if (State::$convert) { State::$writes[$to] = 'converted'; } return State::$convert; }
function saveCroppieImage($path, $index) { return saveCroppieImageElement($path, $index); }
class ImagesPlaceHolders { public static function isDefaultImage($path) { return State::$placeholder; } }
class User { public static function getId() { return 7; } }
class AVideoLog { public static $SECURITY = 'security'; }
class Video
{
    public function __construct(...$args) {}
    public static function canEdit($id) { return State::$allowed && (int) $id === 42; }
    public function getFilename() { return 'qa_video'; }
    public static function getSourceFile($filename, $suffix, ...$args) { return ['path' => State::$placeholder ? '/default.jpg' : '/legacy/' . $filename . $suffix]; }
    public static function getPaths($filename, $create) { return ['path' => '/storage/' . $filename . '/', 'url' => 'https://cdn.example/videos/' . $filename . '/']; }
    public static function getImageFromID($id) { return []; }
    public static function deleteThumbs(...$args) { State::$thumbs++; return true; }
    public static function clearCache(...$args) {}
    public function save() { State::$saves++; return 42; }
}
class AVideoPlugin { public static function saveVideosAddNew(...$args) {} }

// Execute production decoding and image writing, with only filesystem/conversion effects stubbed.
foreach ([
    'objects/functions.php' => ['getRemoteAddrFromServerArray', 'isLoopbackIP', 'getForwardedClientIpFromServerArray', 'isRequestFromTrustedProxy', 'getRealIpAddr', 'isCommandLineInterface', 'getRefferOrOrigin', 'isSameDomain', 'get_domain'],
    'objects/functionsSecurity.php' => ['forbidIfIsUntrustedRequest', 'isUntrustedRequest'],
    'objects/functionsAVideo.php' => ['isCDN', 'isFromCDN', 'isAVideoUserAgent', 'requestComesFromSameDomainAsMyAVideo'],
] as $file => $functions) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    foreach ($functions as $function) {
        if (!preg_match('/^function ' . $function . '\([^\n]*\)\s*\{.*?^\}/ms', $source, $match)) { throw new \RuntimeException($function); }
        eval('namespace ' . __NAMESPACE__ . ';' . $match[0]);
    }
}
foreach (['normalizeBase64ImageData', 'estimateBase64DecodedSize', 'isValidImageBinaryData', 'getValidatedImageBinaryFromBase64'] as $function) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/objects/functionsImages.php');
    if (!preg_match('/^function ' . $function . '\([^\n]*\)\s*\{.*?^\}/ms', $source, $match)) { throw new \RuntimeException($function); }
    eval('namespace ' . __NAMESPACE__ . ';' . $match[0]);
}
$source = file_get_contents(dirname(__DIR__, 2) . '/objects/functionCroppie.php');
$start = strpos($source, 'function saveCroppieImageElement(');
eval('namespace ' . __NAMESPACE__ . ';' . substr($source, $start));
unset($source, $start, $match, $function);

class VideoEditorThumbnailTest extends TestCase
{
    private $previous;
    private $imageFile;
    protected function setUp(): void
    {
        $this->previous = [$_POST, $_SERVER, $_GET, $_REQUEST, $_FILES, $GLOBALS['global'] ?? null, $GLOBALS['lastMatchedAVideoUserAgent'] ?? null];
        $_POST = ['videos_id' => 42, 'image' => base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aK1sAAAAASUVORK5CYII='))];
        $_SERVER = ['REQUEST_METHOD' => 'POST', 'HTTP_ORIGIN' => 'https://editor.example', 'REMOTE_ADDR' => '203.0.113.20', 'HTTP_USER_AGENT' => 'Mozilla/5.0'];
        $_GET = ['ignoreCommandLineInterface' => 1, 'type' => 'jpg'];
        $_REQUEST = ['video_id' => 42];
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://editor.example/', 'systemRootPath' => '/unused/'];
        $this->imageFile = tempnam(sys_get_temp_dir(), 'avideo-thumbnail-test-');
        file_put_contents($this->imageFile, base64_decode($_POST['image']));
        $_FILES = ['file_data' => ['name' => 'poster.PNG', 'error' => 0, 'tmp_name' => $this->imageFile]];
        State::$allowed = State::$placeholder = State::$convert = true;
        State::$writes = [];
        State::$thumbs = State::$saves = 0;
    }
    protected function tearDown(): void
    {
        \unlink($this->imageFile);
        [$_POST, $_SERVER, $_GET, $_REQUEST, $_FILES, $GLOBALS['global'], $GLOBALS['lastMatchedAVideoUserAgent']] = $this->previous;
    }
    private function request($endpoint = 'videoEditLight.php')
    {
        global $global;
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/' . $endpoint);
        $source = str_replace("require_once '../videos/configuration.php';", '', $source, $count);
        $this->assertSame(1, $count);
        $source = str_replace("require_once \$global['systemRootPath'] . 'objects/video.php';", '', $source);
        $this->assertDoesNotMatchRegularExpression('/\b(?:require|include)(?:_once)?\s*[\(\x27\x22]/', $source);
        $source = str_replace('die(json_encode($obj));', 'throw new Response($obj);', $source);
        try { eval('namespace ' . __NAMESPACE__ . ';' . substr($source, 5)); }
        catch (Response $response) { return $response->response; }
        $this->fail('Endpoint did not respond');
    }
    public function testMissingPortraitNeverOverwritesLandscape(): void
    {
        $_POST['portrait'] = 1;
        $response = $this->request();
        $this->assertFalse($response->error);
        $this->assertSame(['/storage/qa_video/qa_video_portrait.jpg' => 'converted'], State::$writes);
    }
    public function testMissingLandscapeUsesConfiguredStorage(): void
    {
        $this->assertFalse($this->request()->error);
        $this->assertArrayHasKey('/storage/qa_video/qa_video.jpg', State::$writes);
    }
    public function testExistingLegacyPosterLocationIsPreserved(): void
    {
        State::$placeholder = false;
        $this->assertFalse($this->request()->error);
        $this->assertArrayHasKey('/legacy/qa_video.jpg', State::$writes);
    }
    public function testConversionFailureIsNotReportedAsSuccess(): void
    {
        State::$convert = false;
        $this->assertTrue($this->request()->error);
        $this->assertSame([], State::$writes);
        $this->assertSame(0, State::$thumbs);
        $this->assertSame(0, State::$saves);
    }
    /** @dataProvider invalidImages */
    public function testInvalidImageCannotReplacePoster($input): void
    {
        $_POST['image'] = $input;
        $this->assertTrue($this->request()->error);
        $this->assertSame([], State::$writes);
        $this->assertSame(0, State::$thumbs);
        $this->assertSame(0, State::$saves);
    }
    public static function invalidImages(): array { return [[''], ['%%%'], [base64_encode('not an image')], [['unexpected']]]; }
    public function testNonOwnerCannotWriteAnImage(): void
    {
        State::$allowed = false;
        $this->assertTrue($this->request()->error);
        $this->assertSame([], State::$writes);
        $this->assertSame(0, State::$saves);
    }
    /** @dataProvider rejectedRequests */
    public function testRequestGuardsRunBeforeImageWrite($method, $origin): void
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['HTTP_ORIGIN'] = $origin;
        try { $this->request(); $this->fail('Request was accepted'); }
        catch (Denied $denied) { $this->assertSame([], State::$writes); $this->assertSame(0, State::$saves); }
    }
    public static function rejectedRequests(): array { return [['GET', 'https://editor.example'], ['POST', 'https://other.example']]; }
    public function testPosterUploadAcceptsUppercasePngAndReturnsNewPreview(): void
    {
        $response = $this->request('uploadPoster.php');
        $this->assertFalse(isset($response->error));
        $this->assertSame('https://cdn.example/videos/qa_video/qa_video.jpg', $response->posterURL);
        $this->assertSame(['/storage/qa_video/qa_video.jpg' => 'converted'], State::$writes);
    }
    public function testTextDisguisedAsPngCannotReplacePoster(): void
    {
        file_put_contents($this->imageFile, 'benign text, not an image');
        $this->assertSame('Invalid image', $this->request('uploadPoster.php')->error);
        $this->assertSame([], State::$writes);
        $this->assertSame(0, State::$thumbs);
    }
    public function testPosterUploadReportsConversionFailure(): void
    {
        State::$convert = false;
        $this->assertSame('The thumbnail could not be saved. Please choose a valid image and try again.', $this->request('uploadPoster.php')->error);
        $this->assertSame([], State::$writes);
        $this->assertSame(0, State::$thumbs);
    }
    public function testPosterUploadRefusesNonOwnerBeforeMovingFiles(): void
    {
        State::$allowed = false;
        $this->assertTrue($this->request('uploadPoster.php')->error);
        $this->assertSame([], State::$writes);
    }
    /** @dataProvider rejectedRequests */
    public function testPosterUploadGuardsRunBeforeMovingFiles($method, $origin): void
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['HTTP_ORIGIN'] = $origin;
        try { $this->request('uploadPoster.php'); $this->fail('Request was accepted'); }
        catch (Denied $denied) { $this->assertSame([], State::$writes); }
    }
}
