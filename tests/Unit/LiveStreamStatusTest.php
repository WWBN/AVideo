<?php

namespace Tests\Unit\LiveStreamStatusFixture;

use PHPUnit\Framework\TestCase;

/**
 * Status of simultaneous lives of one user (allowMultipleLivesPerUser, keys <key>-<live_index>).
 *
 * The Live Panel showed streams 1, 2 and 4 offline while nginx still published them: page views finished history rows
 * of streams whose HLS was not ready yet (getLiveApplicationArray, getInfo, getActiveLives), on_publish/clearCache
 * finished starting streams (finishAllFromStats), the restore ran once per request, prefix matching mixed <key>-1 and
 * <key>-10, and a late on_publish_done of an earlier connection ended the reconnected stream.
 * Runs the real Live / LiveTransmitionHistory methods against stubs.
 */
class Fixture
{
    /** live_servers_id => getPublishedKeysFromStats() result */
    public static $applications = [];
    /** listed only because of who is asking (the owner or an admin) */
    public static $viewerApplications = [];
    public static $docker = false;
    public static $events = [];
    public static $history = [];
    public static $bot = false;
    public static $rebroadcast = false;
    public static $published = [];
    public static $reads = [];
}

class AVideoPlugin
{
    public static $multi = false;
    public static function getObjectData($name)
    {
        return (object) ['server_type' => (object) ['value' => 0], 'useLiveServers' => self::$multi];
    }
    public static function getDataObject($name) { return self::getObjectData($name); }
    public static function loadPlugin($name) { return new StatsReader(); }
    public static function isEnabledByName($name) { return true; }
}

class Live_servers
{
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getStats_url() { return 'https://server' . $this->id . '.test/stat'; }
    public static function getAllActive()
    {
        return [['id' => 1, 'stats_url' => 'one'], ['id' => 2, 'stats_url' => 'two'], ['id' => 3, 'stats_url' => '']];
    }
}

function object_to_array($value) { return (array) $value; }
function getStatsNotifications($force_recreate = false, $listItIfIsAdminOrOwner = true)
{
    $applications = array_merge(Fixture::$applications, $listItIfIsAdminOrOwner ? Fixture::$viewerApplications : []);
    return ['applications' => $applications, 'countLiveStream' => count($applications)];
}
class LiveCacheHandler
{
    public static $cacheTypeNotificationSuffix = 'notifications';
    public function setCache($value) {}
    public function setSuffix($name) {}
    public function getCache($name, $age) { return null; }
}

function __($label) { return $label; }
function getToken($seconds) { return 'test'; }
function isDocker() { return Fixture::$docker; }
function getDockerStatsURL() { return 'http://live:8080/stat'; }
function maxLifetime() { return 60; }

function isBot($default = true) { return Fixture::$bot; }
function _mysql_commit() {}
class sqlDAL
{
    public static $locks = [];
    public static function readSql($sql, $formats, $values, $refresh)
    {
        self::$locks[] = [$sql, $values, $refresh];
        return true;
    }
    public static function fetchAssoc($result) { return ['acquired' => 1]; }
    public static function close($result) {}
    public static $updated;
    public static $query;
    public static function writeSql($sql, $formats, $values)
    {
        self::$query = [$sql, $formats, $values];
        return self::$updated;
    }
}

class LiveTransmitionHistoryUnderTest
{
    public static $reconnectionTimeoutInMinutes = 10;
    public $json;
    public static function getTableName() { return 'live_transmitions_history'; }
    public static function isLive($key, $server) { return $key; }
    public function getKey() { return 'abc-1'; }
    public function getLive_servers_id() { return 1; }
    public static function getApplicationObject($id) { return ['key' => 'abc-1', 'live_servers_id' => 1, 'isPrivate' => true]; }
    public static function getLatestFromKeyAndServer($key, $id) { return Fixture::$history[$key] ?? false; }
    public function setTitle($title) {}
    public function setDescription($description) {}
    public function setUsers_id($id) {}
    public function setLive_servers_id($id) {}
    public function setKey($key) { $this->stream = $key; }
    public $stream;
    public function saveIfStillMissing($previousId)
    {
        Fixture::$history[$this->stream] = ['id' => 42, 'finished' => null];
        return 42;
    }
}
class LiveTransmition
{
    public static function keyExists($key) { return ['users_id' => 5, 'description' => '']; }
    public static function getFromKey($key) { return ['isRebroadcast' => Fixture::$rebroadcast]; }
}

class LiveStreamStatusTest extends TestCase
{
    private static $loaded = false;

    protected function setUp(): void
    {
        parent::setUp();
        Fixture::$published = [];
        Fixture::$reads = [];
        AVideoPlugin::$multi = false;
        Fixture::$docker = false;
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        $live = '';
        foreach ([
            'getPublishedKeysFromStatsObject', 'getKeyPublicationState', 'canFinishHistoryRowFromStats',
            'shouldFinishHistoryRow', 'canRestoreHistoryRowFromStats', 'shouldRestoreFinishedRow',
            'isKeyStillPublishedAfterPublishDone', 'getKeyPublicationStateAfterPublishDone',
            'getPublishDoneIgnoreReason', 'isStatsKeyOfStream', 'isKeyLiveInStatsV2', 'unfinishAllFromStats',
            'cleanUpKey', 'isAdaptiveTransmition', 'isPlayListTransmition', 'isSubTransmition',
            'getLiveParametersFromKey', 'getLiveIndexFromKey', 'getLiveKeyFromRequest',
        ] as $method) {
            $live .= ' public static ' . self::methodSource('plugin/Live/Live.php', $method);
        }
        eval('namespace ' . __NAMESPACE__ . '; class Live { '
            . self::constantSource('PUBLISH_GRACE_SECONDS') . self::constantSource('STATS_UNAVAILABLE_NAME')
            . ' public static function getStatsServersIds() { return [0]; }'
            . ' public static function isRebroadcast($key) { return $key === "abc-1" && Fixture::$rebroadcast; }'
            . ' public static function getBroadcastTitleHTML($key, $lt) { return "Test"; }'
            . ' public static function notifyHistoryStatusFromStats($id, $on) { Fixture::$events[] = [$id, $on]; }'
            . ' public static function reconcileHistoryRow($row, $on) { Fixture::$events[] = [$row["id"], $on]; }'
            . ' public static function getStatsApplications($force) { return Fixture::$applications; }'
            . ' public static function getStatsServerIdForHistory($id) { return intval($id); }'
            . ' public static function getPublishedKeysFromStats($id = 0, $force = false) {'
            . '   Fixture::$reads[] = [$id, $force]; $value = Fixture::$published[$id] ?? null;'
            . '   return is_callable($value) ? $value($force) : $value; }'
            . $live . ' }');

        $reader = '';
        foreach (['getPublishedKeysFromStatsObject', 'getPublishedKeysFromStats', 'getStatsServersIds'] as $method) {
            $reader .= ' public static ' . self::methodSource('plugin/Live/Live.php', $method);
        }
        eval('namespace ' . __NAMESPACE__ . '; class StatsReader { '
            . self::constantSource('STATS_UNAVAILABLE_NAME')
            . ' public static $publishedKeysFromStats = []; '
            . ' public function getDataObject() { return (object) ["stats" => "https://site.test/stat", "useLiveServers" => false]; }'
            . ' public ' . self::methodSource('plugin/Live/Live.php', 'getStatsURL')
            . ' public ' . self::methodSource('plugin/Live/Live.php', 'getPluginMenu')
            . ' public static function getApplicationName($id = 0) { return $id == 2 ? "live2" : "live"; }'
            . ' public static function getStatsCacheVersion() { return ""; }'
            . ' public function createCacheStatsObject($id, $timeout) { Fixture::$reads[] = $id; return Fixture::$published[$id]; }'
            . ' public ' . self::methodSource('plugin/Live/Live.php', 'getStatsObject') . $reader . ' }');

        eval('namespace ' . __NAMESPACE__ . '; class HistoryWriter {
            public static $reconnectionTimeoutInMinutes = 10;
            public $key = "abc-2";
            public $live_servers_id = 0;
            public static function getLatestFromKeyAndServer($key, $server) { return Fixture::$history[$key] ?? false; }
            public function saveHistory($reuse = false) { return $reuse ? $reuse["id"] : 888; }
            public ' . self::methodSource('plugin/Live/Objects/LiveTransmitionHistory.php', 'saveIfStillMissing') . ' }');

        $history = '';
        foreach (['normalizePublisherClientId', 'getPublisherClientIdFromJson', 'isPublishDoneFromAnotherConnection',
            'getStatsAndAddApplication', 'getStatsAndRemoveApplication', 'getCleankeyName', 'isRebroadcast'] as $method) {
            $history .= ' public static ' . self::methodSource('plugin/Live/Objects/LiveTransmitionHistory.php', $method);
        }
        $history .= ' public static ' . self::methodSource('plugin/Live/Objects/LiveTransmitionHistory.php', 'changeStatusIfCurrent');
        $history .= ' public ' . self::methodSource('plugin/Live/Objects/LiveTransmitionHistory.php', 'setPublisherClientId');
        eval('namespace ' . __NAMESPACE__ . '; class LiveTransmitionHistory extends LiveTransmitionHistoryUnderTest { '
            . $history . ' }');
    }

    public function testHistoryNotificationMatchesTheRebroadcastFlagInLiveStats(): void
    {
        foreach ([false, true] as $configured) {
            Fixture::$rebroadcast = $configured;
            $this->assertSame(Live::isRebroadcast('abc-1'), LiveTransmitionHistory::isRebroadcast(42));
        }
    }

    private static function source($file)
    {
        // Windows checkouts may use CRLF line endings
        return str_replace("\r\n", "\n", file_get_contents(\APP_ROOT . '/' . $file));
    }

    private static function methodSource($file, $name)
    {
        if (!preg_match('/function ' . preg_quote($name, '/') . '\(.*?\n    }\n/s', self::source($file), $matches)) {
            throw new \RuntimeException("{$name} not found in {$file}");
        }
        return $matches[0];
    }

    private static function constantSource($name)
    {
        if (!preg_match('/const ' . preg_quote($name, '/') . ' = [^;]+;/', self::source('plugin/Live/Live.php'), $matches)) {
            throw new \RuntimeException("constant {$name} not found");
        }
        return $matches[0];
    }

    /** nginx-rtmp stat XML as getStatsObject() returns it (decoded from JSON) */
    private static function stats(array $applications, $readSecondsAgo = 0)
    {
        $list = [];
        foreach ($applications as $name => $streams) {
            $items = [];
            foreach ($streams as $streamName => $publishing) {
                $stream = ['name' => $streamName, 'time' => '1000'];
                if ($publishing) {
                    $stream['publishing'] = [];
                }
                $items[] = $stream;
            }
            $list[] = ['name' => $name, 'live' => ['stream' => count($items) === 1 ? $items[0] : $items]];
        }
        $xml = json_decode(json_encode(['server' => ['application' => count($list) === 1 ? $list[0] : $list]]));
        $xml->avideoStatsTime = time() - $readSecondsAgo;
        return $xml;
    }

    public function testPublishedKeysAreTheExactNamesOfPublishingStreamsInTheLiveApplication()
    {
        $published = Live::getPublishedKeysFromStatsObject(self::stats([
            'live' => ['abc-1' => true, 'abc-2' => true, 'abc-3' => false, 'abc-10' => true],
            'adaptive' => ['abc-4' => true],
        ], 3), 'live');

        $this->assertSame(['abc-1' => true, 'abc-2' => true, 'abc-10' => true], $published['keys']);
        $this->assertSame(3, $published['age']);
    }

    public function testASingleStreamIsAnObjectInTheDecodedStatistics()
    {
        $published = Live::getPublishedKeysFromStatsObject(self::stats(['live' => ['abc' => true]]), 'live');
        $this->assertSame(['abc' => true], $published['keys']);
    }

    public function testAnEmptyLiveApplicationMeansNothingIsPublished()
    {
        $xml = json_decode(json_encode(['server' => ['application' => ['name' => 'live', 'live' => ['nclients' => '0']]]]));
        $xml->avideoStatsTime = time();
        $this->assertSame(['keys' => [], 'age' => 0], Live::getPublishedKeysFromStatsObject($xml, 'live'));
    }

    public function testUnreadableStatisticsAreUnknownNotOffline()
    {
        $this->assertNull(Live::getPublishedKeysFromStatsObject(false));
        $this->assertNull(Live::getPublishedKeysFromStatsObject(new \stdClass()));
        // the placeholder createCacheStatsObject() returns when the live server could not be read
        $unavailable = json_decode(json_encode(['server' => ['application' => ['name' => Live::STATS_UNAVAILABLE_NAME, 'live' => ['nclients' => 0]]]]));
        $this->assertNull(Live::getPublishedKeysFromStatsObject($unavailable, 'live'));
    }

    public function testMissingOrMalformedApplicationIsNotAnEmptyServer()
    {
        foreach ([
            self::stats(['adaptive' => ['abc_hi' => true]]),
            (object) ['server' => (object) ['application' => (object) ['name' => 'live', 'live' => (object) ['nclients' => '2']]]],
            (object) ['server' => (object) ['application' => (object) ['name' => 'live']]],
            (object) ['server' => (object) ['application' => (object) ['name' => 'live', 'live' => (object) ['stream' => 'broken']]]],
        ] as $xml) {
            $this->assertNull(Live::getPublishedKeysFromStatsObject($xml));
        }
        $xml = self::stats(['live' => ['abc-1' => true]]);
        $xml->server = [$xml->server, self::stats(['live' => ['abc-2' => true]])->server];
        $this->assertSame(['abc-1', 'abc-2'], array_keys(Live::getPublishedKeysFromStatsObject($xml)['keys']));
    }

    public function testForcedReadsReplaceBothCachesForEachServer()
    {
        AVideoPlugin::$multi = true;
        StatsReader::$publishedKeysFromStats = [];
        Fixture::$published = [1 => self::stats(['live' => ['first' => true]]), 2 => self::stats(['live2' => ['second' => true]])];
        try {
            $this->assertSame(['first'], array_keys(StatsReader::getPublishedKeysFromStats(1, true)['keys']));
            Fixture::$published[1] = self::stats(['live' => ['new' => true]]);
            (new StatsReader())->getStatsObject(1, true);
            $this->assertSame(['new'], array_keys(StatsReader::getPublishedKeysFromStats(1)['keys']));
            $this->assertSame(['second'], array_keys(StatsReader::getPublishedKeysFromStats(2, true)['keys']));
            $this->assertSame([1, 1, 2], Fixture::$reads);
            $this->assertSame([1, 2], StatsReader::getStatsServersIds());
            $this->assertNull(StatsReader::getPublishedKeysFromStats(0));
            $this->assertNull(StatsReader::getPublishedKeysFromStats(3));
        } finally {
            unset($GLOBALS['getStatsObject'], $GLOBALS['_getStatsObject_force_recreate_executed']);
        }
    }

    public function testOnlyDatabaseAgesCanAuthorizeAChange()
    {
        Fixture::$published[0] = ['keys' => ['abc-2' => true], 'age' => 0];
        $row = ['id' => 1, 'key' => 'abc-1', 'modified' => '2000-01-01 00:00:00'];
        $this->assertFalse(Live::canFinishHistoryRowFromStats($row));
        $row['key'] = 'abc-2';
        $row['finished'] = '2000-01-01 00:00:00';
        $this->assertFalse(Live::canRestoreHistoryRowFromStats($row));
        $row['seconds_since_finished'] = 86400;
        $this->assertFalse(Live::canRestoreHistoryRowFromStats($row));
    }

    public function testStatisticsKeysMatchOnlyTheirOwnStream()
    {
        $this->assertTrue(Live::isStatsKeyOfStream('abc-1', 'abc-1', false));
        $this->assertTrue(Live::isStatsKeyOfStream('abc-1_hi', 'abc-1', false), 'adaptive variant of the stream');
        $this->assertFalse(Live::isStatsKeyOfStream('abc-10', 'abc-1', false), 'stream 10 is not stream 1');
        $this->assertFalse(Live::isStatsKeyOfStream('abc-1', 'abc', false), 'a stream is not the stream without index');
        $this->assertTrue(Live::isStatsKeyOfStream('abc-1', 'abc', true), 'any stream of the key');
        $this->assertFalse(Live::isStatsKeyOfStream('xabc-1', 'abc', true));
        $this->assertFalse(Live::isStatsKeyOfStream('abcd', 'abc', true));
        $this->assertFalse(Live::isStatsKeyOfStream('', 'abc', true));
    }

    public function testAStreamIsFinishedOnlyWhenStatisticsReadAfterTheGraceDoNotListIt()
    {
        $grace = Live::PUBLISH_GRACE_SECONDS;
        $this->assertTrue(Live::shouldFinishHistoryRow(false, $grace + 10, 5));
        $this->assertFalse(Live::shouldFinishHistoryRow(true, 3600, 0), 'published');
        $this->assertFalse(Live::shouldFinishHistoryRow(null, 3600, 0), 'unknown');
        $this->assertFalse(Live::shouldFinishHistoryRow(false, $grace - 1, 0), 'still starting');
        // statistics cached before the publish (or right after it) do not list the stream yet
        $this->assertFalse(Live::shouldFinishHistoryRow(false, $grace + 10, 20));
        $this->assertFalse(Live::shouldFinishHistoryRow(false, $grace + 10, null), 'age unknown');
    }

    public function testCanFinishHistoryRowReadsTheStatisticsOfTheRowServer()
    {
        Fixture::$published[0] = ['keys' => ['abc-1' => true, 'abc-3' => true], 'age' => 0];
        Fixture::$published[2] = ['keys' => ['abc-2' => true], 'age' => 0];
        $old = ['id' => 5, 'key' => 'abc-2', 'live_servers_id' => 0, 'finished' => null, 'seconds_since_modified' => 600];

        $this->assertTrue(Live::canFinishHistoryRowFromStats($old), 'server 0 does not publish abc-2');
        $this->assertFalse(Live::canFinishHistoryRowFromStats(['live_servers_id' => 2] + $old), 'server 2 does');
        $this->assertFalse(Live::canFinishHistoryRowFromStats(['key' => 'abc-1'] + $old));
        $this->assertFalse(Live::canFinishHistoryRowFromStats(['seconds_since_modified' => 10] + $old), 'starting');
        $this->assertFalse(Live::canFinishHistoryRowFromStats(['finished' => '2026-01-01 00:00:00'] + $old));
        $this->assertFalse(Live::canFinishHistoryRowFromStats(['live_servers_id' => 7] + $old), 'server 7 unreadable');
    }

    public function testAnEndedStreamIsNotFinishedWhileItsServerStatisticsAreUnavailable()
    {
        Fixture::$published[0] = null;
        $row = ['id' => 5, 'key' => 'abc-2', 'live_servers_id' => 0, 'seconds_since_modified' => 7200];
        $this->assertFalse(Live::canFinishHistoryRowFromStats($row));
        $this->assertNull(Live::getKeyPublicationState('abc-2', 0));
    }

    public function testOnlyStatisticsReadAfterTheEndCanRestoreAFinishedStream()
    {
        $this->assertTrue(Live::shouldRestoreFinishedRow(30, 2));
        $this->assertFalse(Live::shouldRestoreFinishedRow(30, 40), 'cached before the end, they still list it');
        $this->assertFalse(Live::shouldRestoreFinishedRow(null, 0));

        Fixture::$published[0] = ['keys' => ['abc-2' => true], 'age' => 1];
        $row = ['key' => 'abc-2', 'live_servers_id' => 0, 'finished' => '2026-01-01 00:00:00', 'seconds_since_finished' => 30];
        $this->assertTrue(Live::canRestoreHistoryRowFromStats($row));
        $this->assertFalse(Live::canRestoreHistoryRowFromStats(['key' => 'abc-1'] + $row));
        $this->assertFalse(Live::canRestoreHistoryRowFromStats(['finished' => null] + $row), 'not finished');
    }

    public function testPublicationStateKeepsTheIndexOfEveryStream()
    {
        Fixture::$published[0] = ['keys' => ['abc-1' => true, 'abc-3' => true, 'abc-4' => true], 'age' => 0];
        $this->assertTrue(Live::getKeyPublicationState('abc-1'));
        $this->assertFalse(Live::getKeyPublicationState('abc-2'));
        $this->assertFalse(Live::getKeyPublicationState('abc'));
        $this->assertTrue(Live::getKeyPublicationState('abc-4'));
    }

    public function testPublishDoneOfAStreamTheServerStillPublishesUsesFreshStatistics()
    {
        Fixture::$published[0] = function ($force) {
            return $force ? ['keys' => ['abc-2' => true], 'age' => 0] : ['keys' => [], 'age' => 50];
        };
        $this->assertTrue(Live::isKeyStillPublishedAfterPublishDone('abc-2', 0));
        $this->assertSame([[0, true]], Fixture::$reads, 'never the cached statistics');

        Fixture::$published[0] = ['keys' => ['abc-2' => true], 'age' => 6];
        $this->assertTrue(Live::isKeyStillPublishedAfterPublishDone('abc-2', 0), 'a forced read can take more than five seconds');
        Fixture::$published[0] = ['keys' => ['abc-1' => true], 'age' => 0];
        $this->assertFalse(Live::isKeyStillPublishedAfterPublishDone('abc-2', 0));

        Fixture::$published[0] = null;
        $this->assertFalse(Live::isKeyStillPublishedAfterPublishDone('abc-2', 0), 'unknown never keeps it live');
    }

    public function testPublishDoneFromAnEarlierConnectionIsRecognized()
    {
        $history = new LiveTransmitionHistory();
        $history->json = json_encode(['other' => 'kept']);
        $this->assertTrue($history->setPublisherClientId('1529'));
        $this->assertSame(['other' => 'kept', 'publisher_clientid' => '1529'], json_decode($history->json, true));
        $this->assertFalse($history->setPublisherClientId(''), 'no clientid: the row is unchanged');

        $this->assertTrue(LiveTransmitionHistory::isPublishDoneFromAnotherConnection($history->json, '1490'));
        $this->assertFalse(LiveTransmitionHistory::isPublishDoneFromAnotherConnection($history->json, '1529'));
        // unknown on either side (rows saved before this column value existed, servers without clientid)
        $this->assertFalse(LiveTransmitionHistory::isPublishDoneFromAnotherConnection($history->json, ''));
        $this->assertFalse(LiveTransmitionHistory::isPublishDoneFromAnotherConnection(null, '1490'));
        $this->assertFalse(LiveTransmitionHistory::isPublishDoneFromAnotherConnection('not json', '1490'));
        $this->assertSame('12ab', LiveTransmitionHistory::normalizePublisherClientId("12<ab>"));
        $this->assertSame('', LiveTransmitionHistory::normalizePublisherClientId(['1']));
    }

    public function testPublishDoneOfAnotherClientIdEndsTheStreamTheServerNoLongerPublishes()
    {
        // on_publish also runs for a duplicate connection nginx refuses ("already publishing") and stores its clientid:
        // the end of the connection that really published must still finish the row and run the end hooks
        Fixture::$published[0] = ['keys' => ['abc-1' => true], 'age' => 0];
        $this->assertSame('', Live::getPublishDoneIgnoreReason('abc-2', 0, true));
        $this->assertSame([[0, true]], Fixture::$reads, 'decided from statistics read for the callback');

        // the key is still published: a newer connection, whatever the clientid
        Fixture::$published[0] = ['keys' => ['abc-2' => true], 'age' => 0];
        $this->assertNotSame('', Live::getPublishDoneIgnoreReason('abc-2', 0, false));
        $this->assertNotSame('', Live::getPublishDoneIgnoreReason('abc-2', 0, true));

        // unreadable statistics: only the stored publisher can tell an earlier connection apart
        foreach ([null, ['keys' => [], 'age' => null]] as $unknown) {
            Fixture::$published[0] = $unknown;
            $this->assertNotSame('', Live::getPublishDoneIgnoreReason('abc-2', 0, true));
            $this->assertSame('', Live::getPublishDoneIgnoreReason('abc-2', 0, false));
        }
    }

    public function testRepeatedReconciliationCreatesOnlyMissingRowsAndSeesLaterSnapshots()
    {
        Fixture::$history = ['abc-1' => ['id' => 1, 'finished' => null]];
        Fixture::$events = [];
        Fixture::$published[0] = ['keys' => ['abc-1' => true, 'abc-2' => true], 'age' => 1];
        Live::unfinishAllFromStats();
        Live::unfinishAllFromStats();
        $this->assertSame([[42, true]], Fixture::$events);
        Fixture::$history['abc-2'] = ['id' => 42, 'finished' => '2026-01-01', 'seconds_since_finished' => 1];
        Live::unfinishAllFromStats();
        $this->assertCount(1, Fixture::$events);
        Fixture::$published[0]['age'] = 0;
        Live::unfinishAllFromStats(true);
        $this->assertSame([[42, true], [42, true]], Fixture::$events);
    }

    public function testSocketApplicationsKeepTheSameKeyOnAnotherServerAndExcludePrivateCards()
    {
        Fixture::$applications = [(object) ['key' => 'abc-1', 'live_servers_id' => 2]];
        $stats = LiveTransmitionHistory::getStatsAndRemoveApplication(7);
        $this->assertCount(1, $stats['applications']);
        $stats = LiveTransmitionHistory::getStatsAndAddApplication(7);
        $this->assertCount(1, $stats['hidden_applications']);
        $this->assertSame(1, $stats['countLiveStream']);
    }

    public function testHistoryBroadcastsOmitLivesOnlyTheCurrentViewerMaySee()
    {
        // The reconciliation can send them inside the page request of an owner or admin (Windows servers).
        Fixture::$applications = [['key' => 'listed-1', 'live_servers_id' => 1]];
        Fixture::$viewerApplications = [['key' => 'unlisted-1', 'live_servers_id' => 1]];
        try {
            foreach (['getStatsAndAddApplication', 'getStatsAndRemoveApplication'] as $method) {
                $stats = LiveTransmitionHistory::$method(7);
                $this->assertSame(['listed-1'], array_column($stats['applications'], 'key'), $method);
                $this->assertSame(1, $stats['countLiveStream'], $method);
            }
        } finally {
            Fixture::$viewerApplications = [];
        }
    }

    public function testStatsLookupKeepsPlaylistAndSchedulerKeysAndExplicitServerIndex()
    {
        Fixture::$applications = [['key' => 'abc-10'], ['key' => 'abc_12'], ['key' => 'abc-inputBroadcast-10']];
        $this->assertTrue(Live::isKeyLiveInStatsV2('abc', 0, '', true));
        $this->assertFalse(Live::isKeyLiveInStatsV2('abc-1', 0, '', true));
        $this->assertTrue(Live::isKeyLiveInStatsV2('abc-inputBroadcast-10', 0, '', true));
        $this->assertFalse(Live::isKeyLiveInStatsV2('abc', 0, 'outputBroadcast-10', true));
        $this->assertFalse(Live::isKeyLiveInStatsV2('abc_1', 0, '', true));
        $this->assertTrue(Live::isKeyLiveInStatsV2('abc_12', 0, '', true));
        $this->assertSame('abc-2', Live::isKeyLiveInStatsV2('abc', 2, 2, true));
    }

    public function testWriterRechecksUnderTheStreamLockAndReusesOnlyRecentRows()
    {
        sqlDAL::$locks = [];
        $writer = new HistoryWriter();
        Fixture::$history = [];
        $this->assertSame(888, $writer->saveIfStillMissing(0));
        Fixture::$history['abc-2'] = ['id' => 7, 'finished' => null];
        $this->assertFalse($writer->saveIfStillMissing(0));
        $this->assertSame(7, $writer->saveIfStillMissing(null));
        Fixture::$history['abc-2'] = ['id' => 7, 'finished' => '2026-01-01', 'seconds_since_finished' => 599];
        $this->assertSame(7, $writer->saveIfStillMissing(null));
        Fixture::$history['abc-2']['seconds_since_finished'] = 601;
        $this->assertSame(888, $writer->saveIfStillMissing(null));
        $this->assertCount(10, sqlDAL::$locks);
        foreach (array_chunk(sqlDAL::$locks, 2) as [$start, $end]) {
            $this->assertStringContainsString('GET_LOCK', $start[0]);
            $this->assertStringContainsString('RELEASE_LOCK', $end[0]);
            $this->assertSame($start[1], $end[1]);
            $this->assertTrue($start[2] && $end[2]);
        }
    }

    public function testOnlyTheWriterThatChangedTheRowCanNotify()
    {
        $row = ['id' => 22, 'modified' => '2026-01-01 00:00:00', 'finished' => null, 'json' => '{"publisher_clientid":"17"}'];
        foreach ([true, false, 23, 22] as $result) {
            sqlDAL::$updated = $result;
            $this->assertSame($result === 22, LiveTransmitionHistory::changeStatusIfCurrent($row, false));
        }
        $this->assertSame([22, null, $row['json'], $row['modified']], sqlDAL::$query[2]);
        $this->assertFalse(LiveTransmitionHistory::changeStatusIfCurrent($row, true));
        $row['finished'] = '2026-01-01 00:05:00';
        $this->assertFalse(LiveTransmitionHistory::changeStatusIfCurrent($row, false));
        $this->assertTrue(LiveTransmitionHistory::changeStatusIfCurrent($row, true));
        Fixture::$bot = true;
        $this->assertFalse(LiveTransmitionHistory::changeStatusIfCurrent($row, true));
        Fixture::$bot = false;
    }

    public function testPageViewsAndListingsNeverFinishAStreamBecauseItIsNotReadyYet()
    {
        $array = self::methodSource('plugin/Live/Live.php', 'getLiveApplicationArray');
        $this->assertStringContainsString('canFinishHistoryRowFromStats($value)', $array);
        // "ready" may come from a cache or the bot shortcut: it never refreshes a stream the live server does not publish
        $this->assertStringContainsString("getKeyPublicationState(\$value['key'], \$value['live_servers_id']) !== false", $array);
        $this->assertStringNotContainsString('minures', $array);

        $info = self::methodSource('plugin/Live/Live.php', 'getInfo');
        $this->assertStringContainsString('canFinishHistoryRowFromStats($lth)', $info);
        $this->assertStringContainsString('canRestoreHistoryRowFromStats($lth)', $info);

        $history = self::source('plugin/Live/Objects/LiveTransmitionHistory.php');
        $this->assertStringNotContainsString('isValidM3U8Link', self::methodSource('plugin/Live/Objects/LiveTransmitionHistory.php', 'getActiveLives'));
        $this->assertSame(2, substr_count($history, 'Live::canFinishHistoryRowFromStats($row)'));
    }

    public function testReconciliationUsesRawPublicationStateOfEveryServer()
    {
        $finish = self::methodSource('plugin/Live/Live.php', 'finishAllFromStats');
        $this->assertStringNotContainsString('getStatsApplications', $finish, 'listings hide private lives and stop at $_REQUEST[name]');
        $this->assertStringContainsString('canFinishHistoryRowFromStats($live)', $finish);
        $this->assertStringContainsString('reconcileHistoryRow($live, false)', $finish);

        $unfinish = self::methodSource('plugin/Live/Live.php', 'unfinishAllFromStats');
        $this->assertStringContainsString('getLatestFromKeyAndServer', $unfinish);
        $this->assertStringContainsString('shouldRestoreFinishedRow', $unfinish);

        $create = self::methodSource('plugin/Live/Live.php', 'createCacheStatsObject');
        $this->assertStringContainsString('self::STATS_UNAVAILABLE_NAME', $create);
        $this->assertStringContainsString('avideoStatsTime', $create);
    }

    public function testStatsButtonAndReaderUseTheSameServer()
    {
        $saved = $GLOBALS['global'] ?? null;
        try {
            $GLOBALS['global']['webSiteRootURL'] = 'https://site.test/';
            $reader = new StatsReader();
            foreach ([false, true] as $docker) {
                Fixture::$docker = $docker;
                $url = $docker ? getDockerStatsURL() : 'https://site.test/stat';
                self::assertSame($url, $reader->getStatsURL());
                self::assertStringContainsString('statsURL=' . urlencode($url), $reader->getPluginMenu());
                self::assertSame('https://server2.test/stat', $reader->getStatsURL(2));
            }
        } finally {
            $GLOBALS['global'] = $saved;
            Fixture::$docker = false;
        }
    }

    public function testCachesOfOneStreamAreNotSharedWithTheOtherStreamsOfTheUser()
    {
        $ready = self::methodSource('plugin/Live/Live.php', 'isLiveAndIsReadyFromKey');
        $this->assertLessThan(strpos($ready, '$name ='), strpos($ready, 'getLiveKeyFromRequest($key, $live_index)'));

        $isLive = self::methodSource('plugin/Live/Live.php', 'isLive');
        $this->assertStringContainsString('{$live_index}', $isLive);
    }

    public function testRtmpCallbacksMatchOnlyTheirOwnStreamAndIgnoreEarlierConnections()
    {
        $publish = self::source('plugin/Live/on_publish.php');
        $this->assertStringContainsString("getLatestFromKeyAndServer(\$_POST['name']", $publish);
        $this->assertStringContainsString("\$publishedKey = \$_POST['name'];", $publish, 'pre-authorization must preserve the published name even for non-customizable indexes');
        $this->assertSame(2, substr_count($publish, "setPublisherClientId(\$_POST['clientid'] ?? null)"));

        $done = self::source('plugin/Live/on_publish_done.php');
        $finish = strpos($done, 'changeStatusIfCurrent(');
        $this->assertNotFalse($finish);
        $this->assertLessThan($finish, strpos($done, "getLatestFromKeyAndServer(\$name"));
        $this->assertLessThan($finish, strpos($done, 'isPublishDoneFromAnotherConnection('));
        $this->assertLessThan($finish, strpos($done, 'getPublishDoneIgnoreReason('));
        $this->assertStringNotContainsString('$whatIFound', $done);

        $this->assertStringNotContainsString('$row[', self::source('plugin/Live/on_publish_socket_notification.php'));
        // the stats listings must change for new page loads at once, not on the next Cache cron run
        $this->assertStringContainsString('Live::getStatsCacheVersion(true);', $publish);
        $this->assertStringContainsString('Live::getStatsCacheVersion(true);', $done);
    }

    public function testTheStatusNotificationWorkerIsCommandLineOnly()
    {
        $worker = self::source('plugin/Live/notifyHistoryStatus.php');
        $this->assertLessThan(strpos($worker, 'sendHistoryStatusSocketNotification'), strpos($worker, "die('Command Line only')"));
        $notify = self::methodSource('plugin/Live/Live.php', 'notifyHistoryStatusFromStats');
        $this->assertSame(4, substr_count($notify, 'escapeshellarg('));
    }
}
