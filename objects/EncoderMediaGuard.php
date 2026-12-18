<?php

class EncoderMediaGuard
{
    public static function accepts($path, $format)
    {
        if (!is_string($path) || !is_file($path) || is_link($path)) {
            return false;
        }
        $prefix = file_get_contents($path, false, null, 0, 16384);
        if (!$prefix || preg_match('/<\?php\b|^\s*(?:<\?=|#!|<html\b|<!doctype\s+html|<script\b)/i', $prefix)) {
            return false;
        }
        if ($format === 'zip') {
            return str_starts_with($prefix, "PK\x03\x04");
        }
        if ($format === 'm3u8') {
            return str_starts_with(ltrim($prefix, "\xef\xbb\xbf \t\r\n"), '#EXTM3U');
        }
        if (in_array($format, ['jpg', 'gif', 'webp'], true)) {
            $types = ['jpg' => IMAGETYPE_JPEG, 'gif' => IMAGETYPE_GIF, 'webp' => IMAGETYPE_WEBP];
            return (@getimagesize($path)[2] ?? null) === $types[$format];
        }
        // fileinfo can report generic binary for valid containers, especially on Windows.
        $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($path) : '';
        if (preg_match('~^(?:audio|video)/~', (string) $mime) || $mime === 'application/ogg') {
            return true;
        }
        return in_array(substr($prefix, 4, 4), ['ftyp', 'moov', 'mdat', 'free', 'wide'], true)
            || in_array(substr($prefix, 0, 4), ["\x1a\x45\xdf\xa3", 'OggS', 'fLaC'], true)
            || str_starts_with($prefix, 'ID3')
            || (strlen($prefix) > 1 && ord($prefix[0]) === 255 && (ord($prefix[1]) & 224) === 224);
    }

    // Public demos share a login. Count new entries across IPs, not subsequent resolutions
    // or callbacks for an existing video. Ordinary installations keep their upload policy.
    public static function allowCreation($videoId, $userId)
    {
        global $global;
        if ($videoId || empty($global['disableAdvancedConfigurations'])) {
            return true;
        }
        $limit = max(1, (int) ($global['demoEncoderCreationsPerTenMinutes'] ?? 4));
        return rateLimitIncrementAndGet('demo_encoder_create_' . (int) $userId, 600) <= $limit;
    }
}
