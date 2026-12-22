<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

class LoginAVideoProvidersTest extends TestCase
{
    public function testDirectReviewUsesConfiguredSiteAndRespectsBothPluginControls()
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/fixtures/loginAVideoReview.php');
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
        ], json_decode(implode('', $output), true));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testColdCacheNeverAdvertisesUnconfirmedProvidersAndRetries()
    {
        require __DIR__ . '/fixtures/loginAVideoProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginAVideo/Objects/LoginAVideoBroker.php';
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
        require __DIR__ . '/fixtures/loginAVideoProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginAVideo/Objects/LoginAVideoBroker.php';
        \ObjectYPT::$entry = json_decode('{"providers":[{"id":"twitch","label":"Twitch"},{"id":"discord","label":"Discord"}]}');
        \ObjectYPT::$response = false;
        $this->assertSame(['twitch', 'discord'], array_keys(\LoginAVideoBroker::getProviders()));
        $this->assertSame(0, \ObjectYPT::$requests);
    }

    public function testExistingSitesKeepAutomaticDiscovery()
    {
        require_once dirname(__DIR__, 2) . '/plugin/LoginAVideo/Objects/LoginAVideoBroker.php';
        $selected = \LoginAVideoBroker::selectedProviders(new \stdClass());
        $this->assertNull($selected);
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('google', $selected));
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('new-provider', $selected));
    }

    public function testCustomSelectionCanAllowExactlyOneProviderOrNone()
    {
        require_once dirname(__DIR__, 2) . '/plugin/LoginAVideo/Objects/LoginAVideoBroker.php';
        $fields = [
            'google' => 'enableGoogle', 'facebook' => 'enableFacebook', 'apple' => 'enableApple',
            'linkedin' => 'enableLinkedIn', 'microsoft' => 'enableMicrosoft', 'twitch' => 'enableTwitch',
            'discord' => 'enableDiscord', 'github' => 'enableGitHub',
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
        require_once dirname(__DIR__, 2) . '/plugin/LoginAVideo/Objects/LoginAVideoBroker.php';
        $selected = \LoginAVideoBroker::selectedProviders((object) ['enableGoogle' => false, 'enableApple' => 0]);
        $this->assertFalse(\LoginAVideoBroker::allowsProvider('google', $selected));
        $this->assertFalse(\LoginAVideoBroker::allowsProvider('apple', $selected));
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('github', $selected));
        $this->assertTrue(\LoginAVideoBroker::allowsProvider('discord', $selected));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEmptyListSurvivesTimeoutAndRefreshesWhenAProviderIsEnabled()
    {
        require __DIR__ . '/fixtures/loginAVideoProviders.php';
        require_once dirname(__DIR__, 2) . '/plugin/LoginAVideo/Objects/LoginAVideoBroker.php';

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
