<?php
/**
 * Return from the YPT Login broker: GET ?code=&state= (or ?error=&state=).
 *
 * The name does not end in .json.php on purpose: autoCSRFGuard() refuses cross-site arrivals on *.json.php, and this
 * page is reached from auth.ypt.me. It is protected by the single-use state and nonce kept in the session and by the
 * single-use code, exchanged server to server for a token signed for this exact site.
 */
require_once dirname(__FILE__) . '/../../videos/configuration.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsBroker.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsUsage.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsAccount.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsUserStore.php';

if (!AVideoPlugin::isEnabledByName('LoginSocialPlatforms')) {
    forbiddenPage(__('This login is disabled'));
}
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$loginAVideoMessages = [
    'site_disabled' => __('Sign in with YPT Login is disabled for this site'),
    'broker_unavailable' => __('The login service is temporarily unavailable, please try again later'),
    'access_denied' => __('Login canceled'),
];
$location = $global['webSiteRootURL'];
$message = '';
try {
    _session_start();
    if (!isset($_SESSION['loginAVideo']) || !is_array($_SESSION['loginAVideo'])) {
        $_SESSION['loginAVideo'] = [];
    }
    $pending = LoginAVideoProtocol::takePending($_SESSION['loginAVideo'], $_GET['state'] ?? '', time());
    _session_write_close();
    if ($pending === null) {
        throw new LoginAVideoException('state', __('Your login session expired, please try again'));
    }
    // LoginControl may exit inside login() for 2FA. A resolved account alone is not a sign-in.
    $usage = (object) ['event' => 'errors', 'account' => '', 'link' => '', 'receipt' => null];
    register_shutdown_function(static function () use ($usage, $pending) {
        $provider = $pending['provider'] ?? '';
        LoginSocialPlatformsUsage::record($provider, $usage->event, $usage->account);
        if ($usage->receipt !== null) {
            $outcome = $usage->event === 'signins' ? $usage->link
                : (in_array($usage->link, ['new', 'email'], true) ? $usage->link . '_incomplete' : 'incomplete');
            if (session_status() === PHP_SESSION_ACTIVE) {
                _session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            LoginAVideoBroker::reportOutcome($usage->receipt, $outcome, $usage->account);
        }
    });
    if (!empty($_GET['error'])) {
        $error = is_string($_GET['error']) ? $_GET['error'] : '';
        $usage->event = $error === 'access_denied' ? 'canceled' : 'errors';
        throw new LoginAVideoException('broker_error: ' . preg_replace('/[^a-z_]/', '', $error), $loginAVideoMessages[$error] ?? '');
    }
    $code = isset($_GET['code']) && is_string($_GET['code']) ? $_GET['code'] : '';
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $code)) {
        throw new LoginAVideoException('code_malformed');
    }
    $exchange = LoginAVideoBroker::exchangeCode($code);
    if (empty($exchange['token'])) {
        $error = (string) ($exchange['error'] ?? '');
        throw new LoginAVideoException('exchange: ' . preg_replace('/[^a-z_]/', '', $error), $loginAVideoMessages[$error] ?? '');
    }
    $jwks = LoginAVideoBroker::getJwks(LoginAVideoProtocol::tokenKid($exchange['token']));
    $identity = LoginAVideoProtocol::verifyToken($exchange['token'], $jwks, LoginAVideoBroker::brokerURL(), $global['webSiteRootURL'], (string) $pending['nonce'], time());
    $selected = LoginAVideoBroker::selectedProviders(AVideoPlugin::getObjectData('LoginSocialPlatforms'));
    if ($identity['provider'] !== ($pending['provider'] ?? '') || !LoginAVideoBroker::allowsProvider($identity['provider'], $selected)) {
        throw new LoginAVideoException('provider_not_allowed', __('This login is disabled'));
    }

    $usage->receipt = $exchange['receipt'] ?? null;
    $account = new LoginAVideoAccount(
        new LoginAVideoUserStore(),
        !empty($global['loginAVideoAllowAdmins']),
        function ($text) {
            _error_log($text, AVideoLog::$SECURITY);
        },
        '__'
    );
    $result = $account->resolve($identity);
    $usage->link = $result['linked'];
    $usage->event = 'incomplete';
    if ($result['created'] || $result['linked'] === 'email') {
        LoginSocialPlatformsUsage::record($identity['provider'], $result['created'] ? 'registrations' : 'linked');
    }

    if (User::isLogged() && (int) User::getId() !== (int) $result['users_id']) {
        // Signing in with another identity switches accounts instead of keeping the current one.
        User::logoff();
    }
    $userObject = new User($result['users_id']);
    $userObject->setSignInMethod(SessionSignIn::social($identity['provider'], $identity['email'], $identity['email_verified']));
    // LoginControl 2FA (onUserSignIn) and the account checks run inside login(), as for the other social logins.
    $status = $userObject->login(true);
    if ($status === User::USER_NOT_VERIFIED) {
        throw new LoginAVideoException('not_verified', __('You must verify your email before signing in, please check your email'));
    }
    if ($status !== User::USER_LOGGED || (int) User::getId() !== (int) $result['users_id']) {
        throw new LoginAVideoException('login_status_' . intval($status));
    }
    $usage->event = 'signins';
    $usage->account = LoginSocialPlatformsUsage::accountKey($result['users_id']);
    _error_log("LoginSocialPlatforms: users_id={$result['users_id']} signed in with {$identity['provider']} ({$result['linked']})");
    if (!empty($pending['redirectUri']) && isSafeRedirectURL($pending['redirectUri'])) {
        $location = $pending['redirectUri'];
    }
} catch (LoginAVideoException $e) {
    _error_log('LoginSocialPlatforms: login refused (' . $e->reason . ')', AVideoLog::$SECURITY);
    $message = $e->getMessage() !== '' ? $e->getMessage() : __('Login failed, please try again');
} catch (Throwable $e) {
    _error_log('LoginSocialPlatforms: login failed (' . get_class($e) . ')', AVideoLog::$SECURITY);
    $message = __('Login failed, please try again');
}
if ($message !== '') {
    $location = $global['webSiteRootURL'] . 'user?error=' . urlencode($message);
}
if (!isSameDomainAsMyAVideo($location)) {
    $location = $global['webSiteRootURL'];
}
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title><?php echo __('Login'); ?></title></head>
<body>
<script>
    window.opener = self;
    if (window.name == 'loginYPT') {
        window.close();
    } else {
        document.location = <?php echo json_encode($location, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    }
</script>
<noscript><a href="<?php echo htmlspecialchars($location, ENT_QUOTES, 'UTF-8'); ?>"><?php echo __('Continue'); ?></a></noscript>
</body>
</html>
