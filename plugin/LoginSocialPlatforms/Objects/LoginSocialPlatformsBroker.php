<?php

require_once __DIR__ . '/LoginSocialPlatformsProtocol.php';

/** HTTP side of the plugin: broker URL, provider list, JWKS and the code exchange, with caches. */
class LoginAVideoBroker
{
    const PROVIDERS_CACHE = 3600;
    const JWKS_CACHE = 3600;
    const JWKS_REFETCH_COOLDOWN = 300;

    // The settings form must work even when the broker is offline or a provider is temporarily unavailable.
    const PROVIDER_LABELS = [
        'google' => 'Google',
        'facebook' => 'Facebook',
        'apple' => 'Apple',
        'linkedin' => 'LinkedIn',
        'microsoft' => 'Microsoft',
        'twitch' => 'Twitch',
        'discord' => 'Discord',
        'github' => 'GitHub',
        'twitter' => 'Twitter',
        'tiktok' => 'TikTok',
        'steam' => 'Steam',
    ];

    // New switches stay off on sites with a customized selection from an older version.
    const ADDED_PROVIDERS = ['twitter', 'tiktok', 'steam'];

    /** The site's own login plugin for a provider; when it is enabled the broker button is hidden. */
    const OWN_PLUGINS = [
        'google' => 'LoginGoogle',
        'facebook' => 'LoginFacebook',
        'apple' => 'LoginApple',
        'linkedin' => 'LoginLinkedin',
        'twitter' => 'LoginTwitter',
        'yahoo' => 'LoginYahoo',
    ];

    /**
     * Broker base URL without trailing slash. $global['loginAVideoBrokerURL'] in videos/configuration.php points a
     * development site to another broker; it is also the expected token issuer.
     */
    public static function brokerURL()
    {
        global $global;
        if (!empty($global['loginAVideoBrokerURL']) && is_string($global['loginAVideoBrokerURL']) && preg_match('#^https?://[^/?\#]+(/[^?\#]*)?$#i', $global['loginAVideoBrokerURL'])) {
            return rtrim($global['loginAVideoBrokerURL'], '/');
        }
        return LoginAVideoProtocol::DEFAULT_BROKER;
    }

    /** The default broker is public; only an overridden (development) broker may live on a private network. */
    private static function requireSSRFSafe()
    {
        return self::brokerURL() === LoginAVideoProtocol::DEFAULT_BROKER;
    }

    public static function site()
    {
        global $global;
        return $global['webSiteRootURL'];
    }

    /** Null preserves automatic discovery. A custom selection only allows providers the admin selected. */
    public static function selectedProviders($settings)
    {
        $selected = [];
        foreach (self::PROVIDER_LABELS as $id => $label) {
            if ($settings->{'enable' . $label} ?? true) {
                $selected[$id] = $label;
            }
        }
        if ($selected === self::PROVIDER_LABELS) {
            return null;
        }
        foreach (self::ADDED_PROVIDERS as $id) {
            if (!isset($settings->{'enable' . self::PROVIDER_LABELS[$id]})) {
                unset($selected[$id]);
            }
        }
        return $selected;
    }

    /** The same local choice applies to the button list, the start URL and an in-flight callback. */
    public static function allowsProvider($provider, $selected)
    {
        return $selected === null || isset($selected[$provider]);
    }

    /** @return array[] providers to show, without the ones whose own AVideo login plugin is enabled */
    public static function getButtons()
    {
        return self::getStartProviders(false) ?? [];
    }

    /** Direct links only. Null means discovery failed, while an empty list means no review is enabled. */
    public static function getReviewProviders()
    {
        return self::getStartProviders(true);
    }

    /** Start needs to distinguish unavailable discovery (null) from a disabled provider (empty list). */
    public static function getStartProviders($review)
    {
        $selected = self::selectedProviders(AVideoPlugin::getObjectData('LoginSocialPlatforms'));
        if ($selected === []) {
            return [];
        }
        $buttons = [];
        if ($review) {
            // Only retry this read-only request. Never cache it or repeat a code exchange.
            $url = self::brokerURL() . '/review-providers.json?site=' . rawurlencode(self::site());
            $body = self::get($url);
            if ($body === '') {
                $body = self::get($url);
            }
            $providers = LoginAVideoProtocol::normalizeProviders($body);
            if (!$providers && !LoginAVideoProtocol::hasEmptyProviderList($body)) {
                return null;
            }
        } else {
            $providers = self::readProviderCatalog();
            if ($providers === null) {
                return null;
            }
        }
        foreach ($providers as $id => $provider) {
            if (!self::allowsProvider($id, $selected)) {
                continue;
            }
            $plugins = array_filter(array_unique([self::OWN_PLUGINS[$id] ?? '', $provider['avideo_plugin']]));
            foreach ($plugins as $plugin) {
                if (AVideoPlugin::isEnabledByName($plugin)) {
                    continue 2;
                }
            }
            $buttons[$id] = $provider;
        }
        return $buttons;
    }

    public static function getProviders()
    {
        return self::readProviderCatalog() ?? [];
    }

    private static function readProviderCatalog()
    {
        $name = 'LoginAVideoProviders_' . md5(self::brokerURL());
        $cached = self::cachedArray(ObjectYPT::getCacheGlobal($name, self::PROVIDERS_CACHE, true, true, true));
        $known = LoginAVideoProtocol::normalizeProviders($cached);
        $emptySince = (int) ($cached['empty_since'] ?? 0);
        if (!empty($known) || $emptySince > time() - 60) {
            return $known;
        }
        $body = self::get(self::brokerURL() . '/providers.json');
        $providers = LoginAVideoProtocol::normalizeProviders($body);
        if (!empty($providers) || LoginAVideoProtocol::hasEmptyProviderList($body)) {
            $entry = ['providers' => array_values($providers)];
            if (empty($providers)) {
                $entry['empty_since'] = time();
            }
            ObjectYPT::setCacheGlobal($name, json_encode($entry), true, true);
            return $providers;
        }
        // A failed request cannot tell us which providers are active. Retry on the next request.
        return null;
    }

    /**
     * Trusted keys: the copy embedded in the plugin (brokerKeys.json) plus the broker's JWKS (cached 1 h). When the
     * token names a kid we do not have, the JWKS is fetched again, at most once every 5 minutes.
     */
    public static function getJwks($kid = '')
    {
        $embedded = @file_get_contents(dirname(__DIR__) . '/brokerKeys.json');
        $name = 'LoginAVideoJwks_' . md5(self::brokerURL());
        $remote = self::cachedArray(ObjectYPT::getCacheGlobal($name, self::JWKS_CACHE, true, true, true));
        $jwks = LoginAVideoProtocol::mergeJwks($embedded, $remote);
        if ($kid !== '' && LoginAVideoProtocol::jwksHasKid($jwks, $kid)) {
            return $jwks;
        }
        $cooldown = 'LoginAVideoJwksRefetch_' . md5(self::brokerURL());
        if (empty($remote) || !ObjectYPT::getCacheGlobal($cooldown, self::JWKS_REFETCH_COOLDOWN, true, true, true)) {
            ObjectYPT::setCacheGlobal($cooldown, '1', true, true);
            $body = self::get(self::brokerURL() . '/.well-known/jwks.json');
            $fetched = LoginAVideoProtocol::mergeJwks($body);
            if (!empty($fetched['keys'])) {
                ObjectYPT::setCacheGlobal($name, json_encode($fetched), true, true);
                $jwks = LoginAVideoProtocol::mergeJwks($embedded, $fetched);
            }
        }
        return $jwks;
    }

    /**
     * Exchanges the single-use code for the signed token (server to server, TLS verified, no redirects).
     * @return array ['token' => string] or ['error' => string]
     */
    public static function exchangeCode($code)
    {
        global $global;
        $fields = ['code' => (string) $code, 'site' => self::site()];
        if ($global['loginAVideoReportOutcomes'] ?? true) {
            $fields['outcomes'] = '1';
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\nUser-Agent: " . getSelfUserAgent() . "\r\n",
                'content' => http_build_query($fields, '', '&'),
                'timeout' => 10,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);
        $body = url_get_contents(self::brokerURL() . '/token', $context, 10, false, false, self::requireSSRFSafe(), shouldVerifySSLCertificates(true), false, 0, 65536, false);
        $json = is_string($body) ? json_decode($body, true) : null;
        if (!is_array($json)) {
            return ['error' => 'broker_unavailable'];
        }
        if (!empty($json['token']) && is_string($json['token'])) {
            $result = ['token' => $json['token']];
            if (isset($fields['outcomes']) && is_string($json['receipt'] ?? null) && preg_match('/^[0-9a-f]{64}$/D', $json['receipt'])) {
                $result['receipt'] = $json['receipt'];
            }
            return $result;
        }
        return ['error' => isset($json['error']) && is_string($json['error']) ? $json['error'] : 'invalid_response'];
    }

    /** One short, best-effort POST after the callback. Never transmit a profile or the login token. */
    public static function reportOutcome($receipt, $outcome, $account)
    {
        global $global;
        if (!($global['loginAVideoReportOutcomes'] ?? true) || !is_string($receipt) || !preg_match('/^[a-f0-9]{64}$/D', $receipt)
            || !in_array($outcome, ['new', 'binding', 'email', 'incomplete', 'new_incomplete', 'email_incomplete'], true)
            || ($account !== '' && !preg_match('/^[a-f0-9]{64}$/D', $account))) {
            return;
        }
        try {
            $fields = ['receipt' => $receipt, 'site' => self::site(), 'outcome' => $outcome, 'account' => $account];
            $context = stream_context_create(['http' => [
                'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
                'content' => http_build_query($fields, '', '&'), 'timeout' => 2, 'ignore_errors' => true, 'follow_location' => 0,
            ]]);
            url_get_contents(self::brokerURL() . '/outcome', $context, 2, false, false, self::requireSSRFSafe(), true, false, 0, 4096, false);
        } catch (Throwable $e) {
            _error_log('LoginSocialPlatforms: usage report unavailable', AVideoLog::$WARNING);
        }
    }

    private static function get($url)
    {
        $body = url_get_contents($url, '', 5, false, false, self::requireSSRFSafe(), shouldVerifySSLCertificates(true), true, 0, 262144, false);
        return is_string($body) ? $body : '';
    }

    private static function cachedArray($cached)
    {
        if (is_string($cached)) {
            $cached = json_decode($cached, true);
        } elseif (is_object($cached)) {
            $cached = json_decode(json_encode($cached), true);
        }
        return is_array($cached) ? $cached : [];
    }
}
