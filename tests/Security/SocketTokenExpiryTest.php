<?php

namespace Tests\Security\SocketTokenExpiry {

    /** Test doubles for the helpers the extracted socket functions call (resolved in this namespace first). */
    class Stub
    {
        public static $ip = '127.0.0.1';
    }

    class User
    {
        public static function getId() { return 1; }
        public static function isAdmin() { return true; }
        public static function getNameIdentification() { return 'Test admin'; }
    }

    class AVideoPlugin
    {
        public static function isEnabledByName($name) { return false; }
    }

    function isCommandLineInterface() { return true; }
    function get_browser_name() { return 'Test browser'; }
    function getOS() { return 'Test OS'; }
    function getDeviceID($create) { return 'test-device'; }
    function getSelfURI() { return '/test'; }
    function getVideos_id() { return 0; }
    function isLive() { return false; }
    function addSocketLivePublicIdToLiveKey($live_key) { return $live_key; }
    function getToken($timeout) {
        global $global;
        return encryptString(['salt' => $global['salt'], 'time' => time(), 'timeout' => time() + $timeout]);
    }

    function encryptString($value)
    {
        return base64_encode(is_string($value) ? $value : json_encode($value));
    }

    function decryptString($value)
    {
        return base64_decode((string) $value);
    }

    function _json_decode($value)
    {
        return json_decode((string) $value);
    }

    function getRealIpAddr()
    {
        return Stub::$ip;
    }

    function _error_log($message, $level = '')
    {
    }
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;
    use Tests\Security\SocketTokenExpiry\Stub;

    /**
     * GHSA-g3p9-f8wp-3wj4: the socket servers (Node via worker.php, or the Ratchet servers) check every client's
     * token in a CLI process, where getRealIpAddr() is always 127.0.0.1, so the "trust localhost" exception in
     * verifyTokenSocket() accepted expired tokens from every client. An admin token joins adminsRoom (every online
     * user's IP/location/page), so admin tokens must now expire; ordinary tokens keep the old behavior.
     */
    class SocketTokenExpiryTest extends TestCase
    {
        private $previousGlobal;

        public static function setUpBeforeClass(): void
        {
            if (function_exists('Tests\Security\SocketTokenExpiry\getDecryptedInfo')) {
                return;
            }
            $source = str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . '/plugin/YPTSocket/functions.php'));
            $code = '';
            foreach (['getEncryptedInfo', 'removeSocketSelfURICredentials', 'getDecryptedInfo', 'verifyTokenSocket', 'refreshSocketAdminTimeout', 'clearSocketAdminTimeout'] as $name) {
                $start = strpos($source, "function {$name}(");
                self::assertNotFalse($start, "{$name}() not found");
                $end = strpos($source, "\n}\n", $start);
                $code .= substr($source, $start, $end - $start + 2) . "\n";
            }
            $core = str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . '/objects/functions.php'));
            foreach (['getTokenSaltVerifier', 'isTokenSaltValid'] as $name) {
                $start = strpos($core, "function {$name}(");
                self::assertNotFalse($start, "{$name}() not found");
                $code .= substr($core, $start, strpos($core, "\n}\n", $start) - $start + 2) . "\n";
            }
            eval('namespace Tests\Security\SocketTokenExpiry; use stdClass; ' . $code);
        }

        protected function setUp(): void
        {
            global $global;
            $this->previousGlobal = $global ?? null;
            $global = is_array($global) ? $global : [];
            $global['salt'] = 'socket-token-test-salt';
            $global['webSiteRootURL'] = 'https://example.test/';
            Stub::$ip = '127.0.0.1';
        }

        protected function tearDown(): void
        {
            global $global;
            $global = $this->previousGlobal;
        }

        private function envelope($isAdmin, $secondsLeft, $salt = null)
        {
            global $global;
            $now = time();
            $token = SocketTokenExpiry\encryptString([
                'salt' => $salt ?? $global['salt'],
                'time' => $now - 43200 + $secondsLeft,
                'timeout' => $now + $secondsLeft,
            ]);
            return SocketTokenExpiry\encryptString([
                'from_users_id' => $isAdmin ? 1 : 2,
                'isAdmin' => $isAdmin,
                'token' => $token,
            ]);
        }

        public function testValidTokensAreAccepted()
        {
            $this->assertNotFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(true, 3600)));
            $this->assertNotFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(false, 3600)));
        }

        public function testPreviouslyIssuedTokensAreCleanedBeforeWorkerOrPHPUse()
        {
            foreach ([true, false] as $isAdmin) {
                $info = SocketTokenExpiry\_json_decode(SocketTokenExpiry\decryptString($this->envelope($isAdmin, 3600)));
                $info->selfURI = '/plugin/Chat2/?room_users_id=5&pass=secret#chat';
                $decoded = SocketTokenExpiry\getDecryptedInfo(SocketTokenExpiry\encryptString($info));
                $this->assertSame('/plugin/Chat2/?room_users_id=5#chat', $decoded->selfURI);
                $this->assertSame($info->from_users_id, $decoded->from_users_id);
                $this->assertSame($isAdmin, $decoded->isAdmin);
            }
        }

        public function testAdminDeadlineComesFromTheValidatedInnerToken()
        {
            $info = SocketTokenExpiry\_json_decode(SocketTokenExpiry\decryptString($this->envelope(true, 3600)));
            $info->socketTokenExpiresAt = time() + 90000;
            $inner = SocketTokenExpiry\_json_decode(SocketTokenExpiry\decryptString($info->token));
            $decoded = SocketTokenExpiry\getDecryptedInfo(SocketTokenExpiry\encryptString($info));
            $this->assertSame($inner->timeout, $decoded->socketTokenExpiresAt);
        }

        public function testMobileConfigurationTokensKeepTheAccountIdentityWithoutAdministrativePresence()
        {
            $browser = SocketTokenExpiry\getDecryptedInfo(SocketTokenExpiry\getEncryptedInfo());
            $mobile = SocketTokenExpiry\getDecryptedInfo(SocketTokenExpiry\getEncryptedInfo(0, '', 'browser', false));
            $this->assertTrue($browser->isAdmin);
            $this->assertFalse($mobile->isAdmin);
            $this->assertSame($browser->from_users_id, $mobile->from_users_id);
            $this->assertFalse(property_exists($mobile, 'socketTokenExpiresAt'));
            $expiredMobile = SocketTokenExpiry\getDecryptedInfo(SocketTokenExpiry\getEncryptedInfo(-60, '', 'browser', false));
            $this->assertNotFalse($expiredMobile);
            $this->assertSame($mobile->from_users_id, $expiredMobile->from_users_id);
        }

        public function testBothMobileConfigurationEndpointsRequestOrdinarySocketTokens()
        {
            foreach (['MobileYPT', 'MobileManager'] as $plugin) {
                $source = file_get_contents(\APP_ROOT . '/plugin/' . $plugin . '/getConfiguration.json.php');
                $this->assertMatchesRegularExpression('/getWebSocketURL\((?:false|true), getEncryptedInfo\(0, \'\', \'browser\', false\)\)/', $source);
            }
        }

        public function testRatchetAdminTimerClosesSilentConnectionsAndOrdinaryTokensCannotRenewIt()
        {
            $property = new \ReflectionProperty(\React\EventLoop\Loop::class, 'instance');
            $property->setAccessible(true);
            $previousLoop = $property->getValue();
            $loop = $this->createMock(\React\EventLoop\LoopInterface::class);
            $timer = $this->createMock(\React\EventLoop\TimerInterface::class);
            $callback = null;
            $loop->expects($this->once())->method('addTimer')->willReturnCallback(function ($delay, $listener) use ($timer, &$callback) {
                $this->assertGreaterThanOrEqual(59, $delay);
                $this->assertLessThanOrEqual(61, $delay);
                $callback = $listener;
                return $timer;
            });
            $loop->expects($this->once())->method('cancelTimer')->with($timer);
            \React\EventLoop\Loop::set($loop);
            $conn = new class {
                public $closed = false;
                public $socketAdminTimer;
                public function close() { $this->closed = true; }
            };
            try {
                SocketTokenExpiry\refreshSocketAdminTimeout($conn, (object) ['isAdmin' => true, 'socketTokenExpiresAt' => time() + 60]);
                SocketTokenExpiry\refreshSocketAdminTimeout($conn, (object) ['isAdmin' => false]);
                $this->assertSame($timer, $conn->socketAdminTimer);
                $callback();
                $this->assertTrue($conn->closed);
                SocketTokenExpiry\clearSocketAdminTimeout($conn);
                $this->assertFalse(isset($conn->socketAdminTimer));
            } finally {
                $property->setValue(null, $previousLoop);
            }
        }

        public function testEveryRatchetServerSchedulesAndCleansUpTheAdminDeadline()
        {
            foreach (['Message.php', 'MessageSQLite.php', 'MessageSQLiteV2.php'] as $file) {
                $source = file_get_contents(\APP_ROOT . '/plugin/YPTSocket/' . $file);
                $this->assertStringContainsString('refreshSocketAdminTimeout($conn, $json);', $source);
                $this->assertStringContainsString('refreshSocketAdminTimeout($from, $msgObj);', $source);
                $this->assertStringContainsString('clearSocketAdminTimeout($conn);', $source);
            }
        }

        public function testExpiredAdminTokenIsRejectedInsideTheSocketServerProcess()
        {
            $this->assertFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(true, -60)));
        }

        public function testExpiredOrdinaryTokenStillWorksInsideTheSocketServerProcess()
        {
            $info = SocketTokenExpiry\getDecryptedInfo($this->envelope(false, -86400));
            $this->assertNotFalse($info);
            $this->assertSame(2, $info->from_users_id);
        }

        public function testExpiredAnonymousTokenWithoutAdminClaimStillWorksInsideTheSocketServerProcess()
        {
            $info = SocketTokenExpiry\_json_decode(SocketTokenExpiry\decryptString($this->envelope(false, -86400)));
            unset($info->isAdmin);
            $info->from_users_id = 0;
            $decoded = SocketTokenExpiry\getDecryptedInfo(SocketTokenExpiry\encryptString($info));
            $this->assertNotFalse($decoded);
            $this->assertSame(0, $decoded->from_users_id);
        }

        public function testExpiredAdminTokenIsRejectedWithoutAUserAgentOrDirectOutput()
        {
            $hadUserAgent = array_key_exists('HTTP_USER_AGENT', $_SERVER);
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
            unset($_SERVER['HTTP_USER_AGENT']);
            ob_start();
            try {
                $this->assertFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(true, -60)));
                $this->assertSame('', ob_get_contents());
            } finally {
                ob_end_clean();
                if ($hadUserAgent) {
                    $_SERVER['HTTP_USER_AGENT'] = $userAgent;
                }
            }
        }

        public function testExpiredTokenOutsideLocalhostIsRejected()
        {
            Stub::$ip = '203.0.113.7';
            $this->assertFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(false, -60)));
            $this->assertFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(true, -60)));
        }

        public function testTokenWithAnotherSaltIsRejected()
        {
            $this->assertFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(false, 3600, 'other-salt')));
            $this->assertFalse(SocketTokenExpiry\getDecryptedInfo($this->envelope(true, 3600, 'other-salt')));
        }

        public function testVerifyTokenSocketDefaultKeepsTheOldSingleArgumentBehavior()
        {
            global $global;
            $expired = SocketTokenExpiry\encryptString(['salt' => $global['salt'], 'time' => time() - 90000, 'timeout' => time() - 60]);
            $this->assertTrue(SocketTokenExpiry\verifyTokenSocket($expired));
            $this->assertFalse(SocketTokenExpiry\verifyTokenSocket($expired, true));
        }
    }
}
