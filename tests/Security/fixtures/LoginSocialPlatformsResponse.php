<?php

namespace Tests\Security\LoginResponse;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/LoginSocialPlatformsProviders.php';
require dirname(__DIR__, 2) . '/fixtures/social-login-user.php';
require_once dirname(__DIR__, 3) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';

// Capture the real redirect before the endpoint exits. No server, provider or mail transport.
function header($value)
{
    if (str_starts_with($value, 'Location: https://site.example/AVideo/user?error=')) {
        echo urldecode(substr($value, strpos($value, '=') + 1));
    }
}
function __($text) { return $text; }
function enforceRateLimit(...$args) {}
function get_browser_name() { return 'test'; }
function getDeviceID() { return 'test'; }
function _error_log(...$args) {}
class AVideoLog { public static $ERROR = 'ERROR'; }
class AVideoPlugin
{
    public static function getObjectData($name) { return new \stdClass(); }
    public static function isEnabledByName($name) { return false; }
}
class_alias(AVideoPlugin::class, 'AVideoPlugin');
class User
{
    public static function logoff() { echo 'logged-off '; }
    public function getEmail() { return 'test@example.org'; }
}

$global['webSiteRootURL'] = 'https://site.example/AVideo/';
$scenario = $argv[1];
if (in_array($scenario, ['timeout', 'malformed', 'empty'], true)) {
    $_GET = ['provider' => 'google'];
    \ObjectYPT::$response = ['timeout' => false, 'malformed' => '<html>', 'empty' => '{"providers":[]}'][$scenario];
    $source = file_get_contents(dirname(__DIR__, 3) . '/plugin/LoginSocialPlatforms/start.php');
    // Run only the provider selection and failure path, without loading the installation.
    $start = strpos($source, '$provider =');
    $end = strpos($source, '$redirectUri =', $start);
    eval('namespace ' . __NAMESPACE__ . '; use \LoginAVideoBroker; ' . substr($source, $start, $end - $start));
    exit(1);
}

$_SERVER['HTTP_USER_AGENT'] = 'test';
$_SERVER['SCRIPT_FILENAME'] = '/site/AVideo/' . (str_starts_with($scenario, 'callback-')
    ? 'plugin/LoginSocialPlatforms/callback.php' : 'objects/login.json.php');
$methods = \Tests\Security\SocialLoginFixtures\extractProductionMethods('plugin/LoginControl/LoginControl.php', ['onUserSignIn']);
eval('namespace ' . __NAMESPACE__ . '; use \stdClass; class LoginControl {
    public static function createLog($id) {}
    public static function ignore2FA($id) { return false; }
    public static function is2FAEnabled($id) { return true; }
    public static function is2FAConfirmed($id) { return false; }
    public static function send2FAEmail($id) { return str_ends_with($GLOBALS["scenario"], "-sent"); }
    public static function getHiddenEmail($email) { return "masked"; }
' . $methods . '}');
(new LoginControl())->onUserSignIn(1);
exit(1);
