<?php

require_once __DIR__ . '/LoginSocialPlatformsException.php';

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

/**
 * Site side of the YPT Login protocol, without AVideo dependencies so it can be tested on its own.
 *
 *  1. start.php: newPending() keeps state + nonce + redirectUri in the AVideo session, startURL() goes to the broker.
 *  2. The broker returns to plugin/LoginSocialPlatforms/callback.php?code=&state= (GET).
 *  3. callback.php: takePending() (single use, 10 min), exchange the code server to server, verifyToken().
 */
class LoginAVideoProtocol
{
    const DEFAULT_BROKER = 'https://auth.ypt.me';
    const PENDING_TTL = 600;
    const MAX_PENDING = 5;
    const LEEWAY = 60;
    const MAX_TOKEN_LIFETIME = 300;

    /**
     * Stores a new login attempt in $session (the plugin's slice of $_SESSION) and returns its state and nonce.
     * Old attempts expire after 10 minutes; only the newest few are kept.
     */
    public static function newPending(&$session, $provider, $redirectUri, $now)
    {
        if (!is_array($session)) {
            $session = [];
        }
        $pending = isset($session['pending']) && is_array($session['pending']) ? $session['pending'] : [];
        foreach ($pending as $state => $entry) {
            if (!is_array($entry) || $now - (int) ($entry['time'] ?? 0) > self::PENDING_TTL) {
                unset($pending[$state]);
            }
        }
        while (count($pending) >= self::MAX_PENDING) {
            array_shift($pending);
        }
        $state = self::randomToken();
        $nonce = self::randomToken();
        $pending[$state] = [
            'nonce' => $nonce,
            'time' => (int) $now,
            'provider' => (string) $provider,
            'redirectUri' => (string) $redirectUri,
        ];
        $session['pending'] = $pending;
        return ['state' => $state, 'nonce' => $nonce];
    }

    /**
     * Removes the attempt named by $state and returns it, or null when it is missing, malformed or older than 10
     * minutes. A state can be used only once.
     */
    public static function takePending(&$session, $state, $now)
    {
        if (!is_string($state) || !self::isToken($state) || !is_array($session) || empty($session['pending']) || !is_array($session['pending'])) {
            return null;
        }
        if (!array_key_exists($state, $session['pending'])) {
            return null;
        }
        $entry = $session['pending'][$state];
        unset($session['pending'][$state]);
        if (!is_array($entry) || empty($entry['nonce']) || $now - (int) ($entry['time'] ?? 0) > self::PENDING_TTL || (int) ($entry['time'] ?? 0) > $now + self::LEEWAY) {
            return null;
        }
        return $entry;
    }

    public static function startURL($brokerURL, $provider, $site, $state, $nonce)
    {
        return rtrim($brokerURL, '/') . '/start?' . http_build_query([
            'provider' => $provider,
            'site' => $site,
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function callbackPath()
    {
        return 'plugin/LoginSocialPlatforms/callback.php';
    }

    /**
     * Verifies the broker token, in this order: signature (kid in the JWKS, RS256 only), iss, aud (exact site
     * root), exp/iat/nbf with at most 60 s leeway, nonce. Returns the claims as an array; any failure throws
     * LoginAVideoException with the reason for the security log.
     *
     * @param string $jwt
     * @param array $jwks  ['keys' => [...]] trusted keys (JWKS from the broker merged with the embedded copy)
     * @param string $issuer   broker URL without trailing slash
     * @param string $audience $global['webSiteRootURL']
     * @param string $nonce    nonce kept in the session for this state
     * @param int $now
     */
    public static function verifyToken($jwt, $jwks, $issuer, $audience, $nonce, $now)
    {
        if (!is_string($jwt) || $jwt === '' || strlen($jwt) > 16384 || substr_count($jwt, '.') !== 2) {
            throw new LoginAVideoException('token_malformed');
        }
        $keys = self::keySet($jwks);
        if (empty($keys)) {
            throw new LoginAVideoException('no_trusted_keys');
        }
        // Time claims are checked below with our own leeway, after iss and aud, so the library must not reject
        // them first; it still checks the signature against the key named by the token's kid.
        $savedLeeway = JWT::$leeway;
        $savedTimestamp = JWT::$timestamp;
        JWT::$leeway = 315360000;
        JWT::$timestamp = (int) $now;
        try {
            $payload = JWT::decode($jwt, $keys);
        } catch (Throwable $e) {
            throw new LoginAVideoException('signature: ' . get_class($e));
        } finally {
            JWT::$leeway = $savedLeeway;
            JWT::$timestamp = $savedTimestamp;
        }
        $claims = json_decode(json_encode($payload), true);
        if (!is_array($claims)) {
            throw new LoginAVideoException('payload');
        }
        if (!isset($claims['iss']) || !is_string($claims['iss']) || $claims['iss'] !== rtrim($issuer, '/')) {
            throw new LoginAVideoException('iss');
        }
        if (!isset($claims['aud']) || !is_string($claims['aud'])
            || ($claims['aud'] !== $audience && $claims['aud'] !== self::brokerSiteForm($audience))) {
            throw new LoginAVideoException('aud');
        }
        foreach (['exp', 'iat'] as $name) {
            if (!isset($claims[$name]) || !is_int($claims[$name])) {
                throw new LoginAVideoException($name . '_missing');
            }
        }
        if ($claims['exp'] + self::LEEWAY < $now) {
            throw new LoginAVideoException('expired');
        }
        if ($claims['iat'] > $now + self::LEEWAY || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + self::LEEWAY))) {
            throw new LoginAVideoException('not_yet_valid');
        }
        if ($claims['exp'] - $claims['iat'] > self::MAX_TOKEN_LIFETIME || $claims['exp'] < $claims['iat']) {
            throw new LoginAVideoException('lifetime');
        }
        if (!isset($claims['nonce']) || !is_string($claims['nonce']) || !is_string($nonce) || $nonce === '' || !hash_equals($nonce, $claims['nonce'])) {
            throw new LoginAVideoException('nonce');
        }
        return self::normalizeIdentity($claims);
    }

    /**
     * Normalize only the configured root, never the received aud. Keep in sync with SiteUrl::normalize() in ypt-login.
     * A value the broker would reject cannot supply an alternate audience.
     */
    public static function brokerSiteForm($site)
    {
        $site = is_string($site) ? trim($site) : '';
        if ($site === '' || strlen($site) > 255 || preg_match('/[\x00-\x20\x7f\\\\?#]/', $site)) {
            return null;
        }
        $parts = parse_url($site);
        if (empty($parts['scheme']) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if (!in_array($scheme, ['http', 'https'], true) || ($parts['port'] ?? 1) < 1 || strlen($host) > 253) {
            return null;
        }
        if ($host[0] === '[') {
            if (!filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                return null;
            }
        } elseif (str_ends_with($host, '.') || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }
        $port = isset($parts['port']) && (int) $parts['port'] !== ($scheme === 'https' ? 443 : 80) ? ':' . (int) $parts['port'] : '';
        $path = $parts['path'] ?? '/';
        if (preg_match('#(^|/)\.\.?(/|$)#', $path) || str_contains($path, '//')) {
            return null;
        }
        $normalized = $scheme . '://' . $host . $port . rtrim($path, '/') . '/';
        return strlen($normalized) <= 255 ? $normalized : null;
    }

    /** Validates the identity part of the claims; email_verified is true only when the token says exactly true. */
    public static function normalizeIdentity($claims)
    {
        $provider = isset($claims['provider']) && is_string($claims['provider']) ? $claims['provider'] : '';
        $id = isset($claims['provider_user_id']) && is_string($claims['provider_user_id']) ? trim($claims['provider_user_id']) : '';
        if (!preg_match('/^[a-z0-9_-]{1,32}$/', $provider) || $id === '' || strlen($id) > 255) {
            throw new LoginAVideoException('identity');
        }
        if (isset($claims['sub']) && $claims['sub'] !== $provider . '|' . $id) {
            throw new LoginAVideoException('sub');
        }
        $email = isset($claims['email']) && is_string($claims['email']) ? trim($claims['email']) : '';
        if ($email !== '' && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $email = '';
        }
        $text = function ($name, $max) use ($claims) {
            if (!isset($claims[$name]) || !is_string($claims[$name])) {
                return '';
            }
            $value = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', strip_tags($claims[$name])));
            return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
        };
        $picture = isset($claims['picture']) && is_string($claims['picture']) ? $claims['picture'] : '';
        if ($picture !== '' && (strlen($picture) > 2048 || !filter_var($picture, FILTER_VALIDATE_URL) || strtolower((string) parse_url($picture, PHP_URL_SCHEME)) !== 'https')) {
            $picture = '';
        }
        return [
            'provider' => $provider,
            'provider_user_id' => $id,
            'email' => $email,
            'email_verified' => $email !== '' && isset($claims['email_verified']) && $claims['email_verified'] === true,
            'name' => $text('name', 150),
            'given_name' => $text('given_name', 100),
            'family_name' => $text('family_name', 100),
            'picture' => $picture,
            'jti' => isset($claims['jti']) && is_string($claims['jti']) ? $claims['jti'] : '',
        ];
    }

    /** Merges JWKS documents (embedded copy and the broker's), keeping only RSA signing keys with a kid. */
    public static function mergeJwks(...$documents)
    {
        $byKid = [];
        foreach ($documents as $document) {
            if (is_string($document)) {
                $document = json_decode($document, true);
            }
            if (!is_array($document) || empty($document['keys']) || !is_array($document['keys'])) {
                continue;
            }
            foreach ($document['keys'] as $key) {
                if (!is_array($key) || ($key['kty'] ?? '') !== 'RSA' || empty($key['kid']) || !is_string($key['kid'])
                    || empty($key['n']) || empty($key['e']) || (isset($key['use']) && $key['use'] !== 'sig')
                    || (isset($key['alg']) && $key['alg'] !== 'RS256')) {
                    continue;
                }
                $byKid[$key['kid']] = ['kty' => 'RSA', 'kid' => $key['kid'], 'use' => 'sig', 'alg' => 'RS256', 'n' => (string) $key['n'], 'e' => (string) $key['e']];
            }
        }
        return ['keys' => array_values($byKid)];
    }

    /** Header kid of a token, without trusting anything else in it. */
    public static function tokenKid($jwt)
    {
        $parts = is_string($jwt) ? explode('.', $jwt) : [];
        if (count($parts) !== 3) {
            return '';
        }
        $header = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);
        return is_array($header) && isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : '';
    }

    public static function jwksHasKid($jwks, $kid)
    {
        if (!is_array($jwks) || empty($jwks['keys']) || $kid === '') {
            return false;
        }
        foreach ($jwks['keys'] as $key) {
            if (($key['kid'] ?? '') === $kid) {
                return true;
            }
        }
        return false;
    }

    /** Distinguish a broker with no enabled providers from a missing or malformed response. */
    public static function hasEmptyProviderList($body)
    {
        $document = is_string($body) ? json_decode($body) : null;
        return isset($document->providers) && $document->providers === [];
    }

    /**
     * Validates the broker's provider list (GET /providers.json). Returns [id => [id, label, icon, color, avideo_plugin]].
     */
    public static function normalizeProviders($document)
    {
        if (is_string($document)) {
            $document = json_decode($document, true);
        }
        $list = is_array($document) && isset($document['providers']) && is_array($document['providers']) ? $document['providers'] : [];
        $providers = [];
        foreach ($list as $item) {
            if (!is_array($item) || !isset($item['id']) || !is_string($item['id']) || !preg_match('/^[a-z0-9_-]{1,32}$/', $item['id'])) {
                continue;
            }
            $label = isset($item['label']) && is_string($item['label']) ? trim(strip_tags($item['label'])) : '';
            if ($label === '' || strlen($label) > 40) {
                continue;
            }
            $icon = isset($item['icon']) && is_string($item['icon']) && preg_match('/^fa[bsr]? fa-[a-z0-9-]{1,40}$/', $item['icon']) ? $item['icon'] : 'fas fa-sign-in-alt';
            $color = isset($item['color']) && is_string($item['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $item['color']) ? strtolower($item['color']) : '#555555';
            $plugin = isset($item['avideo_plugin']) && is_string($item['avideo_plugin']) && preg_match('/^[A-Za-z0-9_]{1,64}$/', $item['avideo_plugin']) ? $item['avideo_plugin'] : '';
            $providers[$item['id']] = ['id' => $item['id'], 'label' => $label, 'icon' => $icon, 'color' => $color, 'avideo_plugin' => $plugin];
        }
        return $providers;
    }

    public static function isToken($value)
    {
        return is_string($value) && (bool) preg_match('/^[A-Za-z0-9_-]{16,128}$/', $value);
    }

    public static function randomToken()
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function keySet($jwks)
    {
        $jwks = self::mergeJwks($jwks);
        if (empty($jwks['keys'])) {
            return [];
        }
        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable $e) {
            return [];
        }
    }
}
