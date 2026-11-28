<?php

namespace Tests\Security\KillFFmpegRemoteCsrfStubs {

    use Tests\Security\KillFFmpegRemoteCsrfTest as T;

    class AVideoLog
    {
        public static $SECURITY = 'SECURITY';
    }

    class UserFixture
    {
        const USER_LOGGED = 0;
        const USER_NOT_FOUND = 1;
        public static $admin = false;
        protected static $loginCheckedPassword = false;
        private $fixtureUser;
        private $fixturePassword;

        public function __construct($id, $user, $password)
        {
            $this->fixtureUser = $user;
            $this->fixturePassword = $password;
        }

        public function getVerifiedCredentialsUserId($encodedPass = false)
        {
            return $this->fixturePassword === 'fixture-password'
                ? (['admin' => 7, 'other' => 8][$this->fixtureUser] ?? 0) : 0;
        }

        public static function reserveLoginAttempt($user) { return true; }
        public static function refundLoginAttempt($user) {}
        public static function logoff() { $_SESSION = []; }

        public function login($noPass = false, $encodedPass = false)
        {
            self::$loginCheckedPassword = true;
            $id = $this->getVerifiedCredentialsUserId($encodedPass);
            if (!$id) {
                return self::USER_NOT_FOUND;
            }
            $_SESSION['user'] = ['id' => $id, 'user' => $this->fixtureUser];
            return self::USER_LOGGED;
        }

        public static function isAdmin()
        {
            return self::$admin;
        }
    }

    class Forbidden extends \Exception
    {
    }

    function forbiddenPage($msg = '', $logMessage = false)
    {
        throw new Forbidden($msg);
    }

    function killFFMPEGRemote($pid, $standAloneFFMPEG = '')
    {
        T::$killed[] = $pid;
        return ['error' => false];
    }

    function header($value)
    {
    }

    function _error_log($message, $level = null)
    {
    }

    function isCommandLineInterface()
    {
        return false;
    }

    function inputToRequest() {}
    function getCDN() { return 'https://configured-cdn.example/'; }
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;

    /**
     * GHSA-f9pg-xxfp-ffvp: autoCSRFGuard() skips every /plugin/api/ file and the session cookie is
     * SameSite=None on HTTPS, so a page visited by a logged-in admin could make plugin/API/kill.ffmpeg.json.php
     * run kill -9 on any PID of the standalone FFmpeg server. The endpoint now calls forbidIfIsUntrustedRequest().
     *
     * Runs the real endpoint body with the real forbidIfIsUntrustedRequest(), isUntrustedRequest(),
     * origin/IP helpers and loginFromRequest()/getRequestCredentialsUsersId(); credential verification,
     * session persistence, CDN configuration, the remote call and forbiddenPage() are simulated.
     * The retained headerless-loopback exemption is a known release blocker, not proof of CSRF protection.
     */
    class KillFFmpegRemoteCsrfTest extends TestCase
    {
        const STUBS = 'Tests\\Security\\KillFFmpegRemoteCsrfStubs';

        public static $killed = [];

        private $saved = [];

        public static function setUpBeforeClass(): void
        {
            if (function_exists(self::STUBS . '\\isUntrustedRequest')) {
                return;
            }
            $files = [
                '/objects/functionsSecurity.php' => ['forbidIfIsUntrustedRequest', 'isUntrustedRequest'],
                '/objects/functionsAVideo.php' => ['isAVideoUserAgent', 'requestComesFromSameDomainAsMyAVideo', 'isFromCDN'],
                '/objects/functions.php' => ['getRefferOrOrigin', 'getRemoteAddrFromServerArray', 'getRealIpAddr',
                    'isLoopbackIP', 'isRequestFromTrustedProxy', 'getForwardedClientIpFromServerArray', 'isSameDomain', 'get_domain'],
            ];
            foreach ($files as $file => $names) {
                $source = file_get_contents(dirname(__DIR__, 2) . $file);
                foreach ($names as $name) {
                    $start = strpos($source, "\nfunction {$name}(");
                    if ($start === false) {
                        throw new \RuntimeException("Function {$name} not found");
                    }
                    // Follow the token extraction used by LiveStandAloneTokenTest: do not execute
                    // bootstrap statements that happen to sit between two production functions.
                    $definition = '';
                    $depth = 0;
                    $complete = false;
                    foreach (token_get_all('<?php ' . substr($source, $start)) as $token) {
                        if (is_array($token) && $token[0] === T_OPEN_TAG) {
                            continue;
                        }
                        $definition .= is_array($token) ? $token[1] : $token;
                        if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                            $depth++;
                        } elseif ($token === '}' && --$depth === 0) {
                            $complete = true;
                            break;
                        }
                    }
                    if (!$complete) {
                        throw new \RuntimeException("Incomplete function {$name}");
                    }
                    eval('namespace ' . self::STUBS . '; ' . $definition);
                }
            }
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/user.php');
            $methods = '';
            foreach ([['    public static function loginFromRequest()', '    public static function loginFromRequestToGet()'],
                ['    private static function getRequestCredentialsUsersId()', '    public static function isCaptchaNeed()']] as [$from, $to]) {
                $start = strpos($source, $from);
                $end = $start === false ? false : strpos($source, $to, $start);
                if ($start === false || $end === false) {
                    throw new \RuntimeException("Method boundary not found: {$from}");
                }
                $methods .= substr($source, $start, $end - $start);
            }
            eval('namespace ' . self::STUBS . '; class User extends UserFixture {' . $methods . '}');
        }

        protected function setUp(): void
        {
            foreach (['global', 'AVideoMobileAPP_UA', 'AVideoEncoder_UA', 'AVideoEncoderNetwork_UA',
                'AVideoStreamer_UA', 'AVideoStorage_UA', 'AVideoRestreamer_UA', 'lastMatchedAVideoUserAgent'] as $key) {
                $this->saved['g'][$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
            }
            $this->saved['server'] = $_SERVER;
            $this->saved['request'] = $_REQUEST;
            $this->saved['session'] = [isset($_SESSION), $_SESSION ?? null];
            $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.example/'];
            foreach (['AVideoMobileAPP' => 'AVideoMobileApp', 'AVideoEncoder' => 'AVideoEncoder',
                'AVideoEncoderNetwork' => 'AVideoEncoderNetwork', 'AVideoStreamer' => 'AVideoStreamer',
                'AVideoStorage' => 'AVideoStorage', 'AVideoRestreamer' => 'AVideoRestreamer'] as $key => $agent) {
                $GLOBALS[$key . '_UA'] = $agent;
            }
            $_SERVER = ['HTTP_USER_AGENT' => 'Mozilla/5.0', 'REMOTE_ADDR' => '203.0.113.10',
                'REQUEST_METHOD' => 'POST', 'SCRIPT_NAME' => '/plugin/API/kill.ffmpeg.json.php'];
            $_REQUEST = ['pid' => '12345'];
            $_SESSION = ['user' => ['id' => 7, 'user' => 'admin', 'email' => 'admin@site.example']];
            KillFFmpegRemoteCsrfStubs\User::$admin = true;
            self::$killed = [];
        }

        protected function tearDown(): void
        {
            foreach ($this->saved['g'] as $key => [$existed, $value]) {
                if ($existed) {
                    $GLOBALS[$key] = $value;
                } else {
                    unset($GLOBALS[$key]);
                }
            }
            $_SERVER = $this->saved['server'];
            $_REQUEST = $this->saved['request'];
            if ($this->saved['session'][0]) {
                $_SESSION = $this->saved['session'][1];
            } else {
                unset($_SESSION);
            }
        }

        /** Runs plugin/API/kill.ffmpeg.json.php without loading configuration.php; returns the refusal message or null. */
        private function runEndpoint($withoutGuard = false)
        {
            $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/kill.ffmpeg.json.php');
            $this->assertSame(1, substr_count($source, 'require_once $configFile;'));
            $this->assertSame(1, substr_count($source, 'die(json_encode($obj));'));
            if ($withoutGuard) {
                $guard = "forbidIfIsUntrustedRequest('kill.ffmpeg.json.php');";
                $this->assertSame(1, substr_count($source, $guard));
                $source = str_replace($guard, '', $source);
            }
            $body = str_replace(
                ['<?php', 'require_once $configFile;', 'die(json_encode($obj));'],
                ['', '', 'return json_encode($obj);'],
                $source
            );
            try {
                eval('namespace ' . self::STUBS . '; global $global; ' . $body);
            } catch (KillFFmpegRemoteCsrfStubs\Forbidden $e) {
                return $e->getMessage();
            }
            return null;
        }

        public function testCrossSitePostFromAnAdminBrowserIsRefused()
        {
            $_SERVER['HTTP_ORIGIN'] = 'https://attacker.example';
            $this->assertStringStartsWith('Invalid Request', (string) $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public function testCrossSiteNavigationWithoutRefererIsRefused()
        {
            // GET link opened with Referrer-Policy: no-referrer sends neither Origin nor Referer.
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $this->assertStringStartsWith('Invalid Request', (string) $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public function testSameSiteAdminPageStillKillsTheProcess()
        {
            // plugin/API/ffmpeg.php posts with jQuery from the same site.
            $_SERVER['HTTP_ORIGIN'] = 'https://site.example';
            $_SERVER['HTTP_REFERER'] = 'https://site.example/plugin/API/ffmpeg.php';
            $this->assertNull($this->runEndpoint());
            $this->assertSame([12345], self::$killed);
        }

        public function testCallerThatSentItsOwnCredentialsStillWorks()
        {
            $_REQUEST += ['user' => 'admin', 'pass' => 'fixture-password'];
            $this->assertSame(0, KillFFmpegRemoteCsrfStubs\User::loginFromRequest());
            $this->assertSame(1, $GLOBALS['global']['bypassSameDomainCheck']);
            $_SERVER['HTTP_USER_AGENT'] = 'curl/8.0';
            $this->assertNull($this->runEndpoint());
            $this->assertSame([12345], self::$killed);
        }

        /** @dataProvider avideoAgents */
        public function testAVideoAppStillWorks($agent)
        {
            $_SERVER['HTTP_USER_AGENT'] = $agent;
            $this->assertNull($this->runEndpoint());
            $this->assertSame([12345], self::$killed);
        }

        public static function avideoAgents(): array
        {
            return array_map(function ($agent) { return [$agent . ' 1.0']; },
                ['AVideoMobileApp', 'AVideoEncoder', 'AVideoEncoderNetwork', 'AVideoStreamer', 'AVideoStorage', 'AVideoRestreamer']);
        }

        public function testNonAdminIsStillRefused()
        {
            KillFFmpegRemoteCsrfStubs\User::$admin = false;
            $_SERVER['HTTP_ORIGIN'] = 'https://site.example';
            $this->assertSame('Must be admin', $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public function testFreshCredentialLoginStillWorks()
        {
            $_SESSION = [];
            $_REQUEST += ['user' => 'admin', 'pass' => 'fixture-password'];
            $this->assertSame(0, KillFFmpegRemoteCsrfStubs\User::loginFromRequest());
            $this->assertSame(1, $GLOBALS['global']['bypassSameDomainCheck']);
            $this->assertNull($this->runEndpoint());
            $this->assertSame([12345], self::$killed);
        }

        /** @dataProvider invalidCredentials */
        public function testAmbientAdminSessionCannotBorrowUnverifiedCredentials($user, $password)
        {
            $_REQUEST += ['user' => $user, 'pass' => $password];
            $this->assertSame(0, KillFFmpegRemoteCsrfStubs\User::loginFromRequest());
            $this->assertEmpty($GLOBALS['global']['bypassSameDomainCheck'] ?? null);
            $this->assertStringStartsWith('Invalid Request', (string) $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public static function invalidCredentials(): array
        {
            return [['admin', 'incorrect'], ['other', 'fixture-password']];
        }

        /** @dataProvider allowedOrigins */
        public function testConfiguredAndAVideoCdnOriginsStillWork($origin)
        {
            $_SERVER['HTTP_ORIGIN'] = $origin;
            $this->assertNull($this->runEndpoint());
            $this->assertSame([12345], self::$killed);
        }

        public static function allowedOrigins(): array
        {
            return [['https://configured-cdn.example'], ['https://edge.cdn.ypt.me']];
        }

        /** @dataProvider browserRequestsThroughLoopback */
        public function testBrowserOriginIsStillCheckedThroughLoopback($header)
        {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
            $_SERVER[$header] = 'https://attacker.example';
            $this->assertStringStartsWith('Invalid Request', (string) $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public static function browserRequestsThroughLoopback(): array
        {
            return [['HTTP_ORIGIN'], ['HTTP_REFERER']];
        }

        public function testTrustedLoopbackProxyWithPublicClientIpRefusesHeaderlessRequest()
        {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.10';
            $GLOBALS['global']['trustedProxies'] = ['127.0.0.1'];
            $this->assertStringStartsWith('Invalid Request', (string) $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public function testSpoofedForwardedLoopbackDoesNotTrustAPublicPeer()
        {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '127.0.0.1';
            $_SERVER['HTTP_X_REAL_IP'] = '127.0.0.1';
            $this->assertStringStartsWith('Invalid Request', (string) $this->runEndpoint());
            $this->assertSame([], self::$killed);
        }

        public function testHeaderlessLoopbackExemptionIsPreserved()
        {
            // KNOWN RELEASE BLOCKER: a same-host proxy without trustedProxies also produces this request.
            // A no-referrer cross-site GET can therefore kill a process with the victim's admin session.
            // The maintainer explicitly retained this exemption on 2026-11-28; this is characterization,
            // not an assertion that the CSRF fix closes that path. Sec-Fetch-Site is currently ignored.
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.10';
            $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
            $this->assertNull($this->runEndpoint());
            $this->assertSame([12345], self::$killed);
        }

        public function testNegativeControlWithoutGuardReachesRemoteCall()
        {
            $_SERVER['HTTP_ORIGIN'] = 'https://attacker.example';
            $this->assertNull($this->runEndpoint(true));
            $this->assertSame([12345], self::$killed);
        }
    }
}
