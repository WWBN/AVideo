<?php

namespace Tests\Security\SocketServerTokenOrigin {

    /** Test doubles for the helpers the extracted socket code calls (resolved in this namespace first). */
    class Stub
    {
        public static $wire = [];
        public static $response = '';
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

    function endpointEnd($output) { Stub::$response = $output; throw new EndpointEnd(); }
    function getEncryptedInfo($timeOut = 0, $pattern = '', $sentFrom = 'browser') { return 'fixture-server-token'; }
    function isCommandLineInterface() { return false; }
    function isDocker() { return false; }
    function isValidURL($url) { return true; }
    function header($value) {}
    function url_get_contents(...$args) { return '{}'; }
    function removeQueryStringParameter($url, $name) { return $url; }
    function _json_encode($value) { return json_encode($value); }
    function _session_write_close() {}
    function _error_log($message, $level = '') {}
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;
    use Tests\Security\SocketServerTokenOrigin as Fixture;
    use Tests\Security\SocketServerTokenOrigin\Stub;

    /**
     * GHSA-5mj4-54qv-p3mj: sendViewers.json.php returned the token YPTSocket::send() uses to connect. The response no
     * longer carries the token.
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
            foreach (['sendSocketMessage', 'sendSocketMessageToUsers_id', 'sendSocketErrorMessageToUsers_id', 'sendSocketSuccessMessageToUsers_id'] as $name) {
                $functions .= self::extract('objects/functionsSocket.php', $name);
            }
            $sender = '';
            foreach (['send', 'sendIO', 'cleanupSocketSendObj'] as $name) {
                $sender .= 'public static ' . self::extract('plugin/YPTSocket/YPTSocket.php', $name);
            }
            eval('namespace Tests\Security\SocketServerTokenOrigin; use stdClass; use Exception; ' . $functions
                . 'class YPTSocket { public static function getWebSocketURL(...$args) { return "ws://socket.invalid?webSocketToken=" . $args[1]; }' . $sender . '}');
        }

        protected function setUp(): void
        {
            foreach (['global', 'SocketSendObj', 'SocketSendUsers_id', 'SocketSendResponseObj', 'SocketURL'] as $name) {
                $this->previousGlobals[$name] = $GLOBALS[$name] ?? null;
            }
            $GLOBALS['global'] = ['salt' => 'socket-origin-test-salt', 'systemRootPath' => \APP_ROOT . '/'];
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

        public function testEndpointsDoNotReturnTheServerToken()
        {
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
                $this->assertFalse($result['error'], $path);
                $this->assertArrayNotHasKey('msgObj', $result);
                $this->assertArrayHasKey('msg', $result);
                $this->assertArrayHasKey('callbackJSFunction', $result);
                // The socket server itself still receives the token.
                $this->assertCount(1, Stub::$wire, $path);
                $this->assertSame('fixture-server-token', json_decode(Stub::$wire[0], true)['webSocketToken'], $path);
            }
        }
    }
}
