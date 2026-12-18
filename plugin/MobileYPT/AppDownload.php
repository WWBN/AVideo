<?php

class MobileYPTAppDownload
{
    public static function validUrl($value, $platform, &$error = '')
    {
        $valid = self::isListingOrBlank($value, $platform);
        if (!$valid) {
            $error = $platform === 'android'
                ? 'Enter an HTTPS Google Play app listing or leave the field blank.'
                : 'Enter an HTTPS App Store listing or leave the field blank.';
        }
        return $valid;
    }

    private static function isListingOrBlank($value, $platform)
    {
        if (!is_string($value)) {
            return false;
        }
        $url = trim($value);
        if ($url === '') {
            return true;
        }
        if (strlen($url) > 512 || !isValidURL($url) || str_contains($url, '\\')) {
            return false;
        }
        if ($platform === 'android') {
            if (!preg_match('~^https://play\.google\.com/store/apps/details\?~i', $url)) {
                return false;
            }
            parse_str(parse_url($url, PHP_URL_QUERY), $fields);
            return is_string($fields['id'] ?? null) && preg_match('/^[a-zA-Z]\w*(?:\.[a-zA-Z]\w*)+$/D', $fields['id']);
        }
        return (bool) preg_match('~^https://apps\.apple\.com/(?:[a-z]{2}/)?app/(?:[^/?#]+/)?id[0-9]+/?(?:[?#]|$)~i', $url);
    }

    public static function validName($value, &$error = '')
    {
        if (is_string($value) && preg_match('/\A[^\p{C}]{0,64}\z/u', trim($value))) {
            return true;
        }
        $error = 'Enter an app name of up to 64 characters or leave the field blank.';
        return false;
    }
}
