<?php

namespace Tests\Security\LiveStandAloneToken;

class EndpointState
{
    public static $admin = false;
    public static $owner = 5;
    public static $controllerError = false;
    public static $docker = false;
    public static $rawResponse = null;
    public static $fetched = [];
    public static $verified = [];
    public static $actionTokens = [];
    public static $callbackToken;
    public static $body = '';
    public static $transmissions = [];
    public static $keyRowExtra = [];
    public static $socketMessages = [];
    public static $keyExists = true;
    public static $redirectCustomUrl = [];
}

class AVideoLog
{
    public static $WARNING = 'WARNING';
    public static $DEBUG = 'DEBUG';
    public static $SECURITY = 'SECURITY';
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return true; }
    public static function loadPluginIfEnabled($name) { return true; }
    public static function getObjectData($name) { return new \stdClass(); }
    public static function getDataObject($name)
    {
        return (object) ['restreamStandAloneFFMPEG' => '', 'restreamFifoEnabled' => false,
            'restreamFifoAllowedProviders' => '', 'restreamFifoAttemptRecovery' => false,
            'restreamFifoRecoverAnyError' => false, 'restreamFifoRestartWithKeyframe' => false,
            'restreamFifoDropPktsOnOverflow' => false, 'restreamFifoRecoveryWaitTime' => 1,
            'restreamFifoRecoveryWaitStreamtime' => false, 'restreamFifoQueueSize' => 60,
            'restreamFifoMaxRecoveryAttempts' => 0];
    }
    public static function getDataObjectIfEnabled($name) { return false; }
}

class User
{
    public static function getId() { return 5; }
    public static function canStream() { return true; }
    public static function isAdmin() { return EndpointState::$admin; }
    public static function getRedirectCustomUrl($id) { return EndpointState::$redirectCustomUrl; }
}

class LiveTransmition
{
    public function __construct($id) {}
    public function loadByKey($key) {}
    public function getUsers_id() { return EndpointState::$owner; }
    public static function resetTransmitionKey($id) { return 'new-fixture-key'; }
    public static function keyExists($key) { return EndpointState::$keyExists ? array_merge(['users_id' => EndpointState::$owner], EndpointState::$keyRowExtra) : false; }
    public static function createTransmitionIfNeed($id)
    {
        EndpointState::$transmissions[] = $id;
        return $id ? ['key' => 'fixture-key'] : false;
    }
}

class LiveTransmitionHistory
{
    public function __construct($id) {}
    public function getKey() { return 'own-live'; }
    public static function isFromUserOrCompany($id, $user) { return $id === 43 && $user === 5; }
}

// Exercise the real HMAC implementation, including its key selection and field canonicalization.
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class Live_restreams {'
    . productionFunction('plugin/Live/Objects/Live_restreams.php', 'signRestreamTokenData', true)
    . 'public function __construct($id) {} public function getUsers_id() { return 5; }'
    . 'public function getName() { return "Fixture destination"; }'
    . 'public static function getRestreamsToken($id) { return "scoped-destination-token"; } }');
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class Live_restreams_logs {'
    . productionFunction('plugin/Live/Objects/Live_restreams_logs.php', 'getToken', true)
    . productionFunction('plugin/Live/Objects/Live_restreams_logs.php', 'getTokenSignature', true)
    . productionFunction('plugin/Live/Objects/Live_restreams_logs.php', 'verifyToken', true)
    . 'public static function getURLFromTransmitionAndRestream($history, $destination, $action) {
        $token = self::getToken($action, $history, $destination, 0);
        EndpointState::$actionTokens[] = $token;
        return "https://live.invalid/restreamer.json.php?tokenForAction=" . urlencode($token);
    } }');

class LiveStreamObject
{
    public function __construct($key) {}
    public function getRTMPLinkWithOutKey() { return 'rtmp://live.invalid/live'; }
}

class EndpointResponse extends \RuntimeException {}
class ForbiddenEndpoint extends \RuntimeException {}
function __($message) { return $message; }
function header($value) {}
function error_log($message) {}
function isDocker() { return EndpointState::$docker; }
function isValidURL($url) { return filter_var($url, FILTER_VALIDATE_URL) !== false; }
function forbidIfNotPost() {}
function forbidIfInvalidToken() {}
function forbiddenPage($message) { throw new ForbiddenEndpoint($message); }
function sendSocketMessage(...$args)
{
    EndpointState::$socketMessages[] = $args;
    return true;
}
function sanitizeRestreamFifoConfig($config) { return $config; }
function _json_encode($value) { return json_encode($value); }
function php_sapi_name() { return 'fpm-fcgi'; }
function file_get_contents($url, ...$options)
{
    if ($url === 'php://input') {
        return EndpointState::$body;
    }
    if (strpos($url, 'https://streamer.invalid/plugin/Live/verifyToken.json.php?') === 0) {
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $response = runEndpoint('verifyToken.json.php', ['token' => $query['token']]);
        EndpointState::$verified[] = $response;
        return json_encode($response);
    }
    return \file_get_contents($url, ...$options);
}

eval('namespace ' . __NAMESPACE__ . ';' . productionFunction('objects/functionsStandAlone.php', 'isAPIKeyValid', false));

// Standalone hosts forward opaque tokens to the Streamer. Model that unchanged protocol without
// opening sockets, touching installation configuration, starting FFmpeg or invoking nginx control.
function url_get_contents($url, ...$options)
{
    EndpointState::$fetched[] = $url;
    if (EndpointState::$rawResponse !== null) {
        return EndpointState::$rawResponse;
    }
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    if (isset($query['tokenForAction'])) {
        $action = runEndpoint('view/Live_restreams/verifyTokenForAction.json.php', ['token' => $query['tokenForAction']]);
        EndpointState::$callbackToken = $action['responseToken'];
        if ($action['action'] !== 'start') {
            return json_encode(['error' => false, 'msg' => '', 'content' => 'fixture log']);
        }
        $verified = runEndpoint('verifyToken.json.php', ['token' => $action['token']]);
        EndpointState::$verified[] = $verified;
        return json_encode(['error' => $verified['error'], 'msg' => $verified['msg'], 'token' => $action['token'], 'pid' => $verified['error'] ? [] : [123]]);
    }
    return json_encode(['error' => EndpointState::$controllerError, 'msg' => EndpointState::$controllerError ? 'Controller unavailable' : '',
        'token' => $query['token'], 'command' => $query['command'], 'response' => true]);
}

function runEndpoint($relativePath, $request)
{
    $previousRequest = $_REQUEST;
    $previousServer = $_SERVER;
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/' . $relativePath);
    $source = preg_replace('/^\s*(?:require_once|include_once)[^\r\n]+;\s*$/m', '', $source);
    $body = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_OPEN_TAG) {
                continue;
            }
            $body .= $token[0] === T_EXIT ? 'throw new EndpointResponse' : $token[1];
        } else {
            $body .= $token;
        }
    }
    $_REQUEST = $request;
    $_SERVER['HTTP_REFERER'] = 'https://streamer.invalid/';
    try {
        eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . $body);
        throw new \RuntimeException('Endpoint did not produce a response');
    } catch (ForbiddenEndpoint $exception) {
        return ['denied' => true];
    } catch (EndpointResponse $exception) {
        return json_decode($exception->getMessage(), true);
    } finally {
        $_REQUEST = $previousRequest;
        $_SERVER = $previousServer;
    }
}
