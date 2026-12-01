<?php

namespace Tests\Security\VideoLogoOverlayEditorSaveCsrf;

use PHPUnit\Framework\TestCase;

class State
{
    public static $writes = [], $isAdmin = true;
}
class User
{
    public static function isAdmin() { return State::$isAdmin; }
}
class VideoLogoOverlay
{
    public static function normalizePosition($position) { return is_string($position) ? strtolower(trim($position)) : ''; }
    public function getUUID() { return '0e225f8e-15e2-43d4-8ff7-0cb07c2a2b3b'; }
    public function getDataObject()
    {
        $o = new \stdClass();
        $o->url = '';
        $o->position = (object) ['value' => 'top right'];
        $o->opacity = 50;
        return $o;
    }
}
class Plugin
{
    public function __construct($id) {}
    public function loadFromUUID($uuid) {}
    public function setObject_data($data) { State::$writes[] = ['object_data', json_decode($data, true)]; }
    public function save() { State::$writes[] = ['save']; return 1; }
}
class AVideoLog { public static $SECURITY = 'security'; }
class RequestDenied extends \RuntimeException {}
function _error_log($message, $level = null) {}
function header($value) {}
function __($text) { return $text; }
function getCDN() { return 'https://media.example.net/'; }
function saveCroppieImage($path, $field) { State::$writes[] = ['image', basename($path)]; return 10; }
// Replace terminating responses only; the request classification below is the real production code.
function forbiddenPage($message, $log = false) { throw new RequestDenied($message, 403); }
function forbidIfNotPost()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new RequestDenied('Method not allowed', 405);
    }
}

$videoLogoOverlayCsrfRoot = dirname(__DIR__, 2);
foreach ([
    'objects/functions.php' => ['getRemoteAddrFromServerArray', 'isLoopbackIP', 'getForwardedClientIpFromServerArray',
        'isRequestFromTrustedProxy', 'getRealIpAddr', 'isCommandLineInterface', 'getRefferOrOrigin', 'isSameDomain', 'get_domain'],
    'objects/functionsSecurity.php' => ['forbidIfIsUntrustedRequest', 'isUntrustedRequest'],
    'objects/functionsAVideo.php' => ['isCDN', 'isFromCDN', 'isAVideoUserAgent', 'requestComesFromSameDomainAsMyAVideo'],
] as $videoLogoOverlayCsrfFile => $videoLogoOverlayCsrfFunctions) {
    $videoLogoOverlayCsrfSource = file_get_contents($videoLogoOverlayCsrfRoot . '/' . $videoLogoOverlayCsrfFile);
    foreach ($videoLogoOverlayCsrfFunctions as $videoLogoOverlayCsrfFunction) {
        if (!preg_match('/^function ' . $videoLogoOverlayCsrfFunction . '\([^\n]*\)\s*\{.*?^\}/ms', $videoLogoOverlayCsrfSource, $videoLogoOverlayCsrfMatch)) {
            throw new \RuntimeException('Missing production function: ' . $videoLogoOverlayCsrfFunction);
        }
        eval('namespace ' . __NAMESPACE__ . ';' . $videoLogoOverlayCsrfMatch[0]);
    }
}
unset($videoLogoOverlayCsrfRoot, $videoLogoOverlayCsrfFile, $videoLogoOverlayCsrfFunctions, $videoLogoOverlayCsrfSource,
    $videoLogoOverlayCsrfFunction, $videoLogoOverlayCsrfMatch);

class VideoLogoOverlayEditorSaveCsrfTest extends TestCase
{
    private $previous;
    private $previousAgents = [];
    private $previousMatchedAgent;

    protected function setUp(): void
    {
        $this->previous = [$_GET, $_POST, $_REQUEST, $_SERVER, $GLOBALS['global'] ?? null];
        $this->previousMatchedAgent = $GLOBALS['lastMatchedAVideoUserAgent'] ?? null;
        State::$writes = [];
        State::$isAdmin = true;
        $_GET = ['ignoreCommandLineInterface' => 1];
        $_POST = ['image' => 'data:image/png;base64,AAAA', 'position' => 'bottom left', 'opacity' => '40',
            'url' => 'https://channel.example.org/'];
        $_REQUEST = $_POST;
        $_SERVER = ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.20', 'HTTP_USER_AGENT' => 'Mozilla/5.0'];
        // systemRootPath points at a path that is never written: saveCroppieImage() is a stub.
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://logo.example.com/avideo/', 'systemRootPath' => '/nonexistent/'];
        foreach (['AVideoMobileAPP', 'AVideoEncoder', 'AVideoEncoderNetwork', 'AVideoStreamer', 'AVideoStorage', 'AVideoRestreamer'] as $agent) {
            $this->previousAgents[$agent . '_UA'] = $GLOBALS[$agent . '_UA'] ?? null;
            $GLOBALS[$agent . '_UA'] = str_replace('APP', 'App', $agent);
        }
    }

    protected function tearDown(): void
    {
        [$_GET, $_POST, $_REQUEST, $_SERVER, $GLOBALS['global']] = $this->previous;
        if ($this->previousMatchedAgent === null) {
            unset($GLOBALS['lastMatchedAVideoUserAgent']);
        } else {
            $GLOBALS['lastMatchedAVideoUserAgent'] = $this->previousMatchedAgent;
        }
        foreach ($this->previousAgents as $agent => $value) {
            if ($value === null) {
                unset($GLOBALS[$agent]);
            } else {
                $GLOBALS[$agent] = $value;
            }
        }
    }

    private function request()
    {
        global $global;
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/VideoLogoOverlay/page/editorSave.php');
        // No site configuration, database or real plugin is loaded by this fixture.
        $source = preg_replace('/require_once\s+[^;]+;/', '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; ?>' . $source);
            return json_decode(ob_get_contents(), true);
        } finally {
            ob_end_clean();
        }
    }

    /** @dataProvider untrustedOrigins */
    public function testEditorSaveRejectsOtherOriginsBeforeAnyWrite($url)
    {
        $_SERVER['HTTP_ORIGIN'] = $url;
        $_SERVER['HTTP_REFERER'] = $url . '/form';
        try {
            $this->request();
            $this->fail('A request from another origin reached the logo overlay save');
        } catch (RequestDenied $exception) {
            $this->assertSame(403, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    public static function untrustedOrigins(): array
    {
        return [
            ['https://other-site.invalid'],
            ['https://logo.example.com.other-site.invalid'],
            ['null'],
        ];
    }

    /** @dataProvider untrustedRequests */
    public function testEditorSaveRejectsUntrustedRequestsBeforeAnyWrite($headers, $trustedProxies)
    {
        $_SERVER = array_merge($_SERVER, $headers);
        $GLOBALS['global']['trustedProxies'] = $trustedProxies;
        try {
            $this->request();
            $this->fail('An untrusted request reached the logo overlay save');
        } catch (RequestDenied $exception) {
            $this->assertSame(403, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    public static function untrustedRequests(): array
    {
        return [
            'missing browser headers' => [[], []],
            'foreign origin through local proxy' => [
                ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ORIGIN' => 'https://other-site.invalid'], []],
            'opaque origin through local proxy' => [
                ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ORIGIN' => 'null'], []],
            'headerless external client through trusted proxy' => [
                ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.20'], ['127.0.0.1']],
            'forwarded loopback does not grant local trust' => [
                ['HTTP_X_FORWARDED_FOR' => '127.0.0.1'], []],
            'sibling hostname' => [['HTTP_ORIGIN' => 'https://other.example.com'], []],
            'CDN lookalike hostname' => [['HTTP_ORIGIN' => 'https://cdn.ypt.me.other-site.invalid'], []],
        ];
    }

    public function testEditorSaveRejectsGet()
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_REFERER'] = 'https://logo.example.com/avideo/plugin/VideoLogoOverlay/page/editor.php';
        try {
            $this->request();
            $this->fail('GET must not reach the logo overlay save');
        } catch (RequestDenied $exception) {
            $this->assertSame(405, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    public function testEditorSaveStillRequiresAdmin()
    {
        State::$isAdmin = false;
        $_SERVER['HTTP_ORIGIN'] = 'https://logo.example.com';
        try {
            $this->request();
            $this->fail('A non-admin reached the logo overlay save');
        } catch (RequestDenied $exception) {
            $this->assertSame(403, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    /** @dataProvider trustedOrigins */
    public function testEditorSaveAcceptsTheEditorPage($headers)
    {
        $_SERVER = array_merge($_SERVER, $headers);
        $response = $this->request();
        $this->assertSame(10, $response['bytes']);
        $this->assertSame(1, $response['saved']);
        $this->assertSame(['image', 'logoOverlay.png'], State::$writes[0]);
        $this->assertSame('https://channel.example.org/', State::$writes[1][1]['url']);
        $this->assertSame('bottom left', State::$writes[1][1]['position']['value']);
        $this->assertSame(40, State::$writes[1][1]['opacity']);
        $this->assertSame(['save'], State::$writes[2]);
    }

    public static function trustedOrigins(): array
    {
        return [
            [['HTTP_REFERER' => 'https://logo.example.com/avideo/plugin/VideoLogoOverlay/page/editor.php']],
            [['HTTP_ORIGIN' => 'https://logo.example.com']],
            [['HTTP_ORIGIN' => 'https://logo.example.com',
                'HTTP_REFERER' => 'https://logo.example.com/avideo/plugin/VideoLogoOverlay/page/editor.php?avideoIframe=1']],
            [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ORIGIN' => 'https://logo.example.com']],
            [['HTTP_REFERER' => 'https://media.example.net/avideo/']],
            [['HTTP_ORIGIN' => 'https://media.example.net']],
            [['HTTP_ORIGIN' => 'https://site.cdn.ypt.me']],
            [['REMOTE_ADDR' => '127.0.0.1']],
            [['REMOTE_ADDR' => '::1']],
            [['HTTP_USER_AGENT' => 'AVideoMobileApp']],
            [['HTTP_USER_AGENT' => 'AVideoEncoder local-encoder/test']],
        ];
    }
}
