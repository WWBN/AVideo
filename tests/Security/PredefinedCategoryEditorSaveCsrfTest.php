<?php

namespace Tests\Security\PredefinedCategoryEditorSaveCsrf;

use PHPUnit\Framework\TestCase;

class State
{
    public static $writes = [], $isAdmin = true, $groupEnabled = false;
}
class User
{
    public static function isAdmin() { return State::$isAdmin; }
}
class PredefinedCategory
{
    public function getUUID() { return 'b0d93ffa-9a92-4017-88fe-38a6597efaaa'; }
    public function getDataObject()
    {
        $o = new \stdClass();
        $o->defaultCategory = 1;
        $o->userCategory = (object) ['5' => 2];
        $o->{'AddVideoOnGroup_[3]_'} = State::$groupEnabled;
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
// Replace terminating responses only; the request classification below is the real production code.
function forbiddenPage($message, $log = false) { throw new RequestDenied($message, 403); }
function forbidIfNotPost()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new RequestDenied('Method not allowed', 405);
    }
}

$predefinedCategoryCsrfRoot = dirname(__DIR__, 2);
foreach ([
    'objects/functions.php' => ['getRemoteAddrFromServerArray', 'isLoopbackIP', 'getForwardedClientIpFromServerArray',
        'isRequestFromTrustedProxy', 'getRealIpAddr', 'isCommandLineInterface', 'getRefferOrOrigin', 'isSameDomain', 'get_domain'],
    'objects/functionsSecurity.php' => ['forbidIfIsUntrustedRequest', 'isUntrustedRequest'],
    'objects/functionsAVideo.php' => ['isCDN', 'isFromCDN', 'isAVideoUserAgent', 'requestComesFromSameDomainAsMyAVideo'],
] as $predefinedCategoryCsrfFile => $predefinedCategoryCsrfFunctions) {
    $predefinedCategoryCsrfSource = file_get_contents($predefinedCategoryCsrfRoot . '/' . $predefinedCategoryCsrfFile);
    foreach ($predefinedCategoryCsrfFunctions as $predefinedCategoryCsrfFunction) {
        if (!preg_match('/^function ' . $predefinedCategoryCsrfFunction . '\([^\n]*\)\s*\{.*?^\}/ms', $predefinedCategoryCsrfSource, $predefinedCategoryCsrfMatch)) {
            throw new \RuntimeException('Missing production function: ' . $predefinedCategoryCsrfFunction);
        }
        eval('namespace ' . __NAMESPACE__ . ';' . $predefinedCategoryCsrfMatch[0]);
    }
}
unset($predefinedCategoryCsrfRoot, $predefinedCategoryCsrfFile, $predefinedCategoryCsrfFunctions, $predefinedCategoryCsrfSource,
    $predefinedCategoryCsrfFunction, $predefinedCategoryCsrfMatch);

class PredefinedCategoryEditorSaveCsrfTest extends TestCase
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
        State::$groupEnabled = false;
        $_GET = ['ignoreCommandLineInterface' => 1];
        $_POST = ['category_id' => 7];
        $_REQUEST = $_POST;
        $_SERVER = ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.20', 'HTTP_USER_AGENT' => 'Mozilla/5.0'];
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://category.example.com/avideo/', 'systemRootPath' => '/nonexistent/'];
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
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PredefinedCategory/page/editorSave.php');
        // No site configuration, database or real plugin is loaded by this fixture.
        $source = preg_replace('/require_once\s+[^;]+;/', '', $source);
        // The non-admin branch redirects and exits; turn that exit into an exception the test can observe.
        $source = preg_replace('/\bexit;/', 'throw new RequestDenied("redirect", 302);', $source, 1);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; ?>' . $source);
            return json_decode(ob_get_contents(), true);
        } finally {
            ob_end_clean();
        }
    }

    /** @dataProvider untrustedRequests */
    public function testEditorSaveRejectsUntrustedRequestsBeforeAnyWrite($headers, $trustedProxies)
    {
        $_SERVER = array_merge($_SERVER, $headers);
        $GLOBALS['global']['trustedProxies'] = $trustedProxies;
        try {
            $this->request();
            $this->fail('An untrusted request reached the predefined category save');
        } catch (RequestDenied $exception) {
            $this->assertSame(403, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    public static function untrustedRequests(): array
    {
        return [
            'other origin' => [['HTTP_ORIGIN' => 'https://other-site.invalid', 'HTTP_REFERER' => 'https://other-site.invalid/form'], []],
            'lookalike origin' => [['HTTP_ORIGIN' => 'https://category.example.com.other-site.invalid'], []],
            'opaque origin' => [['HTTP_ORIGIN' => 'null'], []],
            'missing browser headers' => [[], []],
            'foreign origin through local proxy' => [
                ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ORIGIN' => 'https://other-site.invalid'], []],
            'opaque origin through local proxy' => [
                ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ORIGIN' => 'null'], []],
            'headerless external client through trusted proxy' => [
                ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.20'], ['127.0.0.1']],
            'sibling hostname' => [['HTTP_ORIGIN' => 'https://other.example.com'], []],
            'CDN lookalike hostname' => [['HTTP_ORIGIN' => 'https://cdn.ypt.me.other-site.invalid'], []],
            'forwarded loopback from external client' => [['HTTP_X_FORWARDED_FOR' => '127.0.0.1'], []],
        ];
    }

    public function testEditorSaveRejectsGet()
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_REFERER'] = 'https://category.example.com/avideo/plugin/PredefinedCategory/page/editor.php';
        try {
            $this->request();
            $this->fail('GET must not reach the predefined category save');
        } catch (RequestDenied $exception) {
            $this->assertSame(405, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    public function testEditorSaveStillRequiresAdmin()
    {
        State::$isAdmin = false;
        $_SERVER['HTTP_ORIGIN'] = 'https://category.example.com';
        try {
            $this->request();
            $this->fail('A non-admin reached the predefined category save');
        } catch (RequestDenied $exception) {
            $this->assertSame(302, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    public function testNonAdminRedirectPrecedesOriginAndMethodChecks()
    {
        State::$isAdmin = false;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_ORIGIN'] = 'https://other-site.invalid';
        try {
            $this->request();
            $this->fail('A non-admin reached the predefined category save');
        } catch (RequestDenied $exception) {
            $this->assertSame(302, $exception->getCode());
        }
        $this->assertSame([], State::$writes);
    }

    /** @dataProvider trustedOrigins */
    public function testEditorSaveAcceptsTheEditorPage($headers)
    {
        $_SERVER = array_merge($_SERVER, $headers);
        $response = $this->request();
        $this->assertSame(7, $response['defaultCategory']);
        $this->assertSame(7, State::$writes[0][1]['defaultCategory']);
        $this->assertSame(['save'], State::$writes[1]);
    }

    public static function trustedOrigins(): array
    {
        return [
            [['HTTP_REFERER' => 'https://category.example.com/avideo/plugin/PredefinedCategory/page/editor.php']],
            [['HTTP_ORIGIN' => 'https://category.example.com']],
            [['HTTP_ORIGIN' => 'https://category.example.com',
                'HTTP_REFERER' => 'https://category.example.com/avideo/plugin/PredefinedCategory/page/editor.php?avideoIframe=1']],
            [['HTTP_REFERER' => 'https://media.example.net/avideo/plugin/PredefinedCategory/page/editor.php?avideoIframe=1']],
            [['HTTP_ORIGIN' => 'https://media.example.net']],
            [['HTTP_ORIGIN' => 'https://site.cdn.ypt.me']],
            [['REMOTE_ADDR' => '127.0.0.1']],
            [['REMOTE_ADDR' => '::1']],
            [['HTTP_USER_AGENT' => 'AVideoMobileApp']],
            [['HTTP_USER_AGENT' => 'AVideoEncoder local-encoder/test']],
        ];
    }

    public function testEditorSaveKeepsUserAndGroupSettings()
    {
        $_SERVER['HTTP_ORIGIN'] = 'https://category.example.com';
        $_POST = ['user_id' => 5, 'category_id' => 9];
        $response = $this->request();
        $this->assertSame(9, $response['userCategory']['5']);

        State::$writes = [];
        $_POST = ['groupRadioValue' => '3', 'groupRadio' => 'true'];
        $response = $this->request();
        $this->assertTrue($response['AddVideoOnGroup_[3]_']);
        $this->assertSame(['save'], State::$writes[1]);
    }

    public function testEditorSaveCanRestoreUserDefaultAndUncheckGroup()
    {
        $_SERVER['HTTP_ORIGIN'] = 'https://category.example.com';
        $_POST = ['user_id' => '5', 'category_id' => '0'];
        $response = $this->request();
        $this->assertArrayNotHasKey('5', $response['userCategory']);
        $this->assertArrayNotHasKey('5', State::$writes[0][1]['userCategory']);
        $this->assertSame(['save'], State::$writes[1]);

        State::$writes = [];
        State::$groupEnabled = true;
        $_POST = ['groupRadioValue' => '3', 'groupRadio' => 'false'];
        $response = $this->request();
        $this->assertFalse($response['AddVideoOnGroup_[3]_']);
        $this->assertFalse(State::$writes[0][1]['AddVideoOnGroup_[3]_']);
        $this->assertSame(['save'], State::$writes[1]);
    }
}
