<?php

namespace Tests\Security\LiveEmbedFixtures;

require_once __DIR__ . '/live-embed-user-groups.php';

// Everything videoEmbededV2.php prints around the URLs. The URL code below is the production one.
class PlayerSkins
{
    public static function getPlaysinline() { return 'playsinline'; }
    public static function getStartPlayerJS(...$arguments) { return '/* player */'; }
    public static function isYoutubeIntegrationEnabled() { return false; }
}

class SiteConfig
{
    public function getWebSiteTitle() { return 'Site'; }
}

function header_remove(...$arguments) {} // PHPUnit already printed
function getLanguage() { return 'en'; }
function getAdsLeaderBoardTop() { return ''; }
function getAdsLeaderBoardFooter() { return ''; }
function getLiveUsersLabel() { return ''; }
function getSocketLivePublicId($key) { return ''; }
function isLiveLink() { return false; }
function isOldChromeVersion() { return false; }
function isAVideoMobileApp() { return false; }
function isSerie() { return false; }
function isLive() { return false; }

$liveEmbedMaskFunctions = [
    'objects/functions.php' => ['getCDN', 'getURL', 'fixTestURL', 'getRelativePath', 'addQueryStringParameter', 'removeQueryStringParameter', 'fixURLQuery', 'addLastSlash', 'hasLastSlash',
        'getBackURL', 'getRedirectUri', 'isSafeRedirectURL', 'getRequestURI', 'getSelfURI', 'isSameVideoAsSelfURI', 'URLsAreSameVideo',
        'getVideoIDFromURL', 'getHomeURL', 'isSameDomain', 'get_domain'],
    'objects/functionsAVideo.php' => ['isSameDomainAsMyAVideo'],
];
foreach ($liveEmbedMaskFunctions as $file => $names) {
    foreach ($names as $name) {
        eval('namespace ' . __NAMESPACE__ . '; ' . productionMethod($file, $name));
    }
}

function embedViewIncludes($source)
{
    // Keep the scope of the page: an included view is evaluated in place, in this namespace.
    return preg_replace('/include \$global\[\'systemRootPath\'\] \. (\'[^\']+\');/', 'eval(viewCode($1));', $source);
}

function viewCode($relativePath)
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);
    $source = preg_replace('/^\s*(require_once|include_once)[^\r\n]+;[ \t]*\r?$/m', '', $source);
    return 'namespace ' . __NAMESPACE__ . '; ?>' . embedViewIncludes($source);
}

eval('namespace ' . __NAMESPACE__ . '; ' . embedViewIncludes(productionMethod('objects/functions.php', 'showCloseButton')));

/** Renders the whole page and returns its HTML and the URLs that later code of the same session would get. */
function renderEmbedV2($query = [], $videosCDN = '', $options = [])
{
    $names = ['global', 'isLive', 'config', 'advancedCustom', 'advancedCustomUser', 'showCloseButtonIncluded', '_getCDNURL', '_SESSION', '_GET', '_REQUEST', '_SERVER'];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = [array_key_exists($name, $GLOBALS), $GLOBALS[$name] ?? null];
    }
    try {
        $_GET = $_REQUEST = array_merge(['u' => 'channel'], $query);
        $_SERVER = $options['server'] ?? [];
        $GLOBALS['_SESSION'] = [];
        $GLOBALS['_getCDNURL'] = null;
        $GLOBALS['showCloseButtonIncluded'] = false;
        $GLOBALS['advancedCustom'] = (object) ['videosCDN' => $videosCDN];
        $GLOBALS['advancedCustomUser'] = new \stdClass();
        $GLOBALS['config'] = new SiteConfig();
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.invalid/', 'systemRootPath' => dirname(__DIR__, 2) . '/',
            'ob_start_callback' => $options['handler'] ?? ''];
        global $global, $config;
        $level = ob_get_level();
        ob_start($options['handler'] ?? null);
        try {
            echo $options['prefix'] ?? '';
            $handlers = ob_list_handlers();
            eval(viewCode('plugin/Live/view/videoEmbededV2.php'));
            if (ob_list_handlers() !== $handlers) {
                throw new \RuntimeException('The embed changed the caller output handlers');
            }
            $html = ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        return ['html' => $html, 'cdn' => getCDN(), 'url' => getURL('view/js/script.js'), 'session' => json_encode($_SESSION, JSON_UNESCAPED_SLASHES)];
    } finally {
        foreach ($saved as $name => [$existed, $value]) {
            if ($existed) {
                $GLOBALS[$name] = $value;
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
}
