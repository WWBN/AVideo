<?php

namespace Tests\Unit\VideoManagerListFilters;

use PHPUnit\Framework\TestCase;

/**
 * Video manager "More filters" (objects/videos.json.php -> Video::setManagerListFilters()).
 * Runs the production methods extracted from objects/video.php with a permission stub.
 */
class VideoManagerListFiltersPermissions
{
    public static $canAdminVideos = false;
}

class Permissions
{
    public static function canAdminVideos()
    {
        return VideoManagerListFiltersPermissions::$canAdminVideos;
    }

    public static function canModerateVideos() { return false; }
}

class User
{
    public static function getId() { return 7; }
    public static function getChannelOwner($name) { return ['id' => 7]; }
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
    public static function getAPIInfo() { return ['enabled' => false]; }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return false; }
    public static function getVideoWhereClause() { return ''; }
}

class ManagerFilterQueryCaptured extends \RuntimeException {}

class sqlDAL
{
    public static $queries = [];
    public static $durationRow;
    public static $emptyFirstResult = false;
    public static function readSql($sql)
    {
        self::$queries[] = $sql;
        if (self::$emptyFirstResult) {
            self::$emptyFirstResult = false;
            return false;
        }
        if (self::$durationRow !== null) {
            return strpos($sql, 'SELECT count(v.id)') === 0 ? 'count' : 'rows';
        }
        throw new ManagerFilterQueryCaptured();
    }
    public static function fetchAllAssoc($res) { return $res === false ? [] : [self::$durationRow]; }
    public static function fetchAssoc($res) { return ['total' => empty(self::$durationRow['duration_in_seconds']) ? 1 : 0]; }
    public static function close($res) {}
    public static function writeSql($sql, $formats, $values) { self::$durationRow['duration_in_seconds'] = $values[0]; return true; }
}

function isForKidsSet() { return false; }
function getRowCount() { return 20; }
function TimeLogStart(...$args) { return 'test'; }
function TimeLogEnd(...$args) {}
function resetCurrentPage() {}
function mysqlBeginTransaction() {}
function mysqlCommit() {}
function durationToSeconds($duration) { return 90; }
function _json_decode($value) { return json_decode($value); }
function removeRestrictedVideoMenuURLs($options, $id) { return $options; }

$videoManagerFiltersExtract = function ($source, $signature) {
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Missing production method: ' . $signature);
    }
    $method = '';
    $depth = 0;
    foreach (token_get_all('<?php ' . substr($source, $start)) as $index => $token) {
        if ($index === 0) { continue; }
        $text = is_array($token) ? $token[1] : $token;
        $method .= $text;
        if ($text === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;
        } elseif ($text === '}' && --$depth === 0) {
            return $method;
        }
    }
    throw new \RuntimeException('Unclosed production method: ' . $signature);
};

$videoManagerFiltersSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
$videoManagerFiltersStart = strpos($videoManagerFiltersSource, 'private static $managerListFilters');
$videoManagerFiltersEnd = strpos($videoManagerFiltersSource, 'public static function allowFreePlayWithAdsIsEnabled(', $videoManagerFiltersStart);
if ($videoManagerFiltersStart === false || $videoManagerFiltersEnd === false) {
    throw new \RuntimeException('Video manager filter methods not found in objects/video.php');
}
eval('namespace ' . __NAMESPACE__ . '; class Video { '
    . substr($videoManagerFiltersSource, $videoManagerFiltersStart, $videoManagerFiltersEnd - $videoManagerFiltersStart)
    . '
    const SORT_TYPE_VIEWABLE = "viewable", SORT_TYPE_SUGGESTED = "suggested", SORT_TYPE_PASSWORDPROTECTED = "passwordProtected",
        SORT_TYPE_CHANNELSUGGESTED = "channelSuggested", SORT_TYPE_TRENDING = "trending", SORT_TYPE_VIEWABLENOTUNLISTED = "viewableNotUnlisted",
        SORT_TYPE_PUBLICONLY = "publicOnly", SORT_TYPE_PRIVATEONLY = "privateOnly", STATUS_ACTIVE = "a";
    public static $typeOptions = ["video", "audio", "article", "embed"];
    public static function getBlockedUsersIdsArray() { return []; }
    public static function getVideoQueryFilter() { return ""; }
    public static function getSQLByStatus($status, $showUnlisted) { return $status === "a" ? " AND v.status = \'a\'" : ""; }
    public static function getSQLSort(...$args) { return " ORDER BY v.id LIMIT 20"; }
    public static function getCatSQL() { return empty($_GET["catName"]) ? "" : " AND v.categories_id = 3"; }
    public static function getSearchSQLFromPost() { return empty($_POST["searchPhrase"]) ? "" : " AND v.title LIKE \'%lesson%\'"; }
    public static function applyDateRangeFilter(&$sql) { if (!empty($_REQUEST["dateRange"])) { $sql .= " AND v.created >= \'2026-12-01\'"; } }
    public static function getInfo($row, $statistics = false) { return $row; }
    public static function getVideoPogressPercent(...$args) { return []; }
    public static function clearCache(...$args) {}
    '
    . $videoManagerFiltersExtract($videoManagerFiltersSource, 'public static function getAllVideos($status = ')
    . $videoManagerFiltersExtract($videoManagerFiltersSource, 'public static function getTotalVideos($status = ')
    . $videoManagerFiltersExtract($videoManagerFiltersSource, 'public static function updateDurationInSeconds(')
    . ' }');
unset($videoManagerFiltersSource, $videoManagerFiltersStart, $videoManagerFiltersEnd, $videoManagerFiltersExtract);

class VideoManagerListFiltersTest extends TestCase
{
    private $previousAdvancedCustomUser;

    protected function setUp(): void
    {
        global $advancedCustomUser;
        $this->previousAdvancedCustomUser = $advancedCustomUser ?? null;
        $advancedCustomUser = (object) ['userCanNotChangeUserGroup' => false];
        VideoManagerListFiltersPermissions::$canAdminVideos = false;
        Video::setManagerListFilters([]);
    }

    protected function tearDown(): void
    {
        global $advancedCustomUser;
        $advancedCustomUser = $this->previousAdvancedCustomUser;
        Video::setManagerListFilters([]);
    }

    public function testNoFiltersAddNoSql(): void
    {
        $this->assertSame([], Video::setManagerListFilters(null));
        $this->assertSame('', Video::getManagerListFiltersSQL());
        $this->assertSame([], Video::setManagerListFilters('suggested'));
        $this->assertSame('', Video::getManagerListFiltersSQL());
    }

    public function testUnknownNamesValuesAndArraysAreDropped(): void
    {
        $kept = Video::setManagerListFilters([
            'paid' => 'yes',
            'kids' => 'maybe',
            'views' => ['none'],
            'duration' => "short' OR '1'='1",
            'v.password' => 'yes',
            'share' => '',
        ]);
        $this->assertSame(['paid' => 'yes'], $kept);
        $this->assertSame(' AND v.only_for_paid = 1 ', Video::getManagerListFiltersSQL());
    }

    public function testAutocompleteCanNarrowTheManagerListToOneVideo(): void
    {
        Video::setManagerListFilters(['videoId' => '42', 'paid' => 'yes']);
        $sql = Video::getManagerListFiltersSQL();
        $this->assertStringContainsString(' AND v.id = 42 ', $sql);
        $this->assertStringContainsString(' AND v.only_for_paid = 1 ', $sql);
        foreach (['0', '-1', '4.2', ['42']] as $invalid) {
            $this->assertSame([], Video::setManagerListFilters(['videoId' => $invalid]));
        }
    }

    public function testSuggestedNeedsVideosAdmin(): void
    {
        $this->assertSame([], Video::setManagerListFilters(['suggested' => 'yes']));

        VideoManagerListFiltersPermissions::$canAdminVideos = true;
        $this->assertSame(['suggested' => 'yes'], Video::setManagerListFilters(['suggested' => 'yes']));
        $this->assertSame(' AND v.isSuggested = 1 ', Video::getManagerListFiltersSQL());

        Video::setManagerListFilters(['suggested' => 'no']);
        $this->assertSame(' AND IFNULL(v.isSuggested, 0) = 0 ', Video::getManagerListFiltersSQL());
    }

    public function testOffMeansZeroOrNull(): void
    {
        Video::setManagerListFilters(['download' => 'no', 'share' => 'yes', 'pinned' => 'no', 'kids' => 'yes']);
        $sql = Video::getManagerListFiltersSQL();
        $this->assertStringContainsString('IFNULL(v.can_download, 0) = 0', $sql);
        $this->assertStringContainsString('v.can_share = 1', $sql);
        $this->assertStringContainsString('IFNULL(v.isChannelSuggested, 0) = 0', $sql);
        $this->assertStringContainsString('v.made_for_kids = 1', $sql);
    }

    public function testAudiencePublicAndGroupsIncludeCategoryGroups(): void
    {
        Video::setManagerListFilters(['audience' => 'public']);
        $public = Video::getManagerListFiltersSQL();
        $this->assertStringContainsString('NOT EXISTS (SELECT 1 FROM videos_group_view', $public);
        $this->assertStringContainsString('NOT EXISTS (SELECT 1 FROM categories_has_users_groups', $public);

        Video::setManagerListFilters(['audience' => 'groups']);
        $groups = Video::getManagerListFiltersSQL();
        $this->assertStringNotContainsString('NOT EXISTS', $groups);
        $this->assertStringContainsString(' OR EXISTS (SELECT 1 FROM categories_has_users_groups', $groups);
    }

    public function testSpecificGroupFollowsTheGroupListRule(): void
    {
        global $advancedCustomUser;
        $this->assertSame(['audience' => 7], Video::setManagerListFilters(['audience' => '7']));
        $sql = Video::getManagerListFiltersSQL();
        $this->assertStringContainsString('mfgv.users_groups_id = 7', $sql);
        $this->assertStringContainsString('mfcug.users_groups_id = 7', $sql);

        $this->assertSame([], Video::setManagerListFilters(['audience' => '7 OR 1=1']));
        $this->assertSame([], Video::setManagerListFilters(['audience' => '0']));
        $this->assertSame([], Video::setManagerListFilters(['audience' => '-3']));

        $advancedCustomUser = (object) ['userCanNotChangeUserGroup' => true];
        $this->assertSame([], Video::setManagerListFilters(['audience' => '7']));
        $this->assertSame(['audience' => 'public'], Video::setManagerListFilters(['audience' => 'public']));

        VideoManagerListFiltersPermissions::$canAdminVideos = true;
        $this->assertSame(['audience' => 7], Video::setManagerListFilters(['audience' => '7']));
    }

    public function testDurationViewsAndSeries(): void
    {
        Video::setManagerListFilters(['duration' => 'unknown', 'views' => 'none', 'serie' => 'yes']);
        $sql = Video::getManagerListFiltersSQL();
        $this->assertStringContainsString('(v.duration_in_seconds IS NULL OR v.duration_in_seconds = 0)', $sql);
        $this->assertStringContainsString('v.views_count = 0', $sql);
        $this->assertStringContainsString('v.serie_playlists_id IS NOT NULL', $sql);

        Video::setManagerListFilters(['duration' => 'medium']);
        $this->assertSame(' AND v.duration_in_seconds >= 60 AND v.duration_in_seconds < 1200 ', Video::getManagerListFiltersSQL());
    }

    public function testOnlyTheVideoManagerEndpointTurnsTheFiltersOnAndOff(): void
    {
        $root = dirname(__DIR__, 2);
        $endpoint = file_get_contents($root . '/objects/videos.json.php');
        $set = strpos($endpoint, "Video::setManagerListFilters(@\$_REQUEST['managerFilter'])");
        $list = strpos($endpoint, 'Video::getAllVideos(');
        $total = strpos($endpoint, 'Video::getTotalVideos(');
        $reset = strpos($endpoint, 'Video::setManagerListFilters([])');
        $this->assertNotFalse($set);
        $this->assertTrue($set < $list && $set < $total && $list < $reset && $total < $reset, 'filters must wrap only the list and the total');

        $calls = 0;
        $files = array_merge(glob($root . '/{objects,view}/{,*/}*.php', GLOB_BRACE), glob($root . '/plugin/*/*.php'));
        foreach ($files as $file) {
            // a call passes an argument; "Video::setManagerListFilters()" in a comment does not
            if (preg_match('/setManagerListFilters\((?!\))/', file_get_contents($file))) {
                $calls++;
                $this->assertContains(str_replace('\\', '/', substr($file, strlen($root) + 1)), ['objects/videos.json.php', 'objects/video.php']);
            }
        }
        $this->assertSame(2, $calls);

        $video = file_get_contents($root . '/objects/video.php');
        $this->assertSame(2, substr_count($video, '$sql .= self::getManagerListFiltersSQL();'), 'getAllVideos() and getTotalVideos() must apply the same filters');
    }

    public function testProductionListAndCountCombineManagerAndExistingConditions(): void
    {
        $previous = [$_GET, $_POST, $_REQUEST, $_SESSION ?? [], $GLOBALS['config'] ?? null];
        try {
            $GLOBALS['config'] = new class { public function currentVersionLowerThen($version) { return false; } };
            $_SESSION = $_POST = [];
            $_GET = ['catName' => 'lessons', 'search' => ['value' => 'lesson']];
            $_REQUEST = ['dateRange' => '2026-12-01|2026-12-11'];
            Video::setManagerListFilters(['paid' => 'yes', 'audience' => 'groups', 'duration' => 'medium']);
            $expected = Video::getManagerListFiltersSQL();
            sqlDAL::$queries = [];
            foreach (['getAllVideos', 'getTotalVideos'] as $method) {
                try {
                    if ($method === 'getAllVideos') {
                        Video::getAllVideos('a', true, true, [], false, true, false, false, null, 'video');
                    } else {
                        Video::getTotalVideos('a', true, true, true, false, false, 'video');
                    }
                } catch (ManagerFilterQueryCaptured $e) {
                    // Stop at the database boundary: the complete production query has been built.
                }
            }
            $this->assertCount(2, sqlDAL::$queries);
            foreach (sqlDAL::$queries as $query) {
                foreach ([$expected, "v.status = 'a'", "v.type = 'video'", 'v.categories_id = 3', "v.created >= '2026-12-01'", "v.title LIKE '%lesson%'", "v.users_id = '7'"] as $condition) {
                    $this->assertStringContainsString($condition, $query);
                }
            }
            Video::setManagerListFilters([]);
            try { Video::getAllVideos('', true, true); } catch (ManagerFilterQueryCaptured $e) {}
            $this->assertStringNotContainsString('v.only_for_paid', end(sqlDAL::$queries));
        } finally {
            [$_GET, $_POST, $_REQUEST, $_SESSION, $GLOBALS['config']] = $previous;
        }
    }

    public function testUnknownDurationTotalUsesTheSameSnapshotAsTheRows(): void
    {
        $previous = [$_GET, $_POST, $_REQUEST, $_SESSION ?? [], $GLOBALS['config'] ?? null, get_include_path()];
        $fixtureDir = sys_get_temp_dir() . '/avideo-manager-filter-' . bin2hex(random_bytes(6));
        mkdir($fixtureDir);
        file_put_contents($fixtureDir . '/userGroups.php', '<?php // Isolated dependency; no application bootstrap.');
        try {
            set_include_path($fixtureDir . PATH_SEPARATOR . get_include_path());
            $GLOBALS['config'] = new class { public function currentVersionLowerThen($version) { return false; } };
            $_GET = $_POST = $_SESSION = [];
            $_REQUEST = ['managerFilter' => ['duration' => 'unknown']];
            sqlDAL::$durationRow = ['id' => 81, 'users_id' => 7, 'type' => 'video', 'likes' => 0, 'dislikes' => 0,
                'duration_in_seconds' => null, 'duration' => '00:01:30', 'externalOptions' => '{"privacyInfo":{}}'];
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/videos.json.php');
            $start = strpos($source, '// video manager filters');
            $end = strpos($source, '$seriePlaylists = [];', $start);
            $status = '';
            $showOnlyLoggedUserVideos = $showUnlisted = true;
            $activeUsersOnly = false;
            $timeLogName = 'test';
            $TimeLogLimit = 1;
            eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
            $this->assertCount(1, $videos);
            $this->assertSame(90, $videos[0]['duration_in_seconds'], 'normal duration repair must still run');
            $this->assertSame(count($videos), $total, 'repair during row hydration must not erase the returned row from the total');
            $this->assertSame('', Video::getManagerListFiltersSQL());
        } finally {
            sqlDAL::$durationRow = null;
            [$_GET, $_POST, $_REQUEST, $_SESSION, $GLOBALS['config'], $includePath] = $previous;
            set_include_path($includePath);
            unlink($fixtureDir . '/userGroups.php');
            rmdir($fixtureDir);
        }
    }

    public function testEndpointClearsFiltersEvenWhenAQueryThrows(): void
    {
        $previous = [$_GET, $_POST, $_REQUEST, $_SESSION ?? [], $GLOBALS['config'] ?? null];
        try {
            $GLOBALS['config'] = new class { public function currentVersionLowerThen($version) { return false; } };
            $_GET = $_POST = $_SESSION = [];
            $_REQUEST = ['managerFilter' => ['paid' => 'yes']];
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/videos.json.php');
            $start = strpos($source, '// video manager filters');
            $end = strpos($source, '$seriePlaylists = [];', $start);
            $status = '';
            $showOnlyLoggedUserVideos = $showUnlisted = true;
            $activeUsersOnly = false;
            try {
                eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
                $this->fail('Expected the database fixture exception');
            } catch (ManagerFilterQueryCaptured $e) {
                $this->assertSame('', Video::getManagerListFiltersSQL(), 'a caller catching the exception must not inherit manager filters');
            }
        } finally {
            [$_GET, $_POST, $_REQUEST, $_SESSION, $GLOBALS['config']] = $previous;
        }
    }

    public static function endpointSearches(): array
    {
        return [['lesson'], [['value' => 'lesson']]];
    }

    /** @dataProvider endpointSearches */
    public function testEndpointNormalizesSearchBeforeTheFirstQuery($search): void
    {
        $previous = [$_GET, $_POST, $_REQUEST, $_SESSION ?? [], $GLOBALS['config'] ?? null];
        try {
            $GLOBALS['config'] = new class { public function currentVersionLowerThen($version) { return false; } };
            $_POST = $_REQUEST = $_SESSION = [];
            $_GET = ['search' => $search];
            sqlDAL::$queries = [];
            $source = file_get_contents(dirname(__DIR__, 2) . '/objects/videos.json.php');
            $start = strpos($source, '// video manager filters');
            $end = strpos($source, '$seriePlaylists = [];', $start);
            $status = '';
            $showOnlyLoggedUserVideos = $showUnlisted = true;
            $activeUsersOnly = false;
            try {
                eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
            } catch (ManagerFilterQueryCaptured $e) {
                $this->assertStringContainsString("v.title LIKE '%lesson%'", sqlDAL::$queries[0]);
            }
        } finally {
            [$_GET, $_POST, $_REQUEST, $_SESSION, $GLOBALS['config']] = $previous;
        }
    }

    public function testChannelSearchRetryRetainsTheManagerConditions(): void
    {
        $previous = [$_GET, $_POST, $_REQUEST, $_SESSION ?? [], $GLOBALS['config'] ?? null];
        try {
            $GLOBALS['config'] = new class { public function currentVersionLowerThen($version) { return false; } };
            $_POST = $_REQUEST = $_SESSION = [];
            $_GET = ['search' => 'lesson', 'channelName' => 'channel'];
            Video::setManagerListFilters(['paid' => 'yes', 'duration' => 'short']);
            $expected = Video::getManagerListFiltersSQL();
            sqlDAL::$queries = [];
            sqlDAL::$emptyFirstResult = true;
            try { Video::getAllVideos('', false, true); } catch (ManagerFilterQueryCaptured $e) {}
            $this->assertCount(2, sqlDAL::$queries);
            foreach (sqlDAL::$queries as $query) {
                $this->assertStringContainsString($expected, $query);
            }
        } finally {
            sqlDAL::$emptyFirstResult = false;
            [$_GET, $_POST, $_REQUEST, $_SESSION, $GLOBALS['config']] = $previous;
        }
    }
}
