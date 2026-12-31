<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/LoginControl/Objects/logincontrol_history.php';
require_once $global['systemRootPath'] . 'plugin/LoginControl/pgp/functions.php';

class LoginControl extends PluginAbstract {

    public function getTags() {
        return [
            PluginTags::$FREE,
            PluginTags::$SECURITY,
            PluginTags::$LOGIN,
        ];
    }

    public function getDescription() {
        $desc = "LoginControl Plugin";
        $desc .= "<br><strong>Protect your account with 2-Factor Authentication</strong>: With 2-Factor Authentication, you add an extra layer of security to your account in case your password is stolen. After you set up 2-Step Verification, you'll sign in to your account in two steps using:

        <br> - Something you know, like your password
        <br> - Something you have, access to your email";

        $desc .= "<br><strong>Single Device Login Limitation</strong>: If enabled, logging in on a new device or browser will automatically log out any other active session for that same user. The disconnected session will see a message explaining which device/IP/location triggered it. Admin users are exempt from this rule.";
        return $desc;
    }

    public function getName() {
        return "LoginControl";
    }

    public function getUUID() {
        return "LoginControl-5ee8405eaaa16";
    }

    public function getPluginVersion() {
        return "3.0";
    }

    public function getEmptyDataObject() {
        $obj = new stdClass();

        $obj->singleDeviceLogin = false; // will disconnect other devices
        self::addDataObjectHelper('singleDeviceLogin', 'Allow login from a single device only', 'When a user logs in from a new device/browser, any other active session for that user is automatically logged out (except admin users). The disconnected user sees which device/IP/location triggered it.');

        $obj->enable2FA = false;
        self::addDataObjectHelper('enable2FA', 'Enable e-mail 2FA', 'Require users to confirm a new device via a confirmation link sent to their e-mail before they can finish logging in.');

        $o = new stdClass();
        $obj->textFor2FASubject = "Confirm {siteName} log in from a new browser";
        $o->type = "textarea";
        $o->value = "Dear {user},

If you recently tried to log into your {siteName} account from {userIP} using the device {userAgent}, please complete your login by clicking {confirmationLink}.

If the login attempt was NOT done by you, secure your account by changing your {siteName} password immediately.

Best regards,

{siteName}";
        $obj->textFor2FABody = $o;

        $obj->enablePGP2FA = false;
        self::addDataObjectHelper('enablePGP2FA', 'Enable PGP 2FA, please <a target=\'_blank\' href=\'https://github.com/WWBN/AVideo/wiki/PGP-2FA-Login\'>read this</a>', '2-Factor-Authentication with a Pretty Good Privacy (PGP) challenge');

        return $obj;
    }

    public function getPluginMenu() {
        global $global;
        $menu = '<button onclick="avideoModalIframe(webSiteRootURL+\'plugin/LoginControl/View/editor.php\')" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fa fa-edit"></i> Edit</button>';
        $menu .= '<button onclick="avideoModalIframe(webSiteRootURL+\'plugin/LoginControl/pgp/keys.php\')" class="btn btn-primary btn-sm btn-xs btn-block"><i class="fas fa-key"></i> PGP Tools</button>';
        return $menu;
    }

    public function onUserSignIn($users_id) {
        if (empty($_REQUEST['confirmation'])) {
            // create the log
            self::createLog($users_id);
        }
        // check if the user confirmed this device before
        if (!self::ignore2FA($users_id) && self::is2FAEnabled($users_id) && !self::is2FAConfirmed($users_id)) {
            _error_log("LoginControl::onUserSignIn 2FA is required for user ({$users_id}) (" . get_browser_name() . ") (" . getDeviceID() . ") (" . $_SERVER['HTTP_USER_AGENT'] . ")");
            $sent = self::send2FAEmail($users_id);
            // Keep the device signed out even when the confirmation email cannot be delivered.
            User::logoff();
            if (!$sent) {
                _error_log("LoginControl::onUserSignIn 2FA your email could not be sent ({$users_id})", AVideoLog::$ERROR);
            }
            $message = $sent ? __("Please check your email for 2FA confirmation ")
                : __("2FA is required but the confirmation email could not be sent, please contact the site administrator");
            // The broker returns to a browser page, including in the login popup. Keep email details out of the URL.
            if (str_ends_with(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? ''), '/plugin/LoginSocialPlatforms/callback.php')) {
                global $global;
                header('Location: ' . $global['webSiteRootURL'] . 'user?error=' . urlencode(trim($message)));
                exit;
            }
            header('Content-Type: application/json');
            if ($sent) {
                $u = new User($users_id);
                $hiddenemail = self::getHiddenEmail($u->getEmail());
                $message .= "<br>($hiddenemail)";
            }
            die(json_encode(['error' => $message]));
        } else {
            /* Cannot use it due the first page cache. it may work with AJAX
              $row = self::getPreviewsLogin(User::getId());
              if(!empty($row)){
              setToastMessage(__("Last login was on ")." ".$row['ago']." (".$row['device'].")");
              }
             *
             */
        }
    }

    // SECURITY REVIEW: isAVideoEncoder() is a spoofable User-Agent match (any client can send
    // "User-Agent: AVideoEncoder" and skip 2FA with just a valid password). This is a KNOWN,
    // DELIBERATE, ACCEPTED RISK, not an oversight — the real Encoder component authenticates
    // statelessly with no persistent device ID, so is2FAConfirmed() (device-ID keyed) can never
    // become true for it; removing this exemption permanently locks any 2FA-enabled account out
    // of the Encoder with no workaround in the current architecture. Do not "fix" this again
    // without first re-raising the tradeoff with the site maintainer. See repo memory
    // avideo-encoder-2fa-exemption-accepted-risk.md for the full history/decision record.
    private static function ignore2FA($users_id = "") {
        if ($url = isAVideoEncoder()) {
            _error_log("LoginControl::ignore2FA is an Encoder ($url) login 2FA ignored");
            return true;
        }
        return false;
    }

    private static function getHiddenEmail($email) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $parts = explode("@", $email);
        $hiddenemail = "";
        $part0Len = strlen($parts[0]);
        $hiddenemail = substr($parts[0], 0, 2);
        for ($i = 2; $i < $part0Len; $i++) {
            $hiddenemail .= "*";
        }
        $hiddenemail .= "@";
        $part1Len = strlen($parts[1]);
        for ($i = 0; $i < $part1Len - 4; $i++) {
            $hiddenemail .= "*";
        }
        $hiddenemail .= substr($parts[1], $part1Len - 4);
        return $hiddenemail;
    }

    public static function createLog($users_id) {
        global $global, $loginControlCreateLog;
        if (empty($users_id)) {
            return false;
        }
        if (empty($loginControlCreateLog)) {
            //_error_log("LoginControl::createLog {$_SERVER['SCRIPT_NAME']} " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
            $ulh = new logincontrol_history(0);
            $ulh->setIp(getRealIpAddr());
            $ulh->setStatus(self::is2FAConfirmed($users_id) ? logincontrol_history_status::$CONFIRMED : logincontrol_history_status::$WAITING_CONFIRMATION);
            $ulh->setUniqidV4(getDeviceID());
            $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            // Direct, social, WordPress and mobile sign-ins can use other fields than user/pass.
            // Keep headerless clients in device selection without counting recording and CLI logins.
            if ($agent === '') {
                $script = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
                if (!empty($global['switchUserFromRequestCredentials'])
                    || (!empty($_REQUEST['user']) && !empty($_REQUEST['pass']))
                    || !empty($_COOKIE['credentials'])
                    || str_ends_with($script, '/objects/login.json.php')
                    || str_ends_with($script, '/plugin/LoginSocialPlatforms/callback.php')
                    || str_ends_with($script, '/plugin/LoginWordPress/view/login.json.php')
                    || preg_match('~/plugin/(MobileManager|MobileYPT)/~', $script)) {
                    $agent = logincontrol_history::API_WITHOUT_USER_AGENT;
                }
            }
            $ulh->setUser_agent($agent);
            $ulh->setUsers_id($users_id);
            $ulh->setConfirmation_code(self::getConfirmationCode($users_id, getDeviceID()));
            $loginControlCreateLog = $ulh->save();
        }
        return $loginControlCreateLog;
    }

    public static function getConfirmationCode($users_id, $uniqidV4) {
        $row = logincontrol_history::getLastLoginAttempt($users_id, $uniqidV4);
        if (!empty($row) && ($row['status'] === logincontrol_history_status::$CONFIRMED || strtotime($row['modified']) > strtotime("-24 hours"))) {
            return $row['confirmation_code'];
        } elseif (empty($row)) {
            _error_log("LoginControl::getConfirmationCode first login attempt $users_id, $uniqidV4");
        } else {
            _error_log("LoginControl::getConfirmationCode ERROR  $users_id, $uniqidV4");
            if ($row['status'] === logincontrol_history_status::$CONFIRMED) {
                _error_log("LoginControl::getConfirmationCode wrong status [{$row['status']}] ");
            }
            if (strtotime($row['modified']) > strtotime("-24 hours")) {
                _error_log("LoginControl::getConfirmationCode wrong modification is too old [{$row['modified']}] ");
            }
        }
        return _uniqid(); // SECURITY: CSPRNG value, not clock-based uniqid()
    }

    public static function is2FAEnabled($users_id) {
        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");
        //check for 2fa
        if ($obj->enable2FA) {
            // check if the user confirmed this device before
            return self::isUser2FAEnabled($users_id);
        }
        return false;
    }

    public static function is2FAConfirmed($users_id) {
        return !empty(logincontrol_history::is2FAConfirmed($users_id, getDeviceID()));
    }

    public static function getLastLoginOnDevice($users_id, $uniqidV4 = "", $refreshCache = false) {
        if (empty($uniqidV4)) {
            $uniqidV4 = getDeviceID();
        }
        $row = logincontrol_history::getLastLoginAttempt($users_id, $uniqidV4, $refreshCache);
        if (empty($row)) {
            _error_log("LoginControl::getLastLoginOnDevice Not found $users_id, " . $uniqidV4);
        }
        return $row;
    }

    public static function send2FAEmail($users_id) {
        global $config, $global;
        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");

        $u = new User($users_id);
        $to = $u->getEmail();
        if (empty($to)) {
            _error_log("LoginControl::send2FAEmail the user {$users_id} does not have and email");
            return false;
        }

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            _error_log("LoginControl::send2FAEmail the email {$to} for user {$users_id} is invalid");
            setToastMessage(__("Your email is invalid"));
            return false;
        }

        if(empty($config) || !is_object($config)){
            require_once $global['systemRootPath'] . 'objects/configuration.php';
            if (class_exists('AVideoConf')) {
                $config = new AVideoConf();
            }
        }

        $user = $u->getNameIdentificationBd();
        if(!empty($config) && is_object($config)){
            $siteName = $config->getWebSiteTitle();
        }else{
            $siteName = '';
        }
        $userIP = getRealIpAddr();
        $userAgent = get_browser_name();
        $confirmation = self::getConfirmationCodeHash($users_id);
        if (empty($confirmation)) {
            _error_log("LoginControl::send2FAEmail error on generate confirmation code hash {$users_id}");
            return false;
        }

        $confirmationLink = self::getConfirmationLink($confirmation);
        $confirmationLinkATag = '<a href="' . $confirmationLink . '">' . __("Here") . '</a>';

        $search = ['{user}', '{siteName}', '{userIP}', '{userAgent}', '{confirmationLink}'];
        $replace = [$user, $siteName, $userIP, $userAgent, $confirmationLinkATag];

        $subject = str_replace($search, $replace, $obj->textFor2FASubject);
        $message = str_replace($search, $replace, $obj->textFor2FABody->value);

        $message = nl2br($message);

        _error_log("LoginControl::send2FAEmail $subject - $message");
        return sendSiteEmail($to, $subject, $message);
    }

    private static function getConfirmationCodeHash($users_id) {
        if (empty($users_id)) {
            return false;
        }
        $lastLogin = self::getLastLoginOnDevice($users_id);
        if (empty($lastLogin)) {
            if (self::createLog($users_id)) {
                // createLog() just wrote this same row; the identical SELECT above is cached
                // as empty by sqlDAL::readSql for the rest of this request, so force a fresh read.
                $lastLogin = self::getLastLoginOnDevice($users_id, "", true);
                if (empty($lastLogin)) {
                    _error_log("LoginControl::getConfirmationCodeHash we could not find the last login for the user {$users_id}");
                    return false;
                }
            } else {
                _error_log("LoginControl::getConfirmationCodeHash we could not create the login log for the user {$users_id}");
                return false;
            }
        }
        $confirmationCode = $lastLogin['confirmation_code'];
        return encryptString(json_encode(['confirmation_code' => $confirmationCode, 'users_id' => $users_id, 'uniqidV4' => getDeviceID()]));
    }

    public static function validateConfirmationCodeHash($code) {
        if (empty($code)) {
            return false;
        }
        $decryptedCode = decryptString($code);
        if (empty($decryptedCode)) {
            _error_log("LoginControl::validateConfirmationCodeHash we could not decrypt code {$code}");
            return false;
        }

        $json = _json_decode($decryptedCode);
        if (empty($json)) {
            _error_log("LoginControl::validateConfirmationCodeHash we could not decrypt json {$json}");
            return false;
        }

        return self::confirmCode($json->users_id, $json->confirmation_code, $json->uniqidV4);
    }

    public function getStart() {
        global $global;
        // SECURITY REVIEW: same accepted-risk UA-based encoder exemption as ignore2FA() above —
        // see avideo-encoder-2fa-exemption-accepted-risk.md before changing this.
        if (isAVideoEncoder()) {
            _error_log("LoginControl::getStart Login from encoder, do not do anything");
            return false;
        }
        $obj = $this->getDataObject();
        // A page opened before YPTSocket was disabled can still ask for a read-only decision.
        if ($obj->singleDeviceLogin && !AVideoPlugin::isEnabledByName('YPTSocket')
            && realpath($_SERVER['SCRIPT_FILENAME']) !== __DIR__ . DIRECTORY_SEPARATOR . 'checkDevice.json.php') {
            $ignoreScriptList = ['/plugin/Live/stats.json.php'];
            if (in_array($_SERVER['SCRIPT_NAME'], $ignoreScriptList)) {
                return false;
            }

            // check if the user is logged somewhere else and log him off
            if (self::isSingleDeviceLoginEnforced() && !self::isLoggedFromSameDevice()) {
                $users_id = User::getId();
                // build the explanation BEFORE logoff(), it needs the still-authenticated user id
                $msg = self::getSingleDeviceLogoutMessage($users_id);
                _error_log("LoginControl::getStart disconnecting user ({$users_id}): singleDeviceLogin is enabled and a login from a different device was detected");
                User::logoff();
                gotToLoginAndComeBackHere($msg);
            }
        }
        if (self::challengeThisPage()) {
            // JSON/API callers get a clean JSON rejection instead of the HTML challenge page
            if (preg_match('/.json/i', $_SERVER["REQUEST_URI"]) || preg_match('/plugin\/API/', $_SERVER["REQUEST_URI"])) {
                header('Content-Type: application/json');
                die(json_encode(['error' => true, 'msg' => 'Please complete your pending Two-Factor (PGP) challenge']));
            }
            include_once $global['systemRootPath'] . 'plugin/LoginControl/pgp/challenge.php';
            exit;
        }
    }

    /**
     * User-facing explanation for a singleDeviceLogin logout, so it doesn't look like a random
     * session drop — tells the user which device/IP/location/time triggered the disconnect.
     */
    public static function getSingleDeviceLogoutMessage($users_id) {
        $msg = __("You were disconnected because your account was used to log in from another device or location");
        $row = self::isUser2FAEnabled($users_id) ? self::getLastConfirmedLogin($users_id) : self::getLastLogin($users_id);
        if (empty($row)) {
            return $msg;
        }
        $details = [];
        if (!empty($row['device'])) {
            $details[] = $row['device'];
        }
        if (!empty($row['ip'])) {
            $details[] = "IP: {$row['ip']}";
        }
        if (AVideoPlugin::loadPluginIfEnabled('User_Location')) {
            $location = IP2Location::getLocation($row['ip']);
            if (!empty($location)) {
                $details[] = "{$location['country_name']}, {$location['region_name']}, {$location['city_name']}";
            }
        }
        if (!empty($row['ago'])) {
            $details[] = $row['ago'];
        }
        if (!empty($details)) {
            $msg .= '<br>' . implode(' &bull; ', $details);
        }
        return $msg;
    }

    public static function getLastLogin($users_id) {
        return logincontrol_history::getLastLogin($users_id);
    }

    public static function getPreviewsLogin($users_id) {
        if (self::isUser2FAEnabled($users_id)) {
            return logincontrol_history::getPreviewsConfirmedLogin($users_id);
        } else {
            return logincontrol_history::getPreviewsLogin($users_id);
        }
    }

    public static function getLastConfirmedLogin($users_id) {
        return logincontrol_history::getLastConfirmedLogin($users_id);
    }

    public static function isSingleDeviceLoginEnforced() {
        global $global;
        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");
        if (empty($obj->singleDeviceLogin) || !User::isLogged() || User::isAdmin() || User::isSwapBackActive() || isAVideoEncoder()) {
            return false;
        }
        if (!isAVideoMobileApp()) {
            return true;
        }
        // The app sends credentials on its own requests. A WebView can then use just the session cookie.
        // For those requests check the recorded sign-in for this account and device, not just today's user agent.
        if (!empty($global['loggedInFromRequestCredentials'])) {
            return false;
        }
        return !self::isLastSignInHereFromTheApp(User::getId());
    }

    private static function isLastSignInHereFromTheApp($users_id) {
        $login = self::isUser2FAEnabled($users_id)
            ? logincontrol_history::is2FAConfirmed($users_id, getDeviceID())
            : logincontrol_history::getLastLoginAttempt($users_id, getDeviceID(), true);
        return !empty($login['user_agent']) && isAVideoMobileApp($login['user_agent']);
    }

    /**
     * For a request without a session: true when the remember-me cookie belongs to an account that already signed in on
     * a newer device. Restoring that login would make this browser the newest device and sign the other one out.
     */
    public static function isRememberedLoginReplaced() {
        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");
        if (empty($obj->singleDeviceLogin) || isAVideoEncoder()) {
            return false;
        }
        $cookie = User::getUserCookieCredentials();
        $users_id = empty($cookie->users_id) ? 0 : intval($cookie->users_id);
        if (empty($users_id) || User::isAdmin($users_id) || (isAVideoMobileApp() && self::isLastSignInHereFromTheApp($users_id))) {
            return false;
        }
        return !self::isSameDeviceAsLastLogin($users_id, getDeviceID());
    }

    public static function isLoggedFromSameDevice() {
        if (!User::isLogged()) {
            return true;
        }
        return self::isSameDeviceAsLastLogin(User::getId(), getDeviceID());
    }

    public static function isSameDeviceAsLastLogin($users_id, $uniqidV4) {
        if (self::isUser2FAEnabled($users_id)) {
            $row = self::getLastConfirmedLogin($users_id);
        } else {
            $row = self::getLastLogin($users_id);
        }
        if (!empty($row) && $row['uniqidV4'] === $uniqidV4) {
            return true;
        } elseif (empty($row)) {
            _error_log("LoginControl::isSameDeviceAsLastLogin that is the user first login at all {$users_id} ");
            return true;
        }
        _error_log("LoginControl::isSameDeviceAsLastLogin different device for user {$users_id}");

        return false;
    }

    public static function confirmCode($users_id, $code, $uniqidV4 = "") {
        $lastLogin = self::getLastLoginOnDevice($users_id, $uniqidV4);
        if (empty($lastLogin)) {
            return false;
        }
        $confirmationCode = $lastLogin['confirmation_code'];
        if ($confirmationCode === $code) {
            $ulh = new logincontrol_history($lastLogin['id']);
            $ulh->setStatus(logincontrol_history_status::$CONFIRMED);
            return $ulh->save();
        } else {
            _error_log("LoginControl::confirmCode the code does not match $users_id, sent: $code, expected: {$confirmationCode}");
            return false;
        }
    }

    public function getMyAccount($users_id) {
        global $global;

        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");

        if (!empty($obj) && !empty($obj->enable2FA)) {
            echo '<div class="form-group">
    <label class="col-md-4 control-label">' . __("Enable 2FA Login") . '</label>
    <div class="col-md-8 inputGroupContainer">';
            include $global['systemRootPath'] . 'plugin/LoginControl/switchUser2FA.php';
            echo '</div></div>';
        }
    }

    public static function isUser2FAEnabled($users_id) {
        global $config;
        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");
        if (!empty($obj) && !empty($obj->enable2FA)) {
            $user = new User($users_id);
            return !empty($user->getExternalOption('2FAEnabled'));
        }
        return false;
    }

    public static function setUser2FA($users_id, $value = true) {
        $obj = AVideoPlugin::getObjectDataIfEnabled("LoginControl");
        if (!empty($obj) && !empty($obj->enable2FA)) {
            $user = new User($users_id);
            return $user->addExternalOptions('2FAEnabled', $value);
        }
        return false;
    }

    public static function getConfirmationLink($confirmation) {
        global $global;
        return "{$global['webSiteRootURL']}plugin/LoginControl/confirm.php?confirmation={$confirmation}";
    }

    public static function profileTabName($users_id) {
        global $global;
        include $global['systemRootPath'] . 'plugin/LoginControl/profileTabName.php';
    }

    public static function profileTabContent($users_id) {
        global $global;
        include $global['systemRootPath'] . 'plugin/LoginControl/profileTabContent.php';
    }

    public function onUserSocketConnect() {
        global $global;
        $obj = $this->getDataObject();
        if (preg_match('/Chat2/', $_SERVER["SCRIPT_FILENAME"]) || !$obj->singleDeviceLogin || !User::isLogged() || User::isAdmin()) {
            return;
        }
        // The Cache plugin reuses a home page in all sessions of this user, so a page made for an exempt session ("Use
        // this user", the app) must also carry the check. checkDevice.json.php answers that those sessions are allowed.
        // It cannot see credentials sent only with this page, so an app page opened with them does not ask.
        if (!isAVideoMobileApp() || empty($global['loggedInFromRequestCredentials'])) {
            echo 'var loginControlUsersId = ' . intval(User::getId()) . ';' . PHP_EOL;
            echo file_get_contents($global['systemRootPath'] . 'plugin/LoginControl/onUserSocketConnect.js');
        }
    }

    public function updateScript() {
        global $global;
        //update version 2.0
        if (AVideoPlugin::compareVersion($this->getName(), "2.0") < 0) {
            $sqls = file_get_contents($global['systemRootPath'] . 'plugin/LoginControl/install/updateV2.0.sql');
            $sqlParts = explode(";", $sqls);
            foreach ($sqlParts as $value) {
                sqlDal::writeSql(trim($value));
            }
        }
        return true;
    }

    public static function setPGPKey($users_id, $key) {
        if (empty($users_id)) {
            return false;
        }
        $user = new User($users_id);
        return $user->addExternalOptions('PGPKey', $key);
    }

    public static function getPGPKey($users_id) {
        if (empty($users_id)) {
            return false;
        }
        $user = new User($users_id);
        return $user->getExternalOption('PGPKey');
    }

    public static function encryptPGPMessage($users_id, $message) {
        if (empty($users_id)) {
            return false;
        }
        $key = self::getPGPKey($users_id);
        return encryptMessage($message, $key);
    }

    public static function getChallenge() {
        if (!User::isLogged()) {
            return false;
        }
        _session_start();
        if (empty($_SESSION['user']['challenge']['text'])) {
            $_SESSION['user']['challenge']['text'] = uniqid();
            $_SESSION['user']['challenge']['isComplete'] = false;
        }
        $encMessage = self::encryptPGPMessage(User::getId(), $_SESSION['user']['challenge']['text']);
        return $encMessage["encryptedMessage"];
    }

    public static function verifyChallenge($response) {
        // SECURITY FIX (2026-09-01): was a loose `==` against an unset session value, which let
        // response=null/"" pass when no challenge had ever been issued. Do not revert to `==`.
        // must reject when no challenge was ever issued, otherwise NULL response == NULL unset text passes
        if (!empty($_SESSION['user']['challenge']['text']) && is_string($response) && hash_equals($_SESSION['user']['challenge']['text'], $response)) {
            _session_start();
            $_SESSION['user']['challenge']['isComplete'] = true;
            unset($_SESSION['user']['challenge']['text']); // single-use, prevent replay of a captured response
            return true;
        }
        return false;
    }

    public static function isChallengeComplete() {
        return !empty($_SESSION['user']['challenge']['isComplete']);
    }

    public static function userHasPGPActive($users_id) {
        $obj = AVideoPlugin::getObjectData("LoginControl");
        if (!$obj->enablePGP2FA) {
            return false;
        }

        $key = self::getPGPKey($users_id);
        return !empty($key);
    }

    public static function userNeedsToChallengePGP() {
        if (User::isLogged()) {
            if (self::userHasPGPActive(User::getId())) {
                if (!self::isChallengeComplete()) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function challengeThisPage() {
        if (self::userNeedsToChallengePGP()) {
            if (isVideo()) {
                return true;
            }
            // SECURITY FIX (2026-09-01): .json/plugin\API used to be exempt for ALL methods, so a
            // password-only session (PGP challenge still pending) could reach every mutating JSON/API
            // endpoint - the 2FA only ever gated HTML page renders. Now split below: GET stays exempt,
            // POST/mutating requests are blocked until the challenge is completed. Do not restore an
            // unconditional .json/plugin\API exemption without re-introducing that gap.
            // always exempt: the challenge flow itself, sockets, and external (non-browser) webhooks
            // SECURITY REVIEW (2026-11-19): GHSA-qvrg-7rhh-pcvc reported that these unanchored patterns
            // (and the GET-only ones below) match the query string of REQUEST_URI, so a password-only
            // session can skip the pending PGP challenge with e.g. "?x=WebSocket" — NOT a new capability /
            // DO NOT FIX alone: getStart() already skips this whole check for any "User-Agent: AVideoEncoder"
            // (accepted risk, see ignore2FA()), and GET .json endpoints stay exempt by design. Narrowing
            // only these patterns changes nothing for an attacker; making PGP 2FA stop a password holder
            // needs a non-spoofable Encoder identity first. See the advisory thread before re-patching.
            $pattersToWhitelist = [];
            $pattersToWhitelist[] = '/WebSocket/i';
            $pattersToWhitelist[] = '/LoginControl\/pgp/i';
            $pattersToWhitelist[] = '/plugin\/Live/on_';

            foreach ($pattersToWhitelist as $value) {
                if (preg_match($value, $_SERVER["REQUEST_URI"])) {
                    return false;
                }
            }

            // read-only JSON/API GET requests stay exempt (mobile app/AJAX compatibility);
            // POST/mutating requests must still complete the pending PGP challenge
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $pattersToWhitelistGetOnly = [];
                $pattersToWhitelistGetOnly[] = '/.json/i';
                $pattersToWhitelistGetOnly[] = '/plugin\/API/';
                foreach ($pattersToWhitelistGetOnly as $value) {
                    if (preg_match($value, $_SERVER["REQUEST_URI"])) {
                        return false;
                    }
                }
            }

            //var_dump($_SERVER["REQUEST_URI"]);
            return true;
        }
        return false;
    }

    public function getUsersManagerListButton() {
        global $global;
        $p = AVideoPlugin::loadPlugin("LoginControl");
        $obj = $p->getDataObject();
        if (empty($obj->enablePGP2FA)) {
            return "";
        }
        if (User::isAdmin()) {
            $btn = '<button type="button" class="btn btn-default btn-light btn-sm btn-xs btn-block" onclick="avideoAjax(webSiteRootURL+\\\'plugin/LoginControl/pgp/deletePublicKey.json.php?users_id=\'+ row.id + \'\\\', {globalToken: getGlobalToken()});" data-row-id="right"  data-toggle="tooltip" data-placement="left" title="' . __('This will disable the PGP 2FA') . '"><i class="fas fa-trash"></i> ' . __('Remove PGP Key') . '</button>';
        }
        return $btn;
    }

}
