<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-63r9-79gw-7r9m: Send Viewers sends a minimal redirectLive message without the stream key. The PHP socket
 * server (MessageSQLiteV2.php) routed redirectLive only by redirectLive.live_key, so it dropped that message. It now
 * sends a message without live_key to every client (as the Node server does) and keeps same-live delivery when a
 * live_key is present.
 */
class SocketRedirectLiveRoutingTest extends TestCase
{
    private static function extractMethod($relativePath, $name)
    {
        $tokens = token_get_all(file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath));
        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }
            $nameIndex = $index + 1;
            while (is_array($tokens[$nameIndex]) && $tokens[$nameIndex][0] === T_WHITESPACE) {
                $nameIndex++;
            }
            if (!is_array($tokens[$nameIndex]) || $tokens[$nameIndex][1] !== $name) {
                continue;
            }
            $code = '';
            $depth = 0;
            for ($position = $index; $position < count($tokens); $position++) {
                $part = $tokens[$position];
                $code .= is_array($part) ? $part[1] : $part;
                if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($part === '}' && --$depth === 0) {
                    return $code;
                }
            }
        }
        throw new \RuntimeException("Missing production function {$name} in {$relativePath}");
    }

    private static function router()
    {
        $class = __NAMESPACE__ . '\\SocketRedirectLiveRouter';
        if (!class_exists($class, false)) {
            eval('namespace ' . __NAMESPACE__ . '; class SocketRedirectLiveRouter {'
                . 'public $calls = [];'
                . 'public function msgToAll($msg, $type = "") { $this->calls[] = ["all", $msg]; return true; }'
                . 'public function msgToAllSameLive($live_key, $live_servers_id, $msg) { $this->calls[] = ["sameLive", $live_key, $live_servers_id, $msg]; return true; }'
                . 'public ' . self::extractMethod('plugin/YPTSocket/MessageSQLiteV2.php', 'msgRedirectLive')
                . '}');
        }
        return new $class();
    }

    private static function wireRouter()
    {
        $class = __NAMESPACE__ . '\\SocketRedirectLive\\Message';
        if (!class_exists($class, false)) {
            $code = '';
            foreach (['onMessage', 'msgRedirectLive', 'msgToAll', '_msgToAll', 'msgToAllSameLive', 'msgToResourceId',
                'msgToArray', 'makeSureIsArray', 'removeAutoEvalCodeOnHTMLRecursive', 'shouldPropagateInfo',
                'getShouldPropagateInfoLastMessage', 'isValidSelfURI', 'isDeviceCommandLine'] as $name) {
                $code .= 'public ' . self::extractMethod('plugin/YPTSocket/MessageSQLiteV2.php', $name);
            }
            $code = str_replace('\\SocketMessageType', '\\Tests\\Security\\SocketRedirectLive\\Types', $code);
            eval('namespace Tests\\Security\\SocketRedirectLive;'
                . 'use Tests\\Security\\SocketRedirectLive\\Connection as ConnectionInterface;'
                . 'use Tests\\Security\\SocketRedirectLive\\Loop; use Tests\\Security\\SocketRedirectLive\\Timer as TimerInterface;'
                . 'class Message { const MSG_TO_ALL_TIMEOUT = 5; public static $msgToAll = [];'
                . 'public static $mem = "test", $lastMessageToAllDuration = 0, $lastMessageToAllDurationMessages = [], $isSendingToAll = false;'
                . 'public $clients = []; public $disconnectAfter = 14400; public function getTotals() { return ["total" => 1]; }'
                . $code . '}');
        }
        $class::$msgToAll = [];
        SocketRedirectLive\Loop::$instance = new SocketRedirectLive\Loop();
        $router = new $class();
        $router->clients[7] = new SocketRedirectLive\Connection();
        return $router;
    }

    public function testMinimalRedirectWithoutLiveKeyGoesToEveryClient()
    {
        $json = ['to_users_id' => 0, 'callback' => 'redirectLive', 'json' => ['redirectLive' => [
            'viewerUrl' => 'https://example.invalid/next', 'customMessage' => '', 'users_id' => 5,
            'live_servers_id' => 0, 'row' => ['users_id' => 5],
        ]]];
        $router = self::router();
        $router->msgRedirectLive($json);
        $this->assertSame([['all', ['callback' => 'redirectLive', 'msg' => $json['json']]]], $router->calls);
    }

    public function testRedirectWithLiveKeyKeepsSameLiveDelivery()
    {
        $json = ['json' => ['redirectLive' => ['live_key' => 'fixture-key', 'live_servers_id' => 2, 'users_id' => 5]]];
        $router = self::router();
        $router->msgRedirectLive($json);
        $this->assertSame([['sameLive', 'fixture-key', 2, $json]], $router->calls);
    }

    public function testRedirectWithLiveKeyAndNoServerIdUsesServerZero()
    {
        $json = ['json' => ['redirectLive' => ['live_key' => 'fixture-key', 'users_id' => 5]]];
        $router = self::router();
        $router->msgRedirectLive($json);
        $this->assertSame([['sameLive', 'fixture-key', 0, $json]], $router->calls);
    }

    public function testOnMessageRoutesRedirectsThroughTheHelper()
    {
        $source = self::extractMethod('plugin/YPTSocket/MessageSQLiteV2.php', 'onMessage');
        $this->assertStringContainsString('$this->msgRedirectLive($json);', $source);
        $this->assertStringNotContainsString("['redirectLive']['live_key']", $source);
    }

    public function testBroadcastWireKeepsTheRedirectAndCallbackWithoutTheSenderEnvelope()
    {
        $router = self::wireRouter();
        $redirect = ['redirectLive' => ['viewerUrl' => 'https://example.invalid/next', 'customMessage' => '', 'users_id' => 5]];
        $input = ['webSocketToken' => 'fixture-server-credential', 'privateEnvelopeField' => 'fixture-private-value',
            'callback' => 'redirectLive', 'to_users_id' => 0, 'json' => $redirect, 'msg' => json_encode($redirect)];
        $router->onMessage(new SocketRedirectLive\Connection(), json_encode($input));
        $previousSocketData = $GLOBALS['SocketDataObj'] ?? null;
        $GLOBALS['SocketDataObj'] = (object) ['serverVersion' => 1];
        try {
            $router->_msgToAll($router::$msgToAll, SocketRedirectLive\Types::MSG_TO_ALL);
            SocketRedirectLive\Loop::get()->flush();
        } finally {
            $GLOBALS['SocketDataObj'] = $previousSocketData;
        }
        $this->assertCount(1, $router->clients[7]->sent);
        $wire = $router->clients[7]->sent[0];
        $this->assertStringNotContainsString('fixture-server-credential', $wire);
        $this->assertStringNotContainsString('fixture-private-value', $wire);
        $batch = json_decode($wire, true);
        $this->assertSame('redirectLive', $batch['msg'][0]['msg']['callback']);
        $this->assertSame($redirect, $batch['msg'][0]['msg']['msg']);
    }

    public function testOrdinaryBroadcastDropsSenderCredentialsBeforeBatching()
    {
        $router = self::wireRouter();
        $notice = ['title' => 'Live now'];
        $input = ['webSocketToken' => 'fixture-server-credential', 'callback' => 'socketLiveONCallback',
            'to_users_id' => 0, 'json' => $notice, 'msg' => json_encode($notice)];
        $router->onMessage(new SocketRedirectLive\Connection(), json_encode($input));
        $this->assertCount(1, $router::$msgToAll);
        $queued = $router::$msgToAll[0]['msg'];
        $this->assertArrayNotHasKey('webSocketToken', $queued);
        $this->assertSame('socketLiveONCallback', $queued['callback']);
        $this->assertSame($notice, $queued['json']);
    }

    /** @dataProvider malformedRedirects */
    public function testMalformedRedirectsAreIgnoredWithoutWarnings($redirect)
    {
        $router = self::wireRouter();
        $json = ['callback' => 'redirectLive', 'json' => ['redirectLive' => $redirect],
            'msg' => 'fixture', 'webSocketToken' => 'fixture'];
        $router->onMessage(new SocketRedirectLive\Connection(), json_encode($json));
        $this->assertSame([], $router::$msgToAll);
        $this->assertSame([], $router->clients[7]->sent);
    }

    public static function malformedRedirects()
    {
        return [[null], [false], [0], [''], [[]], [true], [12], [1.5], ['text'], [['live_key' => ['nested']]],
            [['live_key' => (object) ['nested' => 'value']]]];
    }
}

namespace Tests\Security\SocketRedirectLive;

class Types
{
    const TESTING = 'TESTING';
    const UNDEFINED = 'UNDEFINED';
    const MSG_TO_ALL = 'MSG_TO_ALL';
    const DEFAULT_MESSAGE = 'DEFAULT_MESSAGE';
    const ON_LIVE_MSG = 'ON_LIVE_MSG';
}

class Connection
{
    public $resourceId = 7;
    public $sent = [];
    public function send($message) { $this->sent[] = $message; }
    public function close() {}
}

class Timer {}

class Loop
{
    public static $instance;
    private $callback;
    public static function get() { return self::$instance; }
    public function addPeriodicTimer($delay, $callback) { $this->callback = $callback; return new Timer(); }
    public function cancelTimer($timer) {}
    public function flush() { ($this->callback)(new Timer()); }
}

function _json_decode($value) { return json_decode($value); }
function object_to_array($value) { return json_decode(json_encode($value), true); }
function getDecryptedInfo($token) { return (object) ['sentFrom' => 'php']; }
function refreshSocketAdminTimeout($connection, $info) {}
function isSocketServerMessage($message) { return false; }
function _log_message($message) {}
function dbGetUniqueUsers() { return []; }
function dbGetAllResourcesIdFromLive($key, $server) { return []; }
function dbGetRowFromResourcesId($id) { return dbGetAll()[0]; }
function dbGetAll()
{
    return [['resourceId' => 7, 'selfURI' => '/live/0/owner', 'yptDeviceId' => 'fixture-browser',
        'time' => time(), 'isCommandLine' => false, 'videos_id' => 0, 'users_id' => 0, 'live_key' => '', 'isAdmin' => false]];
}
