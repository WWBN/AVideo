<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

class LoginAVideoProvidersTest extends TestCase
{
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
