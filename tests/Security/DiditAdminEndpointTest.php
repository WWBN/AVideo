<?php
namespace Tests\Security\DiditAdminEndpoint;

use PHPUnit\Framework\TestCase;

class User { public static $admin = false; public static function isAdmin() { return self::$admin; } }
class AVideoPlugin
{
    public static $editable = true, $loads = 0;
    public static function loadPluginIfEnabled($name) { self::$loads++; return new self(); }
    public function canEditPlugin() { return self::$editable; }
    public function getUUID() { return 'synthetic-uuid'; }
}
class Plugin { public static function getPluginByUUID($uuid, $refresh = false) { return ['id' => 1, 'object_data' => '{}']; } }
class PluginAbstract { public static $dataObject = []; }
class AgeVerification { public static function resetCache() {} }
class AgeVerificationDidit
{
    public static $calls = [], $webhookError = null;
    public static function configureWebhook($sandbox, $save) { self::$calls[] = ['configure_webhook', $sandbox]; throw self::$webhookError; }
    public static function adminInfo($id) { self::$calls[] = ['info', $id]; return ['status' => 'required']; }
    public static function adminAction($id, $action, $reason) { self::$calls[] = [$action, $id, $reason]; return ['status' => 'verified']; }
    public static function revealSecret($field) { self::$calls[] = ['reveal_secret', $field]; return 'synthetic-revealed-secret'; }
}
class AVideoLog { public static $ERROR = 'error'; }
function header($value) {}
function http_response_code($code = null) { DiditAdminEndpointTest::$status = $code; }
function __($text) { return $text; }
function _error_log($message, $level = null) {}
function forbiddenPage($message) { throw new \RuntimeException($message, 403); }
function forbidIfNotPost() { if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new \RuntimeException('POST required', 405); } }
function forbidIfInvalidToken() { if (($_POST['globalToken'] ?? '') !== 'synthetic_token') { forbiddenPage('Token required'); } }

class DiditAdminEndpointTest extends TestCase
{
    public static $status = null;
    protected function setUp(): void
    {
        User::$admin = true;
        AVideoPlugin::$editable = true;
        AVideoPlugin::$loads = 0;
        AgeVerificationDidit::$calls = [];
        self::$status = null;
    }
    private function request(array $post, $method = 'POST')
    {
        $previous = [$_POST, $_SERVER['REQUEST_METHOD'] ?? null];
        $_POST = $post;
        $_SERVER['REQUEST_METHOD'] = $method;
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/CustomizeAdvanced/diditAdmin.json.php');
        $source = preg_replace('/require(?:_once)?\s+[^;]+;/', '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use Throwable; use RuntimeException; use InvalidArgumentException; use UnexpectedValueException; ?>' . $source);
            return json_decode(ob_get_contents(), true);
        } finally {
            ob_end_clean();
            [$_POST, $_SERVER['REQUEST_METHOD']] = $previous;
        }
    }
    /** @dataProvider privilegedActions */
    public function testEveryActionRefusesAnOrdinaryViewerBeforeWork($action): void
    {
        User::$admin = false;
        try {
            $this->request(['action' => $action, 'users_id' => 17, 'globalToken' => 'synthetic_token']);
            $this->fail('Ordinary viewer must be refused');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
            $this->assertSame(0, AVideoPlugin::$loads);
            $this->assertSame([], AgeVerificationDidit::$calls);
        }
    }
    public static function privilegedActions(): array
    {
        return array_map(function ($action) { return [$action]; }, ['search', 'info', 'require_new', 'approve', 'block', 'configure_webhook', 'reveal_secret']);
    }
    public function testAdminCanRevealOneSavedCredentialWithoutSavingOrProviderWork(): void
    {
        $response = $this->request(['action' => 'reveal_secret', 'field' => 'ageVerificationDiditAPIKey', 'globalToken' => 'synthetic_token']);
        $this->assertFalse($response['error']);
        $this->assertSame('ageVerificationDiditAPIKey', $response['field']);
        $this->assertSame('synthetic-revealed-secret', $response['value']);
        $this->assertSame([['reveal_secret', 'ageVerificationDiditAPIKey']], AgeVerificationDidit::$calls);
    }
    public function testLockedSetupCannotRevealSavedCredentials(): void
    {
        AVideoPlugin::$editable = false;
        $this->expectExceptionCode(403);
        $this->request(['action' => 'reveal_secret', 'field' => 'ageVerificationDiditAPIKey', 'globalToken' => 'synthetic_token']);
    }
    public function testAdminMustUsePostAndValidToken(): void
    {
        foreach ([['GET', 'synthetic_token', 405], ['POST', '', 403]] as $case) {
            try {
                $this->request(['action' => 'approve', 'users_id' => 17, 'globalToken' => $case[1]], $case[0]);
                $this->fail('Request must be refused');
            } catch (\RuntimeException $e) {
                $this->assertSame($case[2], $e->getCode());
                $this->assertSame([], AgeVerificationDidit::$calls);
            }
        }
    }
    public function testAuthorizedAdminActionUsesTheValidatedTarget(): void
    {
        $response = $this->request(['action' => 'approve', 'users_id' => '17', 'reason' => 'Authorized test', 'globalToken' => 'synthetic_token']);
        $this->assertFalse($response['error']);
        $this->assertSame([['approve', 17, 'Authorized test']], AgeVerificationDidit::$calls);
    }
    public function testLockedSetupCannotChangeCloudConfiguration(): void
    {
        AVideoPlugin::$editable = false;
        $this->expectExceptionCode(403);
        $this->request(['action' => 'configure_webhook', 'environment' => 'live', 'globalToken' => 'synthetic_token']);
    }
    public function testWebhookStateTheAdministratorMustResolveIsShown(): void
    {
        AgeVerificationDidit::$webhookError = new \UnexpectedValueException('Multiple matching Didit destinations; review them in the console');
        $response = $this->request(['action' => 'configure_webhook', 'environment' => 'sandbox', 'globalToken' => 'synthetic_token']);
        $this->assertTrue($response['error']);
        $this->assertSame(409, self::$status);
        $this->assertSame('Multiple matching Didit destinations; review them in the console', $response['msg']);
        $this->assertSame([['configure_webhook', true]], AgeVerificationDidit::$calls);
    }
    public function testUnexpectedWebhookFailureKeepsTheGenericMessage(): void
    {
        AgeVerificationDidit::$webhookError = new \RuntimeException('Didit API request failed (HTTP 401)', 401);
        $response = $this->request(['action' => 'configure_webhook', 'environment' => 'live', 'globalToken' => 'synthetic_token']);
        $this->assertTrue($response['error']);
        $this->assertSame(503, self::$status);
        $this->assertStringNotContainsString('HTTP 401', $response['msg']);
    }
}
