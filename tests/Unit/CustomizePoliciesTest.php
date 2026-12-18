<?php

namespace Tests\CustomizePolicies;

use PHPUnit\Framework\TestCase;

class AVideoPlugin
{
    public static $settings;

    public static function getDataObjectIfEnabled($name)
    {
        return $name === 'Customize' ? self::$settings : false;
    }
}

class Page
{
    public function setExtraStyles(array $styles)
    {
    }

    public function setExtraScripts(array $scripts)
    {
    }

    public function print()
    {
    }
}

// The page checks the global class and calls it unqualified, which resolves here inside the eval.
if (!class_exists('Customize', false)) {
    eval('class Customize { public static $default = null; public static function getPolicyPageContent($content) { return (self::$default !== null && trim((string) $content) === \'\') ? self::$default : $content; } }');
}

class Customize extends \Customize
{
}

function __($text)
{
    return $text;
}

class CustomizePoliciesTest extends TestCase
{
    public function testPublishedHtmlKeepsTheDeletionLinkAndCanonicalPage(): void
    {
        $html = '<h2 id="account-and-data-deletion">Account &amp; Data</h2>';
        $output = $this->render((object) ['policyPage' => (object) ['value' => $html]]);
        $this->assertStringContainsString($html, $output);
        $this->assertStringNotContainsString('No policies', $output);
    }

    public function testDisabledLegacyAndEmptySettingsHaveAnEmptyState(): void
    {
        foreach ([false, (object) [], (object) ['policyPage' => (object) ['value' => '  ']],
                  (object) ['policyPage' => (object) ['value' => []]]] as $settings) {
            $this->assertStringContainsString('No policies have been published yet.', $this->render($settings));
        }
    }

    public function testInstalledButDisabledPluginPublishesOnlyTheDefaultTemplate(): void
    {
        // getDataObjectIfEnabled() loads the Customize class even while the plugin is disabled.
        Customize::$default = '<h2>Default template</h2>';
        try {
            $output = $this->render(false);
            $this->assertStringContainsString('Default template', $output);
            $this->assertStringNotContainsString('No policies have been published yet.', $output);
            $output = $this->render((object) ['policyPage' => (object) ['value' => '<p>Saved text</p>']]);
            $this->assertStringContainsString('Saved text', $output);
        } finally {
            Customize::$default = null;
        }
    }

    public function testPageLoadsItsStylesIndexAndContactLink(): void
    {
        $output = $this->render((object) ['policyPage' => (object) ['value' => '<h2>One</h2><p>Text</p>']]);
        $this->assertStringContainsString('class="policiesToc"', $output);
        $this->assertStringContainsString('href="https://example.test/site/contact"', $output);
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/policies.php');
        $this->assertStringContainsString("'view/css/policies.css'", $source);
        $this->assertStringContainsString("'view/js/policies.js'", $source);
        $this->assertFileExists(dirname(__DIR__, 2) . '/view/css/policies.css');
        $this->assertFileExists(dirname(__DIR__, 2) . '/view/js/policies.js');
    }

    private function render($settings): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/policies.php');
        $previous = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = ['systemRootPath' => '/fixture/', 'webSiteRootURL' => 'https://example.test/site/'];
        AVideoPlugin::$settings = $settings;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
            $this->assertSame('https://example.test/site/policies', $GLOBALS['global']['openGraphPageURL']);
            return ob_get_contents();
        } finally {
            ob_end_clean();
            $GLOBALS['global'] = $previous;
            AVideoPlugin::$settings = null;
        }
    }
}
