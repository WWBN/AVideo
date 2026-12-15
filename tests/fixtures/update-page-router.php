<?php
// Isolated HTTP fixture; never includes a real installation configuration.
if (is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) { return false; }

function updatePageFixtureState($changes = [])
{
    $state = json_decode(file_get_contents(__DIR__ . '/state.json'), true);
    if ($changes) {
        $state = array_replace($state, $changes);
        file_put_contents(__DIR__ . '/state.json', json_encode($state));
    }
    return $state;
}
class User {
    public static function isAdmin() { return updatePageFixtureState()['admin']; }
    public static function getId() { return 1; }
}
class Video { public static function getStoragePath() { return __DIR__ . '/videos/'; } }
class AVideoLog { public static $ERROR = 'error'; }
class UpdatePageFixtureConfig {
    private $version;
    public function __construct() { $this->version = updatePageFixtureState()['version']; }
    public function getVersion() { return $this->version; }
    public function currentVersionLowerThen($version) { return version_compare($this->version, $version, '<'); }
    public function currentVersionEqual($version) { return version_compare($this->version, $version, '=='); }
}
class UpdatePageFixtureConnection {
    public $error = '';
    public $errno = 0;
    public function query($sql) {
        $state = updatePageFixtureState();
        $state['queries'][] = $sql;
        updatePageFixtureState($state);
        if ($state['failure']) { throw new RuntimeException('Fixture SQL failure'); }
        if (preg_match("/SET version = '([0-9.]+)'/", $sql, $matches)) {
            updatePageFixtureState(['version' => $matches[1]]);
        }
        return true;
    }
}
class sqlDAL {
    public static function readSql($sql, $formats, $values, $refresh) { return new stdClass(); }
    public static function fetchAssoc($result) { return false; }
    public static function close($result) {}
}
class ObjectYPT {
    private static $cache = [];
    public static function getCacheGlobal($key, $ttl, $ignoreSession) { return self::$cache[$key] ?? false; }
    public static function setCacheGlobal($key, $value) { self::$cache[$key] = $value; }
}
function getUpdatesFilesArray() {
    $state = updatePageFixtureState();
    return version_compare($state['version'], '30.4', '<') ? [['filename' => 'updateDb.v30.4.sql', 'version' => '30.4']] : [];
}
function forbiddenPage($message, $log = false) { http_response_code(403); exit($message ?: 'Admin required'); }
function adminSecurityCheck($force) {}
function _session_start() { $_SESSION = []; }
function _session_write_close() {}
function _error_log($message, $level = '') {}
function rrmdir($path) {
    $state = updatePageFixtureState();
    updatePageFixtureState(['cacheClears' => $state['cacheClears'] + 1]);
}
function __($text) { return $text; }
function url_get_contents($url, $unused, $timeout) { return '{}'; }
function thereIsAnyRemoteUpdate() { return false; }
function _ob_start() { ob_start(); }
function _ob_get_clean() { return ob_get_clean(); }
function getLanguage() { return 'en'; }
function getHTMLTitle($titles) { return '<title>' . implode(' - ', $titles) . '</title>'; }
function getURL($path) { return '/' . $path . '?cache=fixture'; }
function isRTL() { return false; }
function getRedirectUri() { return '/update'; }

$global = ['systemRootPath' => __DIR__ . '/', 'webSiteRootURL' => 'http://' . $_SERVER['HTTP_HOST'] . '/',
    'bodyClass' => '', 'mysqli' => new UpdatePageFixtureConnection()];
$config = new UpdatePageFixtureConfig();
require __DIR__ . '/objects/Page.php';
require __DIR__ . '/view/update.php';
