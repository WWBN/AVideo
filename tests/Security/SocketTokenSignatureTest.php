<?php

namespace Tests\Security\SocketTokenSignature {

    /** Test doubles for the helpers the extracted socket functions call (resolved in this namespace first). */
    class User
    {
        public static $id = 0;
        public static $admin = false;
        public static $cli = false;
        public static function getId() { return self::$id; }
        public static function isAdmin() { return self::$admin; }
        public static function getNameIdentification() { return 'Test user "é"'; }
    }

    class AVideoPlugin
    {
        public static function isEnabledByName($name) { return $name === 'User_location'; }
    }

    class User_Location
    {
        public static function getThisUserLocation() { return ['country_name' => 'Test/Land', 'latitude' => 0.1, 'longitude' => -46.633309]; }
    }

    function isCommandLineInterface() { return User::$cli; }
    // The inner token and the enclosing connection data can be issued in different seconds.
    function time() { static $now = 1800000000; return ++$now; }
    function get_browser_name() { return 'Test browser'; }
    function getOS() { return 'Test OS'; }
    function getDeviceID($create) { return 'test-device'; }
    function getSelfURI() { return 'https://example.test/video/1'; }
    function getVideos_id() { return 0; }
    function isLive() { return false; }
    function getRealIpAddr() { return '127.0.0.1'; }
    function addSocketLivePublicIdToLiveKey($live_key) { return is_object($live_key) ? (array) $live_key : $live_key; }
    function _error_log($message, $level = '') {}
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;
    use Tests\Security\SocketTokenSignature as Socket;

    /**
     * GHSA-rvrr-3w52-3523: encryptString() has no integrity check, so a socket token is trusted only when its whole
     * content carries this site's signature. Unsigned tokens (issued before the signature existed) stay anonymous.
     * Runs the real encryptString()/decryptString()/getToken() code.
     */
    class SocketTokenSignatureTest extends TestCase
    {
        private $previousGlobal;
        private $previousRequest;

        public static function setUpBeforeClass(): void
        {
            if (function_exists('Tests\Security\SocketTokenSignature\getDecryptedInfo')) {
                return;
            }
            $sources = [
                // Every function of the file before the message type constants, so a new helper needs no change here.
                '/plugin/YPTSocket/functions.php' => null,
                '/objects/functions.php' => ['encrypt_decrypt', 'encryptString', 'decryptString', 'getTokenSaltVerifier', 'isTokenSaltValid', 'getToken'],
                '/objects/functionsPHP.php' => ['_json_decode'],
            ];
            $code = '';
            foreach ($sources as $file => $names) {
                $source = str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . $file));
                if ($names === null) {
                    $end = strpos($source, "\nclass SocketMessageType");
                    self::assertNotFalse($end, "class SocketMessageType not found in {$file}");
                    $code .= substr($source, strlen("<?php\n"), $end - strlen("<?php\n")) . "\n";
                    continue;
                }
                foreach ($names as $name) {
                    $start = strpos($source, "\nfunction {$name}(");
                    self::assertNotFalse($start, "{$name}() not found in {$file}");
                    $code .= substr($source, $start, strpos($source, "\n}\n", $start) - $start + 2) . "\n";
                }
            }
            eval('namespace Tests\Security\SocketTokenSignature; use stdClass; ' . $code);
        }

        protected function setUp(): void
        {
            global $global;
            $this->previousGlobal = $global ?? null;
            $this->previousRequest = $_REQUEST;
            $global = is_array($global) ? $global : [];
            $global['salt'] = 'socket-signature-test-salt';
            $global['saltV2'] = 'socket-signature-test-salt-v2';
            $global['systemRootPath'] = '/var/www/html/AVideo/';
            $global['webSiteRootURL'] = 'https://example.test/';
            $_REQUEST = [];
            Socket\User::$id = 0;
            Socket\User::$admin = false;
            Socket\User::$cli = false;
        }

        protected function tearDown(): void
        {
            global $global;
            $global = $this->previousGlobal;
            $_REQUEST = $this->previousRequest;
        }

        private function plain($token)
        {
            return json_decode(Socket\decryptString($token));
        }

        private function assertAnonymous($info)
        {
            $this->assertIsObject($info);
            $this->assertSame(0, $info->from_users_id);
            $this->assertFalse($info->isAdmin);
            $this->assertSame('browser', $info->sentFrom);
            $this->assertFalse($info->isCommandLineInterface);
            $this->assertSame('', $info->send_to_uri_pattern);
            // Node copies every returned field into the connection, so nothing else may come from the token.
            foreach (['user_name', 'users_id', 'id', 'ip', 'yptDeviceId', 'location', 'socketTokenExpiresAt', 'signature'] as $name) {
                $this->assertFalse(property_exists($info, $name), $name);
            }
        }

        public function identities()
        {
            return [
                'anonymous' => [0, false, 'browser', '', false],
                'logged in' => [7, false, 'browser', '', false],
                'admin' => [1, true, 'browser', '', false],
                'server message' => [1, true, 'php', 'Chat_polls.chat_poll.php', false],
                'CLI message' => [0, false, 'php', 'Chat_polls.chat_poll.php', true],
            ];
        }

        /** @dataProvider identities */
        public function testIssuedTokenIsAcceptedWithTheSameFields($id, $admin, $sentFrom, $pattern, $cli)
        {
            Socket\User::$id = $id;
            Socket\User::$admin = $admin;
            Socket\User::$cli = $cli;
            $_REQUEST['webSocketVideos_id'] = 15;
            $_REQUEST['webSocketSelfURI'] = 'https://example.test/video/15?t="signature":"x"}';
            $_REQUEST['webSocketLiveKey'] = '{"key":"live-é","live_servers_id":2,"signature":"x","n":0.1,"o":{},"l":[]}';
            $token = Socket\getEncryptedInfo(0, $pattern, $sentFrom);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+={0,2}$/D', $token);

            $expected = $this->plain($token);
            unset($expected->signature);
            if ($admin) {
                $inner = $this->plain($expected->token);
                $this->assertSame(43200, $inner->timeout - $inner->time);
                $expected->socketTokenExpiresAt = $inner->timeout;
            }
            $info = Socket\getDecryptedInfo($token);
            $this->assertEquals($expected, $info);
            $this->assertSame($id, $info->from_users_id);
            $this->assertSame($admin, $info->isAdmin);
            $this->assertSame($sentFrom, $info->sentFrom);
            $this->assertSame($pattern, $info->send_to_uri_pattern);
            $this->assertSame($cli, $info->isCommandLineInterface);
            $this->assertSame('live-é', $info->live_key->key);
            $this->assertSame('x', $info->live_key->signature);
        }

        public function testTokenIsAcceptedWhenTheWorkerFormatsFloatsDifferently()
        {
            // The web server and the CLI worker can have different php.ini files.
            Socket\User::$id = 7;
            $previous = ini_set('serialize_precision', '17');
            try {
                $token = Socket\getEncryptedInfo();
            } finally {
                ini_set('serialize_precision', $previous);
            }
            $this->assertStringContainsString('0.10000000000000001', Socket\decryptString($token));
            $this->assertSame(7, Socket\getDecryptedInfo($token)->from_users_id);
        }

        public function testChangedFieldsAreNotTrusted()
        {
            Socket\User::$id = 7;
            $token = Socket\getEncryptedInfo();
            $changes = [
                ['isAdmin' => true], ['from_users_id' => 1], ['isAdmin' => true, 'from_users_id' => 1],
                ['send_to_uri_pattern' => 'x'], ['sentFrom' => 'php'], ['users_id' => 1, 'id' => 'x'], ['ip' => '127.0.0.2'],
            ];
            foreach ($changes as $change) {
                $info = $this->plain($token);
                foreach ($change as $name => $value) {
                    $info->$name = $value;
                }
                $this->assertAnonymous(Socket\getDecryptedInfo(Socket\encryptString(json_encode($info))));
            }
        }

        public function testSignatureOfAnotherTokenOrInstallationIsNotAccepted()
        {
            global $global;
            Socket\User::$id = 7;
            $ordinary = $this->plain(Socket\getEncryptedInfo());
            $other = $this->plain(Socket\getEncryptedInfo(0, 'other'));
            $ordinary->signature = $other->signature;
            $this->assertAnonymous(Socket\getDecryptedInfo(Socket\encryptString(json_encode($ordinary))));

            $info = $this->plain(Socket\getEncryptedInfo());
            foreach ([null, '', 0, true, [], str_repeat('0', 64)] as $signature) {
                $info->signature = $signature;
                $this->assertAnonymous(Socket\getDecryptedInfo(Socket\encryptString(json_encode($info))));
            }

            // Same encryption key, different installation salt: neither the token nor its nested token is valid here.
            $global['salt'] = 'another-installation';
            $foreign = Socket\getEncryptedInfo();
            $global['salt'] = 'socket-signature-test-salt';
            $this->assertFalse(Socket\getDecryptedInfo($foreign));
        }

        public function testContentAddedAroundASignedTokenIsNotTrusted()
        {
            Socket\User::$id = 7;
            $json = Socket\decryptString(Socket\getEncryptedInfo());
            foreach ([$json . ' ', ' ' . $json, '{"isAdmin":false,' . substr($json, 1), substr($json, 0, -1) . ',"isAdmin":true}'] as $changed) {
                $this->assertAnonymous(Socket\getDecryptedInfo(Socket\encryptString($changed)));
            }
        }

        public function testUnsignedTokenKeepsOnlyAnAnonymousConnection()
        {
            Socket\User::$id = 1;
            Socket\User::$admin = true;
            Socket\User::$cli = true;
            $_REQUEST['webSocketVideos_id'] = 15;
            $_REQUEST['webSocketSelfURI'] = 'https://example.test/live/1?user=a&pass=secret';
            $_REQUEST['webSocketLiveKey'] = '{"key":"live","live_servers_id":2,"liveLink":"abc123","users_id":42,"location":{"user_name":"owner"}}';
            $info = $this->plain(Socket\getEncryptedInfo(0, 'x', 'php'));
            unset($info->signature);
            $decoded = Socket\getDecryptedInfo(Socket\encryptString(json_encode($info)));
            $this->assertAnonymous($decoded);
            $this->assertSame(15, $decoded->videos_id);
            $this->assertSame('live', $decoded->live_key->key);
            $this->assertSame(2, $decoded->live_key->live_servers_id);
            $this->assertSame('abc123', $decoded->live_key->liveLink);
            $this->assertSame(['key', 'live_servers_id', 'liveLink'], array_keys((array) $decoded->live_key));
            $this->assertSame('https://example.test/live/1?user=a', $decoded->selfURI);

            // Values of an unexpected type are dropped instead of reaching the socket server.
            $info->videos_id = ['x'];
            $info->selfURI = ['x'];
            $info->live_key = ['key' => ['x'], 'live_servers_id' => ['x'], 'liveLink' => ['x']];
            $decoded = Socket\getDecryptedInfo(Socket\encryptString(json_encode($info)));
            $this->assertSame(0, $decoded->videos_id);
            $this->assertSame('', $decoded->selfURI);
            $this->assertEmpty((array) $decoded->live_key);
        }

        public function testExpiredUnsignedAdminTokenIsStillRefused()
        {
            Socket\User::$id = 1;
            Socket\User::$admin = true;
            $info = $this->plain(Socket\getEncryptedInfo(-60));
            unset($info->signature);
            $this->assertFalse(Socket\getDecryptedInfo(Socket\encryptString(json_encode($info))));
            $this->assertFalse(Socket\getDecryptedInfo(Socket\getEncryptedInfo(-60)));
            $this->assertFalse(Socket\getDecryptedInfo('not a token'));
        }
    }
}
