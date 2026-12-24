<?php

/** Display-only information about this session. Never used to grant access or match accounts. */
final class SessionSignIn
{
    private const PROVIDERS = [
        'google' => ['Google', 'fab fa-google'],
        'facebook' => ['Facebook', 'fab fa-facebook-f'],
        'apple' => ['Apple', 'fab fa-apple'],
        'linkedin' => ['LinkedIn', 'fab fa-linkedin-in'],
        'microsoft' => ['Microsoft', 'fab fa-microsoft'],
        'twitch' => ['Twitch', 'fab fa-twitch'],
        'discord' => ['Discord', 'fab fa-discord'],
        'github' => ['GitHub', 'fab fa-github'],
        'twitter' => ['X (Twitter)', 'fab fa-twitter'],
        'tiktok' => ['TikTok', 'fab fa-tiktok'],
        'steam' => ['Steam', 'fab fa-steam'],
        'yahoo' => ['Yahoo', 'fab fa-yahoo'],
    ];

    public static function social($provider, $email, $verified)
    {
        $id = is_string($provider) ? strtolower($provider) : '';
        if (!isset(self::PROVIDERS[$id])) {
            return null;
        }
        $masked = '';
        if ($verified === true && is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $at = strrpos($email, '@');
            $masked = ($at > 1 ? $email[0] : '') . '***' . substr($email, $at);
        }
        return ['method' => $id, 'maskedEmail' => $masked];
    }

    public static function fromProfile($provider, $profile)
    {
        $email = $profile->email ?? '';
        $verified = $profile->emailVerified ?? null;
        return self::social($provider, $email, $verified === true || $verified === $email);
    }

    public static function current($session)
    {
        $entry = $session['signInMethod'] ?? null;
        if (!is_array($entry) || empty($session['user']['id']) || !empty($session['swapUser'])
            || (int) $session['user']['id'] !== ($entry['users_id'] ?? null)) {
            return null;
        }
        $id = $entry['method'] ?? null;
        if ($id === 'password') {
            return ['provider' => null, 'icon' => 'fas fa-key', 'email' => ''];
        }
        if (!is_string($id) || !isset(self::PROVIDERS[$id])) {
            return null;
        }
        [$label, $icon] = self::PROVIDERS[$id];
        return [
            'provider' => $label,
            'icon' => $icon,
            'email' => $entry['maskedEmail'] ?? '',
        ];
    }
}
