<?php

namespace Tests\Security;

require_once dirname(__DIR__, 2) . '/plugin/LoginSocialPlatforms/Objects/LoginSocialPlatformsProtocol.php';

use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

/**
 * LoginSocialPlatforms (YPT Login broker): the token returned by https://auth.ypt.me/token is the only proof of the identity.
 * It must be refused unless it is signed by a broker key, issued by the broker, for this exact site, still valid and
 * bound to the nonce of this login attempt; the state of an attempt can be used once.
 */
class LoginSocialPlatformsTokenTest extends TestCase
{
    const ISSUER = 'https://auth.ypt.me';
    const SITE = 'https://site.example/';
    const NONCE = 'nonce-value-0123456789';

    private static $key;
    private static $otherKey;
    private static $jwks;
    private $now;

    public static function setUpBeforeClass(): void
    {
        self::$key = self::newKey();
        self::$otherKey = self::newKey();
        self::$jwks = ['keys' => [self::publicJwk(self::$key, 'broker-kid')]];
    }

    protected function setUp(): void
    {
        $this->now = 1800000000;
    }

    private static function newKey()
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        $conf = getenv('OPENSSL_CONF') ?: dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf';
        if (is_file($conf)) {
            $options['config'] = $conf;
        }
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $pem, null, isset($options['config']) ? ['config' => $options['config']] : null);
        return $pem;
    }

    private static function publicJwk($pem, $kid)
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private($pem));
        $b64 = function ($bin) {
            return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        };
        return ['kty' => 'RSA', 'kid' => $kid, 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e'])];
    }

    private function claims(array $override = [])
    {
        return $override + [
            'iss' => self::ISSUER,
            'aud' => self::SITE,
            'iat' => $this->now,
            'nbf' => $this->now,
            'exp' => $this->now + 60,
            'jti' => 'abc',
            'nonce' => self::NONCE,
            'provider' => 'google',
            'provider_user_id' => '1234',
            'sub' => 'google|1234',
            'email' => 'person@example.com',
            'email_verified' => true,
            'name' => 'Person',
            'given_name' => 'Per',
            'family_name' => 'Son',
            'picture' => 'https://images.example/p.jpg',
        ];
    }

    private function token(array $claims, $key = null, $kid = 'broker-kid')
    {
        return JWT::encode($claims, $key ?: self::$key, 'RS256', $kid);
    }

    private function verify($jwt, $nonce = self::NONCE, $audience = self::SITE, $jwks = null)
    {
        return \LoginAVideoProtocol::verifyToken($jwt, $jwks ?: self::$jwks, self::ISSUER, $audience, $nonce, $this->now);
    }

    private function assertRefused($reasonPrefix, callable $call)
    {
        try {
            $call();
        } catch (\LoginAVideoException $e) {
            $this->assertStringStartsWith($reasonPrefix, $e->reason);
            return;
        }
        $this->fail('The token was accepted');
    }

    public function testValidTokenGivesTheIdentity()
    {
        $identity = $this->verify($this->token($this->claims()));
        $this->assertSame('google', $identity['provider']);
        $this->assertSame('1234', $identity['provider_user_id']);
        $this->assertSame('person@example.com', $identity['email']);
        $this->assertTrue($identity['email_verified']);
        $this->assertSame('Per', $identity['given_name']);
    }

    public function testWrongSignatureIsRefused()
    {
        $this->assertRefused('signature', function () {
            $this->verify($this->token($this->claims(), self::$otherKey));
        });
    }

    public function testTokenWithoutKnownKidIsRefused()
    {
        $this->assertRefused('signature', function () {
            $this->verify($this->token($this->claims(), self::$key, 'unknown-kid'));
        });
    }

    public function testTamperedPayloadIsRefused()
    {
        $parts = explode('.', $this->token($this->claims()));
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        $payload['provider_user_id'] = '9999';
        $parts[1] = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $this->assertRefused('signature', function () use ($parts) {
            $this->verify(implode('.', $parts));
        });
    }

    public function testSymmetricAlgorithmIsRefused()
    {
        $jwk = self::$jwks['keys'][0];
        $jwt = JWT::encode($this->claims(), $jwk['n'], 'HS256', 'broker-kid');
        $this->assertRefused('signature', function () use ($jwt) {
            $this->verify($jwt);
        });
    }

    public function testNoTrustedKeysRefusesEverything()
    {
        $this->assertRefused('no_trusted_keys', function () {
            $this->verify($this->token($this->claims()), self::NONCE, self::SITE, ['keys' => [['kty' => 'oct', 'kid' => 'x', 'k' => 'abc']]]);
        });
    }

    public function testWrongIssuerIsRefused()
    {
        $this->assertRefused('iss', function () {
            $this->verify($this->token($this->claims(['iss' => 'https://login.example'])));
        });
        $this->assertRefused('iss', function () {
            $this->verify($this->token($this->claims(['iss' => self::ISSUER . '/'])));
        });
    }

    public function testTokenForAnotherSiteIsRefused()
    {
        $this->assertRefused('aud', function () {
            $this->verify($this->token($this->claims(['aud' => 'https://other.example/'])));
        });
        // Exact match only: another path or a missing trailing slash is another site.
        $this->assertRefused('aud', function () {
            $this->verify($this->token($this->claims(['aud' => 'https://site.example'])));
        });
        $this->assertRefused('aud', function () {
            $this->verify($this->token($this->claims(['aud' => [self::SITE]])));
        });
    }

    /**
     * The broker issues aud = its normalized form of webSiteRootURL (lowercase scheme and host, no default port), so a
     * site configured as https://Site.Example:443/ must also accept https://site.example/.
     */
    public function testAudienceMatchesTheBrokerNormalizedFormOfThisSiteOnly()
    {
        foreach (['https://Site.Example/', 'HTTPS://site.example:443/', 'https://site.example:443/'] as $configured) {
            $this->assertSame('google', $this->verify($this->token($this->claims()), self::NONCE, $configured)['provider']);
        }
        $this->assertSame('google', $this->verify($this->token($this->claims(['aud' => 'http://site.example:8080/AVideo/'])), self::NONCE, 'http://Site.Example:8080/AVideo/')['provider']);
        foreach ([
            'https://other.example/' => 'https://Site.Example/',
            'http://site.example/' => 'https://Site.Example/',
            'https://site.example:8443/' => 'https://Site.Example/',
            'https://site.example/avideo/' => 'https://site.example/AVideo/',
            'https://site.example/AVideo/' => 'https://site.example/',
            'https://site.example' => 'https://Site.Example/',
        ] as $aud => $configured) {
            $this->assertRefused('aud', function () use ($aud, $configured) {
                $this->verify($this->token($this->claims(['aud' => $aud])), self::NONCE, $configured);
            });
        }
    }

    public function testBrokerCompletesSubfolderRootsWithoutChangingThePathOrPort()
    {
        foreach ([
            'https://Site.Example:443/AVideo' => 'https://site.example/AVideo/',
            ' http://Site.Example:80/AVideo/ ' => 'http://site.example/AVideo/',
            'https://[2001:DB8::A]:8443/Video' => 'https://[2001:db8::a]:8443/Video/',
            'http://[2001:DB8::A]:80/' => 'http://[2001:db8::a]/',
            'https://Site.Example' => self::SITE,
        ] as $root => $aud) {
            $this->assertSame($aud, \LoginAVideoProtocol::brokerSiteForm($root));
            foreach ([$root, $aud] as $accepted) {
                $this->assertSame('google', $this->verify($this->token($this->claims(['aud' => $accepted])), self::NONCE, $root)['provider']);
            }
        }
        foreach (['https://[2001:db8::b]:8443/Video/', 'https://[2001:db8::a]/Video/', 'https://[2001:db8::a]:8443/video/'] as $other) {
            $this->assertRefused('aud', function () use ($other) {
                $this->verify($this->token($this->claims(['aud' => $other])), self::NONCE, 'https://[2001:DB8::A]:8443/Video');
            });
        }
    }

    public function testInvalidRootsDoNotProvideAnAlternateAudience()
    {
        foreach ([
            'ftp://site.example/', 'https://site.example:0/', 'https://bad_host/', 'https://[invalid]/',
            'https://site.example/a/../b/', 'https://site.example/a//b/', 'https://site.example/a b/',
            'https://site.example/' . str_repeat('a', 234),
        ] as $root) {
            $this->assertNull(\LoginAVideoProtocol::brokerSiteForm($root), $root);
        }
        foreach (['https://site.example/?lang=en', 'https://site.example/#top', 'https://name@site.example/', 'not a root'] as $root) {
            $this->assertRefused('aud', function () use ($root) {
                $this->verify($this->token($this->claims()), self::NONCE, $root);
            });
        }
        $this->assertRefused('aud', function () {
            $this->verify($this->token($this->claims(['aud' => ''])), self::NONCE, 'not a root');
        });
    }

    public function testExpiredTokenIsRefused()
    {
        $jwt = $this->token($this->claims(['iat' => $this->now - 200, 'nbf' => $this->now - 200, 'exp' => $this->now - 61]));
        $this->assertRefused('expired', function () use ($jwt) {
            $this->verify($jwt);
        });
    }

    public function testLeewayIsAtMostSixtySeconds()
    {
        $this->verify($this->token($this->claims(['iat' => $this->now - 120, 'nbf' => $this->now - 120, 'exp' => $this->now - 59])));
        $this->verify($this->token($this->claims(['iat' => $this->now + 59, 'nbf' => $this->now + 59, 'exp' => $this->now + 119])));
        $this->assertRefused('not_yet_valid', function () {
            $this->verify($this->token($this->claims(['iat' => $this->now + 61, 'nbf' => $this->now + 61, 'exp' => $this->now + 121])));
        });
    }

    public function testLongLivedTokenIsRefused()
    {
        $this->assertRefused('lifetime', function () {
            $this->verify($this->token($this->claims(['exp' => $this->now + 86400])));
        });
    }

    public function testMissingTimeClaimsAreRefused()
    {
        $claims = $this->claims();
        unset($claims['exp']);
        $this->assertRefused('exp_missing', function () use ($claims) {
            $this->verify($this->token($claims));
        });
    }

    public function testDifferentNonceIsRefused()
    {
        $this->assertRefused('nonce', function () {
            $this->verify($this->token($this->claims()), 'another-nonce-0123456789');
        });
        $this->assertRefused('nonce', function () {
            $this->verify($this->token($this->claims()), '');
        });
        $claims = $this->claims();
        unset($claims['nonce']);
        $this->assertRefused('nonce', function () use ($claims) {
            $this->verify($this->token($claims));
        });
    }

    public function testInconsistentSubjectIsRefused()
    {
        $this->assertRefused('sub', function () {
            $this->verify($this->token($this->claims(['sub' => 'google|other'])));
        });
        $this->assertRefused('identity', function () {
            $this->verify($this->token($this->claims(['provider_user_id' => ''])));
        });
    }

    public function testEmailIsVerifiedOnlyWhenTheClaimIsExactlyTrue()
    {
        foreach (['true', 1, '1', 'person@example.com', null] as $value) {
            $identity = $this->verify($this->token($this->claims(['email_verified' => $value])));
            $this->assertFalse($identity['email_verified'], var_export($value, true));
        }
        $identity = $this->verify($this->token($this->claims(['email' => 'not an email'])));
        $this->assertSame('', $identity['email']);
        $this->assertFalse($identity['email_verified']);
    }

    public function testOnlyHttpsPicturesAreKept()
    {
        $this->assertSame('', $this->verify($this->token($this->claims(['picture' => 'http://images.example/p.jpg'])))['picture']);
        $this->assertSame('', $this->verify($this->token($this->claims(['picture' => 'javascript:alert(1)'])))['picture']);
    }

    public function testLibraryLeewayIsRestored()
    {
        JWT::$leeway = 7;
        $this->verify($this->token($this->claims()));
        $this->assertSame(7, JWT::$leeway);
        $this->assertNull(JWT::$timestamp);
        JWT::$leeway = 0;
    }

    public function testStateIsSingleUseAndExpires()
    {
        $session = [];
        $tokens = \LoginAVideoProtocol::newPending($session, 'google', 'https://site.example/video/1', $this->now);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $tokens['state']);
        $this->assertNotSame($tokens['state'], $tokens['nonce']);

        $entry = \LoginAVideoProtocol::takePending($session, $tokens['state'], $this->now + 10);
        $this->assertSame($tokens['nonce'], $entry['nonce']);
        $this->assertSame('https://site.example/video/1', $entry['redirectUri']);
        $this->assertNull(\LoginAVideoProtocol::takePending($session, $tokens['state'], $this->now + 11), 'reused state');

        $tokens = \LoginAVideoProtocol::newPending($session, 'google', '', $this->now);
        $this->assertNull(\LoginAVideoProtocol::takePending($session, $tokens['state'], $this->now + \LoginAVideoProtocol::PENDING_TTL + 1), 'expired state');
        $this->assertNull(\LoginAVideoProtocol::takePending($session, $tokens['state'], $this->now), 'an expired state is gone');
    }

    public function testMissingOrUnknownStateIsRefused()
    {
        $session = [];
        \LoginAVideoProtocol::newPending($session, 'google', '', $this->now);
        $this->assertNull(\LoginAVideoProtocol::takePending($session, '', $this->now));
        $this->assertNull(\LoginAVideoProtocol::takePending($session, null, $this->now));
        $this->assertNull(\LoginAVideoProtocol::takePending($session, ['x'], $this->now));
        $this->assertNull(\LoginAVideoProtocol::takePending($session, str_repeat('a', 43), $this->now));
        $empty = null;
        $this->assertNull(\LoginAVideoProtocol::takePending($empty, str_repeat('a', 43), $this->now));
    }

    public function testOnlyTheNewestAttemptsAreKept()
    {
        $session = [];
        $first = \LoginAVideoProtocol::newPending($session, 'google', '', $this->now);
        for ($i = 0; $i < \LoginAVideoProtocol::MAX_PENDING; $i++) {
            $last = \LoginAVideoProtocol::newPending($session, 'google', '', $this->now);
        }
        $this->assertCount(\LoginAVideoProtocol::MAX_PENDING, $session['pending']);
        $this->assertNull(\LoginAVideoProtocol::takePending($session, $first['state'], $this->now));
        $this->assertNotNull(\LoginAVideoProtocol::takePending($session, $last['state'], $this->now));
    }

    public function testStartUrlCarriesOnlySiteStateAndNonce()
    {
        $url = \LoginAVideoProtocol::startURL('https://auth.ypt.me/', 'google', self::SITE, 'state-value-0123456789', 'nonce-value-0123456789');
        $this->assertStringStartsWith('https://auth.ypt.me/start?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(['provider' => 'google', 'site' => self::SITE, 'state' => 'state-value-0123456789', 'nonce' => 'nonce-value-0123456789'], $query);
    }

    public function testEmptyProviderListDisablesAllButtonsOnlyForAnExplicitEmptyArray()
    {
        $this->assertTrue(\LoginAVideoProtocol::hasEmptyProviderList('{"providers":[]}'));
        foreach (['', 'not json', '{}', '{"providers":null}', '{"providers":{}}', '{"providers":[{"id":"github","label":"GitHub"}]}'] as $response) {
            $this->assertFalse(\LoginAVideoProtocol::hasEmptyProviderList($response));
        }
    }

    public function testProviderListIsValidated()
    {
        $providers = \LoginAVideoProtocol::normalizeProviders(json_encode(['providers' => [
            ['id' => 'google', 'label' => 'Google', 'icon' => 'fab fa-google', 'color' => '#EA4335', 'avideo_plugin' => 'LoginGoogle'],
            ['id' => 'bad id', 'label' => 'X'],
            ['id' => 'x', 'label' => '<b>X</b>', 'icon' => 'fab fa-x" onclick="y', 'color' => 'red;background:url(x)', 'avideo_plugin' => '../x'],
            ['id' => 'nolabel'],
        ]]));
        $this->assertSame(['google', 'x'], array_keys($providers));
        $this->assertSame('#ea4335', $providers['google']['color']);
        $this->assertSame('X', $providers['x']['label']);
        $this->assertSame('fas fa-sign-in-alt', $providers['x']['icon']);
        $this->assertSame('#555555', $providers['x']['color']);
        $this->assertSame('', $providers['x']['avideo_plugin']);
        $this->assertSame([], \LoginAVideoProtocol::normalizeProviders('not json'));
    }

    public function testJwksMergeKeepsOnlyRsaSigningKeys()
    {
        $jwks = \LoginAVideoProtocol::mergeJwks(
            json_encode(self::$jwks),
            ['keys' => [['kty' => 'oct', 'kid' => 'h', 'k' => 'x'], ['kty' => 'RSA', 'kid' => 'enc', 'use' => 'enc', 'n' => 'a', 'e' => 'b'], ['kty' => 'RSA', 'n' => 'a', 'e' => 'b']]],
            'garbage'
        );
        $this->assertSame(['broker-kid'], array_column($jwks['keys'], 'kid'));
        $this->assertTrue(\LoginAVideoProtocol::jwksHasKid($jwks, 'broker-kid'));
        $this->assertSame('broker-kid', \LoginAVideoProtocol::tokenKid($this->token($this->claims())));
    }
}
