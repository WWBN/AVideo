<?php

use PHPUnit\Framework\TestCase;

/**
 * singleDeviceLogin with YPTSocket: the Node socket server announces a connection with users_id only, so the page asks
 * plugin/LoginControl/checkDevice.json.php whether its own session is still the allowed device. Runs the real endpoint
 * and plugin in a separate process with stubs. The browser side is in plugin/LoginControl/tests/singleDevice.test.js.
 */
class LoginControlSingleDeviceCheckTest extends TestCase
{
    const BROWSER = 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0 Safari/537.36';
    const FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0';

    private static $dir;

    public static function setUpBeforeClass(): void
    {
        self::$dir = str_replace('\\', '/', sys_get_temp_dir()) . '/avideo-single-device-' . bin2hex(random_bytes(6)) . '/';
        foreach (['videos', 'objects', 'plugin/MobileManager', 'plugin/MobileYPT', 'plugin/LoginControl/Objects', 'plugin/LoginControl/pgp',
            'plugin/LoginSocialPlatforms', 'plugin/LoginWordPress/view'] as $folder) {
            mkdir(self::$dir . $folder, 0777, true);
        }
        foreach (['LoginControl.php', 'checkDevice.json.php', 'onUserSocketConnect.js', 'Objects/logincontrol_history.php'] as $file) {
            copy(APP_ROOT . "/plugin/LoginControl/{$file}", self::$dir . "plugin/LoginControl/{$file}");
        }
        file_put_contents(self::$dir . 'plugin/Plugin.abstract.php', '<?php class PluginAbstract {
            function getDataObject() { return AVideoPlugin::getObjectDataIfEnabled("LoginControl"); }
        }');
        file_put_contents(self::$dir . 'plugin/LoginControl/pgp/functions.php', '<?php');
        file_put_contents(self::$dir . 'plugin/LoginControl/hook.php', '<?php require_once "../../videos/configuration.php";'
            . ' (new LoginControl())->onUserSocketConnect();');
        file_put_contents(self::$dir . 'plugin/LoginControl/userAgent.php', '<?php require_once "../../videos/configuration.php";'
            . ' LoginControl::createLog(User::getId());');
        copy(self::$dir . 'plugin/LoginControl/userAgent.php', self::$dir . 'plugin/MobileManager/upload.php');
        copy(self::$dir . 'plugin/LoginControl/userAgent.php', self::$dir . 'plugin/MobileYPT/loginPage.php');
        foreach (['plugin/LoginSocialPlatforms/callback.php', 'plugin/LoginWordPress/view/login.json.php'] as $script) {
            file_put_contents(self::$dir . $script, '<?php require_once ' . var_export(self::$dir . 'videos/configuration.php', true)
                . '; (new LoginControl())->onUserSignIn(User::getId());');
        }
        file_put_contents(self::$dir . 'objects/login.json.php', '<?php require_once __DIR__ . "/../videos/configuration.php";'
            . ' LoginControl::createLog(User::getId());');
        file_put_contents(self::$dir . 'request.php', '<?php $_REQUEST = ["users_id" => 99, "video_id_hash" => "fixture"];');
        file_put_contents(self::$dir . 'videos/configuration.php', self::getStubs());
    }

    public static function tearDownAfterClass(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::$dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir(self::$dir);
    }

    private static function getStubs()
    {
        return '<?php
            $global = ["systemRootPath" => ' . var_export(self::$dir, true) . ', "salt" => "fixture"];
            $case = json_decode(getenv("SINGLE_DEVICE_CASE"), true);
            $_SERVER["HTTP_USER_AGENT"] = $case["userAgent"];
            $_COOKIE["yptDeviceID"] = $case["device"];
            $_COOKIE += $case["cookies"] ?? [];
            $_REQUEST += $case["request"] ?? [];
            $global["loggedInFromRequestCredentials"] = !empty($case["verifiedRequest"]);
            $global["switchUserFromRequestCredentials"] = !empty($case["api"]);
            if (!empty($case["restore"]) && empty($justTryToRecreateLoginFromCookie)) {
                die("Unexpected remember-me login");
            }
            if (!empty($case["credentials"]) && (empty($_REQUEST["do_not_login"]) || !empty($_REQUEST["video_id_hash"]))) {
                die("Unexpected request login");
            }
            require_once ' . var_export(APP_ROOT . '/objects/functionsAVideo.php', true) . ';
            require_once ' . var_export(APP_ROOT . '/objects/functionsBrowser.php', true) . ';
            class ObjectYPT {
                function save() { echo $this->getUser_agent(); return 1; }
            }
            function _uniqid() { return "fixture"; }
            class AVideoLog { static $ERROR = 1; }
            class User {
                static function isLogged() { return !empty($GLOBALS["case"]["users_id"]); }
                static function getId() { return $GLOBALS["case"]["users_id"]; }
                static function isAdmin() { return $GLOBALS["case"]["isAdmin"]; }
                static function isSwapBackActive() { return $GLOBALS["case"]["swapped"]; }
                static function logoff() { die("Logged out in plugin startup"); }
                static $forgotLogin = false;
                static function getUserCookieCredentials() {
                    $users_id = $GLOBALS["case"]["remembered"] ?? 0;
                    return $users_id ? (object) ["users_id" => $users_id] : false;
                }
                static function unsetUserCookie() { self::$forgotLogin = true; }
                function getExternalOption($name) { return $name === "2FAEnabled" && !empty($GLOBALS["case"]["twoFactor"]); }
            }
            class AVideoPlugin {
                static function isEnabledByName($name) { return $name === "YPTSocket" && empty($GLOBALS["case"]["socketOff"]); }
                static function getObjectData($name) { return self::getObjectDataIfEnabled($name); }
                static function getObjectDataIfEnabled($name) {
                    return $name !== "LoginControl" || !$GLOBALS["case"]["enabled"] ? false
                        : (object) ["singleDeviceLogin" => $GLOBALS["case"]["singleDeviceLogin"],
                            "enable2FA" => !empty($GLOBALS["case"]["twoFactor"]), "enablePGP2FA" => false];
                }
                static function loadPluginIfEnabled($name) {
                    if ($name !== "LoginControl" || !$GLOBALS["case"]["enabled"]) { return false; }
                    require_once $GLOBALS["global"]["systemRootPath"] . "plugin/LoginControl/LoginControl.php";
                    return new LoginControl();
                }
            }
            // Rows are newest first unless the fixture supplies ids for a timestamp tie.
            class sqlDAL {
                static function readSql($sql, $formats = "", $values = []) {
                    if (!str_contains($sql, "users_id = ?") || $values[0] !== (User::getId() ?: $GLOBALS["case"]["remembered"])) {
                        throw new RuntimeException("Only the session account may be queried");
                    }
                    $rows = $GLOBALS["case"]["history"];
                    if (str_contains($sql, "uniqidV4 = ?")) {
                        $rows = array_filter($rows, function ($row) use ($values) { return $row["uniqidV4"] === $values[1]; });
                    }
                    if (str_contains($sql, "status = \'c\'")) {
                        $rows = array_filter($rows, function ($row) { return $row["status"] === "c"; });
                    }
                    if (strpos($sql, "user_agent <> \'\'") !== false) {
                        $rows = array_filter($rows, function ($row) { return (string) $row["user_agent"] !== ""; });
                    }
                    if (preg_match("/user_agent NOT REGEXP \'([^\']+)\'/", $sql, $match)) {
                        $rows = array_filter($rows, function ($row) use ($match) { return !preg_match("/{$match[1]}/i", $row["user_agent"]); });
                    }
                    if (str_contains($sql, "ORDER BY modified DESC, id DESC")) {
                        usort($rows, function ($a, $b) { return ($b["id"] ?? 0) <=> ($a["id"] ?? 0); });
                    }
                    return array_values($rows) ?: [false];
                }
                static function fetchAssoc($res) { return $res[0]; }
                static function close($res) {}
            }
            function isCommandLineInterface() { return false; }
            function getRealIpAddr() { return "192.0.2.10"; }
            function isMobile($userAgent) { return isAVideoMobileApp($userAgent); }
            function humanTimingAgo($date) { return "1 min ago"; }
            function xss_esc($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
            function xss_esc_once($text) { return htmlspecialchars(html_entity_decode($text, ENT_QUOTES), ENT_QUOTES); }
            function __($text) { return $text; }
            function _error_log($message, $level = 0) {
                if (!empty($GLOBALS["case"]["checkLogs"]) && str_contains($message, "uniqidV4")) {
                    throw new RuntimeException("Logged the private login history row");
                }
            }
            function forbiddenPage($message) { die(json_encode(["error" => true, "msg" => $message, "forbiddenPage" => true, "forgotLogin" => User::$forgotLogin])); }
            // include_config.php runs plugin startup before the endpoint can respond.
            if ($plugin = AVideoPlugin::loadPluginIfEnabled("LoginControl")) { $plugin->getStart(); }
        ';
    }

    private static function login($device, $userAgent)
    {
        return ['uniqidV4' => $device, 'user_agent' => $userAgent, 'ip' => '192.0.2.9', 'status' => 'w', 'created' => '2026-12-30 10:00:00'];
    }

    private function runScript($script, array $case)
    {
        $case += ['users_id' => 7, 'isAdmin' => false, 'swapped' => false, 'enabled' => true, 'singleDeviceLogin' => true,
            'device' => 'this-browser', 'userAgent' => self::BROWSER, 'history' => [self::login('other-browser', self::FIREFOX)]];
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-d', 'auto_prepend_file=' . self::$dir . 'request.php', $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            self::$dir . 'plugin/LoginControl',
            array_merge(getenv(), ['SINGLE_DEVICE_CASE' => json_encode($case)])
        );
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);
        $this->assertSame('', trim($errors));
        return $output;
    }

    private function check(array $case)
    {
        $output = $this->runScript('checkDevice.json.php', $case);
        $json = json_decode($output, true);
        $this->assertIsArray($json, $output);
        return $json;
    }

    public function testANewerSignInOnAnotherDeviceIsRefusedWithTheReason()
    {
        $json = $this->check([]);
        $this->assertFalse($json['error']);
        $this->assertFalse($json['isAllowedDevice']);
        $this->assertStringContainsString('Firefox/Linux (PC)', $json['msg'], 'names the device that signed in, not this one');
        $this->assertStringContainsString('192.0.2.9', $json['msg']);
        $this->assertStringNotContainsString('<', $json['msg']);
        $this->assertStringNotContainsString('&bull;', $json['msg']);
        $this->assertStringNotContainsString('other-browser', json_encode($json), 'device ids stay on the server');
    }

    public function allowedCases()
    {
        $other = self::login('other-browser', self::FIREFOX);
        $mine = self::login('this-browser', self::BROWSER);
        return [
            'last sign-in on this device' => [['history' => [$mine, $other]]],
            'no history' => [['history' => []]],
            'Encoder signed in later' => [['history' => [self::login('random-1', 'AVideoEncoder https://encoder.invalid/'), $mine]]],
            'recording without user agent signed in later' => [['history' => [self::login('unknowDevice-1-7', ''), self::login('commandLine-7', null), $mine]]],
            'administrator' => [['isAdmin' => true]],
            'administrator using this user' => [['swapped' => 1]],
            'mobile app session' => [['userAgent' => 'AVideoMobileApp', 'history' => [$other, self::login('this-browser', 'AVideoMobileApp')]]],
            'option off' => [['singleDeviceLogin' => false]],
            'plugin off' => [['enabled' => false]],
        ];
    }

    /** @dataProvider allowedCases */
    public function testTheSessionIsKept(array $case)
    {
        $this->assertSame(['error' => false, 'msg' => '', 'isAllowedDevice' => true], $this->check($case));
    }

    public function testVisitorsGetNoAnswer()
    {
        $json = $this->check(['users_id' => 0]);
        $this->assertTrue($json['error']);
        $this->assertTrue($json['forbiddenPage']);
        $this->assertSame('Login required', $json['msg']);
        $this->assertArrayNotHasKey('isAllowedDevice', $json);
    }

    public function testCheckRemainsReadOnlyIfTheSocketPluginHasBeenDisabled()
    {
        $this->assertFalse($this->check(['socketOff' => true])['isAllowedDevice']);
        $this->assertSame('Logged out in plugin startup', $this->runScript('hook.php', ['socketOff' => true]),
            'A normal page still enforces single-device login without YPTSocket');
    }

    public function testAnExpiredSessionIsNotSignedInByTheDeviceCheck()
    {
        foreach (['restore', 'credentials'] as $source) {
            $this->assertTrue($this->check(['users_id' => 0, $source => true])['forbiddenPage']);
        }
    }

    public function rememberedLogins()
    {
        $mine = self::login('this-browser', self::BROWSER);
        $other = self::login('other-browser', self::FIREFOX);
        $app = self::login('this-browser', 'AVideoMobileApp');
        return [
            'another device signed in later' => [true, ['history' => [$other, $mine]]],
            'another device confirmed later with 2FA' => [true, ['twoFactor' => true, 'history' => [['status' => 'c'] + $other, ['status' => 'c'] + $mine]]],
            'another device still waiting for 2FA' => [false, ['twoFactor' => true, 'history' => [$other, ['status' => 'c'] + $mine]]],
            'last sign-in on this device' => [false, ['history' => [$mine, $other]]],
            'administrator' => [false, ['isAdmin' => true]],
            'mobile app sign-in' => [false, ['userAgent' => 'AVideoMobileApp', 'history' => [$other, $app]]],
            'no remember-me cookie' => [false, ['remembered' => 0]],
            'option off' => [false, ['singleDeviceLogin' => false]],
            'plugin off' => [false, ['enabled' => false]],
        ];
    }

    /**
     * The page reloads after "Login required". With the remember-me cookie of a replaced device that reload would sign in
     * again, become the newest device and sign out the one the user has just signed in on.
     * @dataProvider rememberedLogins
     */
    public function testAnExpiredSessionDoesNotComeBackOnADeviceThatWasReplaced($forgotLogin, array $case)
    {
        $json = $this->check($case + ['users_id' => 0, 'remembered' => 7]);
        $this->assertTrue($json['forbiddenPage']);
        $this->assertSame('Login required', $json['msg']);
        $this->assertSame($forgotLogin, $json['forgotLogin']);
    }

    public function testRefusalDoesNotLogTheLoginHistoryRow()
    {
        $this->assertFalse($this->check(['checkLogs' => true])['isAllowedDevice']);
    }

    public function testExemptSessionsAreKeptOnPagesWithoutSockets()
    {
        foreach ([['swapped' => 1], ['userAgent' => 'AVideoMobileApp', 'verifiedRequest' => true]] as $case) {
            $this->assertStringNotContainsString('Logged out', $this->runScript('hook.php', $case + ['socketOff' => true]));
        }
    }

    public function testMobileExemptionNeedsAnAppSignInForThisAccountAndDevice()
    {
        $case = ['userAgent' => 'AVideoMobileApp', 'history' => [
            self::login('another-device', 'AVideoMobileApp'), self::login('this-browser', self::BROWSER)
        ]];
        $this->assertFalse($this->check($case)['isAllowedDevice']);
        $this->assertStringContainsString('checkDevice.json.php', $this->runScript('hook.php', $case));
        $this->assertSame('', $this->runScript('hook.php', $case + ['verifiedRequest' => true]));
        $this->assertStringContainsString('checkDevice.json.php', $this->runScript('hook.php', ['verifiedRequest' => true]));
    }

    public function testOnlyAConfirmedAppLoginCountsWhenTwoFactorIsEnabled()
    {
        $case = ['userAgent' => 'AVideoMobileApp', 'twoFactor' => true];
        $other = ['status' => 'c'] + self::login('other-browser', self::FIREFOX);
        $app = self::login('this-browser', 'AVideoMobileApp');
        $this->assertFalse($this->check($case + ['history' => [$other, $app]])['isAllowedDevice']);
        $this->assertTrue($this->check($case + ['history' => [$other, ['status' => 'c'] + $app]])['isAllowedDevice']);
    }

    public function testMobileExemptionUsesTheNewestSignInOnThisDeviceInTheSameSecond()
    {
        $other = ['status' => 'c', 'id' => 42] + self::login('other-browser', self::FIREFOX);
        foreach ([false, true] as $twoFactor) {
            foreach ([true, false] as $appLast) {
                // A WebView and browser can share a device cookie. Supply the tied rows oldest first.
                $older = ['status' => 'c', 'id' => 40] + self::login('this-browser', $appLast ? self::BROWSER : 'AVideoMobileApp');
                $newer = ['status' => 'c', 'id' => 41] + self::login('this-browser', $appLast ? 'AVideoMobileApp' : self::BROWSER);
                $case = ['userAgent' => 'AVideoMobileApp', 'twoFactor' => $twoFactor, 'history' => [$other, $older, $newer]];
                $this->assertSame($appLast, $this->check($case)['isAllowedDevice']);
                $page = $this->runScript('hook.php', $case + ['socketOff' => true]);
                $this->assertSame(!$appLast, $page === 'Logged out in plugin startup');
            }
        }
    }

    public function testTwoFactorUsesTheLastConfirmedUserDevice()
    {
        $mine = ['status' => 'c'] + self::login('this-browser', self::BROWSER);
        $service = ['status' => 'c'] + self::login('service', 'AVideoEncoder');
        $pending = self::login('pending', self::FIREFOX);
        $case = ['twoFactor' => true, 'history' => [$pending, $service, $mine]];
        $this->assertTrue($this->check($case)['isAllowedDevice']);
        $json = $this->check(['device' => 'previous-browser'] + $case);
        $this->assertFalse($json['isAllowedDevice']);
        $this->assertStringContainsString('Chrome/Windows', $json['msg']);
    }

    public function testNewestLoginWinsWhenTwoDevicesSignInInTheSameSecond()
    {
        $older = ['status' => 'c', 'id' => 40] + self::login('older', self::FIREFOX);
        $newer = ['status' => 'c', 'id' => 41] + self::login('this-browser', self::BROWSER);
        foreach ([false, true] as $twoFactor) {
            $case = ['twoFactor' => $twoFactor, 'history' => [$older, $newer]];
            $this->assertTrue($this->check($case)['isAllowedDevice']);
            $this->assertFalse($this->check(['device' => 'older'] + $case)['isAllowedDevice']);
        }
    }

    public function testALongUserAgentFitsTheColumnSoTheSignInIsRecorded()
    {
        // Strict mode refuses the whole row otherwise, and the device that just signed in would be signed out every time.
        $sql = file_get_contents(APP_ROOT . '/plugin/LoginControl/install/install.sql');
        $this->assertSame(1, preg_match('/`user_agent` VARCHAR\((\d+)\)/', $sql, $match));
        $case = ['enabled' => true, 'singleDeviceLogin' => false];
        foreach ([str_repeat('x', 300), str_repeat("'", 200)] as $extra) {
            $stored = $this->runScript('userAgent.php', $case + ['userAgent' => self::BROWSER . ' ' . $extra]);
            $this->assertSame((int) $match[1], mb_strlen($stored, 'UTF-8'));
            $this->assertStringStartsWith(self::BROWSER, $stored);
        }
        $this->assertSame(self::BROWSER, $this->runScript('userAgent.php', $case));
    }

    public function testLongWebViewAgentKeepsTheAppExemptionAndCountsAsAnotherDeviceForTheBrowser()
    {
        $agent = self::BROWSER . str_repeat(' WebView', 28) . ' AVideoMobileApp/3';
        $stored = $this->runScript('userAgent.php', ['userAgent' => $agent]);
        $this->assertLessThanOrEqual(255, mb_strlen($stored, 'UTF-8'));
        $app = self::login('app', $stored);
        $browser = self::login('this-browser', self::BROWSER);
        $this->assertTrue($this->check(['userAgent' => $agent, 'device' => 'app', 'history' => [$browser, $app]])['isAllowedDevice']);
        $json = $this->check(['history' => [$app, $browser]]);
        $this->assertFalse($json['isAllowedDevice']);
        $this->assertStringContainsString('AVideo Mobile App', $json['msg']);
    }

    public function testApiLoginStillCountsForTheBrowserEvenWithoutAUserAgent()
    {
        $browser = ['status' => 'c'] + self::login('this-browser', self::BROWSER);
        foreach (['Example client', null] as $agent) {
            $stored = $this->runScript('userAgent.php', ['api' => true, 'userAgent' => $agent]);
            $api = ['status' => 'c'] + self::login('api-client', $stored);
            foreach ([false, true] as $twoFactor) {
                $json = $this->check(['twoFactor' => $twoFactor, 'history' => [$api, $browser]]);
                $this->assertFalse($json['isAllowedDevice']);
                if ($agent === null) {
                    $this->assertStringContainsString('API client (no User-Agent)', $json['msg']);
                }
            }
        }
        $this->assertSame('', $this->runScript('userAgent.php', ['userAgent' => null]), 'recording with no user agent');
    }

    public function directLoginScripts()
    {
        // The broker returns code/state and the WordPress form sends WPuser/WPpass, neither sends user/pass.
        return [['../../objects/login.json.php'], ['../MobileManager/upload.php'], ['../MobileYPT/loginPage.php'],
            ['../LoginSocialPlatforms/callback.php'], ['../LoginWordPress/view/login.json.php']];
    }

    /** @dataProvider directLoginScripts */
    public function testDirectLoginWithoutAUserAgentStillCountsForTheBrowser($script)
    {
        $stored = $this->runScript($script, ['userAgent' => null]);
        $other = ['status' => 'c'] + self::login('other-client', $stored);
        $mine = ['status' => 'c'] + self::login('this-browser', self::BROWSER);
        foreach ([false, true] as $twoFactor) {
            $json = $this->check(['twoFactor' => $twoFactor, 'history' => [$other, $mine]]);
            $this->assertFalse($json['isAllowedDevice']);
            $this->assertStringContainsString('API client (no User-Agent)', $json['msg']);
        }
    }

    public function clientCredentials()
    {
        // CustomizeUser::getStart() accepts user/pass on every script (videosAndroid.json.php, like.json.php...).
        return [
            'user and password in the request' => [['request' => ['user' => 'fixture', 'pass' => 'fixture']]],
            'remember-me cookie' => [['cookies' => ['credentials' => 'fixture']]],
        ];
    }

    /** @dataProvider clientCredentials */
    public function testAClientWithoutAUserAgentCountsOnAnyScriptWhenItSentItsOwnCredentials(array $credentials)
    {
        $stored = $this->runScript('userAgent.php', $credentials + ['userAgent' => null]);
        $client = ['status' => 'c'] + self::login('unknowDevice-' . md5('192.0.2.10') . '-7', $stored);
        $browser = ['status' => 'c'] + self::login('this-browser', self::BROWSER);
        foreach ([false, true] as $twoFactor) {
            $case = ['twoFactor' => $twoFactor, 'history' => [$client, $browser]];
            $this->assertFalse($this->check($case)['isAllowedDevice']);
            $this->assertStringNotContainsString('Logged out', $this->runScript('hook.php', $case + ['userAgent' => null, 'socketOff' => true]),
                'without YPTSocket the client must not be signed out by its own sign-in');
        }
    }

    public function testTheSocketHookIsPrintedOnlyWhereTheRuleAppliesAndWithoutDeviceIds()
    {
        $hook = $this->runScript('hook.php', []);
        $this->assertStringContainsString('var loginControlUsersId = 7;', $hook);
        $this->assertStringContainsString('plugin/LoginControl/checkDevice.json.php', $hook);
        $this->assertStringNotContainsString('yptDeviceId', $hook);
        $this->assertStringNotContainsString('this-browser', $hook);
        foreach ([['users_id' => 0], ['isAdmin' => true], ['singleDeviceLogin' => false],
            ['userAgent' => 'AVideoMobileApp', 'verifiedRequest' => true]] as $case) {
            $this->assertSame('', $this->runScript('hook.php', $case), json_encode($case));
        }
    }

    public function testAHomePageCachedByAnExemptSessionStillChecksTheUsersOwnBrowser()
    {
        // The Cache plugin stores the home page per user, not per session, so these pages must be the same.
        $page = $this->runScript('hook.php', []);
        $app = ['userAgent' => 'AVideoMobileApp', 'history' => [
            self::login('other-browser', self::FIREFOX), self::login('this-browser', 'AVideoMobileApp')
        ]];
        foreach ([['swapped' => 1], $app] as $case) {
            $this->assertSame($page, $this->runScript('hook.php', $case));
            $this->assertTrue($this->check($case)['isAllowedDevice'], 'the server still exempts this session');
        }
    }
}
