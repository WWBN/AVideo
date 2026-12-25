<?php

namespace Tests\Security\LiveStandAloneToken;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-m85x-4fv7-xcwp: plugin/Live/verifyToken.json.php is the only check made by the standalone
 * restreamer.json.php and control.json.php. It accepted any encrypted array, so the globalToken that every
 * public page renders (getToken(300)) let anyone start an FFmpeg relay or drop/record any live. It now
 * accepts only the token Live::getStandAloneToken() sends (getToken() with its own salt).
 */
function productionFunction($relativePath, $name, $isMethod)
{
    $tokens = token_get_all(file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath));
    foreach ($tokens as $index => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }
        $nameIndex = $index + 1;
        while (is_array($tokens[$nameIndex]) && $tokens[$nameIndex][0] === T_WHITESPACE) {
            $nameIndex++;
        }
        if (!is_array($tokens[$nameIndex]) || $tokens[$nameIndex][1] !== $name) {
            continue;
        }
        $start = $index;
        if ($isMethod) {
            while ($start > 0 && is_array($tokens[$start - 1]) && in_array($tokens[$start - 1][0], [T_WHITESPACE, T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC], true)) {
                $start--;
            }
        }
        $code = '';
        $depth = 0;
        for ($position = $start; $position < count($tokens); $position++) {
            $part = $tokens[$position];
            $code .= is_array($part) ? $part[1] : $part;
            if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($part === '}' && --$depth === 0) {
                return $code;
            }
        }
    }
    throw new \RuntimeException("Missing production function {$name} in {$relativePath}");
}

function _error_log($message, $level = 0) {}

function cacheExpirationTime()
{
    return 0;
}

eval('namespace ' . __NAMESPACE__ . '; use stdClass; '
    . productionFunction('objects/functions.php', 'encrypt_decrypt', false)
    . productionFunction('objects/functions.php', 'encryptString', false)
    . productionFunction('objects/functions.php', 'decryptString', false)
    . productionFunction('objects/functions.php', 'getTokenSaltVerifier', false)
    . productionFunction('objects/functions.php', 'isTokenSaltValid', false)
    . productionFunction('objects/functions.php', 'getToken', false)
    . productionFunction('objects/functions.php', 'addQueryStringParameter', false)
    . productionFunction('objects/functions.php', 'removeQueryStringParameter', false)
    . productionFunction('objects/functions.php', 'fixURLQuery', false)
    . productionFunction('objects/functions.php', 'object_to_array', false)
    . productionFunction('objects/functionsPHP.php', '_json_decode', false)
    . 'class Live {'
    . productionFunction('plugin/Live/Live.php', 'getStandAloneToken', true)
    . productionFunction('plugin/Live/Live.php', 'isStandAloneTokenData', true)
    . productionFunction('plugin/Live/Live.php', 'getStandAloneTokenSalt', true)
    . productionFunction('plugin/Live/Live.php', 'decryptHash', true)
    . productionFunction('plugin/Live/Live.php', 'getDropURL', true)
    . productionFunction('plugin/Live/Live.php', 'getStartRecordURL', true)
    . productionFunction('plugin/Live/Live.php', 'getStopRecordURL', true)
    . productionFunction('plugin/Live/Live.php', 'getIsRecording', true)
    . productionFunction('plugin/Live/Live.php', 'decodeControlResponse', true)
    . productionFunction('plugin/Live/Live.php', 'getSendViewersSocketMessage', true)
    . productionFunction('plugin/Live/Live.php', 'on_publish_done', true)
    . 'public static function getControlEndpoint(...$args) { return "https://live.invalid/control.json.php"; }'
    . 'public static function getAPPName() { return "live"; }'
    . 'public static function getLiveParametersFromKey($key) { return ["cleanKey" => $key]; }'
    . 'public static function canRestream() { return true; }'
    . 'public static function isSendViewersEnabled() { return true; }'
    . 'public static function getM3U8File(...$args) { return "https://live.invalid/fixture/index.m3u8"; }'
    . '}');

require_once dirname(__DIR__) . '/fixtures/live-standalone-endpoints.php';

class LiveStandAloneTokenTest extends TestCase
{
    private $savedGlobal;

    protected function setUp(): void
    {
        $this->savedGlobal = [array_key_exists('global', $GLOBALS), $GLOBALS['global'] ?? null];
        $GLOBALS['global'] = [
            'salt' => 'fixture-salt-v1',
            'saltV2' => 'fixture-salt-v2-0123456789abcdef',
            'systemRootPath' => '/var/www/html/AVideo/',
        ];
        EndpointState::$fetched = EndpointState::$verified = EndpointState::$actionTokens = [];
        EndpointState::$admin = false;
        EndpointState::$owner = 5;
        EndpointState::$controllerError = false;
        EndpointState::$docker = false;
        EndpointState::$rawResponse = null;
        EndpointState::$callbackToken = null;
        EndpointState::$body = '';
        EndpointState::$transmissions = [];
        EndpointState::$keyRowExtra = [];
        EndpointState::$socketMessages = [];
        EndpointState::$keyExists = true;
        EndpointState::$redirectCustomUrl = [];
    }

    protected function tearDown(): void
    {
        if ($this->savedGlobal[0]) {
            $GLOBALS['global'] = $this->savedGlobal[1];
        } else {
            unset($GLOBALS['global']);
        }
    }

    private function decode($token)
    {
        // same result as Live::decryptHash() for an encrypted JSON object
        return json_decode(decryptString($token), true);
    }

    public function testTokenSentToTheStandAloneFilesIsAccepted()
    {
        $data = $this->decode(Live::getStandAloneToken());
        $this->assertIsArray($data);
        $this->assertTrue(Live::isStandAloneTokenData($data));
        $this->assertGreaterThanOrEqual(time() - 5, $data['time'], 'verifyToken.json.php keeps its 12 h window on this field');
    }

    public function testPublicGlobalTokenIsRefused()
    {
        // what view/include/head.php renders to anonymous visitors
        $this->assertFalse(Live::isStandAloneTokenData($this->decode(getToken(300))));
        $this->assertFalse(Live::isStandAloneTokenData($this->decode(getToken())));
        $this->assertFalse(Live::isStandAloneTokenData($this->decode(getToken(300, 'SchedulerCallback'))));
    }

    public function testOtherEncryptedArraysAreRefused()
    {
        $this->assertFalse(Live::isStandAloneTokenData($this->decode(encryptString(['users_id' => 1, 'time' => time()]))));
        $this->assertFalse(Live::isStandAloneTokenData($this->decode(encryptString(['users_id' => 1, 'key' => 'abc']))));
        $this->assertFalse(Live::isStandAloneTokenData(['salt' => ['fixture-salt-v1LiveStandAloneFiles']]));
        $this->assertFalse(Live::isStandAloneTokenData(null));
        $this->assertFalse(Live::isStandAloneTokenData('fixture-salt-v1LiveStandAloneFiles'));
    }

    public function testTokenFromAnotherInstallationIsRefused()
    {
        $data = $this->decode(Live::getStandAloneToken());
        $GLOBALS['global']['salt'] = 'another-installation-salt';
        $this->assertFalse(Live::isStandAloneTokenData($data));
    }

    public function testEndpointAndCallersUseThePurposeToken()
    {
        $root = dirname(__DIR__, 2);
        $endpoint = file_get_contents($root . '/plugin/Live/verifyToken.json.php');
        $this->assertStringContainsString('!Live::isStandAloneTokenData($array)', $endpoint);

        $live = file_get_contents($root . '/plugin/Live/Live.php');
        $this->assertStringNotContainsString('getToken(60)', $live, 'control/restream URLs must use Live::getStandAloneToken()');
        $this->assertSame(6, substr_count($live, 'self::getStandAloneToken()'), 'drop, is_recording, record start/stop, reverse restream and restream');
    }

    public static function controlCommands()
    {
        return [['record_start'], ['record_stop'], ['is_recording'], ['drop_publisher'], ['drop_publisher_reset_key']];
    }

    /** @dataProvider controlCommands */
    public function testBrowserControlDoesNotDiscloseTheWorkerToken($command)
    {
        $response = runEndpoint('control.json.php', ['command' => $command, 'key' => 'own-live', 'live_servers_id' => 0]);
        $this->assertFalse($response['error']);
        $this->assertCount(1, EndpointState::$fetched);
        parse_str(parse_url(EndpointState::$fetched[0], PHP_URL_QUERY), $query);
        $this->assertTrue(Live::isStandAloneTokenData($this->decode($query['token'])));
        $this->assertStringNotContainsString($query['token'], json_encode($response));
        $this->assertStringNotContainsString(urlencode($query['token']), json_encode($response));
        $this->assertArrayHasKey('commandURL', $response);
        $this->assertSame('', $response['response']['token']);
        $this->assertSame($command === 'drop_publisher_reset_key' ? 'drop_publisher' : $command, $response['response']['command']);
    }

    /** nginx-rtmp in Docker answers record/start and record/stop with the file path, and nothing for an unknown stream */
    public function testRecordButtonsAcceptTheDockerRecorderAnswer()
    {
        EndpointState::$docker = true;
        foreach (['record_start', 'record_stop'] as $command) {
            $request = ['command' => $command, 'key' => 'own-live', 'live_servers_id' => 0];
            EndpointState::$rawResponse = "/HLS/recordings/own-live.flv\n";
            $response = runEndpoint('control.json.php', $request);
            $this->assertFalse($response['error'], $command);
            $this->assertSame($command, $response['response']['command']);
            $this->assertSame($command === 'record_start', isset($response['SendRecordedToEncoder']));
            EndpointState::$rawResponse = '';
            $this->assertTrue(runEndpoint('control.json.php', $request)['error'], $command);
        }
    }

    public function testDockerPublisherCountIsHandledAsAControlResponse()
    {
        EndpointState::$docker = true;
        $request = ['command' => 'drop_publisher', 'key' => 'own-live', 'live_servers_id' => 0];
        foreach (['1', '0'] as $count) {
            EndpointState::$rawResponse = $count;
            $response = runEndpoint('control.json.php', $request);
            $this->assertFalse($response['error']);
            $this->assertSame('drop_publisher', $response['response']['command']);
            $this->assertSame($count, $response['response']['response']);
        }
    }

    public function testBrowserControlFailureDoesNotDiscloseTheWorkerToken()
    {
        EndpointState::$controllerError = true;
        $response = runEndpoint('control.json.php', ['command' => 'drop_publisher', 'key' => 'own-live', 'live_servers_id' => 0]);
        $this->assertTrue($response['error']);
        $this->assertSame('Controller unavailable', $response['msg']);
        $this->assertSame('', $response['response']['token']);
        $this->assertStringNotContainsString('token=', $response['commandURL']);
    }

    public function testSendViewersDoesNotDiscloseTheWorkerToken()
    {
        $response = runEndpoint('sendViewers.json.php', ['viewerUrl' => 'https://example.invalid/next', 'customMessage' => 'Watch next', 'live_key' => 'own-live']);
        $this->assertFalse($response['error']);
        $this->assertTrue($response['sendSocketMessage']);
        $this->assertStringNotContainsString('token=', $response['dropURL']);
        $this->assertSame('', $response['dropURLResponse']['token']);
        $this->assertCount(1, EndpointState::$fetched);
    }

    /**
     * GHSA-63r9-79gw-7r9m: the redirect goes to every connected socket (to_users_id 0, anonymous visitors
     * included), so it must carry only what redirectLive() reads, never the keyExists() row or the stream key.
     */
    public function testSendViewersSocketMessageCarriesOnlyTheRedirectFields()
    {
        EndpointState::$keyRowExtra = ['email' => 'owner@example.invalid', 'phone' => '555-0100',
            'address' => 'Street 1', 'birth_date' => '1990-01-01', 'live_password' => 'live-secret',
            'key' => 'own-live', 'externalOptions' => '{"x":1}'];
        $response = runEndpoint('sendViewers.json.php', ['viewerUrl' => 'https://example.invalid/next', 'customMessage' => 'Watch next', 'live_key' => 'own-live', 'live_servers_id' => 3]);
        $this->assertFalse($response['error']);
        $this->assertCount(1, EndpointState::$socketMessages);
        $this->assertSame('owner@example.invalid', $response['row']['email']);
        $this->assertSame('own-live', $response['live_key']);
        [$message, $callback, $to] = EndpointState::$socketMessages[0];
        $this->assertSame('redirectLive', $callback);
        $this->assertSame(0, $to);
        $this->assertSame(['redirectLive' => [
            'viewerUrl' => 'https://example.invalid/next',
            'customMessage' => 'Watch next',
            'users_id' => 5,
            'live_servers_id' => 3,
            'row' => ['users_id' => 5],
        ]], $message);
        $encoded = json_encode($message);
        foreach (['owner@example.invalid', '555-0100', 'Street 1', '1990-01-01', 'live-secret', 'own-live', 'externalOptions'] as $private) {
            $this->assertStringNotContainsString($private, $encoded);
        }
    }

    public function testAdminSendViewersTargetsTheLiveOwner()
    {
        EndpointState::$admin = true;
        EndpointState::$owner = 9;
        $response = runEndpoint('sendViewers.json.php', ['viewerUrl' => 'https://example.invalid/next', 'customMessage' => '', 'live_key' => 'foreign-live']);
        $this->assertFalse($response['error']);
        $this->assertSame(9, EndpointState::$socketMessages[0][0]['redirectLive']['users_id']);
    }

    public function testAutoRedirectAtEndOfLiveUsesTheSameMinimalMessage()
    {
        EndpointState::$owner = 9;
        EndpointState::$keyRowExtra = ['email' => 'owner@example.invalid', 'live_password' => 'live-secret', 'key' => 'own-live'];
        EndpointState::$redirectCustomUrl = ['url' => 'https://example.invalid/next', 'msg' => 'Watch next', 'autoRedirect' => 1];
        (new Live())->on_publish_done(43, 5, 'own-live', 3);
        $this->assertSame([[Live::getSendViewersSocketMessage(9, 'https://example.invalid/next', 'Watch next', 3), 'redirectLive', 0]], EndpointState::$socketMessages);
    }

    public function testAutoRedirectFallsBackToHistoryOwnerWithoutAMessageOrCurrentKey()
    {
        EndpointState::$keyExists = false;
        EndpointState::$redirectCustomUrl = ['url' => 'https://example.invalid/next', 'autoRedirect' => 1];
        (new Live())->on_publish_done(43, 9, 'old-live', 3);
        $this->assertSame([[Live::getSendViewersSocketMessage(9, 'https://example.invalid/next', '', 3), 'redirectLive', 0]], EndpointState::$socketMessages);
    }

    public function testAutoRedirectRequiresAnEnabledSettingAndAValidUrl()
    {
        foreach ([['url' => 'https://example.invalid/next', 'autoRedirect' => 0], ['url' => '', 'autoRedirect' => 1]] as $settings) {
            EndpointState::$redirectCustomUrl = $settings;
            (new Live())->on_publish_done(43, 5, 'own-live', 3);
        }
        $this->assertSame([], EndpointState::$socketMessages);
    }

    public function testAutoRedirectSourceUsesTheMessageBuilder()
    {
        $source = productionFunction('plugin/Live/Live.php', 'on_publish_done', true);
        $this->assertStringContainsString('self::getSendViewersSocketMessage(', $source);
        $this->assertStringNotContainsString('->row = $row', $source);
        $this->assertDoesNotMatchRegularExpression('/sendSocketMessage\(\s*array\(\s*[\'"]redirectLive/', $source);
    }

    public function testForeignLiveCannotObtainAControlToken()
    {
        EndpointState::$owner = 6;
        $response = runEndpoint('control.json.php', ['command' => 'drop_publisher', 'key' => 'foreign-live', 'live_servers_id' => 0]);
        $this->assertTrue($response['error']);
        $this->assertSame([], EndpointState::$fetched);
        $response = runEndpoint('sendViewers.json.php', ['viewerUrl' => 'https://example.invalid/next', 'live_key' => 'foreign-live']);
        $this->assertTrue($response['denied']);
        $this->assertSame([], EndpointState::$fetched);
    }

    public function testManualStartUsesAWorkerTokenAndPreservesCallbackIdentity()
    {
        $response = runEndpoint('view/Live_restreams/getAction.json.php', ['action' => 'start', 'live_transmitions_history_id' => 43, 'live_restreams_id' => 15]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertCount(1, EndpointState::$verified);
        $this->assertFalse(EndpointState::$verified[0]['error']);
        $callback = $this->decode(EndpointState::$callbackToken);
        $this->assertSame(5, $callback['users_id']);
        $this->assertSame(43, $callback['liveTransmitionHistory_id']);
        $this->assertSame(15, $callback['live_restreams_id']);
        $this->assertFalse(Live::isStandAloneTokenData($callback));
    }

    public function testManualStartDoesNotExposeWorkerOrStartActionTokens()
    {
        $response = runEndpoint('view/Live_restreams/getAction.json.php', ['action' => 'start', 'live_transmitions_history_id' => 43, 'live_restreams_id' => 15]);
        $this->assertArrayHasKey('url', $response);
        $this->assertStringNotContainsString('tokenForAction=', $response['url']);
        $this->assertSame('', $response['json']['token']);
        $this->assertSame('', json_decode($response['response'], true)['token']);
        foreach (EndpointState::$actionTokens as $actionToken) {
            $this->assertStringNotContainsString($actionToken, json_encode($response));
        }
    }

    public function testReadOnlyActionTokenCannotBeUpgradedToAWorkerToken()
    {
        foreach (['log', 'logContent', 'stop'] as $action) {
            $actionToken = Live_restreams_logs::getToken($action, 43, 15, 0);
            $response = runEndpoint('view/Live_restreams/verifyTokenForAction.json.php', ['token' => $actionToken]);
            $this->assertFalse($response['error']);
            $this->assertFalse(Live::isStandAloneTokenData($this->decode($response['token'])));
            $this->assertSame($response['token'], $response['responseToken']);
        }
    }

    public function testActionHmacStillRejectsTampering()
    {
        $actionToken = Live_restreams_logs::getToken('log', 43, 15, 0);
        $data = $this->decode($actionToken);
        $data['action'] = 'start';
        $response = runEndpoint('view/Live_restreams/verifyTokenForAction.json.php', ['token' => encryptString($data)]);
        $this->assertTrue($response['denied']);
    }

    public function testLogActionUrlRetainsItsScopedToken()
    {
        $response = runEndpoint('view/Live_restreams/getAction.json.php', ['action' => 'log', 'live_transmitions_history_id' => 43, 'live_restreams_id' => 15]);
        $this->assertFalse($response['error']);
        $this->assertStringContainsString('tokenForAction=', $response['url']);
        $this->assertSame('fixture log', $response['json']['content']);
        $this->assertSame([], EndpointState::$verified);
    }

    public function testWorkerEndpointRetainsTwelveHourWindowAndResponseFields()
    {
        $data = $this->decode(Live::getStandAloneToken());
        $data['time'] = time() - 120;
        $data['timeout'] = $data['time'] + 60;
        $response = runEndpoint('verifyToken.json.php', ['token' => encryptString($data)]);
        $this->assertFalse($response['error'], 'Slow key lookups must not enforce getToken()\'s 60 second timeout');
        $this->assertSame(0, $response['users_id']);
        $this->assertMatchesRegularExpression('/^_\d+$/', $response['key']);
        $this->assertSame(['error', 'msg', 'token', 'users_id', 'key', 'RTMPLinkWithOutKey', 'restreamStandAloneFFMPEG', 'restreamFifo'], array_keys($response));
        $data['time'] = time() - 43201;
        EndpointState::$transmissions = [];
        $response = runEndpoint('verifyToken.json.php', ['token' => encryptString($data)]);
        $this->assertTrue($response['error']);
        $this->assertSame('Token is expired', $response['msg']);
        $this->assertSame([], EndpointState::$transmissions);
    }

    public function testRejectedTokensCannotReachTransmissionLookup()
    {
        foreach ([getToken(300), getToken(60, 'SchedulerCallback'), encryptString(['users_id' => 5, 'time' => time()]),
            encryptString(['salt' => ['fixture-salt-v1LiveStandAloneFiles'], 'time' => time()]), 'invalid-ciphertext'] as $token) {
            $response = runEndpoint('verifyToken.json.php', ['token' => $token]);
            $this->assertTrue($response['error']);
            $this->assertSame('Token is invalid', $response['msg']);
            $this->assertSame([], EndpointState::$transmissions);
        }
    }

    public function testStandaloneGateFallsThroughRejectedCallbackTokenToBodyToken()
    {
        $previousRequest = $_REQUEST;
        try {
            $_REQUEST = [];
            $GLOBALS['global']['webSiteRootURL'] = 'https://streamer.invalid/';
            EndpointState::$body = json_encode(['responseToken' => encryptString(['users_id' => 5, 'time' => time()]), 'token' => Live::getStandAloneToken()]);
            $this->assertTrue(isAPIKeyValid());
            $this->assertCount(1, EndpointState::$verified);
            $this->assertTrue(EndpointState::$verified[0]['error'], 'The response token must fail verification before the body-token fallback');
        } finally {
            $_REQUEST = $previousRequest;
        }
    }
}
