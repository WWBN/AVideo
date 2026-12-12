<?php

namespace Tests\Security\NonJsonEndpointOriginCheckStubs {

    class AVideoLog
    {
        public static $SECURITY = 'SECURITY';
    }

    class State
    {
        public static $events = [];
        public static $loginAllowed = true;
    }

    class UserFixture
    {
        const USER_LOGGED = 0;
        const USER_NOT_FOUND = 2;
        protected static $loginCheckedPassword = false;
        protected $user;
        protected $password;

        public function __construct($id, $user, $password)
        {
            $this->user = $user;
            $this->password = $password;
        }

        protected function find($user, $password, $mustBeActive = false, $encodedPass = false)
        {
            $id = ['admin' => 7, 'other' => 8][$user] ?? 0;
            $row = self::getUserDb($id);
            return $id && encryptPasswordVerify($password, $row['password'], $encodedPass) ? $row : false;
        }

        public static function getUserDb($id)
        {
            return ['id' => $id, 'status' => 'a', 'password' => encryptPassword('fixture-password')];
        }

        public static function reserveLoginAttempt($user) { return State::$loginAllowed; }
        public static function refundLoginAttempt($user) {}
        public static function logoff() { $_SESSION = []; }
        public static function isLogged() { return !empty($_SESSION['user']['id']); }
        public static function getId() { return $_SESSION['user']['id'] ?? 0; }

        public function login($noPass = false, $encodedPass = false)
        {
            self::$loginCheckedPassword = true;
            $id = $this->getVerifiedCredentialsUserId($encodedPass);
            if (!$id) {
                return self::USER_NOT_FOUND;
            }
            $_SESSION['user'] = ['id' => $id, 'user' => $this->user];
            return self::USER_LOGGED;
        }
    }

    class Forbidden extends \Exception
    {
    }

    function forbiddenPage($msg = '', $logMessage = false)
    {
        State::$events[] = 'refused';
        throw new Forbidden($msg);
    }

    function header($value)
    {
        State::$events[] = $value;
    }

    function session_write_close()
    {
        State::$events[] = 'session_write_close';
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

    // Only token transport is simulated; real issuance/expiry/password binding and verification run below.
    function encryptString($value) { return base64_encode(json_encode($value)); }
    function decryptString($value) { return base64_decode($value); }
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;
    use Tests\Security\NonJsonEndpointOriginCheckStubs as Stubs;

    /**
     * GHSA-qc8q-rjgg-69v6: these state-changing endpoints are not named *.json.php, so the bootstrap
     * autoCSRFGuard() never runs for them and they acted on the browser session alone. Each now calls
     * forbidIfIsUntrustedRequest() right after configuration.php, before its permission check and any write.
     *
     * Runs, for each file, the real code between the configuration.php include and the first statement of the
     * endpoint's own logic, with the real forbidIfIsUntrustedRequest()/isUntrustedRequest(), origin/IP helpers
     * and User::loginFromRequest()/getRequestCredentialsUsersId()/getVerifiedCredentialsUserId(), plus the real
     * password verifier and user-hash helpers. Database lookup, token transport, login/session persistence and
     * forbiddenPage() are simulated. The mini-upload prelude also includes its session close and response header.
     */
    class NonJsonEndpointOriginCheckTest extends TestCase
    {
        const STUBS = 'Tests\\Security\\NonJsonEndpointOriginCheckStubs';

        /** file => [text right before the prelude, first statement of the endpoint logic] */
        const ENDPOINTS = [
            'view/mini-upload-form/upload.php' => ["require_once '../../videos/configuration.php';\n}", 'if (!User::canUpload())'],
            'plugin/MobileManager/upload.php' => ["require_once dirname(__FILE__) . '/../../videos/configuration.php';", '$object = new stdClass();'],
            'plugin/LiveLinks/view/addLiveLink.php' => ["require_once '../../../videos/configuration.php';", '$obj = new stdClass();'],
            'plugin/AD_Server/view/addCampaign.php' => ["require_once '../../../videos/configuration.php';", '$obj = new stdClass();'],
            'plugin/AD_Server/view/addCampaignVideo.php' => ["require_once '../../../videos/configuration.php';", '$obj = new stdClass();'],
            'plugin/VideoTags/addTagTypes.php' => ["require_once '../../videos/configuration.php';", '$obj = new stdClass();'],
        ];

        const IMPORT_ENDPOINT = 'objects/import.json.php';

        private $saved = [];

        public static function setUpBeforeClass(): void
        {
            if (function_exists(self::STUBS . '\\isUntrustedRequest')) {
                return;
            }
            $files = [
                '/objects/functionsSecurity.php' => ['forbidIfIsUntrustedRequest', 'isUntrustedRequest', 'autoCSRFGuard', 'getCsrfBypassRelativePath'],
                '/objects/functionsAVideo.php' => ['isAVideoUserAgent', 'requestComesFromSameDomainAsMyAVideo', 'isFromCDN'],
                '/objects/functions.php' => ['getRefferOrOrigin', 'getRemoteAddrFromServerArray', 'getRealIpAddr',
                    'isLoopbackIP', 'isRequestFromTrustedProxy', 'getForwardedClientIpFromServerArray', 'isSameDomain', 'get_domain',
                    'encryptPassword', 'encryptPasswordVerify'],
            ];
            foreach ($files as $file => $names) {
                $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . $file));
                foreach ($names as $name) {
                    $start = strpos($source, "\nfunction {$name}(");
                    if ($start === false) {
                        throw new \RuntimeException("Function {$name} not found");
                    }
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
                ['    public function getVerifiedCredentialsUserId(', '    public function login('],
                ['    static function getUserHash(', '    private static function getUserDbFromUser('],
                ['    public static function getUserPass()', '    public function _getName()'],
                ['    private static function getRequestCredentialsUsersId()', '    public static function isCaptchaNeed()']] as [$from, $to]) {
                $start = strpos($source, $from);
                $end = $start === false ? false : strpos($source, $to, $start);
                if ($start === false || $end === false) {
                    throw new \RuntimeException("Method boundary not found: {$from}");
                }
                $methods .= substr($source, $start, $end - $start);
            }
            eval('namespace ' . self::STUBS . '; use stdClass; class User extends UserFixture {' . $methods . '}');
        }

        protected function setUp(): void
        {
            foreach (['global', 'AVideoMobileAPP_UA', 'AVideoEncoder_UA', 'AVideoEncoderNetwork_UA',
                'AVideoStreamer_UA', 'AVideoStorage_UA', 'AVideoRestreamer_UA', 'lastMatchedAVideoUserAgent',
                'advancedCustomUser', 'advancedCustom'] as $key) {
                $this->saved['g'][$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
            }
            $this->saved['server'] = $_SERVER;
            $this->saved['request'] = $_REQUEST;
            $this->saved['session'] = [isset($_SESSION), $_SESSION ?? null];
            $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.example/', 'systemRootPath' => '/fixture-root/'];
            $GLOBALS['advancedCustomUser'] = (object) ['encryptPasswordsWithSalt' => false];
            $GLOBALS['advancedCustom'] = (object) [];
            foreach (['AVideoMobileAPP' => 'AVideoMobileApp', 'AVideoEncoder' => 'AVideoEncoder',
                'AVideoEncoderNetwork' => 'AVideoEncoderNetwork', 'AVideoStreamer' => 'AVideoStreamer',
                'AVideoStorage' => 'AVideoStorage', 'AVideoRestreamer' => 'AVideoRestreamer'] as $key => $agent) {
                $GLOBALS[$key . '_UA'] = $agent;
            }
            $_SERVER = ['HTTP_USER_AGENT' => 'Mozilla/5.0', 'REMOTE_ADDR' => '203.0.113.10',
                'REQUEST_METHOD' => 'POST', 'SCRIPT_NAME' => '/endpoint.php'];
            $_REQUEST = [];
            $_SESSION = ['user' => ['id' => 7, 'user' => 'admin', 'email' => 'admin@site.example']];
            Stubs\State::$events = [];
            Stubs\State::$loginAllowed = true;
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

        /** Runs the endpoint code that precedes its own logic; returns the refusal message or null. */
        private function runPrelude($file)
        {
            [$after, $before] = $file === self::IMPORT_ENDPOINT
                ? ["require_once '../videos/configuration.php';\n}", 'if (!User::canUpload()'] : self::ENDPOINTS[$file];
            $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
            $this->assertSame(1, substr_count($source, $after), "{$file}: configuration.php include not found");
            $start = strpos($source, $after) + strlen($after);
            if ($file === 'view/mini-upload-form/upload.php') {
                // Include the original session close and headers as well as the guard.
                // configuration.php is skipped because the fixture already supplies systemRootPath.
                $start = 5;
            }
            $end = strpos($source, $before, $start);
            $this->assertNotFalse($end, "{$file}: first statement of the endpoint logic not found");
            $prelude = substr($source, $start, $end - $start);
            // later includes only load classes; none is needed by the origin check
            $prelude = preg_replace('/^\s*require_once\s[^;]*;\s*$/m', '', $prelude);
            try {
                eval('namespace ' . self::STUBS . '; use stdClass; global $global; ' . $prelude);
            } catch (Stubs\Forbidden $e) {
                return $e->getMessage();
            }
            return null;
        }

        public static function endpoints(): array
        {
            $rows = [];
            foreach (array_keys(self::ENDPOINTS) as $file) {
                $rows[$file] = [$file];
            }
            return $rows;
        }

        /** @dataProvider endpoints */
        public function testCrossSiteRequestWithTheBrowserSessionIsRefused($file)
        {
            $_SERVER['HTTP_ORIGIN'] = 'https://other-site.example';
            $_SERVER['HTTP_REFERER'] = 'https://other-site.example/page.html';
            $this->assertStringStartsWith('Invalid Request', (string) $this->runPrelude($file));
        }

        /** @dataProvider endpoints */
        public function testRequestWithoutOriginOrRefererUsingTheBrowserSessionIsRefused($file)
        {
            $this->assertStringStartsWith('Invalid Request', (string) $this->runPrelude($file));
        }

        /** @dataProvider endpoints */
        public function testSessionCannotBorrowUnverifiedCredentials($file)
        {
            $_SERVER['HTTP_ORIGIN'] = 'https://other-site.example';
            $_REQUEST = ['user' => 'admin', 'pass' => 'incorrect'];
            $this->assertSame(0, Stubs\User::loginFromRequest());
            $this->assertEmpty($GLOBALS['global']['bypassSameDomainCheck'] ?? null);
            $this->assertStringStartsWith('Invalid Request', (string) $this->runPrelude($file));
        }

        /**
         * Site pages: managerVideos_form.php / mini-upload-form/index.php upload forms, AD_Server/index_body.php,
         * LiveLinks/view/panel.php, VideoTags/index_body.php, API/info.php form; objects/import.json.php includes
         * mini-upload-form/upload.php in a request that already passed autoCSRFGuard() with the same headers.
         *
         * @dataProvider endpoints
         */
        public function testSameSitePagesStillWork($file)
        {
            $_SERVER['HTTP_ORIGIN'] = 'https://site.example';
            $_SERVER['HTTP_REFERER'] = 'https://site.example/mvideos';
            $this->assertNull($this->runPrelude($file));
            unset($_SERVER['HTTP_REFERER']);
            $this->assertNull($this->runPrelude($file));
        }

        /** @dataProvider endpoints */
        public function testAVideoAppsStillWork($file)
        {
            foreach (['AVideoMobileApp', 'AVideoEncoder', 'AVideoEncoderNetwork', 'AVideoStreamer', 'AVideoStorage', 'AVideoRestreamer'] as $agent) {
                $_SERVER['HTTP_USER_AGENT'] = $agent . ' 1.0';
                $this->assertNull($this->runPrelude($file), $agent);
            }
        }

        /**
         * Upload-Sample shape: PHP cURL, plain user/pass in the POST body, no cookies, no Origin/Referer.
         *
         * @dataProvider endpoints
         */
        public function testClientsSendingTheirOwnVerifiedCredentialsStillWork($file)
        {
            $_SESSION = [];
            $_SERVER['HTTP_USER_AGENT'] = 'curl/8.0';
            $_REQUEST = ['user' => 'admin', 'pass' => 'fixture-password'];
            $this->assertSame(0, Stubs\User::loginFromRequest());
            $this->assertSame(1, $GLOBALS['global']['bypassSameDomainCheck']);
            $this->assertNull($this->runPrelude($file));
        }

        /** @dataProvider endpoints */
        public function testClientKeepingItsSessionCookieAndResendingCredentialsStillWorks($file)
        {
            $_SERVER['HTTP_USER_AGENT'] = 'curl/8.0';
            $_REQUEST = ['user' => 'admin', 'pass' => 'fixture-password'];
            $this->assertSame(0, Stubs\User::loginFromRequest());
            $this->assertSame(1, $GLOBALS['global']['bypassSameDomainCheck']);
            $this->assertNull($this->runPrelude($file));
        }

        /** @dataProvider endpoints */
        public function testUserHashCredentialsWorkWithAndWithoutAnExistingSession($file)
        {
            foreach ([true, false] as $hasSession) {
                unset($GLOBALS['global']['bypassSameDomainCheck'], $GLOBALS['global']['loggedInFromRequestCredentials']);
                $_SESSION = $hasSession ? ['user' => ['id' => 7, 'user' => 'admin']] : [];
                $_REQUEST = ['user' => 'admin', 'pass' => Stubs\User::getUserHash(7)];
                $this->assertSame(Stubs\User::USER_LOGGED, Stubs\User::loginFromRequest());
                $this->assertSame(1, $GLOBALS['global']['bypassSameDomainCheck']);
                $this->assertNull($this->runPrelude($file));
            }
        }

        /**
         * Without a session and with request login deferred, the guard must leave authentication to the endpoint.
         */
        public function testMobileManagerWithoutSessionReachesItsOwnLogin()
        {
            $_SESSION = [];
            $_SERVER['HTTP_USER_AGENT'] = 'curl/8.0';
            $_REQUEST = ['user' => 'admin', 'pass' => Stubs\User::getUserHash(7), 'do_not_login' => 1];
            $this->assertFalse(Stubs\User::loginFromRequest());
            $this->assertEmpty($GLOBALS['global']['bypassSameDomainCheck'] ?? null);
            $this->assertNull($this->runPrelude('plugin/MobileManager/upload.php'));
        }

        public static function encodedPasswordFlags(): array
        {
            return ['omitted' => [null], 'enabled' => [1], 'literal false' => ['false']];
        }

        /** @dataProvider encodedPasswordFlags */
        public function testMobileManagerCookieClientCanUseItsDocumentedEncodedPassword($flag)
        {
            $_SERVER['HTTP_USER_AGENT'] = 'curl/8.0';
            $_SESSION['user']['passhash'] = Stubs\User::getUserHash(7);
            // API/info.php uses getUserPass(), which returns this token, not the stored database hash.
            $_REQUEST = ['user' => 'admin', 'pass' => Stubs\User::getUserPass()];
            if ($flag !== null) {
                $_REQUEST['encodedPass'] = $flag;
            }
            $this->assertSame(Stubs\User::USER_LOGGED, Stubs\User::loginFromRequest());
            $this->assertSame(1, $GLOBALS['global']['bypassSameDomainCheck']);
            $session = $_SESSION;
            $this->assertNull($this->runPrelude('plugin/MobileManager/upload.php'));
            $this->assertSame($session, $_SESSION, 'Credential verification must not log in again');
        }

        public function testMobileManagerCannotUseOtherInvalidOrRateLimitedEncodedCredentials()
        {
            foreach ([['other', Stubs\User::getUserHash(8), true], ['admin', 'incorrect', true],
                ['', Stubs\User::getUserHash(7), true], ['admin', '', true], ['admin', Stubs\User::getUserHash(7), false],
                ['admin', Stubs\encryptPassword('fixture-password'), true]] as [$user, $pass, $allowed]) {
                $_REQUEST = ['user' => $user, 'pass' => $pass];
                Stubs\State::$loginAllowed = $allowed;
                Stubs\User::loginFromRequest();
                $this->assertStringStartsWith('Invalid Request', (string) $this->runPrelude('plugin/MobileManager/upload.php'));
                $this->assertSame(7, Stubs\User::getId());
            }
        }

        public function testMiniUploadRefusesBeforeClosingTheSession()
        {
            $_SERVER['HTTP_ORIGIN'] = 'https://other-site.example';
            $this->assertStringStartsWith('Invalid Request', (string) $this->runPrelude('view/mini-upload-form/upload.php'));
            $this->assertNotContains('session_write_close', Stubs\State::$events);
        }

        public function testMiniUploadSetsJsonBeforeRefusingAndStillClosesAcceptedSessions()
        {
            $this->assertStringStartsWith('Invalid Request', (string) $this->runPrelude('view/mini-upload-form/upload.php'));
            $this->assertContains('Content-Type: application/json', Stubs\State::$events);
            Stubs\State::$events = [];
            $_SERVER['HTTP_ORIGIN'] = 'https://site.example';
            $this->assertNull($this->runPrelude('view/mini-upload-form/upload.php'));
            $this->assertContains('session_write_close', Stubs\State::$events);
        }

        public static function importAutoGuardOptions(): array
        {
            return ['default' => [[]], 'skip auto only' => [['skipAutoCSRFCheck' => true]],
                'file opt out' => [['csrfBypassFiles' => ['import.json.php']]],
                'pattern opt out' => [['csrfBypassPatterns' => ['import*.json.php']]]];
        }

        /** @dataProvider importAutoGuardOptions */
        public function testImportChecksOriginBeforeItCanCopyOrDeleteFiles($options)
        {
            $GLOBALS['global'] += $options;
            $_SERVER['HTTP_ORIGIN'] = 'https://other-site.example';
            try {
                Stubs\autoCSRFGuard('import.json.php', '/fixture-root/objects/import.json.php');
                $refusal = $this->runPrelude(self::IMPORT_ENDPOINT);
            } catch (Stubs\Forbidden $e) {
                $refusal = $e->getMessage();
            }
            $this->assertStringStartsWith('Invalid Request', (string) $refusal);
            $_SERVER['HTTP_ORIGIN'] = 'https://site.example';
            $this->assertNull($this->runPrelude(self::IMPORT_ENDPOINT));
            $this->assertNull($this->runPrelude('view/mini-upload-form/upload.php'));
        }
    }
}
