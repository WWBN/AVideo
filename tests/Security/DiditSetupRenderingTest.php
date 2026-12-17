<?php
namespace Tests\Security\DiditSetup;

use PHPUnit\Framework\TestCase;

class User { public static function isAdmin() { return true; } }
class Page
{
    public function __construct($titles) {}
    public function setExtraScripts($scripts) {}
    public function setExtraStyles($styles) {}
    public function print() {}
}
class AVideoPlugin
{
    public static function getObjectData($name)
    {
        $data = (object) ['ageVerificationDiditEnabled' => true, 'ageVerificationDiditSandbox' => true,
            'ageVerificationMode' => (object) ['type' => ['disabled' => 'Off', 'site' => 'Whole site'], 'value' => 'site'],
            'ageVerificationMinimumAge' => 18, 'ageVerificationExitURL' => '', 'ageVerificationDiditLiveWebhookURL' => 'https://receiver.example/plugin/CustomizeAdvanced/diditWebhook.php'];
        foreach (['ageVerificationDidit', 'ageVerificationDiditLive'] as $prefix) {
            $data->{$prefix . 'Workflow'} = AgeVerificationDidit::$workflow;
            foreach (['APIKey', 'WebhookSecret'] as $suffix) {
                $data->{$prefix . $suffix} = (object) ['type' => 'encrypted', 'value' => 'synthetic-ciphertext-' . $prefix . $suffix];
            }
        }
        return $data;
    }
    public static function loadPlugin($name) { return new self(); }
    public function getDataObjectInfo() { return []; }
    public function getDataObjectHelper() { return []; }
    public static function getDependencyWarningHTML($name) { return ''; }
}
class AgeVerificationDidit
{
    const RESTART_COOLDOWN = 60;
    const MAX_ATTEMPTS = 3;
    public static $workflow = '11111111-2222-4333-8444-555555555555';
    public static function getConfig($sandbox = true) { return ['sandbox' => $sandbox, 'workflow' => self::$workflow, 'webhookURL' => '', 'rememberDays' => 30]; }
}
function __($text) { return $text; }
function header($value) {}
function xss_esc($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function getToken($timeout = 0) { return 'synthetic-token'; }
function getTourHelpButton($path, $classes) { return ''; }
function isAdvancedConfigurationsDisabled() { return DiditSetupRenderingTest::$locked; }
function getDangerousConfigKeys($name) { return ['ageVerificationDiditLiveWebhookURL']; }

// Execute the actual shared renderer, with configuration/transport dependencies replaced by fixtures.
$renderer = preg_replace('/^[ \t]*require(?:_once)?\s+[^;]+;/m', '', file_get_contents(dirname(__DIR__, 2) . '/admin/functions.php'));
eval('namespace ' . __NAMESPACE__ . '; use InvalidArgumentException; use RuntimeException; ?>' . $renderer);

class DiditSetupRenderingTest extends TestCase
{
    public static $locked = false;
    private function render($workflow = '11111111-2222-4333-8444-555555555555', $locked = false)
    {
        self::$locked = $locked;
        AgeVerificationDidit::$workflow = $workflow;
        $global = ['systemRootPath' => dirname(__DIR__, 2) . '/', 'webSiteRootURL' => 'https://local.example/'];
        $source = preg_replace('/^[ \t]*require(?:_once)?\s+[^;]+;/m', '', file_get_contents(dirname(__DIR__, 2) . '/plugin/CustomizeAdvanced/diditConfiguration.php'));
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
            $html = ob_get_contents();
        } finally { ob_end_clean(); }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($dom);
    }
    public function testOneSettingsFormKeepsEverySavedFieldIncludingInactiveCredentials(): void
    {
        $xpath = $this->render();
        $this->assertSame(1, $xpath->query('//form[@class="adminOptionsForm"]')->length);
        $fields = explode('|', $xpath->query('//input[@name="pluginsList"]')->item(0)->getAttribute('value'));
        $this->assertCount(12, $fields);
        foreach ($fields as $field) {
            $this->assertSame(1, $xpath->query('//form[@class="adminOptionsForm"]//*[@name="' . $field . '" and not(@disabled)]')->length, $field);
        }
        $this->assertSame(4, $xpath->query('//input[@data-didit-secret="1" and @type="password"]')->length);
        $this->assertSame(0, $xpath->query('//input[@type="encrypted" or @name="ageVerificationRememberDays"]')->length);
        $this->assertSame(6, $xpath->query('//*[contains(concat(" ", @class, " "), " didit-environment-fields ") and @data-environment]')->length);
        $this->assertSame(0, $xpath->query('//details[@id="didit-advanced" or @id="didit-account-admin" or @id="didit-setup-help"]/@open')->length);
        $notes = $xpath->query('//p[contains(concat(" ", @class, " "), " integration-policy-note ")]');
        $this->assertStringContainsString('waits 60 seconds between checks and can start at most 3 checks in 24 hours', $notes->item($notes->length - 1)->textContent);
        $this->assertStringContainsString('underage result waits 30 days', $notes->item($notes->length - 1)->textContent);
    }
    public function testFirstSetupShowsTheRequiredWorkflowAndLockedUrlsAreNotEditable(): void
    {
        $xpath = $this->render('', true);
        $this->assertSame(1, $xpath->query('//details[@id="didit-advanced"]/@open')->length);
        $this->assertSame(0, $xpath->query('//input[@name="ageVerificationDiditLiveWebhookURL"]')->length);
        $this->assertStringNotContainsString('ageVerificationDiditLiveWebhookURL', $xpath->query('//input[@name="pluginsList"]')->item(0)->getAttribute('value'));
    }
}
