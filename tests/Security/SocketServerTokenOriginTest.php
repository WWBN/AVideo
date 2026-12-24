<?php

namespace Tests\Security\SocketServerTokenOrigin {

    /** Test doubles for the helpers the extracted socket code calls (resolved in this namespace first). */
    class Stub
    {
        public static $sentFrom = 'php';
        public static $isCLI = false;
        public static $pattern = '';
        public static $socketIO = false;
        public static $wire = [];
        public static $response = '';
    }

    class Types
    {
        const TESTING = 'TESTING';
        const UNDEFINED = 'UNDEFINED';
    }

    class Connection
    {
        public $resourceId = 7;
        public function on($event, $callback) {}
        public function send($message) { Stub::$wire[] = $message; }
        public function close() {}
    }

    class Promise
    {
        public function then($ok, $error) { $ok(new Connection()); }
    }

    /** Stands for ElephantIO (sendIO). */
    class Client
    {
        public function __construct($engine) {}
        public function connect() {}
        public function emit($event, $args) { Stub::$wire[] = $args[0]; }
        public function disconnect() {}
    }

    class Version3X
    {
        public function __construct(...$args) {}
    }

    class AVideoPlugin
    {
        public static function isEnabledByName($name) { return true; }
        public static function getDataObject($name) { return (object) ['socketIO' => Stub::$socketIO]; }
    }

    class Live
    {
        public static function isSendViewersEnabled() { return true; }
        public static function getSendViewersSocketMessage($users_id, $url, $message, $server) { return ['redirectLive' => ['viewerUrl' => $url, 'users_id' => $users_id]]; }
        public static function getDropURL($key, $server) { return 'https://live.invalid/control.json.php'; }
        public static function assertRtmpCallbackAllowed() {}
    }

    class LiveTransmition
    {
        public static function keyExists($key) { return ['users_id' => 5]; }
    }

    class User
    {
        public static function getId() { return 5; }
        public static function isAdmin($users_id = 0) { return true; }
    }

    class EndpointEnd extends \RuntimeException {}

    function connect($url) { return new Promise(); }
    function endpointEnd($output) { Stub::$response = $output; throw new EndpointEnd(); }
    function getEncryptedInfo($timeOut = 0, $pattern = '', $sentFrom = 'browser') { return 'fixture-server-token'; }
    function getDecryptedInfo($token)
    {
        return (object) ['sentFrom' => Stub::$sentFrom, 'isCommandLineInterface' => Stub::$isCLI, 'send_to_uri_pattern' => Stub::$pattern, 'user_name' => 'Test user'];
    }
    function refreshSocketAdminTimeout($conn, $info) {}
    function isCommandLineInterface() { return false; }
    function isDocker() { return false; }
    function isValidURL($url) { return true; }
    function header($value) {}
    function url_get_contents(...$args) { return '{}'; }
    function removeQueryStringParameter($url, $name) { return $url; }
    function _json_encode($value) { return json_encode($value); }
    function _session_write_close() {}
    function _mysql_close() {}
    function _error_log($message, $level = '') {}
    function _log_message($message, $type = '') {}
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;
    use Tests\Security\SocketServerTokenOrigin as Fixture;
    use Tests\Security\SocketServerTokenOrigin\Stub;

    /**
     * GHSA-5mj4-54qv-p3mj: sendViewers.json.php returned the token YPTSocket::send() uses to connect, and the PHP socket
     * servers skipped the message filter for any connection holding a token with sentFrom 'php'. The response no longer
     * carries the token, and only a message signed by the server skips the filter.
     */
    class SocketServerTokenOriginTest extends TestCase
    {
        private $previousGlobals = [];

        private static function source($path)
        {
            return str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . '/' . $path));
        }

        /** Copies one production function/method, from "function name(" to the closing brace with the same indentation. */
        private static function extract($path, $name)
        {
            $matched = preg_match('/^( *)[a-z ]*?(function ' . $name . '\(.*?\n\1\}\n)/ms', self::source($path), $matches);
            self::assertSame(1, $matched, "{$name}() not found in {$path}");
            return $matches[2];
        }

        public static function setUpBeforeClass(): void
        {
            if (class_exists('Tests\Security\SocketServerTokenOrigin\YPTSocket', false)) {
                return;
            }
            $functions = self::extract('objects/functionsPHP.php', '_json_decode');
            foreach (['signSocketServerMessage', 'isSocketServerMessage', 'getSocketServerMessageSignature'] as $name) {
                $functions .= self::extract('plugin/YPTSocket/functions.php', $name);
            }
            foreach (['sendSocketMessage', 'sendSocketMessageToUsers_id', 'sendSocketErrorMessageToUsers_id', 'sendSocketSuccessMessageToUsers_id'] as $name) {
                $functions .= self::extract('objects/functionsSocket.php', $name);
            }
            $sender = '';
            foreach (['send', 'sendIO', 'sendOLD', 'cleanupSocketSendObj'] as $name) {
                $sender .= 'public static ' . self::extract('plugin/YPTSocket/YPTSocket.php', $name);
            }
            $sender = str_replace('\Ratchet\Client\connect(', 'connect(', $sender);
            $sender = preg_replace('/^\s*require_once .*$/m', '', $sender);
            eval('namespace Tests\Security\SocketServerTokenOrigin; use stdClass; use Exception; ' . $functions
                . 'class YPTSocket { public static function getWebSocketURL(...$args) { return "ws://socket.invalid?webSocketToken=" . $args[1]; }' . $sender . '}');

            foreach (['Message', 'MessageSQLite', 'MessageSQLiteV2'] as $server) {
                $code = '';
                foreach (['onMessage', 'removeAutoEvalCodeOnHTMLRecursive', 'msgToArray', 'makeSureIsArray'] as $name) {
                    $code .= 'public ' . self::extract('plugin/YPTSocket/' . $server . '.php', $name);
                }
                eval('namespace Tests\Security\SocketServerTokenOrigin; use Tests\Security\SocketServerTokenOrigin\Connection as ConnectionInterface; class ' . $server . ' {'
                    . 'public $sent = [];'
                    . 'public function setTimeout($conn) {}'
                    . 'public function msgToAll(...$args) { $this->sent[] = is_array($args[0]) ? $args[0] : $args[1]; }'
                    . 'public function msgToUsers_id($msg, $users_id) { $this->sent[] = $msg; }'
                    . 'public function msgToResourceId($msg, $id, $type = "") { $this->sent[] = [$id, $type, object_to_array($msg)]; }'
                    . 'public function msgToSelfURI($msg, $pattern) { $this->sent[] = [$pattern, $msg]; }'
                    . str_replace('\SocketMessageType', 'Types', $code) . '}');
            }
            if (!function_exists('Tests\Security\SocketServerTokenOrigin\object_to_array')) {
                eval('namespace Tests\Security\SocketServerTokenOrigin; ' . self::extract('objects/functions.php', 'object_to_array'));
            }
        }

        protected function setUp(): void
        {
            foreach (['global', 'SocketSendObj', 'SocketSendUsers_id', 'SocketSendResponseObj', 'SocketURL', 'onMessageSentTo', 'SocketGetTotals'] as $name) {
                $this->previousGlobals[$name] = $GLOBALS[$name] ?? null;
            }
            $GLOBALS['global'] = ['salt' => 'socket-origin-test-salt', 'systemRootPath' => \APP_ROOT . '/'];
            Stub::$sentFrom = 'php';
            Stub::$isCLI = false;
            Stub::$pattern = '';
            Stub::$socketIO = false;
            Stub::$wire = [];
            Stub::$response = '';
        }

        protected function tearDown(): void
        {
            foreach ($this->previousGlobals as $name => $value) {
                $GLOBALS[$name] = $value;
            }
            $_REQUEST = [];
        }

        /** Runs the real endpoint code with the real sendSocketMessage() and YPTSocket::send() code. */
        private function runEndpoint($path, $request)
        {
            $_REQUEST = $request;
            $code = preg_replace('/^\s*require_once .*$/m', '', substr(self::source($path), 5));
            $code = preg_replace('/\bdie\(/', 'endpointEnd(', $code);
            try {
                eval('namespace Tests\Security\SocketServerTokenOrigin; use stdClass; ' . $code);
            } catch (Fixture\EndpointEnd $end) {
                return Stub::$response;
            }
            $this->fail('The endpoint did not answer');
        }

        private function relay($server, $wire)
        {
            $class = 'Tests\Security\SocketServerTokenOrigin\\' . $server;
            $handler = new $class();
            $handler->onMessage(new Fixture\Connection(), $wire);
            $this->assertCount(1, $handler->sent, $server);
            return $handler->sent[0];
        }

        public static function transports()
        {
            return ['PHP server' => [false], 'Node server' => [true]];
        }

        /** @dataProvider transports */
        public function testEndpointsDoNotReturnTheServerToken($socketIO)
        {
            Stub::$socketIO = $socketIO;
            $requests = [
                ['plugin/Live/sendViewers.json.php', ['viewerUrl' => 'https://example.invalid/next', 'customMessage' => '', 'live_key' => 'own-live']],
                ['plugin/Live/socketMessageLiveOwner.json.php', ['key' => 'own-live', 'msg' => 'Hello']],
                ['plugin/Live/socketMessageLiveOwner.json.php', ['key' => 'own-live', 'msg' => 'Hello', 'error' => 1]],
            ];
            foreach ($requests as [$path, $request]) {
                Stub::$wire = [];
                $response = $this->runEndpoint($path, $request);
                $this->assertStringNotContainsString('webSocketToken', $response, $path);
                $this->assertStringNotContainsString('fixture-server-token', $response, $path);
                $decoded = json_decode($response, true);
                $this->assertFalse($decoded['error'], $path);
                $result = $decoded['sendSocketMessage'] ?? $decoded['socketResponse'][0];
                $this->assertSame(!$socketIO, $result['error'], 'the PHP server answers after the response, as before');
                $this->assertArrayNotHasKey('msgObj', $result);
                $this->assertArrayHasKey('msg', $result);
                $this->assertArrayHasKey('callbackJSFunction', $result);
                // The socket server itself still receives the token.
                $this->assertCount(1, Stub::$wire, $path);
                $this->assertSame('fixture-server-token', json_decode(Stub::$wire[0], true)['webSocketToken'], $path);
            }
        }

        public static function servers()
        {
            return [['Message'], ['MessageSQLite'], ['MessageSQLiteV2']];
        }

        /** @dataProvider servers */
        public function testConnectionWithAServerTokenIsStillFiltered($server)
        {
            $message = ['webSocketToken' => 'fixture-server-token', 'msg' => 'text', 'callback' => 'not an identifier',
                'autoEvalCodeOnHTML' => 'x', 'json' => ['title' => 'kept', 'autoEvalCodeOnHTML' => 'x', 'nested' => ['autoEvalCodeOnHTML' => 'x']]];
            foreach ([['php', false], ['php', true], ['browser', true], ['browser', false]] as [$sentFrom, $isCLI]) {
                Stub::$sentFrom = $sentFrom;
                Stub::$isCLI = $isCLI;
                foreach ([$message, $message + ['serverSignature' => str_repeat('a', 64)]] as $input) {
                    $relayed = $this->relay($server, json_encode($input));
                    $this->assertStringNotContainsString('autoEvalCodeOnHTML', json_encode($relayed));
                    $this->assertArrayNotHasKey('callback', $relayed);
                    $this->assertSame('kept', $relayed['json']['title']);
                }
            }
        }

        /** @dataProvider servers */
        public function testTestingEchoUsesTheSameFilterAndStaysOnTheRequestingConnection($server)
        {
            $message = ['webSocketToken' => 'fixture-server-token', 'msg' => Fixture\Types::TESTING,
                'callback' => 'not an identifier', 'json' => ['title' => 'kept', 'autoEvalCodeOnHTML' => 'fixture()']];
            [$id, $type, $echo] = $this->relay($server, json_encode($message));
            $this->assertSame(7, $id);
            $this->assertSame(Fixture\Types::TESTING, $type);
            $this->assertSame(['title' => 'kept'], $echo['json']);
            $this->assertArrayNotHasKey('callback', $echo);

            $signed = Fixture\signSocketServerMessage(json_encode($message));
            [, , $echo] = $this->relay($server, $signed);
            $this->assertArrayNotHasKey('serverSignature', $echo);
            $this->assertSame($message['json'], $echo['json']);
        }

        /** @dataProvider servers */
        public function testSignedResourceAndUriRoutesPreserveLargeMessages($server)
        {
            $GLOBALS['global']['saltV2'] = 'fixture-v2';
            $message = ['webSocketToken' => 'fixture-server-token', 'resourceId' => 12,
                'msg' => str_repeat("Título / \"x\"\n", 8192), 'json' => ['autoEvalCodeOnHTML' => 'fixture()']];
            $wire = Fixture\signSocketServerMessage(json_encode($message));
            $GLOBALS['global']['salt'] = 'different-legacy-value';
            [$id, , $direct] = $this->relay($server, $wire);
            $this->assertSame(12, $id);
            $this->assertArrayNotHasKey('serverSignature', $direct);
            $this->assertSame($message['msg'], $direct['msg']);
            $this->assertSame($message['json'], $direct['json']);

            Stub::$pattern = '/chat/';
            [$pattern, $byUri] = $this->relay($server, $wire);
            $this->assertSame(Stub::$pattern, $pattern);
            $this->assertSame($direct, $byUri);
        }

        /** @dataProvider servers */
        public function testServerMessagesAreRelayedUnchanged($server)
        {
            $msg = ['stats' => ['total' => 1.5, 'empty' => new \stdClass(), 'title' => "Título / \"x\""], 'autoEvalCodeOnHTML' => 'fixture()'];
            foreach ([0, 9] as $users_id) {
                Stub::$wire = [];
                Fixture\sendSocketMessage($msg, 'socketRemoveLiveLinks', $users_id);
                $this->assertCount(1, Stub::$wire);
                $relayed = $this->relay($server, Stub::$wire[0]);
                $this->assertSame('fixture()', $relayed['json']['autoEvalCodeOnHTML']);
                $this->assertSame("Título / \"x\"", $relayed['json']['stats']['title']);
                $this->assertSame('socketRemoveLiveLinks', $relayed['callback']);
                $this->assertSame($users_id, $relayed['to_users_id']);
                $this->assertArrayNotHasKey('serverSignature', $relayed, 'clients never receive the signature');
            }
        }

        /** @dataProvider servers */
        public function testASignatureIsValidOnlyForItsOwnMessageAndInstallation($server)
        {
            Fixture\sendSocketMessage(['autoEvalCodeOnHTML' => 'fixture()'], 'socketRemoveLiveLinks', 0);
            $signed = Stub::$wire[0];
            $changed = str_replace('fixture()', 'changed()', $signed);
            $this->assertNotSame($signed, $changed);
            $this->assertArrayNotHasKey('autoEvalCodeOnHTML', $this->relay($server, $changed)['json']);

            $GLOBALS['global']['salt'] = 'another-installation';
            $this->assertArrayNotHasKey('autoEvalCodeOnHTML', $this->relay($server, $signed)['json']);

            $GLOBALS['global']['salt'] = '';
            $this->assertArrayNotHasKey('autoEvalCodeOnHTML', $this->relay($server, $signed)['json'], 'no secret, no trust');
        }
    }
}
