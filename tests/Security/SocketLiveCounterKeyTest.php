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
    }

    function dbGetTotalInLive() { return [['live_key' => 'private', 'live_servers_id' => 2, 'total' => '3']]; }
    function decryptString($value) { return $value; }
    function _json_decode($value) { return json_decode($value); }
    function verifyTokenSocket($token, $admin) { return $token === 'fixture'; }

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
            foreach (['getSocketLiveClassName', 'getSocketLivePublicId', 'getSocketLivePublicClassName', 'getSocketLivePublicClassNameFromKeyServersId', 'addSocketLivePublicClassToLabels', 'addSocketLivePublicIdToLiveKey'] as $name) {
                $code .= self::extract($socket, "function {$name}(") . "\n";
            }
            // class_exists() takes a global name; point it to the test double that carries the real signer
            $code = str_replace("'Live_restreams'", "'" . self::NS . "\\\\Live_restreams'", $code);
            $code .= self::extract($socket, 'function sendSocketMessageToAll(');
            $code = str_replace('function sendSocketMessageToAll(', 'function broadcastForTest(', $code);
            $restreams = self::source('plugin/Live/Objects/Live_restreams.php');
            $code .= "class Live_restreams {\n" . self::extract($restreams, 'public static function signRestreamTokenData(') . "\n}\n";

            $code .= self::extract(self::source('plugin/YPTSocket/functions.php'), 'function getDecryptedInfo(');
            // class_exists('Live') takes a global name; point it to the Live test double below
            $code .= str_replace("'Live'", "'" . self::NS . "\\\\Live'", self::extract(self::source('plugin/YPTSocket/functions.php'), 'function removeSocketSelfURICredentials('));
            foreach (['Message', 'MessageSQLite', 'MessageSQLiteV2'] as $server) {
                $code .= 'class ' . $server . ' { public $totalUsersOnLives; public $clientsWatchinLive = []; private function isLiveUsersEnabled() { return false; } '
                    . self::extract(self::source("plugin/YPTSocket/{$server}.php"), 'function getLivesTotal(') . '}';
            }
            $live = self::source('plugin/Live/Live.php');
            $code .= "class Live {\n"
                . self::extract($live, 'public static function cleanUpKey(') . "\n"
                . self::extract($live, 'public static function isAdaptiveTransmition(') . "\n"
                . self::extract($live, 'public static function isPlayListTransmition(') . "\n"
                . self::extract($live, 'public static function isSubTransmition(') . "\n"
                . self::extract($live, 'private static function getSocketLiveObject(') . "\n"
                . self::extract($live, 'public static function getSocketLiveMenuRows(') . "\n"
                . self::extract($live, 'private static function getKeyFreeSocketLiveMessage(') . "\n"
                . self::extract($live, 'public static function notifySocketStats(') . "\n"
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
            eval('namespace ' . self::NS . ";\n" . $code);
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
        }

        private function fn($name, ...$args)
        {
            return call_user_func(self::NS . '\\' . $name, ...$args);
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
            $this->assertSame('', $this->fn('getSocketLivePublicClassNameFromKeyServersId', 'abc'));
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
            $this->assertSame($this->fn('getSocketLivePublicClassName', 'abc123', 4), $this->fn('getSocketLivePublicClassNameFromKeyServersId', 'abc123_4'));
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

        public function testLegacyTokenAndBothSQLiteSnapshotsAgreeWithPage()
        {
            $public = $this->fn('getSocketLivePublicId', 'private');
            $token = $this->fn('getDecryptedInfo', json_encode(['token' => 'fixture', 'live_key' => ['key' => 'private']]));
            $this->assertSame($public, $token->live_key->socket_id);
            $this->assertSame('private', $token->live_key->key);
            foreach (['MessageSQLite', 'MessageSQLiteV2'] as $server) {
                $class = self::NS . '\\' . $server;
                $totals = (new $class())->getLivesTotal();
                $this->assertSame([$public => ['total_viewers' => 0, 'watching_now' => 3]], $totals['statsList']);
            }
        }

        public function testMemoryAndSqliteCountersUseTheSamePublicIndexAcrossCachedUpdates()
        {
            $stub = self::NS . '\\Stub';
            $stub::$applications = [['key' => 'channel', 'live_servers_id' => 2]];
            $class = self::NS . '\\Message';
            $server = new $class();
            $id = $this->fn('getSocketLivePublicId', 'channel');
            $server->clientsWatchinLive = ['channel' => [10, 11]];
            $this->assertSame([$id => ['total_viewers' => 0, 'watching_now' => 2]], $server->getLivesTotal()['statsList']);
            $server->clientsWatchinLive = [];
            $this->assertSame(0, $server->getLivesTotal()['statsList'][$id]['watching_now']);
            $GLOBALS['global']['saltV2'] = $GLOBALS['global']['salt'] = '';
            $this->assertSame([], $server->getLivesTotal()['statsList']);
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
        }

        public function testSocketServersEmitThePublicName()
        {
            $this->assertStringContainsString('getSocketLivePublicClassName($client[\'live_key\'][\'key\']', self::source('plugin/YPTSocket/Message.php'));
            $db = self::source('plugin/YPTSocket/db.php');
            $this->assertStringContainsString('getSocketLivePublicClassName($client[\'live_key\'], $client[\'live_servers_id\'])', $db);
            $this->assertStringNotContainsString('live_key_servers_id', self::extract($db, 'function dbGetUniqueUsers('));
            foreach (['plugin/YPTSocket/MessageSQLite.php', 'plugin/YPTSocket/MessageSQLiteV2.php'] as $file) {
                $source = self::source($file);
                $this->assertStringContainsString('getSocketLivePublicClassNameFromKeyServersId($key2)', $source, $file);
                $this->assertStringContainsString("['statsList'][\$publicId]", $source, $file);
                $this->assertStringContainsString("'live_key_servers_id' => getSocketLivePublicClassNameFromKeyServersId(", $source, $file);
            }
            $this->assertStringContainsString('addSocketLivePublicIdToLiveKey($msgObj->live_key)', self::source('plugin/YPTSocket/functions.php'));
            $this->assertStringContainsString('addSocketLivePublicClassToLabels(', self::extract(self::source('objects/functions.php'), 'function getLiveUsersLabelLive('));
        }
    }
}
