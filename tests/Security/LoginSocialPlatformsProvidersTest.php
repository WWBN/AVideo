<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

class LoginSocialPlatformsProvidersTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testOutcomeExchangeIsOptionalAndDoesNotSendLoginCredentials()
    {
        global $global;
        $global['webSiteRootURL'] = 'https://example.test/';
        require __DIR__ . '/fixtures/LoginSocialPlatformsProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        $receipt = str_repeat('b', 64);
        $account = str_repeat('a', 64);
        \ObjectYPT::$response = '{"token":"legacy"}';
        $this->assertSame(['token' => 'legacy'], \LoginAVideoBroker::exchangeCode('example'));
        $this->assertStringContainsString('outcomes=1', \ObjectYPT::$options['content']);
        \ObjectYPT::$response = json_encode(['token' => 'current', 'receipt' => $receipt]);
        $this->assertSame($receipt, \LoginAVideoBroker::exchangeCode('example')['receipt']);
        \LoginAVideoBroker::reportOutcome($receipt, 'new', $account);
        $this->assertSame('https://auth.ypt.me/outcome', \ObjectYPT::$url);
        parse_str(\ObjectYPT::$options['content'], $fields);
        $this->assertSame(['receipt' => $receipt, 'site' => 'https://example.test/', 'outcome' => 'new', 'account' => $account], $fields);
        $this->assertSame(0, \ObjectYPT::$options['follow_location']);
        \LoginAVideoBroker::reportOutcome($receipt, 'new', 'raw-local-id');
        $global['loginAVideoReportOutcomes'] = false;
        \LoginAVideoBroker::reportOutcome($receipt, 'new', $account);
        $this->assertSame(3, \ObjectYPT::$requests);
        $this->assertSame(['token' => 'current'], \LoginAVideoBroker::exchangeCode('example'));
        $this->assertStringNotContainsString('outcomes', \ObjectYPT::$options['content']);
    }

    /** @dataProvider browserResponses */
    public function testLoginResponse($scenario, $expected)
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/fixtures/LoginSocialPlatformsResponse.php');
        exec($command . ' ' . escapeshellarg($scenario), $output, $status);
        $this->assertSame(0, $status);
        $this->assertSame($expected, implode('', $output));
    }

    public static function browserResponses()
    {
        $unavailable = 'The login service is temporarily unavailable, please try again later';
        $sent = 'Please check your email for 2FA confirmation ';
        $failed = '2FA is required but the confirmation email could not be sent, please contact the site administrator';
        return [
            'cold timeout' => ['timeout', $unavailable],
            'invalid response' => ['malformed', $unavailable],
            'empty catalog' => ['empty', 'This login is disabled'],
            'social verification required' => ['social-required', 'Please verify your email address'],
            'social verification optional' => ['social-optional', 'signed in'],
            'social mobile account without email' => ['social-empty', 'signed in'],
            'callback email sent' => ['callback-sent', 'logged-off ' . trim($sent)],
            'callback email failed' => ['callback-failed', 'logged-off ' . $failed],
            'AJAX email sent' => ['ajax-sent', 'logged-off ' . json_encode(['error' => $sent . '<br>(masked)'])],
            'AJAX email failed' => ['ajax-failed', 'logged-off ' . json_encode(['error' => $failed])],
        ];
    }

    public function testRenamedPluginLoadsRestoredRowsAndUsesOneDirectory()
    {
        require_once dirname(__DIR__) . '/fixtures/social-login-user.php';
        $methods = \Tests\Security\SocialLoginFixtures\extractProductionMethods(
            'objects/plugin.php', ['canonicalPluginRow', 'getPluginByName', 'getPluginByUUID', 'getOrCreatePluginByName', 'getAllEnabled']
        );
        eval('namespace Tests\\Security\\SocialPlatformsFixture; class Plugin {
            private const SOCIAL_LOGIN_UUID = "f55a724a-cc5c-4c47-aaf3-d29f44695aee";
            public static $row;
            public static function getTableName() { return "plugins"; }
        ' . $methods . '}
        class sqlDAL {
            public static function readSql($sql, $formats, $values, $refresh) { return $values[0]; }
            public static function fetchAssoc($uuid) { return Plugin::$row["uuid"] === $uuid ? Plugin::$row : false; }
            public static function close($res) {}
        }
        class AVideoPlugin {
            public static function isPluginOnByDefault($uuid) { return false; }
        }
        class ObjectYPT {
            public static function getCache(...$args) { return [(object) Plugin::$row]; }
        }
        function isCommandLineInterface() { return false; }');
        $model = \Tests\Security\SocialPlatformsFixture\Plugin::class;
        $root = dirname(__DIR__, 2) . '/plugin/';
        global $getAllEnabledRows, $getPluginByUUID, $pluginJustInstalled;
        $previous = [$getAllEnabledRows, $getPluginByUUID, $pluginJustInstalled];
        try {
            foreach (['PreviousName', 'LoginSocialPlatforms'] as $storedName) {
                $getPluginByUUID = [];
                $model::$row = [
                    'uuid' => 'f55a724a-cc5c-4c47-aaf3-d29f44695aee',
                    'name' => $storedName, 'dirName' => $storedName, 'status' => 'inactive', 'pluginversion' => '1.1',
                    'object_data' => '{"enableFacebook":false}',
                ];
                $expected = $model::$row;
                $expected['name'] = $expected['dirName'] = 'LoginSocialPlatforms';
                $this->assertSame($expected, $model::getOrCreatePluginByName('LoginSocialPlatforms', 'active'));
                $expected['status'] = $model::$row['status'] = 'active';
                $getAllEnabledRows = [];
                $this->assertSame([$expected], $model::getAllEnabled());
            }
            $model::$row = ['uuid' => 'other', 'name' => 'Other', 'dirName' => 'Other'];
            $getAllEnabledRows = [];
            $this->assertSame([$model::$row], $model::getAllEnabled());
        } finally {
            [$getAllEnabledRows, $getPluginByUUID, $pluginJustInstalled] = $previous;
        }
        require_once $root . 'LoginSocialPlatforms/Objects/LoginSocialPlatformsProtocol.php';
        $this->assertSame('plugin/LoginSocialPlatforms/callback.php', \LoginAVideoProtocol::callbackPath());
        foreach (['start.php', 'callback.php', 'view/loginButtons.php'] as $path) {
            $this->assertFileExists($root . 'LoginSocialPlatforms/' . $path);
        }
    }

    public function testDirectReviewUsesConfiguredSiteAndRespectsBothPluginControls()
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/fixtures/LoginSocialPlatformsReview.php');
        exec($command, $output, $status);
        $this->assertSame(0, $status);
        $this->assertSame([
            ['facebook'],
            'https://auth.ypt.me/review-providers.json?site=https%3A%2F%2Freview.example%2F',
            ['google'],
            [], // Disabled in the plugin settings.
            [], // Standalone Facebook login enabled.
            ['facebook'], // The first read failed, then the broker confirmed availability.
            [], // Broker has no review providers.
            null, // Both requests failed.
            8,
            ['google'],
            ['linkedin', 'twitter'],
            ['linkedin'], // X disabled by the administrator.
            ['linkedin'], // LoginTwitter already supplies the button.
        ], json_decode(implode('', $output), true));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testColdCacheNeverAdvertisesUnconfirmedProvidersAndRetries()
    {
        require __DIR__ . '/fixtures/LoginSocialPlatformsProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        foreach ([false, '<html>Unavailable</html>', '{"providers":[{}]}'] as $response) {
            \ObjectYPT::$response = $response;
            $this->assertSame([], \LoginAVideoBroker::getProviders());
            $this->assertNull(\ObjectYPT::$entry);
        }
        \ObjectYPT::$response = '{"providers":[{"id":"google","label":"Google"}]}';
        $this->assertSame(['google'], array_keys(\LoginAVideoBroker::getProviders()));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testDecodedCachePreservesTheActiveProvidersWithoutAnotherRequest()
    {
        require __DIR__ . '/fixtures/LoginSocialPlatformsProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        \ObjectYPT::$entry = json_decode('{"providers":[{"id":"twitch","label":"Twitch"},{"id":"discord","label":"Discord"}]}');
        \ObjectYPT::$response = false;
        $this->assertSame(['twitch', 'discord'], array_keys(\LoginAVideoBroker::getProviders()));
        $this->assertSame(0, \ObjectYPT::$requests);
    }

    public function testExistingSitesKeepAutomaticDiscovery()
    {
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        $selected = \LoginAVideoBroker::selectedProviders(new \stdClass());
        $this->assertNull($selected);
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('google', $selected));
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('new-provider', $selected));
    }

    public function testCustomSelectionCanAllowExactlyOneProviderOrNone()
    {
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        $fields = [
            'google' => 'enableGoogle', 'facebook' => 'enableFacebook', 'apple' => 'enableApple',
            'linkedin' => 'enableLinkedIn', 'microsoft' => 'enableMicrosoft', 'twitch' => 'enableTwitch',
            'discord' => 'enableDiscord', 'github' => 'enableGitHub', 'twitter' => 'enableTwitter',
            'steam' => 'enableSteam',
        ];
        $settings = (object) array_fill_keys(array_values($fields), false);
        $this->assertSame([], \LoginAVideoBroker::selectedProviders($settings));
        foreach ($fields as $id => $field) {
            $settings->$field = true;
            $selected = \LoginAVideoBroker::selectedProviders($settings);
            $this->assertSame([$id], array_keys($selected));
            $this->assertTrue(\LoginAVideoBroker::allowsProvider($id, $selected));
            $this->assertFalse(\LoginAVideoBroker::allowsProvider('new-provider', $selected));
            // The admin switches it off before the visitor returns from the provider.
            $settings->$field = false;
            $this->assertFalse(\LoginAVideoBroker::allowsProvider($id, \LoginAVideoBroker::selectedProviders($settings)));
        }
    }

    public function testPartialSettingsRespectExplicitFalseAndDefaultMissingSettingsToOn()
    {
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        $selected = \LoginAVideoBroker::selectedProviders((object) ['enableGoogle' => false, 'enableApple' => 0]);
        $this->assertFalse(\LoginAVideoBroker::allowsProvider('google', $selected));
        $this->assertFalse(\LoginAVideoBroker::allowsProvider('apple', $selected));
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('github', $selected));
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('discord', $selected));
        $this->assertFalse(\LoginAVideoBroker::allowsProvider('twitter', $selected));
    }

    public function testUpgradingPreservesExistingSelectionsBeforeDefaultsAreMerged()
    {
        require_once dirname(__DIR__) . '/fixtures/social-login-user.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        $methods = \Tests\Security\SocialLoginFixtures\extractProductionMethods(
            'plugin/LoginSocialPlatforms/LoginSocialPlatforms.php', ['getEmptyDataObject', 'getUUID']
        );
        eval('namespace Tests\\Security\\ProviderDefaults; use \\LoginAVideoBroker; use \\stdClass;
            class Settings {
                public static $stored;
                public $labels = [];
                public static function getObjectDataFromDatabase($uuid) { return self::$stored; }
                public function addDataObjectHelper($field, $label) { $this->labels[$field] = $label; }
            ' . $methods . '}');
        $plugin = new \Tests\Security\ProviderDefaults\Settings();
        $plugin::$stored = [];
        $this->assertNull(\LoginAVideoBroker::selectedProviders($plugin->getEmptyDataObject()));
        $this->assertSame('X (Twitter)', $plugin->labels['enableTwitter']);
        $legacy = (array) $plugin->getEmptyDataObject();
        unset($legacy['enableSteam']);
        $plugin::$stored = (object) $legacy;
        $this->assertTrue($plugin->getEmptyDataObject()->enableSteam);
        $plugin::$stored->enableGoogle = false;
        $this->assertFalse($plugin->getEmptyDataObject()->enableSteam);
        $this->assertTrue($plugin->getEmptyDataObject()->enableTwitter);
        unset($legacy['enableTwitter']);
        $plugin::$stored = (object) $legacy;
        $this->assertTrue($plugin->getEmptyDataObject()->enableTwitter);
        $legacy = array_fill_keys(array_keys($legacy), false);
        foreach ([[], ['linkedin'], ['linkedin', 'twitter'], ['twitter'], ['steam'], ['twitter', 'steam']] as $expected) {
            $settings = $legacy;
            foreach ($expected as $id) {
                $settings['enable' . \LoginAVideoBroker::PROVIDER_LABELS[$id]] = true;
            }
            $plugin::$stored = (object) $settings;
            $merged = (object) array_merge((array) $plugin->getEmptyDataObject(), $settings);
            $this->assertSame($expected, array_keys(\LoginAVideoBroker::selectedProviders($merged)));
        }
    }

    public function testSavedSwitchOfARemovedProviderIsDropped()
    {
        require_once dirname(__DIR__) . '/fixtures/social-login-user.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';
        $methods = \Tests\Security\SocialLoginFixtures\extractProductionMethods(
            'plugin/LoginSocialPlatforms/LoginSocialPlatforms.php', ['getDataObject', 'getEmptyDataObject', 'getUUID']
        );
        eval('namespace Tests\\Security\\RemovedProvider; use \\LoginAVideoBroker; use \\stdClass;
            class Base {
                public static $stored;
                public static function getObjectDataFromDatabase($uuid) { return self::$stored; }
                public function addDataObjectHelper($field, $label) {}
                public function getDataObject() {
                    return (object) array_merge((array) $this->getEmptyDataObject(), (array) self::$stored);
                }
            }
            class Settings extends Base { ' . $methods . '}');
        \Tests\Security\RemovedProvider\Base::$stored = (object) ['enableRemoved' => true, 'enableGoogle' => false];
        $settings = (new \Tests\Security\RemovedProvider\Settings())->getDataObject();
        $this->assertObjectNotHasProperty('enableRemoved', $settings);
        $this->assertFalse($settings->enableGoogle);
        $this->assertTrue($settings->enableApple);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEmptyListSurvivesTimeoutAndRefreshesWhenAProviderIsEnabled()
    {
        require __DIR__ . '/fixtures/LoginSocialPlatformsProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsBroker.php';

        \ObjectYPT::$response = '{"providers":[]}';
        $this->assertSame([], \LoginAVideoBroker::getProviders());
        \ObjectYPT::$response = false;
        $this->assertSame([], \LoginAVideoBroker::getProviders());
        $this->assertSame(1, \ObjectYPT::$requests);

        \ObjectYPT::$entry['empty_since'] = time() - 61;
        $this->assertSame([], \LoginAVideoBroker::getProviders());
        $this->assertSame(2, \ObjectYPT::$requests);
        \ObjectYPT::$response = '{"providers":[{"id":"github","label":"GitHub"}]}';
        $this->assertSame(['github'], array_keys(\LoginAVideoBroker::getProviders()));
        \ObjectYPT::$response = false;
        $this->assertSame(['github'], array_keys(\LoginAVideoBroker::getProviders()));
        $this->assertSame(3, \ObjectYPT::$requests);
    }
}
