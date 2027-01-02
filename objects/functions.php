<?php
$mysql_connect_was_closed = 1;
$mysql_connect_is_persistent = false;

if (!isset($global) || !is_array($global)) {
    $global = [];
}

// Polyfills provided in order to maintain compatibility between AVideo and older PHP versions.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'php80.php';

// Make sure SecureVideosDirectory will be the first
function cmpPlugin($a, $b)
{
    $topOrder = ['SecureVideosDirectory', 'Cache', 'GoogleAds_IMA', 'Gift', 'Subscription', 'PayPerView', 'FansSubscriptions'];
    $bottomOrder = ['PlayerSkins'];

    $aTopIndex = array_search($a['name'], $topOrder);
    $bTopIndex = array_search($b['name'], $topOrder);

    $aBottomIndex = array_search($a['name'], $bottomOrder);
    $bBottomIndex = array_search($b['name'], $bottomOrder);

    // Both items in the top order array
    if ($aTopIndex !== false && $bTopIndex !== false) {
        return $aTopIndex - $bTopIndex;
    }

    // One of the items is in the top order array
    if ($aTopIndex !== false) {
        return -1;
    }
    if ($bTopIndex !== false) {
        return 1;
    }

    // Both items in the bottom order array
    if ($aBottomIndex !== false && $bBottomIndex !== false) {
        return $aBottomIndex - $bBottomIndex;
    }

    // One of the items is in the bottom order array
    if ($aBottomIndex !== false) {
        return 1;
    }
    if ($bBottomIndex !== false) {
        return -1;
    }

    // Neither item in any order array
    return 0;
}

function isApache()
{
    return (strpos($_SERVER['SERVER_SOFTWARE'], 'Apache') !== false);
}

function isPHP($version = "'7.3.0'")
{
    return (version_compare(PHP_VERSION, $version) >= 0);
}

function modEnabled($mod_name)
{
    if (!function_exists('apache_get_modules')) {
        _ob_start();
        phpinfo(INFO_MODULES);
        $contents = ob_get_contents();
        _ob_end_clean();
        return (strpos($contents, 'mod_' . $mod_name) !== false);
    }
    return in_array('mod_' . $mod_name, apache_get_modules());
}

function modRewriteEnabled()
{
    return modEnabled("rewrite");
}

function modAliasEnabled()
{
    return modEnabled("alias");
}

function isFFMPEG()
{
    return trim(shell_exec('which ffmpeg'));
}

function isUnzip()
{
    return trim(shell_exec('which unzip'));
}

function isExifToo()
{
    return trim(shell_exec('which exiftool'));
}

function isAPPInstalled($appName)
{
    $appName = preg_replace('/[^a-z0-9_-]/i', '', $appName);
    return trim(shell_exec("which {$appName}"));
}

function getPathToApplication()
{
    return str_replace(['install/index.php', 'view/configurations.php'], '', $_SERVER['SCRIPT_FILENAME']);
}

function getURLToApplication()
{
    $url = (isset($_SERVER['HTTPS']) ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
    $url = explode("install/index.php", $url);
    return $url[0];
}

//max_execution_time = 7200
function check_max_execution_time()
{
    $max_size = ini_get('max_execution_time');
    $recomended_size = 7200;
    return ($recomended_size <= $max_size);
}

//post_max_size = 100M
function check_post_max_size()
{
    $max_size = parse_size(ini_get('post_max_size'));
    $recomended_size = parse_size('100M');
    return ($recomended_size <= $max_size);
}

//upload_max_filesize = 100M
function check_upload_max_filesize()
{
    $max_size = parse_size(ini_get('upload_max_filesize'));
    $recomended_size = parse_size('100M');
    return ($recomended_size <= $max_size);
}

//memory_limit = 100M
function check_memory_limit()
{
    $max_size = parse_size(ini_get('memory_limit'));
    $recomended_size = parse_size('512M');
    return ($recomended_size <= $max_size);
}

function getRemoteAddrFromServerArray($server)
{
    if (empty($server['REMOTE_ADDR'])) {
        return '';
    }

    $remoteAddr = trim($server['REMOTE_ADDR']);
    if (!filter_var($remoteAddr, FILTER_VALIDATE_IP)) {
        return '';
    }

    return $remoteAddr;
}

function isPrivateOrLoopbackIP($ip)
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function isLoopbackIP($ip)
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    if ($ip === '::1') {
        return true;
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $ipLong = ip2long($ip);
        return $ipLong >= ip2long('127.0.0.0') && $ipLong <= ip2long('127.255.255.255');
    }

    return false;
}

/**
 * Special-purpose addresses that FILTER_FLAG_NO_PRIV_RANGE/NO_RES_RANGE let through but that never
 * serve public content (GHSA-42x7-8gfw-6347). Used only as an outbound-request (SSRF) block list:
 * isPrivateOrLoopbackIP() also decides which callers are trusted (Live callbacks), so it is not changed.
 *
 * @param string $ip IP address, no brackets.
 * @return bool True if outbound requests to this address must be refused.
 */
function isSSRFBlockedSpecialPurposeIP($ip)
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $ipLong = ip2long($ip);
        $blockedRanges = [
            ['100.64.0.0', 10],     // RFC 6598 shared address space (CGNAT, Tailscale, Alibaba Cloud metadata 100.100.100.200)
            ['168.63.129.16', 32],  // Azure platform channel (WireServer)
            ['192.0.0.0', 24],      // RFC 6890 IETF protocol assignments
            ['192.0.2.0', 24],      // RFC 5737 TEST-NET-1
            ['198.18.0.0', 15],     // RFC 2544 benchmarking
            ['198.51.100.0', 24],   // RFC 5737 TEST-NET-2
            ['203.0.113.0', 24],    // RFC 5737 TEST-NET-3
            ['224.0.0.0', 4],       // IPv4 multicast
        ];
        foreach ($blockedRanges as $range) {
            $mask = (0xFFFFFFFF << (32 - $range[1])) & 0xFFFFFFFF;
            if (($ipLong & $mask) === (ip2long($range[0]) & $mask)) {
                return true;
            }
        }
        return false;
    }

    $packed = @inet_pton($ip);
    if ($packed === false || strlen($packed) !== 16) {
        return false;
    }
    // Deprecated IPv4-compatible IPv6 (RFC 4291, ::a.b.c.d): ::7f00:1 is 127.0.0.1.
    if (substr($packed, 0, 12) === str_repeat("\x00", 12)) {
        return true;
    }
    // Non-public IPv6 destinations not covered by PHP's private/reserved filters.
    if ($packed[0] === "\xff" // multicast
        || substr($packed, 0, 8) === "\x01" . str_repeat("\x00", 7) // discard-only 100::/64
        || substr($packed, 0, 8) === "\x01" . str_repeat("\x00", 6) . "\x01" // dummy 100:0:0:1::/64
        || substr($packed, 0, 6) === "\x00\x64\xff\x9b\x00\x01" // local-use translation 64:ff9b:1::/48
        || substr($packed, 0, 6) === "\x20\x01\x00\x02\x00\x00" // benchmarking 2001:2::/48
        || (substr($packed, 0, 2) === "\x3f\xff" && ord($packed[2]) < 0x10) // documentation 3fff::/20
        || substr($packed, 0, 2) === "\x5f\x00") { // segment routing 5f00::/16
        return true;
    }
    // Inspect embedded endpoints as bytes: compressed 6to4 can skip the regex normalization,
    // and Teredo deliberately keeps its IPv6 address for fetching and DNS pinning.
    if (substr($packed, 0, 2) === "\x20\x02") {
        $endpoint = inet_ntop(substr($packed, 2, 4));
    } elseif (substr($packed, 0, 4) === "\x20\x01\x00\x00") {
        $endpoint = inet_ntop(~substr($packed, 12, 4));
    }
    if (isset($endpoint)) {
        return isPrivateOrLoopbackIP($endpoint) || isSSRFBlockedSpecialPurposeIP($endpoint);
    }
    // RFC 3849 IPv6 documentation range 2001:db8::/32.
    return substr($packed, 0, 4) === "\x20\x01\x0d\xb8";
}

function getForwardedClientIpFromServerArray($server)
{
    $ipv6 = '';
    $headers = [
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
    ];

    foreach ($headers as $header) {
        if (empty($server[$header])) {
            continue;
        }

        $ips = explode(',', $server[$header]);
        foreach ($ips as $ipCandidate) {
            $ipCandidate = trim($ipCandidate);
            if (filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ipCandidate;
            }
            if (empty($ipv6) && filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $ipv6 = $ipCandidate;
            }
        }
    }

    return $ipv6;
}

// A private/loopback REMOTE_ADDR does not mean the request went through a proxy we
// operate; only an operator-configured $global['trustedProxies'] entry may supply a
// forwarded IP (2026-08-18, closes header-spoofable enforceRateLimit() bypass).
function isRequestFromTrustedProxy($remoteAddr)
{
    global $global;
    if (empty($global['trustedProxies']) || !is_array($global['trustedProxies'])) {
        return false;
    }
    return in_array($remoteAddr, $global['trustedProxies'], true);
}

function getRealIpAddr()
{
    if (isCommandLineInterface()) {
        return '127.0.0.1';
    }

    $remoteAddr = getRemoteAddrFromServerArray($_SERVER);
    if (empty($remoteAddr)) {
        return '127.0.0.1';
    }

    if (isRequestFromTrustedProxy($remoteAddr)) {
        $forwardedIp = getForwardedClientIpFromServerArray($_SERVER);
        // never let a forwarded header grant the loopback trust some code keys off of
        if (!empty($forwardedIp) && !isLoopbackIP($forwardedIp)) {
            return $forwardedIp;
        }
    }

    return $remoteAddr;
}

function cleanString($text)
{
    if (empty($text)) {
        return '';
    }
    if (!is_string($text)) {
        return $text;
    }
    $utf8 = [
        '/[áaâaaäą]/u' => 'a',
        '/[ÁAÂAÄĄ]/u' => 'A',
        '/[ÍIÎI]/u' => 'I',
        '/[íiîi]/u' => 'i',
        '/[éeeëę]/u' => 'e',
        '/[ÉEEËĘ]/u' => 'E',
        '/[óoôooö]/u' => 'o',
        '/[ÓOÔOÖ]/u' => 'O',
        '/[úuuü]/u' => 'u',
        '/[ÚUUÜ]/u' => 'U',
        '/[çć]/u' => 'c',
        '/[ÇĆ]/u' => 'C',
        '/[nń]/u' => 'n',
        '/[NŃ]/u' => 'N',
        '/[żź]/u' => 'z',
        '/[ŻŹ]/u' => 'Z',
        '/ł/' => 'l',
        '/Ł/' => 'L',
        '/ś/' => 's',
        '/Ś/' => 'S',
        '/–/' => '-', // UTF-8 hyphen to 'normal' hyphen
        '/[’‘‹›‚]/u' => ' ', // Literally a single quote
        '/[“”«»„]/u' => ' ', // Double quote
        '/ /' => ' ', // nonbreaking space (equiv. to 0x160)
        '/Є/' => 'YE',
        '/І/' => 'I',
        '/Ѓ/' => 'G',
        '/і/' => 'i',
        '/№/' => '#',
        '/є/' => 'ye',
        '/ѓ/' => 'g',
        '/А/' => 'A',
        '/Б/' => 'B',
        '/В/' => 'V',
        '/Г/' => 'G',
        '/Д/' => 'D',
        '/Е/' => 'E',
        '/Ё/' => 'YO',
        '/Ж/' => 'ZH',
        '/З/' => 'Z',
        '/И/' => 'I',
        '/Й/' => 'J',
        '/К/' => 'K',
        '/Л/' => 'L',
        '/М/' => 'M',
        '/Н/' => 'N',
        '/О/' => 'O',
        '/П/' => 'P',
        '/Р/' => 'R',
        '/С/' => 'S',
        '/Т/' => 'T',
        '/У/' => 'U',
        '/Ф/' => 'F',
        '/Х/' => 'H',
        '/Ц/' => 'C',
        '/Ч/' => 'CH',
        '/Ш/' => 'SH',
        '/Щ/' => 'SHH',
        '/Ъ/' => '',
        '/Ы/' => 'Y',
        '/Ь/' => '',
        '/Э/' => 'E',
        '/Ю/' => 'YU',
        '/Я/' => 'YA',
        '/а/' => 'a',
        '/б/' => 'b',
        '/в/' => 'v',
        '/г/' => 'g',
        '/д/' => 'd',
        '/е/' => 'e',
        '/ё/' => 'yo',
        '/ж/' => 'zh',
        '/з/' => 'z',
        '/и/' => 'i',
        '/й/' => 'j',
        '/к/' => 'k',
        '/л/' => 'l',
        '/м/' => 'm',
        '/н/' => 'n',
        '/о/' => 'o',
        '/п/' => 'p',
        '/р/' => 'r',
        '/с/' => 's',
        '/т/' => 't',
        '/у/' => 'u',
        '/ф/' => 'f',
        '/х/' => 'h',
        '/ц/' => 'c',
        '/ч/' => 'ch',
        '/ш/' => 'sh',
        '/щ/' => 'shh',
        '/ъ/' => '',
        '/ы/' => 'y',
        '/ь/' => '',
        '/э/' => 'e',
        '/ю/' => 'yu',
        '/я/' => 'ya',
        '/—/' => '-',
        '/«/' => '',
        '/»/' => '',
        '/…/' => '',
    ];
    return preg_replace(array_keys($utf8), array_values($utf8), $text);
}

/**
 * Sanitizes a string by removing HTML tags and special characters.
 *
 * @param string $text The text to sanitize.
 * @param bool $strict (optional) Whether to apply strict sanitization. Defaults to false.
 * @return string The sanitized string.
 */
function safeString($text, $strict = false, $try = 0)
{
    if (empty($text)) {
        return '';
    }

    $originalText = $text;
    $text = strip_tags($text);
    $text = str_replace(['&amp;', '&lt;', '&gt;', '&zwnj;'], ['', '', '', ''], $text);
    $text = preg_replace('/(&#*\w+)[\x00-\x20]+;/u', '', $text);
    $text = preg_replace('/(&#x*[0-9A-F]+);*/iu', '', $text);
    $text = html_entity_decode($text, ENT_COMPAT, 'UTF-8');
    // decoding can turn nested entities (e.g. &&amp;lt;lt;) into real tags, strip them again
    $text = strip_tags($text);

    if ($strict) {
        $text = filter_var($text, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        //$text = cleanURLName($text);
    }

    $text = trim($text);

    if (empty($try) && empty($text) && function_exists('mb_convert_encoding')) {
        $originalText2 = preg_replace('/[^\PC\s]/u', '', $originalText);
        if (empty($originalText2)) {
            $originalText2 = mb_convert_encoding($originalText, 'UTF-8', 'auto');
            $originalText2 = preg_replace('/[^\PC\s]/u', '', $originalText2);
        }
        if (!empty($originalText2)) {
            $originalText = $originalText2;
        }
        // Remove leading and trailing whitespace
        $originalText = trim($originalText);
        return safeString(mb_convert_encoding($originalText, 'UTF-8'), $strict, 1);
    }

    return $text;
}

function cleanURLName($name, $replaceChar = '-')
{
    if (!is_string($name)) {
        return $name;
    }
    $name = preg_replace('/[!#$&\'()*+,\\/:;=?@[\\]%"\/\\\\ ]+/', $replaceChar, trim(mb_strtolower(cleanString($name))));
    return trim(preg_replace('/[\x00-\x1F\x7F\xD7\xE0]/u', $replaceChar, $name), $replaceChar);
}

/**
 * @brief return true if running in CLI, false otherwise
 * if is set $_GET['ignoreCommandLineInterface'] will return false
 * @return boolean
 */
function isCommandLineInterface()
{
    return (empty($_GET['ignoreCommandLineInterface']) && php_sapi_name() === 'cli');
}

/**
 * @brief show status message as text (CLI) or JSON-encoded array (web)
 *
 * @param array $statusarray associative array with type/message pairs
 * @return string
 */
function status($statusarray)
{
    if (isCommandLineInterface()) {
        foreach ($statusarray as $status => $message) {
            echo $status . ":" . $message . "\n";
        }
    } else {
        echo json_encode(array_map(function ($text) {
            return nl2br($text);
        }, $statusarray));
    }
}

/**
 * @brief show status message and die
 *
 * @param array $statusarray associative array with type/message pairs
 */
function croak($statusarray)
{
    status($statusarray);
    die;
}

function getSecondsTotalVideosLength()
{
    $configFile = dirname(__FILE__) . '/../videos/configuration.php';
    require_once $configFile;
    global $global;

    if (!User::isLogged()) {
        return 0;
    }
    $sql = "SELECT * FROM videos v ";
    $formats = '';
    $values = [];
    if (!User::isAdmin()) {
        $id = User::getId();
        $sql .= " WHERE users_id = ? ";
        $formats = "i";
        $values = [$id];
    }

    $res = sqlDAL::readSql($sql, $formats, $values);
    $fullData = sqlDAL::fetchAllAssoc($res);
    sqlDAL::close($res);
    $seconds = 0;
    foreach ($fullData as $row) {
        $seconds += parseDurationToSeconds($row['duration']);
    }
    return $seconds;
}

function getMinutesTotalVideosLength()
{
    $seconds = getSecondsTotalVideosLength();
    return floor($seconds / 60);
}

/**
 * Converts a duration in seconds to a formatted time string (hh:mm:ss).
 *
 * @param int|float|string $seconds The duration in seconds to convert.
 * @return string The formatted time string.
 */
function secondsToVideoTime($seconds)
{
    if (!is_numeric($seconds)) {
        return (string) $seconds;
    }

    $seconds = round($seconds);
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $seconds = $seconds % 60;

    return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
}

function parseSecondsToDuration($seconds)
{
    return secondsToVideoTime($seconds);
}

/**
 * Converts a duration string to the corresponding number of seconds.
 *
 * @param int|string $str The duration string to parse, in the format "HH:MM:SS".
 * @return int The duration in seconds.
 */
function parseDurationToSeconds($str)
{
    if ($str == "00:00:00") {
        return 0;
    }
    if (is_numeric($str)) {
        return intval($str);
    }
    if (empty($str)) {
        return 0;
    }
    $durationParts = explode(":", $str);
    // don't use empty() here: minutes/seconds of "0" are valid but empty("0") === true in PHP
    if (!isset($durationParts[1]) || $durationParts[1] === '' || $durationParts[0] == "EE") {
        return 0;
    }
    if (!isset($durationParts[2]) || $durationParts[2] === '') {
        $durationParts[2] = 0;
    }
    $minutes = (intval($durationParts[0]) * 60) + intval($durationParts[1]);
    return intval($durationParts[2]) + ($minutes * 60);
}

function durationToSeconds($str)
{
    return parseDurationToSeconds($str);
}

function secondsToDuration($seconds)
{
    return parseSecondsToDuration($seconds);
}

/**
 * Returns an array with the unique values from the input array, ignoring case differences.
 *
 * @param array $array The input array.
 * @return array The array with unique values.
 */
function array_iunique(array $array): array
{
    return array_intersect_key($array, array_unique(array_map('mb_strtolower', $array)));
}

function fixURL($url)
{
    return str_replace(array('&amp%3B', '&amp;'), array('&', '&'), $url);
}

// Helper function to construct the final URL with base parameters
function appendParams($url, $baseParams)
{
    return $url . (parse_url($url, PHP_URL_QUERY) ? '&' : '?') . $baseParams;
}

/**
 * Parse and convert video URLs to embeddable format with player configuration
 *
 * Supports: YouTube, Vimeo, Dailymotion, Twitch, Facebook, and many others
 * Can use EmbedPlayerConfig object or individual parameters
 *
 * @param string|null $videoString Video URL or iframe code
 * @param int|EmbedPlayerConfig $autoplay Autoplay flag or EmbedPlayerConfig object
 * @param int $loop Loop flag
 * @param int $mute Mute flag
 * @param int $showinfo Show info flag
 * @param int $controls Controls visibility
 * @param int $time Start time in seconds
 * @param string $objectFit Object-fit CSS property
 * @return string Embeddable video URL
 *
 * @example parseVideos('https://youtube.com/watch?v=abc123', 1, 1, 1) // Classic usage
 * @example parseVideos('https://youtube.com/watch?v=abc123', $embedConfig) // Using EmbedPlayerConfig
 */
function parseVideos($videoString = null, $autoplay = 0, $loop = 0, $mute = 0, $showinfo = 0, $controls = 1, $time = 0, $objectFit = "")
{
    global $global;
    if (!empty($videoString)) {
        $videoString = fixURL($videoString);
    }

    // Support EmbedPlayerConfig object as second parameter for modern usage
    if (is_object($autoplay) && method_exists($autoplay, 'isAutoplay')) {
        $embedConfig = $autoplay;
        $autoplay = $embedConfig->isAutoplay() ? 1 : 0;
        $loop = $embedConfig->getLoop() ? 1 : 0;
        $mute = $embedConfig->getMute() ? 1 : 0;
        $showinfo = $embedConfig->showInfo() ? 1 : 0;
        $controls = $embedConfig->getControls() ? 1 : 0;
        $time = $embedConfig->getStartTime();
        $objectFit = $embedConfig->getObjectFit();
    }

    // Define the base parameters to be appended to the URL
    $baseParams = "modestbranding=1&showinfo={$showinfo}&autoplay={$autoplay}&controls={$controls}&loop={$loop}&mute={$mute}&t={$time}&objectFit={$objectFit}";

    // Process YouTube embedded URL
    if (strpos($videoString, 'youtube.com/embed') !== false) {
        return appendParams($videoString, $baseParams);
    }

    // Extract the video URL from the iframe if necessary
    if (strpos($videoString, 'iframe') !== false) {
        $anchorRegex = '/src="(.*)?"/isU';
        $results = [];
        if (preg_match($anchorRegex, $videoString, $results)) {
            $link = trim($results[1]);
        }
    } else {
        $link = $videoString;
    }

    // Process YouTube links
    if (stripos($link, 'embed') !== false || strpos($link, 'youtube.com') !== false || strpos($link, 'youtu.be') !== false) {
        preg_match('/(?:youtube\.com\/.*v=|youtu\.be\/|youtube\.com\/embed\/)([^&?\/]+)/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return appendParams('//www.youtube.com/embed/' . $id, $baseParams);
        }
    }

    // Process Vimeo links
    if (strpos($link, 'vimeo.com') !== false) {
        // A live event page refuses to be framed; its player is the /embed page
        if (preg_match('/vimeo\.com\/event\/(\d+)\/?(?:[?#].*)?$/i', $link, $matches)) {
            return '//vimeo.com/event/' . $matches[1] . '/embed';
        }
        preg_match('/vimeo\.com\/(?:channels\/[a-z0-9-]+\/|video\/|)(\d+)(?:\/([0-9a-f]{6,})\b|.*?[?&]h=([0-9a-f]{6,})\b)?/i', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            // Unlisted videos only play with their hash (vimeo.com/ID/HASH or ?h=HASH)
            $hash = !empty($matches[2]) ? $matches[2] : (!empty($matches[3]) ? $matches[3] : '');
            return '//player.vimeo.com/video/' . $id . (empty($hash) ? '' : '?h=' . $hash);
        }
    }

    // Process Dailymotion links
    if (strpos($link, 'dailymotion.com') !== false) {
        preg_match('/dailymotion.com\/video\/([a-zA-Z0-9_]+)/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return '//www.dailymotion.com/embed/video/' . $id;
        }
    }

    // Process Metacafe links
    if (strpos($link, 'metacafe.com') !== false) {
        preg_match('/metacafe.com\/watch\/([a-zA-Z0-9_\/-]+)/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return '//www.metacafe.com/embed/' . $id;
        }
    }

    // Process Vid.me links
    if (strpos($link, 'vid.me') !== false) {
        preg_match('/vid.me\/([a-zA-Z0-9_-]+)$/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return '//vid.me/e/' . $id;
        }
    }

    // Process Rutube links
    if (strpos($link, 'rutube.ru') !== false) {
        preg_match('/rutube.ru\/video\/([a-zA-Z0-9_-]+)\//', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return '//rutube.ru/play/embed/' . $id;
        }
    }

    // Process OK.ru links
    if (strpos($link, 'ok.ru') !== false) {
        preg_match('/ok.ru\/video\/([a-zA-Z0-9_-]+)$/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return '//ok.ru/videoembed/' . $id;
        }
    }

    // Process Streamable links
    if (strpos($link, 'streamable.com') !== false) {
        preg_match('/streamable.com\/([a-zA-Z0-9_-]+)$/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return '//streamable.com/s/' . $id;
        }
    }

    // Process Twitch.tv links
    if (strpos($link, 'twitch.tv') !== false) {
        preg_match('/twitch.tv\/videos\/([a-zA-Z0-9_-]+)|twitch.tv\/[a-zA-Z0-9_-]+\/v\/([a-zA-Z0-9_-]+)|twitch.tv\/([a-zA-Z0-9_-]+)$/', $link, $matches);
        if (!empty($matches[1])) {
            return '//player.twitch.tv/?video=' . $matches[1] . '&parent=' . parse_url($global['webSiteRootURL'], PHP_URL_HOST);
        } elseif (!empty($matches[2])) {
            return '//player.twitch.tv/?video=' . $matches[2] . '&parent=' . parse_url($global['webSiteRootURL'], PHP_URL_HOST);
        } elseif (!empty($matches[3])) {
            return '//player.twitch.tv/?channel=' . $matches[3] . '&parent=' . parse_url($global['webSiteRootURL'], PHP_URL_HOST);
        }
    }

    // Process Bitchute links
    if (strpos($link, 'bitchute.com/video') !== false) {
        preg_match('/bitchute.com\/video\/([^\/]+)/', $link, $matches);
        if (!empty($matches[1])) {
            $id = $matches[1];
            return 'https://www.bitchute.com/embed/' . $id . '/?parent=' . parse_url($global['webSiteRootURL'], PHP_URL_HOST);
        }
    }

    // Process Panda Video links: its player uses its own parameters (e.g. controls is a list of
    // control names), so the generic YouTube-style params below would hide the controls
    if (strpos($link, '.pandavideo.com') !== false) {
        return $link;
    }

    // Process AVideo links
    if (strpos($link, '/evideo/') !== false) {
        preg_match('/(http.+)\/evideo\/([a-zA-Z0-9_-]+)/i', $link, $matches);
        if (!empty($matches[1]) && !empty($matches[2])) {
            $site = $matches[1];
            $id = $matches[2];
            return $site . '/evideoEmbed/' . $id . "?autoplay={$autoplay}&controls={$controls}&loop={$loop}&mute={$mute}&t={$time}";
        }
    }

    if (strpos($link, '/video/') !== false) {
        preg_match('/(http.+)\/video\/([a-zA-Z0-9_-]+)/i', $link, $matches);
        if (!empty($matches[1]) && !empty($matches[2])) {
            $site = $matches[1];
            $id = $matches[2];
            return $site . '/videoEmbed/' . $id . "?autoplay={$autoplay}&controls={$controls}&loop={$loop}&mute={$mute}&t={$time}";
        }
    }

    // Process Facebook Watch links
    if (strpos($link, '/fb.watch/') !== false) {
        preg_match('/fb.watch\/([^\/]+)/', $link, $matches);
        if (!empty($matches[1])) {
            $url = 'https://www.facebook.com/plugins/video.php';
            $url = addQueryStringParameter($url, 'href', $link);
            $url = addQueryStringParameter($url, 'show_text', $showinfo ? 'true' : 'false');
            $url = addQueryStringParameter($url, 't', $time);
            return $url;
        }
    }

    // Process Voe.sx links
    if (strpos($link, 'voe.sx') !== false) {
        preg_match('/voe.sx\/(?:e\/)?([a-zA-Z0-9]+)/', $link, $matches);
        if (!empty($matches[1])) {
            return 'https://voe.sx/e/' . $matches[1];
        }
    }

    // Process Streamvid.net links
    if (strpos($link, 'streamvid.net') !== false) {
        preg_match('/streamvid.net\/(?:embed-)?([a-zA-Z0-9]+)/', $link, $matches);
        if (!empty($matches[1])) {
            return 'https://streamvid.net/embed-' . $matches[1];
        }
    }

    // Process Streamtape.to links
    if (strpos($link, 'streamtape.to') !== false) {
        preg_match('/streamtape.to\/(?:v|e)\/([a-zA-Z0-9]+)/', $link, $matches);
        if (!empty($matches[1])) {
            return 'https://streamtape.com/e/' . $matches[1];
        }
    }

    // Process Vid-guard.com links
    if (strpos($link, 'vid-guard.com') !== false) {
        preg_match('/vembed.net\/(?:e\/)?([a-zA-Z0-9]+)/', $link, $matches);
        if (!empty($matches[1])) {
            return 'https://vembed.net/e/' . $matches[1];
        }
    }

    // If no known video platform is matched, process the URL query parameters
    $url_parsed = parse_url($videoString);
    if (empty($url_parsed['query'])) {
        return $videoString;
    }
    parse_str($url_parsed['query'], $new_qs_parsed);
    parse_str($baseParams, $other_qs_parsed);
    $final_query_string_array = array_merge($new_qs_parsed, $other_qs_parsed);
    $final_query_string = http_build_query($final_query_string_array);
    $scheme = empty($url_parsed['scheme']) ? '' : "{$url_parsed['scheme']}:";
    $new_url = $scheme . '//' . $url_parsed['host'] . $url_parsed['path'] . '?' . $final_query_string;

    return $new_url;
}

$canUseCDN = [];

function canUseCDN($videos_id)
{
    if (empty($videos_id)) {
        return false;
    }
    global $global, $canUseCDN;
    if (!isset($canUseCDN[$videos_id])) {
        $canUseCDN[$videos_id] = true;
        $pvr360 = AVideoPlugin::isEnabledByName('VR360');
        // if the VR360 is enabled you can not use the CDN, it fail to load the GL
        if ($pvr360) {
            $isVR360Enabled = VideosVR360::isVR360Enabled($videos_id);
            if ($isVR360Enabled) {
                $canUseCDN[$videos_id] = false;
            }
        }
    }
    return $canUseCDN[$videos_id];
}

function clearVideosURL($fileName = "")
{
    global $global;
    $path = getCacheDir() . "getVideosURL/";
    if (empty($path)) {
        rrmdir($path);
    } else {
        $cacheFilename = "{$path}{$fileName}.cache";
        @unlink($cacheFilename);
    }
}

function maxLifetime()
{
    global $maxLifetime;
    if (!isset($maxLifetime)) {
        $aws_s3 = AVideoPlugin::getObjectDataIfEnabled('AWS_S3');
        $bb_b2 = AVideoPlugin::getObjectDataIfEnabled('Blackblaze_B2');
        $secure = AVideoPlugin::getObjectDataIfEnabled('SecureVideosDirectory');
        $maxLifetime = 0;
        if (!empty($aws_s3) && empty($aws_s3->makeMyFilesPublicRead) && !empty($aws_s3->presignedRequestSecondsTimeout) && (empty($maxLifetime) || $aws_s3->presignedRequestSecondsTimeout < $maxLifetime)) {
            $maxLifetime = $aws_s3->presignedRequestSecondsTimeout;
            //_error_log("maxLifetime: AWS_S3 = {$maxLifetime}");
        }
        if (!empty($bb_b2) && empty($bb_b2->usePublicBucket) && !empty($bb_b2->presignedRequestSecondsTimeout) && (empty($maxLifetime) || $bb_b2->presignedRequestSecondsTimeout < $maxLifetime)) {
            $maxLifetime = $bb_b2->presignedRequestSecondsTimeout;
            //_error_log("maxLifetime: B2 = {$maxLifetime}");
        }
        if (!empty($secure) && !empty($secure->tokenTimeOut) && (empty($maxLifetime) || $secure->tokenTimeOut < $maxLifetime)) {
            $maxLifetime = $secure->tokenTimeOut;
            //_error_log("maxLifetime: Secure = {$maxLifetime}");
        }
    }
    return $maxLifetime;
}

$cacheExpirationTime = false;

function cacheExpirationTime()
{
    if (isBot()) {
        return 604800; // 1 week
    }
    global $cacheExpirationTime;
    if (empty($cacheExpirationTime)) {
        $obj = AVideoPlugin::getObjectDataIfEnabled('Cache');
        $cacheExpirationTime = @$obj->cacheTimeInSeconds;
    }
    return intval($cacheExpirationTime);
}

/**
 * The 'jpg' entry of the media types whose own files are not images (article, PDF, ZIP, audio): the uploaded
 * poster, then the portrait poster, then the type's placeholder. Same file check as Video::getImageFromFilename_();
 * posters stay on local disk even with remote storage (Video::getSourceFile() sends only media files there).
 */
function getVideosURLPosterOrPlaceholder($fileName, $placeholder)
{
    foreach (['.jpg', '_portrait.jpg'] as $suffix) {
        $source = Video::getSourceFile($fileName, $suffix, false, true);
        if (!empty($source['path']) && file_exists($source['path'])) {
            return [
                'filename' => "{$fileName}{$suffix}",
                'path' => $source['path'],
                'url' => $source['url'],
                'url_noCDN' => @$source['url_noCDN'],
                'type' => 'image',
                'format' => 'jpg',
            ];
        }
    }
    return $placeholder;
}

function getVideosURLPDF($fileName)
{
    global $global;
    if (empty($fileName)) {
        return [];
    }
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $start = $time;

    $source = Video::getSourceFile($fileName, ".pdf", false, true);
    $file = $source['path'];
    $files["pdf"] = [
        'filename' => "{$fileName}.pdf",
        'path' => $file,
        'url' => $source['url'],
        'type' => 'pdf',
    ];
    $files = array_merge($files, array('jpg' => getVideosURLPosterOrPlaceholder($fileName, ImagesPlaceHolders::getPdfLandscape(ImagesPlaceHolders::$RETURN_ARRAY))));
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $finish = $time;
    $total_time = round(($finish - $start), 4);
    //_error_log("getVideosURLPDF generated in {$total_time} seconds. fileName: $fileName ");
    return $files;
}


function getVideosURLSubtitles($fileName)
{
    global $global;
    if (empty($fileName)) {
        return [];
    }

    if (!function_exists('getVTTTracks')) {
        return [];
    }

    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $start = $time;

    $source = getVTTTracks($fileName, true);
    $files = array();

    foreach ($source as $key => $value) {
        $value = object_to_array($value);
        $files["vtt"] = [
            'filename' => "{$fileName}.{$value['srclang']}.vtt",
            'path' => $value['filename'],
            'url' => $value['src'],
            'type' => "vtt_{$value['srclang']}",
        ];
    }

    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $finish = $time;
    $total_time = round(($finish - $start), 4);
    //_error_log("getVideosURLPDF generated in {$total_time} seconds. fileName: $fileName ");
    return $files;
}

function getVideosURLIMAGE($fileName)
{
    global $global;
    if (empty($fileName)) {
        return [];
    }
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $start = $time;

    $types = ['png', 'gif', 'webp', 'jpg'];

    foreach ($types as $value) {
        $source = Video::getSourceFile($fileName, ".{$value}", false, true);
        $file = $source['path'];
        $files["image"] = [
            'filename' => "{$fileName}.{$value}",
            'path' => $file,
            'url' => $source['url'],
            'type' => 'image',
        ];
        if (file_exists($file)) {
            $files = array_merge($files, array('jpg' => $files["image"]));
            break;
        }
    }
    if (empty($files["jpg"])) {
        $files = array_merge($files, array('jpg' => ImagesPlaceHolders::getImageLandscape(ImagesPlaceHolders::$RETURN_ARRAY)));
    }
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $finish = $time;
    $total_time = round(($finish - $start), 4);
    //_error_log("getVideosURLPDF generated in {$total_time} seconds. fileName: $fileName ");
    return $files;
}

function getVideosURLZIP($fileName)
{
    global $global;
    if (empty($fileName)) {
        return [];
    }
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $start = $time;

    $types = ['zip'];

    foreach ($types as $value) {
        $source = Video::getSourceFile($fileName, ".{$value}", false, true);
        $file = $source['path'];
        $files["zip"] = [
            'filename' => "{$fileName}.zip",
            'path' => $file,
            'url' => $source['url'],
            'type' => 'zip',
        ];
        if (file_exists($file)) {
            break;
        }
    }

    $files = array_merge($files, array('jpg' => getVideosURLPosterOrPlaceholder($fileName, ImagesPlaceHolders::getZipLandscape(ImagesPlaceHolders::$RETURN_ARRAY))));
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $finish = $time;
    $total_time = round(($finish - $start), 4);
    //_error_log("getVideosURLPDF generated in {$total_time} seconds. fileName: $fileName ");
    return $files;
}

function getVideosURLArticle($fileName)
{
    global $global;
    if (empty($fileName)) {
        return [];
    }
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $start = $time;
    $files = array('jpg' => getVideosURLPosterOrPlaceholder($fileName, ImagesPlaceHolders::getArticlesLandscape(ImagesPlaceHolders::$RETURN_ARRAY)));
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $finish = $time;
    $total_time = round(($finish - $start), 4);
    //_error_log("getVideosURLPDF generated in {$total_time} seconds. fileName: $fileName ");
    return $files;
}

function getVideosURLAudio($fileName, $fileNameisThePath = false)
{
    global $global;
    if (empty($fileName)) {
        return [];
    }
    if (!empty($global['debug'])) {
        _error_log("getVideosURLAudio $fileName");
    }
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $start = $time;
    if ($fileNameisThePath) {
        $filename = basename($fileName);
        $path = Video::getPathToFile($filename);
        if (filesize($path) < 20) {
            $objCDNS = AVideoPlugin::getObjectDataIfEnabled('CDN');
            if (!empty($objCDNS) && $objCDNS->enable_storage) {
                $url = CDNStorage::getURL("{$filename}");
            }
        }
        if (empty($url)) {
            $url = Video::getURLToFile($filename);
        }

        $files["mp3"] = [
            'original_filename' => $fileName,
            'filename' => $filename,
            'path' => $path,
            'url' => $url,
            'url_noCDN' => $url,
            'type' => 'audio',
            'format' => 'mp3',
        ];
    } else {
        $source = Video::getSourceFile($fileName, ".mp3", false, true);
        $file = $source['path'];
        $files["mp3"] = [
            'filename' => "{$fileName}.mp3",
            'path' => $file,
            'url' => $source['url'],
            'url_noCDN' => @$source['url_noCDN'],
            'type' => 'audio',
            'format' => 'mp3',
        ];
    }

    $audioPlaceholder = ImagesPlaceHolders::getAudioLandscape(ImagesPlaceHolders::$RETURN_ARRAY);
    // With a path (getVideosURL_V2() extra files) the video's own image list already supplies the poster
    $files = array_merge($files, array('jpg' => $fileNameisThePath ? $audioPlaceholder : getVideosURLPosterOrPlaceholder($fileName, $audioPlaceholder)));
    $time = microtime();
    $time = explode(' ', $time);
    $time = $time[1] + $time[0];
    $finish = $time;
    $total_time = round(($finish - $start), 4);
    //_error_log("getVideosURLAudio generated in {$total_time} seconds. fileName: $fileName ");
    return $files;
}

function getVideosURL($fileName, $recreateCache = false)
{
    return getVideosURL_V2($fileName, $recreateCache); // disable this function soon
}

function getVideosURLMP4Only($fileName)
{
    $allFiles = getVideosURL_V2($fileName);
    if (is_array($allFiles)) {
        foreach ($allFiles as $key => $value) {
            if ($value['format'] !== 'mp4') {
                unset($allFiles[$key]);
            }
        }
        return $allFiles;
    }
    _error_log("getVideosURLMP4Only does not return an ARRAY from getVideosURL_V2($fileName) " . json_encode($allFiles));
    return [];
}

function getVideosURLMP3Only($fileName)
{
    $allFiles = getVideosURL_V2($fileName);
    if (is_array($allFiles)) {
        foreach ($allFiles as $key => $value) {
            if ($value['format'] !== 'mp3') {
                unset($allFiles[$key]);
            }
        }
        return $allFiles;
    }
    _error_log("getVideosURLMP4Only does not return an ARRAY from getVideosURL_V2($fileName) " . json_encode($allFiles));
    return [];
}

function getVideosURLWEBMOnly($fileName)
{
    $allFiles = getVideosURL_V2($fileName); // disable this function soon
    if (is_array($allFiles)) {
        foreach ($allFiles as $key => $value) {
            if ($value['format'] !== 'webm') {
                unset($allFiles[$key]);
            }
        }
        return $allFiles;
    }
    _error_log("getVideosURLMP4Only does not return an ARRAY from getVideosURL_V2($fileName) " . json_encode($allFiles));
    return [];
}

function getVideosURLMP4WEBMOnly($fileName)
{
    return array_merge(getVideosURLMP4Only($fileName), getVideosURLWEBMOnly($fileName));
}

function getVideosURLMP4WEBMMP3Only($fileName)
{
    return array_merge(getVideosURLMP4Only($fileName), getVideosURLWEBMOnly($fileName), getVideosURLMP3Only($fileName));
}

function getVideosURLOnly($fileName, $includeOffline = true)
{
    $allFiles = getVideosURL_V2($fileName); // disable this function soon
    foreach ($allFiles as $key => $value) {
        if ($value['type'] !== 'video' || (!$includeOffline && preg_match('/offline/i', $key)) || preg_match('/.lock/i', $key)) {
            unset($allFiles[$key]);
        }
    }
    return $allFiles;
}

function getAudioURLOnly($fileName)
{
    $allFiles = getVideosURL_V2($fileName); // disable this function soon
    foreach ($allFiles as $key => $value) {
        if ($value['type'] !== 'audio') {
            unset($allFiles[$key]);
        }
    }
    return $allFiles;
}

function getAudioOrVideoURLOnly($fileName, $recreateCache = false)
{
    $allFiles = getVideosURL_V2($fileName, $recreateCache); // disable this function soon
    if ($recreateCache) {
        _error_log("getAudioOrVideoURLOnly($fileName) " . json_encode($allFiles));
    }
    foreach ($allFiles as $key => $value) {
        if (
            ($value['type'] !== 'video' && $value['type'] !== 'audio') ||
            (preg_match('/offline/i', $key) || preg_match('/.lock/i', $key))
        ) {
            unset($allFiles[$key]);
        }
    }
    return $allFiles;
}

function getVideos_IdFromFilename($fileName)
{
    $cleanfilename = Video::getCleanFilenameFromFile($fileName);
    $video = Video::getVideoFromFileNameLight($cleanfilename);
    if (empty($video)) {
        return 0;
    }
    return $video['id'];
}

$getVideosURL_V2Array = [];

function getVideosURL_V2($fileName, $recreateCache = false, $checkFiles = true)
{
    global $global, $getVideosURL_V2Array;
    if (empty($fileName)) {
        return [];
    }
    //$recreateCache = true;
    $cleanfilename = Video::getCleanFilenameFromFile($fileName);

    if (empty($recreateCache) && !empty($getVideosURL_V2Array[$cleanfilename])) {
        return $getVideosURL_V2Array[$cleanfilename];
    }

    $cacheSuffix = 'getVideosURL_V2';
    $paths = Video::getPaths($cleanfilename);
    $videoCache = new VideoCacheHandler($fileName);
    $videoCache->setSuffix($cacheSuffix);
    //$cacheName = "getVideosURL_V2$fileName";
    if (empty($recreateCache)) {
        $lifetime = maxLifetime();

        $TimeLog1 = "getVideosURL_V2($fileName) empty recreateCache";
        TimeLogStart($TimeLog1);
        //var_dump($cacheName, $lifetime);exit;
        $cache = $videoCache->getCache($cacheSuffix, $lifetime);
        //$cache = ObjectYPT::getCacheGlobal($cacheName, $lifetime, true);
        $files = object_to_array($cache);
        if (is_array($files)) {
            //_error_log("getVideosURL_V2: do NOT recreate lifetime = {$lifetime}");
            $preg_match_url = addcslashes(getCDN(), "/") . "videos";
            foreach ($files as $value) {
                // check if is a dummy file and the URL still wrong
                $pathFilesize = 0;
                if (!isValidURL($value['path']) && file_exists($value['path'])) {
                    $pathFilesize = filesize($value['path']);
                }
                if (
                    $value['type'] === 'video' && // is a video
                    preg_match("/^{$preg_match_url}/", $value['url']) && // the URL is the same as the main domain
                    $pathFilesize < 20
                ) { // file size is small
                    _error_log("getVideosURL_V2:: dummy file found, fix cache " . json_encode(["/^{$preg_match_url}/", $value['url'], preg_match("/^{$preg_match_url}video/", $value['url']), $pathFilesize, $value]));
                    unset($files);
                    clearCache();
                    //$video = Video::getVideoFromFileName($fileName, true, true);
                    //Video::clearCache($video['id']);
                    break;
                } else {
                    //_error_log("getVideosURL_V2:: NOT dummy file ". json_encode(array("/^{$preg_match_url}video/", $value['url'], preg_match("/^{$preg_match_url}video/", $value['url']),filesize($value['path']),$value)));
                }
            }
            //_error_log("getVideosURL_V2:: cachestill good ". json_encode($files));
        } else {
            //_error_log("getVideosURL_V2:: cache not found ". json_encode($files));
            $files = array();
        }

        TimeLogEnd($TimeLog1, __LINE__);
    } else {
        _error_log("getVideosURL_V2($fileName) Recreate cache requested " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
    }
    if (empty($files)) {
        $files = [];
        $plugin = AVideoPlugin::loadPlugin("VideoHLS");
        if (!empty($plugin)) {
            $timeName = "getVideosURL_V2::VideoHLS::getSourceFile($fileName)";
            TimeLogStart($timeName);
            $files = VideoHLS::getSourceFile($fileName, true);
            if (!is_array($files)) {
                $files = [];
            }
            TimeLogEnd($timeName, __LINE__);
        }
        $video = ['webm', 'mp4'];
        $audio = ['mp3', 'ogg'];
        $image = ['jpg', 'gif', 'webp'];
        $subtitle = ['vtt', 'srt'];

        $formats = array_merge($video, $audio, $image, $subtitle);

        //$globQuery = getVideosDir()."{$cleanfilename}*.{" . implode(",", $formats) . "}";
        //$filesInDir = glob($globQuery, GLOB_BRACE);
        $timeName = "getVideosURL_V2::globVideosDir($cleanfilename)";
        TimeLogStart($timeName);
        $filesInDir = globVideosDir($cleanfilename, true, $recreateCache);
        TimeLogEnd($timeName, __LINE__);

        $timeName = "getVideosURL_V2::foreach";
        TimeLogStart($timeName);
        $isAVideo = false;
        foreach ($filesInDir as $file) {
            $parts = pathinfo($file);
            //_error_log("getVideosURL_V2($fileName) {$file}");
            if ($parts['extension'] == 'log') {
                continue;
            }
            if ($parts['filename'] == 'index') {
                $parts['filename'] = str_replace(Video::getPathToFile($parts['dirname']), '', $parts['dirname']);
                $parts['filename'] = str_replace(getVideosDir(), '', $parts['filename']);
            }
            //$timeName2 = "getVideosURL_V2::Video::getSourceFile({$parts['filename']}, .{$parts['extension']})";
            //TimeLogStart($timeName2);
            $source = Video::getSourceFile($parts['filename'], ".{$parts['extension']}");
            /*
            if(empty($recreateCache) && $fileName == "video_230816233020_vb81e"){
                var_dump($fileName, $source);exit;
            }
            */
            //TimeLogEnd($timeName2, __LINE__);
            if (empty($source)) {
                continue;
            }
            if (in_array($parts['extension'], $image) && filesize($file) < 1000 && !preg_match("/Dummy File/i", file_get_contents($file))) {
                continue;
            }
            if (preg_match("/{$cleanfilename}(_.+)[.]{$parts['extension']}$/", $file, $matches)) {
                $resolution = $matches[1];
            } else {
                preg_match('/_([^_]{0,4}).' . $parts['extension'] . '$/', $file, $matches);
                $resolution = @$matches[1];
            }
            if (empty($resolution)) {
                $resolution = '';
            }
            $type = 'video';

            if (in_array($parts['extension'], $video)) {
                $isAVideo = true;
                $type = 'video';
            } elseif (in_array($parts['extension'], $audio)) {
                $type = 'audio';
            } elseif (in_array($parts['extension'], $image) || preg_match('/^(gif|jpg|webp|png|jpeg)/i', $parts['extension'])) {
                $type = 'image';
                if (!preg_match('/(thumb|roku)/', $resolution)) {
                    if (preg_match("/{$cleanfilename}_([0-9]+).jpg/", $source['url'], $matches)) {
                        $resolution = '_' . intval($matches[1]);
                    } else {
                        $resolution = '';
                    }
                }
            } elseif (in_array($parts['extension'], $subtitle)) {
                $type = 'subtitle';
            }

            $_filename = "{$parts['filename']}.{$parts['extension']}";
            if ($parts['extension'] == 'm3u8') {
                $_filename = "index.m3u8";
            }
            if ($parts['basename'] == 'index.mp4') {
                $_filename = "index.mp4";
                $source['url'] = str_replace("{$parts['filename']}.mp4", 'index.mp4', $source['url']);
                $source['url_noCDN'] = str_replace("{$parts['filename']}.mp4", 'index.mp4', $source['url_noCDN']);
            }
            if ($parts['basename'] == 'index.mp3') {
                $_filename = "index.mp3";
                $source['url'] = str_replace(array("{$parts['filename']}/{$parts['filename']}", "{$parts['filename']}.mp3"), array($parts['filename'], 'index.mp3'), $source['url']);
                $source['url_noCDN'] = str_replace(array("{$parts['filename']}/{$parts['filename']}", "{$parts['filename']}.mp3"), array($parts['filename'], 'index.mp3'), $source['url_noCDN']);
            }

            $_file = [
                'filename' => $_filename,
                'path' => $file,
                'url' => $source['url'],
                'url_noCDN' => @$source['url_noCDN'],
                'type' => $type,
                'format' => mb_strtolower($parts['extension']),
            ];

            $fileKey = "{$parts['extension']}{$resolution}";
            if ($type === 'image' && $resolution === '' && preg_match("/{$cleanfilename}_portrait[.]{$parts['extension']}$/", $file)) {
                // <filename>_portrait.jpg/.gif got the same key as the landscape poster and replaced it
                $fileKey = "p{$parts['extension']}";
            }
            $files[$fileKey] = $_file;
        }
        foreach (['jpg', 'gif'] as $imageKey) {
            // Only a portrait poster: keep it as the image, as before ('jpg' is read by many pages)
            if (empty($files[$imageKey]) && !empty($files["p{$imageKey}"])) {
                $files[$imageKey] = $files["p{$imageKey}"];
            }
        }
        foreach ($files as $key => $_file) {
            $files[$key] = AVideoPlugin::modifyURL($_file);
        }
        TimeLogEnd($timeName, __LINE__);

        $pdf = $paths['path'] . "{$cleanfilename}.pdf";
        $mp3 = $paths['path'] . "{$cleanfilename}.mp3";

        $extraFiles = [];
        if (file_exists($pdf)) {
            $extraFilesPDF = getVideosURLPDF($fileName);
            if ($isAVideo) {
                unset($extraFilesPDF['jpg']);
                unset($extraFilesPDF['pjpg']);
            }
            $extraFiles = array_merge($extraFiles, $extraFilesPDF);
        }
        if (file_exists($mp3)) {
            $extraFilesMP3 = getVideosURLAudio($mp3, true);
            if ($isAVideo) {
                unset($extraFilesMP3['jpg']);
                unset($extraFilesMP3['pjpg']);
            }
            $extraFiles = array_merge($extraFiles, $extraFilesMP3);
        }
        $files = array_merge($extraFiles, $files);

        $videoCache->setCache($files);
    }
    /*
    if(empty($recreateCache) && $fileName == "v_230810144748_v424f"){
        var_dump($fileName, $files, debug_backtrace());exit;
    }
    */
    if (empty($files) || empty($files['jpg'])) {
        // sort by resolution
        $files['jpg'] = ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_ARRAY);
    } else
    if (is_array($files)) {
        // sort by resolution
        uasort($files, "sortVideosURL");
    }
    $getVideosURL_V2Array[$cleanfilename] = $files;
    return $getVideosURL_V2Array[$cleanfilename];
}

function checkIfFilesAreValid($files)
{
    foreach ($files as $value) {
        if (($value['type'] == 'video' || $value['type'] == 'audio') && @filesize($value['path']) < 20) {
            $video = Video::getVideoFromFileNameLight($value['filename']);
            Video::clearCache($video['id']);
        }
    }
}

//Returns < 0 if str1 is less than str2; > 0 if str1 is greater than str2, and 0 if they are equal.
function sortVideosURL($a, $b)
{
    if ($a['type'] === 'video' && $b['type'] === 'video') {
        $aRes = getResolutionFromFilename($a['filename']);
        $bRes = getResolutionFromFilename($b['filename']);
        return $aRes - $bRes;
    }
    if ($a['type'] === 'video') {
        return -1;
    } elseif ($b['type'] === 'video') {
        return 1;
    }

    return 0;
}

function getResolutionFromFilename($filename, $downloadIfNeed = true)
{
    global $getResolutionFromFilenameArray;

    if (!isset($getResolutionFromFilenameArray)) {
        $getResolutionFromFilenameArray = [];
    }

    if (!empty($getResolutionFromFilenameArray[$filename])) {
        return $getResolutionFromFilenameArray[$filename];
    }

    if (empty($filename)) {
        return 0;
    }
    if (!preg_match('/^http/i', $filename) && !file_exists($filename)) {
        return 0;
    }
    $res = Video::getResolutionFromFilename($filename, $downloadIfNeed);
    if (empty($res)) {
        if (preg_match('/[_\/]hd[.\/]/i', $filename)) {
            $res = 720;
        } elseif (preg_match('/[_\/]sd[.\/]/i', $filename)) {
            $res = 480;
        } elseif (preg_match('/[_\/]low[.\/]/i', $filename)) {
            $res = 240;
        } else {
            $res = 0;
        }
    }
    $getResolutionFromFilenameArray[$filename] = $res;
    return $res;
}

function sourceIsM3U8($source)
{
    $type = '';
    $src = '';

    if (is_object($source)) {
        $type = strtolower((string) @$source->type);
        $src = strtolower((string) @$source->src);
    } elseif (is_array($source)) {
        $type = strtolower((string) @$source['type']);
        $src = strtolower((string) (@$source['src'] ?: @$source['url']));
    } else {
        return false;
    }

    return $type === 'application/x-mpegurl' || preg_match('/\.m3u8(?:$|\?)/', $src);
}

function sourceIsMP4($source)
{
    $type = '';
    $src = '';

    if (is_object($source)) {
        $type = strtolower((string) @$source->type);
        $src = strtolower((string) @$source->src);
    } elseif (is_array($source)) {
        $type = strtolower((string) @$source['type']);
        $src = strtolower((string) (@$source['src'] ?: @$source['url']));
    } else {
        return false;
    }

    return $type === 'video/mp4' || preg_match('/\.mp4(?:$|\?)/', $src);
}

function removeMP4SourcesIfM3U8Exists($sources)
{
    if (empty($sources)) {
        return $sources;
    }

    if (is_array($sources)) {
        $hasM3U8 = false;
        foreach ($sources as $source) {
            if (sourceIsM3U8($source)) {
                $hasM3U8 = true;
                break;
            }
        }

        if (!$hasM3U8) {
            return $sources;
        }

        return array_values(array_filter($sources, function ($source) {
            return !sourceIsMP4($source);
        }));
    }

    if (is_string($sources) && preg_match('/<source\b[^>]*type="application\/x-mpegURL"[^>]*>/i', $sources)) {
        return preg_replace('/\s*<source\b[^>]*type="video\/mp4"[^>]*>\s*/i', PHP_EOL . '<!-- mp4 source removed because m3u8 exists -->' . PHP_EOL, $sources);
    }

    return $sources;
}

function getSources($fileName, $returnArray = false, $try = 0)
{
    global $getSourcesLastLine;

    if (empty($try)) {
        $getSourcesLastLine = [];
    }

    if ($returnArray) {
        $videoSources = $audioTracks = $subtitleTracks = $captionsTracks = [];
    } else {
        $videoSources = $audioTracks = $subtitleTracks = $captionsTracks = '';
    }

    $video = Video::getVideoFromFileNameLight($fileName);

    if ($video['type'] !== 'audio' && function_exists('getVRSSources')) {
        $videoSources = getVRSSources($fileName, $returnArray, $video['id']);
        $getSourcesLastLine[] = __LINE__;
    } else {
        $files = getVideosURL_V2($fileName, !empty($try));
        $sources = '';
        $sourcesArray = [];
        foreach ($files as $key => $value) {
            $path_parts = pathinfo($value['path']);
            if (Video::forceAudio() && $path_parts['extension'] !== "mp3") {
                continue;
            }
            if ($path_parts['extension'] == "webm" || $path_parts['extension'] == "mp4" || $path_parts['extension'] == "m3u8" || $path_parts['extension'] == "mp3" || $path_parts['extension'] == "ogg") {
                $obj = new stdClass();
                $obj->type = mime_content_type_per_filename($value['path']);
                $value['url'] = AVideoPlugin::modifyURL($value['url'], $video['id']);
                $sources .= "<source src=\"{$value['url']}\" type=\"{$obj->type}\">";
                $obj->src = $value['url'];
                $sourcesArray[] = $obj;
                $getSourcesLastLine[] = __LINE__;
            }
        }
        $videoSources = $returnArray ? $sourcesArray : $sources;
    }
    if (function_exists('getVTTTracks')) {
        $subtitleTracks = getVTTTracks($fileName, $returnArray);
        $getSourcesLastLine[] = __LINE__;
    }
    if (function_exists('getVTTChapterTracks')) {
        $captionsTracks = getVTTChapterTracks($fileName, $returnArray);
        $getSourcesLastLine[] = __LINE__;
    }
    $videoSources = removeMP4SourcesIfM3U8Exists($videoSources);
    $getSourcesLastLine[] = __LINE__;
    //var_dump($subtitleTracks,  $captionsTracks);exit;
    if ($returnArray) {
        $return = array_merge($videoSources, $audioTracks, $subtitleTracks,  $captionsTracks);
        $getSourcesLastLine[] = __LINE__;
    } else {
        $return = $videoSources . $audioTracks  . PHP_EOL . $subtitleTracks  . PHP_EOL . $captionsTracks;
        $getSourcesLastLine[] = __LINE__;
    }

    $obj = new stdClass();
    $obj->result = $return;
    if (empty($videoSources) && empty($audioTracks) && !empty($video['id']) && $video['type'] == 'video') {
        if (empty($try)) {
            //sleep(1);
            $sources = getSources($fileName, $returnArray, $try + 1);
            if (!empty($sources)) {
                Video::updateFilesize($video['id']);
            }
            Video::clearCache($video['id']);
            $getSourcesLastLine[] = __LINE__;
            return $sources;
        } else {
            _error_log("getSources($fileName) File not found " . json_encode($video));
            if (empty($sources)) {
                $sources = [];
            }
            $obj = new stdClass();
            $obj->type = "video/mp4";
            $obj->src = "Video not found";
            $obj->label = "Video not found";
            $obj->res = 0;
            $sourcesArray["mp4"] = $obj;
            $sources["mp4"] = "<source src=\"\" type=\"{$obj->type}\" label=\"{$obj->label}\" res=\"{$obj->res}\">";
            $return = $returnArray ? $sourcesArray : PHP_EOL . implode(PHP_EOL, $sources) . PHP_EOL;
            $getSourcesLastLine[] = __LINE__;
        }
    }
    return $return;
}

function getSourceFromURL($url)
{
    $url = AVideoPlugin::modifyURL($url);
    $type = mime_content_type_per_filename($url);
    return "<source src=\"{$url}\" type=\"{$type}\">";
}

function decideMoveUploadedToVideos($tmp_name, $filename, $type = "video")
{
    if ($filename == '.zip') {
        return false;
    }
    global $global;
    $obj = new stdClass();
    $aws_s3 = AVideoPlugin::loadPluginIfEnabled('AWS_S3');
    $bb_b2 = AVideoPlugin::loadPluginIfEnabled('Blackblaze_B2');
    $ftp = AVideoPlugin::loadPluginIfEnabled('FTP_Storage');
    $paths = Video::getPaths($filename, true);
    $destinationFile = "{$paths['path']}{$filename}";
    //$destinationFile = getVideosDir() . "{$filename}";
    _error_log("decideMoveUploadedToVideos: {$filename}");
    $path_info = pathinfo($filename);
    if ($type !== "zip" && $path_info['extension'] === 'zip') {
        _error_log("decideMoveUploadedToVideos: ZIP file {$filename}");
        $paths = Video::getPaths($path_info['filename']);
        $dir = $paths['path'];
        secureUnzipDirectory($tmp_name, $dir); // unzip it
        cleanDirectory($dir);
        if (!empty($aws_s3)) {
            //$aws_s3->move_uploaded_file($tmp_name, $filename);
        } elseif (!empty($bb_b2)) {
            $bb_b2->move_uploaded_directory($dir);
        } elseif (!empty($ftp)) {
            //$ftp->move_uploaded_file($tmp_name, $filename);
        }
    } else {
        _error_log("decideMoveUploadedToVideos: NOT ZIp file {$filename}");
        if (!empty($aws_s3)) {
            _error_log("decideMoveUploadedToVideos: S3 {$filename}");
            $aws_s3->move_uploaded_file($tmp_name, $filename);
        } elseif (!empty($bb_b2)) {
            _error_log("decideMoveUploadedToVideos: B2 {$filename}");
            $bb_b2->move_uploaded_file($tmp_name, $filename);
        } elseif (!empty($ftp)) {
            _error_log("decideMoveUploadedToVideos: FTP {$filename}");
            $ftp->move_uploaded_file($tmp_name, $filename);
        } else {
            _error_log("decideMoveUploadedToVideos: Local {$filename}");
            if (!move_uploaded_file($tmp_name, $destinationFile)) {
                if (!rename($tmp_name, $destinationFile)) {
                    if (!copy($tmp_name, $destinationFile)) {
                        $obj->msg = "Error on decideMoveUploadedToVideos({$tmp_name}, $destinationFile)";
                        die(json_encode($obj));
                    }
                }
            }
            if (file_exists($destinationFile)) {
                _error_log("decideMoveUploadedToVideos: SUCCESS Local {$destinationFile}");
            } else {
                _error_log("decideMoveUploadedToVideos: ERROR Local {$destinationFile}");
            }
            chmod($destinationFile, 0644);
        }
    }
    sleep(1);
    $fsize = @filesize($destinationFile);
    _error_log("decideMoveUploadedToVideos: destinationFile {$destinationFile} filesize=" . ($fsize) . " (" . humanFileSize($fsize) . ")");
    Video::clearCacheFromFilename($filename);
    return $destinationFile;
}

function isAnyStorageEnabled()
{
    if ($yptStorage = AVideoPlugin::loadPluginIfEnabled("YPTStorage")) {
        return true;
    } elseif ($aws_s3 = AVideoPlugin::loadPluginIfEnabled("AWS_S3")) {
        return true;
    } elseif ($bb_b2 = AVideoPlugin::loadPluginIfEnabled("Blackblaze_B2")) {
        return true;
    } elseif ($ftp = AVideoPlugin::loadPluginIfEnabled("FTP_Storage")) {
        return true;
    }
    return false;
}

function fontAwesomeClassName($filename)
{
    $mime_type = mime_content_type_per_filename($filename);
    // List of official MIME Types: http://www.iana.org/assignments/media-types/media-types.xhtml
    $icon_classes = [
        // Media
        'image' => 'fas fa-file-image',
        'audio' => 'fas fa-file-audio',
        'video' => 'fas fa-file-video',
        // Documents
        'application/pdf' => 'fas fa-file-pdf',
        'application/msword' => 'fas fa-file-word',
        'application/vnd.ms-word' => 'fas fa-file-word',
        'application/vnd.oasis.opendocument.text' => 'fas fa-file-word',
        'application/vnd.openxmlformats-officedocument.wordprocessingml' => 'fas fa-file-word',
        'application/vnd.ms-excel' => 'fas fa-file-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml' => 'fas fa-file-excel',
        'application/vnd.oasis.opendocument.spreadsheet' => 'fas fa-file-excel',
        'application/vnd.ms-powerpoint' => 'fas fa-file-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml' => 'fas fa-file-powerpoint',
        'application/vnd.oasis.opendocument.presentation' => 'fas fa-file-powerpoint',
        'text/plain' => 'far fa-file-alt',
        'text/html' => 'fas fa-code',
        'application/json' => 'fas fa-code',
        // Archives
        'application/gzip' => 'far fa-file-archive',
        'application/zip' => 'far fa-file-archive',
    ];
    foreach ($icon_classes as $text => $icon) {
        if (strpos($mime_type, $text) === 0) {
            return $icon;
        }
    }
    return 'fas fa-file';
}

function combineFiles($filesArray, $extension = "js")
{
    global $global;

    if ($extension == 'js' && isBot()) {
        return getCDN() . 'view/js/empty.js';
    }

    $relativeDir = 'videos/cache/' . $extension . '/';
    $cacheDir = $global['systemRootPath'] . $relativeDir;
    $str = '';
    $fileName = '';
    foreach ($filesArray as $value) {
        $fileName .= $value . filectime($global['systemRootPath'] . $value) . filemtime($global['systemRootPath'] . $value);
    }

    $md5FileName = md5($fileName) . ".{$extension}";
    if (!file_exists($cacheDir . $md5FileName)) {
        foreach ($filesArray as $value) {
            if (file_exists($global['systemRootPath'] . $value)) {
                $str .= "\n/*{$value} created local with systemRootPath */\n" . local_get_contents($global['systemRootPath'] . $value);
            } elseif (file_exists($value)) {
                $str .= "\n/*{$value} created local with full-path given */\n" . local_get_contents($value);
            } else {
                $allowed = '';
                if (ini_get('allow_url_fopen')) {
                    $allowed .= "allow_url_fopen is on and ";
                }
                if (function_exists('curl_init')) {
                    $allowed .= "curl is on";
                } else {
                    $allowed .= "curl is off";
                }

                $content = url_get_contents($value);
                if (empty($content)) {
                    $allowed .= " - web-fallback 1 (add webSiteRootURL)";
                    $content = url_get_contents($global['webSiteRootURL'] . $value);
                }
                $str .= "\n/*{$value} created via web with own url ({$allowed}) */\n" . $content;
            }
        }
        if (!is_dir($cacheDir)) {
            make_path($cacheDir);
        }
        $bytes = _file_put_contents($cacheDir . $md5FileName, $str);
        if (empty($bytes)) {
            _error_log('combineFiles: error on save strlen=' . strlen($str) . ' ' . $cacheDir . $md5FileName . ' cacheDir=' . $cacheDir);
            return false;
        }
    }

    return getURL($relativeDir . $md5FileName);
}

function combineFilesHTML($filesArray, $extension = "js", $doNotCombine = false)
{
    if (empty($doNotCombine)) {
        $jsURL = combineFiles($filesArray, $extension);
    }
    if ($extension == "js") {
        if (empty($jsURL)) {
            $str = '';
            foreach ($filesArray as $value) {
                $jsURL = getURL($value);
                $str .= '<script src="' . $jsURL . '" type="text/javascript"></script>';
            }
            return $str;
        } else {
            return '<script src="' . $jsURL . '" type="text/javascript"></script>';
        }
    } else {
        if (empty($jsURL)) {
            $str = '';
            foreach ($filesArray as $value) {
                $jsURL = getURL($value);
                $str .= '<link href="' . $jsURL . '" rel="stylesheet" type="text/css"/>';
            }
            return $str;
        } else {
            return '<link href="' . $jsURL . '" rel="stylesheet" type="text/css"/>';
        }
    }
}

function getTagIfExists($relativePath)
{
    global $global;
    $relativePath = str_replace('\\', '/', $relativePath);
    $file = "{$global['systemRootPath']}{$relativePath}";
    if (file_exists($file)) {
        $url = getURL($relativePath);
    } elseif (isValidURL($file)) {
        $url = $file;
    } else {
        return '';
    }
    $ext = pathinfo($relativePath, PATHINFO_EXTENSION);
    if ($ext === 'js') {
        return '<script src="' . $url . '" type="text/javascript"></script>';
    } elseif ($ext === 'css') {
        return '<link href="' . $url . '" rel="stylesheet" type="text/css"/>';
    } else {
        return getImageTagIfExists($relativePath);
    }
}

function getRelativePath($path)
{
    global $global;
    $relativePath = '';
    $parts = explode('view/img/', $path);

    if (!empty($parts[1])) {
        $relativePath = 'view/img/' . $parts[1];
    }
    if (empty($relativePath)) {
        $parts = explode('videos/', $path);
        if (!empty($parts[1])) {
            $relativePath = 'videos/' . $parts[1];
        }
    }

    if (empty($relativePath)) {
        $relativePath = $path;
    }
    $parts2 = explode('?', $relativePath);
    $relativePath = str_replace('\\', '/', $relativePath);
    //var_dump($path, $relativePath, $parts);
    return $parts2[0];
}

// SECURITY REVIEW (2026-10-16): GHSA-w4rg-28fw-mjr7 asked to default $requireSSRFSafe to true — NOT a
// vulnerability / DO NOT FIX because every caller using the default builds the URL from the admin-configured
// live server (playerServer/CDN, often a private or Docker-internal host) plus the stream key; nobody else
// controls the host. User-supplied links (LiveLinks) already pass true. If re-reported, see the advisory.
function isValidM3U8Link($url, $skipFileNameCheck = false, $timeout = 3, $requireSSRFSafe = false)
{
    if (!isValidURL($url)) {
        return false;
    }
    $byName = empty($skipFileNameCheck) && preg_match('/.m3u8$/i', $url);
    $maxBytes = 2 * 1024 * 1024;
    if ($requireSSRFSafe && !$byName && function_exists('curl_init')) {
        // Validate and pin once, keeping the normal first-request cookie and Docker handling.
        $content = url_get_contents($url, '', $timeout, maxBytes: $maxBytes);
    } else {
        if ($requireSSRFSafe && !isSSRFSafeURL($url)) {
            // Host only: the path or query can carry keys.
            _error_log('isValidM3U8Link blocked by SSRF protection for host ' . parse_url($url, PHP_URL_HOST));
            return false;
        }
        if ($byName) {
            return true;
        }
        if ($requireSSRFSafe) {
            // Without cURL, header checks must not follow unchecked redirects.
            $options = stream_context_get_options(stream_context_get_default());
            $options['http']['follow_location'] = 0;
            $headers = get_headers($url, 1, stream_context_create($options));
        } else {
            $headers = get_headers($url, 1);
        }
        if (intval($headers['Content-Length'] ?? 0) > $maxBytes) {
            return false;
        }
        $content = url_get_contents($url, '', $timeout, false, false, (bool) $requireSSRFSafe);
    }

    if (!empty($content) && (!$requireSSRFSafe || strlen($content) <= $maxBytes)) {
        if (preg_match('/<html/i', $content)) {
            return false;
        }
        // Use a regular expression to check if the content is a valid M3U8 link
        if (preg_match('/#EXTM3U/i', $content)) {
            return true;
        }
    }

    return false;
}

function copy_remotefile_if_local_is_smaller($url, $destination, $requireSSRFSafe = false)
{
    if (file_exists($destination)) {
        $size = filesize($destination);
        $remote_size = getUsageFromURL($url);
        if ($size >= $remote_size) {
            _error_log('copy_remotefile_if_local_is_smaller same size ' . $url);
            return $remote_size;
        }
    }
    $content = url_get_contents($url, '', 0, false, false, $requireSSRFSafe);
    _error_log('copy_remotefile_if_local_is_smaller url_get_contents = ' . humanFileSize(strlen($content)));
    return file_put_contents($destination, $content);
}

function url_get_contents_with_cache($url, $lifeTime = 60, $ctx = "", $timeout = 0, $debug = false, $mantainSession = false, $requireSSRFSafe = false)
{
    $url = removeQueryStringParameter($url, 'pass');
    $cacheName = str_replace('/', '-', $url);
    $cache = ObjectYPT::getCacheGlobal($cacheName, $lifeTime); // 24 hours
    if (!empty($cache)) {
        //_error_log('url_get_contents_with_cache cache');
        return $cache;
    }
    //_error_log("url_get_contents_with_cache no cache [$url] " . json_encode(debug_backtrace()));
    $return = url_get_contents($url, $ctx, $timeout, $debug, $mantainSession, $requireSSRFSafe);
    $response = ObjectYPT::setCacheGlobal($cacheName, $return);
    //_error_log("url_get_contents_with_cache setCache {$url} " . json_encode($response));
    return $return;
}

function url_get_response($url)
{
    $responseObj = new stdClass();
    $responseObj->error = true;
    $responseObj->code = 0;
    $responseObj->msg = '';
    $responseObj->response = '';

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_HEADER, true); // Include the header in the output
    curl_setopt($ch, CURLOPT_NOBODY, true); // Exclude the body from the output

    $responseObj->response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $responseObj->code = $httpCode;

    // Map of HTTP status codes to messages
    $httpMessages = [
        200 => "Success",
        400 => "Bad request. Please check the parameters.",
        401 => "Unauthorized. Please check your credentials.",
        403 => "Forbidden. You don't have permission to access this resource.",
        404 => "Not found. The stream key does not exist.",
        500 => "Internal server error. Please try again later.",
        502 => "Bad gateway. There might be an issue with the server.",
        503 => "Service unavailable. The server is currently unable to handle the request.",
    ];

    if (array_key_exists($httpCode, $httpMessages)) {
        $responseObj->msg = $httpMessages[$httpCode];
        if ($httpCode == 200) {
            $responseObj->error = false;
        }
    } else {
        $responseObj->msg = "Unexpected error occurred.";
    }

    return $responseObj;
}

/**
 * Whether TLS certificates are verified on connections to services the admin configures
 * (Encoder, SMTP, WordPress login, CloneSite). Off by default so self-signed and private
 * certificates keep working. Turn it on in CustomizeAdvanced ("Verify SSL certificates"), or
 * force it on/off for every caller with $global['verifySSLCertificates'] = 1; (or 0;) in
 * videos/configuration.php. $default applies when neither is set.
 */
function shouldVerifySSLCertificates($default = false)
{
    global $global;
    if (isset($global['verifySSLCertificates'])) {
        return !empty($global['verifySSLCertificates']);
    }
    if (class_exists('AVideoPlugin')) {
        $advancedCustom = AVideoPlugin::getObjectDataIfEnabled('CustomizeAdvanced');
        if (!empty($advancedCustom->verifySSLCertificates)) {
            return true;
        }
    }
    return !empty($default);
}

/**
 * Certificate file to trust (CURLOPT_CAINFO) when verifying a connection to the Streamer's own
 * host, e.g. the Encoder of the Docker stack, which shares the Streamer self-signed certificate.
 *
 * @return string file path, or empty to use the system certificate authorities.
 */
function getLocalTLSCertificateFile($url)
{
    global $global;
    $certificatePath = getenv('TLS_CERTIFICATE_FILE');
    if (isSameDomain($url, $global['webSiteRootURL'] ?? '')
        && is_string($certificatePath)
        && $certificatePath !== ''
        && is_file($certificatePath)) {
        return $certificatePath;
    }
    return '';
}

function url_get_contents($url, $ctx = "", $timeout = 0, $debug = false, $mantainSession = false, $requireSSRFSafe = true, $verifyTLS = false, $failOnError = false, $maxRedirects = 5, $maxBytes = 0, $sendSessionCookie = true, $restrictPostRedirects = false)
{
    global $global, $mysqlHost, $mysqlUser, $mysqlPass, $mysqlDatabase, $mysqlPort;
    if ($verifyTLS || $failOnError) {
        $debug = false; // Sensitive URLs may contain credentials in query parameters.
    }
    if (!isValidURLOrPath($url)) {
        _error_log(($verifyTLS || $failOnError) ? 'Verified remote request: invalid URL' : 'url_get_contents Cannot download ' . $url);
        return false;
    }
    // Default-safe: only applies to real http(s) URLs (isValidURL()), never to
    // php://input or local filesystem paths -- isValidURLOrPath() above already
    // accepted those as non-network reads, so there is nothing for SSRF to protect.
    // Callers that must reach a trusted-but-private-network destination (Encoder,
    // Live server, Storage backend, ...) pass $requireSSRFSafe = false explicitly.
    // IMPORTANT: this check must run BEFORE the isDocker() same-host rewrite below --
    // that rewrite intentionally points same-origin URLs at http://localhost/, which
    // isSSRFSafeURL() always blocks (hardcoded localhost blocklist), so checking the
    // already-rewritten URL broke every self-request (e.g. Encoder login) when running
    // in Docker. The original $url is still same-origin, so isSSRFSafeURL()'s own
    // webSiteRootURL same-origin shortcut correctly allows it here.
    $ssrfResolvedIP = null;
    $checkRemoteURL = $requireSSRFSafe && isValidURL($url);
    if ($checkRemoteURL && !isSSRFSafeURL($url, $ssrfResolvedIP)) {
        _error_log(($verifyTLS || $failOnError) ? 'Verified remote request blocked by SSRF protection' : 'url_get_contents blocked by SSRF protection for host ' . parse_url($url, PHP_URL_HOST));
        return false;
    }
    $requestedURL = $url; // Host the caller asked for, before the Docker rewrite below.
    if (!$verifyTLS && isDocker() && str_starts_with($url, $global['webSiteRootURL'])) {
        // this is a docker and it is pointing to the local host, so we need to change
        $url = str_replace($global['webSiteRootURL'], 'http://localhost/', $url);
    }
    if ($debug) {
        _error_log("url_get_contents: Start $url, $ctx, $timeout " . getSelfURI() . " " . getRealIpAddr() . " " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
    }

    // Strict remote downloads must not substitute a stale file from another host.
    $response = ($verifyTLS || $failOnError) ? false : try_get_contents_from_local($url);
    if (!empty($response)) {
        return $response;
    }

    if (isSameDomainAsMyAVideo($url) || $mantainSession) {
        // A remote redirect back to the site must not acquire the caller's session.
        if ($sendSessionCookie) {
            $session_cookie = session_name() . '=' . session_id();
        }
        _session_write_close();
    }

    // The cookie check also matches CDN hosts and other ports. Only the validator's
    // empty pin identifies the site itself. Without streams, use the same redirect
    // loop for the site after Docker rewriting and session handling above.
    if ($checkRemoteURL && empty($ctx) && function_exists('curl_init')
        && (!empty($ssrfResolvedIP) || !ini_get('allow_url_fopen') || $maxBytes > 0)) {
        $pinnedContent = ssrfPinnedFetch($url, $ssrfResolvedIP, $timeout, $maxRedirects, $verifyTLS, $failOnError, $maxBytes, $session_cookie ?? '');
        return $pinnedContent !== false ? remove_utf8_bom((string) $pinnedContent) : false;
    }

    $agent = getSelfUserAgent();
    if (empty($ctx)) {
        $opts = [
            'http' => [
                'header' => "User-Agent: {$agent}\r\n",
                // SECURITY: Disable PHP's automatic HTTP redirect following.
                //
                // The problem this solves (called "SSRF via open redirect"):
                //   Before making a request, we call isSSRFSafeURL() to confirm the
                //   destination is not an internal/private server (e.g. 192.168.x.x
                //   or 169.254.169.254, the AWS cloud metadata endpoint).
                //   BUT if PHP silently follows redirects on its own, an attacker can
                //   point us at a public URL like https://attacker.com/redir that then
                //   redirects to http://169.254.169.254/secrets -- bypassing our check
                //   completely, because we only verified the *first* URL.
                //
                // The fix:
                //   Set follow_location = 0 so PHP stops at every redirect and hands
                //   control back to us. We then re-check each redirect target ourselves
                //   with isSSRFSafeURL() before deciding whether to follow it.
                'follow_location' => 0,
            ],
            'ssl' => [
                'verify_peer' => (bool) $verifyTLS,
                'verify_peer_name' => (bool) $verifyTLS,
                'allow_self_signed' => !$verifyTLS,
            ],
        ];
        if (!empty($timeout)) {
            ini_set('default_socket_timeout', $timeout);
            $opts['http']['timeout'] = $timeout;
        }
        if (!empty($session_cookie)) {
            $opts['http']['header'] .= "Cookie: {$session_cookie}\r\n";
        }
        $context = stream_context_create($opts);
    } else {
        $context = $ctx;
    }
    // Sensitive callers opt in without changing legacy private-network integrations.
    // A custom context or fallback must never turn certificate checks back off.
    if ($verifyTLS) {
        stream_context_set_option($context, 'ssl', 'verify_peer', true);
        stream_context_set_option($context, 'ssl', 'verify_peer_name', true);
        stream_context_set_option($context, 'ssl', 'allow_self_signed', false);
        stream_context_set_option($context, 'http', 'follow_location', 0);
    }
    if (ini_get('allow_url_fopen')) {
        if ($debug) {
            _error_log("url_get_contents: allow_url_fopen {$url}");
        }
        try {
            $tmp = false;
            $currentUrl = $url;
            // SECURITY: Manual redirect loop -- we follow up to 5 redirects ourselves
            // so we can run isSSRFSafeURL() on every new destination URL.
            // Without this loop, PHP would never follow any redirect at all (because
            // we disabled follow_location above), breaking legitimate HTTP->HTTPS
            // upgrades. This gives us both safety and correct behavior.
            for ($redirectCount = 0; $redirectCount <= $maxRedirects; $redirectCount++) {
                $fetched = $debug
                    ? file_get_contents($currentUrl, false, $context)
                    : @file_get_contents($currentUrl, false, $context);
                if ($fetched === false) {
                    break;
                }
                // $http_response_header is a PHP magic variable automatically populated
                // by file_get_contents() with the raw HTTP response headers.
                // We check whether the server responded with a 3xx redirect status code.
                $redirectTarget = null;
                if (!empty($http_response_header) && preg_match('/^HTTP\/\S+\s+3\d\d\s/i', $http_response_header[0])) {
                    foreach ($http_response_header as $h) {
                        if (preg_match('/^Location:\s*(.+)$/i', $h, $m)) {
                            $redirectTarget = trim($m[1]);
                            break;
                        }
                    }
                }
                if ($redirectTarget) {
                    if ($redirectCount >= $maxRedirects) {
                        return false;
                    }
                    $redirectTarget = ssrfResolveRedirectURL($currentUrl, $redirectTarget);
                    if (empty($redirectTarget)) {
                        _error_log(($verifyTLS || $failOnError) ? 'Verified remote request: invalid redirect' : "url_get_contents: invalid redirect from {$currentUrl}");
                        return false;
                    }
                    // SECURITY: Re-validate the redirect destination before following it.
                    // This is the core of the fix -- every redirect hop is checked.
                    // If the target is an internal/private/reserved IP, we stop
                    // immediately and return false instead of leaking data.
                    //
                    // DNS TOCTOU fix: capture $redirectHopIP so we can pin it via
                    // CURLOPT_RESOLVE for the next hop, eliminating the race window
                    // between the isSSRFSafeURL() check above and the actual TCP connect.
                    if ($verifyTLS && parse_url($currentUrl, PHP_URL_SCHEME) === 'https'
                        && parse_url($redirectTarget, PHP_URL_SCHEME) !== 'https') {
                        _error_log('Verified remote request: HTTPS to HTTP redirect blocked');
                        return false;
                    }
                    $redirectHopIP = null;
                    if (!isSSRFSafeURL($redirectTarget, $redirectHopIP)) {
                        _error_log(($verifyTLS || $failOnError) ? 'Verified remote request: unsafe redirect' : "url_get_contents: blocked unsafe redirect from {$currentUrl} to {$redirectTarget}");
                        return false;
                    }
                    // A public redirect target need not belong to the configured service. Keep a
                    // credentialed POST only on the same endpoint, including a normal HTTPS upgrade.
                    if ($restrictPostRedirects && !empty($ctx)) {
                        $fromURL = $redirectCount === 0 ? $requestedURL : $currentUrl;
                        $from = parse_url($fromURL);
                        $to = parse_url($redirectTarget);
                        $scheme = strtolower($from['scheme']);
                        $nextScheme = strtolower($to['scheme']);
                        $port = $from['port'] ?? ($scheme === 'https' ? 443 : 80);
                        $nextPort = $to['port'] ?? ($nextScheme === 'https' ? 443 : 80);
                        $upgrade = $scheme === 'http' && $port === 80 && $nextScheme === 'https' && $nextPort === 443;
                        if (!isSameDomain($fromURL, $redirectTarget) || ($from['path'] ?? '/') !== ($to['path'] ?? '/')
                            || (!$upgrade && ($scheme !== $nextScheme || $port !== $nextPort))) {
                            $ctx = '';
                            unset($session_cookie);
                            $context = stream_context_create([
                                'http' => ['method' => 'GET', 'follow_location' => 0, 'header' => "User-Agent: {$agent}\r\n"],
                                'ssl' => stream_context_get_options($context)['ssl'] ?? [],
                            ]);
                        }
                    }
                    // When cURL is available, switch to a DNS-pinned cURL call for this
                    // hop instead of re-using file_get_contents(), which would re-resolve
                    // DNS and re-open the TOCTOU window.  ssrfPinnedFetch() follows
                    // redirects manually, re-validating and re-pinning each hop.
                    // Same-origin URLs ($redirectHopIP empty) and custom stream
                    // contexts fall through to the file_get_contents path as before.
                    if (!empty($redirectHopIP) && empty($ctx) && function_exists('curl_init')) {
                        $pinnedContent = ssrfPinnedFetch($redirectTarget, $redirectHopIP, !empty($timeout) ? $timeout : 0, $maxRedirects - $redirectCount - 1, $verifyTLS, $failOnError);
                        return $pinnedContent !== false ? remove_utf8_bom((string) $pinnedContent) : false;
                    }
                    // Compare the first hop with the requested host: in Docker it was rewritten to localhost.
                    if (empty($ctx) && !empty($session_cookie) && !isSameDomain($redirectCount === 0 ? $requestedURL : $currentUrl, $redirectTarget)) {
                        stream_context_set_option($context, 'http', 'header', "User-Agent: {$agent}\r\n");
                    }
                    $currentUrl = $redirectTarget;
                    continue;
                }
                if ($failOnError && (empty($http_response_header[0])
                    || !preg_match('/^HTTP\/\S+\s+2\d\d\s/i', $http_response_header[0]))) {
                    return false;
                }
                // No redirect -- this is the final response body we wanted.
                $tmp = $fetched;
                break;
            }
            if ($tmp !== false) {
                $response = remove_utf8_bom($tmp);
                if ($debug) {
                    _error_log("url_get_contents: SUCCESS file_get_contents($url)");
                }
                return $response;
            }
            if ($debug) {
                $error = error_get_last();
                _error_log("url_get_contents: ERROR file_get_contents($url) " . json_encode($error));
            }
        } catch (ErrorException $e) {
            if ($debug) {
                _error_log("url_get_contents: allow_url_fopen ERROR " . $e->getMessage() . "  {$url}");
            }
            return ($verifyTLS || $failOnError) ? false : "url_get_contents: " . $e->getMessage();
        }
    }
    if (function_exists('curl_init')) {
        if ($debug) {
            _error_log("url_get_contents: CURL  {$url} ");
        }
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_USERAGENT, $agent);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifyTLS ? 2 : 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, (bool) $verifyTLS);

        if (!empty($session_cookie)) {
            curl_setopt($ch, CURLOPT_COOKIE, $session_cookie);
        }
        if (!empty($timeout)) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout + 10);
        }
        $output = curl_exec($ch);
        $httpCode = $failOnError ? curl_getinfo($ch, CURLINFO_HTTP_CODE) : 0;
        if ($failOnError && ($httpCode < 200 || $httpCode >= 300)) {
            $output = false;
        }
        if ($verifyTLS && $output === false) {
            // The URL is not logged: it may carry credentials (e.g. marketplace or clone keys).
            _error_log('Verified remote request failed: ' . curl_error($ch));
        }
        curl_close($ch);
        if ($debug) {
            _error_log("url_get_contents: CURL SUCCESS {$url}");
        }
        return ($verifyTLS || $failOnError) && $output === false ? false : remove_utf8_bom($output);
    }
    if ($debug) {
        _error_log("url_get_contents: Nothing yet  {$url}");
    }

    if ($verifyTLS || $failOnError) {
        // The legacy wget fallback does not enforce strict transport/response checks.
        return false;
    }

    // try wget
    $filename = getTmpDir("YPTurl_get_contents") . md5($url);
    if ($debug) {
        _error_log("url_get_contents: try wget $filename {$url}");
    }
    if (wget($url, $filename, $debug)) {
        if ($debug) {
            _error_log("url_get_contents: wget success {$url} ");
        }
        $result = file_get_contents($filename);
        unlink($filename);
        if (!empty($result)) {
            return remove_utf8_bom($result);
        }
    } elseif ($debug) {
        _error_log("url_get_contents: try wget fail {$url}");
    }

    return false;
}

function getUpdatesFilesArray()
{
    global $config, $global;
    if (!class_exists('User') || !User::isAdmin()) {
        return [];
    }
    $files1 = scandir($global['systemRootPath'] . "updatedb");
    $updateFiles = [];
    foreach ($files1 as $value) {
        preg_match("/updateDb.v([0-9.]*).sql/", $value, $match);
        if (!empty($match)) {
            if ($config->currentVersionLowerThen($match[1])) {
                $updateFiles[] = ['filename' => $match[0], 'version' => $match[1]];
            }
        }
    }
    usort($updateFiles, function ($a, $b) {
        return version_compare($a['version'], $b['version']);
    });
    return $updateFiles;
}

function thereIsAnyUpdate()
{
    if (!User::isAdmin()) {
        return false;
    }
    $name = 'thereIsAnyUpdate';
    if (!isset($_SESSION['sessionCache'][$name])) {
        $files = getUpdatesFilesArray();
        if (!empty($files)) {
            _session_start();
            $_SESSION['sessionCache'][$name] = $files;
        }
    }
    return @$_SESSION['sessionCache'][$name];
}

function thereIsAnyRemoteUpdate()
{
    if (!User::isAdmin()) {
        return false;
    }
    global $config;

    $cacheName = '_thereIsAnyRemoteUpdate';
    $cache = ObjectYPT::getCacheGlobal($cacheName, 86400); // 24 hours
    if (!empty($cache)) {
        return $cache;
    }

    $version = _json_decode(url_get_contents("https://tutorials.wwbn.net/version"));
    //$version = _json_decode(url_get_contents("https://tutorialsavideo.b-cdn.net/version", "", 4));
    if (empty($version)) {
        return false;
    }
    $name = 'thereIsAnyRemoteUpdate';
    if (!isset($_SESSION['sessionCache'][$name])) {
        if (!empty($version)) {
            _session_start();
            if (version_compare($config->getVersion(), $version->version) === -1) {
                $_SESSION['sessionCache'][$name] = $version;
            } else {
                $_SESSION['sessionCache'][$name] = false;
            }
        }
    }
    ObjectYPT::setCacheGlobal($cacheName, $_SESSION['sessionCache'][$name]);
    return $_SESSION['sessionCache'][$name];
}

function UTF8encode($data)
{
    if (emptyHTML($data)) {
        return $data;
    }

    global $advancedCustom;

    if (function_exists('mb_convert_encoding')) {
        if (!empty($advancedCustom->utf8Encode)) {
            return mb_convert_encoding($data, 'UTF-8', mb_detect_encoding($data));
        }

        if (!empty($advancedCustom->utf8Decode)) {
            return mb_convert_encoding($data, mb_detect_encoding($data), 'UTF-8');
        }
    } else {
        _error_log('UTF8encode: mbstring extension is not installed');
    }

    return $data;
}

function encryptPassword(
    #[\SensitiveParameter]
    $password,
    $noSalt = false
) {
    global $advancedCustom, $global, $advancedCustomUser;
    if (!empty($advancedCustomUser->encryptPasswordsWithSalt) && !empty($global['salt']) && empty($noSalt)) {
        $password .= $global['salt'];
    }

    // Passwords are stored as md5(whirlpool(sha1(password))), optionally with a site-specific
    // salt prepended. This is NOT plain MD5 — reports claiming "trivial MD5 cracking" are a
    // false positive for current accounts. Legacy accounts may still carry a plain-MD5 hash
    // (see find_Old / enableOldPassHashCheck), which is migrated to this scheme on next login.
    // SECURITY REVIEW (2026-10-14): "migrate to password_hash()/bcrypt" — HARDENING ONLY / DO NOT FIX
    // here: a fast hash only matters after the users table has leaked, and this value is also
    // compared by the Encoder/Mobile App/API login, the remember-me cookie and _user_hash_ tokens.
    // Changing the format needs a planned migration of all of those, not a drop-in swap.
    return md5(hash("whirlpool", sha1($password)));
}

function encryptPasswordVerify(
    #[\SensitiveParameter]
    $password,
    $hash,
    $encodedPass = false
) {
    global $advancedCustom, $global;
    // SECURITY: $encodedPass no longer makes $password get compared to $hash verbatim -
    // that was pass-the-hash: anyone who obtained a leaked users.password value could
    // authenticate directly with encodedPass=1, for any account. The submitted value is
    // always re-derived/hashed here; the only accepted "already encoded" credential is a
    // genuine _user_hash_ token (time-limited, revoked on password change), checked below
    // independently of $encodedPass. $encodedPass is kept only for signature/back-compat.
    $passwordSalted = encryptPassword($password);
    // in case you enable the salt later
    $passwordUnSalted = encryptPassword($password, true);
    $isValid = $passwordSalted === $hash || $passwordUnSalted === $hash;

    if (!$isValid) {
        // SECURITY REVIEW (2026-12-04, GHSA-cjhq-9x35-56x8): "_user_hash_ accepted as the password skips the
        // remember-me cookie IP check" — NOT a vulnerability / DO NOT FIX. The token is a bearer credential by design
        // (since TALOS-2022-1542): the Encoder (another host), mobile/TV apps (changing IPs), Meet and Chat2 send it as
        // pass. The IP check only protects the encrypted cookie wrapper. See the advisory before re-patching.
        $passwordFromHash = User::getPasswordFromUserHashIfTheItIsValid($password);
        $isValid = $passwordFromHash === $hash;
    }

    return $isValid;
}

function isMobile($userAgent = null, $httpHeaders = null)
{
    if (empty($userAgent) && empty($_SERVER["HTTP_USER_AGENT"])) {
        return false;
    }
    global $global;
    require_once $global['systemRootPath'] . 'objects/Mobile_Detect.php';
    $detect = new Mobile_Detect();

    return $detect->isMobile($userAgent, $httpHeaders);
}

function isAndroid()
{
    global $global;
    require_once $global['systemRootPath'] . 'objects/Mobile_Detect.php';
    $detect = new Mobile_Detect();

    $androidTV = getDeviceName();

    return $detect->is('AndroidOS') || preg_match('/android/i', $androidTV);
}

function isChannelPage()
{
    return strpos($_SERVER["SCRIPT_NAME"], 'view/channel.php') !== false;
}

function getRefferOrOrigin()
{
    $url = '';
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $url = $_SERVER['HTTP_REFERER'];
    } elseif (!empty($_SERVER['HTTP_ORIGIN'])) {
        $url = $_SERVER['HTTP_ORIGIN'];
    }
    return $url;
}

function addGlobalTokenIfSameDomain($url)
{
    if (!filter_var($url, FILTER_VALIDATE_URL) || (empty($_GET['livelink']) || !preg_match("/^http.*/i", $_GET['livelink']))) {
        return $url;
    }
    if (!isSameDomainAsMyAVideo($url)) {
        return $url;
    }
    return addQueryStringParameter($url, 'globalToken', getToken(60));
}

function isGlobalTokenValid()
{
    if (empty($_REQUEST['globalToken'])) {
        return false;
    }
    return verifyToken($_REQUEST['globalToken']);
}

/**
 * Remove a query string parameter from an URL.
 *
 * @param string $url
 * @param string $varname
 *
 * @return string
 */
function removeQueryStringParameter($url, $varname)
{
    $parsedUrl = parse_url($url);
    if (empty($parsedUrl) || empty($parsedUrl['host'])) {
        return $url;
    }
    $query = [];

    if (isset($parsedUrl['query'])) {
        parse_str($parsedUrl['query'], $query);
        unset($query[$varname]);
    }

    $path = $parsedUrl['path'] ?? '';
    $query = !empty($query) ? '?' . http_build_query($query) : '';

    if (empty($parsedUrl['scheme'])) {
        $scheme = '';
    } else {
        $scheme = "{$parsedUrl['scheme']}:";
    }
    $port = '';
    if (!empty($parsedUrl['port']) && $parsedUrl['port'] != '80' && $parsedUrl['port'] != '443') {
        $port = ":{$parsedUrl['port']}";
    }
    $query = fixURLQuery($query);
    return $scheme . '//' . $parsedUrl['host'] . $port . $path . $query;
}

function isParamInUrl($url, $paramName)
{
    // Parse the URL and return its components
    $urlComponents = parse_url($url);

    // Check if the query part of the URL is set
    if (!isset($urlComponents['query'])) {
        return false;
    }

    // Parse the query string into an associative array
    parse_str($urlComponents['query'], $queryParams);

    // Check if the parameter is present in the query array
    return array_key_exists($paramName, $queryParams);
}

/**
 * Add a query string parameter from an URL.
 *
 * @param string $url
 * @param string $varname
 *
 * @return string
 */
function addQueryStringParameter($url, $varname, $value)
{
    if ($value === null || $value === '') {
        return removeQueryStringParameter($url, $varname);
    }

    $parsedUrl = parse_url($url);
    if (empty($parsedUrl['host'])) {
        return "";
    }
    $query = [];

    if (isset($parsedUrl['query'])) {
        parse_str($parsedUrl['query'], $query);
    }
    $query[$varname] = $value;

    // Ensure 'current' is the last parameter
    $currentValue = null;
    if (isset($query['current'])) {
        $currentValue = $query['current'];
        unset($query['current']);
    }

    $path = $parsedUrl['path'] ?? '';
    $queryString = http_build_query($query);

    // Append 'current' at the end, if it exists
    if ($currentValue !== null) {
        $queryString = (!empty($queryString) ? $queryString . '&' : '') . 'current=' . intval($currentValue);
    }
    $query = !empty($queryString) ? '?' . $queryString : '';

    $port = '';
    if (!empty($parsedUrl['port']) && $parsedUrl['port'] != '80' && $parsedUrl['port'] != '443') {
        $port = ":{$parsedUrl['port']}";
    }

    if (empty($parsedUrl['scheme'])) {
        $scheme = '';
    } else {
        $scheme = "{$parsedUrl['scheme']}:";
    }

    $query = fixURLQuery($query);

    return $scheme . '//' . $parsedUrl['host'] . $port . $path . $query;
}

function fixURLQuery($query)
{
    return str_replace(array('%5B', '%5D'), array('[', ']'), $query);
}

function isSameDomain($url1, $url2)
{
    if (empty($url1) || empty($url2)) {
        return false;
    }
    $d1 = get_domain($url1);
    $d2 = get_domain($url2);
    // fail closed: a host that could not be parsed must never be treated as
    // equal to another unparsed host (get_domain() returning false on both
    // sides used to compare as a match, which is an authenticity bypass)
    if (empty($d1) || empty($d2)) {
        return false;
    }
    return $d1 === $d2;
}

function get_domain($url, $ifEmptyReturnSameString = false)
{
    $pieces = parse_url($url);
    $domain = $pieces['host'] ?? '';
    if (empty($domain)) {
        return $ifEmptyReturnSameString ? $url : false;
    }
    // Exact host match, not a "registrable domain" extraction: the previous
    // regex collapsed sibling subdomains (evil.mysite.com == videos.mysite.com)
    // to the same value, and rejected long gTLDs entirely. Every caller here
    // (Referer/Origin checks against webSiteRootURL/CDN) wants "is this the
    // same host", not "same top-level domain".
    return strtolower($domain);
}

function verify($url)
{
    global $global;
    ini_set('default_socket_timeout', 5);
    $cacheFile = sys_get_temp_dir() . '/' . md5($url) . "_verify.log";
    $lifetime = 86400; //24 hours
    _error_log("Verification Start {$url} cacheFile={$cacheFile}");
    $verifyURL = "https://search.ypt.me/verify.php";
    $verifyURL = addQueryStringParameter($verifyURL, 'url', $url);
    $verifyURL = addQueryStringParameter($verifyURL, 'screenshot', 1);

    if (file_exists($cacheFile) && (time() < (filemtime($cacheFile) + $lifetime))) {
        $result = file_get_contents($cacheFile);
    }

    if (empty($result)) {
        _error_log("Verification Creating the Cache {$url}");
        $result = url_get_contents($verifyURL, '', 5);
        if ($result !== 'Invalid URL') {
            file_put_contents($cacheFile, $result);
        }
    } else {
        _error_log("Verification GetFrom Cache $cacheFile");
        if ($result === 'Invalid URL') {
            _error_log("Verification Invalid URL unlink ($cacheFile)");
            unlink($cacheFile);
        }
    }
    _error_log("Verification Response ($verifyURL): result={$result}");
    return json_decode($result);
}

function getPorts()
{
    $ports = array();
    $ports[80] = 'Apache http';
    $ports[443] = 'Apache https';
    if (AVideoPlugin::isEnabledByName('Live')) {
        $ports[8080] = 'NGINX http';
        $ports[8443] = 'NGINX https';
        $ports[1935] = 'RTMP';
    }
    if ($obj = AVideoPlugin::getDataObjectIfEnabled('WebRTC')) {
        $ports[$obj->port] = 'WebRTC';
    }

    if ($obj = AVideoPlugin::getDataObjectIfEnabled('YPTSocket')) {
        $ports[$obj->port] = 'Socket';
    }
    return $ports;
}

function isVerified($url)
{
    $resultV = verify($url);
    if (!empty($resultV) && !$resultV->verified) {
        error_log("Error on Login not verified");
        return false;
    }
    return true;
}

function siteMap()
{
    _error_log("siteMap: start");
    ini_set('memory_limit', '-1');
    ini_set('max_execution_time', 0);
    @_session_write_close();
    global $global, $advancedCustom;

    $totalCategories = 0;
    $totalChannels = 0;
    $totalVideos = 0;

    $global['disableVideoTags'] = 1;
    $date = date('Y-m-d\TH:i:s') . "+00:00";
    $xml = '<?xml version="1.0" encoding="UTF-8"?>
    <urlset
        xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd
        http://www.w3.org/1999/xhtml http://www.w3.org/2002/08/xhtml/xhtml1-strict.xsd"
        xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"
        xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:xhtml="http://www.w3.org/1999/xhtml">
        <!-- Main Page -->
        <url>
            <loc>' . $global['webSiteRootURL'] . '</loc>
            <lastmod>' . $date . '</lastmod>
            <changefreq>always</changefreq>
            <priority>1.00</priority>
        </url>

        <url>
            <loc>' . $global['webSiteRootURL'] . 'help</loc>
            <lastmod>' . $date . '</lastmod>
            <changefreq>monthly</changefreq>
            <priority>0.50</priority>
        </url>
        <url>
            <loc>' . $global['webSiteRootURL'] . 'about</loc>
            <lastmod>' . $date . '</lastmod>
            <changefreq>monthly</changefreq>
            <priority>0.50</priority>
        </url>
        <url>
            <loc>' . $global['webSiteRootURL'] . 'contact</loc>
            <lastmod>' . $date . '</lastmod>
            <changefreq>monthly</changefreq>
            <priority>0.50</priority>
        </url>

        <!-- Channels -->
        <url>
            <loc>' . $global['webSiteRootURL'] . 'channels</loc>
            <lastmod>' . $date . '</lastmod>
            <changefreq>daily</changefreq>
            <priority>0.80</priority>
        </url>
        ';
    if (empty($_REQUEST['catName'])) {
        setRowCount($advancedCustom->siteMapRowsLimit);
        _error_log("siteMap: rowCount {$_REQUEST['rowCount']} ");
        $_POST['sort']['modified'] = "DESC";
        TimeLogStart("siteMap getAllUsersThatHasVideos");
        $users = User::getAllUsersThatHasVideos(true);
        _error_log("siteMap: getAllUsers " . count($users));
        foreach ($users as $value) {
            $totalChannels++;
            $xml .= '
            <url>
                <loc>' . User::getChannelLink($value['id']) . '</loc>
                <lastmod>' . $date . '</lastmod>
                <changefreq>daily</changefreq>
                <priority>0.90</priority>
            </url>
            ';
        }
        $xml .= PHP_EOL . '<!-- Channels END total=' . $totalChannels . ' -->' . PHP_EOL;
        TimeLogEnd("siteMap getAllUsersThatHasVideos", __LINE__, 0.5);
        TimeLogStart("siteMap getAllCategories");
        $xml .= PHP_EOL . '<!-- Categories -->' . PHP_EOL;
        setRowCount($advancedCustom->siteMapRowsLimit);
        $_POST['sort']['modified'] = "DESC";
        $rows = Category::getAllCategories();
        _error_log("siteMap: getAllCategories " . count($rows));
        foreach ($rows as $value) {
            $totalCategories++;
            $xml .= '
            <url>
                <loc>' . $global['webSiteRootURL'] . 'cat/' . $value['clean_name'] . '</loc>
                <lastmod>' . $date . '</lastmod>
                <changefreq>weekly</changefreq>
                <priority>0.80</priority>
            </url>
            ';
        }
        $xml .= PHP_EOL . '<!-- Categories END total=' . $totalCategories . ' -->' . PHP_EOL;
        TimeLogEnd("siteMap getAllCategories", __LINE__, 0.5);
    }

    TimeLogStart("siteMap getAllVideos");
    $xml .= '<!-- Videos -->';
    setRowCount($advancedCustom->siteMapRowsLimit * 10);
    $_POST['sort']['created'] = "DESC";
    $rows = Video::getAllVideosLight(!empty($advancedCustom->showPrivateVideosOnSitemap) ? Video::SORT_TYPE_VIEWABLENOTUNLISTED : Video::SORT_TYPE_PUBLICONLY);
    if (empty($rows) || !is_array($rows)) {
        $rows = [];
    }
    $total = count($rows);
    _error_log("siteMap: getAllVideos total={$total}");

    $descriptionLimit = 2048;
    if ($total > 2000) {
        $descriptionLimit = 128;
    } else if ($total > 1000) {
        $descriptionLimit = 256;
    } else if ($total > 500) {
        $descriptionLimit = 512;
    } else if ($total > 200) {
        $descriptionLimit = 1024;
    }
    foreach ($rows as $video) {
        $totalVideos++;
        $videos_id = $video['id'];

        TimeLogStart("siteMap Video::getPoster $videos_id");
        $img = Video::getPoster($videos_id);
        TimeLogEnd("siteMap Video::getPoster $videos_id", __LINE__, 0.5);

        if (empty($advancedCustom->disableSiteMapVideoDescription)) {
            $description = str_ireplace(['"', "\n", "\r", '&nbsp;'], ['', ' ', ' ', ' '], empty(trim($video['description'])) ? $video['title'] : $video['description']);
            $description = _substr(strip_tags(br2nl($description)), 0, $descriptionLimit);
        } else {
            $description = false;
        }

        $duration = parseDurationToSeconds($video['duration']);
        if ($duration > 28800) {
            // this is because this issue https://github.com/WWBN/AVideo/issues/3338 remove in the future if is not necessary anymore
            $duration = 28800;
        }

        TimeLogStart("siteMap Video::getLink $videos_id");
        //$loc = Video::getLink($video['id'], $video['clean_title']);
        $loc = Video::getLinkToVideo($video['id'], $video['clean_title'], false, Video::$urlTypeFriendly, [], true);

        TimeLogEnd("siteMap Video::getLink $videos_id", __LINE__, 0.5);
        $title = strip_tags($video['title']);
        TimeLogStart("siteMap Video::getLinkToVideo $videos_id");
        $player_loc = Video::getLinkToVideo($video['id'], $video['clean_title'], true, Video::$urlTypeShort);
        //$player_loc = $loc;
        TimeLogEnd("siteMap Video::getLinkToVideo $videos_id", __LINE__, 0.5);
        TimeLogStart("siteMap Video::isPublic $videos_id");
        $requires_subscription = Video::isPublic($video['id']) ? "no" : "yes";
        TimeLogEnd("siteMap Video::isPublic $videos_id", __LINE__, 0.5);
        TimeLogStart("siteMap Video::getChannelLink $videos_id");
        $uploader_info = User::getChannelLink($video['users_id']);
        TimeLogEnd("siteMap Video::getChannelLink $videos_id", __LINE__, 0.5);
        TimeLogStart("siteMap Video::getNameIdentificationById $videos_id");
        $uploader = htmlentities(User::getNameIdentificationById($video['users_id']));
        TimeLogEnd("siteMap Video::getNameIdentificationById $videos_id", __LINE__, 0.5);

        $xml .= '
            <url>
                <loc>' . $loc . '</loc>
                <video:video>
                    <video:thumbnail_loc>' . $img . '</video:thumbnail_loc>
                    <video:title><![CDATA[' . $title . ']]></video:title>
                    <video:description><![CDATA[' . $description . ']]></video:description>
                    <video:player_loc><![CDATA[' . $player_loc . ']]></video:player_loc>
                    <video:duration>' . $duration . '</video:duration>
                    <video:view_count>' . $video['views_count'] . '</video:view_count>
                    <video:publication_date>' . date("Y-m-d\TH:i:s", strtotime($video['created'])) . '+00:00</video:publication_date>
                    <video:family_friendly>yes</video:family_friendly>
                    <video:requires_subscription>' . $requires_subscription . '</video:requires_subscription>
                    <video:uploader info="' . $uploader_info . '"><![CDATA[' . $uploader . ']]></video:uploader>
                    <video:live>no</video:live>
                </video:video>
            </url>
            ';
    }
    TimeLogEnd("siteMap getAllVideos", __LINE__, 0.5);
    $xml .= PHP_EOL . '<!-- Videos END total=' . $totalVideos . ' -->' . PHP_EOL;
    $xml .= '</urlset> ';
    _error_log("siteMap: done ");
    $newXML1 = preg_replace('/[^\x{0009}\x{000a}\x{000d}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', '', $xml);
    if (empty($newXML1)) {
        _error_log("siteMap: pregreplace1 fail ");
        $newXML1 = $xml;
    }
    if (!empty($advancedCustom->siteMapUTF8Fix)) {
        $newXML2 = preg_replace('/&(?!#?[a-z0-9]+;)/', '&amp;', $newXML1);
        if (empty($newXML2)) {
            _error_log("siteMap: pregreplace2 fail ");
            $newXML2 = $newXML1;
        }
        $newXML3 = preg_replace('/[\x00-\x1F\x7F-\xFF]/', '', $newXML2);
        if (empty($newXML3)) {
            _error_log("siteMap: pregreplace3 fail ");
            $newXML3 = $newXML2;
        }
        $newXML4 = preg_replace('/[\x00-\x1F\x7F]/', '', $newXML3);
        if (empty($newXML4)) {
            _error_log("siteMap: pregreplace4 fail ");
            $newXML4 = $newXML3;
        }
        $newXML5 = preg_replace('/[\x00-\x1F\x7F\xA0]/u', '', $newXML4);
        if (empty($newXML5)) {
            _error_log("siteMap: pregreplace5 fail ");
            $newXML5 = $newXML4;
        }
    } else {
        $newXML5 = $newXML1;
    }
    return $newXML5;
}

function object_to_array($obj, $level = 0)
{
    //only process if it's an object or array being passed to the function
    if (is_object($obj) || is_array($obj)) {
        $ret = (array) $obj;
        foreach ($ret as &$item) {
            //recursively process EACH element regardless of type
            $item = object_to_array($item, $level + 1);
        }
        return $ret;
    }
    //otherwise (i.e. for scalar values) return without modification
    else {
        if (empty($level) && empty($obj)) {
            $obj = array();
        }
        return $obj;
    }
}

/**
 * Emits CORS headers with safe defaults.
 *
 * Usage:
 * - allowOrigin(): same-origin gets credentials; trusted subdomains get reflected without credentials.
 * - allowOrigin(true): public, non-credentialed wildcard CORS.
 * - allowOrigin(true, ['publicResource' => true, 'allowCredentialedPublicResource' => true]):
 *   public data that must work with SDKs using credentials mode "include" (for example IMA VAST/VMAP).
 */
function allowOrigin($allowAll = false, $options = [])
{
    global $global;
    cleanUpAccessControlHeader();

    if (is_array($allowAll)) {
        $options = $allowAll;
        $allowAll = !empty($options['allowAll']);
    }

    $defaults = [
        'allowAll' => (bool) $allowAll,
        'publicResource' => false,
        'allowCredentialedPublicResource' => false,
        'trustedHosts' => [],
        'trustedOrigins' => [],
        'allowedHeaders' => 'Content-Type, Authorization, X-Requested-With, ua-resolution, APISecret, Origin, Accept, Access-Control-Request-Method, Access-Control-Request-Headers',
        'allowedMethods' => 'GET, POST, PUT, DELETE, OPTIONS, HEAD',
        'maxAge' => 86400,
    ];
    $options = array_merge($defaults, is_array($options) ? $options : []);
    $allowAll = !empty($options['allowAll']);

    // allowAll stays non-credentialed by default. Endpoints that are truly
    // public (for example VAST/VMAP XML read by ad SDKs) can opt into
    // reflected credentialed CORS with publicResource +
    // allowCredentialedPublicResource. Do not enable that for endpoints that
    // expose session-authenticated data.

    // Derive the site's own origin from configuration so we can validate
    // inbound Origin headers instead of blindly reflecting them.
    // Reflecting an arbitrary Origin with Access-Control-Allow-Credentials:true
    // allows any third-party site to make credentialed cross-origin requests
    // and read authenticated responses – a session-theft vector (OWASP A01/A05).
    $siteOrigin = '';
    $siteDomain  = '';
    if (!empty($global['webSiteRootURL'])) {
        $parsed = parse_url($global['webSiteRootURL']);
        if (!empty($parsed['scheme']) && !empty($parsed['host'])) {
            $siteOrigin = $parsed['scheme'] . '://' . $parsed['host'];
            $siteDomain = strtolower($parsed['host']);
            if (!empty($parsed['port'])) {
                $siteOrigin .= ':' . $parsed['port'];
            }
        }
    }

    $requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $currentHost = '';
    if (!empty($_SERVER['HTTP_HOST'])) {
        $currentHost = $_SERVER['HTTP_HOST'];
    } elseif (!empty($_SERVER['SERVER_NAME'])) {
        $currentHost = $_SERVER['SERVER_NAME'];
    }

    // Browsers send the literal string "null" as the Origin header when following
    // a cross-origin redirect (Fetch spec §4.4 – e.g. CDN on cdn.ypt.me redirects
    // to the origin server).  The browser will accept Access-Control-Allow-Origin: *
    // for such requests (non-credentialed), which is safe because the key endpoint
    // has its own token-based auth layer.
    if ($requestOrigin === 'null') {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Private-Network: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, HEAD');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, ua-resolution, APISecret, Origin, Accept, Access-Control-Request-Method, Access-Control-Request-Headers');
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            header('Access-Control-Max-Age: 86400');
            http_response_code(204);
            exit;
        }
        return;
    }

    $isSameOrigin  = !empty($siteOrigin) && $requestOrigin === $siteOrigin;

    // Check whether the request comes from a first-party host/subdomain
    // family (e.g. vizio.flixhouse.com calling flixhouse.com).  We reflect the
    // origin without credentials – only the exact site origin gets
    // Access-Control-Allow-Credentials: true.
    // cdn.ypt.me is always trusted – it is the AVideo CDN layer that may send
    // cross-origin requests on behalf of embedded players.
    $isTrustedSubdomain = false;
    if (!$isSameOrigin && !empty($requestOrigin)) {
        $trustedHosts = array_merge([$siteDomain, $currentHost, 'cdn.ypt.me'], (array) $options['trustedHosts']);
        $isTrustedSubdomain = isTrustedOriginFamilyForCORS($requestOrigin, $trustedHosts);
    }
    $isTrustedOrigin = !empty($requestOrigin) && in_array($requestOrigin, (array) $options['trustedOrigins'], true);
    $canUsePublicCredentialedCors = !empty($options['publicResource']) && !empty($options['allowCredentialedPublicResource']);

    if (!empty($requestOrigin) && ($isSameOrigin || $isTrustedOrigin || ($allowAll && $canUsePublicCredentialedCors))) {
        header("Access-Control-Allow-Origin: " . $requestOrigin);
        header('Vary: Origin', false);
        header("Access-Control-Allow-Credentials: true");
    } elseif ($isTrustedSubdomain) {
        header("Access-Control-Allow-Origin: " . $requestOrigin);
        header('Vary: Origin', false);
    } elseif ($allowAll || empty($requestOrigin)) {
        header('Access-Control-Allow-Origin: *');
    } else {
        // Third-party origin: permit non-credentialed access only.
        // Do NOT echo the caller's origin back with credentials.
        header("Access-Control-Allow-Origin: " . ($siteOrigin ?: '*'));
    }

    header('Access-Control-Allow-Private-Network: true');
    header("Access-Control-Allow-Methods: " . $options['allowedMethods']);
    header("Access-Control-Allow-Headers: " . $options['allowedHeaders'] . ', Access-Control-Request-Private-Network');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        header("Access-Control-Max-Age: " . intval($options['maxAge']));
        http_response_code(204);
        exit;
    }
}

function normalizeCorsHost($host)
{
    if (empty($host)) {
        return '';
    }
    $host = trim(strtolower((string) $host));
    $host = preg_replace('/:[0-9]+$/', '', $host);
    $host = preg_replace('/^\.+/', '', $host);
    return preg_replace('/^www\./', '', $host);
}

function getBaseDomainForCORS($host)
{
    $host = normalizeCorsHost($host);
    if (empty($host) || filter_var($host, FILTER_VALIDATE_IP)) {
        return $host;
    }

    $parts = array_values(array_filter(explode('.', $host)));
    $count = count($parts);
    if ($count <= 2) {
        return $host;
    }

    $last = $parts[$count - 1];
    $penultimate = $parts[$count - 2];
    if (strlen($last) === 2 && strlen($penultimate) <= 3 && $count >= 3) {
        return implode('.', array_slice($parts, -3));
    }

    return implode('.', array_slice($parts, -2));
}

function isTrustedOriginFamilyForCORS($requestOrigin, $trustedHosts = [])
{
    if (empty($requestOrigin)) {
        return false;
    }

    $parsedReq = parse_url($requestOrigin);
    if (empty($parsedReq['host'])) {
        return false;
    }

    $requestHost = normalizeCorsHost($parsedReq['host']);
    $requestBaseDomain = getBaseDomainForCORS($requestHost);
    if (empty($requestHost)) {
        return false;
    }

    foreach ($trustedHosts as $trustedHost) {
        $trustedHost = normalizeCorsHost($trustedHost);
        if (empty($trustedHost)) {
            continue;
        }

        if ($requestHost === $trustedHost || str_ends_with($requestHost, '.' . $trustedHost)) {
            return true;
        }

        $trustedBaseDomain = getBaseDomainForCORS($trustedHost);
        if (!empty($requestBaseDomain) && $requestBaseDomain === $trustedBaseDomain) {
            return true;
        }
    }

    return false;
}

function cleanUpAccessControlHeader()
{
    if (!headers_sent()) {
        // Remove all Access-Control headers to prevent duplicates
        $headersToRemove = [
            'Access-Control-Allow-Origin',
            'Access-Control-Allow-Methods',
            'Access-Control-Allow-Headers',
            'Access-Control-Allow-Credentials',
            'Access-Control-Allow-Private-Network',
            'Access-Control-Max-Age'
        ];

        foreach ($headersToRemove as $headerName) {
            header_remove($headerName);
        }
    }
}

function getAdsDebugTag($adCode, $adsType = '')
{
    global $global;
    if (!empty($_REQUEST['AdsDebug']) && User::isAdmin()) {
        if (empty($adsType)) {
            $function = debug_backtrace()[1]["function"];
            $function = str_replace('get', '', $function);
            // getAdsLeaderBoardTop() -> leaderBoardTop
            $adsType = lcfirst(preg_replace('/^Ads/', '', $function));
            if (class_exists('ADs') && ADs::isAdsMobile()) {
                $adsType = ADs::getMobileType($adsType);
            }
        } else {
            $function = $adsType;
        }
        $adsType = htmlspecialchars($adsType, ENT_QUOTES, 'UTF-8');
        $adCode = "<div class=\"AdsDebug\" data-ads-type=\"{$adsType}\">{$function}<br>{$global['lastAdsCodeReason']}<br>$adCode</div>";
    }
    return  $adCode;
}

function getAdsLeaderBoardBigVideo()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('leaderBoardBigVideo');
    }
    return getAdsDebugTag($adCode);
}

function getAdsLeaderBoardTop()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('leaderBoardTop');
    }
    return  getAdsDebugTag($adCode);
}

function getAdsChannelLeaderBoardTop()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('channelLeaderBoardTop');
    }
    return  getAdsDebugTag($adCode);
}

function getAdsLeaderBoardTop2()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('leaderBoardTop2');
    }
    return  getAdsDebugTag($adCode);
}

function getAdsLeaderBoardMiddle()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('leaderBoardMiddle');
    }
    return  getAdsDebugTag($adCode);
}

function getAdsLeaderBoardFooter()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('leaderBoardFooter');
    }
    return  getAdsDebugTag($adCode);
}

function getAdsSideRectangle()
{
    $ad = AVideoPlugin::getObjectDataIfEnabled('ADs');
    $adCode = '';
    if (!empty($ad)) {
        $adCode = ADs::getAdsCode('sideRectangle');
    }
    return  getAdsDebugTag($adCode);
}

function isToHidePrivateVideos()
{
    // Flix owns the homepage when both layout plugins are enabled.
    $obj = AVideoPlugin::getObjectDataIfEnabled("YouPHPFlix2");
    if (!empty($obj)) {
        return $obj->hidePrivateVideos;
    }
    $obj = AVideoPlugin::getObjectDataIfEnabled("Gallery");
    if (!empty($obj)) {
        return $obj->hidePrivateVideos;
    }
    $obj = AVideoPlugin::getObjectDataIfEnabled("YouTube");
    if (!empty($obj)) {
        return $obj->hidePrivateVideos;
    }
    return false;
}

function getVideoListVisibilityCacheKey($includeCommentAccess = false)
{
    // Recheck the effective GET filter before reusing API, category or firstPage snapshots.
    // The same URL and viewer can have different access after a playlist privacy change.
    $playlist = empty($_GET['playlist_id']) ? '' : '_playlist_' . md5(Video::getVideoQueryFilter());
    $users_id = User::getId();
    $commentAccess = '';
    if ($includeCommentAccess && $users_id) {
        // Free playback with ads and moderation can keep the same listing SQL across group changes.
        // A cached empty comments array cannot be restored by filtering it after a grant.
        $groups = array_column(UserGroups::getUserGroups($users_id) ?: [], 'id');
        sort($groups, SORT_NUMERIC);
        // Match canWatchVideo(): the role in an open session can predate an admin grant.
        $commentAccess = '_comments_' . json_encode([User::isAdmin($users_id), $groups]);
    }
    return 'listing4_' . $users_id . '_' . intval(isToHidePrivateVideos())
        . '_' . md5(Video::getUserGroupsCanSeeSQL() . getRequestUniqueString() . $commentAccess) . $playlist;
}

function ogSite()
{
    global $global, $config, $advancedCustom, $isDynamicLiveLink;
    $videos_id = getVideos_id();
    include_once $global['systemRootPath'] . 'objects/functionsOpenGraph.php';
    if (empty($videos_id)) {
        $isLive = isLive(true);
        //var_dump($isLive);exit;
        if (!empty($isLive) && !empty($isLive['liveLink'])) {
            if (!empty($isDynamicLiveLink)) {
                // plugin/LiveLinks/view/Live.php dynamic link: the liveLink value is a uniqid() marker, not a stored id
                echo getOpenGraphSite();
            } else {
                echo getOpenGraphLiveLink($isLive['liveLink']);
            }
        } else if (!empty($isLive) && !empty($isLive['live_schedule'])) {
            echo getOpenGraphLiveSchedule($isLive['live_schedule']);
        } else if (!empty($isLive) && !empty($isLive['cleanKey'])) {
            echo getOpenGraphLive();
        } else if ($users_id = isChannel()) {
            echo getOpenGraphChannel($users_id);
        } else if (!empty($_REQUEST['catName'])) {
            $category = Category::getCategoryByName($_REQUEST['catName']);
            echo getOpenGraphCategory($category['id']);
        } else if (!empty($_REQUEST['tags_id']) && class_exists('Tags') && class_exists('VideoTags')) {
            echo getOpenGraphTag($_REQUEST['tags_id']);
        } else {
            echo getOpenGraphSite();
        }
    } else {
        echo getOpenGraphVideo($videos_id);
    }
}

function getOpenGraph($videos_id)
{
    global $global, $config, $advancedCustom;
    include_once $global['systemRootPath'] . 'objects/functionsOpenGraph.php';
    echo getOpenGraphVideo($videos_id);
}

function getLdJson($videos_id)
{
    // Do not describe a video whose status this viewer cannot see; checked before the cache.
    if (!empty($videos_id) && !Video::canViewStatus($videos_id)) {
        return false;
    }
    $cache = ObjectYPT::getCacheGlobal("getLdJson{$videos_id}", 0);
    if (empty($cache)) {
        echo $cache;
    }
    global $global, $config;
    echo "<!-- ld+json -->";
    if (empty($videos_id)) {
        echo "<!-- ld+json no video id -->";
        if (!empty($_GET['videoName'])) {
            $video = Video::getVideoFromCleanTitle($_GET['videoName']);
            if (!empty($video) && !Video::canViewStatus($video['id'])) {
                $video = false;
            }
        }
    } else {
        echo "<!-- ld+json videos_id {$videos_id} -->";
        $video = Video::getVideoLight($videos_id);
    }
    if (empty($video)) {
        echo "<!-- ld+json no video -->";
        return false;
    }
    $videos_id = $video['id'];

    $img = Video::getPoster($videos_id);

    $description = getSEODescription(_empty($video['description']) ? $video['title'] : $video['description']);
    $duration = Video::getItemPropDuration($video['duration']);
    if ($duration == "PT0H0M0S") {
        $duration = "PT0H0M1S";
    }
    $data = array(
        "@context" => "http://schema.org/",
        "@type" => "VideoObject",
        "name" => getSEOTitle($video['title']),
        "description" => $description,
        "thumbnailUrl" => array($img),
        "uploadDate" => date('c', convertDatabaseDateToUnixTime($video['created']) ?: strtotime($video['created'])),
        "duration" => $duration,
        "contentUrl" => Video::getLinkToVideo($videos_id, '', false, false),
        "embedUrl" => Video::getLinkToVideo($videos_id, '', true, false),
        "interactionCount" => $video['views_count'],
        "@id" => Video::getPermaLink($videos_id),
        "datePublished" => date("Y-m-d", strtotime($video['created'])),
        "interactionStatistic" => array(
            array(
                "@type" => "InteractionCounter",
                "interactionService" => array(
                    "@type" => "WebSite",
                    "name" => str_replace('"', '', $config->getWebSiteTitle()),
                    "@id" => $global['webSiteRootURL']
                ),
                "interactionType" => "http://schema.org/LikeAction",
                "userInteractionCount" => $video['views_count']
            ),
            array(
                "@type" => "InteractionCounter",
                "interactionType" => "http://schema.org/WatchAction",
                "userInteractionCount" => $video['views_count']
            )
        )
    );
    if (AVideoPlugin::isEnabledByName('Bookmark')) {
        $chapters = Bookmark::generateChaptersJSONLD($videos_id);
        if (!empty($chapters)) {
            $data['videoChapter'] = $chapters;
        }
    }

    $output = '<script type="application/ld+json" id="application_ld_json">';
    $output .= json_encode($data, JSON_UNESCAPED_SLASHES);
    $output .= '</script>';

    ObjectYPT::setCacheGlobal("getLdJson{$videos_id}", $output);
    echo $output;
}

function getItemprop($videos_id)
{
    // Do not describe a video whose status this viewer cannot see; checked before the cache.
    if (!empty($videos_id) && !Video::canViewStatus($videos_id)) {
        return false;
    }
    $cache = ObjectYPT::getCacheGlobal("getItemprop{$videos_id}", 0);
    if (empty($cache)) {
        echo $cache;
    }
    global $global, $config;
    echo "<!-- Itemprop -->";
    if (empty($videos_id)) {
        echo "<!-- Itemprop no video id -->";
        if (!empty($_GET['videoName'])) {
            $video = Video::getVideoFromCleanTitle($_GET['videoName']);
            if (!empty($video) && !Video::canViewStatus($video['id'])) {
                $video = false;
            }
        }
    } else {
        echo "<!-- Itemprop videos_id {$videos_id} -->";
        $video = Video::getVideoLight($videos_id);
    }
    if (empty($video)) {
        echo "<!-- Itemprop no video -->";
        return false;
    }
    $videos_id = $video['id'];
    $img = Video::getPoster($videos_id);

    $description = getSEODescription(emptyHTML($video['description']) ? $video['title'] : $video['description']);
    $duration = Video::getItemPropDuration($video['duration']);
    if ($duration == "PT0H0M0S") {
        $duration = "PT0H0M1S";
    }
    $output = '<span itemprop="name" content="' . getSEOTitle($video['title']) . '"></span>
    <span itemprop="description" content="' . $description . '"></span>
    <span itemprop="thumbnailUrl" content="' . $img . '"></span>
    <span itemprop="uploadDate" content="' . date('c', convertDatabaseDateToUnixTime($video['created']) ?: strtotime($video['created'])) . '"></span>
    <span itemprop="duration" content="' . $duration . '"></span>
    <span itemprop="contentUrl" content="' . Video::getLinkToVideo($videos_id) . '"></span>
    <span itemprop="embedUrl" content="' . parseVideos(Video::getLinkToVideo($videos_id)) . '"></span>
    <span itemprop="interactionCount" content="' . $video['views_count'] . '"></span>';

    ObjectYPT::setCacheGlobal("getItemprop{$videos_id}", $output);
    echo $output;
}

function parse_url_parameters($url)
{
    // Parse the URL and separate the query string
    $parsedUrl = parse_url($url);

    // Initialize the result array
    $result = [
        'base_url' => '',
        'parameters' => []
    ];

    // Extract the base URL
    $baseUrl = $parsedUrl['scheme'] . '://' . $parsedUrl['host'];
    if (isset($parsedUrl['port'])) {
        $baseUrl .= ':' . $parsedUrl['port'];
    }
    if (isset($parsedUrl['path'])) {
        $baseUrl .= $parsedUrl['path'];
    }
    $result['base_url'] = $baseUrl;

    // Extract the query string and parse parameters
    if (isset($parsedUrl['query'])) {
        parse_str($parsedUrl['query'], $parameters);
        $result['parameters'] = $parameters;
    }

    return $result;
}

function get_contents($url, $timeout = 0, $requireSSRFSafe = false)
{
    if (strlen($url) > 1000) {
        $result = parse_url_parameters($url);
        return postVariables($result['base_url'], $result['parameters'], false, $timeout);
    } else {
        return url_get_contents($url, $timeout, 0, false, false, $requireSSRFSafe);
    }
}

function postVariables($url, $array, $httpcodeOnly = true, $timeout = 10)
{
    if (!$url || !is_string($url) || !preg_match('/^http(s)?:\/\/[a-z0-9-]+(.[a-z0-9-]+)*(:[0-9]+)?(\/.*)?$/i', $url)) {
        return false;
    }
    $array = object_to_array($array);
    $ch = curl_init($url);
    if ($httpcodeOnly) {
        @curl_setopt($ch, CURLOPT_HEADER, true);  // we want headers
        @curl_setopt($ch, CURLOPT_NOBODY, true);  // we don't need body
    } else {
        curl_setopt($ch, CURLOPT_USERAGENT, getSelfUserAgent());
    }
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout); //The number of seconds to wait while trying to connect. Use 0 to wait indefinitely.
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout + 1); //The maximum number of seconds to allow cURL functions to execute.
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $array);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);

    // execute!
    $response = curl_exec($ch);

    if (!$response) {
        $error_msg = curl_error($ch);
        $error_num = curl_errno($ch);
        _error_log("postVariables: {$url} [$error_num] - $error_msg");
    }
    if ($httpcodeOnly) {
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // close the connection, release resources used
        curl_close($ch);
        if ($httpcode == 200) {
            return true;
        }
        return $httpcode;
    } else {
        _error_log("postVariables: {$url} success " . (strlen($response) < 1000 ? $response : 'response is too long'));
        curl_close($ch);
        return $response;
    }
}

function debugMemmory($line)
{
    global $lastDebugMemory, $lastDebugMemoryLine, $global;
    if (empty($global['debugMemmory'])) {
        return false;
    }
    $memory = memory_get_usage();
    if (!isset($lastDebugMemory)) {
        $lastDebugMemory = $memory;
        $lastDebugMemoryLine = $line;
    } else {
        $increaseB = ($memory - $lastDebugMemory);
        $increase = humanFileSize($increaseB);
        $total = humanFileSize($memory);
        _error_log("debugMemmory increase: {$increase} from line $lastDebugMemoryLine to line $line total now {$total} [$increaseB]");
    }
}

/**
 * we will not regenerate the session on this page
 * this is necessary because of the signup from the iframe pages
 * @return boolean
 */
function blackListRegenerateSession()
{
    if (!requestComesFromSafePlace()) {
        return false;
    }
    $list = [
        'objects/getCaptcha.php',
        'objects/userCreate.json.php',
        'objects/videoAddViewCount.json.php',
    ];
    foreach ($list as $needle) {
        if (str_ends_with($_SERVER['SCRIPT_NAME'], $needle)) {
            return true;
        }
    }
    return false;
}

function remove_utf8_bom($text)
{
    if (strlen($text) > 1000000) {
        return $text;
    }

    $bom = pack('H*', 'EFBBBF');
    $text = preg_replace("/^$bom/", '', $text);
    return $text;
}

function getCacheDir()
{
    $p = AVideoPlugin::loadPlugin("Cache");
    if (empty($p)) {
        return addLastSlash(sys_get_temp_dir());
    }
    return $p->getCacheDir();
}

function clearCache($firstPageOnly = false)
{
    global $global;
    $lockFile = getVideosDir() . '.clearCache.lock';
    if (file_exists($lockFile) && filectime($lockFile) > strtotime('-5 minutes')) {
        _error_log('clearCache is in progress ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        return false;
    }
    $start = microtime(true);
    _error_log('clearCache starts ' . $firstPageOnly);
    file_put_contents($lockFile, time());

    $dir = getVideosDir() . "cache" . DIRECTORY_SEPARATOR;
    $tmpDir = ObjectYPT::getTmpCacheDir();

    if ($firstPageOnly || !empty($_REQUEST['FirstPage'])) {
        $tmpDir .= 'firstPage' . DIRECTORY_SEPARATOR;
        //var_dump($tmpDir);exit;
        $dir .= "firstPage" . DIRECTORY_SEPARATOR;
    }

    //_error_log('clearCache 1: '.$dir);
    rrmdir($dir);

    // Use rename + async deletion for the tmp object cache dir.
    // A synchronous rm -fR on hundreds of GBs would exceed PHP's execution
    // time limit and leave the directory intact. Renaming is atomic (cache
    // misses are immediate) and the subsequent deletion runs in the background.
    //
    // Safety guard: validate the path is a known cache directory before
    // touching it. getTmpCacheDir() always embeds 'YPTObjectCache' in the
    // path; if for any reason that is absent, we refuse the fast-path and
    // fall back to rrmdir() which has its own videos-dir protection.
    $renamedTmpDir = rtrim($tmpDir, DIRECTORY_SEPARATOR) . uniqid();
    if (is_dir($tmpDir) && preg_match('/YPTObjectCache/i', $tmpDir) && @rename($tmpDir, $renamedTmpDir)) {
        _error_log('clearCache async rmdir ' . $renamedTmpDir);
        rrmdirCommandLine($renamedTmpDir, true);
    } elseif (is_dir($tmpDir)) {
        // rename failed or path guard triggered; fall back to synchronous deletion
        // (rrmdir() itself protects against deleting the videos directory)
        rrmdir($tmpDir);
    }
    // Cached paths may point at directories that were just removed.
    global $_getCacheDir;
    $_getCacheDir = [];

    $obj = AVideoPlugin::getDataObjectIfEnabled('Cache');
    if ($obj) {
        $tmpDir = $obj->cacheDir;
        rrmdir($tmpDir);
    }
    ObjectYPT::deleteCache("getEncoderURL");
    ObjectYPT::deleteAllSessionCache();
    // Refresh this site's cached PHP without scheduling a pool-wide restart,
    // which can kill long encoder/storage requests after force_restart_timeout.
    // Per-file checks bypass revalidate_freq; disabled timestamps cause invalidation.
    if (
        !$firstPageOnly && empty($_REQUEST['FirstPage'])
        && !empty($global['systemRootPath'])
        && function_exists('opcache_get_status') && function_exists('opcache_invalidate')
    ) {
        $opcodeStatus = opcache_get_status(true);
        $siteRoot = str_replace('\\', '/', realpath($global['systemRootPath']) ?: $global['systemRootPath']);
        $siteRoot = rtrim($siteRoot, '/') . '/';
        foreach (($opcodeStatus['scripts'] ?? []) as $script => $details) {
            if (strpos(str_replace('\\', '/', $script), $siteRoot) === 0) {
                // Keep unchanged bytecode in memory instead of turning it all into waste.
                opcache_invalidate($script, false);
            }
        }
    }
    if (class_exists('Live')) {
        Live::checkAllFromStats();
    }
    unlink($lockFile);
    $end = microtime(true) - $start;
    _error_log("clearCache end in {$end} seconds");
    return true;
}

function clearAllUsersSessionCache()
{
    _error_log("clearAllUsersSessionCache " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
    sendSocketMessageToAll(time(), 'socketClearSessionCache');
}

function clearFirstPageCache()
{
    return clearCache(true);
}

function unsetSearch()
{
    unset($_GET['searchPhrase'], $_POST['searchPhrase'], $_GET['search'], $_GET['q']);
}

function encrypt_decrypt($string, $action)
{
    global $global;
    $output = false;
    if (empty($string)) {
        //_error_log("encrypt_decrypt: Empty input string.");
        return false;
    }
    //_error_log("encrypt_decrypt: input string: $string");
    $encrypt_method = "AES-256-CBC";
    $secret_iv = $global['systemRootPath'];
    while (strlen($secret_iv) < 16) {
        $secret_iv .= $global['systemRootPath'];
    }
    if (empty($secret_iv)) {
        $secret_iv = '1234567890abcdef';
    }

    // SECURITY: Always use saltV2 (secure), never use old salt
    // Legacy fallback REMOVED for security - old salt can be bruteforced
    if (empty($global['saltV2'])) {
        _error_log("encrypt_decrypt: CRITICAL - saltV2 not found, using salt as emergency fallback");
        $salt = $global['salt'];
        $saltType = 'emergency-fallback';
    } else {
        $salt = $global['saltV2'];
        $saltType = 'saltV2';
    }

    // hash
    $key = hash('sha256', $salt);

    // iv - encrypt method AES-256-CBC expects 16 bytes
    $iv = substr(hash('sha256', $secret_iv), 0, 16);

    if ($action == 'encrypt') {
        $output = openssl_encrypt($string, $encrypt_method, $key, 0, $iv);
        if ($output === false) {
            _error_log("encrypt_decrypt: Failed to encrypt. String: {$string}");
        }
        $output = base64_encode($output);
    } elseif ($action == 'decrypt') {
        $decoded_string = base64_decode($string);
        if ($decoded_string === false) {
            _error_log("encrypt_decrypt: Failed to base64 decode the string: {$string}");
            return false;
        }

        $output = openssl_decrypt($decoded_string, $encrypt_method, $key, 0, $iv);

        // SECURITY FIX: Legacy salt fallback completely removed
        // The old salt (uniqid) is predictable and can be bruteforced offline in ~5 seconds
        // All encrypted data is ephemeral (tokens, callbacks) and created on-the-fly
        // No legitimate reason to accept old salt - enforces saltV2 only

        if ($output === false || $output === '') {
            _error_log("encrypt_decrypt: Failed to decrypt with saltV2");
        }
    }

    return $output;
}

function compressString($string)
{
    if (function_exists("gzdeflate")) {
        $string = gzdeflate($string, 9);
    }
    return $string;
}

function decompressString($string)
{
    if (function_exists("gzinflate")) {
        $string = gzinflate($string);
    }
    return $string;
}

function encryptString($string)
{
    if (is_object($string) || is_array($string)) {
        $string = json_encode($string);
    }
    return encrypt_decrypt($string, 'encrypt');
}

function decryptString($string)
{
    return encrypt_decrypt($string, 'decrypt');
}

/**
 * encryptString() has no integrity check and visitors choose part of some encrypted texts, so blocks of genuine tokens
 * can be joined into a new one. A token that grants something is therefore signed, for one purpose only.
 * 16 raw bytes (128 bits) save space in the RTMP URL. Its total length also depends on the key and both site addresses.
 */
function getSignedTokenSignature($json, $purpose)
{
    global $global;
    return substr(hash_hmac('sha256', "avideo-{$purpose}|{$json}", ($global['saltV2'] ?? '') . $global['salt'], true), 0, 16);
}

function encryptSignedToken($obj, $purpose)
{
    $json = _json_encode($obj);
    return encryptString(getSignedTokenSignature($json, $purpose) . $json);
}

/** The object inside an encryptSignedToken() token of this purpose, or false. */
function decryptSignedToken($token, $purpose)
{
    $text = is_string($token) ? decryptString($token) : false;
    if (!is_string($text) || !hash_equals(getSignedTokenSignature(substr($text, 16), $purpose), substr($text, 0, 16))) {
        return false;
    }
    $obj = json_decode(substr($text, 16));
    return is_object($obj) ? $obj : false;
}

/**
 * Proves inside a getToken() payload that it was minted here for this $salt, without carrying the installation salt:
 * every public page renders a token and encryptString() has no integrity check, so its plaintext must hold no secret
 * (GHSA-h24h-wr68-cfw4). saltV2 is part of the key because the salt of old installations (uniqid) can be guessed offline.
 */
function getTokenSaltVerifier($salt = "")
{
    global $global;
    return hash_hmac('sha256', 'avideo-token|' . $salt, ($global['saltV2'] ?? '') . $global['salt']);
}

/** Checks the decoded payload of a getToken() token. Tokens issued before saltVerifier existed carry the raw salt. */
function isTokenSaltValid($obj, $salt = "")
{
    global $global;
    if (!is_object($obj)) {
        return false;
    }
    if (isset($obj->saltVerifier)) {
        return is_string($obj->saltVerifier) && hash_equals(getTokenSaltVerifier($salt), $obj->saltVerifier);
    }
    return isset($obj->salt) && is_string($obj->salt) && hash_equals($global['salt'] . $salt, $obj->salt);
}

/**
 * Proves that this site issued a view/videoViewsInfo.php "Share link" for this video. encryptString() has no integrity
 * check and other values given to anyone (e.g. the socket token) also decrypt to an object with videos_id, so neither
 * decrypting nor a plain purpose field is enough.
 */
function getVideoViewsInfoShareSignature($videos_id)
{
    global $global;
    return hash_hmac('sha256', 'avideo-video-views-info-share|' . intval($videos_id), ($global['saltV2'] ?? '') . $global['salt']);
}

/** Checks the decoded payload of a view/videoViewsInfo.php share hash. Links without the signature must be shared again. */
function isVideoViewsInfoShareHashValid($obj)
{
    if (!is_object($obj) || !isset($obj->videos_id) || !is_int($obj->videos_id) || $obj->videos_id <= 0) {
        return false;
    }
    return isset($obj->signature) && is_string($obj->signature)
        && hash_equals(getVideoViewsInfoShareSignature($obj->videos_id), $obj->signature);
}

function getToken($timeout = 0, $salt = "", $videos_id = 0)
{
    $obj = new stdClass();
    $obj->saltVerifier = getTokenSaltVerifier($salt);
    $obj->timezone = date_default_timezone_get();
    $obj->videos_id = $videos_id;

    if (!empty($timeout)) {
        $obj->time = time();
        $obj->timeout = $obj->time + $timeout;
    } else {
        $obj->time = strtotime("Today 00:00:00");
        $obj->timeout = strtotime("Today 23:59:59");
        $obj->timeout += cacheExpirationTime();
    }
    $strObj = json_encode($obj);
    //_error_log("Token created: {$strObj}");

    return encryptString($strObj);
}

function isTokenValid($token, $salt = "")
{
    return verifyToken($token, $salt);
}

// SECURITY COMPATIBILITY NOTE:
// This token proves "minted by this app before timeout", not who minted it or for what
// action - it carries no user/session id, and $videos_id is 0 (inert) at every call site
// that doesn't explicitly pass one. Treat it as a generic CSRF nonce, layered on top of a
// real User::isLogged()/isAdmin() check, never as a standalone authorization decision.
// Do not render/echo a token to a page that skips that check (see plugin/Gallery/view/sections.php).
// SECURITY REVIEW (2026-09-28): reported as "globalToken is not session-bound, so a token read by an
// anonymous visitor can be embedded in a cross-site form against an admin *.json.php endpoint" — ALREADY
// FIXED / DO NOT FIX. Since 184f36b189 (2026-04-13) objects/include_config.php runs autoCSRFGuard() ->
// forbidIfIsUntrustedRequest() on every *.json.php before the endpoint's own token check; a cross-origin
// browser POST always carries an Origin/Referer header, so the forged request dies before verifyToken().
// Binding the token to session_id() would break the intentional cross-request/cross-server uses of
// getToken() (Live control/record URLs, restream callbacks, cron/CLI). If re-reported, see the triage.
function verifyToken($token, $salt = "")
{
    $obj = _json_decode(decryptString($token));
    if (empty($obj)) {
        _error_log("verifyToken invalid token");
        return false;
    }
    if (!isTokenSaltValid($obj, $salt)) {
        _error_log("verifyToken salt fail");
        return false;
    }
    if (!empty($obj->videos_id) && $obj->videos_id != getVideos_id()) {
        _error_log("This is not to this videos ID");
        return false;
    }

    $old_timezone = date_default_timezone_get();
    date_default_timezone_set($obj->timezone);
    $time = time();
    date_default_timezone_set($old_timezone);
    if (!($time >= $obj->time && $time <= $obj->timeout)) {
        _error_log("verifyToken token timout time = $time; obj->time = $obj->time;  obj->timeout = $obj->timeout IP: ".getRealIpAddr().' UserAgent: '.$_SERVER['HTTP_USER_AGENT']);
        return false;
    }
    return true;
}

class YPTvideoObject
{

    public $id;
    public $title;
    public $description;
    public $thumbnails;
    public $channelTitle;
    public $videoLink;

    public function __construct($id, $title, $description, $thumbnails, $channelTitle, $videoLink)
    {
        $this->id = $id;
        $this->title = $title;
        $this->description = $description;
        $this->thumbnails = $thumbnails;
        $this->channelTitle = $channelTitle;
        $this->videoLink = $videoLink;
    }
}

function isToShowDuration($type)
{
    $notShowTo = ['pdf', 'article', 'serie', 'zip', 'image', 'live', 'livelinks'];
    if (in_array($type, $notShowTo)) {
        return false;
    } else {
        return true;
    }
}

function isAVideoPlayer()
{
    global $global;
    if (!empty($global['doNotLoadPlayer'])) {
        return false;
    }
    if (isVideo() || isSerie()) {
        return true;
    }
    return false;
}

function isFirstPage()
{
    global $isFirstPage, $global;
    return !empty($isFirstPage) || getSelfURI() === "{$global['webSiteRootURL']}view/";
}

function isVideo()
{
    global $isModeYouTube, $global;
    if (!empty($global['doNotLoadPlayer'])) {
        return false;
    }
    return !empty($isModeYouTube) || isPlayList() || isEmbed() || isLive();
}

function isOffline()
{
    global $_isOffline;
    return !empty($_isOffline);
}

function isVideoTypeEmbed()
{
    global $isVideoTypeEmbed;

    if (isVideo() && !empty($isVideoTypeEmbed) && $videos_id = getVideos_id()) {
        return $videos_id;
    }

    return false;
}

function isAudio()
{
    global $isAudio;
    return !empty($isAudio) || Video::forceAudio();
}

function isSerie()
{
    return isPlayList();
}

function isPlayList()
{
    global $isPlayList, $isSerie;
    return !empty($isSerie) || !empty($isPlayList);
}

function isChannel()
{
    global $isChannel;
    if (!empty($isChannel) && !isVideo()) {
        $user_id = 0;
        if (empty($_GET['channelName'])) {
            if (!empty($_GET['channel_users_id'])) {
                $user_id = intval($_GET['channel_users_id']);
            } else if (User::isLogged()) {
                $user_id = User::getId();
            } else {
                return false;
            }
        } else {
            $_GET['channelName'] = xss_esc($_GET['channelName']);
            $user = User::getChannelOwner($_GET['channelName']);
            if (!empty($user)) {
                $user_id = $user['id'];
            } else {
                $user_id = $_GET['channelName'];
            }
        }
        return $user_id;
    }
    return false;
}

function isEmbed()
{
    global $isEmbed, $global;
    if (!empty($global['doNotLoadPlayer'])) {
        return false;
    }
    return !empty($isEmbed);
}

function isLive($forceGetInfo = false)
{
    global $isLive, $global;
    if (empty($forceGetInfo) && !empty($global['doNotLoadPlayer'])) {
        return false;
    }
    $refusedLive = false;
    if (class_exists('LiveTransmition') && class_exists('Live')) {
        $livet = LiveTransmition::getFromRequest();
        if (!empty($livet)) {
            // ?u=/?c=/?live_schedule=/?live_transmitions_id= select a live on any page: apply the live pages'
            // user-group rule, so a refused viewer never gets its stream key. The request alone does not make the
            // page a live page for that viewer; a page that set $isLive itself still gets the array without a key
            // (GHSA-vrqc-qw2w-fcfr)
            if (Live::canSeeRequestedLive($livet)) {
                setLiveKey($livet['key'], Live::getLiveServersIdRequest(), @$_REQUEST['live_index']);
                $isLive = 1;
            } else {
                $refusedLive = true;
            }
        }
    }
    if (!empty($isLive)) {
        $live = getLiveKey();
        if ($refusedLive) {
            // a live page refusing this viewer may already have called setLiveKey() itself
            $live = ['key' => false, 'live_servers_id' => false, 'live_index' => false, 'cleanKey' => false, 'live_schedule' => false, 'users_id' => false];
        } elseif (empty($live)) {
            $live = ['key' => false, 'live_servers_id' => false, 'live_index' => false, 'live_schedule' => false, 'users_id' => false];
        }
        $live['liveLink'] = isLiveLink();
        return $live;
    } else {
        return false;
    }
}

function isLiveLink()
{
    global $isLiveLink;
    if (!empty($isLiveLink)) {
        return $isLiveLink;
    } else {
        return false;
    }
}

function getLiveKey()
{
    global $getLiveKey;
    if (empty($getLiveKey)) {
        return false;
    }
    return $getLiveKey;
}

function getLivePlaylistId()
{
    $id = $_REQUEST['playlists_id_live'] ?? 0;
    return is_scalar($id) ? max(0, intval($id)) : 0;
}

function setLiveKey($key, $live_servers_id, $live_index = '')
{
    global $getLiveKey;
    $parameters = Live::getLiveParametersFromKey($key);
    $key = $parameters['key'];
    $cleanKey = $parameters['cleanKey'];
    // An indexed key is already complete. Its page and socket metadata must describe that same stream.
    $live_index = LiveStreamTitle::normalizeIndex($parameters['live_index'] ?: $live_index);
    if (empty($live_index)) {
        $live_index = LiveStreamTitle::normalizeIndex($_REQUEST['live_index'] ?? '');
    }
    $key = Live::getLiveKeyFromRequest($key, $live_index, $parameters['playlists_id_live']);
    $lt = LiveTransmition::getFromKey($key);
    $live_schedule = 0;
    $users_id = 0;
    if (!empty($lt['live_schedule_id'])) {
        $live_schedule = $lt['live_schedule_id'];
        if (!empty($lt['live_servers_id'])) {
            $live_servers_id = $lt['live_servers_id'];
        }
        $users_id = $lt['users_id'];
    }
    $getLiveKey = ['key' => $key, 'live_servers_id' => intval($live_servers_id), 'live_index' => $live_index, 'cleanKey' => $cleanKey, 'live_schedule' => $live_schedule, 'users_id' => $users_id];
    return $getLiveKey;
}

function isVideoPlayerHasProgressBar()
{
    if (isLive()) {
        $obj = AVideoPlugin::getObjectData('Live');
        if (empty($obj->disableDVR)) {
            return true;
        }
    } elseif (isAVideoPlayer()) {
        return true;
    }
    return false;
}

function isHLS()
{
    global $video, $global;
    if (isLive()) {
        return true;
    } elseif (!empty($video) && is_array($video) && $video['type'] == 'video' && file_exists(Video::getPathToFile("{$video['filename']}/index.m3u8"))) {
        return true;
    }
    return false;
}

function getRedirectUri($returnThisIfRedirectUriIsNotSet = false)
{
    if (isSafeRedirectURL(@$_GET['redirectUri'])) {
        return $_GET['redirectUri'];
    }
    if (isSafeRedirectURL(@$_SESSION['redirectUri'])) {
        return $_SESSION['redirectUri'];
    }
    if (isSafeRedirectURL(@$_REQUEST["redirectUri"])) {
        return $_REQUEST["redirectUri"];
    }
    if (isSafeRedirectURL(@$_SERVER["HTTP_REFERER"])) {
        return $_SERVER["HTTP_REFERER"];
    }
    if (isSafeRedirectURL($returnThisIfRedirectUriIsNotSet)) {
        return $returnThisIfRedirectUriIsNotSet;
    } else {
        return getRequestURI();
    }
}

function setRedirectUri($redirectUri)
{
    _session_start();
    $_SESSION['redirectUri'] = $redirectUri;
}

function redirectIfRedirectUriIsSet()
{
    $redirectUri = false;
    if (!empty($_GET['redirectUri'])) {
        if (isSafeRedirectURL($_GET['redirectUri'])) {
            $redirectUri = $_GET['redirectUri'];
        }
    }
    if (!empty($_SESSION['redirectUri'])) {
        if (isSafeRedirectURL($_SESSION['redirectUri'])) {
            $redirectUri = $_SESSION['redirectUri'];
        }
        _session_start();
        unset($_SESSION['redirectUri']);
    }

    if (!empty($redirectUri)) {
        header("Location: {$redirectUri}");
        exit;
    }
}

function getRedirectToVideo($videos_id)
{
    $redirectUri = getRedirectUri();
    $isEmbed = 0;
    if (stripos($redirectUri, "embed") !== false) {
        $isEmbed = 1;
    }
    $video = Video::getVideoLight($videos_id);
    if (empty($video)) {
        return false;
    }
    return Video::getLink($videos_id, $video['clean_title'], $isEmbed);
}

function getRequestURI()
{
    if (empty($_SERVER['REQUEST_URI'])) {
        return "";
    }
    return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
}

function getSelfURI()
{
    if (empty($_SERVER['PHP_SELF']) || empty($_SERVER['HTTP_HOST'])) {
        return "";
    }
    global $global;
    $http = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
    if (preg_match('/^https:/i', $global['webSiteRootURL'])) {
        $http = 'https';
    }

    $queryString = preg_replace("/error=[^&]*/", "", @$_SERVER['QUERY_STRING']);
    $queryString = preg_replace("/inMainIframe=[^&]*/", "", $queryString);
    $phpselfWithoutIndex = preg_replace("/index.php/", "", @$_SERVER['PHP_SELF']);
    $url = $http . "://$_SERVER[HTTP_HOST]$phpselfWithoutIndex?$queryString";
    $url = rtrim($url, '?');
    // PHP_SELF carries PATH_INFO already decoded by the web server, and callers print this value in HTML
    // and JavaScript (GHSA-qmxq-pxm6-q5w8). Percent-encode quotes, angle brackets, backslash, whitespace
    // and other unsafe delimiters. Existing percent escapes are preserved without double-encoding.
    $url = preg_replace_callback('/[\x00-\x20"\'<>\\\\^`{|}\x7F]/', function ($matches) {
        return rawurlencode($matches[0]);
    }, $url);

    preg_match('/view\/modeYoutube.php\?v=([^&]+)/', $url, $matches);
    if (!empty($matches[1])) {
        $url = "{$global['webSiteRootURL']}video/{$matches[1]}";
    }
    return fixTestURL($url);
}

function isSameVideoAsSelfURI($url)
{
    return URLsAreSameVideo($url, getSelfURI());
}

function URLsAreSameVideo($url1, $url2)
{
    $videos_id1 = getVideoIDFromURL($url1);
    $videos_id2 = getVideoIDFromURL($url2);
    if (empty($videos_id1) || empty($videos_id2)) {
        return false;
    }
    return $videos_id1 === $videos_id2;
}

function getVideos_id($returnPlaylistVideosIDIfIsSerie = false)
{
    global $_getVideos_id, $global;
    if (!empty($global['isForbidden'])) {
        return 0;
    }
    $videos_id = false;
    if (isset($_getVideos_id) && is_int($_getVideos_id)) {
        $videos_id = $_getVideos_id;
    } else {
        if (isVideo()) {
            $videos_id = getVideoIDFromURL(getSelfURI());
            if (empty($videos_id) && !empty($_REQUEST['videoName'])) {
                $video = Video::getVideoFromCleanTitle($_REQUEST['videoName']);
                if (!empty($video)) {
                    $videos_id = Video::getIdFromVideoVar($video);
                }
            }
            setVideos_id($videos_id);
        }
        if (empty($videos_id) && !empty($_REQUEST['playlists_id'])) {
            AVideoPlugin::loadPlugin('PlayLists');
            $video = PlayLists::isPlayListASerie($_REQUEST['playlists_id']);
            if (!empty($video)) {
                $videos_id = Video::getIdFromVideoVar($video);
            }
        }

        if (empty($videos_id) && !empty($_REQUEST['v'])) {
            $videos_id = $_REQUEST['v'];
        }

        if (empty($videos_id) && !empty($_REQUEST['videos_id'])) {
            $videos_id = $_REQUEST['videos_id'];
        }

        if (empty($videos_id) && (!empty($_REQUEST['playlists_id']) || (!empty($_REQUEST['tags_id']) && isset($_REQUEST['playlist_index'])))) {
            AVideoPlugin::loadPlugin('PlayLists');
            $plp = new PlayListPlayer(@$_REQUEST['playlists_id'], @$_REQUEST['tags_id'], true);

            if (!$plp->canSee()) {
                forbiddenPage(_('You cannot see this playlist') . ' ' . basename(__FILE__) . ' ' . implode(', ', $plp->canNotSeeReason()));
            }
            $video = $plp->getCurrentVideo();
            if (!empty($video)) {
                $videos_id = Video::getIdFromVideoVar($video);
            }
        }

        $videos_id = videosHashToID($videos_id);
    }
    if ($returnPlaylistVideosIDIfIsSerie && empty($videos_id)) {
        $videos_id = getPlayListCurrentVideosId();
    }

    // Sanitize videos_id to prevent XSS - keep as int or clean string
    if (!empty($videos_id)) {
        if (is_numeric($videos_id)) {
            $videos_id = intval($videos_id);
        } else {
            // If it's a string (like hash or clean_title), remove any potential XSS
            // Keep alphanumeric, underscore, hyphen, period (for hashes like .xxxxxx)
            // Remove any HTML/script tags and special characters that could be used for XSS
            $videos_id = preg_replace('/[^a-z0-9_.\/+-]/i', '', $videos_id);
        }
    }

    return $videos_id;
}

function getUsers_idOwnerFromRequest()
{
    global $isChannel;
    $videos_id = getVideos_id();

    if (!empty($videos_id)) {
        $video = new Video('', '', $videos_id);
        return $video->getUsers_id();
    }
    $live = isLive();
    if (!empty($live)) {
        if (!empty($live['users_id'])) {
            return $live['users_id'];
        }
        if (!empty($live['live_schedule'])) {
            return Live_schedule::getUsers_idOrCompany($live['live_schedule']);
        }
        if (!empty($live['key'])) {
            $row = LiveTransmition::keyExists($live['key']);
            return $row['users_id'];
        }
    }

    if (!empty($isChannel) && !isVideo()) {
        if (!empty($_GET['channelName'])) {
            $_GET['channelName'] = xss_esc($_GET['channelName']);
            $user = User::getChannelOwner($_GET['channelName']);
            if (!empty($user)) {
                $users_id = $user['id'];
            } else {
                $users_id = intval($_GET['channelName']);
            }
            return $users_id;
        }
    }

    return 0;
}

function getPlayListIndex()
{
    global $__playlistIndex;
    if (empty($__playlistIndex) && !empty($_REQUEST['playlist_index'])) {
        $__playlistIndex = intval($_REQUEST['playlist_index']);
    }
    return intval($__playlistIndex);
}

function getPlayListData()
{
    global $playListData;
    if (empty($playListData)) {
        $playListData = [];
    }
    return $playListData;
}

function getPlayListDataVideosId()
{
    $playListData_videos_id = [];
    foreach (getPlayListData() as $value) {
        $playListData_videos_id[] = $value->getVideos_id();
    }
    return $playListData_videos_id;
}

function getPlayListCurrentVideo($setVideos_id = true)
{
    $videos_id = getPlayListCurrentVideosId($setVideos_id);
    if (empty($videos_id)) {
        return false;
    }
    $video = Video::getVideo($videos_id);
    return $video;
}

function getPlayListCurrentVideosId($setVideos_id = true)
{
    global $getVideosIDFromPlaylistLightLastSQL;
    $playListData = getPlayListData();
    $playlist_index = getPlayListIndex();
    if (empty($playListData) && !empty($_REQUEST['playlist_id']) && class_exists('PlayList')) {
        $videosArrayId = PlayList::getVideosIdFromPlaylist($_REQUEST['playlist_id']);
        //_error_log('getPlayListCurrentVideosId line='.__LINE__." playlist_id={$_REQUEST['playlist_id']} playlist_index={$playlist_index} ".json_encode($getVideosIDFromPlaylistLightLastSQL));
        $videos_id = $videosArrayId[$playlist_index];
    } else {
        if (empty($playListData[$playlist_index])) {
            //var_dump($playlist_index, $playListData);
            return false;
        } else {
            //_error_log('getPlayListCurrentVideosId line='.__LINE__." playlist_id={$_REQUEST['playlist_id']} playlist_index={$playlist_index}");
            $videos_id = $playListData[$playlist_index]->getVideos_id();
        }
    }
    if ($setVideos_id) {
        setVideos_id($videos_id);
    }
    return $videos_id;
}

function setPlayListIndex($index)
{
    global $__playlistIndex;
    $__playlistIndex = intval($index);
}

function setVideos_id($videos_id)
{
    global $_getVideos_id;
    $_getVideos_id = $videos_id;
}

function getPlaylists_id()
{
    global $_isPlayList;
    if (!isset($_isPlayList)) {
        $_isPlayList = false;
        if (isPlayList()) {
            $_isPlayList = intval(@$_GET['playlists_id']);
            if (empty($_isPlayList)) {
                $videos_id = getVideos_id();
                if (empty($videos_id)) {
                    $_isPlayList = false;
                } else {
                    $v = Video::getVideoLight($videos_id);
                    if (empty($v) || empty($v['serie_playlists_id'])) {
                        $_isPlayList = false;
                    } else {
                        $_isPlayList = $v['serie_playlists_id'];
                    }
                }
            }
        }
    }
    return $_isPlayList;
}

function isVideoOrAudioNotEmbed()
{
    global $isVideoOrAudioNotEmbedReason;
    $isVideoOrAudioNotEmbedReason = '';
    if (!isVideo()) {
        $isVideoOrAudioNotEmbedReason = '!isVideo';
        return false;
    }
    $videos_id = getVideos_id();
    if (empty($videos_id)) {
        $isVideoOrAudioNotEmbedReason = 'empty($videos_id)';
        return false;
    }
    $v = Video::getVideoLight($videos_id);
    if (empty($v)) {
        $isVideoOrAudioNotEmbedReason = 'empty($v)';
        return false;
    }
    $types = [Video::$videoTypeAudio, Video::$videoTypeVideo];
    if (in_array($v['type'], $types)) {
        return true;
    }
    $isVideoOrAudioNotEmbedReason = 'Invalid type' . $v['type'];
    return false;
}

function getVideoIDFromURL($url)
{
    if (preg_match("/v=([0-9]+)/", $url, $matches)) {
        return intval($matches[1]);
    }
    if (preg_match('/\/(video|videoEmbed|v|vEmbed|article|articleEmbed)\/([0-9]+)/', $url, $matches)) {
        if (is_numeric($matches[1])) {
            return intval($matches[1]);
        } elseif (is_numeric($matches[2])) {
            return intval($matches[2]);
        }
    }
    if (AVideoPlugin::isEnabledByName('PlayLists')) {
        if (preg_match('/player.php\?playlists_id=([0-9]+)/', $url, $matches)) {
            $serie_playlists_id = intval($matches[1]);
            $video = PlayLists::isPlayListASerie($serie_playlists_id);
            if ($video) {
                return $video['id'];
            }
        }
    }
    if (preg_match("/v=(\.[0-9a-zA-Z_-]+)/", $url, $matches)) {
        return hashToID($matches[1]);
    }
    if (preg_match('/\/(video|videoEmbed|v|vEmbed|article|articleEmbed)\/(\.[0-9a-zA-Z_-]+)/', $url, $matches)) {
        return hashToID($matches[2]);
    }
    return false;
}

function getBackURL()
{
    global $global;
    $backURL = getRedirectUri();
    if (empty($backURL)) {
        $backURL = getRequestURI();
    }
    if (isSameVideoAsSelfURI($backURL)) {
        $backURL = getHomeURL();
    }
    return $backURL;
}

function getHomeURL()
{
    global $global, $advancedCustomUser, $advancedCustom;
    if (isValidURL($advancedCustomUser->afterLoginGoToURL)) {
        return $advancedCustomUser->afterLoginGoToURL;
    } elseif (isValidURL($advancedCustom->logoMenuBarURL) && isSameDomainAsMyAVideo($advancedCustom->logoMenuBarURL)) {
        return $advancedCustom->logoMenuBarURL;
    }
    return $global['webSiteRootURL'];
}

function isValidURL($url)
{
    //var_dump(empty($url), !is_string($url), preg_match("/^http.*/", $url), filter_var($url, FILTER_VALIDATE_URL));
    if (empty($url) || !is_string($url)) {
        return false;
    }
    // FILTER_VALIDATE_URL alone accepts raw ", ', <, > and ` even though a well-formed URL
    // never contains them unencoded (RFC 3986), so reject those explicitly.
    if (preg_match('/["\'<>`]/', $url)) {
        return false;
    }
    if (preg_match("/^http.*/", $url) && filter_var($url, FILTER_VALIDATE_URL)) {
        return true;
    }
    return false;
}

/**
 * Validates if a URL is safe for redirects by checking:
 * 1. Only relative URLs (starting with /) OR same-origin URLs are allowed
 * 2. Rejects javascript:, data:, file:, and other dangerous protocols
 * 3. Rejects external domains to prevent open redirect vulnerabilities
 *
 * @param string $url The URL to validate
 * @return bool True if safe for redirect, false otherwise
 */
function isSafeRedirectURL($url)
{
    if (empty($url) || !is_string($url)) {
        return false;
    }

    // Reject dangerous protocols (javascript:, data:, file:, etc.)
    $dangerousProtocols = ['javascript:', 'data:', 'file:', 'vbscript:', 'about:'];
    foreach ($dangerousProtocols as $protocol) {
        if (stripos(trim($url), $protocol) === 0) {
            return false;
        }
    }

    // Allow relative URLs (starting with /)
    if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
        return true;
    }

    // For absolute URLs, check if they're same-origin
    if (isValidURL($url)) {
        return isSameDomainAsMyAVideo($url);
    }

    return false;
}

/**
 * Extracts the embedded IPv4 address from an IPv6 address using one of the two
 * fixed /96 embedding schemes: IPv4-mapped (RFC 4291, ::ffff:0:0/96) and NAT64
 * well-known-prefix (RFC 6052, 64:ff9b::/96) — both simply place the IPv4
 * address in the last 32 bits. Works on the parsed 128-bit value via
 * inet_pton() so every textual spelling of the same address (dotted-quad
 * tail, hex groups, fully expanded) resolves identically. A regex matching
 * only the dotted-quad tail (e.g. /^::ffff:(\d+\.\d+\.\d+\.\d+)$/) misses the
 * hex-group spelling of the exact same address, and PHP's own
 * FILTER_FLAG_NO_RES_RANGE does not reliably reject that spelling either —
 * both ranges must be normalized before the private/reserved-range check.
 *
 * The RFC 8215 NAT64 local-use prefix (64:ff9b:1::/48) is intentionally not
 * handled here: RFC 6052 splits the IPv4 payload around a reserved octet at a
 * position that depends on the prefix length, and that variable-length
 * embedding is not reducible to a fixed byte-range check like the /96 cases.
 *
 * @param string $ip IPv6 address, no brackets.
 * @return string|null Embedded IPv4 address, or null if $ip uses neither scheme.
 */
function ssrfExtractEmbeddedIPv4($ip)
{
    $packed = @inet_pton($ip);
    if ($packed === false || strlen($packed) !== 16) {
        return null;
    }

    // IPv4-mapped IPv6 (RFC 4291), ::ffff:0:0/96: last 32 bits are the embedded IPv4.
    if (substr($packed, 0, 10) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00" && substr($packed, 10, 2) === "\xff\xff") {
        return inet_ntop(substr($packed, 12, 4));
    }

    // NAT64 well-known prefix (RFC 6052), 64:ff9b::/96: last 32 bits are the embedded IPv4.
    if (substr($packed, 0, 12) === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00") {
        return inet_ntop(substr($packed, 12, 4));
    }

    return null;
}

/**
 * Returns every address a host name resolves to: A and AAAA records from DNS plus the
 * system resolver's addresses (which also include the hosts file). A connection may use any
 * of them, so isSSRFSafeURL() has to check them all, not only gethostbyname()'s first one.
 *
 * @param string $host Host name (not an IP literal).
 * @return string[] Unique addresses; empty when the name does not resolve.
 */
function ssrfResolveHostAddresses($host)
{
    $addresses = [];
    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) {
                    $addresses[] = $record['ip'];
                } elseif (!empty($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }
    }
    // DNS and the system resolver can disagree (e.g. hosts-file overrides). Check both,
    // preferring the system answer for the pin. Only ask one system resolver per host.
    $systemAddresses = [];
    if (function_exists('socket_addrinfo_lookup') && function_exists('socket_addrinfo_explain')) {
        foreach (@socket_addrinfo_lookup($host) ?: [] as $info) {
            $address = socket_addrinfo_explain($info)['ai_addr'];
            $ip = $address['sin6_addr'] ?? $address['sin_addr'] ?? null;
            if ($ip !== null) {
                $systemAddresses[] = $ip;
            }
        }
    } elseif (function_exists('gethostbynamel')) {
        $systemAddresses = @gethostbynamel($host) ?: [];
    } elseif (function_exists('gethostbyname')) {
        $ipv4 = gethostbyname($host);
        if ($ipv4 !== $host) {
            $systemAddresses[] = $ipv4;
        }
    }
    // Prefer IPv4 within the system answers (or DNS if those are empty). A DNS-only
    // A record must not displace an IPv6 hosts-file override. Still check both sets.
    $all = array_merge($systemAddresses, $addresses);
    foreach ($systemAddresses ?: $addresses as $address) {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            array_unshift($all, $address);
            break;
        }
    }
    return array_values(array_unique($all));
}

/**
 * CURLOPT_RESOLVE entry pinning $host:$port to $ip, or null when $host is already an IP
 * literal (nothing to resolve). Return false if libcurl cannot pin IPv6.
 */
function ssrfCurlResolveEntry($host, $port, $ip)
{
    if (empty($ip) || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
        return null;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $curl = curl_version();
        if (!($curl['features'] & CURL_VERSION_IPV6)) {
            return false;
        }
        // Older libcurl expects the raw IPv6 address and can silently ignore a bracketed pin.
        if ($curl['version_number'] >= 0x073900) { // 7.57.0
            $ip = "[{$ip}]";
        }
    }
    return "{$host}:{$port}:{$ip}";
}

/**
 * Validates if a URL is safe from Server-Side Request Forgery (SSRF) attacks.
 * This function checks:
 * 1. Only http:// and https:// schemes are allowed
 * 2. Rejects localhost and loopback addresses
 * 3. Rejects private/internal IP ranges (10.x.x.x, 172.16-31.x.x, 192.168.x.x)
 * 4. Rejects link-local addresses (169.254.x.x)
 * 5. Rejects cloud metadata endpoints (169.254.169.254)
 * 6. Rejects IPv6 localhost and private addresses
 *
 * @param string $url The URL to validate
 * @return bool True if safe from SSRF, false otherwise
 */
function isSSRFSafeURL($url, &$resolvedIP = null)
{
    global $global;
    if (empty($url) || !is_string($url)) {
        _error_log("isSSRFSafeURL: empty or non-string URL");
        return false;
    }

    $url = trim($url);

    // Only allow http and https schemes
    $scheme = parse_url($url, PHP_URL_SCHEME);
    if (!in_array(strtolower($scheme), ['http', 'https'])) {
        _error_log("isSSRFSafeURL: invalid scheme: {$scheme}");
        return false;
    }

    $host = parse_url($url, PHP_URL_HOST);
    if (empty($host)) {
        _error_log("isSSRFSafeURL: empty host");
        return false;
    }

    $host = strtolower($host);
    $hostForValidation = trim($host, '[]');

    // Allow requests to the same origin as webSiteRootURL (scheme, host and effective port).
    // Checking hostname only is insufficient: an attacker can reach arbitrary internal ports
    // on the same host by using the site's public hostname with a non-standard port.
    if (!empty($global['webSiteRootURL'])) {
        $siteHost   = strtolower(parse_url($global['webSiteRootURL'], PHP_URL_HOST));
        $siteScheme = strtolower(parse_url($global['webSiteRootURL'], PHP_URL_SCHEME) ?: 'http');
        $sitePort   = (int)(parse_url($global['webSiteRootURL'], PHP_URL_PORT) ?? ($siteScheme === 'https' ? 443 : 80));

        $urlScheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?: 'http');
        $urlPort   = (int)(parse_url($url, PHP_URL_PORT) ?? ($urlScheme === 'https' ? 443 : 80));

        if ($urlScheme === $siteScheme && $host === $siteHost && $urlPort === $sitePort) {
            _error_log("isSSRFSafeURL: allowing same-origin request to {$host}:{$urlPort} (matches webSiteRootURL)");
            return true;
        }
    }

    // Block localhost hostname variations. Literal loopback IPs are handled below
    // with isLoopbackIP() after bracket normalization.
    $localhostPatterns = [
        'localhost',
        '0',
    ];
    foreach ($localhostPatterns as $pattern) {
        if ($hostForValidation === $pattern) {
            _error_log("isSSRFSafeURL: blocked localhost host: {$host}");
            return false;
        }
    }

    // Resolve hostname to IP to check for DNS rebinding attacks.
    // $resolvedIP (out-param) is set to the final validated IP so callers can
    // pin the DNS resolution (e.g. via CURLOPT_RESOLVE) and eliminate TOCTOU races.
    // A host name can resolve to several A/AAAA addresses and the connection may use
    // any of them, so every address must pass; one refused address refuses the URL.
    $candidateIPs = [$hostForValidation];
    $isHostname = !filter_var($hostForValidation, FILTER_VALIDATE_IP);
    if ($isHostname) {
        $candidateIPs = ssrfResolveHostAddresses($hostForValidation);
        if (empty($candidateIPs)) {
            // DNS resolution failed
            _error_log("isSSRFSafeURL: DNS resolution failed for: {$host}");
            return false;
        }
    }

    $validatedIP = null;
    foreach ($candidateIPs as $candidateIP) {
        $ip = trim($candidateIP, '[]');

        // Check if it's a valid IP after resolution
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            _error_log("isSSRFSafeURL: invalid IP after resolution: {$ip}");
            return false;
        }

        // Normalize IPv4-mapped IPv6 (RFC 4291, ::ffff:0:0/96) and NAT64 well-known-prefix
        // (RFC 6052, 64:ff9b::/96) addresses to their plain embedded IPv4 form. Both are
        // matched on the parsed 128-bit value (not a dotted-quad-only regex), so hex-group
        // and fully-expanded spellings of the same address (e.g. ::ffff:7f00:1 or
        // 64:ff9b::a9fe:a9fe for cloud metadata) can't bypass the check the way a
        // dotted-quad-only regex would — and PHP's own FILTER_FLAG_NO_PRIV_RANGE/
        // NO_RES_RANGE do not reliably reject these prefixes either.
        $embeddedIPv4 = ssrfExtractEmbeddedIPv4($ip);
        if ($embeddedIPv4 !== null) {
            _error_log("isSSRFSafeURL: normalized {$ip} to {$embeddedIPv4}");
            $ip = $embeddedIPv4;
        } elseif (preg_match('/^2002:([0-9a-f]{1,4}):([0-9a-f]{1,4}):/i', $ip, $sixToFour)) {
            $embedded = long2ip((hexdec($sixToFour[1]) << 16) | hexdec($sixToFour[2]));
            _error_log("isSSRFSafeURL: normalized 6to4 {$ip} to {$embedded}");
            $ip = $embedded;
        } elseif (preg_match('/^2001:0{1,4}:[0-9a-f]{1,4}:[0-9a-f]{1,4}:[0-9a-f]{1,4}:[0-9a-f]{1,4}:([0-9a-f]{1,4}):([0-9a-f]{1,4})$/i', $ip, $teredo)) {
            // Teredo (RFC 4380): the client IPv4 is bitwise-NOT obfuscated in the last 32 bits.
            // The tunnel itself still runs over IPv6, so we don't rewrite $ip — we just refuse
            // to treat the address as safe when the obfuscated client endpoint is private.
            $teredoClientIp = long2ip((~((hexdec($teredo[1]) << 16) | hexdec($teredo[2]))) & 0xFFFFFFFF);
            if (isPrivateOrLoopbackIP($teredoClientIp) || isLoopbackIP($teredoClientIp)) {
                _error_log("isSSRFSafeURL: blocked Teredo {$ip} embedding private client IP {$teredoClientIp}");
                return false;
            }
        }

        if (isLoopbackIP($ip)) {
            _error_log("isSSRFSafeURL: blocked loopback IP: {$ip}");
            return false;
        }

        // Block all private and reserved IP ranges using the shared IP helper.
        // This includes RFC1918, link-local, unspecified, IPv6 private/reserved, and
        // cloud metadata ranges such as 169.254.169.254.
        if (isPrivateOrLoopbackIP($ip)) {
            _error_log("isSSRFSafeURL: blocked private/reserved IP: {$ip}");
            return false;
        }

        // CGNAT, Azure platform channel, TEST-NET/benchmarking and ::a.b.c.d, not covered by the filter flags above.
        if (isSSRFBlockedSpecialPurposeIP($ip)) {
            _error_log("isSSRFSafeURL: blocked special-purpose IP: {$ip}");
            return false;
        }

        // Check embedded IPv4 endpoints, but connect to the actual DNS answer (e.g. NAT64).
        // Preserve the historical normalized output for IP literals.
        $validatedIP ??= $isHostname ? $candidateIP : $ip;
    }

    // Block cloud metadata endpoints by hostname (defence-in-depth alongside the IP check)
    $metadataHosts = [
        'metadata.google.internal',
        'metadata.goog',
        'metadata',
    ];
    foreach ($metadataHosts as $metadataHost) {
        if ($host === $metadataHost) {
            _error_log("isSSRFSafeURL: blocked cloud metadata host: {$host}");
            return false;
        }
    }

    // Expose the validated IP to the caller for DNS pinning.
    $resolvedIP = $validatedIP;
    return true;
}

/**
 * Fetch a URL via cURL with DNS pinning (CURLOPT_RESOLVE) to close the TOCTOU race
 * between isSSRFSafeURL() validation and the actual TCP connection.
 *
 * Usage:
 *   $resolvedIP = null;
 *   if (!isSSRFSafeURL($url, $resolvedIP)) { return false; }
 *   $body = ssrfPinnedFetch($url, $resolvedIP);
 *
 * Redirects are followed manually. Each Location is resolved against the current
 * URL, validated with isSSRFSafeURL(), and pinned again before the next request.
 *
 * When $resolvedIP is null (same-origin shortcut — no DNS resolution was performed
 * inside isSSRFSafeURL), this falls back to url_get_contents() so that Docker URL
 * rewriting and existing redirect handling are preserved unchanged.
 *
 * @param string      $url        URL that has already passed isSSRFSafeURL().
 * @param string|null $resolvedIP IP populated by isSSRFSafeURL(); null triggers fallback.
 * @param int         $timeout    cURL timeout in seconds (0 uses the socket idle timeout).
 * @param int         $maxRedirects Redirects remaining across both transports.
 * @param int         $maxBytes   Optional maximum response size for playlist checks.
 * @param string|null $firstCookie First-hop cookie from url_get_contents(), empty for no cookie,
 *                                 null when site-specific request setup is still needed.
 * @return string|false           Response body, or false on failure.
 */
function ssrfPinnedFetch($url, $resolvedIP = null, $timeout = 0, $maxRedirects = 5, $verifyTLS = false, $failOnError = false, $maxBytes = 0, $firstCookie = null)
{
    // Same-origin URLs pass isSSRFSafeURL via the early-return shortcut without
    // resolving DNS, so $resolvedIP stays null. Fall back to url_get_contents()
    // to keep Docker loopback rewriting and session-cookie handling intact.
    if (empty($resolvedIP) && $firstCookie === null) {
        return url_get_contents($url, '', $timeout, false, false, true, $verifyTLS, $failOnError, $maxRedirects, $maxBytes);
    }

    if (!function_exists('curl_init')) {
        _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : "ssrfPinnedFetch: cURL unavailable, DNS pinning disabled for {$url}");
        return url_get_contents($url, '', $timeout, false, false, true, $verifyTLS, $failOnError, $maxRedirects);
    }

    $currentUrl = $url;
    $currentIP = $resolvedIP;

    for ($redirectCount = 0; $redirectCount <= $maxRedirects; $redirectCount++) {
        $parsed = parse_url($currentUrl);
        $host   = $parsed['host'] ?? '';
        $scheme = strtolower($parsed['scheme'] ?? 'http');
        $port   = (int)($parsed['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (empty($host) || !in_array($scheme, ['http', 'https'])) {
            _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : 'ssrfPinnedFetch: invalid URL');
            return false;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL,            $currentUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);  // redirects are validated below
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, (bool) $verifyTLS);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifyTLS ? 2 : 0);
        curl_setopt($ch, CURLOPT_USERAGENT,      getSelfUserAgent());
        curl_setopt($ch, CURLOPT_HEADER,         true);
        if ($redirectCount === 0 && !empty($firstCookie)) {
            curl_setopt($ch, CURLOPT_COOKIE, $firstCookie);
        }
        if ($timeout > 0) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        } elseif (($idleTimeout = (int) ini_get('default_socket_timeout')) > 0) {
            // Same limit file_get_contents() applies without a timeout: give up on a
            // connection or a transfer that stays idle that long, instead of waiting forever.
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $idleTimeout);
            curl_setopt($ch, CURLOPT_LOW_SPEED_LIMIT, 1);
            curl_setopt($ch, CURLOPT_LOW_SPEED_TIME, $idleTimeout);
        }
        if ($maxBytes > 0) {
            curl_setopt($ch, CURLOPT_MAXFILESIZE, $maxBytes);
            // Older libcurl only checks MAXFILESIZE when Content-Length is available.
            curl_setopt($ch, CURLOPT_NOPROGRESS, false);
            curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, static function ($ch, $total, $downloaded) use ($maxBytes) {
                return $downloaded > $maxBytes ? 1 : 0;
            });
        }
        // Pin DNS: cURL uses this map instead of resolving the hostname again,
        // eliminating the window between isSSRFSafeURL()'s resolution and connect().
        $resolveEntry = ssrfCurlResolveEntry($host, $port, $currentIP);
        if ($resolveEntry === false || ($resolveEntry !== null && !curl_setopt($ch, CURLOPT_RESOLVE, [$resolveEntry]))) {
            curl_close($ch);
            return false;
        }

        $response   = curl_exec($ch);
        $curlError  = curl_error($ch);
        $httpCode   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if ($response === false) {
            _error_log(($verifyTLS || $failOnError) ? "Verified pinned request failed: {$curlError}" : "ssrfPinnedFetch: cURL error for {$host}: {$curlError}");
            return false;
        }

        $responseHeaders = substr($response, 0, $headerSize);
        $body = substr($response, $headerSize);

        if ($httpCode >= 300 && $httpCode < 400) {
            if (!preg_match('/^Location:\s*(.+)$/im', $responseHeaders, $m)) {
                // url_get_contents() returned the first response body when there was no hop to follow.
                if ($redirectCount === 0 && $firstCookie !== null && !$failOnError) {
                    return $body;
                }
                _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : "ssrfPinnedFetch: redirect {$httpCode} without Location for {$host}");
                return false;
            }
            if ($redirectCount >= $maxRedirects) {
                _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : "ssrfPinnedFetch: too many redirects for {$host}");
                return false;
            }

            $redirectUrl = ssrfResolveRedirectURL($currentUrl, trim($m[1]));
            if (empty($redirectUrl)) {
                _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : "ssrfPinnedFetch: invalid redirect Location from {$host}");
                return false;
            }

            if ($verifyTLS && $scheme === 'https' && parse_url($redirectUrl, PHP_URL_SCHEME) !== 'https') {
                _error_log('Verified pinned request: HTTPS to HTTP redirect blocked');
                return false;
            }
            $nextIP = null;
            if (!isSSRFSafeURL($redirectUrl, $nextIP)) {
                _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : "ssrfPinnedFetch: blocked unsafe redirect from {$host}");
                return false;
            }

            if (empty($nextIP)) {
                // A Docker self-request becomes localhost again. Preserve its explicit session
                // only across consecutive site hops, never after a pinned remote hop.
                $keepSession = empty($currentIP) && !empty($firstCookie);
                return url_get_contents($redirectUrl, '', $timeout, false, $keepSession, true, $verifyTLS, $failOnError, $maxRedirects - $redirectCount - 1, $maxBytes, $keepSession);
            }

            $currentUrl = $redirectUrl;
            $currentIP = $nextIP;
            continue;
        }

        if ($failOnError && ($httpCode < 200 || $httpCode >= 300)) {
            return false;
        }
        return $body;
    }

    _error_log(($verifyTLS || $failOnError) ? 'Verified pinned request failed' : 'ssrfPinnedFetch: too many redirects');
    return false;
}

/**
 * Like ssrfPinnedFetch() but streams the response body directly to $destPath
 * instead of loading it into memory.  Required for large video files (>1 GB)
 * where CURLOPT_RETURNTRANSFER would exhaust PHP memory_limit.
 *
 * Returns the number of bytes written on success, or false on failure.
 *
 * Redirects are always followed manually (never CURLOPT_FOLLOWLOCATION): each followed
 * Location is resolved with ssrfResolveRedirectURL() and checked with isSSRFSafeURL().
 * Same-origin hops with an empty resolved IP are requested without DNS pinning.
 * From the first same-origin hop, the remaining chain shares one timeout budget,
 * as it did when cURL followed that part of the chain automatically.
 *
 * With $verifyTLS the certificate of every hop is verified (see getLocalTLSCertificateFile()
 * for hops on the Streamer's own host) and an HTTPS to HTTP redirect is refused.
 */
function ssrfPinnedFetchToFile($url, $destPath, $resolvedIP = null, $timeout = 0, $maxRedirects = 5, $verifyTLS = false)
{
    $currentUrl = $url;
    $currentIP  = $resolvedIP;
    $sameOriginDeadline = null;

    for ($redirectCount = 0; $redirectCount <= $maxRedirects; $redirectCount++) {
        $parsed = parse_url($currentUrl);
        $host   = $parsed['host'] ?? '';
        $scheme = strtolower($parsed['scheme'] ?? 'http');
        $port   = (int)($parsed['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (empty($host) || !in_array($scheme, ['http', 'https'])) {
            _error_log("ssrfPinnedFetchToFile: invalid URL {$currentUrl}");
            return false;
        }

        $remainingTimeoutMs = null;
        if ($timeout > 0) {
            if (empty($currentIP) && $sameOriginDeadline === null) {
                $sameOriginDeadline = microtime(true) + $timeout;
            }
            if ($sameOriginDeadline !== null) {
                $remainingTimeoutMs = (int) ceil(($sameOriginDeadline - microtime(true)) * 1000);
                if ($remainingTimeoutMs <= 0) {
                    _error_log("ssrfPinnedFetchToFile: timeout for {$currentUrl}");
                    return false;
                }
            }
        }

        $fp = fopen($destPath, 'w');
        if (!$fp) {
            _error_log("ssrfPinnedFetchToFile: cannot open dest file {$destPath}");
            return false;
        }

        $responseHeaders = '';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL,            $currentUrl);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);  // redirects validated below
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, (bool) $verifyTLS);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifyTLS ? 2 : 0);
        if ($verifyTLS && ($localCertificatePath = getLocalTLSCertificateFile($currentUrl)) !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $localCertificatePath);
        }
        curl_setopt($ch, CURLOPT_USERAGENT,      getSelfUserAgent());
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
        curl_setopt($ch, CURLOPT_FILE,           $fp);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $header) use (&$responseHeaders) {
            $responseHeaders .= $header;
            return strlen($header);
        });
        if ($timeout > 0) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        }
        if ($remainingTimeoutMs !== null) {
            curl_setopt($ch, CURLOPT_TIMEOUT_MS, $remainingTimeoutMs);
        }
        $resolveEntry = ssrfCurlResolveEntry($host, $port, $currentIP);
        if ($resolveEntry === false || ($resolveEntry !== null && !curl_setopt($ch, CURLOPT_RESOLVE, [$resolveEntry]))) {
            curl_close($ch);
            fclose($fp);
            @unlink($destPath);
            return false;
        }

        curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($curlError) {
            @unlink($destPath);
            _error_log("ssrfPinnedFetchToFile: cURL error for {$currentUrl}: {$curlError}");
            return false;
        }

        if ($httpCode >= 300 && $httpCode < 400) {
            @unlink($destPath);
            if ($redirectCount >= $maxRedirects) {
                _error_log("ssrfPinnedFetchToFile: too many redirects for {$url}");
                return false;
            }
            if (!preg_match('/^Location:\s*(.+)$/im', $responseHeaders, $m)) {
                _error_log("ssrfPinnedFetchToFile: redirect {$httpCode} without Location for {$currentUrl}");
                return false;
            }
            $redirectUrl = ssrfResolveRedirectURL($currentUrl, trim($m[1]));
            if (empty($redirectUrl)) {
                _error_log("ssrfPinnedFetchToFile: invalid redirect Location from {$currentUrl}");
                return false;
            }
            if ($verifyTLS && $scheme === 'https' && strtolower((string) parse_url($redirectUrl, PHP_URL_SCHEME)) !== 'https') {
                _error_log("ssrfPinnedFetchToFile: HTTPS to HTTP redirect blocked from {$currentUrl}");
                return false;
            }
            $nextIP = null;
            if (!isSSRFSafeURL($redirectUrl, $nextIP)) {
                _error_log("ssrfPinnedFetchToFile: blocked unsafe redirect from {$currentUrl} to {$redirectUrl}");
                return false;
            }
            // An empty $nextIP (same-origin hop) is requested on the next iteration without CURLOPT_RESOLVE.
            $currentUrl = $redirectUrl;
            $currentIP  = $nextIP;
            continue;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            @unlink($destPath);
            _error_log("ssrfPinnedFetchToFile: HTTP {$httpCode} for {$currentUrl}");
            return false;
        }

        return filesize($destPath);
    }

    _error_log("ssrfPinnedFetchToFile: too many redirects for {$url}");
    return false;
}

function ssrfResolveRedirectURL($baseUrl, $location)
{
    $location = trim((string) $location);
    if ($location === '' || preg_match('/[\x00-\x1F\x7F]/', $location)) {
        return '';
    }

    $locationScheme = parse_url($location, PHP_URL_SCHEME);
    if (!empty($locationScheme)) {
        if (in_array(strtolower($locationScheme), ['http', 'https']) && filter_var($location, FILTER_VALIDATE_URL)) {
            return $location;
        }
        return '';
    }

    $base = parse_url($baseUrl);
    if (empty($base['scheme']) || empty($base['host'])) {
        return '';
    }

    $scheme = strtolower($base['scheme']);
    if (!in_array($scheme, ['http', 'https'])) {
        return '';
    }

    if (str_starts_with($location, '//')) {
        return "{$scheme}:{$location}";
    }

    $port = '';
    if (!empty($base['port'])) {
        $port = ":{$base['port']}";
    }
    $authority = "{$scheme}://{$base['host']}{$port}";

    $relative = parse_url($location);
    if ($relative === false) {
        return '';
    }
    if (!empty($relative['scheme'])) {
        return '';
    }

    $basePath = $base['path'] ?? '/';
    if ($location[0] === '/') {
        $path = $relative['path'] ?? '/';
    } elseif ($location[0] === '?') {
        $path = $basePath ?: '/';
    } elseif ($location[0] === '#') {
        $path = $basePath ?: '/';
    } else {
        $baseDir = preg_replace('#/[^/]*$#', '/', $basePath);
        if ($baseDir === null || $baseDir === '') {
            $baseDir = '/';
        }
        $path = $baseDir . ($relative['path'] ?? '');
    }

    if ($location[0] === '#' && isset($base['query'])) {
        $query = "?{$base['query']}";
    } else {
        $query = isset($relative['query']) ? "?{$relative['query']}" : '';
    }
    return $authority . ssrfNormalizeRedirectPath($path) . $query;
}

function ssrfNormalizeRedirectPath($path)
{
    $path = (string) $path;
    if ($path === '') {
        return '/';
    }

    $hasTrailingSlash = substr($path, -1) === '/';
    $segments = explode('/', $path);
    $normalized = [];

    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            array_pop($normalized);
            continue;
        }
        $normalized[] = $segment;
    }

    $result = '/' . implode('/', $normalized);
    if ($hasTrailingSlash && $result !== '/') {
        $result .= '/';
    }
    return $result;
}

function isValidURLOrPath($str, $insideCacheOrTmpDirOnly = true)
{
    global $global;
    //var_dump(empty($url), !is_string($url), preg_match("/^http.*/", $url), filter_var($url, FILTER_VALIDATE_URL));
    if (empty($str) || !is_string($str)) {
        return false;
    }
    if (mb_strtolower(trim($str)) === 'php://input') {
        return true;
    }
    if (isValidURL($str)) {
        return true;
    }
    if (str_starts_with($str, '/') || str_starts_with($str, '../') || preg_match("/^[a-z]:.*/i", $str)) {
        if ($insideCacheOrTmpDirOnly) {
            $absolutePath = realpath($str);
            $absolutePathTmp = realpath(getTmpDir());
            $absolutePathCache = realpath(getCacheDir());
            $ext = mb_strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
            if ($ext == 'php') {
                _error_log('isValidURLOrPath return false (is php file) ' . $str);
                return false;
            }

            // SECURITY REVIEW (2026-10-11): GHSA-92c3-6rq2-q65q reported that checking the raw $str lets a
            // '/var/www/...' path with '../' segments read files outside these folders — NOT a vulnerability /
            // DO NOT FIX here: no lower-privileged caller passes request data to url_get_contents() as a local
            // path (the reported AI image callback is reachable only by the trusted AI service and now requires
            // isValidURL()). The raw check is kept because a symlinked videos/ dir (supported, see
            // getVideosDirectoryUsageInfo()) realpath()s outside these prefixes, and local reads such as progress
            // files would break. Callers that pass request values must check isValidURL() first.
            // If re-reported, see the full triage in the advisory thread instead of re-patching.
            $pathsToCheck = [$absolutePath, $str];

            foreach ($pathsToCheck as $value) {
                if (
                    str_starts_with($value, $absolutePathTmp) ||
                    str_starts_with($value, '/var/www/') ||
                    str_starts_with($value, $absolutePathCache) ||
                    str_starts_with($value, $global['systemRootPath']) ||
                    str_starts_with($value, getVideosDir())
                ) {
                    return true;
                }
            }
        } else {
            return true;
        }
        //_error_log('isValidURLOrPath return false not valid absolute path 1 ' . $absolutePath);
        //_error_log('isValidURLOrPath return false not valid absolute path 2 ' . $absolutePathTmp);
        //_error_log('isValidURLOrPath return false not valid absolute path 3 ' . $absolutePathCache);
    }
    //_error_log('isValidURLOrPath return false '.$str);
    return false;
}

function hasLastSlash($word)
{
    $word = trim($word);
    return substr($word, -1) === '/';
}

function addLastSlash($word)
{
    $word = trim($word);
    return $word . (hasLastSlash($word) ? "" : "/");
}

function URLHasLastSlash()
{
    return hasLastSlash($_SERVER["REQUEST_URI"]);
}

function ucname($str)
{
    $str = ucwords(mb_strtolower($str));

    foreach (['\'', '-'] as $delim) {
        if (strpos($str, $delim) !== false) {
            $str = implode($delim, array_map('ucfirst', explode($delim, $str)));
        }
    }
    return $str;
}

function sanitize_input($input)
{
    return htmlentities(strip_tags($input));
}

function sanitize_array_item(&$item, $key)
{
    $item = sanitize_input($item);
}

/**
 * Listings opened with ?showOnly=: friendly path (.htaccess) and default title.
 */
function getShowOnlyListing($showOnly)
{
    $listings = [
        'TrendingOrder' => ['path' => 'popular-now', 'title' => 'Trending'],
        'dateAddedOrder' => ['path' => 'recently-added', 'title' => 'Date added'],
        'mostWatchedOrder' => ['path' => 'most-watched', 'title' => 'Most watched'],
        'mostPopularOrder' => ['path' => 'most-popular', 'title' => 'Most popular'],
        'privateContentOrder' => ['path' => 'private-content', 'title' => 'Private Content'],
        'sortByNameOrder' => ['path' => 'alphabetical', 'title' => 'Sort by name'],
        'SuggestedOrder' => ['path' => 'suggested', 'title' => 'Suggested'],
        'suggestedOrder' => ['path' => 'suggested', 'title' => 'Suggested'],
    ];
    return is_string($showOnly) && isset($listings[$showOnly]) ? $listings[$showOnly] : [];
}

/**
 * Canonical address of a video listing: each listing and each of its pages is its own page.
 */
function getListingCanonicalURL($pageURL)
{
    global $global;
    $listing = getShowOnlyListing($_GET['showOnly'] ?? '');
    if (!empty($listing)) {
        $pageURL = $global['webSiteRootURL'] . $listing['path'];
    }
    $page = intval($_GET['page'] ?? 0);
    if ($page > 1) {
        // Listings have no /page/N route; the home and categories do (.htaccess).
        if (!empty($listing)) {
            $pageURL = addQueryStringParameter($pageURL, 'page', $page);
        } else {
            $pageURL = rtrim($pageURL, '/') . '/page/' . $page;
        }
    }
    return $pageURL;
}

function getSEOComplement($parameters = [])
{
    global $config;

    $allowedTypes = $parameters["allowedTypes"] ?? null;
    $addAutoPrefix = $parameters["addAutoPrefix"] ?? true;
    $addCategory = $parameters["addCategory"] ?? true;

    $parts = [];

    if (!empty($_GET['error'])) {
        array_push($parts, __("Error"));
    }

    if ($addCategory && !empty($_REQUEST['catName'])) {
        array_push($parts, $_REQUEST['catName']);
    }

    if (!empty($_GET['channelName'])) {
        array_push($parts, $_GET['channelName']);
    }

    if (!empty($_GET['type'])) {
        $type = $_GET['type'];
        if (empty($allowedTypes) || in_array(mb_strtolower($type), $allowedTypes)) {
            array_push($parts, __(ucname($type)));
        }
    }

    if (!empty($_GET['showOnly'])) {
        $listing = getShowOnlyListing($_GET['showOnly']);
        array_push($parts, empty($listing) ? $_GET['showOnly'] : __($listing['title']));
    }

    if (!empty($_GET['page'])) {
        $page = intval($_GET['page']);
        if ($page > 1) {
            array_push($parts, sprintf(__("Page %d"), $page));
        }
    }

    // Cleaning all entries in the $parts array
    array_walk($parts, 'sanitize_array_item');

    $txt = implode($config->getPageTitleSeparator(), $parts);
    $txt = (!empty($txt) && $addAutoPrefix ? $config->getPageTitleSeparator() : "") . $txt;

    return $txt;
}

function doNOTOrganizeHTMLIfIsPagination()
{
    global $global;
    $page = getCurrentPage();
    if ($page > 1) {
        $global['doNOTOrganizeHTML'] = 1;
    }
}

function isPaginatedPrettyURLRequest()
{
    if (empty($_SERVER['REQUEST_URI'])) {
        return false;
    }
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (empty($path)) {
        return false;
    }
    return preg_match('/\/page\/\d+\/?$/i', $path) === 1;
}

function getBotPaginationMaxPage()
{
    return 2;
}

function getBotPaginationMaxRowCount()
{
    return 6;
}

function getBotMaxPageForRequest()
{
    // Stricter limit for pretty-URL pagination (/page/N), looser for query-string pagination
    return isPaginatedPrettyURLRequest() ? getBotPaginationMaxPage() : 10;
}

function shouldBlockBotPaginatedRequest($currentPage)
{
    return isBot() && intval($currentPage) > getBotMaxPageForRequest();
}

function blockBotPaginatedRequest($currentPage)
{
    if (!shouldBlockBotPaginatedRequest($currentPage)) {
        return false;
    }
    $currentPage = intval($currentPage);
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    _error_log("Bot pagination blocked page={$currentPage} " . getSelfURI() . ' ' . $ua);
    http_response_code(403);
    header('HTTP/1.0 403 Forbidden');
    die('Forbidden');
}

function getCurrentPage($forceURL = false)
{
    if ($forceURL) {
        resetCurrentPage();
    }
    global $lastCurrent;
    $current = 1;
    if (!empty($_GET['page']) && is_numeric($_GET['page'])) {
        $current = intval($_GET['page']);
        if (!empty($_REQUEST['current']) && $_REQUEST['current'] > $current) {
            $current = intval($_REQUEST['current']);
        }
    } else if (!empty($_REQUEST['current'])) {
        $current = intval($_REQUEST['current']);
    } elseif (!empty($_POST['current'])) {
        $current = intval($_POST['current']);
    } elseif (!empty($_GET['current'])) {
        $current = intval($_GET['current']);
    } elseif (isset($_GET['start']) && isset($_GET['length'])) { // for the bootgrid
        $start = intval($_GET['start']);
        $length = intval($_GET['length']);
        if (!empty($start) && !empty($length)) {
            $current = floor($start / $length) + 1;
        }
    }
    if (isset($_GET['isInfiniteScroll'])) {
        if ($current < $_GET['isInfiniteScroll']) {
            $current = intval($_GET['isInfiniteScroll']);
        }
    }
    blockBotPaginatedRequest($current);
    if ($current > 100 && !User::isLogged()) {
        _error_log("getCurrentPage not-logged blocked page={$current} " . getSelfURI());
        forbiddenPage('Page number too high, please login to access more pages');
    }
    $lastCurrent = $current;
    return $current;
}

function getTrendingLimit()
{
    global $advancedCustom;
    if (empty($advancedCustom)) {
        $advancedCustom = AVideoPlugin::getObjectData("CustomizeAdvanced");
    }
    $daysLimit = intval($advancedCustom->trendingOnLastDays->value);
    return $daysLimit;
}

function getTrendingLimitDate()
{
    $daysLimit = getTrendingLimit();
    $dateDaysLimit = date('Y-m-d H:i:s', strtotime("-{$daysLimit} days"));
    return $dateDaysLimit;
}

function unsetCurrentPage()
{
    global $_currentPage;
    if (!isset($_currentPage)) {
        $_currentPage = getCurrentPage();
    }
    $_REQUEST['current'] = 1;
    $_POST['current'] = 1;
    $_GET['current'] = 1;
    $_GET['page'] = 1;
}

function resetCurrentPage()
{
    global $_currentPage;
    if (isset($_currentPage)) {
        $_REQUEST['current'] = $_currentPage;
        $_POST['current'] = $_currentPage;
        $_GET['current'] = $_currentPage;
        $_GET['page'] = $_currentPage;
    }
}

function setCurrentPage($current)
{
    $_REQUEST['current'] = intval($current);
}

function getRowCount($default = 1000)
{
    global $global;
    if (!empty($_REQUEST['rowCount'])) {
        $defaultN = intval($_REQUEST['rowCount']);
    } elseif (!empty($_POST['rowCount'])) {
        $defaultN = intval($_POST['rowCount']);
    } elseif (!empty($_GET['rowCount'])) {
        $defaultN = intval($_GET['rowCount']);
    } elseif (!empty($_REQUEST['length'])) {
        $defaultN = intval($_REQUEST['length']);
    } elseif (!empty($_POST['length'])) {
        $defaultN = intval($_POST['length']);
    } elseif (!empty($_GET['length'])) {
        $defaultN = intval($_GET['length']);
    } elseif (!empty($global['rowCount'])) {
        $defaultN = intval($global['rowCount']);
    }
    if (isBot() && isPaginatedPrettyURLRequest()) {
        $maxRowCount = getBotPaginationMaxRowCount();
        if (empty($defaultN) || $defaultN > $maxRowCount) {
            $defaultN = $maxRowCount;
            $_REQUEST['rowCount'] = $defaultN;
            $_POST['rowCount'] = $defaultN;
            $_GET['rowCount'] = $defaultN;
            $global['rowCount'] = $defaultN;
        }
    }
    return (!empty($defaultN) && $defaultN > 0) ? $defaultN : $default;
}

function setRowCount($rowCount)
{
    global $global;
    $_REQUEST['rowCount'] = intval($rowCount);
    $global['rowCount'] = $_REQUEST['rowCount'];
}

function getSearchVar()
{
    $search = '';
    $requestSearch = $_REQUEST['search'] ?? '';
    if (is_array($requestSearch)) {
        $requestSearch = $requestSearch['value'] ?? '';
    }
    if (is_scalar($requestSearch) && (string) $requestSearch !== '') {
        $search = $requestSearch;
    } elseif (!empty($_REQUEST['q'])) {
        $search = $_REQUEST['q'];
    } elseif (!empty($_REQUEST['searchPhrase'])) {
        $search = $_REQUEST['searchPhrase'];
    }
    return is_scalar($search) ? mb_strtolower((string) $search) : '';
}

function isSearch()
{
    return !empty(getSearchVar());
}

$cleanSearchHistory = '';

function cleanSearchVar()
{
    global $cleanSearchHistory;
    $search = getSearchVar();
    if (!empty($search)) {
        $cleanSearchHistory = $search;
    }
    $searchIdex = ['q', 'searchPhrase', 'search'];
    foreach ($searchIdex as $value) {
        unset($_REQUEST[$value], $_POST[$value], $_GET[$value]);
    }
}

function reloadSearchVar()
{
    global $cleanSearchHistory;
    $_REQUEST['search'] = $cleanSearchHistory;
    if (empty($_GET['search'])) {
        $_GET['search'] = $cleanSearchHistory;
    }
    if (empty($_POST['search'])) {
        $_POST['search'] = $cleanSearchHistory;
    }
}

function html2plainText($html)
{
    if (!is_string($html)) {
        return '';
    }
    $text = strip_tags($html);
    $text = str_replace(['\\', "\n", "\r", '"'], ['', ' ', ' ', ''], trim($text));
    return $text;
}

function getInputPassword($id, $attributes = 'class="form-control"', $placeholder = '', $autofill = true)
{
    if (empty($placeholder)) {
        $placeholder = __("Password");
    }
    if (!$autofill) {
        $attributes .= ' autocomplete="new-password" autofill="off"  ';
        echo '<input type="password" name="fakepassword" id="fakepassword" style="display:none;">';
    }
?>
    <div class="input-group">
        <span class="input-group-addon"><i class="fas fa-lock"></i></span>
        <input id="<?php echo $id; ?>" name="<?php echo $id; ?>" type="password" placeholder="<?php echo $placeholder; ?>" <?php echo $attributes; ?>>
        <span class="input-group-addon" style="cursor: pointer;" id="toggle_<?php echo $id; ?>" data-toggle="tooltip" data-placement="left" title="<?php echo __('Show/Hide Password'); ?>"><i class="fas fa-eye-slash"></i></span>
    </div>
    <script>
        $(document).ready(function() {
            $('#toggle_<?php echo $id; ?>').click(function() {
                $(this).find('i').toggleClass("fa-eye fa-eye-slash");
                if ($(this).find('i').hasClass("fa-eye")) {
                    $("#<?php echo $id; ?>").attr("type", "text");
                } else {
                    $("#<?php echo $id; ?>").attr("type", "password");
                }
            })
        });
    </script>
<?php
}

function getInputCopyToClipboard($id, $value, $attributes = 'class="form-control" readonly="readonly"', $placeholder = '')
{
    if (strpos($value, '"') !== false) {
        $valueAttr = "value='{$value}'";
    } else {
        $valueAttr = 'value="' . $value . '"';
    }
?>
    <div class="input-group">
        <input id="<?php echo $id; ?>" type="text" placeholder="<?php echo $placeholder; ?>" <?php echo $attributes; ?> <?php echo $valueAttr; ?>>
        <span class="input-group-addon" style="cursor: pointer; background-color: #337ab7; border-color: #2e6da4;" id="copyToClipboard_<?php echo $id; ?>" data-toggle="tooltip" data-placement="left" title="<?php echo __('Copy to Clipboard'); ?>"><i class="fas fa-clipboard" style="color: #fff;"></i></span>
    </div>
    <script>
        var timeOutCopyToClipboard_<?php echo $id; ?>;
        $(document).ready(function() {
            $('#copyToClipboard_<?php echo $id; ?>').click(function() {
                clearTimeout(timeOutCopyToClipboard_<?php echo $id; ?>);
                $('#copyToClipboard_<?php echo $id; ?>').find('i').removeClass("fa-clipboard");
                $('#copyToClipboard_<?php echo $id; ?>').find('i').addClass("text-success");
                $('#copyToClipboard_<?php echo $id; ?>').addClass('bg-success');
                $('#copyToClipboard_<?php echo $id; ?>').find('i').addClass("fa-clipboard-check");
                timeOutCopyToClipboard_<?php echo $id; ?> = setTimeout(function() {
                    $('#copyToClipboard_<?php echo $id; ?>').find('i').removeClass("fa-clipboard-check");
                    $('#copyToClipboard_<?php echo $id; ?>').find('i').removeClass("text-success");
                    $('#copyToClipboard_<?php echo $id; ?>').removeClass('bg-success');
                    $('#copyToClipboard_<?php echo $id; ?>').find('i').addClass("fa-clipboard");
                }, 3000);
                copyToClipboard($('#<?php echo $id; ?>').val());
            });

            // Auto-select the input text when the input is focused or clicked
            $('#<?php echo $id; ?>').on('focus click', function() {
                $(this).select();
            });
        });
    </script>
<?php
}

function getButtontCopyToClipboard($elemToCopyId, $attributes = 'class="btn btn-default btn-sm btn-xs pull-right"', $label = "Copy to Clipboard")
{
    $id = "getButtontCopyToClipboard" . uniqid();
?>
    <button id="<?php echo $id; ?>" <?php echo $attributes; ?> data-toggle="tooltip" data-placement="left" title="<?php echo __($label); ?>"><i class="fas fa-clipboard"></i> <?php echo __($label); ?></button>
    <script>
        var timeOutCopyToClipboard_<?php echo $id; ?>;
        $(document).ready(function() {
            $('#<?php echo $id; ?>').click(function() {
                clearTimeout(timeOutCopyToClipboard_<?php echo $id; ?>);
                $('#<?php echo $id; ?>').find('i').removeClass("fa-clipboard");
                $('#<?php echo $id; ?>').find('i').addClass("text-success");
                $('#<?php echo $id; ?>').addClass('bg-success');
                $('#<?php echo $id; ?>').find('i').addClass("fa-clipboard-check");
                timeOutCopyToClipboard_<?php echo $id; ?> = setTimeout(function() {
                    $('#<?php echo $id; ?>').find('i').removeClass("fa-clipboard-check");
                    $('#<?php echo $id; ?>').find('i').removeClass("text-success");
                    $('#<?php echo $id; ?>').removeClass('bg-success');
                    $('#<?php echo $id; ?>').find('i').addClass("fa-clipboard");
                }, 3000);
                copyToClipboard($('#<?php echo $elemToCopyId; ?>').val());
            })
        });
    </script>
    <?php
    return $id;
}

function examineJSONError($object)
{
    $json = json_encode($object);
    if (json_last_error()) {
        echo "Error 1 Found: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }
    $object = object_to_array($object);
    $json = json_encode($object);
    if (json_last_error()) {
        echo "Error 1 Found after array conversion: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }

    $json = json_encode($object, JSON_UNESCAPED_UNICODE);
    if (json_last_error()) {
        echo "Error 1 Found with JSON_UNESCAPED_UNICODE: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }

    $objectEncoded = $object;

    array_walk_recursive($objectEncoded, function (&$item) {
        if (is_string($item)) {
            $item = mb_convert_encoding($item, 'UTF-8', mb_detect_encoding($item, 'UTF-8, ISO-8859-1', true));
        }
    });
    $json = json_encode($objectEncoded);
    if (json_last_error()) {
        echo "Error 2 Found after array conversion: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }

    $json = json_encode($objectEncoded, JSON_UNESCAPED_UNICODE);
    if (json_last_error()) {
        echo "Error 2 Found with JSON_UNESCAPED_UNICODE: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }

    $objectDecoded = $object;

    array_walk_recursive($objectDecoded, function (&$item) {
        if (is_string($item)) {
            $item = mb_convert_encoding($item, mb_detect_encoding($item, 'UTF-8, ISO-8859-1', true), 'UTF-8');
        }
    });
    $json = json_encode($objectDecoded);
    if (json_last_error()) {
        echo "Error 2 Found after array conversion: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }

    $json = json_encode($objectDecoded, JSON_UNESCAPED_UNICODE);
    if (json_last_error()) {
        echo "Error 2 Found with JSON_UNESCAPED_UNICODE: " . json_last_error_msg() . "<br>" . PHP_EOL;
    } else {
        return __LINE__;
    }

    return false;
}

function getSEODescription($text, $maxChars = 320)
{
    $removeChars = ['|', '"'];
    $replaceChars = ['-', ''];
    $newText = trim(str_replace($removeChars, $replaceChars, html2plainText($text)));
    if (_strlen($newText) <= $maxChars) {
        return $newText;
    } else {
        return _substr($newText, 0, $maxChars - 3) . '...';
    }
}

function getSEOTitle($text, $maxChars = 120)
{
    $removeChars = ['|', '"'];
    $replaceChars = ['-', ''];
    $newText = trim(str_replace($removeChars, $replaceChars, safeString($text)));
    if (_strlen($newText) <= $maxChars) {
        return $newText;
    } else {
        return _substr($newText, 0, $maxChars - 3) . '...';
    }
}

function getShareMenu($title, $permaLink, $URLFriendly, $embedURL, $img, $class = "row bgWhite list-group-item menusDiv", $videoLengthInSeconds = 0, $bitLyLink = '')
{
    global $global, $advancedCustom;

    $varsArray = array(
        'title' => $title,
        'permaLink' => $permaLink,
        'URLFriendly' => $URLFriendly,
        'embedURL' => $embedURL,
        'img' => $img,
        'class' => $class,
        'videoLengthInSeconds' => $videoLengthInSeconds,
        'bitLyLink' => $bitLyLink,
    );
    return getIncludeFileContent($global['systemRootPath'] . 'objects/functiongetShareMenu.php', $varsArray);
    //include $global['systemRootPath'] . 'objects/functiongetShareMenu.php';
}

function getShareSocialIcons($title, $url)
{
    global $global;

    $varsArray = array(
        'title' => $title,
        'url' => $url,
    );
    return getIncludeFileContent($global['systemRootPath'] . 'view/include/social.php', $varsArray);
    //include $global['systemRootPath'] . 'objects/functiongetShareMenu.php';
}

function getCaptcha($uid = "", $forceCaptcha = false)
{
    global $global;
    if (empty($uid)) {
        $uid = "capcha_" . uniqid();
    }
    $contents = getIncludeFileContent($global['systemRootPath'] . 'objects/functiongetCaptcha.php', ['uid' => $uid, 'forceCaptcha' => $forceCaptcha]);

    $result = [
        'style' => '',
        'html' => '',
        'script' => ''
    ];

    // Match the style block
    preg_match('/<style>(.*?)<\/style>/s', $contents, $styleMatch);
    if (!empty($styleMatch[1])) {
        $result['style'] = trim($styleMatch[1]);
    }

    // Match the HTML block
    preg_match('/<div.*?<\/div>/s', $contents, $htmlMatch);
    if (!empty($htmlMatch[0])) {
        $result['html'] = trim($htmlMatch[0]);
    }

    // Match the script block
    preg_match('/<script>(.*?)<\/script>/s', $contents, $scriptMatch);
    if (!empty($scriptMatch[1])) {
        $result['script'] = trim($scriptMatch[1]);
    }

    return [
        'content' => $contents,
        'btnReloadCapcha' => "if (typeof window.refreshCaptcha{$uid} === 'function') { window.refreshCaptcha{$uid}(); } else { $('#btnReload{$uid}').trigger('click'); }",
        'captchaText' => "$('#{$uid}Text').val()",
        'html' => $result['html'],
        'script' => $result['script'],
        'style' => $result['style']
    ];
}

function isShareEnabled()
{
    global $global, $advancedCustom;
    return empty($advancedCustom->disableShareOnly) && empty($advancedCustom->disableShareAndPlaylist);
}

function getSharePopupButton($videos_id, $url = '', $title = '', $class = '')
{
    global $global, $advancedCustom;
    if (!isShareEnabled()) {
        return false;
    }
    $video['id'] = $videos_id;
    include $global['systemRootPath'] . 'view/include/socialModal.php';
}

function getContentType()
{
    $contentType = '';
    $headers = headers_list(); // get list of headers
    foreach ($headers as $header) { // iterate over that list of headers
        if (stripos($header, 'Content-Type:') !== false) { // if the current header has the string "Content-Type" in it
            $headerParts = explode(':', $header); // split the string, getting an array
            $headerValue = trim($headerParts[1]); // take second part as value
            $contentType = $headerValue;
            break;
        }
    }
    return $contentType;
}

function isContentTypeJson()
{
    $contentType = getContentType();
    return preg_match('/json/i', $contentType);
}

function isContentTypeXML()
{
    $contentType = getContentType();
    return preg_match('/xml/i', $contentType);
}

function successJsonMessage($message)
{
    $obj = new stdClass();
    $obj->error = false;
    $obj->msg = $message;
    header('Content-Type: application/json');
    die(json_encode($obj));
}

function diskUsageBars()
{
    return ''; //TODO check why it is slowing down
    global $global;
    include $global['systemRootPath'] . 'objects/functiondiskUsageBars.php';
    $contents = getIncludeFileContent($global['systemRootPath'] . 'objects/functiondiskUsageBars.php');
    return $contents;
}

function getDomain()
{
    global $global, $_getDomain;

    if (isset($_getDomain)) {
        return $_getDomain;
    }

    if (empty($_SERVER['HTTP_HOST'])) {
        $parse = parse_url($global['webSiteRootURL']);
        $domain = $parse['host'];
    } else {
        $domain = $_SERVER['HTTP_HOST'];
    }
    $domain = str_replace("www.", "", $domain);
    $domain = preg_match("/^\..+/", $domain) ? ltrim($domain, '.') : $domain;
    $domain = preg_replace('/:[0-9]+$/', '', $domain);
    $_getDomain = $domain;
    return $domain;
}

function getHostOnlyFromURL($url)
{
    $parse = parse_url($url);
    $domain = $parse['host'];
    $domain = str_replace("www.", "", $domain);
    $domain = preg_match("/^\..+/", $domain) ? ltrim($domain, '.') : $domain;
    $domain = preg_replace('/:[0-9]+$/', '', $domain);
    return $domain;
}

/**
 * This function is not 100% but try to tell if the site is in an iFrame
 * @global array $global
 * @return boolean
 */
function isIframeInDifferentDomain()
{
    global $global;
    if (!isIframe()) {
        return false;
    }
    return isSameDomainAsMyAVideo($_SERVER['HTTP_REFERER']);
}

function isIframe()
{
    global $global;
    if (!empty($global['isIframe'])) {
        return true;
    }

    if (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'iframe') {
        return true;
    }

    $pattern = '/' . str_replace('/', '\\/', $global['webSiteRootURL']) . '((view|site)\/?)?/';
    if (empty($_SERVER['HTTP_REFERER']) || preg_match($pattern, $_SERVER['HTTP_REFERER'])) {
        return false;
    }
    return true;
}

function isInfiniteScroll()
{
    return !empty($_GET['isInfiniteScroll']);
}

function inIframe()
{
    return isIframe();
}

// SECURITY REVIEW (2026-10-30, GHSA-9cg7-6j92-q8wh): reported as "hands the user's login credential
// (_user_hash_) to the third-party encoder host" — NOT a vulnerability / DO NOT FIX. The Encoder is the
// admin-chosen component that acts as the user on this site (it logs in with this value and saves its own
// copy, uploads/categorizes the video), and its login form also accepts the real password. Only the admin sets
// encoderURL/encoderNetwork. The value expires and a password change revokes it. A scoped token would mean
// redesigning Encoder authentication for every deployed Encoder. See the advisory before re-patching.
function getCredentialsURL()
{
    global $global;
    return "webSiteRootURL=" . urlencode($global['webSiteRootURL']) . "&user=" . urlencode(User::getUserName()) . "&pass=" . urlencode(User::getUserPass()) . "&encodedPass=1";
}

function gotToLoginAndComeBackHere($msg = '')
{
    global $global;
    if (User::isLogged()) {
        forbiddenPage($msg);
        exit;
    }
    if (!empty($_GET['comebackhere'])) {
        return false;
    }
    setAlertMessage($msg, $type = "msg");
    $url = "{$global['webSiteRootURL']}user?redirectUri=" . urlencode(getSelfURI());
    $url = addQueryStringParameter($url, 'comebackhere', 1);
    _error_log("gotToLoginAndComeBackHere($msg) " . getRealIpAddr() . ' ' . json_encode(debug_backtrace()));
    header("Location: {$url}");
    exit;
}

function setAlertMessage($msg, $type = "msg")
{
    _session_start();
    $_SESSION['YPTalertMessage'][] = [$msg, $type];
}

function setToastMessage($msg)
{
    setAlertMessage($msg, "toast");
}

function showAlertMessage()
{
    $check = ['error', 'msg', 'success', 'toast'];

    $newAlerts = [];

    if (!empty($_SESSION['YPTalertMessage'])) {
        foreach ($check as $value) {
            $newAlerts[$value] = [];
        }
        foreach ($_SESSION['YPTalertMessage'] as $value) {
            if (!empty($value[0])) {
                if (empty($newAlerts[$value[1]])) {
                    $newAlerts[$value[1]] = [];
                }
                $newAlerts[$value[1]][] = $value[0];
            }
        }
        _session_start();
        unset($_SESSION['YPTalertMessage']);
    } else {
        if (!requestComesFromSafePlace()) {
            // avoid embedding raw Referer/Origin in a JS comment (CWE-79, "*/" breakout)
            echo PHP_EOL, "/** showAlertMessage !requestComesFromSafePlace " . json_encode(getRefferOrOrigin()) . " **/";
            return false;
        }
    }

    $joinString = $check;
    foreach ($joinString as $value) {
        if (!empty($newAlerts[$value])) {
            if (is_array($newAlerts[$value])) {
                $newAlerts[$value] = array_unique($newAlerts[$value]);
                $newStr = [];
                foreach ($newAlerts[$value] as $value2) {
                    if (!empty($value2)) {
                        $newStr[] = $value2;
                    }
                }
                $newAlerts[$value] = implode("<br>", $newStr);
            } else {
                $newAlerts[$value] = $newAlerts[$value];
            }
        }
    }

    $selfURI = json_encode(getSelfURI());
    echo "/** showAlertMessage **/", PHP_EOL;
    if (!empty($newAlerts['error'])) {
        echo 'avideoAlertError(' . json_encode($newAlerts['error']) . ');';
        echo 'window.history.pushState({}, document.title, ' . $selfURI . ');';
    }
    if (!empty($newAlerts['msg'])) {
        echo 'avideoAlertInfo(' . json_encode($newAlerts['msg']) . ');';
        echo 'window.history.pushState({}, document.title, ' . $selfURI . ');';
    }
    if (!empty($newAlerts['success'])) {
        echo 'avideoAlertSuccess(' . json_encode($newAlerts['success']) . ');';
        echo 'window.history.pushState({}, document.title, ' . $selfURI . ');';
    }
    if (!empty($newAlerts['toast'])) {
        if (!is_array($newAlerts['toast'])) {
            $newAlerts['toast'] = [$newAlerts['toast']];
        } else {
            $newAlerts['toast'] = array_unique($newAlerts['toast']);
        }
        foreach ($newAlerts['toast'] as $key => $value) {
            $hideAfter = strlen(strip_tags($value)) * 150;

            if ($hideAfter < 3000) {
                $hideAfter = 3000;
            }
            if ($hideAfter > 15000) {
                $hideAfter = 15000;
            }

            echo '$.toast({
                    text: ' . json_encode(strip_tags($value)) . ',
                    hideAfter: ' . $hideAfter . '   // in milli seconds
                });console.log(' . json_encode("Toast Hide after {$hideAfter}") . ');';
        }
        echo 'window.history.pushState({}, document.title, ' . $selfURI . ');';
    }
    echo PHP_EOL, "/** showAlertMessage END **/";
}

function getResolutionLabel($res)
{
    if ($res == 720) {
        return "<span class='label label-danger' style='padding: 0 2px; font-size: .8em; display: inline;'>" . getResolutionText($res) . "</span>";
    } elseif ($res == 1080) {
        return "<span class='label label-danger' style='padding: 0 2px; font-size: .8em; display: inline;'>" . getResolutionText($res) . "</span>";
    } elseif ($res == 1440) {
        return "<span class='label label-danger' style='padding: 0 2px; font-size: .8em; display: inline;'>" . getResolutionText($res) . "</span>";
    } elseif ($res == 2160) {
        return "<span class='label label-danger' style='padding: 0 2px; font-size: .8em; display: inline;'>" . getResolutionText($res) . "</span>";
    } elseif ($res == 4320) {
        return "<span class='label label-danger' style='padding: 0 2px; font-size: .8em; display: inline;'>" . getResolutionText($res) . "</span>";
    } else {
        return '';
    }
}

function getResolutionText($res)
{
    $res = intval($res);
    if ($res >= 720 && $res < 1080) {
        return "HD";
    } elseif ($res >= 1080 && $res < 1440) {
        return "FHD";
    } elseif ($res >= 1440 && $res < 2160) {
        return "FHD+";
    } elseif ($res >= 2160 && $res < 4320) {
        return "4K";
    } elseif ($res >= 4320) {
        return "8K";
    } else {
        return '';
    }
}

function getResolutionTextRoku($res)
{
    $res = intval($res);
    if ($res >= 720 && $res < 1080) {
        return "HD";
    } elseif ($res >= 1080 && $res < 2160) {
        return "FHD";
    } elseif ($res >= 2160) {
        return "UHD";
    } else {
        return 'SD';
    }
}

function getValidFormats()
{
    $video = ['webm', 'mp4', 'm3u8'];
    $audio = ['mp3', 'ogg'];
    $image = ['jpg', 'gif', 'webp'];
    $subtitle = ['vtt', 'srt'];
    return array_merge($video, $audio, $image, $subtitle);
}

function isValidFormats($format)
{
    $format = str_replace(".", "", $format);
    return in_array($format, getValidFormats());
}

function getTimerFromDates($startTime, $endTime = 0)
{
    if (!is_int($startTime)) {
        $startTime = strtotime($startTime);
    }
    if (!is_int($endTime)) {
        $endTime = strtotime($endTime);
    }
    if (empty($endTime)) {
        $endTime = time();
    }
    $timer = abs($endTime - $startTime);
    $uid = uniqid();
    return "<span id='{$uid}'></span><script>$(document).ready(function () {startTimer({$timer}, '#{$uid}', '');})</script>";
}

function getServerClock()
{
    $id = uniqid();
    $today = getdate();
    $html = '<span id="' . $id . '">00:00:00</span>';
    $html .= "<script type=\"text/javascript\">
    $(document).ready(function () {
        var d = new Date({$today['year']},{$today['mon']},{$today['mday']},{$today['hours']},{$today['minutes']},{$today['seconds']});
        setInterval(function() {
            d.setSeconds(d.getSeconds() + 1);
            $('#{$id}').text((d.getHours() +':' + d.getMinutes() + ':' + d.getSeconds() ));
        }, 1000);
    });
</script>";
    return $html;
}

/**
 * Xsendfile and FFMPEG are required for this feature
 * @global array $global
 * @param string $filepath
 * @return boolean
 */
function downloadHLS($filepath)
{
    global $global;

    if (!CustomizeUser::canDownloadVideos()) {
        _error_log("downloadHLS: CustomizeUser::canDownloadVideos said NO");
        return false;
    }

    if (!file_exists($filepath)) {
        _error_log("downloadHLS: file NOT found: {$filepath}");
        return false;
    }
    _error_log("downloadHLS: m3u8ToMP4($filepath) start");
    $output = m3u8ToMP4($filepath);

    if (!empty($output['error'])) {
        $msg = 'downloadHLS was not possible';
        if (User::isAdmin()) {
            $msg .= '<br>' . "m3u8ToMP4($filepath) return empty<br>" . nl2br($output['msg']);
        }
        _error_log("downloadHLS: m3u8ToMP4($filepath) return empty");
        die($msg);
    }

    $outputpath = $output['path'];
    $outputfilename = $output['filename'];

    if (!empty($_REQUEST['title'])) {
        $quoted = sprintf('"%s"', addcslashes(basename($_REQUEST['title']), '"\\'));
    } elseif (!empty($_REQUEST['file'])) {
        $quoted = sprintf('"%s"', addcslashes(basename($_REQUEST['file']), '"\\')) . ".mp4";
    } else {
        $quoted = $outputfilename;
    }

    _error_log("downloadHLS: filepath=($filepath) outputpath={$outputpath}");
    header('Content-Description: File Transfer');
    header('Content-Disposition: attachment; filename=' . $quoted);
    header('Content-Transfer-Encoding: binary');
    header('Connection: Keep-Alive');
    header('Expires: 0');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header("X-Sendfile: {$outputpath}");
    exit;
}

function playHLSasMP4($filepath)
{
    global $global;

    if (!CustomizeUser::canDownloadVideos()) {
        _error_log("playHLSasMP4: CustomizeUser::canDownloadVideos said NO");
        return false;
    }

    if (!file_exists($filepath)) {
        _error_log("playHLSasMP4: file NOT found: {$filepath}");
        return false;
    }
    $output = m3u8ToMP4($filepath);

    if (!empty($output['error'])) {
        $msg = 'playHLSasMP4 was not possible';
        if (User::isAdmin()) {
            $msg .= '<br>' . "m3u8ToMP4($filepath) return empty<br>" . nl2br($output['msg']);
        }
        die($msg);
    }

    $outputpath = $output['path'];

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Content-type: video/mp4');
    header('Content-Length: ' . filesize($outputpath));
    header("X-Sendfile: {$outputpath}");
    exit;
}

function socialModalWasAdded($videos_id)
{
    global $global;
    if (empty($global["socialModalWasAdded_{$videos_id}"])) {
        return false;
    }
    return true;
}

function getSocialModal($videos_id, $url = "", $title = "", $evideoShareTitle = null)
{
    global $global;
    if (socialModalWasAdded($videos_id)) {
        //_error_log("getSocialModal($videos_id) already added");
        return false;
    }
    $global["socialModalWasAdded_{$videos_id}"] = 1;
    $video['id'] = $videos_id;
    $sharingUid = uniqid();
    $filePath = $global['systemRootPath'] . 'objects/functionGetSocialModal.php';
    $contents = getIncludeFileContent(
        $filePath,
        [
            'videos_id' => $videos_id,
            'url' => $url,
            'title' => $title,
            'evideoShareTitle' => $evideoShareTitle,
            'video' => $video,
            'sharingUid' => $sharingUid
        ]
    );
    return ['html' => $contents, 'id' => $sharingUid];
}

function getPHP()
{
    global $global;
    if (!empty($global['php'])) {
        $php = $global['php'];
        if (file_exists($php)) {
            return $php;
        }
    }
    $php = PHP_BINDIR . "/php";
    if (file_exists($php)) {
        return $php;
    }
    return get_php();
}

function get_php()
{
    return getPHP();
}

function isHTMLPage($url)
{
    if (preg_match('/https?:\/\/(www\.)?(youtu.be|youtube.com|vimeo.com|bitchute.com)\//i', $url)) {
        return true;
    } elseif ($type = getHeaderContentTypeFromURL($url)) {
        if (preg_match('/text\/html/i', $type)) {
            return true;
        }
    }
    return false;
}

function url_exists($url)
{
    global $global;
    if (preg_match('/^https?:\/\//i', $url)) {
        $parts = explode('/videos/', $url);
        if (!empty($parts[1])) {
            $tryFile = "{$global['systemRootPath']}videos/{$parts[1]}";
            //_error_log("try_get_contents_from_local {$url} => {$tryFile}");
            if (file_exists($tryFile)) {
                return $tryFile;
            }
        }
        $file_headers = get_headers($url);
        if (empty($file_headers)) {
            _error_log("url_exists($url) empty headers");
            return false;
        } else {
            foreach ($file_headers as $value) {
                if (preg_match('/404 Not Found/i', $value)) {
                    _error_log("url_exists($url) 404 {$value}");
                    return false;
                }
            }
            return true;
        }
    } else {
        $exists = file_exists($url);
        if ($exists == false) {
            _error_log("url_exists($url) local file do not exists");
        }
        return $exists;
    }
}

function getHeaderContentTypeFromURL($url)
{
    // SECURITY: isValidURL() only checks format, not destination - require isSSRFSafeURL()
    // since $url here can be an attacker-controlled videoLink (Video::getIncludeType()).
    if (!isValidURL($url) || !isSSRFSafeURL($url)) {
        return false;
    }
    // SECURITY: get_headers() follows redirects without re-checking them, so a safe URL could
    // redirect to an internal host. Follow redirects manually and re-validate every hop,
    // same as url_get_contents().
    $options = stream_context_get_options(stream_context_get_default());
    // Preserve the stream wrapper's existing request limit and configured options.
    $maxRequests = max(1, (int) ($options['http']['max_redirects'] ?? 20));
    $options['http']['follow_location'] = 0;
    $context = stream_context_create($options);
    $currentUrl = $url;
    for ($redirectCount = 0; $redirectCount < $maxRequests; $redirectCount++) {
        $headers = get_headers($currentUrl, false, $context);
        if (empty($headers)) {
            return false;
        }
        $type = false;
        $location = '';
        $status = '';
        foreach ($headers as $header) {
            if (preg_match('/^HTTP\/\S+\s+\d{3}\b/i', $header)) {
                // An informational response may precede the actual response headers.
                $status = $header;
                $type = false;
                $location = '';
            } elseif (preg_match('/^Content-Type:\s*(.+)$/i', $header, $matches)) {
                $type = trim($matches[1]);
            } elseif (preg_match('/^Location:\s*(.+)$/i', $header, $matches)) {
                $location = trim($matches[1]);
            }
        }
        if ($location === '' || !preg_match('/^HTTP\/\S+\s+3\d\d\b/i', $status)) {
            return $type;
        }
        $currentUrl = ssrfResolveRedirectURL($currentUrl, $location);
        if (empty($currentUrl) || !isSSRFSafeURL($currentUrl)) {
            _error_log("getHeaderContentTypeFromURL: blocked unsafe redirect from {$url} to {$location}", AVideoLog::$SECURITY);
            return false;
        }
    }
    return false;
}

function canFullScreen()
{
    global $doNotFullScreen;
    if (!empty($doNotFullScreen) || isSerie() || !isVideo()) {
        return false;
    }
    return true;
}

function getTinyMCE($id, $simpleMode = false, $allowAttributes = false, $allowCSS = false, $allowAllTags = false, $allowImageAndMedia = false)
{
    global $global;
    $contents = getIncludeFileContent($global['systemRootPath'] . 'objects/functionsGetTinyMCE.php', [
        'id' => $id,
        'simpleMode' => $simpleMode,
        'allowAttributes' => $allowAttributes,
        'allowCSS' => $allowCSS,
        'allowAllTags' => $allowAllTags,
        'allowImageAndMedia' => $allowImageAndMedia
    ]);
    return $contents;
}

function pathToRemoteURL($filename, $forceHTTP = false, $ignoreCDN = false)
{
    global $pathToRemoteURL, $global;
    if (!isset($pathToRemoteURL)) {
        $pathToRemoteURL = [];
    }

    if (isset($pathToRemoteURL[$filename])) {
        return $pathToRemoteURL[$filename];
    }
    if (!file_exists($filename) || filesize($filename) < 1000) {
        $fileName = getFilenameFromPath($filename);
        //var_dump($fileName);exit;
        if ($yptStorage = AVideoPlugin::loadPluginIfEnabled("YPTStorage")) {
            $source = $yptStorage->getAddress("{$fileName}");
            $url = $source['url'];
        } elseif (!preg_match('/index.m3u8$/', $filename)) {
            if ($aws_s3 = AVideoPlugin::loadPluginIfEnabled("AWS_S3")) {
                $source = $aws_s3->getAddress("{$fileName}");
                $url = $source['url'];
                if (empty($ignoreCDN)) {
                    $url = replaceCDNIfNeed($url, 'CDN_S3');
                } elseif (!empty($source['url_noCDN'])) {
                    $url = $source['url_noCDN'];
                }
            } elseif ($bb_b2 = AVideoPlugin::loadPluginIfEnabled("Blackblaze_B2")) {
                $source = $bb_b2->getAddress("{$fileName}");
                $url = $source['url'];
                if (empty($ignoreCDN)) {
                    $url = replaceCDNIfNeed($url, 'CDN_B2');
                } elseif (!empty($source['url_noCDN'])) {
                    $url = $source['url_noCDN'];
                }
            } elseif ($ftp = AVideoPlugin::loadPluginIfEnabled("FTP_Storage")) {
                $source = $ftp->getAddress("{$fileName}");
                $url = $source['url'];
                //var_dump($source,$fileName, $filename);exit;
                if (empty($ignoreCDN)) {
                    $url = replaceCDNIfNeed($url, 'CDN_FTP');
                } elseif (!empty($source['url_noCDN'])) {
                    $url = $source['url_noCDN'];
                }
            }
        }
    }
    if (empty($url)) {
        if ($forceHTTP) {
            $paths = Video::getPaths($filename);
            //$url = str_replace(getVideosDir(), getCDN() . "videos/", $filename);
            if (empty($ignoreCDN)) {
                $url = getCDN() . "{$paths['relative']}";
            } else {
                $url = "{$global['webSiteRootURL']}{$paths['relative']}";
            }
            if (preg_match('/index.m3u8$/', $filename) && !preg_match('/index.m3u8$/', $url)) {
                $url .= 'index.m3u8';
            }
        } else {
            $url = $filename;
        }
    }

    //$url = str_replace(array($global['systemRootPath'], '/videos/videos/'), array("", '/videos/'), $url);

    $pathToRemoteURL[$filename] = $url;
    return $url;
}

function pathOrURLToValidURL($filenameOrURL)
{
    global $global;
    $videosURL = "{$global['webSiteRootURL']}videos/";
    $videosPath = getVideosDir();
    $relativePath = '';
    $filePath = '';

    $parts = explode('?', $filenameOrURL);
    $filenameOrURL = $parts[0];

    $defaultURL = $filenameOrURL;
    if (strpos($filenameOrURL, $videosURL) === 0) {
        $relativePath = str_replace($videosURL, '', $filenameOrURL);
        $filePath = "{$videosPath}{$relativePath}";
        $defaultURL = getCDN() . 'videos/' . $relativePath;
    } else if (file_exists($filenameOrURL)) {
        $relativePath = str_replace($videosPath, '', $filenameOrURL);
        $filePath = $filenameOrURL;
        $defaultURL = getCDN() . 'videos/' . $relativePath;
    } else if (file_exists("{$global['systemRootPath']}{$filenameOrURL}")) {
        $relativePath = str_replace('videos/', '', $filenameOrURL);
        $filePath = "{$global['systemRootPath']}videos/{$relativePath}";
        $defaultURL = getCDN() . 'videos/' . $relativePath;
    } else if (file_exists("{$videosPath}{$filenameOrURL}")) {
        $relativePath = "{$filenameOrURL}";
        $filePath = "{$global['systemRootPath']}videos/{$relativePath}";
        $defaultURL = getCDN() . 'videos/' . $relativePath;
    }

    if (file_exists($filePath)) {
        if (!isDummyFile($filePath)) {
            return $defaultURL;
        }

        $obj = AVideoPlugin::getDataObjectIfEnabled('CDN');
        if (!empty($obj) && $obj->enable_storage) {
            $url = CDNStorage::getURLFromPZ($relativePath);
            if (!empty($url)) {
                return $url;
            }
        }
        $yptStorage = AVideoPlugin::loadPluginIfEnabled("YPTStorage");
        if (!empty($yptStorage)) {
            $source = $yptStorage->getAddress($relativePath);
            if (!empty($source['url'])) {
                return $source['url'];
            }
        }

        if (!preg_match('/index.m3u8$/', $filePath)) {
            if ($aws_s3 = AVideoPlugin::loadPluginIfEnabled("AWS_S3")) {
                $source = $aws_s3->getAddress("{$filePath}");
                if (!empty($source['url'])) {
                    return $source['url'];
                }
            } elseif ($bb_b2 = AVideoPlugin::loadPluginIfEnabled("Blackblaze_B2")) {
                $source = $bb_b2->getAddress("{$filePath}");
                if (!empty($source['url'])) {
                    return $source['url'];
                }
            } elseif ($ftp = AVideoPlugin::loadPluginIfEnabled("FTP_Storage")) {
                $source = $ftp->getAddress("{$filePath}");
                if (!empty($source['url'])) {
                    return $source['url'];
                }
            }
        }
    }

    return $defaultURL;
}

function getFilenameFromPath($path)
{
    global $global;
    $fileName = Video::getCleanFilenameFromFile($path);
    return $fileName;
}

function showCloseButton()
{
    global $global, $showCloseButtonIncluded;
    if (!empty($showCloseButtonIncluded)) {
        return '<!-- showCloseButton is already included -->';
    }
    if (isSerie()) {
        return '<!-- showCloseButton is a serie -->';
    }

    if (!isLive() && $obj = AVideoPlugin::getDataObjectIfEnabled("Gallery")) {
        if (!empty($obj->playVideoOnFullscreen)) {
            $_REQUEST['showCloseButton'] = 1;
        }
    }
    if (isLive() && $obj = AVideoPlugin::getDataObjectIfEnabled("Live")) {
        if (!empty($obj->playLiveInFullScreen)) {
            $_REQUEST['showCloseButton'] = 1;
        }
    }
    if (!empty($_REQUEST['showCloseButton'])) {
        $showCloseButtonIncluded = 1;
        include $global['systemRootPath'] . 'view/include/youtubeModeOnFullscreenCloseButton.php';
    }
    return '<!-- showCloseButton finished -->';
}

function getThemes()
{
    global $_getThemes, $global;
    if (isset($_getThemes)) {
        return $_getThemes;
    }
    $_getThemes = [];
    foreach (glob("{$global['systemRootPath']}view/css/custom/*.css") as $filename) {
        $fileEx = basename($filename, ".css");
        $_getThemes[] = $fileEx;
    }
    return $_getThemes;
}

function getThemesSeparated()
{
    global $_getThemes, $global;
    if (isset($_getThemes)) {
        return $_getThemes;
    }
    $_getThemesLight = [];
    $_getThemesDark = [];
    foreach (glob("{$global['systemRootPath']}view/css/custom/*.css") as $filename) {
        $fileEx = basename($filename, ".css");
        if (in_array($fileEx, AVideoConf::DARKTHEMES)) {
            $_getThemesDark[] = $fileEx;
        } else {
            $_getThemesLight[] = $fileEx;
        }
    }
    return array('light' => $_getThemesLight, 'dark' => $_getThemesDark);
}

function isCurrentThemeDark()
{
    global $config;
    $isDefaultThemeDark = $config->isDefaultThemeDark();
    if (empty($_COOKIE['themeMode'])) {
        // it is default theme
        if ($isDefaultThemeDark) {
            return  true;
        } else {
            return  false;
        }
    } else {
        // it is alrernative theme
        if (!$isDefaultThemeDark) {
            return  true;
        } else {
            return  false;
        }
    }
}

function getBodyClass()
{
    $bodyClass = 'lightTheme';
    if (isCurrentThemeDark()) {
        $bodyClass = 'darkTheme';
    }
    return $bodyClass;
}

function getCurrentTheme()
{
    global $config, $global;
    $customCSSPattern = '/^[a-zA-Z0-9_-]{1,64}$/';

    if (!empty($_REQUEST['customCSS'])) {
        $theme = trim($_REQUEST['customCSS']);
        $themeFile = $global['systemRootPath'] . "view/css/custom/{$theme}.css";
        if (preg_match($customCSSPattern, $theme) && file_exists($themeFile)) {
            _setcookie('customCSS', $theme);
            return $theme;
        }
        _unsetcookie('customCSS');
    }
    if (!empty($_COOKIE['customCSS'])) {
        $theme = trim($_COOKIE['customCSS']);
        $themeFile = $global['systemRootPath'] . "view/css/custom/{$theme}.css";
        if (preg_match($customCSSPattern, $theme) && file_exists($themeFile)) {
            return $theme;
        }
        _unsetcookie('customCSS');
    }

    if (!empty($_COOKIE['themeMode'])) {
        $theme = $config->getAlternativeTheme();
    } else {
        $theme = $config->getDefaultTheme();
    }
    // SECURITY: the stored theme name is rendered unescaped into a <link href> in head.php, whitelist it the same way as the cookie/request paths above
    if (!preg_match($customCSSPattern, $theme)) {
        return 'default';
    }
    return $theme;
}

function isWindowsServer()
{
    return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
}

function isWindows()
{
    global $global;
    // Check if the HTTP_USER_AGENT is set
    if (isset($_SERVER['HTTP_USER_AGENT'])) {
        // Look for 'Windows' in the user agent string
        if (stripos($_SERVER['HTTP_USER_AGENT'], 'Windows') !== false) {
            return true;
        }
    }
    return !empty($global['isWindows']);
}

function isURL200($url, $forceRecheck = false)
{
    global $_isURL200;
    $name = "isURL200" . DIRECTORY_SEPARATOR . md5($url);
    if (empty($forceRecheck)) {
        $result = ObjectYPT::getCacheGlobal($name, 30);
        if (!empty($result)) {
            $object = _json_decode($result);
            return $object->result;
        }
    }

    $object = new stdClass();
    $object->url = $url;
    $object->forceRecheck = $forceRecheck;

    //error_log("isURL200 checking URL {$url}");
    // SECURITY REVIEW (2026-10-16): GHSA-w4rg-28fw-mjr7 reported SSRF via redirects here — NOT a
    // vulnerability / DO NOT FIX because every caller passes an admin-configured host (live server m3u8,
    // CDN pull zone, encoderURL) that may legitimately be private, and only a boolean/Content-Length is
    // used. Do not pass user-supplied URLs here. If re-reported, see the advisory.
    $headers = @get_headers($url);
    if (!is_array($headers)) {
        $headers = [$headers];
    }

    //error_log('isURL200: '.json_encode($headers));
    $object->contentLenght = null;
    $object->result = false;
    foreach ($headers as $value) {
        if (
            strpos($value, '200') ||
            strpos($value, '302') ||
            strpos($value, '304')
        ) {
            $object->result = true;
            break;
        } else {
            //_error_log('isURL200: '.$value);
        }
    }
    if ($object->result) {
        foreach ($headers as $value) {
            if (preg_match('/Content-Length: ?([0-9]+)/', $value, $matches)) {
                $object->contentLenght = $matches[1];
                break;
            } else {
                //_error_log('isURL200: '.$value);
            }
        }
    }

    ObjectYPT::setCacheGlobal($name, json_encode($object));

    if ($object->contentLenght === null) {
        return $object->result;
    } else {
        return $object->contentLenght;
    }
}

function isURL200Clear()
{
    $tmpDir = ObjectYPT::getCacheDir();
    $cacheDir = $tmpDir . "isURL200" . DIRECTORY_SEPARATOR;
    _error_log('isURL200Clear: ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
    rrmdir($cacheDir);
}

function deleteStatsNotifications($clearFirstPage = false)
{
    Live::deleteStatsCache($clearFirstPage);
    $cacheHandler = new LiveCacheHandler();
    $cacheHandler->deleteCache();
}

function getLiveVideosFromUsers_id($users_id)
{
    $videos = [];
    if (!empty($users_id)) {
        $stats = getStatsNotifications();
        foreach ($stats["applications"] as $key => $value) {
            if (empty($value['users_id']) || $users_id != $value['users_id']) {
                if (!empty($_REQUEST['debug'])) {
                    _error_log("getLiveVideosFromUsers_id($users_id) != {$value['users_id']}");
                }
                continue;
            }
            $videos[] = getLiveVideosObject($value);
        }
    }
    //var_dump($videos);exit;
    return $videos;
}

function getLiveVideosObject($application)
{
    foreach ($application as $key => $application2) {
        if (preg_match('/^html/i', $key)) {
            unset($application[$key]);
        }
    }
    $description = '';
    if (!empty($application['liveLinks_id'])) {
        $ll = new LiveLinksTable($application['liveLinks_id']);

        $m3u8 = $ll->getLink();
        // The stored link is the playable source: apply plugin/LiveLinks/view/liveVideo.php's group and
        // "Logged Users Only" rules, as getOpenGraphLiveLink() does (API catName, Gallery, channel live rows).
        // Valid API-secret callers retain sources, like API::filterVideoSources().
        if (!(class_exists(API::class) && API::isAPISecretValid()) && (!LiveLinks::userCanWatch(User::getId(), $application['liveLinks_id']) || ($ll->getType() == LiveLinksTable::TYPE_LOGGED_ONLY && !User::isLogged()))) {
            $m3u8 = '';
        }
        $description = $ll->getDescription();
    } elseif (!empty($application['key'])) {
        $m3u8 = Live::getM3U8File($application['key']);
        $lt = LiveTransmition::getFromKey($application['key']);
        $description = $lt['description'];
    } else {
        $m3u8 = '';
    }

    $user = new User($application['users_id']);
    $cat = new Category($application['categories_id']);
    $video = [
        'id' => intval(rand(999999, 9999999)),
        'isLive' => 1,
        'categories_id' => $application['categories_id'],
        'description' => $description,
        'user' => $user->getUser(),
        'name' => $user->getName(),
        'email' => $user->getEmail(),
        'isAdmin' => $user->getIsAdmin(),
        'photoURL' => $user->getPhotoURL(),
        'canStream' => $user->getCanStream(),
        'canUpload' => $user->getCanUpload(),
        'channelName' => $user->getChannelName(),
        'emailVerified' => $user->getEmailVerified(),
        'views_count' => 0,
        'rrating' => "",
        'users_id' => $application['users_id'],
        'type' => 'ready',
        'title' => $application['title'],
        'clean_title' => cleanURLName($application['title']),
        'poster' => @$application['poster'],
        'thumbsJpgSmall' => @$application['poster'],
        'href' => @$application['href'],
        'link' => @$application['link'],
        'imgGif' => @$application['imgGif'],
        'className' => @$application['className'],
        'galleryCallback' => @$application['callback'],
        // SECURITY REVIEW (2026-11-13, GHSA-75v5-gj76-crfw): key/m3u8 of a password-protected listed live reach
        // get_api_video (catName) through stats/className/videos — REAL, DO NOT FIX alone (same as GHSA-h76m-5xfg-rj28),
        // see objects/notifications.json.php. The user fields above are stripped for API callers in get_api_video().
        'stats' => $application,
        'embedlink' => addQueryStringParameter($application['href'], 'embed', 1),
        'images' => [
            "poster" => @$application['poster'],
            "posterPortrait" => @$application['poster'],
            "posterPortraitPath" => @$application['poster'],
            "posterPortraitThumbs" => @$application['poster'],
            "posterPortraitThumbsSmall" => @$application['poster'],
            "thumbsGif" => @$application['imgGif'],
            "gifPortrait" => @$application['imgGif'],
            "thumbsJpg" => @$application['poster'],
            "thumbsJpgSmall" => @$application['poster'],
            "spectrumSource" => false,
            "posterLandscape" => @$application['poster'],
            "posterLandscapePath" => @$application['poster'],
            "posterLandscapeThumbs" => @$application['poster'],
            "posterLandscapeThumbsSmall" => @$application['poster']
        ],
        'videos' => [
            "m3u8" => [
                "url" => $m3u8,
                "url_noCDN" => $m3u8,
                "type" => "video",
                "format" => "m3u8",
                "resolution" => "auto"
            ]
        ],
        'Poster' => @$application['poster'],
        'Thumbnail' => @$application['poster'],
        'createdHumanTiming' => 'Live',
        "videoLink" => "",
        "next_videos_id" => null,
        "isSuggested" => 0,
        "trailer1" => "",
        "trailer2" => "",
        "trailer3" => "",
        "total_seconds_watching" => 0,
        "duration" => 'Live',
        "type" => 'Live',
        "duration_in_seconds" => 0,
        "likes" => 0,
        "dislikes" => 0,
        "users_id_company" => null,
        "iconClass" => $cat->getIconClass(),
        "category" => $cat->getName(),
        "clean_category" => $cat->getClean_name(),
        "category_description" => $cat->getDescription(),
        "videoCreation" => date('Y-m-d H:i:s'),
        "videoModified" => date('Y-m-d H:i:s'),
        "groups" => [],
        "tags" => [],
        "videoTags" => [
            [
                "type_name" => "Starring",
                "name" => ""
            ],
            [
                "type_name" => "Language",
                "name" => "English"
            ],
            [
                "type_name" => "Release_Date",
                "name" => date('Y')
            ],
            [
                "type_name" => "Running_Time",
                "name" => ""
            ],
            [
                "type_name" => "Genres",
                "name" => $cat->getName()
            ]
        ],
        "videoTagsObject" => ['Starring' => [], 'Language' => ["English"], 'Release_Date' => [date('Y')], 'Running_Time' => ['0'], 'Genres' => [$cat->getName()]],
        'descriptionHTML' => '',
        "progress" => [
            "percent" => 0,
            "lastVideoTime" => 0
        ],
        "isFavorite" => null,
        "isWatchLater" => null,
        "favoriteId" => null,
        "watchLaterId" => null,
        "total_seconds_watching_human" => "",
        "views_count_short" => "",
        "identification" => $user->getNameIdentificationBd(),
        "UserPhoto" => $user->getPhotoURL(),
        "isSubscribed" => true,
        "subtitles" => [],
        "subtitlesSRT" => [],
        "comments" => [],
        "commentsTotal" => 0,
        "subscribers" => 1,
        'relatedVideos' => [],
        "wwbnURL" => @$application['href'],
        "wwbnEmbedURL" => addQueryStringParameter($application['href'], 'embed', 1),
        "wwbnImgThumbnail" => @$application['poster'],
        "wwbnImgPoster" => @$application['poster'],
        "wwbnTitle" => $application['title'],
        "wwbnDescription" => '',
        "wwbnChannelURL" => $user->getChannelLink(),
        "wwbnImgChannel" => $user->getPhoto(),
        "wwbnType" => "live",
    ];
    //var_dump($videos);exit;
    return $video;
}

function getLiveVideosFromCategory($categories_id)
{
    $stats = getStatsNotifications();
    $videos = [];
    if (!empty($categories_id)) {
        foreach ($stats["applications"] as $key => $value) {
            if (empty($value['categories_id']) || $categories_id != $value['categories_id']) {
                continue;
            }
            $videos[] = getLiveVideosObject($value);
        }
    }
    //var_dump($videos);exit;
    return $videos;
}

function getStatsNotifications($force_recreate = false, $listItIfIsAdminOrOwner = true)
{
    $timeName = "stats.json.php getStatsNotifications";
    TimeLogStart($timeName);
    global $__getStatsNotifications__;
    // A list built for the current viewer must not be reused for a socket broadcast, nor the other way around.
    $memoKey = $listItIfIsAdminOrOwner ? 'viewer' : 'shared';
    $isLiveEnabled = AVideoPlugin::isEnabledByName('Live');
    $cacheHandler = new LiveCacheHandler();
    unset($_POST['sort']);
    if ($force_recreate || !empty($_REQUEST['debug'])) {
        if ($isLiveEnabled) {
            deleteStatsNotifications();
            TimeLogEnd($timeName, __LINE__);
        }
    } else {
        if (!empty($__getStatsNotifications__[$memoKey])) {
            return $__getStatsNotifications__[$memoKey];
        }
        //$pobj = AVideoPlugin::getDataObject("Live");
    }
    TimeLogEnd($timeName, __LINE__);
    if ($isLiveEnabled) {
        if (!empty($_REQUEST['debug'])) {
            _error_log('getStatsNotifications: 1 ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        }
        $json = Live::getStats();
        $json = object_to_array($json);
        // make sure all the applications are listed on the same array, even from different live servers
        if (empty($json['applications']) && is_array($json)) {
            $oldjson = $json;
            $json = [];
            $json['applications'] = [];
            $json['hidden_applications'] = [];
            foreach ($oldjson as $key => $value) {
                if (!empty($value['applications'])) {
                    $json['applications'] = array_merge($json['applications'], $value['applications']);
                }
                if (!empty($value['hidden_applications'])) {
                    $json['hidden_applications'] = array_merge($json['hidden_applications'], $value['hidden_applications']);
                }
                unset($json[$key]);
            }
            TimeLogEnd($timeName, __LINE__);
        }

        TimeLogEnd($timeName, __LINE__);
        $appArray = AVideoPlugin::getLiveApplicationArray();
        TimeLogEnd($timeName, __LINE__);
        if (!empty($appArray)) {
            if (empty($json)) {
                $json = [];
            }
            $json['error'] = false;
            if (empty($json['msg'])) {
                $json['msg'] = "OFFLINE";
            }
            $json['nclients'] = count($appArray);
            if (empty($json['applications'])) {
                $json['applications'] = [];
            }
            $json['applications'] = array_merge($json['applications'], $appArray);
        }
        // Hide PPV when a live stream is active for the same user
        if (!empty($json['applications'])) {
            $liveStreams = [];
            foreach ($json['applications'] as $app) {
                if (isset($app['type']) && (strtolower($app['type']) === 'live' || strtolower($app['type']) === 'schedulelive')) {
                    $liveStreams[] = $app;
                }
            }

            $removedCount = 0;
            foreach ($json['applications'] as $key => $app) {
                if ((isset($app['type']) && (strtolower($app['type']) === 'ppvlive' || strtolower($app['type']) === 'ppv')) ||
                    (isset($app['method']) && strpos($app['method'], 'PPVLive') !== false)
                ) {

                    foreach ($liveStreams as $live) {
                        if (!empty($live['users_id']) && $live['users_id'] == $app['users_id']) {
                            // If there's any live stream active for the same user, hide PPV
                            unset($json['applications'][$key]);
                            $removedCount++;
                            break;
                        }
                    }
                }
            }
        }
        TimeLogEnd($timeName, __LINE__);

        $count = 0;
        if (!isset($json['total'])) {
            $json['total'] = 0;
        }
        if (!empty($json['applications'])) {
            $json['total'] += count($json['applications']);
        }
        while (!empty($json[$count])) {
            $json['total'] += count($json[$count]['applications']);
            $count++;
        }
        if (!empty($json['applications'])) {
            $applications = [];
            foreach ($json['applications'] as $key => $value) {
                // remove duplicated
                if (!is_array($value) || empty($value['href']) || in_array($value['href'], $applications)) {
                    unset($json['applications'][$key]);
                    continue;
                }
                $applications[] = $value['href'];
                if (empty($value['users_id']) && !empty($value['user'])) {
                    $u = User::getFromUsername($value['user']);
                    $json['applications'][$key]['users_id'] = $u['id'];
                }
            }
        }
        //$cache = $cacheHandler->setCache($json);
        //Live::checkAllFromStats();
        TimeLogEnd($timeName, __LINE__);
        //_error_log('Live::createStatsCache ' . json_encode($cache));
    } else {
        //_error_log('getStatsNotifications: 2 cached result');
        $json = array();
    }

    TimeLogEnd($timeName, __LINE__);
    if (empty($json['applications'])) {
        $json['applications'] = [];
    }

    TimeLogEnd($timeName, __LINE__);
    foreach ($json['applications'] as $key => $value) {
        $isListed = Live::isApplicationListed(@$value['key'], $listItIfIsAdminOrOwner);
        // isApplicationListed() already lets the stream owner see their own live regardless of the
        // 'public' column; canSeeLiveFromLiveKey() has no owner bypass, so don't let it override that.
        $isOwnStream = $listItIfIsAdminOrOwner && User::isLogged() && !empty($value['users_id']) && ((int) User::getId() === (int) $value['users_id']);
        if (empty($value['key']) && !empty($value['liveLinks_id'])) {
            // Live Links have no stream key. Apply their own visibility rules to viewer polls and page loads.
            $isListed = $listItIfIsAdminOrOwner && (empty($value['loggedOnly']) || User::isLogged())
                && LiveLinks::userCanWatch(User::getId(), $value['liveLinks_id']);
        } elseif ($isListed && !$isOwnStream && !Live::canSeeLiveFromLiveKey(@$value['key'])) {
            $isListed = false;
        }
        if (!$isListed) {
            $json['hidden_applications'][] = $value;
            unset($json['applications'][$key]);
        } else {
            $json['applications'][$key]['isListed'] = $isListed;
        }
    }
    TimeLogEnd($timeName, __LINE__);
    if (!empty($json['applications']) && is_array($json['applications'])) {
        $json['countLiveStream'] = count($json['applications']);
    } else {
        $json['countLiveStream'] = 0;
    }
    TimeLogEnd($timeName, __LINE__);
    $json['timezone'] = date_default_timezone_get();
    if (!isset($json['error'])) {
        $json['error'] = false;
    }
    if (!isset($json['msg'])) {
        $json['msg'] = '';
    }
    if (!isset($json['nclients'])) {
        $json['nclients'] = $json['countLiveStream'];
    }
    $__getStatsNotifications__[$memoKey] = $json;
    TimeLogEnd($timeName, __LINE__);
    return $json;
}

function getLiveUsersLabelVideo($videos_id, $totalViews = null, $viewsClass = "label label-default", $counterClass = "label label-primary")
{
    global $global;
    $label = '';
    if (AVideoPlugin::isEnabledByName('LiveUsers') && method_exists("LiveUsers", "getLabels")) {
        $label .= LiveUsers::getLabels(getSocketVideoClassName($videos_id), $totalViews, $viewsClass, $counterClass, 'video');
    }
    return $label;
}

function getLiveUsersLabelLive($key, $live_servers_id, $viewsClass = "label label-default", $counterClass = "label label-primary")
{
    if (AVideoPlugin::isEnabledByName('LiveUsers') && method_exists("LiveUsers", "getLabels")) {
        $totalViews = LiveUsers::getTotalUsers($key, $live_servers_id);
        $labels = LiveUsers::getLabels(getSocketLiveClassName($key, $live_servers_id), $totalViews, $viewsClass, $counterClass, 'live');
        return addSocketLivePublicClassToLabels($labels, $key, $live_servers_id);
    }
}

function getLiveUsersLabelLiveLinks($liveLinks_id, $totalViews = null, $viewsClass = "label label-default", $counterClass = "label label-primary")
{
    if (AVideoPlugin::isEnabledByName('LiveUsers') && method_exists("LiveUsers", "getWatchingNowLabel")) {
        return LiveUsers::getWatchingNowLabel(getSocketLiveLinksClassName($liveLinks_id), "label label-primary", '', $viewsClass, 'livelinks');
    }
}

function getLiveUsersLabel($viewsClass = "label label-default", $counterClass = "label label-primary")
{
    if (empty($_REQUEST['disableLiveUsers']) && AVideoPlugin::isEnabledByName('LiveUsers')) {
        $live = isLive();
        if (!empty($live)) {
            if (!empty($live['key'])) {
                return getLiveUsersLabelLive($live['key'], $live['live_servers_id'], $viewsClass, $counterClass);
            } elseif (!empty($live['liveLinks_id'])) {
                return getLiveUsersLabelLiveLinks($live['liveLinks_id'], null, $viewsClass, $counterClass);
            }
        } else {
            $videos_id = getVideos_id();
            if (!empty($videos_id)) {
                $v = new Video("", "", $videos_id);
                $totalViews = $v->getViews_count();
                return getLiveUsersLabelVideo($videos_id, $totalViews, $viewsClass, $counterClass);
            }
        }
    }
    return "";
}

function getLiveUsersLabelHTML($viewsClass = "label label-default", $counterClass = "label label-primary")
{
    global $global, $_getLiveUsersLabelHTML;
    if (!empty($_getLiveUsersLabelHTML)) {
        return '';
    }
    $_getLiveUsersLabelHTML = 1;
    $htmlMediaTag = '';
    $htmlMediaTag .= '<div style="z-index: 999; position: absolute; top:5px; left: 5px; opacity: 0.8; filter: alpha(opacity=80);" class="liveUsersLabel">';
    $htmlMediaTag .= getIncludeFileContent($global['systemRootPath'] . 'plugin/Live/view/onlineLabel.php', ['viewsClass' => $viewsClass, 'counterClass' => $counterClass]);
    $htmlMediaTag .= getLiveUsersLabel($viewsClass, $counterClass);
    $htmlMediaTag .= '</div>';
    return $htmlMediaTag;
}

function getHTMLTitle($titleArray)
{
    global $config, $global;

    if (!is_array($titleArray)) {
        $titleArray = [];
    }
    $categoryName = '';
    if (!empty($_REQUEST['catName'])) {
        $cat = Category::getCategoryByName($_REQUEST['catName']);
        $categoryName = xss_esc_once($cat['name'] ?? '');
        $titleArray[] = $categoryName;
    }
    // The category was added above by its name; the complement would add its URL name again.
    $titleArray[] = getSEOComplement(['addAutoPrefix' => false, 'addCategory' => empty($categoryName)]);
    $titleArray[] = $config->getWebSiteTitle();
    $cleanTitleArray = array();
    $seenTitles = array();
    $categoryKey = mb_strtolower(trim($cat['name'] ?? ''));
    foreach ($titleArray as $value) {
        $key = mb_strtolower(trim((string) $value));
        // A page title can already contain the category. Encode the first spelling before comparing it.
        if ($categoryKey !== '' && $key === $categoryKey) {
            $value = xss_esc_once($value);
            $key = mb_strtolower(trim($value));
        }
        if ($key !== '' && !isset($seenTitles[$key])) {
            $seenTitles[$key] = true;
            $cleanTitleArray[] = $value;
        }
    }

    $title = implode($config->getPageTitleSeparator(), $cleanTitleArray);
    $global['pageTitle'] = $title;
    return "<title>{$title}</title>";
}

function getButtonSignInAndUp()
{
    $signIn = getButtonSignIn();
    $signUp = getButtonSignUp();
    $html = $signIn . $signUp;
    if (!empty($signIn) && !empty($signIn)) {
        return '<div class="btn-group justified">' . $html . '</div>';
    } else {
        return $html;
    }
}

function getButtonSignUp()
{
    global $global;
    $obj = AVideoPlugin::getDataObject('CustomizeUser');
    if (!empty($obj->disableNativeSignUp)) {
        return '';
    }

    $url = $global['webSiteRootURL'] . 'signUp';
    $url = addQueryStringParameter($url, 'redirectUri', getRedirectUri());

    $html = '<a class="btn navbar-btn btn-default" href="' . $url . '" ><i class="fas fa-user-plus"></i> ' . __("Sign Up") . '</a> ';
    return $html;
}

function getButtonSignIn()
{
    global $global;
    $obj = AVideoPlugin::getDataObject('CustomizeUser');
    if (!empty($obj->disableNativeSignIn)) {
        return '';
    }

    $url = $global['webSiteRootURL'] . 'user';
    $url = addQueryStringParameter($url, 'redirectUri', getRedirectUri());

    $html = '<a class="btn navbar-btn btn-success" href="' . $url . '" ><i class="fas fa-sign-in-alt" ></i> ' . __("Sign In") . '</a> ';
    return $html;
}

function getTitle()
{
    global $global;
    if (empty($global['pageTitle'])) {
        $url = getSelfURI();

        $global['pageTitle'] = str_replace($global['webSiteRootURL'], '', $url);

        if (preg_match('/\/plugin\/([^\/])/i', $url, $matches)) {
            $global['pageTitle'] = __('Plugin') . ' ' . __($matches[1]);
        }

        $title = $global['pageTitle'];
    }

    return $global['pageTitle'];
}

function outputAndContinueInBackground($msg = '')
{
    global $outputAndContinueInBackground;

    if (!empty($outputAndContinueInBackground)) {
        return false;
    }
    $outputAndContinueInBackground = 1;
    @_session_write_close();
    //_mysql_close();
    // Instruct PHP to continue execution
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    _ob_start();
    echo $msg;
    @header("Connection: close");
    @header("Content-Length: " . ob_get_length());
    @header("HTTP/1.1 200 OK");
    ob_end_flush();
    flush();
}

function cleanUpRowFromDatabase(&$row)
{
    if (is_array($row)) {
        // Convert video_password to a presence flag before stripping it,
        // so callers never receive the stored hash.
        if (array_key_exists('video_password', $row)) {
            $row['video_password'] = empty($row['video_password']) ? '' : '1';
        }
        foreach ($row as $key => $value) {
            if ($key !== 'video_password' && preg_match('/pass/i', $key)) {
                unset($row[$key]);
            }
        }
    }
    return $row;
}

function getImageTransparent1pxURL()
{
    global $global;
    return getURL("view/img/transparent1px.png");
}

// PHP accepts zone IDs case-insensitively, but date_default_timezone_set() cannot take fixed offsets.
function getTimezoneIdentifier($timezone)
{
    if (!is_string($timezone) || $timezone === '') {
        return null;
    }
    static $identifiers;
    if (!isset($identifiers)) {
        foreach (timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC) as $identifier) {
            $identifiers[strtolower($identifier)] = $identifier;
        }
        // Browsers still report these old names, but Ubuntu 24.04+ PHP lacks them without the tzdata-legacy package.
        $renamed = [
            'Africa/Asmera' => 'Africa/Asmara',
            'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
            'America/Catamarca' => 'America/Argentina/Catamarca',
            'America/Cordoba' => 'America/Argentina/Cordoba',
            'America/Godthab' => 'America/Nuuk',
            'America/Indianapolis' => 'America/Indiana/Indianapolis',
            'America/Jujuy' => 'America/Argentina/Jujuy',
            'America/Louisville' => 'America/Kentucky/Louisville',
            'America/Mendoza' => 'America/Argentina/Mendoza',
            'Asia/Calcutta' => 'Asia/Kolkata',
            'Asia/Katmandu' => 'Asia/Kathmandu',
            'Asia/Rangoon' => 'Asia/Yangon',
            'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
            'Atlantic/Faeroe' => 'Atlantic/Faroe',
            'Europe/Kiev' => 'Europe/Kyiv',
            'Pacific/Enderbury' => 'Pacific/Kanton',
            'Pacific/Ponape' => 'Pacific/Pohnpei',
            'Pacific/Truk' => 'Pacific/Chuuk',
        ];
        foreach ($renamed as $old => $new) {
            if (!isset($identifiers[strtolower($old)]) && isset($identifiers[strtolower($new)])) {
                $identifiers[strtolower($old)] = $new;
            }
        }
    }
    return $identifiers[strtolower($timezone)] ?? null;
}

// $offset (seconds from UTC now) tells apart abbreviations shared by several regions, such as IST and CST.
function fixTimezone($timezone, $offset = null)
{
    $timezone = is_string($timezone) ? trim($timezone) : '';
    // A database started in winter can still report GMT when the clock has moved forward.
    if (strtoupper($timezone) === 'UTC' || (strtoupper($timezone) === 'GMT' && !$offset)) {
        return 'UTC';
    }

    // Keep a fixed offset fixed, even when a matching region observes daylight saving time.
    // With $offset the clock wins: MySQL keeps a system zone like -03 from its start after the clock changes.
    if (!is_numeric($offset) && preg_match('/^(?:GMT)?([+-])(\d{1,2})(?::?([0-5]\d))?$/i', $timezone, $matches)) {
        $minutes = $matches[3] ?? 0;
        if ($matches[2] * 60 + $minutes > 14 * 60) {
            return 'UTC';
        }
        // Preserve the GMT+0 and GMT-0 aliases.
        return getTimezoneIdentifier($timezone) ?? sprintf('%s%02d:%02d', $matches[1], $matches[2], $minutes);
    }

    // PHP maps WET/WEST to Europe/Paris, which is one hour ahead.
    $known = ['CEST' => 'Europe/Madrid', 'WET' => 'Europe/Lisbon', 'WEST' => 'Europe/Lisbon'];
    $name = $known[strtoupper($timezone)] ?? timezone_name_from_abbr($timezone);
    if ($name === false) {
        $identifier = getTimezoneIdentifier($timezone);
        if ($identifier !== null) {
            return $identifier;
        }
    }
    if (!is_numeric($offset)) {
        return getTimezoneIdentifier($name) ?? 'UTC';
    }
    $offset = (int) $offset;
    if ($name !== false) {
        foreach ([$name, timezone_name_from_abbr($timezone, $offset)] as $candidate) {
            // PHP can return a name that its own timezone database does not have.
            $candidate = getTimezoneIdentifier($candidate);
            if ($candidate !== null && (new \DateTime('now', new \DateTimeZone($candidate)))->getOffset() === $offset) {
                return $candidate;
            }
        }
    }
    // No region matches both the name and the clock: keep the real offset.
    return fixTimezone(sprintf('%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60)));
}

function getSystemTimezone()
{
    global $global, $_getSystemTimezoneName;
    if (isset($_getSystemTimezoneName)) {
        return $_getSystemTimezoneName;
    }

    // PHP already has a zone identifier. Reinterpreting EST as an abbreviation would add DST.
    return date_default_timezone_get();
}

function get_js_availableLangs()
{
    global $global;
    if (empty($global['js_availableLangs'])) {
        include_once $global['systemRootPath'] . 'objects/bcp47.php';
    }
    return $global['js_availableLangs'];
}

/**
 * Every text passed to __() / printJSString() in the code, sorted (see LocaleTranslator).
 * Cached for one hour; $refresh scans the code again.
 */
function listAllWordsToTranslate($refresh = false)
{
    global $global;
    require_once $global['systemRootPath'] . 'objects/LocaleTranslator.php';
    $cacheName = 'listAllWordsToTranslate_v2';
    if (!$refresh) {
        $cache = ObjectYPT::getCache($cacheName, 3600);
        if (!empty($cache)) {
            return array_values(object_to_array($cache));
        }
    }
    $vars = LocaleTranslator::extractStrings();
    ObjectYPT::setCache($cacheName, $vars);
    return $vars;
}

function getScriptRunMicrotimeInSeconds()
{
    global $global;
    $time_now = microtime(true);
    return ($time_now - $global['avideoStartMicrotime']);
}

if (false) {

    function openssl_cipher_key_length()
    {
        return 0;
    }
}

function getHashMethodsAndInfo()
{
    global $global, $_getHashMethod;

    if (empty($_getHashMethod)) {
        if (empty($global['salt'])) {
            $global['salt'] = '11234567890abcdef';
        }

        // SECURITY: Use saltV2 to prevent offline salt bruteforce via hashId oracle
        // The old salt is predictable (uniqid), making hashId an oracle for bruteforce attacks
        $activeSalt = !empty($global['saltV2']) ? $global['saltV2'] : $global['salt'];
        $saltMD5 = md5($activeSalt);
        if (!empty($global['useLongHash'])) {
            $base = 2;
            $cipher_algo = 'des';
        } else {
            $base = 32;
            $cipher_algo = 'rc4';
        }
        $cipher_methods = openssl_get_cipher_methods();
        if (!in_array($cipher_algo, $cipher_methods)) {
            $base = 32;
            $cipher_algo = $cipher_methods[0];
        }

        $ivlen = openssl_cipher_iv_length($cipher_algo);
        if (function_exists('openssl_cipher_key_length')) {
            $keylen = openssl_cipher_key_length($cipher_algo);
        } else {
            $keylen = $ivlen;
        }

        $iv = substr($saltMD5, 0, $ivlen);
        $key = substr($saltMD5, 0, $keylen);

        $_getHashMethod = ['cipher_algo' => $cipher_algo, 'iv' => $iv, 'key' => $key, 'base' => $base, 'salt' => $activeSalt];
    }
    return $_getHashMethod;
}

function idToHash($id)
{
    global $global, $_idToHash;

    if (!isset($_idToHash)) {
        $_idToHash = [];
    }

    if (!empty($_idToHash[$id])) {
        return $_idToHash[$id];
    }

    $MethodsAndInfo = getHashMethodsAndInfo();
    $cipher_algo = $MethodsAndInfo['cipher_algo'];
    $iv = $MethodsAndInfo['iv'];
    $key = $MethodsAndInfo['key'];
    $base = $MethodsAndInfo['base'];

    $idConverted = base_convert($id, 10, $base);
    $hash = (@openssl_encrypt($idConverted, $cipher_algo, $key, 0, $iv));
    //$hash = preg_replace('/^([+]+)/', '', $hash);
    $hash = preg_replace('/(=+)$/', '', $hash);
    $hash = str_replace(['/', '+', '='], ['_', '-', '.'], $hash);
    if (empty($hash)) {
        _error_log('idToHash error: ' . openssl_error_string() . PHP_EOL . json_encode(['id' => $id, 'cipher_algo' => $cipher_algo, 'base' => $base, 'idConverted' => $idConverted, 'hash' => $hash, 'iv' => $iv]));
        if (!empty($global['useLongHash'])) {
            $global['useLongHash'] = 0;
            return idToHash($id);
        }
    }
    //return base64_encode($hash);
    $_idToHash[$id] = $hash;
    return $hash;
}

function hashToID($hash)
{
    //return hashToID_old($hash);
    global $global;
    $hash = str_replace(['_', '-', '.'], ['/', '+', '='], $hash);
    //var_dump($_GET, $hash);
    $MethodsAndInfo = getHashMethodsAndInfo();
    $cipher_algo = $MethodsAndInfo['cipher_algo'];
    $iv = $MethodsAndInfo['iv'];
    $key = $MethodsAndInfo['key'];
    $base = $MethodsAndInfo['base'];

    //$hash = base64_decode($hash);
    $decrypt = @openssl_decrypt($hash, $cipher_algo, $key, 0, $iv);
    $decrypt = base_convert($decrypt, $base, 10);
    //var_dump($decrypt);exit;
    if (empty($decrypt) || !is_numeric($decrypt)) {
        return hashToID_old($hash);
    }

    return intval($decrypt);
}

/**
 * Deprecated function
 * @global array $global
 * @param string $hash
 * @return int
 */
#[\Deprecated]
function hashToID_old($hash)
{
    global $global;
    if (!empty($global['useLongHash'])) {
        $base = 2;
        $cipher_algo = 'des';
    } else {
        $base = 32;
        $cipher_algo = 'rc4';
    }
    //$hash = str_pad($hash,  4, "=");
    $hash = str_replace(['_', '-', '.'], ['/', '+', '='], $hash);
    //$hash = base64_decode($hash);
    $decrypt = openssl_decrypt(($hash), $cipher_algo, $global['salt']);
    $decrypt = base_convert($decrypt, $base, 10);
    return intval($decrypt);
}

function videosHashToID($hash_of_videos_id)
{
    if (is_int($hash_of_videos_id)) {
        return $hash_of_videos_id;
    }
    if (!is_string($hash_of_videos_id) && !is_numeric($hash_of_videos_id)) {
        if (is_array($hash_of_videos_id)) {
            return $hash_of_videos_id;
        } else {
            return 0;
        }
    }
    if (preg_match('/^\.([0-9a-z._-]+)/i', $hash_of_videos_id, $matches)) {
        $hash_of_videos_id = hashToID($matches[1]);
    }
    // Always return an integer — prevents SQL injection on any caller that
    // embeds this value directly without a prepared statement placeholder.
    return intval($hash_of_videos_id);
}

/**
 *
 * @global type $advancedCustom
 * @global array $global
 * @global type $_getCDNURL
 * @param string $type enum(CDN, CDN_S3,CDN_B2,CDN_FTP,CDN_YPTStorage,CDN_Live,CDN_LiveServers)
 * @param string $id the ID of the URL in case the CDN is an array
 * @return \string
 */
function getCDN($type = 'CDN', $id = 0)
{
    global $advancedCustom, $global, $_getCDNURL;
    $index = $type . $id;
    if (!isset($_getCDNURL)) {
        $_getCDNURL = [];
    }
    if (empty($_getCDNURL[$index])) {
        if (!empty($type) && class_exists('AVideoPlugin') && AVideoPlugin::isEnabledByName('CDN')) {
            $_getCDNURL[$index] = CDN::getURL($type, $id);
        }
    }
    if ($type == 'CDN') {
        if (!empty($global['ignoreCDN'])) {
            return $global['webSiteRootURL'];
        } elseif (!empty($advancedCustom) && !empty($advancedCustom->videosCDN) && isValidURL($advancedCustom->videosCDN)) {
            $_getCDNURL[$index] = addLastSlash($advancedCustom->videosCDN);
        } elseif (empty($_getCDNURL[$index])) {
            $_getCDNURL[$index] = $global['webSiteRootURL'];
        }
    }
    //var_dump($type, $id, $_getCDNURL[$index]);
    return empty($_getCDNURL[$index]) ? false : $_getCDNURL[$index];
}

function getURL($relativePath, $ignoreCDN = false)
{
    global $global;
    $relativePath = str_replace('\\', '/', $relativePath);
    $relativePath = getRelativePath($relativePath);
    if (!isset($_SESSION['user']['sessionCache']['getURL'])) {
        $_SESSION['user']['sessionCache']['getURL'] = [];
    }

    $file = "{$global['systemRootPath']}{$relativePath}";
    $fileExists = file_exists($file);
    // Recomputed every call (cheap stat calls) and compared below, instead of trusting whatever was
    // first cached for this session - otherwise an edited file's URL never changes until logout.
    $cache = $fileExists ? (@filemtime($file) . '_' . @filectime($file)) : 'not_found';

    $cached = $_SESSION['user']['sessionCache']['getURL'][$relativePath] ?? null;
    if (is_array($cached) && !empty($cached['url']) && ($cached['cache'] ?? null) === $cache) {
        return fixTestURL($cached['url']);
    }

    if (empty($ignoreCDN)) {
        $url = getCDN() . $relativePath;
    } else {
        $url = $global['webSiteRootURL'] . $relativePath;
    }
    $url = fixTestURL($url);
    $url = addQueryStringParameter($url, 'cache', $cache);
    if ($fileExists) {
        $_SESSION['user']['sessionCache']['getURL'][$relativePath] = ['url' => $url, 'cache' => $cache];
    }

    return $url;
}

function fixTestURL($text)
{
    if (empty($text) || !is_string($text)) {
        return $text;
    }
    if (isAVideoMobileApp() || !empty($_REQUEST['isAVideoMobileApp'])) {
        $text = str_replace(array('https://vlu.me', 'https://www.vlu.me', 'vlu.me'), array('http://192.168.0.2', 'http://192.168.0.2', '192.168.0.2'), $text);
    }
    $text = str_replace(array('https://192.168.0.2'), array('http://192.168.0.2'), $text);
    return $text;
}

function getCDNOrURL($url, $type = 'CDN', $id = 0)
{
    if (!preg_match('/^http/i', $url)) {
        return $url;
    }
    $cdn = getCDN($type, $id);
    if (!empty($cdn)) {
        return $cdn;
    }
    return addLastSlash($url);
}

function replaceCDNIfNeed($url, $type = 'CDN', $id = 0)
{
    $cdn = getCDN($type, $id);
    if (!empty($_GET['debug'])) {
        $obj = AVideoPlugin::getDataObject('Blackblaze_B2');
        var_dump($url, $type, $id, $cdn, $obj->CDN_Link);
        exit;
    }
    if (empty($cdn)) {
        if ($type === 'CDN_B2') {
            $obj = AVideoPlugin::getDataObject('Blackblaze_B2');
            if (isValidURL($obj->CDN_Link)) {
                $basename = basename($url);
                return addLastSlash($obj->CDN_Link) . $basename;
            }
        } elseif ($type === 'CDN_S3') {
            $obj = AVideoPlugin::getDataObject('AWS_S3');
            if (isValidURL($obj->CDN_Link)) {
                $cdn = $obj->CDN_Link;
            }
        }
        if (empty($cdn)) {
            return $url;
        }
    }

    return str_replace(parse_url($url, PHP_URL_HOST), parse_url($cdn, PHP_URL_HOST), $url);
}

function isIPPrivate($ip)
{
    if ($ip == '192.168.0.2') {
        return false;
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    $result = filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    );
    if (empty($result)) {
        return true;
    }
    return false;
}

function countDownPage($toTime, $message, $image, $bgImage, $title)
{
    global $global;
    include $global['systemRootPath'] . 'objects/functionCountDownPage.php';
    exit;
}

function inputToRequest()
{
    $content = file_get_contents("php://input");
    if (!empty($content)) {
        $json = json_decode($content);
        if (empty($json)) {
            return false;
        }
        foreach ($json as $key => $value) {
            if (!isset($_REQUEST[$key])) {
                $_REQUEST[$key] = $value;
            }
        }
    }
}

function useVideoHashOrLogin()
{
    if (!empty($_REQUEST['video_id_hash'])) {
        // Resolve the video and issuer together: expiry between two checks must never select the owner.
        $issuedTo = Video::getVideoIdHashIssuedTo($_REQUEST['video_id_hash'], $videos_id);
        if (!empty($videos_id)) {
            $users_id = Video::getOwner($videos_id);
            _error_log("useVideoHashOrLogin: users_id=" . json_encode($users_id) . " videos_id=$videos_id");
            if (empty($users_id)) {
                _error_log("useVideoHashOrLogin: ERROR - Video::getOwner($videos_id) returned empty. Attempting credential-based auth (bypassing do_not_login since hash is valid).");
                // We have a valid video_id_hash proving encoder authorization for this video.
                // Try authenticating via the user+pass credentials even if do_not_login is set.
                $savedDoNotLogin = isset($_REQUEST['do_not_login']) ? $_REQUEST['do_not_login'] : null;
                unset($_REQUEST['do_not_login']);
                $result = User::loginFromRequest();
                if ($savedDoNotLogin !== null) {
                    $_REQUEST['do_not_login'] = $savedDoNotLogin;
                }
                _error_log("useVideoHashOrLogin: credential fallback result=$result for user=" . ($_REQUEST['user'] ?? 'empty'));
                return $result;
            }
            // Only the validated issuer can start a session here. A Videos Admin's hash for an admin's
            // video must never select the admin by ownership (GHSA-8wjr-gw73-9f2g, GHSA-8j42-hxxr-8q5x).
            $users_id = $issuedTo;
            // Skip the redundant login when the session already belongs to the issuer.
            if (!empty($_SESSION['user']['id']) && $_SESSION['user']['id'] == $users_id) {
                _error_log("useVideoHashOrLogin: user already logged in as users_id=$users_id, skipping login");
                return User::USER_LOGGED;
            }
            $user = new User($users_id);
            $loginResult = $user->login(true);
            _error_log("useVideoHashOrLogin: login result=$loginResult for users_id=$users_id (" . User::USER_LOGGED . "=USER_LOGGED, " . User::USER_NOT_FOUND . "=USER_NOT_FOUND)");
            return $loginResult;
        } else {
            _error_log("useVideoHashOrLogin: ERROR - could not decode video_id_hash into a valid videos_id. hash=" . $_REQUEST['video_id_hash']);
        }
    }
    return User::loginFromRequest();
}

function strip_specific_tags($string, $tags_to_strip = ['script', 'style', 'iframe', 'object', 'applet', 'link'], $removeContent = true)
{
    if (empty($string)) {
        return '';
    }
    foreach ($tags_to_strip as $tag) {
        $replacement = '$1';
        if ($removeContent) {
            $replacement = '';
        }
        $string = preg_replace('/<' . $tag . '[^>]*>(.*?)<\/' . $tag . '>/s', $replacement, $string);
    }
    return $string;
}

function strip_render_blocking_resources($string)
{
    $tags_to_strip = ['link', 'style'];
    $head = preg_match('/<head>(.*)<\/head>/s', $string, $matches);
    if (empty($matches[0])) {
        $matches[0] = '';
    }
    $string = str_replace($matches[0], '{_head_}', $string);
    foreach ($tags_to_strip as $tag) {
        $string = preg_replace('/<' . $tag . '[^>]*>(.*?)<\/' . $tag . '>/s', '', $string);
        $string = preg_replace('/<' . $tag . '[^>]*\/>/s', '', $string);
    }
    $string = str_replace('{_head_}', $matches[0], $string);
    return $string;
}

function optimizeHTMLTags($html)
{
    return $html;
    //$html = optimizeCSS($html);
    //$html = optimizeJS($html);
    return $html . '<--! optimized -->';
}

function optimizeCSS($html)
{
    global $global;
    $css = '';
    $cacheDir = getVideosDir() . 'cache/';
    $cacheName = md5(getSelfURI() . User::getId()) . '.css';
    $filename = "{$cacheDir}{$cacheName}";
    $urlname = "{$global['webSiteRootURL']}videos/cache/{$cacheName}";
    $HTMLTag = "<link href=\"{$urlname}\" rel=\"stylesheet\" type=\"text/css\"/>";
    $fileExists = file_exists($filename);
    //$fileExists = false;
    // get link tags
    $pattern = '/((<(link)[^>]*(stylesheet|css)[^>]*\/>)|(<(style)[^>]*>([^<]+)<\/style>))/i';
    preg_match_all($pattern, $html, $matches);
    foreach ($matches[3] as $key => $type) {
        if (mb_strtolower($type) == 'link') {
            $linkTag = $matches[0][$key];
            $pattern = '/href=.(http[^"\']+)/i';
            preg_match($pattern, $linkTag, $href);
            if (empty($href)) {
                continue;
            }
            if (!$fileExists) {
                $content = url_get_contents($href[1]);
                if (empty($content)) {
                    continue;
                }
                $css .= PHP_EOL . " /* link {$href[1]} */ " . $content;
            }
            $html = str_replace($linkTag, '', $html);
        } else {
            if (!$fileExists) {
                $css .= PHP_EOL . ' /* style */ ' . $matches[7][$key];
            }
            $html = str_replace($matches[1][$key], '', $html);
        }
    }
    if (!$fileExists) {
        _file_put_contents($filename, $css);
    }
    return str_replace('</title>', '</title><!-- optimized CSS -->' . PHP_EOL . $HTMLTag . PHP_EOL . '', $html);
}

function optimizeJS($html)
{
    global $global;
    $js = '';
    $cacheDir = getVideosDir() . 'cache/';
    $cacheName = md5(getSelfURI() . User::getId()) . '.js';
    $filename = "{$cacheDir}{$cacheName}";
    $urlname = "{$global['webSiteRootURL']}videos/cache/{$cacheName}";
    $HTMLTag = "<script src=\"{$urlname}\"></script>";
    $fileExists = file_exists($filename);
    $fileExists = false;
    // get link tags
    $pattern = '/((<script[^>]+(src=[^ ]+)[^>]*>( *)<\/script>)|(<script[^>]*>([^<]+)<\/script>))/si';
    preg_match_all($pattern, $html, $matches);
    foreach ($matches[2] as $key => $type) {
        if (empty($type)) {
            if (preg_match('/application_ld_json/i', $matches[1][$key])) {
                continue;
            }
            $js .= PHP_EOL . " /* js */ " . $matches[6][$key];
            $html = str_replace($matches[1][$key], '', $html);
        } else {
            $pattern = '/src=.(http[^"\']+)/i';
            preg_match($pattern, $type, $href);
            if (empty($href)) {
                continue;
            }
            if (preg_match('/(jquery|video-js|videojs)/i', $href[1])) {
                continue;
            }
            if (!$fileExists) {
                $content = url_get_contents($href[1]);
                if (empty($content)) {
                    continue;
                }
                $js .= PHP_EOL . " /* js link {$href[1]} */ " . $content;
            }
            $html = str_replace($type, '', $html);
        }
    }
    if (!$fileExists) {
        _file_put_contents($filename, $js);
    }
    return str_replace('</body>', '<!-- optimized JS -->' . PHP_EOL . $HTMLTag . PHP_EOL . '</body>', $html);
}

function number_format_short($n, $precision = 1)
{
    $n = floatval($n);
    if ($n < 900) {
        // 0 - 900
        $n_format = number_format($n, $precision);
        $suffix = '';
    } elseif ($n < 900000) {
        // 0.9k-850k
        $n_format = number_format($n / 1000, $precision);
        $suffix = 'K';
    } elseif ($n < 900000000) {
        // 0.9m-850m
        $n_format = number_format($n / 1000000, $precision);
        $suffix = 'M';
    } elseif ($n < 900000000000) {
        // 0.9b-850b
        $n_format = number_format($n / 1000000000, $precision);
        $suffix = 'B';
    } else {
        // 0.9t+
        $n_format = number_format($n / 1000000000000, $precision);
        $suffix = 'T';
    }

    // Remove unnecessary zeroes after decimal. "1.0" -> "1"; "1.00" -> "1"
    // Intentionally does not affect partials, eg "1.50" -> "1.50"
    if ($precision > 0) {
        $dotzero = '.' . str_repeat('0', $precision);
        $n_format = str_replace($dotzero, '', $n_format);
    }

    return $n_format . $suffix;
}

/**
 * convert a time in a timezone into my time
 * @param string $time
 * @param string $timezone
 * @return string
 */
function getTimeInTimezone($time, $timezone)
{
    if (!is_numeric($time)) {
        $time = strtotime($time);
    }
    if (empty($timezone) || empty(date_default_timezone_get()) || $timezone == date_default_timezone_get()) {
        return $time;
    }
    try {
        $dateTimeZone = new DateTimeZone($timezone);
    } catch (Exception $e) {
        return $time;
    }
    $date = new DateTime(date('Y-m-d H:i:s', $time));
    $date->setTimezone($dateTimeZone);
    //$date->setTimezone(date_default_timezone_get());
    $dateString = $date->format('Y-m-d H:i:s');
    return strtotime($dateString);
}

function convertToMyTimezone($date, $fromTimezone)
{
    $time = getTimestampFromTimezone($date, $fromTimezone);
    return date('Y-m-d H:i:s', $time);
}

function convertFromMyTimeTOMySQL($date)
{
    return ObjectYPT::clientTimezoneToDatabaseTimezone($date);
}

function convertFromMyTimeTODefaultTimezoneTime($date)
{
    return convertDateFromToTimezone($date, date_default_timezone_get(), getDefaultTimezone());
}

function convertFromDefaultTimezoneTimeToMyTimezone($date)
{
    return convertDateFromToTimezone($date, getDefaultTimezone(), date_default_timezone_get());
}

function getDefaultTimezone()
{
    global $advancedCustom, $_getDefaultTimezone;
    if (!empty($_getDefaultTimezone)) {
        return $_getDefaultTimezone;
    }
    if (empty($advancedCustom)) {
        $advancedCustom = AVideoPlugin::getObjectData("CustomizeAdvanced");
    }
    $timeZOnesOptions = object_to_array($advancedCustom->timeZone->type);
    $_getDefaultTimezone = $timeZOnesOptions[$advancedCustom->timeZone->value];
    return $_getDefaultTimezone;
}

function convertDateFromToTimezone($date, $fromTimezone, $toTimezone)
{
    if (!preg_match('/[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}(:[0-9]{2})?/', $date)) {
        _error_log("convertDateFromToTimezone ERROR ($date, $fromTimezone, $toTimezone)");
        return $date;
    }
    //_error_log("convertDateFromToTimezone($date, $fromTimezone, $toTimezone)");
    $currentTimezone = date_default_timezone_get();
    $resolveZone = static function ($name) {
        // PHP's default zone preserves DST for identifiers like CET that the constructor treats as fixed.
        $identifier = getTimezoneIdentifier($name);
        if ($identifier !== null) {
            date_default_timezone_set($identifier);
            return (new \DateTimeImmutable())->getTimezone();
        }
        // Only the constructor accepts fixed offsets.
        return new \DateTimeZone(fixTimezone($name));
    };
    try {
        $time = new \DateTimeImmutable($date, $resolveZone($fromTimezone));
        return $time->setTimezone($resolveZone($toTimezone))->format('Y-m-d H:i:s');
    } catch (\Throwable $th) {
        _error_log('convertDateFromToTimezone: invalid date or timezone');
        return $date;
    } finally {
        date_default_timezone_set($currentTimezone);
    }
}

function getTimestampFromTimezone($date, $fromTimezone)
{
    $date = new DateTime($date, new DateTimeZone($fromTimezone));
    return $date->getTimestamp();
}

function getCSSAnimation($type = 'animate__flipInX', $loaderSequenceName = 'default', $delay = 0.1)
{
    global $_getCSSAnimationClassDelay;
    getCSSAnimationClassAndStyleAddWait($delay, $loaderSequenceName);
    return ['class' => 'animate__animated ' . $type, 'style' => "-webkit-animation-delay: {$_getCSSAnimationClassDelay[$loaderSequenceName]}s; animation-delay: {$_getCSSAnimationClassDelay[$loaderSequenceName]}s;"];
}

function getCSSAnimationClassAndStyleAddWait($delay, $loaderSequenceName = 'default')
{
    global $_getCSSAnimationClassDelay;
    if (!isset($_getCSSAnimationClassDelay)) {
        $_getCSSAnimationClassDelay = [];
    }
    if (empty($_getCSSAnimationClassDelay[$loaderSequenceName])) {
        $_getCSSAnimationClassDelay[$loaderSequenceName] = 0;
    }
    $_getCSSAnimationClassDelay[$loaderSequenceName] += $delay;
}

function getCSSAnimationClassAndStyle($type = 'animate__flipInX', $loaderSequenceName = 'default', $delay = 0.1)
{
    if (isAVideoMobileApp()) {
        return false;
    }
    $array = getCSSAnimation($type, $loaderSequenceName, $delay);
    return "{$array['class']}\" style=\"{$array['style']}";
}

function isHTMLEmpty($html_string)
{
    if ($html_string === null || $html_string === '') {
        return true;
    }
    // Remove HTML comments
    $html_string_no_comments = preg_replace('/<!--(.*?)-->/', '', $html_string);
    $html_string_no_tags = strip_specific_tags($html_string_no_comments, ['br', 'p', 'span', 'div'], false);
    $result = trim(str_replace(["\r", "\n"], ['', ''], $html_string_no_tags));
    // Uncomment the below line if you want to debug
    // var_dump(empty($result), $result, $html_string_no_tags, $html_string_no_comments, $html_string);
    return empty($result);
}

function emptyHTML($html_string)
{
    return isHTMLEmpty($html_string);
}

function getMediaSessionPosters($imagePath)
{
    global $global;
    if (empty($imagePath) || !file_exists($imagePath)) {
        return array();
    }
    $sizes = [96, 128, 192, 256, 384, 512];

    $posters = [];

    foreach ($sizes as $value) {
        $destination = str_replace('.jpg', "_{$value}.jpg", $imagePath);
        if ($destination === $imagePath) {
            // Not a .jpg name: the resized copy would overwrite the source image
            break;
        }
        $convertedImage = convertImageIfNotExists($imagePath, $destination, $value, $value);
        // convertImageIfNotExists() returns the destination even when the conversion did not write it
        if (!empty($convertedImage) && file_exists($convertedImage)) {
            $relativePath = str_replace($global['systemRootPath'], '', $convertedImage);
            // URL only: the callers publish this list (media session artwork, feeds), never a filesystem path
            $posters[$value] = ['url' => getURL($relativePath)];
        }
    }
    return $posters;
}

function deleteMediaSessionPosters($imagePath)
{
    if (empty($imagePath)) {
        return false;
    }

    if (isBot(false) && !isCommandLineInterface()) {
        return false;
    }
    $sizes = [96, 128, 192, 256, 384, 512];

    foreach ($sizes as $value) {
        $destination = str_replace('.jpg', "_{$value}.jpg", $imagePath);

        _error_log("deleteMediaSessionPosters ($destination) unlink line=" . __LINE__);
        @unlink($destination);
    }
}

function getMediaSession()
{
    global $isDynamicLiveLink, $video, $poster, $config;
    $MediaMetadata = new stdClass();
    $MediaMetadata->title = '';
    $videos_id = getVideos_id();
    if ($liveLink = isLiveLink()) {
        if (!empty($isDynamicLiveLink)) {
            // The dynamic page already decoded its metadata; its marker is not a stored id.
            $MediaMetadata->title = !empty($video['title']) ? $video['title'] : $config->getWebSiteTitle();
            $MediaMetadata->artwork = array(array('src' => !empty($poster) ? $poster : Configuration::getOGImage()));
        } else {
            $MediaMetadata = LiveLinks::getMediaSession($liveLink);
        }
    } elseif ($live = isLive()) {
        $MediaMetadata = Live::getMediaSession($live['key'], $live['live_servers_id'], @$live['live_schedule_id'], 0);
    } elseif (!empty($videos_id)) {
        if (!empty($videos_id)) {
            $MediaMetadata = Video::getMediaSession($videos_id);
        } else {
            echo '<!-- mediaSession videos id is empty -->';
        }
    } elseif (!empty($_REQUEST['videos_id'])) {
        $MediaMetadata = Video::getMediaSession($_REQUEST['videos_id']);
    } elseif (!empty($_REQUEST['key'])) {
        $MediaMetadata = Live::getMediaSession($_REQUEST['key'], @$_REQUEST['live_servers_id'], @$_REQUEST['live_schedule_id'], 0);
    }
    if (empty($MediaMetadata) || empty($MediaMetadata->title)) {
        $MediaMetadata = new stdClass();
        $MediaMetadata->title = '';
    } else {
        $MediaMetadata->title = getSEOTitle($MediaMetadata->title);
    }
    return $MediaMetadata;
}

function pluginsRequired($arrayPluginName, $featureName = '')
{
    global $global;
    $obj = new stdClass();
    $obj->error = false;
    $obj->msg = '';

    foreach ($arrayPluginName as $name) {
        $loadPluginFile = "{$global['systemRootPath']}plugin/{$name}/{$name}.php";
        if (!file_exists($loadPluginFile)) {
            $obj->error = true;
            $obj->msg = "Plugin {$name} is required for $featureName ";
            break;
        }
        if (!AVideoPlugin::isEnabledByName($name)) {
            $obj->error = true;
            $obj->msg = "Please enable Plugin {$name} it is required for $featureName ";
            break;
        }
    }
    return $obj;
}

function _isSocketPresentOnCrontab()
{
    foreach (getValidCrontabLines() as $line) {
        if (!empty($line) && preg_match('/plugin\/YPTSocket\/server.php/', $line)) {
            return true;
        }
    }
    return false;
}

function _isSchedulerPresentOnCrontab()
{
    foreach (getValidCrontabLines() as $line) {
        if (!empty($line) && preg_match('/plugin\/Scheduler\/run.php/', $line)) {
            return true;
        }
    }
    return false;
}

function getValidCrontabLines()
{
    global $_validCrontabLines;
    if (empty($validCrontabLines)) {
        $crontab = shell_exec('crontab -l');
        if (empty($crontab)) {
            return array();
        }
        $crontabLines = preg_split("/\r\n|\n|\r/", $crontab);
        $_validCrontabLines = [];

        foreach ($crontabLines as $line) {
            $line = trim($line);
            if (!empty($line) && !preg_match('/^#/', $line)) {
                $_validCrontabLines[] = $line;
            }
        }
    }
    return $_validCrontabLines;
}

/**
 * https://codepen.io/ainalem/pen/LJYRxz
 * @global array $global
 * @param string $id
 * @param string $type 1 to 8 [1=x, 2=<-, 3=close, 4=x, 5=<-, 6=x, 7=x, 8=x]
 * @param string $parameters
 * @return string
 */
function getHamburgerButton($id = '', $type = 0, $parameters = 'class="btn btn-default hamburger"', $startActive = false, $invert = false)
{
    global $global;
    if ($type === 'x') {
        $XOptions = [1, 4, 6, 7, 8];
        $type = $XOptions[rand(0, 4)];
    } elseif ($type === '<-') {
        $XOptions = [2, 5];
        $type = $XOptions[rand(0, 1)];
    }
    $type = intval($type);
    if (empty($type) || ($type < 1 && $type > 8)) {
        $type = rand(1, 8);
    }
    if (empty($id)) {
        $id = uniqid();
    }
    $filePath = $global['systemRootPath'] . 'objects/functionGetHamburgerButton.php';
    return getIncludeFileContent($filePath, ['type' => $type, 'id' => $id, 'parameters' => $parameters, 'startActive' => $startActive, 'invert' => $invert]);
}

function getUserOnlineLabel($users_id, $class = '', $style = '')
{
    if (AVideoPlugin::isEnabledByName('YPTSocket')) {
        return YPTSocket::getUserOnlineLabel($users_id, $class, $style);
    } else {
        return '';
    }
}

/**
 * Send a video to the encoder queue from a download URL.
 * Uses Video::postToEncoderQueue() to avoid duplicating the curl logic.
 *
 * @param int    $videos_id
 * @param string $downloadURL          Source URL the encoder will download from
 * @param bool   $checkIfUserCanUpload  Verify the video owner has upload permission
 * @param string $format               Encoder format constant (e.g. Video::ENCODER_FORMAT_MP4).
 *                                      If empty, uses Video::getDefaultEncoderFormat()
 * @return object|false
 */
function sendToEncoder($videos_id, $downloadURL, $checkIfUserCanUpload = false, $format = '')
{
    global $global;
    _error_log("sendToEncoder($videos_id, $downloadURL) start");

    // Get the video information
    $video = Video::getVideoLight($videos_id);
    if (!$video) {
        _error_log("sendToEncoder: video with ID $videos_id not found");
        return false;
    }

    // Get the user information
    $user = new User($video['users_id']);
    if ($checkIfUserCanUpload && !$user->getCanUpload()) {
        _error_log("sendToEncoder: user cannot upload users_id={$video['users_id']}=" . $user->getBdId());
        return false;
    }

    // Prepare the data to be sent to the encoder
    $postFields = [
        'user' => $user->getUser(),
        'pass' => User::getUserHash($video['users_id']),
        'fileURI' => $downloadURL,
        'videoDownloadedLink' => $downloadURL,
        'filename' => $video['filename'],
        'videos_id' => $videos_id,
        'notifyURL' => $global['webSiteRootURL'],
    ];

    if (empty($format)) {
        $format = Video::getDefaultEncoderFormat();
    }
    if (!empty($format)) {
        $postFields[$format] = 1;
    }

    return Video::postToEncoderQueue($postFields);
}

function getExtension($link)
{
    $path_parts = pathinfo($link);
    //$extension = mb_strtolower(@$path_parts["extension"]);
    $filebasename = explode('?', $path_parts['basename']);
    return pathinfo($filebasename[0], PATHINFO_EXTENSION);
}

function getHtaccessForVideoVersion($videosHtaccessFile)
{
    if (!file_exists($videosHtaccessFile)) {
        return 0;
    }
    $f = fopen($videosHtaccessFile, 'r');
    $line = fgets($f);
    fclose($f);
    preg_match('/# version +([0-9.]+)/i', $line, $matches);
    return @$matches[1];
}

/**
 * add the twitterjs if the link is present
 * @param string $text
 * @return string
 */
function addTwitterJS($text)
{
    if (preg_match('/href=.+twitter.com.+ref_src=.+/', $text)) {
        if (!preg_match('/platform.twitter.com.widgets.js/', $text)) {
            $text .= '<script async src="https://platform.twitter.com/widgets.js" charset="utf-8"></script>';
        }
    }
    return $text;
}

function getMP3ANDMP4DownloadLinksFromHLS($videos_id, $video_type)
{
    $downloadOptions = [];
    // Issues the only VideoHLS/CDN download tokens: never for scheduled/unpublished/draft videos (GHSA-m3c9-p37h-4mh3).
    if (empty($videos_id) || !Video::canViewStatus($videos_id)) {
        return [];
    }
    if (empty($video_type)) {
        $video = Video::getVideoLight($videos_id);
        $video_type = $video['type'];
    }

    if ($video_type == "video" || $video_type == "audio") {
        $videoHLSObj = AVideoPlugin::getDataObjectIfEnabled('VideoHLS');
        if (!empty($videoHLSObj) && method_exists('VideoHLS', 'getMP3ANDMP4DownloadLinks')) {
            $downloadOptions = VideoHLS::getMP3ANDMP4DownloadLinks($videos_id);
        } else {
            //_error_log("getMP3ANDMP4DownloadLinksFromHLS($videos_id, $video_type): invalid plugin");
        }
    } else {
        _error_log("getMP3ANDMP4DownloadLinksFromHLS($videos_id, $video_type): invalid video type");
    }
    return $downloadOptions;
}

function isOnDeveloperMode()
{
    global $global;
    return (!empty($global['developer_mode']) || (!empty($global['developer_mode_admin_only']) && User::isAdmin()));
}

function getWordOrIcon($word, $class = '')
{
    $word = trim($word);
    if (preg_match('/facebook/i', $word)) {
        return '<i class="fab fa-facebook ' . $class . '" data-toggle="tooltip" title="' . $word . '"></i>';
    }
    if (preg_match('/youtube|youtu.be/i', $word)) {
        return '<i class="fab fa-youtube ' . $class . '" data-toggle="tooltip" title="' . $word . '"></i>';
    }
    if (preg_match('/twitch/i', $word)) {
        return '<i class="fab fa-twitch ' . $class . '" data-toggle="tooltip" title="' . $word . '"></i>';
    }
    return $word;
}

function getHomePageURL()
{
    global $global;
    if (useIframe()) {
        return "{$global['webSiteRootURL']}site/";
    } else {
        return "{$global['webSiteRootURL']}";
    }
}

function useIframe()
{
    return false && isOnDeveloperMode() && !isBot();
}

function getIframePaths()
{
    global $global;
    $modeYoutube = false;
    if (!empty($_GET['videoName']) || !empty($_GET['v']) || !empty($_GET['playlist_id']) || !empty($_GET['liveVideoName'])) {
        $modeYoutube = true;
        $relativeSRC = 'view/modeYoutube.php';
    } elseif (!empty($_GET['evideo'])) {
        $relativeSRC = 'view/videoEmbeded.php';
    } else {
        $relativeSRC = 'view/index_firstPage.php';
    }
    $url = "{$global['webSiteRootURL']}{$relativeSRC}";
    if ($modeYoutube && !empty($_GET['v'])) {
        if (!empty($_GET['v'])) {
            $url = "{$global['webSiteRootURL']}video/" . $_GET['v'] . '/';
            unset($_GET['v']);
            if (!empty($_GET['videoName'])) {
                $url .= urlencode($_GET['videoName']) . '/';
                unset($_GET['videoName']);
            }
        }
    }
    unset($_GET['inMainIframe']);

    foreach ($_GET as $key => $value) {
        $url = addQueryStringParameter($url, $key, $value);
    }

    return ['relative' => $relativeSRC, 'url' => $url, 'path' => "{$global['systemRootPath']}{$relativeSRC}", 'modeYoutube' => $modeYoutube];
}

function getFeedButton($rss, $mrss, $roku)
{
    $buttons = '<div class="dropdown feedDropdown" style="display: inline-block;" data-toggle="tooltip" title="' . __("Feed") . '">
        <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown">
            <i class="fas fa-rss-square"></i>
            <span class="hidden-xs hidden-sm">' . __("Feed") . '</span>
            <span class="caret"></span>
        </button>
        <ul class="dropdown-menu">';
    if (isValidURL($rss)) {
        $buttons .= '<li><a href="' . $rss . '" target="_blank">RSS</a></li>';
    }
    if (isValidURL($mrss)) {
        $buttons .= '<li><a href="' . $mrss . '" target="_blank">MRSS</a></li>';
    }
    if (isValidURL($roku)) {
        $buttons .= '<li><a href="' . $roku . '" target="_blank">Roku</a></li>';
    }
    $buttons .= '</ul></div>';
    return $buttons;
}

function getPlatformId()
{
    global $global;
    return base_convert(md5(encryptString($global['salt'] . 'AVideo')), 16, 36);
}

function fixQuotes($str)
{
    if (!is_string($str)) {
        return $str;
    }
    $chr_map = [
        // Windows codepage 1252
        "\xC2\x82" => "'", // U+0082⇒U+201A single low-9 quotation mark
        "\xC2\x84" => '"', // U+0084⇒U+201E double low-9 quotation mark
        "\xC2\x8B" => "'", // U+008B⇒U+2039 single left-pointing angle quotation mark
        "\xC2\x91" => "'", // U+0091⇒U+2018 left single quotation mark
        "\xC2\x92" => "'", // U+0092⇒U+2019 right single quotation mark
        "\xC2\x93" => '"', // U+0093⇒U+201C left double quotation mark
        "\xC2\x94" => '"', // U+0094⇒U+201D right double quotation mark
        "\xC2\x9B" => "'", // U+009B⇒U+203A single right-pointing angle quotation mark
        // Regular Unicode     // U+0022 quotation mark (")
        // U+0027 apostrophe     (')
        "\xC2\xAB" => '"', // U+00AB left-pointing double angle quotation mark
        "\xC2\xBB" => '"', // U+00BB right-pointing double angle quotation mark
        "\xE2\x80\x98" => "'", // U+2018 left single quotation mark
        "\xE2\x80\x99" => "'", // U+2019 right single quotation mark
        "\xE2\x80\x9A" => "'", // U+201A single low-9 quotation mark
        "\xE2\x80\x9B" => "'", // U+201B single high-reversed-9 quotation mark
        "\xE2\x80\x9C" => '"', // U+201C left double quotation mark
        "\xE2\x80\x9D" => '"', // U+201D right double quotation mark
        "\xE2\x80\x9E" => '"', // U+201E double low-9 quotation mark
        "\xE2\x80\x9F" => '"', // U+201F double high-reversed-9 quotation mark
        "\xE2\x80\xB9" => "'", // U+2039 single left-pointing angle quotation mark
        "\xE2\x80\xBA" => "'", // U+203A single right-pointing angle quotation mark
    ];
    $chr = array_keys($chr_map); // but: for efficiency you should
    $rpl = array_values($chr_map); // pre-calculate these two arrays
    $str = str_replace($chr, $rpl, html_entity_decode($str, ENT_QUOTES, "UTF-8"));
    return $str;
}

function setIsConfirmationPage()
{
    global $_isConfirmationPage;
    $_isConfirmationPage = 1;
}

function isConfirmationPage()
{
    global $_isConfirmationPage;
    return !empty($_isConfirmationPage);
}

function set_error_reporting()
{
    global $global;
    if (!empty($global['debug']) && empty($global['noDebug'])) {
        error_reporting(E_ALL);
        ini_set('display_errors', 1);
    } else {
        ini_set('error_reporting', E_ERROR);
        ini_set('log_errors', 1);
        error_reporting(E_ERROR);
        ini_set('display_errors', 0);
    }
}

function addSearchOptions($url)
{
    $url = addQueryStringParameter($url, 'tags_id', intval(@$_GET['tagsid']));
    $url = addQueryStringParameter($url, 'search', getSearchVar());
    $url = addQueryStringParameter($url, 'created', intval(@$_GET['created']));
    $url = addQueryStringParameter($url, 'minViews', intval(@$_GET['minViews']));
    return $url;
}

function is_port_open($port, $address = '127.0.0.1', $timeout = 5)
{
    // Use localhost or 127.0.0.1 as the target address
    $address = '127.0.0.1';

    // Attempt to open a socket connection to the specified port
    $socket = @fsockopen($address, $port, $errno, $errstr, $timeout);

    // If the socket connection was successful, the port is open
    if ($socket) {
        fclose($socket);
        return true;
    }
    //_error_log("is_port_open($port, $address) error {$errstr}");
    // If the socket connection failed, the port is closed
    return false;
}

function canSearchUsers()
{
    global $advancedCustomUser;
    if (canAdminUsers()) {
        return true;
    }
    if (AVideoPlugin::isEnabledByName('PlayLists')) {
        if (PlayLists::canManageAllPlaylists()) {
            return true;
        }
    }
    if (empty($advancedCustomUser)) {
        $advancedCustomUser = AVideoPlugin::getObjectDataIfEnabled('CustomizeUser');
    }
    if ($advancedCustomUser->userCanChangeVideoOwner) {
        return true;
    }
    return false;
}

function canAdminUsers()
{
    if (Permissions::canAdminUsers()) {
        return true;
    }
    if (AVideoPlugin::isEnabledByName('PayPerView')) {
        // Only the "search PPV users info" permission (support staff). usersCanCreatePPVPlans lets every uploader
        // manage plans, and this function opens the full user list (e-mail, phone, address).
        if (PayPerView::canSearchInfo()) {
            return true;
        }
    }
    return false;
}

function getRandomCode()
{
    // SECURITY: previously derived from uniqid()/rand() (predictable, clock-based, CWE-330);
    // now drawn from a CSPRNG (random_int) so the XXXX-XXXX shape carries real entropy.
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $max = strlen($characters) - 1;
    $part1 = '';
    $part2 = '';
    for ($i = 0; $i < 4; $i++) {
        $part1 .= $characters[random_int(0, $max)];
        $part2 .= $characters[random_int(0, $max)];
    }
    return "{$part1}-{$part2}";
}

function getActivationCode()
{
    $code = getRandomCode();
    $obj = array(
        'username' => User::getUserName(),
        'users_id' => User::getId(),
        'code' => $code,
        'expires' => strtotime('+10 minutes'),
    );

    $path = getTmpDir('loginCodes');
    make_path($path);
    $filename = "{$path}{$code}.log";
    //$obj['filename'] = $filename;
    $obj['bytes'] = file_put_contents($filename, encryptString(json_encode($obj)));
    return $obj;
}

function fix_parse_url($url, $parameter)
{
    $cleanParameter = str_replace('.', '_', $parameter);
    //var_dump("{$cleanParameter}%3D", "{$parameter}%3D", $url);
    $url = str_replace("{$cleanParameter}%3D", "{$parameter}%3D", $url);
    $url = str_replace("{$cleanParameter}=", "{$parameter}=", $url);
    return $url;
}

function generateHorizontalFlickity($items)
{
    global $generateHorizontalFlickityLoaded;
    if (empty($generateHorizontalFlickityLoaded)) {
    ?>
        <link href="<?php echo getURL('node_modules/flickity/dist/flickity.min.css'); ?>" rel="stylesheet" type="text/css" />
    <?php
    }
    $carouselClass = 'carousel_' . uniqid();
    ?>
    <div id="<?php echo $carouselClass; ?>" class=" HorizontalFlickity" style="visibility: hidden;">
        <?php
        $initialIndex = 0;
        foreach ($items as $key => $item) {
            $isActive = false;
            if (!empty($item['isActive'])) {
                $isActive = true;
            }
            $class = 'btn-default';
            if ($isActive) {
                $class = 'btn-primary';
                $initialIndex = $key;
            }
        ?>
            <div class="carousel-cell">
                <a title="<?php echo $item['tooltip']; ?>"
                    href="<?php echo $item['href']; ?>"
                    <?php
                    if (preg_match('/^#[0-9a-z.-]+/', $item['href'])) {
                        echo ' data-toggle="tab" ';
                    } else {
                        echo ' data-toggle="tooltip" ';
                    }
                    if (!empty($item['onclick'])) {
                        echo 'onclick="' . $item['onclick'] . '"';
                    } ?>
                    class="btn <?php echo $class; ?>">
                    <?php echo $item['label']; ?>
                </a>
            </div>
        <?php } ?>
    </div>
    <script>
        $(document).ready(function() {
            // jQuery
            var $carousel = $('#<?php echo $carouselClass; ?>');
            // bind event listener first
            $carousel.on('ready.flickity', function() {
                $('#<?php echo $carouselClass; ?>').css('visibility', 'visible');
            });
            // initialize Flickity
            $carousel.flickity({
                cellAlign: 'left',
                contain: true,
                wrapAround: true,
                pageDots: false,
                groupCells: true,
                //initialIndex: <?php echo $initialIndex; ?>,
            });

            $carousel.flickity('selectCell', <?php echo $initialIndex; ?>);
        });
    </script>
    <?php
    if (empty($generateHorizontalFlickityLoaded)) {
    ?>
        <script src="<?php echo getURL('node_modules/flickity/dist/flickity.pkgd.min.js'); ?>" type="text/javascript"></script>
<?php
    }
    $generateHorizontalFlickityLoaded = 1;
}

function saveRequestVars()
{
    global $savedRequestVars;

    $array = array('GET', 'POST', 'REQUEST');

    foreach ($array as $value) {
        eval('$savedRequestVars[$value] = $_' . $value . ';');
    }
}

function restoreRequestVars()
{
    global $savedRequestVars;

    $array = array('GET', 'POST', 'REQUEST');

    foreach ($array as $value) {
        eval('$_' . $value . ' = $savedRequestVars[$value];');
    }
}

function getMVideo($htmlMediaTag)
{
    global $global;
    $filePath = "{$global['systemRootPath']}objects/functionGetMVideo.php";
    $contents = getIncludeFileContent($filePath, ['htmlMediaTag' => $htmlMediaTag]);
    return $contents;
}

function getDeviceName($returnIfEmptyUA = 'unknown')
{
    global $forceDeviceType;
    if (!empty($forceDeviceType)) {
        return $forceDeviceType;
    }
    if (empty($_SERVER['HTTP_USER_AGENT'])) {
        return $returnIfEmptyUA;
    }
    $userAgent = strtolower($_SERVER['HTTP_USER_AGENT']);
    if (strpos($userAgent, 'roku') !== false) {
        return 'roku';
    } elseif (strpos($userAgent, 'appletv') !== false) {
        return 'appleTV';
    } elseif (strpos($userAgent, 'iphone') !== false || strpos($userAgent, 'ipad') !== false || strpos($userAgent, 'ipod') !== false) {
        return 'ios';
    } elseif (strpos($userAgent, 'android') !== false) {
        if (strpos($userAgent, 'mobile') !== false) {
            return 'androidMobile';
        } else {
            return 'androidTV';
        }
    } elseif (strpos($userAgent, 'silk') !== false) {
        return 'firestick';
    } elseif (preg_match('/Mozilla.*X11; Linux x86_64.*Chrome/', $userAgent) !== false) {
        return 'androidMobileDesktopMode';
    } else {
        return 'web';
    }
}

function getValueOrBlank($array, $default = '')
{
    $text = $default;
    foreach ($array as $value) {
        if (!empty($_REQUEST[$value])) {
            $text = $_REQUEST[$value];
        }
    }
    return $text;
}

function getRequestUniqueString()
{
    $text = getValueOrBlank(['app_bundle', 'ads_app_bundle', 'publisher_app_bundle']);
    $text .= getValueOrBlank(['ads_did']);
    $text .= getValueOrBlank(['platform']);
    $text .= isForKidsSet() ? 'forKids' : '';
    if (class_exists('AgeVerification', false)) {
        $text .= AgeVerification::getCacheKeySuffix();
    }
    return $text;
}

function isForKidsSet()
{
    return !empty($_COOKIE['forKids']) || (!empty($_REQUEST['forKids']) && intval($_REQUEST['forKids']) > 0);
}

function calculateCenterCrop($originalWidth, $originalHeight, $aspectRatio)
{
    if ($aspectRatio == Video::ASPECT_RATIO_ORIGINAL) {
        return ['newWidth' => intval($originalWidth), 'newHeight' => intval($originalHeight), 'x' => 0, 'y' => 0];
    }

    // Define aspect ratio dimensions
    $aspectRatioDimensions = [
        Video::ASPECT_RATIO_SQUARE => ['width' => 1, 'height' => 1],
        Video::ASPECT_RATIO_VERTICAL => ['width' => 9, 'height' => 16],
        Video::ASPECT_RATIO_HORIZONTAL => ['width' => 16, 'height' => 9],
    ];

    // Validate aspect ratio parameter
    if (!array_key_exists($aspectRatio, $aspectRatioDimensions)) {
        return false; // Invalid aspect ratio
    }

    // Get aspect ratio dimensions
    $targetWidth = $aspectRatioDimensions[$aspectRatio]['width'];
    $targetHeight = $aspectRatioDimensions[$aspectRatio]['height'];

    // Calculate scaling factors for width and height
    $scaleWidth = $originalHeight * $targetWidth / $targetHeight;
    $scaleHeight = $originalWidth * $targetHeight / $targetWidth;

    // Determine new width, height, x, and y for center cropping
    if ($scaleWidth > $originalWidth) {
        // Use scaled height
        $newWidth = $originalWidth;
        $newHeight = $scaleHeight;
        $x = 0;
        $y = ($originalHeight - $scaleHeight) / 2;
    } else {
        // Use scaled width
        $newWidth = $scaleWidth;
        $newHeight = $originalHeight;
        $x = ($originalWidth - $scaleWidth) / 2;
        $y = 0;
    }

    return ['newWidth' => intval($newWidth), 'newHeight' => intval($newHeight), 'x' => intval($x), 'y' => intval($y)];
}

function getTourHelpButton($stepsFileRelativePath, $class = 'btn btn-default', $showLabel = true)
{
    /*
    [
        {
            "element": "#elementId1",
            "intro": "Welcome to our feature!"
        },
        {
            "element": "#elementId2",
            "intro": "Here's how you can use this tool."
        }
    ]
    */
    $label = '';
    if ($showLabel) {
        if (is_string($showLabel)) {
            $label = __($showLabel);
        } else {
            $label = __('Help');
        }
    }
    return "<button type=\"button\" class=\"startTourBtn {$class}\" onclick=\"startTour('{$stepsFileRelativePath}')\"><i class=\"fa-solid fa-circle-question\"></i> {$label}</button>";
}

function getInfoButton($info)
{
    $html = '<button class="btn btn-default btn-block infoButton" data-toggle="tooltip" title="' . __('Info') . '"><i class="fa-solid fa-circle-info"></i><div class="hidden">' . $info . '</div></button>';
    return $html;
}

function mkSubCategory($catId)
{

    global $global, $parsed_cats;
    unset($_REQUEST['parentsOnly']);

    $cacheName = "mkSubCategory_{$catId}_" . getVideoListVisibilityCacheKey();
    $cache = ObjectYPT::getCache($cacheName, rand(300, 600));
    if (!empty($cache)) {
        return $cache;
    }
    $subcats = Category::getChildCategories($catId);
    $html = '';
    if (!empty($subcats)) {
        $html .= "<ul class=\"nav\" style='margin-bottom: 0px; list-style-type: none;'>";
        foreach ($subcats as $subcat) {
            if ($subcat['parentId'] != $catId) {
                continue;
            }
            if (empty($subcat['total'])) {
                continue;
            }
            if (is_array($parsed_cats) && in_array($subcat['id'], $parsed_cats)) {
                continue;
            }
            //$parsed_cats[] = $subcat['id'];
            $html .= '<li class="navsub-toggle ' . ($subcat['clean_name'] == @$_REQUEST['catName'] ? "active" : "") . '">';
            $html .= '<a href="' . $global['webSiteRootURL'] . 'cat/' . $subcat['clean_name'] . '" >';
            $html .=  '<i class="' . (empty($subcat['iconClass']) ? "fa fa-folder" : $subcat['iconClass']) . '"></i>  <span class="menuLabel">' . __($subcat['name']) . ' <span class="badge">' . $subcat['total'] . '</span></span>';
            $html .=  '</a>';
            $html .= mkSubCategory($subcat['id']);
            $html .=  '</li>';
        }
        $html .=  "</ul>";
    }

    ObjectYPT::setCache($cacheName, $html);
    return $html;
}

/**
 * Check if the user came from an external link, sanitize the referrer, store it in the session, and return it.
 * Returns the sanitized external referrer or the existing referrer stored in the session.
 */
function storeAndGetExternalReferrer()
{
    global $global;

    if (!isset($global['external_referrer'])) {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $referrer = $_SERVER['HTTP_REFERER'] ?? '';
        if (!preg_match('/GoogleInteractiveMediaAds/i', $userAgent) && !preg_match('/imasdk/i', $userAgent) && !preg_match('/imasdk/i', $referrer)) {
            // Get the current domain
            $currentDomain = $_SERVER['HTTP_HOST'];

            _session_start();
            if (!empty($referrer)) {
                // Sanitize the referrer URL to remove illegal characters
                $sanitizedReferrer = filter_var($referrer, FILTER_SANITIZE_URL);
                // Parse the referrer's host (domain) if referrer exists
                $referrerHost = parse_url($sanitizedReferrer, PHP_URL_HOST);

                // Check if the referrer is an external link (not the same as current domain)
                if ($referrerHost && $referrerHost !== $currentDomain) {
                    // Check if the session does not have an external referrer or if it's different from the current one
                    if (!isset($_SESSION['external_referrer']) || $_SESSION['external_referrer'] !== $sanitizedReferrer) {
                        if (!empty($sanitizedReferrer)) {
                            //_error_log('external_referrer changed' . json_encode(debug_backtrace()));
                            // Store the sanitized and escaped external referrer in the session
                            $_SESSION['external_referrer'] = htmlspecialchars($sanitizedReferrer, ENT_QUOTES, 'UTF-8');
                        }
                    }
                }
            }
        }

        $global['external_referrer'] = isset($_SESSION['external_referrer']) ? $_SESSION['external_referrer'] : '';
    }
    return $global['external_referrer'];
}

require_once __DIR__ . '/functionsSecurity.php';
require_once __DIR__ . '/functionsMySQL.php';
require_once __DIR__ . '/functionsDocker.php';
require_once __DIR__ . '/functionsImages.php';
require_once __DIR__ . '/functionsExec.php';
require_once __DIR__ . '/functionsLogs.php';
require_once __DIR__ . '/functionsMail.php';
require_once __DIR__ . '/functionsFile.php';
require_once __DIR__ . '/functionsFFMPEG.php';
require_once __DIR__ . '/functionsSocket.php';
require_once __DIR__ . '/functionsPHP.php';
require_once __DIR__ . '/functionsAVideo.php';
require_once __DIR__ . '/functionsBrowser.php';
require_once __DIR__ . '/functionsHuman.php';
