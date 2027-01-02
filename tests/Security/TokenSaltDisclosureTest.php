<?php

namespace Tests\Security\TokenSaltDisclosure;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-h24h-wr68-cfw4: getToken() put the raw installation salt in its encrypted plaintext, every public page renders
 * one (globalToken), and several public endpoints answered differently when a value did not decrypt and when it
 * decrypted to something else (or returned the decrypted value), so the plaintext could be read. Tokens now carry an
 * HMAC instead of the salt and those endpoints give one answer for both cases.
 */
function productionFunction($relativePath, $name, $prefix = '')
{
    $tokens = token_get_all(file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath));
    foreach ($tokens as $index => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION || !is_array($tokens[$index + 2] ?? null) || $tokens[$index + 2][1] !== $name) {
            continue;
        }
        $code = $prefix;
        $depth = 0;
        for ($position = $index; $position < count($tokens); $position++) {
            $part = $tokens[$position];
            $code .= is_array($part) ? $part[1] : $part;
            if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($part === '}' && --$depth === 0) {
                return $code . "\n";
            }
        }
    }
    throw new \RuntimeException("Missing production function {$name} in {$relativePath}");
}

function productionCode()
{
    $code = '';
    foreach (['encrypt_decrypt', 'encryptString', 'decryptString', 'getSignedTokenSignature', 'encryptSignedToken', 'decryptSignedToken', 'getTokenSaltVerifier', 'isTokenSaltValid', 'getToken', 'verifyToken', 'object_to_array'] as $name) {
        $code .= productionFunction('objects/functions.php', $name);
    }
    return $code . productionFunction('objects/functionsPHP.php', '_json_decode')
        . productionFunction('plugin/YPTSocket/functions.php', 'verifyTokenSocket');
}

function _error_log(...$args)
{
    if (($args[1] ?? null) === AVideoLog::$WARNING) {
        AVideoLog::$warnings[] = $args[0];
    }
}
function cacheExpirationTime() { return 0; }
function getRealIpAddr() { return '203.0.113.7'; }
function getVideos_id() { return 0; }

require_once dirname(__DIR__, 2) . '/plugin/Live/Objects/LiveStreamTitle.php';
eval('namespace ' . __NAMESPACE__ . '; use stdClass; use LiveStreamTitle; ' . productionCode()
    . productionFunction('objects/functions.php', 'getLivePlaylistId')
    . productionFunction('objects/functions.php', 'isGlobalTokenValid')
    . productionFunction('objects/functionsSecurity.php', 'forbidIfInvalidToken')
    . productionFunction('objects/functionsPHP.php', 'is_utf8')
    . productionFunction('objects/functionsPHP.php', '_utf8_encode_recursive')
    . productionFunction('objects/functionsPHP.php', '_json_encode')
    . 'class User { public static function getId() { return 5; } }'
    . 'class AI {' . productionFunction('plugin/AI/AI.php', 'getTokenForVideo', 'public static ') . '}'
    . 'class Live {'
    . productionFunction('plugin/Live/Live.php', 'getLiveKeyFromRequest', 'public static ')
    . productionFunction('plugin/Live/Live.php', 'getPlaybackToken', 'public static ')
    . productionFunction('plugin/Live/Live.php', 'getStandAloneToken', 'public static ')
    . productionFunction('plugin/Live/Live.php', 'isStandAloneTokenData', 'public static ')
    . productionFunction('plugin/Live/Live.php', 'getStandAloneTokenSalt', 'private static ')
    . '}');

class AVideoLog
{
    public static $WARNING = 1;
    public static $warnings = [];
}

class AVideoPlugin
{
    public static $installedVersion = '2.4';
    public static $scheduler = true;
    public static $socket = true;
    public static function isEnabledByName($name) { return $name === 'YPTSocket' && self::$socket; }
    public static function compareVersion($name, $version) { return version_compare(self::$installedVersion, $version); }
    public static function loadPluginIfEnabled($name) { return $name === 'Scheduler' && self::$scheduler; }
}

class Scheduler
{
    public static $active = true;
    public static $commandId = 1;
    public static $commands = [];
    public static function isActive() { return self::$active; }
    public static function add($time, $url, $parameters, $type)
    {
        self::$commands[] = $type;
        return self::$commandId;
    }
}

eval('namespace ' . __NAMESPACE__ . '; class YPTSocket {'
    . productionFunction('plugin/YPTSocket/YPTSocket.php', 'getName', 'public ')
    . productionFunction('plugin/YPTSocket/YPTSocket.php', 'getPluginVersion', 'public ')
    . productionFunction('plugin/YPTSocket/YPTSocket.php', 'scheduleRestart', 'public static ')
    . productionFunction('plugin/YPTSocket/YPTSocket.php', 'updateScript', 'public ')
    . '}');

class TokenSaltDisclosureTest extends TestCase
{
    const SALT = '5f0c1d2e3a4b5';
    const SALT_V2 = 'fixture-salt-v2-0123456789abcdef';

    private static $root;
    private $savedGlobal;
    private $savedServer;

    public static function setUpBeforeClass(): void
    {
        self::$root = str_replace('\\', '/', sys_get_temp_dir()) . '/avideo-token-disclosure-' . bin2hex(random_bytes(6)) . '/';
        $namespace = 'Tests\Security\TokenSaltDisclosureEndpoint';
        $files = [
            // PayPal and restream logs send headers before they include configuration.php.
            'headers.php' => <<<'PHP'
<?php
namespace Tests\Security\TokenSaltDisclosureEndpoint;

class Recorder
{
    public static $status = 200;
    public static $headers = [];
    public static $rateLimitKeys = [];
}

function headers_list() { return Recorder::$headers; }
function header($header)
{
    if (preg_match('/^HTTP\/\S+ (\d+)/', $header, $matches)) {
        Recorder::$status = (int) $matches[1];
    } else {
        Recorder::$headers[] = $header;
    }
}
PHP,
            'videos/productionFunctions.php' => "<?php\nnamespace {$namespace};\nuse stdClass;\n" . productionCode()
                . productionFunction('objects/functionsSecurity.php', 'forbiddenPage')
                . productionFunction('objects/functions.php', 'getContentType')
                . productionFunction('objects/functions.php', 'isContentTypeJson')
                . 'class Live_restreams_logs { public function __construct($id) {} public function __call($name, $args) { return 1; } '
                . productionFunction('plugin/Live/Objects/Live_restreams_logs.php', 'isLiveRestreamsIdAllowedByResponseToken', 'static ')
                . productionFunction('plugin/Live/Objects/Live_restreams_logs.php', 'getLogFileAllowedByResponseToken', 'static ') . '}'
                . 'class LivePlaybackToken {' . productionFunction('plugin/Live/Live.php', 'getKeyFromPlaybackPayload', 'public static ') . '}'
                . 'class AI { public static $typeTranslation = "translation"; '
                . productionFunction('plugin/AI/AI.php', 'getTokenFromRequest', 'static ') . '}',
            'videos/configuration.php' => file_get_contents(dirname(__DIR__) . '/fixtures/token-disclosure-configuration.php'),
            'objects/user.php' => '<?php',
            'plugin/Live/Objects/LiveTransmition.php' => '<?php',
            'plugin/Live/Objects/Live_restreams_logs.php' => '<?php',
            'plugin/VideoTags/Objects/TagsTypes.php' => '<?php',
        ];
        foreach (array_unique(array_column(self::endpoints(), 0)) as $endpoint) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $endpoint);
            $files[$endpoint] = preg_replace('/^<\?php/', "<?php\nnamespace {$namespace};\nuse stdClass;\n", $source, 1);
        }
        foreach ($files as $path => $content) {
            if (!is_dir(dirname(self::$root . $path))) {
                mkdir(dirname(self::$root . $path), 0777, true);
            }
            file_put_contents(self::$root . $path, $content);
        }
    }

    public static function tearDownAfterClass(): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir(self::$root);
    }

    protected function setUp(): void
    {
        $this->savedGlobal = $GLOBALS['global'] ?? null;
        $this->savedServer = $_SERVER;
        $_SERVER['HTTP_USER_AGENT'] = 'fixture';
        $GLOBALS['global'] = ['salt' => self::SALT, 'saltV2' => self::SALT_V2, 'systemRootPath' => self::$root];
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->savedGlobal;
        $_SERVER = $this->savedServer;
    }

    /** What getToken() issued before the fix. */
    private function legacyToken($timeout = 300, $salt = '', $installationSalt = self::SALT)
    {
        return encryptString(['salt' => $installationSalt . $salt, 'timezone' => date_default_timezone_get(), 'videos_id' => 0,
            'time' => time() + min(0, $timeout), 'timeout' => time() + $timeout]);
    }

    public function testTokenPlaintextDoesNotContainTheInstallationSalt()
    {
        foreach ([getToken(300), getToken(), getToken(60, 'EncoderChunkUpload'), Live::getStandAloneToken()] as $token) {
            $plaintext = decryptString($token);
            $this->assertIsObject(json_decode($plaintext));
            $this->assertStringNotContainsString(self::SALT, $plaintext);
            $this->assertStringNotContainsString(self::SALT_V2, $plaintext);
            foreach (['md5', 'sha1', 'sha256'] as $algorithm) {
                $this->assertStringNotContainsString(hash($algorithm, self::SALT), $plaintext);
            }
            // the salt of an old installation can be guessed, so an HMAC made only with it would confirm the guess
            $this->assertStringNotContainsString(hash_hmac('sha256', 'avideo-token|', self::SALT), $plaintext);
        }
    }

    public function testNewAndLegacyTokensAreAccepted()
    {
        $this->assertTrue(verifyToken(getToken(300)));
        $this->assertTrue(verifyToken(getToken()));
        $this->assertTrue(verifyToken(getToken(300, 'SchedulerCallback'), 'SchedulerCallback'));
        $this->assertTrue(verifyTokenSocket(getToken(43200)));
        $this->assertTrue(verifyToken($this->legacyToken()));
        $this->assertTrue(verifyToken($this->legacyToken(300, 'SchedulerCallback'), 'SchedulerCallback'));
        $this->assertTrue(verifyTokenSocket($this->legacyToken()));
        $this->assertTrue(Live::isStandAloneTokenData(json_decode(decryptString(Live::getStandAloneToken()), true)));
        $this->assertTrue(Live::isStandAloneTokenData(json_decode(decryptString($this->legacyToken(60, 'LiveStandAloneFiles')), true)));
    }

    public function testInstallationWithoutSaltV2KeepsWorking()
    {
        unset($GLOBALS['global']['saltV2']);
        $this->assertTrue(verifyToken(getToken(300)));
        $this->assertStringNotContainsString(self::SALT, decryptString(getToken(300)));
    }

    public function testLegacyAndCurrentTokensWithOldInstallationSettings()
    {
        $request = $_REQUEST;
        try {
            foreach ([['salt' => '', 'saltV2' => self::SALT_V2], ['salt' => self::SALT], ['salt' => '']] as $settings) {
                $GLOBALS['global'] = $settings + ['systemRootPath' => self::$root];
                foreach (['', 'EncoderChunkUpload', 'SchedulerCallback', 'LiveStandAloneFiles'] as $purpose) {
                    foreach ([getToken(300, $purpose), $this->legacyToken(300, $purpose, $settings['salt'])] as $token) {
                        $this->assertTrue(verifyToken($token, $purpose));
                        $this->assertSame($purpose === '', verifyTokenSocket($token));
                        $this->assertSame($purpose === 'LiveStandAloneFiles', Live::isStandAloneTokenData(json_decode(decryptString($token), true)));
                        $_REQUEST['globalToken'] = $token;
                        $this->assertSame($purpose === '', isGlobalTokenValid());
                        if ($purpose === '') {
                            forbidIfInvalidToken();
                        }
                    }
                }
            }
        } finally {
            $_REQUEST = $request;
        }
    }

    public function testWrongSaltIsRefused()
    {
        $token = getToken(300);
        $this->assertFalse(verifyToken($token, 'SchedulerCallback'));
        $this->assertFalse(verifyToken(getToken(300, 'SchedulerCallback')));
        $this->assertFalse(verifyToken(getToken(300, 'SchedulerCallback'), 'EncoderChunkUpload'));
        $this->assertFalse(verifyTokenSocket(getToken(300, 'SchedulerCallback')));
        $this->assertFalse(verifyToken($this->legacyToken(), 'SchedulerCallback'));
        $this->assertFalse(verifyToken($this->legacyToken(300, '', 'other-installation')));
        $this->assertFalse(verifyTokenSocket($this->legacyToken(300, '', 'other-installation')));
        $GLOBALS['global']['salt'] = 'other-installation';
        $this->assertFalse(verifyToken($token));
        $this->assertFalse(verifyTokenSocket($token));
    }

    public function testMalformedPayloadsAreRefused()
    {
        $valid = json_decode(decryptString(getToken(300)), true);
        foreach (['saltVerifier' => ['', null, 0, true, [$valid['saltVerifier']]], 'salt' => [self::SALT]] as $field => $values) {
            foreach ($values as $value) {
                $payload = array_merge($valid, ['saltVerifier' => 'wrong'], [$field => $value]);
                $this->assertFalse(verifyToken(encryptString($payload)), $field . '=' . json_encode($value));
            }
        }
        unset($valid['saltVerifier']);
        $this->assertFalse(verifyToken(encryptString($valid)));
        foreach (['[1]', '"text"', '5', 'text'] as $plaintext) {
            $this->assertFalse(verifyToken(encryptString($plaintext)));
        }
    }

    public function testLifetimeIsUnchanged()
    {
        $payload = json_decode(decryptString(getToken(60)));
        $this->assertSame(60, $payload->timeout - $payload->time);
        $this->assertFalse(verifyToken(getToken(-10)));
        $this->assertFalse(verifyToken($this->legacyToken(-10)));
        $this->assertFalse(verifyTokenSocket($this->legacyToken(-10)));
    }

    public function testUpdatingThePluginRestartsASocketServerThatOnlyKnowsTheOldTokens()
    {
        $run = function ($installedVersion, $scheduler, $active, $socket = true, $commandId = 1) {
            AVideoPlugin::$installedVersion = $installedVersion;
            AVideoPlugin::$scheduler = $scheduler;
            AVideoPlugin::$socket = $socket;
            Scheduler::$active = $active;
            Scheduler::$commands = [];
            Scheduler::$commandId = $commandId;
            AVideoLog::$warnings = [];
            $this->assertTrue((new YPTSocket())->updateScript());
            $this->assertSame($commandId === false ? 1 : 0, count(AVideoLog::$warnings));
            return Scheduler::$commands;
        };
        $this->assertSame(['SocketRestart'], $run('2.3', true, true));
        $this->assertSame(['SocketRestart'], $run('2.4', true, true));
        $this->assertSame(['SocketRestart'], $run('2.4', true, true, true, false));
        $this->assertStringContainsString('manually', AVideoLog::$warnings[0]);
        $this->assertSame([], $run('2.5', true, true));
        $this->assertSame([], $run((new YPTSocket())->getPluginVersion(), true, true));
        $this->assertSame([], $run('2.4', false, true));
        $this->assertSame([], $run('2.4', true, false));
        // Scheduler::run() never finishes a SocketRestart while YPTSocket is disabled, so it would retry it on every run
        $this->assertSame([], $run('2.4', true, true, false));
    }

    public static function endpoints()
    {
        return [
            'live playlist' => ['plugin/Live/m3u8.php', 'uuid', []],
            'tag subscription' => ['plugin/VideoTags/subscribe.json.php', 'encryptedIdAndUser', []],
            'restream log callback' => ['plugin/Live/view/Live_restreams_logs/add.json.php', 'responseToken', []],
            'PayPal subscription' => ['plugin/YPTWallet/plugins/YPTWalletPayPal/requestSubscriptionV2.json.php', 'hash', []],
            'AI callback' => ['plugin/AI/receiveAsync.json.php', 'token', ['response' => 'x', 'type' => 'none']],
        ];
    }

    /** Runs a copy of the real endpoint and returns [body, status, headers, rate-limit keys]. */
    private function request($endpoint, array $request, $users_id = 0, $isAdmin = false)
    {
        file_put_contents(self::$root . 'request.json', json_encode(['global' => $GLOBALS['global'], 'request' => $request, 'users_id' => $users_id, 'isAdmin' => $isAdmin]));
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0',
            '-d', 'auto_prepend_file=' . self::$root . 'headers.php', basename($endpoint)],
            [1 => ['pipe', 'w'], 2 => ['file', self::$root . 'stderr.txt', 'w']], $pipes, dirname(self::$root . $endpoint));
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);
        $parts = explode("\n--ENDPOINT-DONE--", $output);
        $stderr = file_get_contents(self::$root . 'stderr.txt');
        $this->assertCount(2, $parts, $output . $stderr);
        $this->assertSame('', $stderr);
        return array_merge([$parts[0]], json_decode($parts[1], true));
    }

    /** @dataProvider endpoints */
    public function testCorruptedAndUnrelatedCiphertextsGetTheSameAnswer($endpoint, $parameter, $extra)
    {
        $ciphertext = base64_decode(base64_decode(encryptString(str_repeat('a', 40))));
        $corrupted = '';
        for ($bit = 1; $bit < 256 && $corrupted === ''; $bit++) {
            // changing the last block breaks the padding for almost every value
            $changed = $ciphertext;
            $changed[strlen($changed) - 1] = chr(ord($changed[strlen($changed) - 1]) ^ $bit);
            $candidate = base64_encode(base64_encode($changed));
            $corrupted = decryptString($candidate) === false ? $candidate : '';
        }
        $this->assertNotSame('', $corrupted);

        $expected = $this->request($endpoint, [$parameter => $corrupted] + $extra);
        $this->assertNotSame('', $expected[0]);
        $this->assertSame(in_array($parameter, ['responseToken', 'token'], true) ? 403 : 200, $expected[1]);
        $this->assertSame($parameter === 'uuid' ? [] : ['Content-Type: application/json'], array_unique($expected[2]));
        $plaintexts = [
            'binary' => "\x01\xfe\x80garbage\xff", 'text' => 'plain text', 'broken JSON' => '{"5', 'JSON list' => '["5"]',
            'other object' => '{"a":1}', 'playback list' => '{"m3u8":["abc"]}', 'playback text' => '{"m3u8":"plain text"}',
            'nested playback' => json_encode(['m3u8' => '{"m3u8":"abc"}']), 'empty playback' => '{"m3u8":""}', 'global token' => decryptString(getToken(300)), 'legacy token' => decryptString($this->legacyToken()),
        ];
        foreach ($plaintexts as $name => $plaintext) {
            $this->assertSame($expected, $this->request($endpoint, [$parameter => encryptString($plaintext)] + $extra), $name);
        }
        $this->assertSame($expected, $this->request($endpoint, [$parameter => 'not base64 !'] + $extra));
    }

    public function testInvalidPlaylistParametersGetTheSameAnswer()
    {
        $endpoint = 'plugin/Live/m3u8.php';
        $expected = $this->request($endpoint, ['uuid' => 'not base64 !']);
        foreach ([[], ['uuid' => ''], ['uuid' => '0'], ['uuid' => ['abc']]] as $request) {
            $this->assertSame($expected, $this->request($endpoint, $request), json_encode($request));
        }
    }

    public function testLivePlaylistStillPlaysEveryStreamNameFormat()
    {
        $indexedKey = Live::getLiveKeyFromRequest(str_repeat('a', 220), str_repeat('b', 90), 25);
        foreach ([$indexedKey, '65f0c1d2e3a4b5c6', 'abc123-1', 'abc123-teste_25', 'abc123_hi', 'My.Custom-Key~1', 'transmissão', 'cam[1]', '{studio}'] as $key) {
            // the current token, and the one in pages opened before it existed
            foreach ([Live::getPlaybackToken($key), encryptString($key)] as $uuid) {
                [$body, $status, $headers] = $this->request('plugin/Live/m3u8.php', ['uuid' => $uuid]);
                $this->assertStringContainsString("#https://live.invalid/live/{$key}.m3u8", $body);
                $this->assertStringContainsString('https://live.invalid/live/segment.ts', $body);
                $this->assertSame([200, ['Content-Type: audio/x-mpegurl']], [$status, $headers]);
            }
        }
    }

    public function testTagSubscriptionStillWorksAndNeverReturnsOtherPayloads()
    {
        $endpoint = 'plugin/VideoTags/subscribe.json.php';
        $hash = encryptString(['tags_id' => 7, 'users_id' => 5]);
        $response = json_decode($this->request($endpoint, ['encryptedIdAndUser' => $hash, 'add' => 1], 5)[0], true);
        $this->assertFalse($response['error']);
        $this->assertSame([7, 5, 'Tag subscribed'], [$response['tags_id'], $response['users_id'], $response['msg']]);
        $this->assertArrayNotHasKey('decryptedIdAndUser', $response);
        $response = json_decode($this->request($endpoint, ['encryptedIdAndUser' => $hash, 'add' => 0], 5)[0], true);
        $this->assertSame([false, 'Tag unsubscribed'], [$response['error'], $response['msg']]);
        $this->assertArrayNotHasKey('decryptedIdAndUser', $response);

        $response = json_decode($this->request($endpoint, ['encryptedIdAndUser' => $hash], 6)[0], true);
        $this->assertSame('users_id error', $response['msg']);
        $this->assertArrayNotHasKey('decryptedIdAndUser', $response);
    }

    public static function incompleteData()
    {
        return [
            ['plugin/VideoTags/subscribe.json.php', 'encryptedIdAndUser', ['tags_id' => 7]],
            ['plugin/Live/view/Live_restreams_logs/add.json.php', 'responseToken', ['users_id' => 5]],
            ['plugin/Live/view/Live_restreams_logs/add.json.php', 'responseToken', ['users_id' => 5, 'liveTransmitionHistory_id' => 30]],
            ['plugin/YPTWallet/plugins/YPTWalletPayPal/requestSubscriptionV2.json.php', 'hash', ['total' => '9.90']],
            ['plugin/AI/receiveAsync.json.php', 'token', ['ai_responses_id' => 42], ['type' => 'translation', 'response' => ['vtt' => 'WEBVTT', 'lang' => 'en', 'text' => 'Hello', 'total_price' => 1]]],
        ];
    }

    /** @dataProvider incompleteData */
    public function testIncompleteCallbackDataUsesTheSameInvalidResponse($endpoint, $parameter, $data, $extra = [])
    {
        $token = $parameter === 'token' ? encryptSignedToken($data, 'ai-callback') : encryptString($data);
        $this->assertSame($this->request($endpoint, [$parameter => 'invalid'] + $extra), $this->request($endpoint, [$parameter => $token] + $extra));
    }

    public function testAiCallbackRefusesACompleteTokenWithoutSignature()
    {
        $extra = ['type' => 'translation', 'response' => ['vtt' => 'WEBVTT', 'lang' => 'en', 'text' => 'Hello', 'total_price' => 1]];
        $token = encryptString(['videos_id' => 18, 'users_id' => 5, 'ai_responses_id' => 42, 'param' => [], 'created' => time()]);
        $this->assertSame($this->request('plugin/AI/receiveAsync.json.php', ['token' => 'invalid'] + $extra),
            $this->request('plugin/AI/receiveAsync.json.php', ['token' => $token] + $extra));
        $this->assertFileDoesNotExist(self::$root . '18-en.vtt');
    }

    public function testAiTranslationCallbackSavesTheResponse()
    {
        $vtt = "WEBVTT\n\n";
        [$body, $status, $headers] = $this->request('plugin/AI/receiveAsync.json.php', [
            'token' => AI::getTokenForVideo(17, 42, []), 'type' => 'translation',
            'response' => ['vtt' => $vtt, 'lang' => 'en', 'text' => 'Hello', 'total_price' => 1],
        ]);
        $response = json_decode($body, true);
        $this->assertSame([200, ['Content-Type: application/json']], [$status, $headers]);
        $this->assertSame([false, 42, strlen($vtt)], [$response['error'], $response['Ai_transcribe_responses'], $response['vttsaved']]);
        $this->assertSame($vtt, file_get_contents(self::$root . '17-en.vtt'));
    }

    public function testRestreamLogCallbackStillAcceptsItsToken()
    {
        $endpoint = 'plugin/Live/view/Live_restreams_logs/add.json.php';
        $token = ['users_id' => 5, 'time' => time(), 'liveTransmitionHistory_id' => 30, 'live_restreams_ids' => [3]];
        $post = ['live_restreams_id' => 3, 'restreamerURL' => '', 'm3u8' => '', 'logFile' => 'ffmpeg_restreamer_5_x.log'];
        $this->assertSame('{"error":false,"msg":""}', trim($this->request($endpoint, ['responseToken' => encryptString($token)] + $post)[0]));
        $token['time'] = time() - 3600;
        $this->assertStringContainsString('Token expired', $this->request($endpoint, ['responseToken' => encryptString($token)] + $post)[0]);
        // administrators are not limited by user or age, as before
        unset($token['users_id']);
        $this->assertSame('{"error":false,"msg":""}', trim($this->request($endpoint, ['responseToken' => encryptString($token)] + $post, 1, true)[0]));
    }

    public function testReverseRestreamCanHaveANullHistoryId()
    {
        $token = ['users_id' => 5, 'time' => time(), 'liveTransmitionHistory_id' => null, 'live_restreams_ids' => [0]];
        $post = ['responseToken' => encryptString($token), 'live_restreams_id' => 0, 'restreamerURL' => '', 'm3u8' => '', 'logFile' => ''];
        [$body] = $this->request('plugin/Live/view/Live_restreams_logs/add.json.php', $post);
        $this->assertFalse(json_decode($body)->error);
    }

    public function testPayPalSubscriptionStillStarts()
    {
        $hash = encryptString(json_encode(['total' => '9.90', 'currency' => 'USD', 'frequency' => 'Month', 'interval' => 1,
            'name' => 'Plan', 'json' => '', 'trialDays' => 0, 'addFunds_Success' => '']));
        $response = json_decode($this->request('plugin/YPTWallet/plugins/YPTWalletPayPal/requestSubscriptionV2.json.php', ['hash' => $hash], 5)[0], true);
        $this->assertSame(['error' => false, 'msg' => '', 'approvalLink' => 'https://paypal.invalid/9.90/USD'], $response);
    }
}
