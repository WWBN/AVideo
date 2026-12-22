<?php

namespace Tests\Security\SocketSelfURICredentials {

    /** Test doubles for the helpers getEncryptedInfo() calls (resolved in this namespace first). */
    class Stub
    {
        public static $selfURI = '';
        public static $isCLI = false;
        public static $connections = [];
        public static $info;
    }

    class User
    {
        public static function getId() { return 1; }
        public static function isAdmin() { return true; }
        public static function getNameIdentification() { return 'Test admin'; }
        public static function getNameIdentificationById($id) { return 'Test user'; }
    }

    class AVideoPlugin
    {
        public static function isEnabledByName($name) { return false; }
    }

    function isCommandLineInterface() { return Stub::$isCLI; }
    function get_browser_name() { return 'Test browser'; }
    function getOS() { return 'Test OS'; }
    function getDeviceID($create) { return 'test-device'; }
    function getSelfURI() { return Stub::$selfURI; }
    function getVideos_id() { return 0; }
    function isLive() { return false; }
    function addSocketLivePublicIdToLiveKey($live_key) { return $live_key; }
    function getToken($timeout) { return 'token'; }
    function getRealIpAddr() { return '127.0.0.1'; }
    function _json_decode($value) { return json_decode((string) $value); }

    function encryptString($value)
    {
        return base64_encode(is_string($value) ? $value : json_encode($value));
    }

    function deviceIdToObject($id) { return (object) ['browser' => 'Test browser', 'os' => 'Test OS']; }
    function object_to_array($value) { return (array) $value; }
    function refreshSocketAdminTimeout($conn, $info) {}
    function getDecryptedInfo($token) { return Stub::$info; }
    function _log_message($message) {}
    function dbInsertConnection($client) { Stub::$connections[] = $client; }
    function utf8_encode($value) { return (string) $value; }

    class Types
    {
        const TESTING = 'TESTING';
    }

    class Connection
    {
        public $resourceId = 7;
        public $httpRequest;
        public $query;
        public function __construct($query) { $this->query = $query; $this->httpRequest = $this; }
        public function getUri() { return $this; }
        public function getQuery() { return $this->query; }
        public function close() {}
    }
}

namespace Tests\Security {

    use PHPUnit\Framework\TestCase;
    use Tests\Security\SocketSelfURICredentials\Stub;

    /**
     * GHSA-8372-493j-w5px: the socket token's selfURI is relayed by the socket server to every connected client
     * (users_id_online), anonymous ones included. Pages opened by the apps carry the login in the URL
     * (user + pass = _user_hash_, e.g. embedChatUrlMobile from objects/login.json.php), so the token must not keep it.
     */
    class SocketSelfURICredentialsTest extends TestCase
    {
        private $previousRequest;

        public static function setUpBeforeClass(): void
        {
            if (function_exists('Tests\Security\SocketSelfURICredentials\removeSocketSelfURICredentials')) {
                return;
            }
            $code = '';
            $sources = [
                '/plugin/YPTSocket/functions.php' => ['getEncryptedInfo', 'removeSocketSelfURICredentials'],
                '/objects/functions.php' => ['removeQueryStringParameter', 'fixURLQuery'],
            ];
            foreach ($sources as $file => $names) {
                $source = str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . $file));
                foreach ($names as $name) {
                    $start = strpos($source, "function {$name}(");
                    self::assertNotFalse($start, "{$name}() not found in {$file}");
                    $end = strpos($source, "\n}\n", $start);
                    $code .= substr($source, $start, $end - $start + 2) . "\n";
                }
            }
            eval('namespace Tests\Security\SocketSelfURICredentials; use stdClass; ' . $code);
        }

        protected function setUp(): void
        {
            $this->previousRequest = $_REQUEST;
            $_REQUEST = [];
            Stub::$selfURI = '';
            Stub::$isCLI = false;
            Stub::$connections = [];
        }

        protected function tearDown(): void
        {
            $_REQUEST = $this->previousRequest;
        }

        private function strip($url)
        {
            return SocketSelfURICredentials\removeSocketSelfURICredentials($url);
        }

        private function tokenSelfURI()
        {
            return json_decode(base64_decode(SocketSelfURICredentials\getEncryptedInfo()))->selfURI;
        }

        public function testAppChatURLLosesTheLoginToken()
        {
            $url = 'https://example.test/plugin/Chat2/?room_users_id=1&iframe=1&mobileMode=1&user=admin&pass=_user_hash_QUJD%3D%3D';
            $clean = $this->strip($url);
            $this->assertStringNotContainsString('pass', $clean);
            $this->assertStringNotContainsString('_user_hash_', $clean);
            parse_str(parse_url($clean, PHP_URL_QUERY), $params);
            $this->assertSame(['room_users_id' => '1', 'iframe' => '1', 'mobileMode' => '1', 'user' => 'admin'], $params);
            $this->assertSame('/plugin/Chat2/', parse_url($clean, PHP_URL_PATH));
        }

        public function testPasswordAndEncodedPassAreRemovedToo()
        {
            $clean = $this->strip('https://example.test:8443/plugin/MobileYPT/?user=admin&password=secret&encodedPass=1&key=abc');
            parse_str(parse_url($clean, PHP_URL_QUERY), $params);
            $this->assertSame(['user' => 'admin', 'key' => 'abc'], $params);
            $this->assertSame(8443, parse_url($clean, PHP_URL_PORT));
        }

        public function testPercentEncodedParameterNameIsRemoved()
        {
            // PHP decodes query keys, so "p%61ss" reaches $_REQUEST['pass'] and logs in like "pass".
            $clean = $this->strip('https://example.test/plugin/MobileYPT/?user=admin&p%61ss=_user_hash_QUJD');
            $this->assertStringNotContainsString('_user_hash_', $clean);
        }

        public function testURLsWithoutCredentialsAreUnchanged()
        {
            $urls = [
                'https://example.test/video/12/some-title?channelName=x&t=30',
                'https://example.test/plugin/Chat2/View/Chat_polls/chat_poll.php?poll_id=5',
                'https://example.test/?search=a%20b&tags_id[]=1&tags_id[]=2',
                'https://example.test/plugin/Live/?passcode=1',
                'https://example.test/',
                '/relative/path?x=1',
                '',
            ];
            foreach ($urls as $url) {
                $this->assertSame($url, $this->strip($url), $url);
            }
            $this->assertNull($this->strip(null));
        }

        public function testPollPatternStillMatchesAfterRemoval()
        {
            // vote_poll.json.php sends to pages matching this pattern (send_to_uri_pattern).
            $clean = $this->strip('https://example.test/plugin/Chat2/View/Chat_polls/chat_poll.php?poll_id=5&user=a&pass=_user_hash_x');
            $this->assertMatchesRegularExpression('/Chat_polls.chat_poll.php\?poll_id=5/', $clean);
        }

        public function testTokenFromThePageURLDoesNotKeepTheLogin()
        {
            Stub::$selfURI = 'https://example.test/plugin/MobileYPT/?user=admin&pass=_user_hash_QUJD';
            $this->assertSame('https://example.test/plugin/MobileYPT/?user=admin', $this->tokenSelfURI());
        }

        public function testTokenFromTheRequestedSelfURIDoesNotKeepTheLogin()
        {
            $_REQUEST['webSocketSelfURI'] = 'https://example.test/plugin/Chat2/?mobileMode=1&user=admin&pass=_user_hash_QUJD';
            $this->assertSame('https://example.test/plugin/Chat2/?mobileMode=1&user=admin', $this->tokenSelfURI());
        }

        public function testOrdinaryTokenKeepsTheSelfURI()
        {
            $_REQUEST['webSocketSelfURI'] = 'https://example.test/video/12/title?t=30';
            $this->assertSame('https://example.test/video/12/title?t=30', $this->tokenSelfURI());
        }

        public function testEncodedPassAloneIsRemoved()
        {
            $this->assertSame('https://example.test/?x=1', $this->strip('https://example.test/?encodedPass=1&x=1'));
        }

        public function testHostlessURLsAreCleanedWithoutChangingTheirShape()
        {
            foreach (['/plugin/Chat2/', 'chat_poll.php', '', '//example.test/chat'] as $path) {
                $this->assertSame($path . '?poll_id=5#chat', $this->strip($path . '?poll_id=5&pass=secret#chat'));
            }
        }

        public function testCredentialRemovalPreservesOtherQueryBytesAndFragment()
        {
            $base = 'https://example.test:443/plugin/Chat2/';
            $query = 'poll_id=5&tag=a&tag=b&search=a%20b&tags_id[]=1&tags_id[]=2&flag';
            $this->assertSame($base . '?' . $query . '#chat', $this->strip($base . '?pass=secret&' . $query . '&password=other#chat'));
        }

        public function testCredentialDetectionIsNotLimitedByMaxInputVars()
        {
            $query = str_repeat('x=1&', (int) ini_get('max_input_vars') + 1);
            $this->assertSame('https://example.test/?' . rtrim($query, '&'), $this->strip('https://example.test/?' . $query . 'p%61ss=secret'));
        }

        public function testArrayCredentialNamesAreRemoved()
        {
            $this->assertSame('/chat?room_users_id=5', $this->strip('/chat?pass[]=secret&password[x]=other&room_users_id=5'));
        }

        public function testRecoveryPageDoesNotExposeTheResetCredential()
        {
            $this->assertSame('https://example.test/recoverPass?user=test', $this->strip('https://example.test/recoverPass?user=test&recoverpass=secret'));
        }

        public function testCLISenderAndMobileConfigurationKeepTheirContracts()
        {
            Stub::$isCLI = true;
            $info = json_decode(base64_decode(SocketSelfURICredentials\getEncryptedInfo(0, 'Chat_polls.chat_poll.php', 'php')));
            $this->assertSame('', $info->selfURI);
            $this->assertTrue($info->isCommandLineInterface);
            $this->assertSame('Chat_polls.chat_poll.php', $info->send_to_uri_pattern);
            $this->assertSame('php', $info->sentFrom);
            Stub::$isCLI = false;
            $info = json_decode(base64_decode(SocketSelfURICredentials\getEncryptedInfo(0, '', 'browser', false)));
            $this->assertSame(1, $info->from_users_id);
            $this->assertFalse($info->isAdmin);
        }

        public function testPHPHandshakesCleanOverridesBeforeStoringConnections()
        {
            foreach (['Message', 'MessageSQLite', 'MessageSQLiteV2'] as $server) {
                $class = 'Tests\\Security\\SocketSelfURICredentials\\' . $server;
                if (!class_exists($class, false)) {
                    $source = str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . '/plugin/YPTSocket/' . $server . '.php'));
                    $start = strpos($source, 'function onOpen(');
                    $end = strpos($source, "\n    }", $start);
                    self::assertNotFalse($start);
                    self::assertNotFalse($end);
                    $method = substr($source, $start, $end - $start + 6);
                    $method = str_replace('\\SocketMessageType', 'Types', $method);
                    eval('namespace Tests\\Security\\SocketSelfURICredentials; use Tests\\Security\\SocketSelfURICredentials\\Connection as ConnectionInterface; class ' . $server . ' {'
                        . 'public $clients = [], $clientsUsersId = [], $clientsWatchVideosId = [];'
                        . 'public function setClient($conn, $client) { $this->clients[$conn->resourceId] = $client; }'
                        . 'public function shouldPropagateInfo($client) { return false; }'
                        . 'public function isDeviceCommandLine($id) { return false; }'
                        . 'public function setTimeout($conn) {}'
                        . 'public ' . $method . '}');
                }
                Stub::$info = (object) ['from_users_id' => 1, 'isAdmin' => false, 'user_name' => 'Test user', 'browser' => 'Test browser',
                    'yptDeviceId' => 'test-device', 'videos_id' => 0, 'live_key' => null, 'ip' => '127.0.0.1', 'location' => false,
                    'selfURI' => 'https://example.test/chat?room_users_id=0'];
                $handler = new $class();
                $conn = new SocketSelfURICredentials\Connection(http_build_query(['webSocketToken' => 'fixture',
                    'webSocketSelfURI' => 'https://example.test/chat?room_users_id=0&pass=secret', 'page_title' => 'Chat']));
                $handler->onOpen($conn);
                $this->assertSame('https://example.test/chat?room_users_id=0', $handler->clients[7]['selfURI'], $server);
                if ($server !== 'Message') {
                    $this->assertSame('https://example.test/chat?room_users_id=0', end(Stub::$connections)['selfURI'], $server);
                }
            }
        }
    }
}
