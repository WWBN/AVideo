<?php
namespace Tests\Security\DiditAuthority;

use PHPUnit\Framework\TestCase;

class User
{
    public static function isAdmin() { return false; }
    public static function isLogged() { return true; }
    public static function getBirthIfIsSet() { throw new \RuntimeException('Didit must not use the editable profile date'); }
}
class AgeVerificationDidit
{
    public static $calls = 0;
    public static function getStatus() { self::$calls++; return 'required'; }
    public static function getDeniedNotice() { return 'synthetic retry notice'; }
}
class AVideoPlugin
{
    public static $sandbox = true;
    public static function getDataObjectIfEnabled($name) { return (object) ['ageVerificationDiditSandbox' => self::$sandbox]; }
}
function isCommandLineInterface() { return false; }
function __($text) { return $text; }
function getToken($timeout = 0) { $GLOBALS['diditCardTokenTimeout'] = $timeout; return 'synthetic-card-token'; }
function addQueryStringParameter($url, $name, $value) { return $url . '?' . http_build_query([$name => $value]); }
function getSelfURI() { return '/requested-video'; }

$diditAuthoritySource = file_get_contents(dirname(__DIR__, 2) . '/objects/AgeVerification.php');
eval('namespace ' . __NAMESPACE__ . '; ' . substr($diditAuthoritySource, 5));

class DiditAgeGateAuthorityTest extends TestCase
{
    private function card($message = '', $context = 'site', $status = 'required')
    {
        $GLOBALS['global'] = ['systemRootPath' => dirname(__DIR__, 2) . '/', 'webSiteRootURL' => 'https://local.example/'];
        (new \ReflectionProperty(AgeVerification::class, 'settings'))->setValue(null, (object) [
            'mode' => 'site', 'method' => 'didit', 'minimumAge' => 18, 'rememberDays' => 30, 'message' => $message, 'exitURL' => 'https://local.example/']);
        (new \ReflectionProperty(AgeVerification::class, 'status'))->setValue(null, $status);
        (new \ReflectionProperty(AgeVerification::class, 'statusIdentity'))->setValue(null,
            [$_SESSION['user']['id'] ?? 0, $_SESSION['user']['isAdmin'] ?? 0, $_SESSION['user']['birth_date'] ?? '']);
        return AgeVerification::getGateCardData($context);
    }

    public function testDiditCardUsesTheTokenLifetimeThatCoversPageCaches(): void
    {
        $data = $this->card();
        $this->assertSame('synthetic-card-token', $data['token']);
        $this->assertSame(0, $GLOBALS['diditCardTokenTimeout'], 'getToken default extends validity by cacheExpirationTime; one hour does not cover longer cached pages');
    }

    public function testDiditCardPreservesTheConfiguredMessageAndKeepsDefaultInstructions(): void
    {
        $message = 'Custom notice for our viewers.';
        $data = $this->card($message);
        $this->assertSame($message, $data['message']);
        $this->assertTrue($data['didit']);
        $this->assertStringContainsString('plugin/CustomizeAdvanced/didit.json.php', $data['endpoint']);
        $this->assertStringContainsString('verify your age with a secure ID check', $this->card()['message']);
        $kids = $this->card($message, AgeVerification::CONTEXT_KIDS);
        $this->assertNotSame($message, $kids['message']);
        $this->assertFalse($kids['didit']);
        $this->assertSame('', $kids['token']);
    }

    /** Viewers see no vendor name; only the administrator setup names Didit. */
    public function testViewerTextsDoNotNameTheVendor(): void
    {
        $root = dirname(__DIR__, 2);
        $card = file_get_contents($root . '/view/ageVerification/gateCard.php');
        $viewer = [$this->card()['message'], $card, file_get_contents($root . '/plugin/CustomizeAdvanced/diditReturn.php'),
            file_get_contents($root . '/plugin/CustomizeAdvanced/didit.json.php')];
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", implode("\n", $viewer) . $this->viewerMethods($root), $texts);
        foreach ($texts[1] as $text) {
            $this->assertStringNotContainsStringIgnoringCase('didit', $text);
        }
        $this->assertStringNotContainsStringIgnoringCase('didit', $this->card()['message']);
    }

    /** The viewer-facing part of the provider class (the administrator messages below it may name Didit). */
    private function viewerMethods($root)
    {
        $source = file_get_contents($root . '/plugin/CustomizeAdvanced/AgeVerificationDidit.php');
        $start = strpos($source, 'public static function handle(');
        $end = strpos($source, 'public static function evaluateDecision(');
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);
        return substr($source, $start, $end - $start);
    }

    public function testRefusedDiditCardExplainsWhenANewCheckIsPossible(): void
    {
        $data = $this->card('', 'site', 'denied');
        $this->assertSame('synthetic retry notice', $data['deniedNotice']);
        $this->assertArrayNotHasKey('deniedNotice', $this->card());
    }

    public function testDiditPageCacheSeparatesEnvironmentWhileTheAccountStaysRequired(): void
    {
        $GLOBALS['global']['systemRootPath'] = dirname(__DIR__, 2) . '/';
        $settings = new \ReflectionProperty(AgeVerification::class, 'settings');
        $settings->setValue(null, (object) ['mode' => 'site', 'method' => 'didit', 'minimumAge' => 18,
            'rememberDays' => 30, 'message' => '', 'exitURL' => '']);
        (new \ReflectionProperty(AgeVerification::class, 'restrictedCategoriesIds'))->setValue(null, []);
        (new \ReflectionProperty(AgeVerification::class, 'status'))->setValue(null, 'required');
        (new \ReflectionProperty(AgeVerification::class, 'statusIdentity'))->setValue(null,
            [$_SESSION['user']['id'] ?? 0, $_SESSION['user']['isAdmin'] ?? 0, $_SESSION['user']['birth_date'] ?? '']);
        AVideoPlugin::$sandbox = true;
        $sandbox = AgeVerification::getCacheKeySuffix();
        $this->assertSame($sandbox, AgeVerification::getCacheKeySuffix());
        AVideoPlugin::$sandbox = false;
        $this->assertNotSame($sandbox, AgeVerification::getCacheKeySuffix(), 'Live must not reuse a card saying this is only a Sandbox test');
        $settings->getValue()->method = 'confirm';
        $native = AgeVerification::getCacheKeySuffix();
        AVideoPlugin::$sandbox = true;
        $this->assertSame($native, AgeVerification::getCacheKeySuffix(), 'Native cache keys keep their existing contract');
        $settings->getValue()->mode = 'disabled';
        $this->assertSame('', AgeVerification::getCacheKeySuffix());
    }

    public function testNativeProfileAndCookiesAreNotAuthorityForDidit(): void
    {
        $GLOBALS['global']['systemRootPath'] = dirname(__DIR__, 2) . '/';
        $settings = new \ReflectionProperty(AgeVerification::class, 'settings');
        $settings->setValue(null, (object) ['mode' => 'site', 'method' => 'didit', 'minimumAge' => 18, 'rememberDays' => 30]);
        $_COOKIE['avideoAgeVerified'] = 'old-native-answer';
        $_COOKIE['avideoAgeDenied'] = '1';
        AgeVerificationDidit::$calls = 0;
        $method = new \ReflectionMethod(AgeVerification::class, 'computeStatus');
        $this->assertSame('required', $method->invoke(null));
        $this->assertSame(1, AgeVerificationDidit::$calls);
    }
}
