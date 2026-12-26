<?php

namespace Tests\Security\SocketLiveLinkRemoval;

use PHPUnit\Framework\TestCase;

/**
 * Removing or deactivating a Live Link tells every open page to hide its card. The message reaches anonymous clients
 * too, so it carries only the link id. Runs the real LiveLinksTable::save()/delete() and
 * LiveLinks::notifySocketToRemoveLiveLinks(), including the actual sqlDAL write/retry path with a fake driver.
 */
class Fixture
{
    public static $usersId = 0;
    public static $isAdmin = false;
    public static $writeResult = true;
    public static $row;
    public static $charsetError;
    public static $auditFails;
    public static $cacheFails;
    public static $cacheSkips;
    public static $failedStep;
    public static $enabled;
    public static $embed;
    public static $events = [];
}
class User
{
    public static function getPhoto($id) { return 'photo.jpg'; }
    public static function getNameIdentificationById($id) { return 'Owner'; }
    public function getNameIdentificationBd() { return 'Owner'; }
    public static function isLogged() { return !empty(Fixture::$usersId); }
    public static function isAdmin() { return Fixture::$isAdmin; }
    public static function getId() { return Fixture::$usersId; }
}
class AVideoPlugin
{
    public static function loadPluginIfEnabled($name)
    {
        if ($name === 'Cache') {
            return self::isEnabledByName($name) ? new Cache() : false;
        }
        // like the Audit plugin, writes its row with sqlDAL on the same connection
        return $name !== 'Audit' || !Fixture::$auditFails ? false : new class {
            public function exec(...$args) { return sqlDAL::writeSql('AUDIT ?', 's', ['row']); }
        };
    }
    public static function isEnabledByName($name) { return in_array($name, Fixture::$enabled, true); }
}
class Cache {}
class CachesInDB
{
    public static function _deleteCacheStartingWith($name)
    {
        Fixture::$events[] = ['clearDB', $name, false];
        if (Fixture::$cacheFails) {
            throw new \mysqli_sql_exception('Cache table unavailable');
        }
        return !Fixture::$cacheSkips;
    }
}
class CachesInDBMem
{
    public static function _deleteCacheStartingWith($name)
    {
        Fixture::$events[] = ['clearMemory', $name];
        return !Fixture::$cacheSkips;
    }
}
class Cache_schedule_delete
{
    public static function insert($name)
    {
        Fixture::$events[] = ['clearDB', $name, true];
        if (Fixture::$failedStep === 'queue') {
            throw new \mysqli_sql_exception('Queue table unavailable');
        }
        return true;
    }
}
class LiveTransmition
{
    public static function getFromDbByUser($id) { return ['categories_id' => 1]; }
}
class ImagesPlaceHolders
{
    public static $RETURN_URL = 1;
    public static function getVideoAnimationLandscape($type) { return 'placeholder.jpg'; }
}
function __($text) { return $text; }
class LinkQueries
{
    public static function readSql($sql, $formats, $values, $refresh = false)
    {
        Fixture::$events[] = ['read', $values, $refresh, str_contains($sql, 'FOR UPDATE')];
        return true;
    }
    public static function fetchAssoc($res) { return Fixture::$row; }
    public static function close($res) {}
}
function isCommandLineInterface() { return false; }
function isUntrustedRequest($context) { return false; }
function isLiveLink() { return false; }
function isEmbed() { return Fixture::$embed; }
function _error_log($message, $level = null) {}
class AVideoLog { public static $ERROR = 1; public static $WARNING = 2; }
class LinkConnection
{
    public $insert_id = 42, $errno = 0, $error = '';
    public function query($sql) { return true; }
    public function select_db($name) { return true; }
    public function set_charset($name) { return true; }
    public function close() {}
    public function prepare($sql)
    {
        return new class(substr_count($sql, '?'), strtok($sql, ' ')) {
            public $errno = 0, $error = 'write failed';
            public function __construct(public $param_count, private $operation) {}
            public function bind_param($formats, ...$values) { Fixture::$events[] = [$this->operation, $values]; return true; }
            public function execute()
            {
                if ($this->operation === 'AUDIT') {
                    $this->errno = 1406;
                    throw new \mysqli_sql_exception('Data too long for column', 1406);
                }
                if (Fixture::$charsetError) {
                    Fixture::$charsetError = false;
                    $this->errno = 1366;
                    $this->error = 'Incorrect string value';
                    throw new \mysqli_sql_exception($this->error, 1366);
                }
                $this->errno = Fixture::$writeResult ? 0 : 1;
                return Fixture::$writeResult;
            }
            public function close() {}
        };
    }
}
function _mysql_is_open() { return true; }
function getRealIpAddr() { return '192.0.2.1'; }
function log_error($message) {}
function getSelfURI() { return '/test'; }
function unlink($path) { Fixture::$events[] = ['unlink', $path]; return true; }
function deleteStatsNotifications($clearFirstPage = false) {
    Fixture::$events[] = ['clearStats', $clearFirstPage];
    if (Fixture::$failedStep === 'stats') {
        throw new \Error('Live cache unavailable');
    }
}
function rrmdir($dir) {
    Fixture::$events[] = ['clearPages', $dir];
    if (Fixture::$failedStep === 'files') {
        throw new \RuntimeException('Cache directory unavailable');
    }
    return true;
}
function sendSocketMessageToAll($msg, $callback = '') { Fixture::$events[] = ['socket', $callback, $msg]; return true; }

class SocketLiveLinkRemovalTest extends TestCase
{
    const OWNER = 3;
    const REMOVED = ['socket', 'socketRemoveLiveLinks', ['liveLinks_id' => 42]];

    // the cached home page is dropped before the message, so a reload does not show the card again
    const HOME_PAGE = ['clearPages', 'tmp/firstPage' . DIRECTORY_SEPARATOR];

    private $previousGlobal;
    private $previousApplications;
    private $previousStandAlone;

    private static function extract($file, $signature)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
        $start = strpos($source, $signature);
        self::assertNotFalse($start, "missing {$signature}");
        $depth = 0;
        for ($i = strpos($source, '{', $start); $i < strlen($source); $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return substr($source, $start, $i - $start + 1);
            }
        }
        self::fail("unbalanced {$signature}");
    }

    public static function setUpBeforeClass(): void
    {
        if (class_exists(__NAMESPACE__ . '\\LiveLinksTable', false)) {
            return;
        }
        $table = 'plugin/LiveLinks/Objects/LiveLinksTable.php';
        $cache = file_get_contents(dirname(__DIR__, 2) . '/plugin/Cache/Objects/CacheDB.php');
        eval('namespace ' . __NAMESPACE__ . '; ' . substr($cache, strpos($cache, 'class CacheDB')));
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $table);
        $methods = substr($source, strpos($source, 'class LiveLinksTable extends'));
        // class_exists() takes a global name; point it to the Live test double
        $methods = str_replace("class_exists('Live')", 'class_exists(Live::class)', $methods);
        eval('namespace ' . __NAMESPACE__ . ';
            use Exception;
            use mysqli_sql_exception;
            use RuntimeException;
            ' . self::extract('objects/functionsMySQL.php', 'function _mysql_connect(') . '
            ' . self::extract('objects/functionsMySQL.php', 'function canCloseConnection(') . '
            ' . self::extract('objects/functionsMySQL.php', 'function _mysql_close(') . '
            class sqlDAL extends LinkQueries {
                ' . self::extract('objects/mysql_dal.php', 'private static function throwPaymentError(') . '
                ' . self::extract('objects/mysql_dal.php', 'private static function eval_mysql_bind(') . '
                ' . self::extract('objects/mysql_dal.php', 'public static function writeSql(') . '
            }
            class ObjectYPT {
                public static function getTmpCacheDir() { return "tmp/"; }
                public function tableExists() { return true; }
                public static function ignoreTableSecurityCheck() { return false; }
                private function getAllFields() { return ["status", "users_id"]; }
                ' . str_replace("class_exists('sqlDAL')", 'class_exists(sqlDAL::class)',
                    self::extract('objects/Object.php', 'static function getFromDb(')) . '
                ' . self::extract('objects/Object.php', 'public function save()') . '
            }
            class Live {
                public static function notifySocketStats() { Fixture::$events[] = ["stats"]; }
                ' . self::extract('plugin/Live/Live.php', 'public static function getLiveApplicationModelArray(') . '
            }
            class LiveLinks {
                public static function getAllActive() { return [Fixture::$row]; }
                public static function getLinkToLiveFromId($id) { return "/liveLink/" . $id; }
                public function getPosterToLiveFromId($id) { return "poster.jpg"; }
                ' . self::extract('plugin/LiveLinks/LiveLinks.php', 'public function getLiveApplicationArray()') . '
                public static function getImagesPaths($id) { return ["path" => "poster-" . $id]; }
                ' . self::extract('plugin/LiveLinks/LiveLinks.php', 'static function notifySocketToRemoveLiveLinks(') . '
            }
            ' . $methods);
    }

    protected function setUp(): void
    {
        $this->previousGlobal = $GLOBALS['global'] ?? null;
        $this->previousApplications = $GLOBALS['_getLiveApplicationArrayPlugin'] ?? null;
        // sqlDAL::writeSql() skips every write in stand-alone mode; another test in the run may leave it set
        $this->previousStandAlone = $GLOBALS['isStandAlone'] ?? null;
        $GLOBALS['isStandAlone'] = false;
        $GLOBALS['_getLiveApplicationArrayPlugin'] = [['className' => 'liveLink_42']];
        Fixture::$enabled = [];
        $GLOBALS['global'] = ['systemRootPath' => dirname(__DIR__, 2) . '/', 'mysqli' => new LinkConnection()];
        Fixture::$charsetError = false;
        Fixture::$auditFails = false;
        Fixture::$cacheFails = false;
        Fixture::$cacheSkips = false;
        Fixture::$failedStep = null;
        Fixture::$row = ['users_id' => (string) self::OWNER, 'status' => 'a'];
        Fixture::$usersId = self::OWNER;
        Fixture::$isAdmin = false;
        Fixture::$writeResult = true;
        Fixture::$events = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->previousGlobal;
        $GLOBALS['_getLiveApplicationArrayPlugin'] = $this->previousApplications;
        $GLOBALS['isStandAlone'] = $this->previousStandAlone;
    }

    private function link($status = 'a')
    {
        // the database returns the id as a string
        $link = new LiveLinksTable();
        (new \ReflectionProperty($link, 'id'))->setValue($link, '42');
        $link->setUsers_id((string) self::OWNER);
        $link->setStatus($status);
        return $link;
    }

    private const READ = ['read', [42], true, false];

    public function testDeactivatingSendsOnlyTheId()
    {
        foreach ([false, true] as $admin) {
            Fixture::$isAdmin = $admin;
            Fixture::$usersId = $admin ? 1 : self::OWNER;
            Fixture::$events = [];
            $this->assertSame('42', $this->link('i')->save());
            $this->assertFalse(isset($GLOBALS['_getLiveApplicationArrayPlugin']));
            $this->assertSame([self::READ, ['UPDATE', ['i', '3', '42']], ['clearStats', false], self::HOME_PAGE, self::REMOVED], Fixture::$events);
        }
    }

    public function testAnyNonActiveStatusRemovesOnlyAPreviouslyActiveCard()
    {
        foreach ([null, '', 'unexpected'] as $status) {
            foreach (['a', 'i', null, ''] as $previous) {
                Fixture::$row['status'] = $previous;
                Fixture::$events = [];
                $this->assertSame('42', $this->link($status)->save());
                $this->assertSame($previous === 'a', in_array(self::REMOVED, Fixture::$events, true));
                $this->assertNotContains(['stats'], Fixture::$events);
            }
        }
    }

    public function testDatabaseHomePagesAreClearedImmediatelyAndFailureDoesNotBlockRemoval()
    {
        Fixture::$enabled = ['Cache'];
        foreach ([false, true] as $fails) {
            Fixture::$cacheFails = $fails;
            foreach (['save', 'delete'] as $method) {
                Fixture::$events = [];
                $this->assertSame($method === 'save' ? '42' : true, $this->link('i')->$method());
                // The real dispatcher catches a backend exception and returns null, which also needs a retry.
                $expected = [self::HOME_PAGE, ['clearDB', 'firstPage', false]];
                if ($fails) {
                    $expected[] = ['clearDB', 'firstPage', true];
                }
                $expected[] = self::REMOVED;
                $this->assertSame($expected, array_slice(Fixture::$events, -count($expected)));
            }
        }
    }

    /** CachesInDB::_deleteCacheStartingWith() returns false for a prefix it already cleared in the last 10 seconds. */
    public function testSkippedDatabaseCleanupIsQueued()
    {
        Fixture::$enabled = ['Cache'];
        Fixture::$cacheSkips = true;
        foreach (['save', 'delete'] as $method) {
            Fixture::$events = [];
            $this->link('i')->$method();
            $this->assertSame([['clearDB', 'firstPage', false], ['clearDB', 'firstPage', true], self::REMOVED], array_slice(Fixture::$events, -3));
        }
    }

    public function testDisabledCachePluginIsNotTouched()
    {
        $this->link('i')->save();
        $this->link('i')->delete();
        $this->assertNotContains('clearDB', array_column(Fixture::$events, 0));
    }

    public function testMemoryBackendUsesTheSameQueueOnFalse()
    {
        Fixture::$enabled = ['Cache'];
        $type = new \ReflectionProperty(CacheDB::class, 'cacheType');
        $original = $type->getValue();
        try {
            $type->setValue(null, CacheDB::$CACHE_ON_MEMORY);
            Fixture::$cacheSkips = true;
            $this->assertTrue($this->link()->delete());
            $this->assertSame([self::HOME_PAGE, ['clearMemory', 'firstPage'], ['clearDB', 'firstPage', true], self::REMOVED],
                array_slice(Fixture::$events, -4));
        } finally {
            $type->setValue(null, $original);
        }
    }

    public function testOneCacheFailureDoesNotPreventOtherCleanupOrNotification()
    {
        Fixture::$enabled = ['Cache'];
        Fixture::$cacheSkips = true;
        foreach (['stats', 'files', 'queue'] as $step) {
            Fixture::$failedStep = $step;
            foreach (['save', 'delete'] as $method) {
                Fixture::$events = [];
                $this->assertSame($method === 'save' ? '42' : true, $this->link('i')->$method());
                $this->assertSame([['clearStats', false], self::HOME_PAGE, ['clearDB', 'firstPage', false],
                    ['clearDB', 'firstPage', true], self::REMOVED], array_slice(Fixture::$events, -5));
            }
        }
    }

    public function testSavingAnActiveLinkDoesNotRemoveItsCard()
    {
        $this->link('a')->save();
        $this->assertSame(['stats'], end(Fixture::$events));
        $this->assertContains(self::HOME_PAGE, Fixture::$events);
        $this->assertNotContains(self::REMOVED, Fixture::$events);
    }

    public function testCreatingOrEditingAnInactiveLinkIsNotADeactivation()
    {
        $new = new LiveLinksTable();
        $new->setStatus('i');
        $this->assertSame(42, $new->save());
        $this->assertNotContains(self::REMOVED, Fixture::$events);
        Fixture::$row['status'] = 'i';
        $this->assertSame('42', $this->link('i')->save());
        $this->assertNotContains(self::REMOVED, Fixture::$events);
    }

    public function testDeletingSendsOnlyTheIdAfterTheRowAndTheCachedStatsAreGone()
    {
        foreach ([false, true] as $admin) {
            Fixture::$isAdmin = $admin;
            Fixture::$usersId = $admin ? 1 : self::OWNER;
            Fixture::$events = [];
            $this->assertTrue($this->link()->delete());
            $this->assertFalse(isset($GLOBALS['_getLiveApplicationArrayPlugin']));
            $values = $admin ? ['42'] : ['42', self::OWNER];
            $this->assertSame([self::READ, ['DELETE', $values], ['unlink', 'poster-42'], ['clearStats', false], self::HOME_PAGE, self::REMOVED], Fixture::$events);
        }
    }

    public function testFailedWriteHasNoSideEffects()
    {
        Fixture::$writeResult = false;
        foreach (['delete', 'save'] as $method) {
            Fixture::$events = [];
            $this->assertFalse($this->link('i')->$method());
            $this->assertSame(['read', $method === 'delete' ? 'DELETE' : 'UPDATE'], array_column(Fixture::$events, 0));
            $this->assertTrue(isset($GLOBALS['_getLiveApplicationArrayPlugin']));
        }
    }

    public function testCharsetFallbackStillSavesTheEdit()
    {
        Fixture::$charsetError = true;
        $this->assertSame('42', $this->link('i')->save());
        $this->assertSame(['read', 'UPDATE', 'UPDATE'], array_slice(array_column(Fixture::$events, 0), 0, 3));
        $this->assertContains(self::REMOVED, Fixture::$events);
    }

    public function testFailedAuditRowDoesNotBlockTheChange()
    {
        Fixture::$auditFails = true;
        foreach (['delete', 'save'] as $method) {
            Fixture::$events = [];
            $this->assertNotFalse($this->link('i')->$method());
            $this->assertContains(['AUDIT', ['row']], Fixture::$events);
            $this->assertContains(self::REMOVED, Fixture::$events);
        }
    }

    public function testMissingOrReassignedRowCannotBeChangedByAStaleObject()
    {
        foreach (['delete', 'save'] as $method) {
            foreach ([[false, 7], [false, null], [true, null]] as [$admin, $owner]) {
                Fixture::$events = [];
                Fixture::$isAdmin = $admin;
                Fixture::$row = $owner ? ['users_id' => $owner, 'status' => 'a'] : false;
                $this->assertFalse($this->link('i')->$method());
                $this->assertSame([self::READ], Fixture::$events);
            }
        }
    }

    public function testAnonymousAndOtherUsersDoNotWriteOrNotify()
    {
        foreach (['delete', 'save'] as $method) {
            foreach ([0, 7] as $user) {
                Fixture::$events = [];
                Fixture::$usersId = $user;
                $this->assertFalse($this->link('i')->$method());
                $this->assertEmpty(array_intersect(['DELETE', 'UPDATE', 'socket', 'clearStats', 'clearPages', 'unlink'], array_column(Fixture::$events, 0)));
            }
        }
    }

    public function testDeleteResponseReflectsTheWriteResult()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/delete_liveLink.json.php');
        $start = strpos($source, 'if($row->getUsers_id()');
        $end = strpos($source, 'die(json_encode($obj))', $start);
        foreach ([false, true] as $success) {
            $row = $this->link();
            $obj = (object) ['error' => true];
            Fixture::$writeResult = $success;
            eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
            $this->assertSame(!$success, $obj->error);
        }
    }

    public function testLiveTemplatesRenderTheExactLinkClass()
    {
        $savedModels = $GLOBALS['_getLiveApplicationModelArray'] ?? null;
        $savedCounter = $GLOBALS['_getLiveApplicationModelArray_counter'] ?? null;
        try {
            foreach (['5', '55'] as $id) {
                Fixture::$row = ['id' => $id, 'type' => LiveLinksTable::TYPE_PUBLIC, 'users_id' => 3,
                    'categories_id' => 1, 'title' => 'Live', 'description' => '', 'start_date' => '', 'end_date' => '',
                    'start_php_time' => time() - 10, 'end_php_time' => time() + 60];
                $app = (new LiveLinks())->getLiveApplicationArray()[0];
                $this->assertSame("liveLink_$id", $app['className']);
                foreach (['html', 'htmlExtra', 'htmlExtraVideoPage', 'htmlExtraVideoListItem'] as $field) {
                    $this->assertMatchesRegularExpression('/^<div class="([^"]*)"/', $app[$field]);
                    preg_match('/^<div class="([^"]*)"/', $app[$field], $matches);
                    $this->assertContains($app['className'], preg_split('/\s+/', $matches[1]));
                }
            }
        } finally {
            $GLOBALS['_getLiveApplicationModelArray'] = $savedModels;
            $GLOBALS['_getLiveApplicationModelArray_counter'] = $savedCounter;
        }
    }

    private function renderFooter($enabled, $embed = false)
    {
        global $global;
        Fixture::$enabled = $enabled;
        Fixture::$embed = $embed;
        $source = file_get_contents($global['systemRootPath'] . 'plugin/LiveLinks/view/footer.php');
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public function testListenerIsOnlyIncludedOnceOnPagesWithLiveAndSocket()
    {
        $listener = "document.addEventListener('socketRemoveLiveLinks'";
        $both = ['Live', 'YPTSocket'];
        $this->assertStringNotContainsString($listener, $this->renderFooter(['Live']));
        $this->assertStringNotContainsString($listener, $this->renderFooter(['YPTSocket']));
        $this->assertStringNotContainsString($listener, $this->renderFooter($both, true));
        unset($GLOBALS['_getLiveApplicationArrayPlugin']);
        $this->assertStringNotContainsString($listener, $this->renderFooter($both));
        $GLOBALS['_getLiveApplicationArrayPlugin'] = [];
        $this->assertSame(1, substr_count($this->renderFooter($both) . $this->renderFooter($both), $listener));
    }
}
