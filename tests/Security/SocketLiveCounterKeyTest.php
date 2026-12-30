<?php

namespace Tests\Security\SocketLiveCounterKey {

    class Stub
    {
        public static $all = [];
        public static $toUsers = [];
        public static $restricted = [];
        public static $owners = [];
        public static $schedules = [];
        public static $hideUserGroups = false;
        public static $wire = [];
        public static $applications = [];
        public static $published = [];
        public static $useLiveServers = true;
        public static $unlisted = [];
    }

    function decryptString($value) { return $value; }
    function _json_decode($value) { return json_decode($value); }
    function verifyTokenSocket($token, $admin) { return $token === 'fixture'; }
    function isSocketTokenJsonSigned($json) { return false; }

    class AVideoPlugin
    {
        public static function isEnabledByName($name) { return false; }
        public static function getDataObject($name) { return (object) ['hideUserGroups' => Stub::$hideUserGroups]; }
        public static function getObjectData($name) { return (object) ['useLiveServers' => Stub::$useLiveServers]; }
    }

    class Live_schedule
    {
        public $groups;
        public $key;
        public function getKey() { return $this->key; }
        public $users_id;
        public function __construct($groups, $users_id) { $this->groups = $groups; $this->users_id = $users_id; }
        public function getUserGroups() { return $this->groups; }
        public function getUsers_id() { return $this->users_id; }
    }

    class LiveTransmition
    {
        public $private;
        public $users_id;
        public function __construct($private, $users_id) { $this->private = $private; $this->users_id = $users_id; }
        public static function keyExists($key)
        {
            // Like the real one: a rendition or a name with other characters has no row.
            return preg_match('/_(hi|low|mid)$|[&=]/', $key) ? false : ['users_id' => 9, 'public' => in_array($key, Stub::$unlisted, true) ? 0 : 1];
        }
        public function getGroups() { return $this->private ? [8] : []; }
        public function isAPrivateLive() { return $this->private; }
        public function getUsers_id() { return $this->users_id; }
    }

    function sendSocketMessage($msg, $callback, $ids, $pattern = '') { Stub::$wire[] = [$msg, $callback, $ids]; }
    function _error_log($msg, $level = 0) {}
    function getStatsNotifications($force = false, $listItIfIsAdminOrOwner = true) { return ['applications' => Stub::$applications]; }
    function sendSocketMessageToAll($msg, $callback = '') { Stub::$all[] = ['msg' => $msg, 'callback' => $callback]; return true; }
    function sendSocketMessageToUsers_id($msg, $users_id, $callback = '') { Stub::$toUsers[] = ['msg' => $msg, 'users_id' => $users_id, 'callback' => $callback]; return true; }
}

namespace {

    use PHPUnit\Framework\TestCase;

    /**
     * GHSA-g47w-frrc-8xr7: the transmission key of a user-group restricted live must not reach every socket client
     * (counter names, Live::notifySocketStats() broadcasts, stats built with the saving user's privileges).
     */
    class SocketLiveCounterKeyTest extends TestCase
    {
        const NS = 'Tests\\Security\\SocketLiveCounterKey';
        private static $loaded = false;
        private static $root;

        private static function source($file)
        {
            return file_get_contents(self::$root . $file);
        }

        /** Returns a function/method (with its docblock-free signature) by matching braces. */
        private static function extract($source, $signature)
        {
            $start = strpos($source, $signature);
            self::assertNotFalse($start, "missing {$signature}");
            $open = strpos($source, '{', $start);
            $depth = 0;
            $len = strlen($source);
            for ($i = $open; $i < $len; $i++) {
                if ($source[$i] === '{') {
                    $depth++;
                } elseif ($source[$i] === '}') {
                    $depth--;
                    if ($depth === 0) {
                        return substr($source, $start, $i - $start + 1);
                    }
                }
            }
            self::fail("unbalanced {$signature}");
        }

        public static function setUpBeforeClass(): void
        {
            self::$root = dirname(__DIR__, 2) . '/';
            if (self::$loaded) {
                return;
            }
            self::$loaded = true;
            $socket = self::source('objects/functionsSocket.php');
            $code = '';
            foreach (['getSocketLiveClassName', 'getSocketLivePublicId', 'getSocketLivePublicClassName', 'addSocketLivePublicClassToLabels', 'addSocketLivePublicIdToLiveKey'] as $name) {
                $code .= self::extract($socket, "function {$name}(") . "\n";
            }
            // class_exists() takes a global name; point it to the test double that carries the real signer
            $code = str_replace("'Live_restreams'", "'" . self::NS . "\\\\Live_restreams'", $code);
            $code .= self::extract($socket, 'function sendSocketMessageToAll(');
            $code = str_replace('function sendSocketMessageToAll(', 'function broadcastForTest(', $code);
            $restreams = self::source('plugin/Live/Objects/Live_restreams.php');
            $code .= "class Live_restreams {\n" . self::extract($restreams, 'public static function signRestreamTokenData(') . "\n}\n";

            foreach (['getDecryptedInfo', 'getAnonymousSocketInfo'] as $name) {
                $code .= self::extract(self::source('plugin/YPTSocket/functions.php'), "function {$name}(");
            }
            // class_exists('Live') takes a global name; point it to the Live test double below
            $code .= str_replace("'Live'", "'" . self::NS . "\\\\Live'", self::extract(self::source('plugin/YPTSocket/functions.php'), 'function removeSocketSelfURICredentials('));
            $code .= 'class LiveLinks {' . self::extract(self::source('plugin/LiveLinks/LiveLinks.php'), 'static function notifySocketToRemoveLiveLinks(') . '}';
            $live = self::source('plugin/Live/Live.php');
            $code .= "class Live {\n"
                . self::extract($live, 'public static function cleanUpKey(') . "\n"
                . self::extract($live, 'public static function isAdaptiveTransmition(') . "\n"
                . self::extract($live, 'public static function isPlayListTransmition(') . "\n"
                . self::extract($live, 'public static function isSubTransmition(') . "\n"
                . self::extract($live, 'private static function getSocketLiveObject(') . "\n"
                . self::extract($live, 'public static function getSocketLiveMenuRows(') . "\n"
                . self::extract($live, 'private static function getKeyFreeSocketLiveMessage(') . "\n"
                . self::extract($live, 'private static function getSocketLiveOffStatus(') . "\n"
                . self::extract($live, 'public static function notifySocketStats(') . "\n"
                . self::extract($live, 'public static function isApplicationListed(') . "\n"
                . self::extract($live, 'public static function isLiveKeyRestrictedToUserGroups(') . "\n"
                . "public static function getStatsServersIds() { return array_keys(Stub::\$published); }\n"
                . self::extract($live, 'public static function getStatsServerIdForHistory(') . "\n"
                . self::extract($live, 'public static function isAdaptive(') . "\n"
                . "public static function getPublishedKeysFromStats(\$id) { return Stub::\$published[\$id] ?? null; }\n"
                . "public static function getLiveTransmitionObjectFromKey(\$key) {\n"
                . "  if (isset(Stub::\$schedules[\$key])) { return new Live_schedule(Stub::\$schedules[\$key], Stub::\$owners[\$key] ?? 0); }\n"
                . "  if (!isset(Stub::\$restricted[\$key])) { return false; }\n"
                . "  return new LiveTransmition(Stub::\$restricted[\$key], Stub::\$owners[\$key] ?? 0);\n"
                . "}\n}\n";
            eval('namespace ' . self::NS . "; use stdClass;\n" . $code);
        }

        private $previousGlobal;

        protected function tearDown(): void
        {
            $GLOBALS['global'] = $this->previousGlobal;
        }

        protected function setUp(): void
        {
            global $global;
            $this->previousGlobal = $global;
            $global['systemRootPath'] = sys_get_temp_dir() . '/avideo-socket-live-counter-missing/';
            $global['saltV2'] = 'test-secret-v2';
            $global['salt'] = 'test-salt';
            $ns = self::NS . '\\Stub';
            $ns::$all = [];
            $ns::$toUsers = [];
            $ns::$restricted = [];
            $ns::$owners = [];
            $ns::$schedules = [];
            $ns::$published = [];
            $ns::$useLiveServers = true;
            $ns::$hideUserGroups = false;
            $ns::$wire = [];
            $ns::$applications = [];
            $ns::$unlisted = [];
            unset($GLOBALS['_isApplicationListed']);
        }

        private function fn($name, ...$args)
        {
            return call_user_func(self::NS . '\\' . $name, ...$args);
        }

        public function testLiveLinkRemovalSendsOnlyTheLinkId()
        {
            $stub = self::NS . '\\Stub';
            call_user_func([self::NS . '\\LiveLinks', 'notifySocketToRemoveLiveLinks'], 42);
            $this->assertSame('socketRemoveLiveLinks', $stub::$all[0]['callback']);
            $this->assertSame(['liveLinks_id' => 42], $stub::$all[0]['msg']);
        }

        public function testPublicCounterNameDoesNotContainTheKey()
        {
            $key = '5f2b1c3d4e5a6';
            $name = $this->fn('getSocketLivePublicClassName', $key, 2);
            $this->assertMatchesRegularExpression('/^total_on_live_[a-f0-9]{64}_2$/', $name);
            $this->assertStringNotContainsString($key, $name);
            $this->assertNotSame('total_on_live_' . hash('sha256', $key) . '_2', $name, 'must use the server secret');

            global $global;
            $global['saltV2'] = 'another-secret';
            $this->assertNotSame($name, $this->fn('getSocketLivePublicClassName', $key, 2));
        }

        public function testWithoutSecretCountersAreOmitted()
        {
            global $global;
            $global['saltV2'] = '';
            $global['salt'] = '';
            $this->assertSame('', $this->fn('getSocketLivePublicClassName', 'abc', 3));
            $token = $this->fn('addSocketLivePublicIdToLiveKey', ['key' => 'abc', 'socket_id' => 'client']);
            $this->assertSame('', $token['socket_id']);
            $this->assertSame('abc', $token['key']);
        }

        public function testTokenAndMarkupUseTheSameName()
        {
            $liveKey = $this->fn('addSocketLivePublicIdToLiveKey', (object) ['key' => 'abc123', 'live_servers_id' => 4, 'socket_id' => 'client-value']);
            $this->assertIsArray($liveKey);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $liveKey['socket_id']);
            $this->assertSame('abc123', $liveKey['key']);
            $this->assertSame($this->fn('getSocketLivePublicClassName', 'abc123', 4), 'total_on_live_' . $liveKey['socket_id'] . '_4');
            $this->assertFalse($this->fn('addSocketLivePublicIdToLiveKey', false));

            $noKey = $this->fn('addSocketLivePublicIdToLiveKey', ['liveLink' => 7, 'socket_id' => 'client-value']);
            $this->assertArrayNotHasKey('socket_id', $noKey);
        }

        public function testLabelsGetThePublicClassOnlyOnTheWatchingNowCounter()
        {
            // markup of LiveUsers::getWatchingNowLabel()/getLabels() 5.7 (unchanged plugin)
            $class = 'total_on_live_abc123_1';
            $html = '<div class="label label-primary videoViews" ><i class="fa fa-eye"></i> <b class="total_on ' . $class . ' liveUsersOnline"></b></div>'
                . '<div class="label label-default" ><i class="fa fa-user"></i> <b class="views_on_' . $class . ' liveUsersViews">10</b></div>';
            $public = $this->fn('getSocketLivePublicClassName', 'abc123', 1);
            $out = $this->fn('addSocketLivePublicClassToLabels', $html, 'abc123', 1);
            $this->assertStringContainsString('class="total_on ' . $class . ' ' . $public . ' liveUsersOnline"', $out);
            $this->assertStringContainsString('class="views_on_' . $class . ' liveUsersViews"', $out);
            $this->assertStringContainsString('data-live-views="' . $this->fn('getSocketLivePublicId', 'abc123') . '_1"', $out);
            $this->assertSame(1, substr_count($out, $public));
            $this->assertSame($out, $this->fn('addSocketLivePublicClassToLabels', $out, 'abc123', 1));
            $this->assertSame('', $this->fn('addSocketLivePublicClassToLabels', '', 'abc123', 1));
        }

        public function testBroadcastOfAGroupRestrictedLiveHasNoKey()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['privkey' => true, 'pubkey' => false];
            $stub::$owners = ['privkey' => 9];
            $stats = ['applications' => [
                ['key' => 'privkey', 'm3u8' => 'https://live.test/privkey.m3u8'],
                ['key' => 'pubkey', 'm3u8' => 'https://live.test/pubkey.m3u8'],
            ], 'countLiveStream' => 2, 'hidden_applications' => [['key' => 'hidden']]];
            $event = ['key' => 'privkey-2', 'cleanKey' => 'privkey', 'live_servers_id' => 1, 'live_index' => '2', 'users_id' => 9,
                'live_transmitions_history_id' => 33, 'title' => 'Members only', 'live_schedule' => 0, 'isPrivate' => true,
                'm3u8' => 'https://live.test/privkey.m3u8', 'stats' => $stats];
            $stub::$restricted['privkey-2'] = true;
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveONCallback', $event);

            $this->assertCount(1, $stub::$all);
            $all = json_encode($stub::$all[0]['msg']);
            $this->assertStringNotContainsString('privkey', $all);
            $this->assertStringNotContainsString('hidden', $all);
            $this->assertStringContainsString('pubkey', $all);
            $this->assertSame(1, $stub::$all[0]['msg']['stats']['countLiveStream']);

            $this->assertSame('socketLiveONCallback', $stub::$all[0]['callback']);
            $this->assertCount(0, $stub::$toUsers, 'one broadcast, no separate delivery to accounts');
            $msg = $stub::$all[0]['msg'];
            // pages match it with the same value as live_key.socket_id / the public counter class
            $this->assertSame($this->fn('getSocketLivePublicId', 'privkey-2'), $msg['socket_id']);
            $this->assertSame($this->fn('getSocketLivePublicId', 'privkey'), $msg['clean_socket_id']);
            $this->assertSame(['socket_id', 'clean_socket_id', 'live_servers_id', 'live_index', 'live_schedule', 'live_transmitions_history_id',
                'users_id', 'title', 'isPrivate', 'iskeyPlayListScheduled', 'stats'], array_keys($msg));
            $this->assertSame([1, '2', 9, 33, 'Members only'], [$msg['live_servers_id'], $msg['live_index'], $msg['users_id'],
                $msg['live_transmitions_history_id'], $msg['title']]);
        }

        public function testBroadcastOmitsLiveLinksForLoggedUsersOnly()
        {
            $stub = self::NS . '\\Stub';
            $stats = ['applications' => [
                ['className' => 'liveLink_5', 'title' => 'Members', 'loggedOnly' => true],
                ['className' => 'liveLink_6', 'title' => 'Public', 'loggedOnly' => false],
            ], 'countLiveStream' => 2];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveONCallback', ['stats' => $stats]);
            $sent = $stub::$all[0]['msg']['stats'];
            $this->assertSame(['liveLink_6'], array_column($sent['applications'], 'className'));
            $this->assertSame(1, $sent['countLiveStream']);

            $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/LiveLinks.php');
            $this->assertStringContainsString("\$row['loggedOnly'] = \$value['type'] == LiveLinksTable::TYPE_LOGGED_ONLY;", $source);
        }

        /** The saver's own menu lookup (_getStats()) runs before the snapshot of the same request is filtered. */
        public function testSharedSnapshotOmitsUnlistedLivesTheSaverMaySee()
        {
            $ns = self::NS . '\\Listing';
            if (!class_exists($ns . '\\Live', false)) {
                $functions = self::source('objects/functions.php');
                eval('namespace ' . $ns . ';
                    function TimeLogStart($name) {}
                    function TimeLogEnd($name, $line) {}
                    function deleteStatsNotifications() {}
                    function object_to_array($value) { return $value; }
                    class LiveCacheHandler {}
                    class AVideoPlugin {
                        static function isEnabledByName($name) { return true; }
                        static function getLiveApplicationArray() {
                            return [
                                ["key" => "later", "href" => "/later", "users_id" => 9, "type" => "scheduleLive"],
                                ["liveLinks_id" => 5, "href" => "/members", "users_id" => 8, "type" => "LiveLink", "loggedOnly" => true],
                                ["liveLinks_id" => 6, "href" => "/public", "users_id" => 8, "type" => "LiveLink", "loggedOnly" => false],
                                ["liveLinks_id" => 4, "href" => "/group", "users_id" => 8, "type" => "LiveLink", "loggedOnly" => false],
                            ];
                        }
                    }
                    class LiveLinks {
                        static function userCanWatch($user, $link) { return $link === 6 || ($link === 5 && $user !== 7) || ($link === 4 && $user === 9); }
                    }
                    class User {
                        static $id = 0;
                        static $admin = false;
                        static function isAdmin() { return self::$admin; }
                        static function isLogged() { return self::$id > 0; }
                        static function getId() { return self::$id; }
                    }
                    class LiveTransmition {
                        static function keyExists($key) { return ["users_id" => 9, "public" => $key === "listed" ? 1 : 0]; }
                    }
                    class Live {
                        static function canSeeLiveFromLiveKey($key) { return !empty($key); }
                        static function getStats() {
                            $apps = [];
                            foreach (["listed", "unlisted"] as $key) {
                                if (self::isApplicationListed($key)) {
                                    $apps[] = ["key" => $key, "href" => "/" . $key, "users_id" => 9, "type" => "live"];
                                }
                            }
                            return ["applications" => $apps];
                        }
                        ' . self::extract(self::source('plugin/Live/Live.php'), 'public static function isApplicationListed(') . '
                    }
                    ' . self::extract($functions, 'function getStatsNotifications('));
            }
            $user = $ns . '\\User';
            $stats = function ($forViewer) use ($ns) {
                unset($GLOBALS['__getStatsNotifications__'], $GLOBALS['_isApplicationListed']);
                return array_column(call_user_func($ns . '\\getStatsNotifications', false, $forViewer)['applications'], 'key');
            };
            foreach (['admin' => [1, true], 'owner' => [9, false]] as $name => $session) {
                list($user::$id, $user::$admin) = $session;
                $this->assertSame(['listed'], $stats(false), "{$name}: shared snapshot");
                $this->assertSame(['listed', 'unlisted', 'later'], $stats(true), "{$name}: own menu");
                // Both lists in one request, in either order: neither may be served from the other one's result.
                foreach ([[true, false], [false, true]] as $order) {
                    unset($GLOBALS['__getStatsNotifications__'], $GLOBALS['_isApplicationListed']);
                    foreach ($order as $forViewer) {
                        $keys = array_column(call_user_func($ns . '\\getStatsNotifications', false, $forViewer)['applications'], 'key');
                        $this->assertSame($forViewer ? ['listed', 'unlisted', 'later'] : ['listed'], $keys, "{$name}: same request");
                    }
                }
            }
            // Live Links have no RTMP key: a public one is for everyone, and login and group rules still apply.
            foreach ([9 => [5, 6, 4], 7 => [6], 0 => [6]] as $id => $expected) {
                list($user::$id, $user::$admin) = [$id, false];
                unset($GLOBALS['__getStatsNotifications__'], $GLOBALS['_isApplicationListed']);
                foreach ([false, true] as $viewer) {
                    $rows = call_user_func($ns . '\\getStatsNotifications', false, $viewer)['applications'];
                    $this->assertSame($viewer ? $expected : [], array_values(array_column($rows, 'liveLinks_id')), "viewer {$id}");
                }
            }
            $this->assertSame(['listed'], $stats(true), 'anonymous visitor');
            unset($GLOBALS['__getStatsNotifications__'], $GLOBALS['_isApplicationListed']);
        }

        public function testBroadcastRechecksRowsAddedAfterTheSharedListing()
        {
            $stub = self::NS . '\\Stub';
            $stub::$unlisted = ['unlisted'];
            // History can append a fallback card after getStatsNotifications() using the older cached visibility.
            $stats = ['applications' => [
                ['key' => 'unlisted', 'isPrivate' => false, 'className' => 'live_1_unlisted'],
                ['key' => 'public', 'isPrivate' => false],
            ], 'countLiveStream' => 2];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveONCallback', ['stats' => $stats]);
            $sent = $stub::$all[0]['msg']['stats'];
            $this->assertSame(['public'], array_column($sent['applications'], 'key'));
            $this->assertSame(1, $sent['countLiveStream']);
            $this->assertStringNotContainsString('unlisted', json_encode($sent));
        }

        public function testUnlistedOffKeepsOtherStreamsOnlineWithoutListingThem()
        {
            $stub = self::NS . '\\Stub';
            $stub::$unlisted = ['channel', 'channel-1', 'channel-2'];
            $event = ['key' => 'channel-2', 'cleanKey' => 'channel', 'live_servers_id' => 1,
                'stats' => ['applications' => [], 'hidden_applications' => [
                    ['key' => 'channel-1', 'live_servers_id' => 1], ['key' => 'channel-2', 'live_servers_id' => 2],
                ]]];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $msg = $stub::$all[0]['msg'];
            $this->assertTrue($msg['hasOtherStream'] ?? false);
            $this->assertTrue($msg['sameKeyElsewhere'] ?? false);
            $this->assertSame(['applications' => []], $msg['stats']);
            $this->assertStringNotContainsString('channel-1', json_encode($msg));

            $event['stats']['hidden_applications'] = [];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $this->assertArrayNotHasKey('hasOtherStream', $stub::$all[1]['msg']);
            $this->assertArrayNotHasKey('sameKeyElsewhere', $stub::$all[1]['msg']);
        }

        public function testRestrictedOffKeepsOnlyTheStatusOfOtherStreams()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['channel-2' => true, 'channel-1' => true];
            $event = ['key' => 'channel-2', 'cleanKey' => 'channel', 'live_servers_id' => 1];
            $event['stats'] = ['applications' => [['key' => 'channel-1', 'live_servers_id' => 1]],
                'hidden_applications' => [['key' => 'channel-2', 'live_servers_id' => '2']]];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $msg = $stub::$all[0]['msg'];
            $this->assertTrue($msg['hasOtherStream'] ?? false);
            $this->assertTrue($msg['sameKeyElsewhere'] ?? false);
            $this->assertSame([], $msg['stats']['applications']);
            $this->assertStringNotContainsString('channel', json_encode($msg));

            $event['stats'] = ['applications' => [], 'hidden_applications' => [
                ['key' => 'channel-2', 'live_servers_id' => '1'], ['key' => 'channels-1'], ['key' => 'channel'],
                ['key' => 'channel-3', 'comingsoon' => 123]]];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $last = $stub::$all[1]['msg'];
            $this->assertArrayNotHasKey('hasOtherStream', $last);
            $this->assertArrayNotHasKey('sameKeyElsewhere', $last);
        }

        public function testRestrictedOffReadsOtherStreamsFromThePublishedKeysWhenTheStatsMaskThem()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['channel-2' => true];
            // on_publish_done has no session: Live::_getStats() lists restricted lives only masked, without a server
            $event = ['key' => 'channel-2', 'cleanKey' => 'channel', 'live_servers_id' => 1, 'stats' => ['applications' => [],
                'hidden_applications' => [['key' => '*****el-1'], ['key' => '*****el-2']]]];
            $stub::$published = [1 => ['keys' => ['channel-1' => true, 'other' => true]], 2 => ['keys' => ['channel-2' => true]], 3 => null];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $msg = $stub::$all[0]['msg'];
            $this->assertTrue($msg['hasOtherStream'] ?? false);
            $this->assertTrue($msg['sameKeyElsewhere'] ?? false);
            $this->assertStringNotContainsString('channel', json_encode($msg));

            $stub::$published = [1 => ['keys' => ['channel-2' => true, 'channels-1' => true]], 2 => null];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $this->assertArrayNotHasKey('hasOtherStream', $stub::$all[1]['msg']);
            $this->assertArrayNotHasKey('sameKeyElsewhere', $stub::$all[1]['msg']);

            $stub::$published = [1 => ['keys' => ['channel-1' => true]], 2 => ['keys' => ['channel-2' => true]]];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveONCallback', $event);
            $this->assertArrayNotHasKey('hasOtherStream', $stub::$all[2]['msg']);
            $this->assertArrayNotHasKey('sameKeyElsewhere', $stub::$all[2]['msg']);
        }

        public function testRestrictedOffDoesNotCountAdaptiveRenditionsAsOtherStreams()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['channel-2' => true];
            $stub::$published = [1 => ['keys' => ['channel-2_hi' => true, 'channel-2_mid' => true, 'channel-2_low' => true]]];
            $event = ['key' => 'channel-2', 'cleanKey' => 'channel', 'live_servers_id' => 1];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $this->assertArrayNotHasKey('hasOtherStream', $stub::$all[0]['msg']);

            $stub::$published[1]['keys']['channel-20'] = true;
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $this->assertTrue($stub::$all[1]['msg']['hasOtherStream']);
        }

        public function testRestrictedScheduleOffUsesTheSameServerMappingForRowsAndPublishedNames()
        {
            $stub = self::NS . '\\Stub';
            $stub::$schedules = ['scheduled' => [3]];
            $stub::$useLiveServers = false;
            $stub::$published = [0 => ['keys' => ['scheduled' => true]]];
            $event = ['key' => 'scheduled', 'cleanKey' => 'scheduled', 'live_servers_id' => 7,
                'stats' => ['applications' => [['key' => 'scheduled', 'live_servers_id' => 0]]]];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $this->assertArrayNotHasKey('sameKeyElsewhere', $stub::$all[0]['msg']);

            $stub::$useLiveServers = true;
            $stub::$published = [];
            $event['stats']['applications'][0]['live_servers_id'] = 8;
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event);
            $this->assertTrue($stub::$all[1]['msg']['sameKeyElsewhere']);
        }

        public function testBroadcastOfAGroupRestrictedScheduleHasNoKey()
        {
            $stub = self::NS . '\\Stub';
            $stub::$schedules = ['schedkey' => [3]];
            $stub::$owners = ['schedkey' => 5];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', ['key' => 'schedkey', 'cleanKey' => 'schedkey', 'stats' => ['applications' => [['key' => 'schedkey']]]]);
            $this->assertStringNotContainsString('schedkey', json_encode($stub::$all[0]['msg']));
            $this->assertSame($this->fn('getSocketLivePublicId', 'schedkey'), $stub::$all[0]['msg']['socket_id']);
            $this->assertSame('socketLiveOFFCallback', $stub::$all[0]['callback']);
            $this->assertCount(0, $stub::$toUsers);
        }

        public function testStatsDoNotCarryTheRequestedRestrictedStreamOrHiddenOnlyCount()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['secretstream' => true];
            $stats = ['name' => 'secretstream', 'stream' => ['name' => 'secretstream'],
                'applications' => [], 'hidden_applications' => [['key' => 'secretstream']], 'countLiveStream' => 1];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', ['stats' => $stats]);
            $this->assertStringNotContainsString('secretstream', json_encode($stub::$all));
            $this->assertSame(0, $stub::$all[0]['msg']['stats']['countLiveStream']);
        }

        /** on_publish_done of an unlisted live can also end another live: every RTMP callback sets $_REQUEST['name']. */
        public function testStatsDoNotCarryTheRequestedUnlistedStream()
        {
            $stub = self::NS . '\\Stub';
            $stub::$unlisted = ['unlistedstream'];
            $stub::$restricted = ['groupstream' => true];
            // The callbacks look the stream up without & and =, but $_REQUEST['name'] keeps them; renditions have no row.
            $names = ['unlistedstream' => false, 'unlistedstream&' => false, 'unlistedstream=' => false, 'unlistedstream_hi' => false,
                'groupstream&' => false, 'listedstream' => true];
            foreach ($names as $name => $kept) {
                $stub::$all = [];
                $stats = ['name' => $name, 'stream' => ['name' => $name], 'applications' => [], 'countLiveStream' => 0];
                call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', ['key' => 'other', 'stats' => $stats]);
                $this->assertSame($kept, strpos(json_encode($stub::$all), $name) !== false, $name);
            }
        }

        /** The save reads the old row first and readSql() keeps it for the whole request. */
        public function testLiveUnlistedInThisRequestIsNotListedInTheSharedSnapshot()
        {
            $ns = self::NS . '\\Saved';
            eval('namespace ' . $ns . ';
                class sqlDAL {
                    static $public = 1;
                    static $exists = true;
                    static $cache = [];
                    static function readSql($sql, $formats, $values, $refreshCache = false) {
                        $id = $sql . implode($values);
                        $row = !self::$exists || (strpos($sql, "live_schedule ls") === false && $values[0] === "schedule") ? null
                            : ["id" => 1, "users_id" => 9, "public" => self::$public, "title" => "", "live_password" => "", "scheduled_password" => ""];
                        if ($refreshCache) { return $row; }
                        return self::$cache[$id] = self::$cache[$id] ?? $row;
                    }
                    static function fetchAssoc($result) { return $result; }
                    static function close($result) {}
                }
                function cleanUpRowFromDatabase($row) { return $row; }
                class AVideoPlugin { static function isEnabledByName($name) { return false; } }
                class User { static function isAdmin() { return false; } static function getId() { return 9; } }
                class LiveStreamTitle { static function getCustomTitleHTMLFromKey($users_id, $key) { return ""; } }
                class LiveTransmition {
                    static function getTableName() { return "live_transmitions"; }
                    ' . self::extract(self::source('plugin/Live/Objects/LiveTransmition.php'), 'public static function keyExists(') . '
                }
                class Live_schedule {
                    static function getTableName() { return "live_schedule"; }
                    ' . self::extract(self::source('plugin/Live/Objects/Live_schedule.php'), 'public static function keyExists(') . '
                }
                class Live {
                    static function isAdaptiveTransmition($key) { return false; }
                    static function cleanUpKey($key) { return explode("-", $key)[0]; }
                    static function getLiveServersIdRequest() { return 0; }
                    ' . self::extract(self::source('plugin/Live/Live.php'), 'public static function isApplicationListed(') . '
                }');
            $dal = $ns . '\\sqlDAL';
            foreach (['stream' => 'stream-1', 'schedule' => 'schedule'] as $saved => $published) {
                foreach ([[1, false], [0, true]] as list($before, $listedAfter)) {
                    unset($GLOBALS['_isApplicationListed']);
                    $dal::$cache = [];
                    $dal::$public = $before;
                    $this->assertEquals($before, call_user_func([$ns . '\\LiveTransmition', 'keyExists'], $saved)['public']);
                    $dal::$public = 1 - $before;
                    $this->assertSame($listedAfter, (bool) call_user_func([$ns . '\\Live', 'isApplicationListed'], $published, false), $published);
                    $this->assertTrue((bool) call_user_func([$ns . '\\Live', 'isApplicationListed'], $published), 'the owner still sees it');
                }
            }
            // "Drop publisher and reset key" (control.json.php) reads the old key first. The stream is still active under
            // it when the new key is saved, and the cached row still lets canSeeLiveFromLiveKey() accept it.
            unset($GLOBALS['_isApplicationListed']);
            list($dal::$cache, $dal::$public) = [[], 0];
            $this->assertNotEmpty(call_user_func([$ns . '\\LiveTransmition', 'keyExists'], 'stream'));
            $dal::$exists = false;
            $this->assertNotEmpty(call_user_func([$ns . '\\LiveTransmition', 'keyExists'], 'stream-1'), 'cached row');
            $this->assertFalse(call_user_func([$ns . '\\Live', 'isApplicationListed'], 'stream-1', false), 'replaced key');
            $this->assertTrue((bool) call_user_func([$ns . '\\Live', 'isApplicationListed'], 'stream-1'), 'owner, replaced key');
            $this->assertTrue((bool) call_user_func([$ns . '\\Live', 'isApplicationListed'], '', false), 'cards without a key');
            $this->assertStringContainsString("\$GLOBALS['_isApplicationListed']", self::extract(self::source('plugin/Live/Live.php'), 'public static function deleteStatsCache('));
        }

        /** Public Live Links are in the list of every viewer and have no stream key. */
        public function testRebroadcastLookupSkipsCardsWithoutAKey()
        {
            $ns = self::NS . '\\Rebroadcast';
            eval('namespace ' . $ns . ';
                class Rebroadcaster { static function isKeyARebroadcast($key) { return ["cleankey" => "abc", "index" => "ps-2"]; } }
                function getStatsNotifications() { return ["applications" => PlayLists::$applications]; }
                class PlayLists {
                    static $applications = [];
                    ' . self::extract(self::source('plugin/PlayLists/PlayLists.php'), 'static function thereIsARebroadcastPlaying(') . '
                }');
            $playlists = $ns . '\\PlayLists';
            $playlists::$applications = [['liveLinks_id' => 6]];
            $this->assertFalse($playlists::thereIsARebroadcastPlaying('abc-RB-1-ps-2'));
            $playlists::$applications[] = ['key' => 'abc-RB-7-ps-2'];
            $this->assertTrue($playlists::thereIsARebroadcastPlaying('abc-RB-1-ps-2'));
        }

        public function testSaveAndPosterUseTheCurrentScheduleAndTransmissionSaveUsesTheFilter()
        {
            $source = self::source('plugin/Live/Objects/Live_schedule.php');
            $this->assertStringContainsString('notifySocketStats("socketLiveONCallback", $array, $this)', self::extract($source, 'public function save('));
            $this->assertStringContainsString('notifySocketStats("socketLiveOFFCallback", $array, $t)', self::extract($source, 'public function delete('));
            $this->assertStringContainsString('notifySocketStats("socketLiveOFFCallback", $array, $ls)', self::source('plugin/Live/uploadPoster.php'));
            $this->assertStringContainsString('Live::notifySocketStats(', self::extract(self::source('plugin/Live/Objects/LiveTransmition.php'), 'public function save('));
        }

        public function testGroupEditDefersTheNotificationUntilAfterTheLastWrite()
        {
            $save = self::source('plugin/Live/saveLive.php');
            $this->assertStringContainsString('$l->save(false)', $save);
            $this->assertGreaterThan(strpos($save, '$l->insertGroup('), strpos($save, 'Live::notifySocketStats('));
        }

        public function testDeletedScheduleUsesItsOwnGroupsWithoutChangingTheNextLookup()
        {
            $stub = self::NS . '\\Stub';
            $class = self::NS . '\\Live_schedule';
            $schedule = new $class([3], 9);
            $schedule->key = 'gone';
            $stats = ['applications' => [['key' => 'gone'], ['key' => 'public']]];
            $event = ['key' => 'gone-2_7', 'stats' => $stats];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveOFFCallback', $event, $schedule);
            $this->assertStringNotContainsString('gone', json_encode($stub::$all));
            $this->assertSame($this->fn('getSocketLivePublicId', 'gone-2_7'), $stub::$all[0]['msg']['socket_id']);
            $this->assertCount(0, $stub::$toUsers);
            $this->assertSame('public', $stub::$all[0]['msg']['stats']['applications'][1]['key']);
        }

        public function testViewerMenuTracksOnlyVisibleGroupRowsAndIndexedPostersUseTheirBaseKey()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['channel-2' => true, 'public' => false];
            $stub::$schedules = ['future' => [3]];
            $apps = [2 => ['key' => 'channel-2'], 5 => ['key' => 'public'], 6 => ['liveLinks_id' => 4], 8 => ['key' => 'future']];
            $rows = call_user_func([self::NS . '\\Live', 'getSocketLiveMenuRows'], $apps);
            $this->assertSame(array_keys($apps), array_keys($rows));
            $rows = array_values(array_filter($rows, fn($row) => isset($row['socket_id'])));
            $this->assertSame(['channel-2', 'future'], array_column($rows, 'key'));
            $this->assertSame($this->fn('getSocketLivePublicId', 'channel-2'), $rows[0]['socket_id']);
            $this->assertArrayNotHasKey('socket_id', $apps[2]);
            $this->assertStringContainsString('Live::cleanUpKey($streamName)', self::source('plugin/Live/view/onlineLabel.php'));
            // Only the page-load menu is annotated; restricted cards are updated on reload, not by a menu refresh.
            $this->assertStringContainsString("Live::getSocketLiveMenuRows(\$_menuRightStats['applications'])", self::source('plugin/Live/view/menuRight.php'));
            $this->assertStringNotContainsString('getSocketLiveMenuRows', self::source('plugin/Live/stats.json.php'));
        }

        public function testOnlySignedInMenuPollsMarkGroupCardsBeforePasswordRedaction()
        {
            $ns = self::NS . '\\MenuPoll';
            $source = self::source('plugin/Live/stats.json.php');
            $start = strpos($source, "unset(\$json['hidden_applications']);");
            $end = strpos($source, 'echo json_encode($json);', $start);
            $poll = eval('namespace ' . $ns . ';
                class User {
                    static $id;
                    static function isLogged() { return self::$id > 0; }
                    static function getId() { return self::$id; }
                    static function isAdmin() { return false; }
                }
                class AVideoPlugin { static function isEnabledByName($name) { return $name === "YPTSocket"; } }
                class Live extends \\' . self::NS . '\\Live { static function passwordIsGood($key) { return false; } }
                return static function ($json, $id) {
                    User::$id = $id;
                    ' . substr($source, $start, $end - $start) . '
                    return $json["applications"];
                };');
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['locked' => true, 'public' => false];
            $stats = ['applications' => [
                ['key' => 'locked', 'm3u8' => 'playlist', 'isPasswordProtected' => true],
                ['key' => 'public'],
                ['liveLinks_id' => 7],
            ]];
            $saved = $_GET;
            try {
                $_GET = ['Menu' => ''];
                $rows = $poll($stats, 9);
                $this->assertSame(['isPasswordProtected' => true, 'groupRestricted' => true], $rows[0]);
                $this->assertFalse($rows[1]['groupRestricted']);
                $this->assertSame(['liveLinks_id' => 7], $rows[2]);
                $this->assertSame([], array_column($poll($stats, 0), 'groupRestricted'));
                $_GET = [];
                $this->assertSame([], array_column($poll($stats, 9), 'groupRestricted'));
            } finally {
                $_GET = $saved;
            }
        }

        public function testPagesThatShowTheLiveMatchItByPublicId()
        {
            $label = self::source('plugin/Live/view/onlineLabel.php');
            $this->assertStringContainsString('getSocketLivePublicId($streamName)', $label);
            $this->assertStringContainsString("window.socketLivePublicKeys[' . json_encode(\$liveSocketPublicId) . '] = ' . json_encode(\$streamName", $label);
            $this->assertLessThan(strpos($label, 'plugin/Live/view/socket.js");'), strpos($label, 'window.socketLivePublicKeys['));
            $this->assertStringContainsString('getSocketLivePublicId($matches[2])', self::extract(self::source('plugin/Gallery/functions.php'), 'function createGalleryLiveSectionVideo('));
            foreach (['plugin/MobileYPT/index.php', 'plugin/MobileManager/index.php'] as $file) {
                $this->assertStringContainsString("json.socket_id == '<?php echo getSocketLivePublicId(@\$_REQUEST['key']); ?>'", self::source($file), $file);
            }
            $this->assertStringNotContainsString('users_has_users_groups', self::source('plugin/Live/Live.php'));
        }

        public function testLegacyTokenAgreesWithPage()
        {
            $public = $this->fn('getSocketLivePublicId', 'private');
            $token = $this->fn('getDecryptedInfo', json_encode(['token' => 'fixture', 'live_key' => ['key' => 'private']]));
            $this->assertSame($public, $token->live_key->socket_id);
            $this->assertSame('private', $token->live_key->key);
        }

        public function testLiveUsers57HeartbeatOnlyBroadcastsTheCounter()
        {
            $stub = self::NS . '\\Stub';
            $beat = (object) ['key' => 'private', 'live_servers_id' => 2, 'total' => 19,
                'users' => ['transmition_key' => 'private'], 'live_key' => ['key' => 'private']];
            $this->fn('broadcastForTest', $beat, 'socketLiveUsersBeat');
            $this->assertSame(['socket_id' => $this->fn('getSocketLivePublicId', 'private'), 'live_servers_id' => 2, 'total' => 19], $stub::$wire[0][0]);
            $this->assertSame('private', $beat->key);
            $this->assertSame('private', $beat->users['transmition_key']);
        }

        public function testPresenceURLDropsOnlyARestrictedLiveKey()
        {
            $ns = self::NS . '\\Stub';
            $ns::$restricted = ['private' => true, 'public' => false];
            // plugin/WebRTC/panel.php opens plugin/MobileYPT/index.php?key= and its selfURI reaches every socket client
            $this->assertSame('https://example.test/plugin/MobileYPT/index.php?live_index=2', $this->fn('removeSocketSelfURICredentials', 'https://example.test/plugin/MobileYPT/index.php?key=private&live_index=2'));
            $url = 'https://example.test/plugin/MobileYPT/index.php?key=public&live_index=2';
            $this->assertSame($url, $this->fn('removeSocketSelfURICredentials', $url));
            $this->assertSame('https://example.test/live/0/channel?a=1', $this->fn('removeSocketSelfURICredentials', 'https://example.test/live/0/channel?a=1'));
        }

        public function testPublicLiveBroadcastIsUnchanged()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['pubkey' => false];
            $stub::$schedules = ['opensched' => []];
            $stats = ['applications' => [['key' => 'pubkey'], ['key' => 'opensched'], ['key' => 'unknownkey']], 'countLiveStream' => 3];
            $array = ['key' => 'pubkey', 'cleanKey' => 'pubkey', 'live_servers_id' => 0, 'users_id' => 2, 'stats' => $stats];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveONCallback', $array);
            $sent = $stub::$all[0]['msg'];
            $this->assertSame('pubkey', $sent['key']);
            $this->assertSame('pubkey', $sent['cleanKey']);
            $this->assertSame(2, $sent['users_id']);
            $this->assertSame($stats, $sent['stats']);
            $this->assertCount(0, $stub::$toUsers);
        }

        public function testPasswordOnlyEventsKeepTheOriginalLiveFields()
        {
            $stub = self::NS . '\\Stub';
            $stub::$restricted = ['listed' => false];
            $event = ['key' => 'listed', 'cleanKey' => 'listed', 'live_servers_id' => 2, 'isPasswordProtected' => true,
                'stats' => ['applications' => [['key' => 'listed', 'isPasswordProtected' => true]], 'countLiveStream' => 1]];
            foreach (['socketLiveONCallback', 'socketLiveOFFCallback'] as $index => $callback) {
                call_user_func([self::NS . '\\Live', 'notifySocketStats'], $callback, $event);
                $this->assertSame($event + ['iskeyPlayListScheduled' => false], $stub::$all[$index]['msg']);
            }
        }

        public function testHiddenUserGroupsKeepTransmissionsPublic()
        {
            $stub = self::NS . '\\Stub';
            $stub::$hideUserGroups = true;
            $stub::$restricted = ['grouped' => true];
            call_user_func([self::NS . '\\Live', 'notifySocketStats'], 'socketLiveONCallback', ['key' => 'grouped', 'stats' => ['applications' => [['key' => 'grouped']]]]);
            $this->assertSame('grouped', $stub::$all[0]['msg']['key'], 'LiveTransmition::userCanSeeTransmition() ignores groups with hideUserGroups');
        }

        public function testStatsBroadcastIsNotBuiltWithTheSaverPrivileges()
        {
            foreach (['plugin/Live/Objects/Live_schedule.php' => 2, 'plugin/Live/uploadPoster.php' => 1] as $file => $count) {
                $source = self::source($file);
                $this->assertSame($count, substr_count($source, "\$array['stats'] = getStatsNotifications(true, false);"), $file);
                $this->assertSame(0, substr_count($source, "getStatsNotifications(true);"), $file);
            }
            $this->assertStringContainsString('getStatsNotifications(false, false)', self::extract(self::source('plugin/Live/Live.php'), 'public static function notifySocketStats('));
            $this->assertStringNotContainsString('getStatsNotifications()', self::source('plugin/Live/on_publish_socket_notification.php'));
        }

        public function testTokenAndLabelsCarryThePublicName()
        {
            $this->assertStringContainsString('addSocketLivePublicIdToLiveKey($msgObj->live_key)', self::source('plugin/YPTSocket/functions.php'));
            $this->assertStringContainsString('addSocketLivePublicClassToLabels(', self::extract(self::source('objects/functions.php'), 'function getLiveUsersLabelLive('));
        }
    }
}
