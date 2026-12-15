<?php
namespace AVideoTests\AgeThumbnail;

class State {
    public static $json = false;
    public static $user = 0;
    public static $videos = [];
    public static $queries = [];
    public static $images;
}
class User {
    public static function getId() { return State::$user; }
    public static function isAdmin() { return false; }
    public static function isLogged() { return State::$user > 0; }
    public static function getBirthIfIsSet() { return ''; }
}
class sqlDAL {
    public static function readSql($sql, $formats = '', $values = [], $refresh = false) {
        State::$queries[] = [$sql, $formats, $values, $refresh];
        return array_values(array_filter(State::$videos, function ($video) use ($sql, $values) {
            return $video['categories_id'] === 2 && $video['users_id'] !== State::$user &&
                (strpos($sql, 'filename = ?') === false || $video['filename'] === $values[0]);
        }));
    }
    public static function fetchAllAssoc($rows) { return $rows; }
    public static function fetchAssoc($rows) { return $rows[0] ?? false; }
    public static function close($result) {}
}
class AVideoLog { public static $ERROR = 'error'; }
function _error_log($message, $level = '') {}
function isContentTypeJson() { return State::$json; }
function isCommandLineInterface() { return false; }
function __($value) { return $value; }

// Execute the real class and URL helper without loading any installation/configuration.
$ageThumbnailFixtureRoot = dirname(__DIR__, 2);
$ageThumbnailFixtureFunctions = file_get_contents($ageThumbnailFixtureRoot . '/objects/functions.php');
$ageThumbnailFixtureStart = strpos($ageThumbnailFixtureFunctions, 'function addQueryStringParameter(');
$ageThumbnailFixtureEnd = strpos($ageThumbnailFixtureFunctions, 'function isSameDomain(', $ageThumbnailFixtureStart);
eval('namespace ' . __NAMESPACE__ . '; ' . substr($ageThumbnailFixtureFunctions, $ageThumbnailFixtureStart, $ageThumbnailFixtureEnd - $ageThumbnailFixtureStart));
eval('namespace ' . __NAMESPACE__ . '; use stdClass; use DateTime; use DateTimeZone; ' . preg_replace('/^<\?php/', '', file_get_contents($ageThumbnailFixtureRoot . '/objects/AgeVerification.php')));
unset($ageThumbnailFixtureRoot, $ageThumbnailFixtureFunctions, $ageThumbnailFixtureStart, $ageThumbnailFixtureEnd);

// Run the actual poster memo with a database-free image provider.
$agePosterFixtureSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
$agePosterFixtureStart = strpos($agePosterFixtureSource, 'public static function getPoster(');
$agePosterFixtureEnd = strpos($agePosterFixtureSource, 'public static function getMediaSessionPosters(', $agePosterFixtureStart);
eval('namespace ' . __NAMESPACE__ . '; class PosterProbe { '
    . substr($agePosterFixtureSource, $agePosterFixtureStart, $agePosterFixtureEnd - $agePosterFixtureStart)
    . ' public static function getImageFromID($id) { $images = AgeVerification::blurRestrictedImages(State::$images, "restricted"); return (object)["default" => ["url" => $images->poster]]; } }');
unset($agePosterFixtureSource, $agePosterFixtureStart, $agePosterFixtureEnd);

// Intercept only the response header in the API controller excerpt; no HTTP request is sent.
function header($value) { if (stripos($value, 'Content-Type: application/json') === 0) { State::$json = true; } }
function allowOrigin($value) {}
function url_get_contents($url) { return ''; }
function _json_decode($value, $assoc) { return []; }
function getRowCount() { return 10; }
class AVideoPlugin {
    public static function loadPluginIfEnabled($name) { return new APIProbe(); }
    public static function getObjectDataIfEnabled($name) { return new \stdClass(); }
}
class APIProbe {
    public function get($parameters) { return AgeVerification::blurRestrictedImages(State::$images, 'restricted'); }
}
