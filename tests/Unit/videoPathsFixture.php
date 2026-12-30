<?php

namespace Tests\VideoPathsFixture;

// Load the real methods with local storage, a controllable clock and a deferred CLI launcher.
class State
{
    public static $root;
    public static $now;
    public static $device = 'web';
    public static $variant = '';
    public static $denyMain = false;
    public static $fail = false;
    public static $pause = false;
    public static $lifetime = 0;
    public static $crash = false;
    public static $throwOnLaunch = false;
    public static $failedName = '';
    public static $media = ['mp4' => ['720' => 'clip.mp4'], 'mp3' => 'clip.mp3'];

    public static function record($event)
    {
        file_put_contents(self::$root . '/events', $event . "\n", FILE_APPEND | LOCK_EX);
    }

    public static function events($event)
    {
        return array_count_values(file(self::$root . '/events', FILE_IGNORE_NEW_LINES))[$event] ?? 0;
    }
}
class AVideoLog { public static $ERROR = 'error'; public static $WARNING = 'warning'; }
class ObjectYPT
{
    public static function getTmpCacheDir() { return State::$root . '/cache/'; }
    public static function getLastUsedCacheInfo() { return []; }
}
class VideoCacheHandler
{
    protected $suffix;
    public function __construct(private $filename, $id = 0, $force = false) {}
    protected function getCacheSubdir() { return '/video/' . $this->filename . '/'; }
    protected function getCacheName($suffix) { return $this->getCacheSubdir() . $suffix . getRequestUniqueString(); }
    public function setSuffix($suffix) { $this->suffix = $suffix; }
    private function path() { return State::$root . '/' . md5($this->getCacheName($this->suffix)) . '.cache'; }
    public function getCache($suffix, $lifetime = 60, $logInfo = false)
    {
        $this->setSuffix($suffix);
        return !State::$denyMain && is_file($this->path()) ? json_decode(file_get_contents($this->path())) : null;
    }
    public function setCache($value)
    {
        if (State::$denyMain) {
            return false;
        }
        State::record('main');
        return ['bytes' => file_put_contents($this->path(), json_encode($value))];
    }
}
function getVideosDir() { return State::$root . '/'; }
function getDeviceName($default) { return State::$device; }
function getRequestUniqueString() { return State::$variant; }
function isWindowsServer() { return false; }
function make_path($path) { return is_dir(dirname($path)) || mkdir(dirname($path), 0777, true); }
function time() { return State::$now ?? \time(); }
function _error_log($msg, $level = '') {}
function _json_decode($value) { return is_string($value) ? json_decode($value) : $value; }
function object_to_array($value) { return json_decode(json_encode($value), true); }
function maxLifetime() { return State::$lifetime; }
function recreateCache() { return false; }
function execAsync($command)
{
    State::record('dispatch');
    if (State::$throwOnLaunch) {
        throw new \RuntimeException('simulated launch failure');
    }
    if (State::$fail) {
        return false;
    }
    State::record('launch');
    file_put_contents(State::$root . '/commands', $command . "\n", FILE_APPEND | LOCK_EX);
    return [];
}
function extractMethod($code, $method)
{
    $start = strpos($code, 'public static function ' . $method . '(');
    $end = strpos($code, "\n        }", $start);
    return substr($code, $start, $end - $start + 10);
}
function loadMethods()
{
    $dir = dirname(__DIR__, 2) . '/objects/';
    if (is_file($dir . 'VideoPathsRefresh.php')) {
        eval('namespace ' . __NAMESPACE__ . '; ' . substr(file_get_contents($dir . 'VideoPathsRefresh.php'), 5));
    }
    $code = str_replace("\r", '', file_get_contents($dir . 'video.php'));
    $methods = '';
    foreach (['getVideosPaths', 'getSourceFileURL', 'getVideosPathsSearchingDir', 'getVideoType', 'getVideoTypeText'] as $name) {
        $methods .= extractMethod($code, $name);
    }
    eval('namespace ' . __NAMESPACE__ . '; use \stdClass; class Video {
        public static function getPaths($filename) { return ["path" => State::$root . "/media"]; }
        public static function getResolutionFromFilename($path) { return 432; }
        public static function _getVideosPaths($filename, $includeS3 = false, $try = 0) {
            State::record("compute");
            if (State::$crash) { exit(75); }
            if (State::$pause) {
                touch(State::$root . "/started");
                waitFor("release");
            }
            if (State::$fail || State::$failedName === $filename) { throw new \RuntimeException("simulated provider failure"); }
            if (!$try && is_dir(State::$root . "/media")) {
                return self::getVideosPathsSearchingDir($filename, $includeS3);
            }
            return State::$media;
        }
        ' . str_replace('__DIR__', var_export(rtrim($dir, '/'), true), $methods) . '}');
}
function waitFor($name)
{
    $deadline = microtime(true) + 15;
    while (!file_exists(State::$root . '/' . $name)) {
        if (microtime(true) > $deadline) {
            throw new \RuntimeException('Timed out waiting for ' . $name);
        }
        usleep(10000);
    }
}
loadMethods();

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    State::$root = $argv[1];
    State::$denyMain = true;
    $global = ['systemRootPath' => State::$root . '/', 'webSiteRootURL' => 'https://fixture.invalid/'];
    if ($argv[2] === 'reader') {
        touch(State::$root . '/ready' . $argv[3]);
        waitFor('go');
        Video::getVideosPaths('clip');
        Video::getVideosPaths('clip');
    } else {
        State::$crash = $argv[2] === 'crash';
        State::$pause = !State::$crash;
        VideoPathsRefresh::drain($argv[3]);
    }
}
