<?php

namespace Tests\Security\VideoChannelSuggestedStatusFixtures;

class ChannelSuggestedState
{
    public static $userId = 0;
    public static $admin = false;
    public static $canAdminVideos = false;
    public static $sql = '';
    public static $queries = [];
}

class ChannelSuggestedConfig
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
    public static function getDataObject($name) { return false; }
}

class User
{
    public static function isLogged() { return !empty(ChannelSuggestedState::$userId); }
    public static function isAdmin() { return ChannelSuggestedState::$admin; }
    public static function getId() { return ChannelSuggestedState::$userId; }
    public static function getChannelOwner($name) { return ['id' => 7]; }
}

class Permissions
{
    public static function canAdminVideos() { return ChannelSuggestedState::$canAdminVideos; }
    public static function canModerateVideos() { return false; }
}

class sqlDAL
{
    public static function readSql($sql) {
        ChannelSuggestedState::$sql = $sql;
        ChannelSuggestedState::$queries[] = $sql;
        return strpos($sql, 'SELECT count(v.id) as total') === 0 ? 'count' : false;
    }
    public static function fetchAssoc($res) { return $res === 'count' ? ['total' => 2] : null; }
    public static function fetchAllAssoc($res) { return []; }
    public static function close($res) {}
}

class BootGrid
{
    public static function populateSortFromDataTablesOrder() {}
    public static function getSqlFromPost(...$args) { return ' LIMIT 20'; }
}

function isForKidsSet() { return false; }
function getSearchVar() { return ''; }
function resetCurrentPage() {}
function TimeLogStart(...$args) { return 'test'; }
function TimeLogEnd(...$args) {}
function getRowCount() { return 20; }

// Runs the production status, selection, count and sorting query builders without the database.
// The tokenizer is used because getVideo() has a commented-out line ending in "{".
$channelSuggestedExtract = function ($signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production method not found: ' . $signature);
    }
    $method = '';
    $depth = 0;
    foreach (token_get_all('<?php ' . substr($source, $start)) as $index => $token) {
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
        SORT_TYPE_VIEWABLE = "viewable", SORT_TYPE_VIEWABLENOTUNLISTED = "viewableNotUnlisted",
        SORT_TYPE_PASSWORDPROTECTED = "passwordProtected", SORT_TYPE_PUBLICONLY = "publicOnly",
        SORT_TYPE_PRIVATEONLY = "privateOnly", SORT_TYPE_TRENDING = "trending", SORT_TYPE_SHORTS = "shorts",
        SORT_TYPE_MOSTPOPULAR = "mostPopular", SORT_TYPE_MOSTWATCHED = "mostWatched",
        SORT_TYPE_NAME = "name", SORT_TYPE_DATEADDED = "dateadded";
    const STATUS_ACTIVE = "a", STATUS_ACTIVE_AND_ENCODING = "k", STATUS_FANS_ONLY = "f",
        STATUS_UNLISTED = "u", STATUS_UNLISTED_BUT_SEARCHABLE = "s", STATUS_SCHEDULED_RELEASE_DATE = "h";
    public static $typeOptions = ["audio", "video"];
    public static function getVideoQueryFilter() { return ""; }
    public static function getCatSQL() { return ""; }
    public static function getSearchSQLFromPost() { return ""; }
    public static function getBlockedUsersIdsArray() { return []; }
    public static function applyDateRangeFilter(&$sql) {}
    public static function getManagerListFiltersSQL() { return ""; }
    public static function getSqlLimit() { return " LIMIT 20"; }
    public static function getUserGroupsCanSeeSQL($alias = "") { return ""; }
    ' . $channelSuggestedExtract('static function getSQLByStatus(') . '
    ' . $channelSuggestedExtract('public static function getViewableStatus(') . '
    ' . $channelSuggestedExtract('public static function getVideo($id = ') . '
    ' . $channelSuggestedExtract('public static function getTotalVideos($status = ') . '
    ' . $channelSuggestedExtract('public static function getAllVideos($status = ') . '
    ' . $channelSuggestedExtract('public static function getAllVideosLight(') . '
    ' . $channelSuggestedExtract('static function getSQLSort(') . '
    ' . $channelSuggestedExtract('static function restrictSortToVideoColumnsOnly(') . '
}');

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoChannelSuggestedStatusFixtures\ChannelSuggestedConfig;
use Tests\Security\VideoChannelSuggestedStatusFixtures\ChannelSuggestedState;
use Tests\Security\VideoChannelSuggestedStatusFixtures\Video;

/**
 * GHSA-4vqq-wvqc-xc7r: the channel "pinned" carousel (Gallery getAllVideos() and YouPHPFlix2 getVideo() with
 * Video::SORT_TYPE_CHANNELSUGGESTED) added no status condition, so a pinned video that was later made inactive,
 * draft, scheduled or unpublished was still described to visitors. The channel-suggested status must use the
 * viewable status rules; every other status value must build the same SQL as before.
 */
class VideoChannelSuggestedStatusTest extends TestCase
{
    const ANONYMOUS_VIEWABLE = " AND ( v.status IN ('a','k','f') OR (v.`order` IS NOT NULL AND (v.status='u' OR v.status='s') ) )";

    private $previousConfig;
    private $hadConfig;
    private $previousInput;

    protected function setUp(): void
    {
        $this->hadConfig = array_key_exists('config', $GLOBALS);
        $this->previousConfig = $this->hadConfig ? $GLOBALS['config'] : null;
        $GLOBALS['config'] = new ChannelSuggestedConfig();
        $this->previousInput = [$_GET, $_POST, $_REQUEST];
        $_GET = $_POST = $_REQUEST = [];
        ChannelSuggestedState::$userId = 0;
        ChannelSuggestedState::$admin = false;
        ChannelSuggestedState::$canAdminVideos = false;
        ChannelSuggestedState::$sql = '';
        ChannelSuggestedState::$queries = [];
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

    public static function viewers(): array
    {
        return [
            'anonymous' => [0, false],
            'logged non-owner' => [9, false],
            'channel owner' => [7, false],
            'admin' => [1, true],
        ];
    }

    /** @dataProvider viewers */
    public function testChannelSuggestedListingUsesTheViewableStatusRules($userId, $admin)
    {
        ChannelSuggestedState::$userId = $userId;
        ChannelSuggestedState::$admin = $admin;
        foreach ([false, true] as $showUnlisted) {
            $viewable = Video::getSQLByStatus(Video::SORT_TYPE_VIEWABLE, $showUnlisted);
            $this->assertNotSame('', $viewable);
            $this->assertSame($viewable, Video::getSQLByStatus(Video::SORT_TYPE_CHANNELSUGGESTED, $showUnlisted));
        }
    }

    public function testAnonymousChannelSuggestedListingOnlyGetsViewableStatuses()
    {
        $this->assertSame(self::ANONYMOUS_VIEWABLE, Video::getSQLByStatus(Video::SORT_TYPE_CHANNELSUGGESTED, false));
    }

    public function testLoggedViewerUnlistedOwnershipExceptionIsPreserved()
    {
        ChannelSuggestedState::$userId = 9;
        $sql = Video::getSQLByStatus(Video::SORT_TYPE_CHANNELSUGGESTED, false);

        $this->assertStringContainsString("v.status IN ('a','k','f')", $sql);
        $this->assertStringContainsString("v.users_id ='9' OR v.users_id_company = '9'", $sql);
        $this->assertStringNotContainsString("'i'", $sql);
        $this->assertStringNotContainsString("'h'", $sql);
    }

    public static function otherStatuses(): array
    {
        return [
            'viewable' => ['viewable', self::ANONYMOUS_VIEWABLE],
            'viewableNotUnlisted' => ['viewableNotUnlisted', self::ANONYMOUS_VIEWABLE],
            'publicOnly' => ['publicOnly', " AND v.status IN ('a', 'k') AND (SELECT count(id) FROM videos_group_view as gv WHERE gv.videos_id = v.id ) = 0"],
            'privateOnly' => ['privateOnly', " AND v.status IN ('a', 'k') AND (SELECT count(id) FROM videos_group_view as gv WHERE gv.videos_id = v.id ) > 0"],
            'shorts without the plugin' => ['shorts', ''],
            'inactive letter' => ['i', " AND v.status = 'i'"],
            'active letter' => ['a', " AND v.status = 'a'"],
            'empty (admin tools)' => ['', ''],
            'suggested' => ['suggested', ''],
            'trending' => ['trending', ''],
            'passwordProtected' => ['passwordProtected', ''],
        ];
    }

    /** @dataProvider otherStatuses */
    public function testOtherStatusValuesBuildTheSameSQLAsBefore($status, $expected)
    {
        $this->assertSame($expected, Video::getSQLByStatus($status, false));
    }

    public function testLoggedViewableListingIsUnchanged()
    {
        ChannelSuggestedState::$userId = 9;
        $this->assertSame(
            " AND ((v.status IN ('a','k','f') "
            . " OR ((v.status='u' OR v.status='s') "
            . " AND (v.users_id ='9' OR v.users_id_company = '9') ))"
            . " OR (v.`order` IS NOT NULL AND (v.status='u' OR v.status='s') ) )",
            Video::getSQLByStatus(Video::SORT_TYPE_VIEWABLE, false)
        );
    }

    /** @dataProvider viewers */
    public function testSingleChannelSuggestedVideoUsesTheViewableStatusRules($userId, $admin)
    {
        ChannelSuggestedState::$userId = $userId;
        ChannelSuggestedState::$admin = $admin;
        $_GET['channelName'] = 'test-channel';
        foreach ([false, true] as $showUnlisted) {
            foreach ([true, false] as $ignoreGroup) {
                // Same argument positions as plugin/YouPHPFlix2/view/BigVideo.php.
                Video::getVideo('', Video::SORT_TYPE_CHANNELSUGGESTED, $ignoreGroup, true, false, $showUnlisted);
                $sql = ChannelSuggestedState::$sql;

                $this->assertStringContainsString('v.isChannelSuggested = 1', $sql);
                $expected = Video::getSQLByStatus(Video::SORT_TYPE_VIEWABLE, $showUnlisted);
                $this->assertStringContainsString($expected, $sql);
                $this->assertStringContainsString("v.users_id = '7'", $sql);
                $this->assertStringEndsWith('LIMIT 0, 1', $sql);
                $countSql = ChannelSuggestedState::$queries[count(ChannelSuggestedState::$queries) - 2];
                $this->assertStringContainsString('SELECT count(v.id) as total', $countSql);
                $this->assertStringContainsString('v.isChannelSuggested = 1', $countSql);
                $this->assertStringContainsString($expected, $countSql);
                $this->assertStringContainsString("v.users_id = '7'", $countSql);
            }
        }
    }

    public function testSingleVideoOtherStatusesAreUnchanged()
    {
        $viewable = " AND (  v.status IN ('a','k','f') )";
        Video::getVideo('', Video::SORT_TYPE_VIEWABLE);
        $this->assertStringContainsString($viewable, ChannelSuggestedState::$sql);
        $this->assertStringNotContainsString('isChannelSuggested', ChannelSuggestedState::$sql);
        $this->assertStringNotContainsString('v.`order` IS NOT NULL', ChannelSuggestedState::$sql);

        Video::getVideo('', Video::SORT_TYPE_VIEWABLENOTUNLISTED, false, true);
        $this->assertStringContainsString($viewable, ChannelSuggestedState::$sql);
        $this->assertStringNotContainsString('v.`order` IS NOT NULL', ChannelSuggestedState::$sql);

        Video::getVideo(5, '');
        $where = substr(ChannelSuggestedState::$sql, strpos(ChannelSuggestedState::$sql, 'WHERE 1=1'));
        $this->assertStringNotContainsString('v.status', $where);

        Video::getVideo(5, 'i');
        $this->assertStringContainsString(" AND v.status = 'i'", ChannelSuggestedState::$sql);
        $this->assertStringNotContainsString('v.`order` IS NOT NULL', ChannelSuggestedState::$sql);
    }

    /** @dataProvider viewers */
    public function testListingPassesTheChannelSuggestedStatusToTheStatusFilter($userId, $admin)
    {
        ChannelSuggestedState::$userId = $userId;
        ChannelSuggestedState::$admin = $admin;
        foreach ([false, true] as $showUnlisted) {
            Video::getAllVideos(Video::SORT_TYPE_CHANNELSUGGESTED, 7, false, [], false, $showUnlisted);
            $this->assertStringContainsString('AND isChannelSuggested = 1', ChannelSuggestedState::$sql);
            $this->assertStringContainsString("v.users_id = '7'", ChannelSuggestedState::$sql);
            $this->assertStringContainsString(Video::getSQLByStatus(Video::SORT_TYPE_VIEWABLE, $showUnlisted), ChannelSuggestedState::$sql);

            Video::getAllVideosLight(Video::SORT_TYPE_CHANNELSUGGESTED, 7, $showUnlisted);
            $this->assertStringContainsString(Video::getSQLByStatus(Video::SORT_TYPE_VIEWABLE, $showUnlisted), ChannelSuggestedState::$sql);
        }
    }

    public function testVideoAdministratorUsesTheViewableUnlistedRules()
    {
        ChannelSuggestedState::$userId = 9;
        ChannelSuggestedState::$canAdminVideos = true;
        foreach ([false, true] as $showUnlisted) {
            $expected = Video::getSQLByStatus(Video::SORT_TYPE_VIEWABLE, $showUnlisted);
            $this->assertStringNotContainsString("v.users_id ='9'", $expected);
            $this->assertStringNotContainsString("'h'", $expected);
            Video::getVideo('', Video::SORT_TYPE_CHANNELSUGGESTED, false, true, false, $showUnlisted);
            foreach (ChannelSuggestedState::$queries as $sql) {
                $this->assertStringContainsString($expected, $sql);
            }
            ChannelSuggestedState::$queries = [];
        }
    }

    /** @dataProvider viewers */
    public function testScheduledStatusAndShowUnlistedFollowTheExistingRules($userId, $admin)
    {
        ChannelSuggestedState::$userId = $userId;
        ChannelSuggestedState::$admin = $admin;
        foreach ([false, true] as $showUnlisted) {
            $statuses = Video::getViewableStatus($showUnlisted);
            $this->assertSame($admin, in_array(Video::STATUS_SCHEDULED_RELEASE_DATE, $statuses, true));
            $this->assertSame($showUnlisted, in_array(Video::STATUS_UNLISTED, $statuses, true));
            $this->assertSame($showUnlisted, in_array(Video::STATUS_UNLISTED_BUT_SEARCHABLE, $statuses, true));
            $sql = Video::getSQLByStatus(Video::SORT_TYPE_CHANNELSUGGESTED, $showUnlisted);
            $this->assertStringContainsString("v.status IN ('" . implode("','", $statuses) . "')", $sql);
            foreach (['i', 'd', 'x', 'e', 't', 'r', 'b', 'p', 'c'] as $hiddenStatus) {
                $this->assertStringNotContainsString("'{$hiddenStatus}'", $sql);
            }
        }
    }

    public function testOtherCountStatusesAreUnchanged()
    {
        foreach (['', Video::SORT_TYPE_VIEWABLE, Video::SORT_TYPE_VIEWABLENOTUNLISTED, 'i'] as $status) {
            Video::getTotalVideos($status);
            $sql = ChannelSuggestedState::$sql;
            $this->assertStringNotContainsString('isChannelSuggested', $sql);
            $this->assertStringNotContainsString('v.`order` IS NOT NULL', $sql);
            if ($status === '') {
                $this->assertStringNotContainsString('v.status', $sql);
            } elseif ($status === 'i') {
                $this->assertStringContainsString(" AND v.status = 'i'", $sql);
            } else {
                $this->assertStringContainsString(" AND v.status IN ('a','k','f')", $sql);
            }
        }
    }
}
