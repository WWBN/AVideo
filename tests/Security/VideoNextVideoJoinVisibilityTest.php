<?php

namespace Tests\Security\VideoNextVideoJoinFixtures;

class NextVideoJoinState
{
    public static $logged = false;
    public static $admin = false;
    public static $moderator = false;
    public static $sql = '';
    public static $freeAdsPlugin = '';
    public static $cache;
    public static $queries = [];
    public static $groups = [];
}

class NextVideoJoinConfig
{
    public function currentVersionLowerThen($version) { return false; }
}

/** Age verification off: nothing is hidden or gated. */
class AgeVerification
{
    const API_PARAMETER_IGNORE = 'ignoreAgeVerification';
    public static function getVideosSQLFilter($alias = 'v.') { return ''; }
    public static function getCategoriesSQLFilter($alias = 'c.') { return ''; }
    public static function getCacheKeySuffix() { return ''; }
    public static function isVerified() { return true; }
    public static function videoRequiresVerification($videos_id) { return false; }
    public static function requireForVideo($videos_id) {}
    public static function requireForCategory($categories_id) {}
    public static function resetCache() {}
    public static function setIncludeRestrictedInListings($include) {}
    public static function isEnabled() { return false; }
    public static function getVideoRowInfo($row) { return []; }
    public static function filterVideoRows(array $rows) { return $rows; }
    public static function getAPIInfo() { return ['enabled' => false]; }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return false; }
    public static function getVideoWhereClause() { return ''; }
    public static function getAllVideosExcludeVideosIDArray() { return []; }
    public static function getDataObjectIfEnabled($name) { return $name === NextVideoJoinState::$freeAdsPlugin ? (object) ['allowFreePlayWithAds' => true] : false; }
}

class User
{
    public static function isLogged() { return NextVideoJoinState::$logged; }
    public static function isAdmin() { return NextVideoJoinState::$admin; }
    public static function getId() { return NextVideoJoinState::$logged ? 7 : 0; }
    public static function getChannelOwner($name) { return ['id' => 7]; }
}

class Permissions
{
    public static function canModerateVideos() { return NextVideoJoinState::$moderator; }
}

class UserGroups
{
    public static function getUserGroups($id) { return NextVideoJoinState::$groups; }
}

class sqlDAL
{
    public static function readSql($sql) { NextVideoJoinState::$sql = $sql; NextVideoJoinState::$queries[] = $sql; return false; }
    public static function fetchAssoc($res) { return null; }
    public static function close($res) {}
}

function isForKidsSet() { return false; }
function getSearchVar() { return ''; }
function resetCurrentPage() {}
function getLanguage() { return 'en_US'; }
function TimeLogStart($name) { return $name; }
function object_to_array($value) { return (array) $value; }
function cleanUpRowFromDatabase(&$row) { return $row; }
function _json_decode($value) { return json_decode($value); }

class VideoCacheHandler
{
    public function __construct($filename) {}
    public function getCache($suffix, $lifetime) { return NextVideoJoinState::$cache; }
}

// Runs the production Video::getVideo() query builder and its visibility helpers without the database.
// Uses the tokenizer: getVideo() has a commented-out line ending in "{", which a character count would follow.
$nextVideoJoinExtract = function ($signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production method not found: ' . $signature);
    }
    $code = '<?php ' . substr($source, $start);
    $method = '';
    $depth = 0;
    foreach (token_get_all($code) as $index => $token) {
        if ($index === 0) {
            continue;
        }
        $text = is_array($token) ? $token[1] : $token;
        $method .= $text;
        if ($text === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;
        } elseif ($text === '}' && --$depth === 0) {
            return $method;
        }
    }
    throw new \RuntimeException('Production method not closed: ' . $signature);
};
eval('namespace ' . __NAMESPACE__ . '; class Video {
    const SORT_TYPE_CHANNELSUGGESTED = "channelSuggested", SORT_TYPE_SUGGESTED = "suggested",
        SORT_TYPE_VIEWABLE = "viewable", SORT_TYPE_VIEWABLENOTUNLISTED = "viewableNotUnlisted";
    const STATUS_ACTIVE = "a", STATUS_ACTIVE_AND_ENCODING = "k", STATUS_FANS_ONLY = "f",
        STATUS_UNLISTED = "u", STATUS_UNLISTED_BUT_SEARCHABLE = "s", STATUS_SCHEDULED_RELEASE_DATE = "h";
    public static $typeOptions = ["audio", "video"];
    public static function getVideoQueryFilter() { return ""; }
    public static function getCatSQL() { return ""; }
    public static function getSearchSQLFromPost() { return ""; }
    public static function getTotalVideos(...$args) { return 2; }
    public static function forceAudio() { return false; }
    public static function forceArticle() { return false; }
    ' . $nextVideoJoinExtract('public static function getVideo($id = ') . '
    ' . $nextVideoJoinExtract('public static function getUserGroupsCanSeeSQL(') . '
    ' . $nextVideoJoinExtract('public static function allowFreePlayWithAdsIsEnabled(') . '
    ' . $nextVideoJoinExtract('public static function getViewableStatus(') . '
    ' . $nextVideoJoinExtract('static function getInfo(') . '
    ' . $nextVideoJoinExtract('static function getInfoPersonal(') . '
}');

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoNextVideoJoinFixtures\NextVideoJoinConfig;
use Tests\Security\VideoNextVideoJoinFixtures\NextVideoJoinState;
use Tests\Security\VideoNextVideoJoinFixtures\Video;

/**
 * GHSA-pfxh-vphp-6687: Video::getVideo() joins the owner-chosen next_videos_id and returned its
 * title, clean_title and filename for any video. The join must describe only a next video this
 * user could open; otherwise the next_* columns are NULL, as for a video without a next video.
 */
class VideoNextVideoJoinVisibilityTest extends TestCase
{
    private $previousConfig;
    private $hadConfig;
    private $previousInput;

    protected function setUp(): void
    {
        $this->hadConfig = array_key_exists('config', $GLOBALS);
        $this->previousConfig = $this->hadConfig ? $GLOBALS['config'] : null;
        $GLOBALS['config'] = new NextVideoJoinConfig();
        $this->previousInput = [$_GET, $_POST, $_REQUEST];
        $_GET = $_POST = $_REQUEST = [];
        NextVideoJoinState::$logged = false;
        NextVideoJoinState::$admin = false;
        NextVideoJoinState::$moderator = false;
        NextVideoJoinState::$sql = '';
        NextVideoJoinState::$freeAdsPlugin = '';
        NextVideoJoinState::$queries = [];
        NextVideoJoinState::$cache = (object) [
            'id' => 5, 'filename' => 'main', 'title' => 'Main title', 'type' => 'video', 'externalOptions' => '{}',
            'next_id' => 9, 'next_title' => 'Restricted title', 'next_clean_title' => 'restricted-title',
            'next_filename' => 'restricted-file', 'isFavorite' => true,
        ];
    }

    protected function tearDown(): void
    {
        [$_GET, $_POST, $_REQUEST] = $this->previousInput;
        if ($this->hadConfig) {
            $GLOBALS['config'] = $this->previousConfig;
        } else {
            unset($GLOBALS['config']);
        }
    }

    private function nextVideoJoinCondition()
    {
        Video::getVideo(5);
        $this->assertMatchesRegularExpression('/LEFT JOIN videos nv ON v\.next_videos_id = nv\.id (.*?)\s+WHERE 1=1/s', NextVideoJoinState::$sql);
        preg_match('/LEFT JOIN videos nv ON v\.next_videos_id = nv\.id (.*?)\s+WHERE 1=1/s', NextVideoJoinState::$sql, $matches);
        return $matches[1];
    }

    public function testNextVideoMustBeViewableAndVisibleToTheGroupsOfAnonymousUser()
    {
        $join = $this->nextVideoJoinCondition();

        $this->assertStringContainsString("nv.status IN ('a','k','f')", $join);
        $this->assertStringNotContainsString("'u'", $join, 'Unlisted next videos are not described');
        $this->assertStringNotContainsString("'i'", $join);
        $this->assertStringContainsString('gv.videos_id = nv.id', $join, 'Group-restricted next videos are not described');
        $this->assertStringContainsString('cug.categories_id = nv.categories_id', $join);
    }

    public function testMainRowFiltersAreUnchanged()
    {
        Video::getVideo(5);

        $where = substr(NextVideoJoinState::$sql, strpos(NextVideoJoinState::$sql, 'WHERE 1=1'));
        $this->assertStringContainsString("v.id = '5'", $where);
        $this->assertStringContainsString("v.status IN ('a','k','f')", $where);
        $this->assertStringContainsString('gv.videos_id = v.id', $where);
        $this->assertStringContainsString('LIMIT 1', NextVideoJoinState::$sql);
    }

    public function testModeratorSeesEveryGroupButStillOnlyViewableStatuses()
    {
        NextVideoJoinState::$logged = true;
        NextVideoJoinState::$admin = true;
        NextVideoJoinState::$moderator = true;

        $join = $this->nextVideoJoinCondition();

        $this->assertStringContainsString("nv.status IN ('a','k','f','h')", $join);
        $this->assertStringNotContainsString('videos_group_view', $join);
    }

    public function testInfoFromURLUsesTheFilteredNextVideo()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/infoFromURL.php');

        $this->assertStringContainsString("Video::getURLFriendly(\$video['next_id'])", $source);
        $this->assertStringNotContainsString("Video::getURLFriendly(\$video['next_videos_id']", $source);
    }

    public function testNonAdminModeratorDoesNotGainScheduledStatus()
    {
        NextVideoJoinState::$logged = true;
        NextVideoJoinState::$moderator = true;
        $join = $this->nextVideoJoinCondition();
        $this->assertStringContainsString("nv.status IN ('a','k','f')", $join);
        $this->assertStringNotContainsString('videos_group_view', $join);
    }

    public function testFreePlayWithAdsUsesThePaidConditionForBothAliases()
    {
        foreach (['Subscription', 'PayPerView', 'FansSubscriptions'] as $plugin) {
            NextVideoJoinState::$freeAdsPlugin = $plugin;
            $join = $this->nextVideoJoinCondition();
            $this->assertStringContainsString('nv.only_for_paid = 0', $join);
            $this->assertStringNotContainsString('videos_group_view', $join);
            $this->assertStringContainsString('v.only_for_paid = 0', substr(NextVideoJoinState::$sql, strpos(NextVideoJoinState::$sql, 'WHERE 1=1')));
            $this->assertStringEndsWith('LIMIT 1', NextVideoJoinState::$sql);
        }
    }

    public function testIgnoringMainGroupsDoesNotRemoveNextVideoGroups()
    {
        Video::getVideo(5, Video::SORT_TYPE_VIEWABLE, true);
        $where = substr(NextVideoJoinState::$sql, strpos(NextVideoJoinState::$sql, 'WHERE 1=1'));
        $this->assertStringContainsString('gv.videos_id = nv.id', NextVideoJoinState::$sql);
        $this->assertStringNotContainsString('videos_group_view', $where);
        $this->assertStringEndsWith('LIMIT 1', NextVideoJoinState::$sql);
    }

    public function testLoggedInMembershipUsesTheNextAliasAndKeepsTheOuterLimit()
    {
        $fixtureDir = tempnam(sys_get_temp_dir(), 'avideo-next-groups-');
        unlink($fixtureDir);
        mkdir($fixtureDir);
        mkdir($fixtureDir . '/objects');
        // The namespaced UserGroups collaborator above replaces the bootstrap dependency.
        file_put_contents($fixtureDir . '/objects/userGroups.php', '<?php');
        $hadGlobal = array_key_exists('global', $GLOBALS);
        $previousGlobal = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = ['systemRootPath' => $fixtureDir . '/'];
        NextVideoJoinState::$logged = true;
        try {
            foreach ([[], [['id' => 3], ['id' => 8]]] as $groups) {
                NextVideoJoinState::$groups = $groups;
                $join = $this->nextVideoJoinCondition();
                $this->assertStringContainsString('gv.videos_id = nv.id', $join);
                $this->assertStringContainsString('cug.categories_id = nv.categories_id', $join);
                if ($groups) {
                    $this->assertStringContainsString("users_groups_id IN ('3','8')", $join);
                    $this->assertStringContainsString('chug.categories_id = nv.categories_id', $join);
                } else {
                    $this->assertStringNotContainsString('users_groups_id IN', $join);
                }
                $this->assertStringEndsWith('LIMIT 1', NextVideoJoinState::$sql);
            }
        } finally {
            if ($hadGlobal) {
                $GLOBALS['global'] = $previousGlobal;
            } else {
                unset($GLOBALS['global']);
            }
            NextVideoJoinState::$groups = [];
            unlink($fixtureDir . '/objects/userGroups.php');
            rmdir($fixtureDir . '/objects');
            rmdir($fixtureDir);
        }
    }

    public function testRandomAndSuggestedSelectionKeepTheOuterLimit()
    {
        foreach ([[0, Video::SORT_TYPE_VIEWABLE, false, 5], [0, Video::SORT_TYPE_SUGGESTED]] as $args) {
            Video::getVideo(...$args);
            $this->assertStringContainsString('gv.videos_id = nv.id', NextVideoJoinState::$sql);
            $this->assertStringEndsWith('LIMIT 0, 1', NextVideoJoinState::$sql);
        }
    }

    public function testChannelRetryKeepsTheFilteredJoinAndRestoresTheChannel()
    {
        $_GET = ['channelName' => 'fixture-channel', 'search' => 'fixture'];
        Video::getVideo();
        $this->assertCount(2, NextVideoJoinState::$queries);
        foreach (NextVideoJoinState::$queries as $sql) {
            $this->assertStringContainsString('gv.videos_id = nv.id', $sql);
            $this->assertStringEndsWith('LIMIT 1', $sql);
        }
        $this->assertStringContainsString("v.users_id = '7'", NextVideoJoinState::$queries[0]);
        $this->assertStringNotContainsString("v.users_id = '7'", NextVideoJoinState::$queries[1]);
        $this->assertSame('fixture-channel', $_GET['channelName']);
    }

    /** @dataProvider cachedInfoMethods */
    public function testListingCannotInheritNextVideoColumnsFromCachedDetails($method)
    {
        $row = Video::$method(['id' => 5, 'filename' => 'main', 'type' => 'video']);
        foreach (['next_id', 'next_title', 'next_clean_title', 'next_filename'] as $column) {
            $this->assertArrayNotHasKey($column, $row);
        }
        $this->assertSame('Main title', $row['title']);
        $this->assertTrue($row['isFavorite']);
    }

    /** @dataProvider cachedInfoMethods */
    public function testCurrentJoinColumnsOverrideCachedDetailsIncludingNull($method)
    {
        foreach ([null, 12] as $nextId) {
            $current = ['next_id' => $nextId, 'next_title' => $nextId ? 'Visible title' : null,
                'next_clean_title' => $nextId ? 'visible-title' : null, 'next_filename' => $nextId ? 'visible-file' : null];
            $row = Video::$method(['id' => 5, 'filename' => 'main', 'type' => 'video'] + $current);
            $this->assertSame($current, array_intersect_key($row, $current));
        }
    }

    public static function cachedInfoMethods(): array
    {
        return [['getInfo'], ['getInfoPersonal']];
    }
}
