<?php

namespace Tests\Unit\RetiredPluginSettings;

require_once dirname(__DIR__) . '/fixtures/social-login-user.php';

use PHPUnit\Framework\TestCase;
use function Tests\Security\SocialLoginFixtures\extractProductionMethods;

class StoredSettings
{
    public $saved;

    public function getDataObject()
    {
        return (object) $this->saved;
    }
}

class RetiredPluginSettingsTest extends TestCase
{
    public function retiredSettings(): array
    {
        return [
            ['Live', 'server', ['server_type', 'requestStatsTimout', 'cacheStatsTimout', 'requestStatsInterval',
                'webRTC_isDisabled', 'webRTC_server', 'webRTC_SelfHostedURL', 'webRTC_CertPath', 'webRTC_KeyPath',
                'webRTC_ChainCertPath', 'webRTC_PushRTMP', 'experimentalWebcam']],
            ['CustomizeAdvanced', 'defaultVideoStatus', ['EnableMinifyJS', 'usePreloadLowResolutionImages',
                'useFFMPEGToGenerateThumbs', 'makeVideosInactiveAfterEncode', 'makeVideosUnlistedAfterEncode', 'embedBackgroundColor']],
            ['YPTWallet', 'currency', ['RedirectURL', 'CancelURL', 'enablePlugin_YPTWalletBlockonomics']],
            ['YPTSocket', 'host', ['socketIO', 'uri', 'forceNonSecure', 'debugSocket', 'debugAllUsersSocket', 'allow_self_signed']],
        ];
    }

    /** @dataProvider retiredSettings */
    public function testSavedOptionsDoNotReappearInThePluginManager($name, $current, $retired)
    {
        $file = "plugin/$name/$name.php";
        $class = __NAMESPACE__ . '\\' . $name;
        if (!class_exists($class, false)) {
            $methods = extractProductionMethods($file, ['getDataObject']);
            eval('namespace ' . __NAMESPACE__ . '; class ' . $name . ' extends StoredSettings {' . $methods . '}');
        }
        $plugin = new $class();
        $expected = [$current => 'current', 'unrelatedExtension' => false];
        $plugin->saved = $expected + array_fill_keys($retired, (object) ['value' => 0]);
        self::assertSame($expected, (array) $plugin->getDataObject());
        $defaults = extractProductionMethods($file, ['getEmptyDataObject']);
        foreach ($retired as $key) {
            self::assertStringNotContainsString("addDataObjectHelper('$key'", $defaults);
            self::assertDoesNotMatchRegularExpression('/\$obj->' . $key . '\s*=/', $defaults);
        }
    }

    public function testRetiredGatewayAndWalletButtonAreGone()
    {
        $root = dirname(__DIR__, 2) . '/plugin/';
        self::assertFileDoesNotExist($root . 'BlockonomicsYPT/BlockonomicsYPT.php');
        self::assertFileDoesNotExist($root . 'YPTWallet/plugins/YPTWalletBlockonomics/confirmButton.php');
        self::assertFileExists($root . 'YPTWallet/plugins/YPTWalletBTC/confirmButton.php');
    }
}
