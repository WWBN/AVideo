<?php

namespace Tests\Unit\VideoManagerPinnedActionsFixture;

use PHPUnit\Framework\TestCase;

/**
 * Videos manager pinned actions (objects/VideoManagerPinnedActions.php). Runs the real class against an in-memory
 * users_blob table, so the stored format, the operations, the per-account lock and the isolation from the other
 * users_blob types are all checked on the production code.
 */
class Fixture
{
    /** users_blob rows: ['id', 'blob', 'users_id', 'type'] */
    public static $rows = [];
    public static $nextId = 1;
    public static $events = [];
    public static $lockResult = 1;
    public static $failRead = false;
    public static $failWrite = false;
    public static $logs = [];

    public static function reset()
    {
        self::$rows = [];
        self::$nextId = 1;
        self::$events = [];
        self::$lockResult = 1;
        self::$failRead = false;
        self::$failWrite = false;
        self::$logs = [];
    }

    public static function addRow($users_id, $type, $blob)
    {
        self::$rows[] = ['id' => self::$nextId++, 'blob' => $blob, 'users_id' => $users_id, 'type' => $type];
    }

    public static function rowsOf($users_id, $type)
    {
        return array_values(array_filter(self::$rows, function ($row) use ($users_id, $type) {
            return $row['users_id'] === $users_id && $row['type'] === $type;
        }));
    }
}

class AVideoLog
{
    public static $ERROR = 'error';
}

function _error_log($message, $level = '')
{
    Fixture::$logs[] = $message;
}

function __($text, $allowHTML = false)
{
    return $text;
}

class sqlDAL
{
    public static function readSql($sql, $types = '', $values = [], $refreshCache = false)
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            Fixture::$events[] = ['lock', $values[0], $refreshCache];
            return new \ArrayIterator([['locked' => Fixture::$lockResult]]);
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            Fixture::$events[] = ['release', $values[0], $refreshCache];
            return new \ArrayIterator([['released' => 1]]);
        }
        Fixture::$events[] = ['read', $sql, $values, $refreshCache];
        if (Fixture::$failRead) {
            return false;
        }
        TestCase::assertSame('SELECT id, `blob` FROM users_blob WHERE users_id = ? AND `type` = ? ORDER BY id DESC', $sql);
        $rows = array_reverse(Fixture::rowsOf($values[0], $values[1]));
        return new \ArrayIterator(array_map(function ($row) {
            return ['id' => $row['id'], 'blob' => $row['blob']];
        }, $rows));
    }

    public static function fetchAssoc($res)
    {
        if (!$res->valid()) {
            return false;
        }
        $row = $res->current();
        $res->next();
        return $row;
    }

    public static function close($res) {}

    public static function writeSql($sql, $types = '', $values = [])
    {
        Fixture::$events[] = ['write', $sql, $values];
        if (Fixture::$failWrite) {
            return false;
        }
        if (strpos($sql, 'INSERT INTO users_blob') === 0) {
            TestCase::assertSame('sis', $types);
            Fixture::addRow($values[1], $values[2], $values[0]);
        } elseif (strpos($sql, 'UPDATE users_blob') === 0) {
            foreach (Fixture::$rows as $i => $row) {
                if ($row['id'] === $values[1]) {
                    Fixture::$rows[$i]['blob'] = $values[0];
                }
            }
        } elseif (strpos($sql, 'DELETE FROM users_blob') === 0) {
            TestCase::assertSame('DELETE FROM users_blob WHERE users_id = ? AND `type` = ? AND id <> ?', $sql);
            Fixture::$rows = array_values(array_filter(Fixture::$rows, function ($row) use ($values) {
                return !($row['users_id'] === $values[0] && $row['type'] === $values[1] && $row['id'] !== $values[2]);
            }));
        } else {
            TestCase::fail('Unexpected write: ' . $sql);
        }
        return true;
    }
}

$source = file_get_contents(dirname(__DIR__, 2) . '/objects/VideoManagerPinnedActions.php');
eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);

class VideoManagerPinnedActionsTest extends TestCase
{
    const TYPE = 'videosManagerPinnedActions';

    protected function setUp(): void
    {
        Fixture::reset();
        $GLOBALS['mysqlDatabase'] = 'avideo_test';
    }

    private function stored($users_id)
    {
        $rows = Fixture::rowsOf($users_id, self::TYPE);
        $this->assertCount(1, $rows, 'exactly one row of this type per account');
        return json_decode($rows[0]['blob'], true);
    }

    private function writes()
    {
        return array_values(array_filter(Fixture::$events, function ($event) {
            return $event[0] === 'write';
        }));
    }

    public function testKeysAreStableIdentifiersNotLabels(): void
    {
        foreach (['core.thumbnail', 'core.titleDescription', 'core.download', 'SubtitleSwitcher.upload', 'SubtitleSwitcher.create', 'CustomizeUser.sourceFiles', 'My_Plugin.action-1.v2'] as $key) {
            $this->assertTrue(VideoManagerPinnedActions::isValidKey($key), $key);
        }
        foreach (['', 'thumbnail', '.thumbnail', 'core.', '1core.x', 'core thumbnail.x', 'core.<b>', 'Custom Thumbnail', 'core."x"', "core.x\n", str_repeat('a', 40) . '.' . str_repeat('b', 41), null, 12, ['core.thumbnail'], true] as $key) {
            $this->assertFalse(VideoManagerPinnedActions::isValidKey($key), var_export($key, true));
        }
        $this->assertSame('videosManagerPinnedActions', VideoManagerPinnedActions::BLOB_TYPE);
        $this->assertLessThanOrEqual(45, strlen(VideoManagerPinnedActions::BLOB_TYPE), 'users_blob.type is VARCHAR(45)');
    }

    public function testNormalizeKeepsOrderAndDropsInvalidRepeatedAndExtraKeys(): void
    {
        $this->assertSame(['core.download', 'core.thumbnail', 'A.b'], VideoManagerPinnedActions::normalize(['core.download', 'bad', 'core.thumbnail', 'core.download', 'A.b', 'C.d']));
        $this->assertSame([], VideoManagerPinnedActions::normalize('core.thumbnail'));
        $this->assertSame([], VideoManagerPinnedActions::normalize(null));
        $this->assertSame([], VideoManagerPinnedActions::decode('not json'));
        $this->assertSame([], VideoManagerPinnedActions::decode('{"v":1}'));
        $this->assertSame([], VideoManagerPinnedActions::decode('{"actions":"core.thumbnail"}'));
        $this->assertSame(['core.thumbnail'], VideoManagerPinnedActions::decode('{"v":1,"actions":["core.thumbnail",{"x":1},"<img>"]}'));
        $this->assertSame('{"v":1,"actions":["core.thumbnail"]}', VideoManagerPinnedActions::encode(['core.thumbnail', 'core.thumbnail']));
    }

    public function testMissingOrUnreadablePreferenceUsesTheDefault(): void
    {
        $this->assertSame([], VideoManagerPinnedActions::get(7));
        $this->assertSame([], VideoManagerPinnedActions::get(0));
        Fixture::addRow(7, self::TYPE, 'garbage');
        $this->assertSame([], VideoManagerPinnedActions::get(7));
        Fixture::$failRead = true;
        $this->assertSame([], VideoManagerPinnedActions::get(7), 'a read failure never blocks the list');
        $this->assertNotEmpty(Fixture::$logs);
        $this->assertSame([], $this->writes(), 'reading never writes');
    }

    public function testFirstPinInsertsOneRowOfTheFixedTypeUnderTheAccountLock(): void
    {
        $result = VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail');
        $this->assertFalse($result['error']);
        $this->assertSame(['core.thumbnail'], $result['actions']);
        $this->assertSame(['v' => 1, 'actions' => ['core.thumbnail']], $this->stored(7));

        $kinds = array_column(Fixture::$events, 0);
        $this->assertSame(['lock', 'read', 'write', 'release'], $kinds);
        $this->assertTrue(Fixture::$events[0][2], 'the lock bypasses the per-request read cache');
        $this->assertTrue(Fixture::$events[1][3], 'the read inside the lock sees committed changes');
        $this->assertSame([7, self::TYPE], Fixture::$events[1][2]);
        $this->assertSame(Fixture::$events[0][1], Fixture::$events[3][1]);
        $this->assertLessThanOrEqual(64, strlen(Fixture::$events[0][1]), 'MySQL lock names are limited to 64 characters');
    }

    public function testPinUnpinAndRestoreApplyToTheStoredList(): void
    {
        VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail');
        VideoManagerPinnedActions::update(7, 'pin', 'SubtitleSwitcher.upload');
        $again = VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail');
        $this->assertSame(['core.thumbnail', 'SubtitleSwitcher.upload'], $again['actions'], 'pinning twice changes nothing');
        $this->assertSame(['core.thumbnail', 'SubtitleSwitcher.upload'], VideoManagerPinnedActions::get(7));

        $unpin = VideoManagerPinnedActions::update(7, 'unpin', 'core.thumbnail');
        $this->assertSame(['SubtitleSwitcher.upload'], $unpin['actions']);
        $this->assertSame(['SubtitleSwitcher.upload'], VideoManagerPinnedActions::update(7, 'unpin', 'core.download')['actions'], 'unpinning an action that is not pinned changes nothing');

        $restore = VideoManagerPinnedActions::update(7, 'restore');
        $this->assertFalse($restore['error']);
        $this->assertSame([], $restore['actions']);
        $this->assertSame(['v' => 1, 'actions' => []], $this->stored(7));
    }

    public function testFourthPinIsRefusedWithoutReplacingAnything(): void
    {
        foreach (['core.thumbnail', 'core.download', 'core.titleDescription'] as $key) {
            $this->assertFalse(VideoManagerPinnedActions::update(7, 'pin', $key)['error']);
        }
        $writes = count($this->writes());
        $result = VideoManagerPinnedActions::update(7, 'pin', 'SubtitleSwitcher.create');
        $this->assertTrue($result['error']);
        $this->assertTrue($result['limitReached']);
        $this->assertSame(['core.thumbnail', 'core.download', 'core.titleDescription'], $result['actions']);
        $this->assertStringContainsString('Restore default', $result['msg']);
        $this->assertSame($writes, count($this->writes()), 'nothing is written');
        $this->assertSame('release', end(Fixture::$events)[0], 'the lock is released on every path');
    }

    public function testRestoreAlsoRemovesActionsThatNoPageShowsAnyMore(): void
    {
        // A plugin that was removed leaves its key behind: it still counts and is kept until restore.
        Fixture::addRow(7, self::TYPE, '{"v":1,"actions":["OldPlugin.a","OldPlugin.b","OldPlugin.c"]}');
        $this->assertSame(['OldPlugin.a', 'OldPlugin.b', 'OldPlugin.c'], VideoManagerPinnedActions::get(7));
        $this->assertTrue(VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail')['limitReached']);
        $this->assertSame([], VideoManagerPinnedActions::update(7, 'restore')['actions']);
        $this->assertSame(['core.thumbnail'], VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail')['actions']);
    }

    public function testInvalidRequestsNeitherLockNorWrite(): void
    {
        foreach ([[7, 'pin', 'Custom Thumbnail'], [7, 'pin', ''], [7, 'unpin', 'x'], [7, 'delete', 'core.thumbnail'], [7, '', ''], [0, 'pin', 'core.thumbnail'], [-3, 'restore', '']] as $args) {
            $result = VideoManagerPinnedActions::update($args[0], $args[1], $args[2]);
            $this->assertTrue($result['error'], json_encode($args));
        }
        $this->assertSame([], Fixture::$events);
        $this->assertSame([], Fixture::$rows);
    }

    public function testBusyLockOrFailedWriteSavesNothingAndKeepsTheStoredList(): void
    {
        VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail');
        Fixture::$lockResult = 0;
        Fixture::$events = [];
        $busy = VideoManagerPinnedActions::update(7, 'pin', 'core.download');
        $this->assertTrue($busy['error']);
        $this->assertSame(['lock'], array_column(Fixture::$events, 0), 'nothing is read or written without the lock');

        Fixture::$lockResult = 1;
        Fixture::$failWrite = true;
        Fixture::$events = [];
        $failed = VideoManagerPinnedActions::update(7, 'pin', 'core.download');
        $this->assertTrue($failed['error']);
        $this->assertSame(['core.thumbnail'], $failed['actions']);
        $this->assertSame('release', end(Fixture::$events)[0]);
        Fixture::$failWrite = false;
        $this->assertSame(['core.thumbnail'], VideoManagerPinnedActions::get(7));
    }

    public function testAccountsAndOtherBlobTypesStaySeparate(): void
    {
        // Another account's choice and this account's other users_blob data (e.g. the document image).
        Fixture::addRow(7, 'documentImage', 'binary-image-bytes');
        Fixture::addRow(8, self::TYPE, '{"v":1,"actions":["core.download"]}');
        VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail');
        VideoManagerPinnedActions::update(7, 'restore');
        VideoManagerPinnedActions::update(7, 'pin', 'core.titleDescription');
        $this->assertSame(['core.titleDescription'], VideoManagerPinnedActions::get(7));
        $this->assertSame(['core.download'], VideoManagerPinnedActions::get(8));
        $this->assertSame('binary-image-bytes', Fixture::rowsOf(7, 'documentImage')[0]['blob']);
        foreach ($this->writes() as $write) {
            $this->assertNotContains('documentImage', $write[2]);
            $this->assertNotContains(8, $write[2]);
        }
        $locks = [];
        foreach ([7, 8] as $users_id) {
            Fixture::$events = [];
            VideoManagerPinnedActions::update($users_id, 'restore');
            $locks[] = Fixture::$events[0][1];
        }
        $this->assertNotSame($locks[0], $locks[1], 'each account has its own lock');
    }

    public function testDuplicateRowsOfThisTypeAreMergedIntoTheNewest(): void
    {
        // What a concurrent first save through User::saveBlob() (read, then insert) could leave behind.
        Fixture::addRow(7, self::TYPE, '{"v":1,"actions":["core.download"]}');
        Fixture::addRow(7, 'documentImage', 'image');
        Fixture::addRow(7, self::TYPE, '{"v":1,"actions":["core.thumbnail"]}');
        $this->assertSame(['core.thumbnail'], VideoManagerPinnedActions::get(7), 'the newest row wins, deterministically');
        $this->assertSame(['core.thumbnail', 'core.download'], VideoManagerPinnedActions::update(7, 'pin', 'core.download')['actions']);
        $this->assertSame(['v' => 1, 'actions' => ['core.thumbnail', 'core.download']], $this->stored(7));
        $this->assertSame(3, Fixture::rowsOf(7, self::TYPE)[0]['id'], 'the newest row is the one kept');
        $this->assertCount(1, Fixture::rowsOf(7, 'documentImage'));
    }

    public function testStoredDataHoldsOnlyKeys(): void
    {
        VideoManagerPinnedActions::update(7, 'pin', 'core.thumbnail');
        $stored = $this->stored(7);
        $this->assertSame(['v', 'actions'], array_keys($stored));
        $this->assertSame(['core.thumbnail'], $stored['actions']);
        $this->assertLessThan(200, strlen(Fixture::rowsOf(7, self::TYPE)[0]['blob']));
    }
}
