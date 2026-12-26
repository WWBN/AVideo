<?php

namespace Tests\Security\AffiliationUserSearch;

use PHPUnit\Framework\TestCase;

function canSearchUsers() { return canAdminUsers() || User::$search; }
function canAdminUsers() { return Permissions::canAdminUsers(); }
function isBot() { return false; }
function blockBotPaginatedRequest($current) {}
function xss_esc($value) { return htmlspecialchars($value); }
function _json_encode($value) { return json_encode($value); }
function cleanUpRowFromDatabase($row) { return $row; }

class AVideoPlugin
{
    public static $enabled;
    public static function getDynamicUsersId($group) { return [5, 7, 5]; }
    public static function getObjectDataIfEnabled($name)
    {
        return (object) ['enableAffiliation' => $name === 'CustomizeUser' && self::$enabled];
    }
}

class Permissions
{
    public static $manageUsers = false;
    public static function canAdminUsers() { return self::$manageUsers; }
}

class Video
{
    public static function getCreatorHTML($id) { return 'Creator'; }
}

class sqlDAL
{
    public static $queries;
    public function real_escape_string($value) { return $value; }
    public static function readSql($sql) { self::$queries[] = $sql; return $sql; }
    public static function rowsQuery()
    {
        foreach (self::$queries as $sql) {
            if (str_starts_with($sql, 'SELECT *')) {
                return $sql;
            }
        }
        return '';
    }
    public static function close($res) {}
    public static function fetchAllAssoc($res)
    {
        if (str_contains($res, 'LIMIT 12, 6')) {
            return [];
        }
        return [['id' => 5, 'identification' => 'Channel', 'photo' => 'photo', 'background' => '', 'status' => 'a',
            'email' => 'private@example.test', 'user' => 'login', 'isAdmin' => 0]];
    }
    public static function fetchAssoc($res) { return ['total' => 12]; }
    public static function num_rows($res) { return 12; }
}

// Run the endpoint, pagination helpers and SQL builders without a site bootstrap or a database.
$affiliationRoot = dirname(__DIR__, 2);
$affiliationFunctions = file_get_contents($affiliationRoot . '/objects/functions.php');
preg_match_all('/^function get(?:CurrentPage|RowCount)\(.+?^\}/ms', $affiliationFunctions, $affiliationPagination);
eval('namespace ' . __NAMESPACE__ . '; ' . implode("\n", $affiliationPagination[0]));
unset($affiliationFunctions, $affiliationPagination);
$affiliationSource = file_get_contents($affiliationRoot . '/objects/user.php');
preg_match_all('/    public static function get(?:All|Total)Users(?:FromUsergroup)?\(.+?\n    \}/s', $affiliationSource, $affiliationMethods);
eval('namespace ' . __NAMESPACE__ . '; class User {
    public static $logged, $company, $search;
    public static $is_company_status_ISACOMPANY = 1, $is_company_status_WAITINGAPPROVAL = 2;
    public static function isLogged() { return self::$logged; }
    public static function isACompany() { return self::$company; }
    public static function getUserInfoFromRow($row) { return $row; }
    ' . preg_replace('/require_once[^;]+;/', '', implode("\n", $affiliationMethods[0])) . '
}');
eval('namespace ' . __NAMESPACE__ . '; ' . substr(file_get_contents($affiliationRoot . '/objects/bootGrid.php'), 5));

class AffiliationUserSearchTest extends TestCase
{
    private function lookup($request, $logged = true, $enabled = true, $company = false, $search = false, $query = ['status' => 'i'], $manageUsers = false)
    {
        $saved = [$_GET, $_POST, $_REQUEST, $GLOBALS['global'] ?? null, $GLOBALS['lastCurrent'] ?? null];
        $_GET = $query;
        $_POST = $request + (isset($query['length']) ? [] : ['searchPhrase' => 'channel', 'rowCount' => 200, 'sort' => ['email' => 'DESC']]);
        $_REQUEST = $_POST + $_GET;
        Permissions::$manageUsers = $manageUsers;
        $GLOBALS['global'] = ['systemRootPath' => '', 'mysqli' => new sqlDAL()];
        User::$logged = $logged;
        User::$company = $company;
        User::$search = $search;
        AVideoPlugin::$enabled = $enabled;
        sqlDAL::$queries = [];
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/users.json.php');
        $source = substr($source, strpos($source, '$canAdminUsers ='));
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ' . $source);
            return json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            ob_end_clean();
            [$_GET, $_POST, $_REQUEST, $GLOBALS['global'], $GLOBALS['lastCurrent']] = $saved;
            Permissions::$manageUsers = false;
        }
    }

    public function testLookupUsesTheSamePublicSearchForRowsAndTotal(): void
    {
        foreach ([false, true] as $company) {
            $response = $this->lookup(['isCompany' => (int) $company, 'isAdmin' => 1], company: $company);
            $this->assertCount(1, $response['rows']);
            $this->assertSame(5, $response['rows'][0]['id']);
            $this->assertSame([], array_intersect(['email', 'user', 'isAdmin'], array_keys($response['rows'][0])));
            $this->assertSame(12, $response['total']);
            $this->assertCount(2, sqlDAL::$queries);
            $this->assertMatchesRegularExpression('/ORDER BY\s+name ASC\s+LIMIT 0, 100/', sqlDAL::rowsQuery());
            foreach (sqlDAL::$queries as $sql) {
                $this->assertStringContainsString("status = 'a'", $sql);
                $this->assertStringContainsString($company ? 'is_company = 0 OR is_company IS NULL' : 'is_company = 1', $sql);
                $this->assertStringContainsString('CAST(name AS', $sql);
                $this->assertStringContainsString('CAST(channelName AS', $sql);
                $this->assertDoesNotMatchRegularExpression('/\b(email|user|about|isAdmin)\b/i', $sql);
            }
        }
    }

    public function testOrdinaryListingStillRequiresPermission(): void
    {
        $tab = ['isCompany' => 1, 'affiliation' => 1];
        foreach ([[[], true, true], [['isCompany' => 0], false, true], [['isCompany' => 1], true, false],
            [$tab, false, true], [$tab, true, false], [['affiliation' => 1], true, true]] as $args) {
            $this->assertSame([], $this->lookup(...$args)['rows']);
            $this->assertSame([], sqlDAL::$queries);
        }
        $this->lookup([], search: true);
        foreach (sqlDAL::$queries as $sql) {
            $this->assertStringContainsString("status = 'i'", $sql);
            $this->assertStringContainsString('CAST(email AS', $sql);
        }
    }

    public function testAffiliationTabKeepsPublicFiltersForUsersWhoCanAlsoSearch(): void
    {
        $tab = file_get_contents(dirname(__DIR__, 2) . '/plugin/CustomizeUser/View/tabAffiliation.php');
        foreach ([false, true] as $company) {
            $field = $company ? 'users_id_affiliate' : 'users_id_company';
            $this->assertMatchesRegularExpression("/getUserAutocomplete\(0, '$field', .*'affiliation' => 1/", $tab);
            $request = ['isCompany' => (int) !$company, 'affiliation' => 1, 'isAdmin' => 1];
            $this->lookup($request, company: $company, search: true);
            $this->assertCount(2, sqlDAL::$queries);
            $this->assertMatchesRegularExpression('/ORDER BY\s+name ASC/', sqlDAL::rowsQuery());
            foreach (sqlDAL::$queries as $sql) {
                $this->assertStringContainsString("status = 'a'", $sql);
                $this->assertStringContainsString($company ? 'is_company = 0 OR is_company IS NULL' : 'is_company = 1', $sql);
                $this->assertStringContainsString('CAST(channelName AS', $sql);
                $this->assertDoesNotMatchRegularExpression('/\b(email|user|about|isAdmin)\b/i', $sql);
            }
        }
    }

    public function testUsersManagerGetsTheSameAffiliationPickerButKeepsTheFullManagementGrid(): void
    {
        foreach ([false, true] as $company) {
            $request = ['affiliation' => 1, 'isCompany' => (int) !$company];
            $result = $this->lookup($request, company: $company, query: [], manageUsers: true);
            foreach (sqlDAL::$queries as $sql) {
                $this->assertStringContainsString("status = 'a'", $sql);
                $this->assertStringContainsString($company ? 'is_company = 0 OR is_company IS NULL' : 'is_company = 1', $sql);
                $this->assertStringContainsString('CAST(channelName AS', $sql);
                $this->assertStringNotContainsString('CAST(email AS', $sql);
            }
            $this->assertMatchesRegularExpression('/ORDER BY\s+name ASC/', sqlDAL::rowsQuery());
            $this->assertArrayNotHasKey('email', $result['rows'][0]);
        }
        $grid = $this->lookup([], query: ['isCompany' => 2], manageUsers: true);
        $this->assertArrayHasKey('email', $grid['rows'][0]);
        $this->assertStringContainsString('is_company = 2', sqlDAL::$queries[0]);
        $this->assertStringNotContainsString('status =', sqlDAL::$queries[0]);
    }

    public function testUsersManagerAllIncludesEveryMatchInGeneralAndGroupTabs(): void
    {
        foreach ([[], ['user_groups_id' => 4, 'userGroupShowOnly' => 'permanent'],
            ['user_groups_id' => 4, 'userGroupShowOnly' => 'dynamic'], ['user_groups_id' => 4]] as $tab) {
            $query = $tab + ['status' => 'a', 'start' => '0', 'length' => '-1', 'search' => ['value' => 'channel']];
            $result = $this->lookup([], query: $query, manageUsers: true);
            $this->assertSame(12, $result['total']);
            $this->assertSame(12, $result['rowCount']);
            $this->assertStringContainsString('LIMIT 0, 12', sqlDAL::rowsQuery());
            $mode = $tab['userGroupShowOnly'] ?? '';
            foreach (sqlDAL::$queries as $sql) {
                $this->assertSame($tab && $mode !== 'dynamic', str_contains($sql, 'ug.users_groups_id = 4'));
                $this->assertSame($tab && $mode !== 'permanent', str_contains($sql, "id IN ('5','7')"));
                $this->assertStringContainsString("status = 'a'", $sql);
                $this->assertStringContainsString('CAST(channelName AS', $sql);
            }
            $query['start'] = 25;
            $query['length'] = 25;
            $result = $this->lookup([], query: $query, manageUsers: true);
            $this->assertSame(2, $result['current']);
            $this->assertStringContainsString('LIMIT 25, 25', sqlDAL::rowsQuery());
        }
        foreach ([false, true] as $manageUsers) {
            $result = $this->lookup(['isCompany' => 1, 'affiliation' => 1], query: ['length' => '-1'], manageUsers: $manageUsers);
            $this->assertSame(10, $result['rowCount']);
            $this->assertStringContainsString('LIMIT 0, 10', sqlDAL::rowsQuery());
        }
    }

    public function testStatusPostedByTheUserPickerFiltersRowsAndTotal(): void
    {
        $editor = file_get_contents(dirname(__DIR__, 2) . '/plugin/PredefinedCategory/page/editor.php');
        $this->assertStringContainsString("'categoryOwner', ['status' => 'a'", $editor);
        foreach ([[], ['user_groups_id' => 4, 'userGroupShowOnly' => 'permanent']] as $request) {
            // The shared picker posts its parameters; the users manager sends status in the URL.
            $this->lookup($request + ['status' => 'a'], search: true, query: []);
            $this->assertCount(2, sqlDAL::$queries);
            foreach (sqlDAL::$queries as $sql) {
                $this->assertStringContainsString("status = 'a'", $sql);
            }
            $this->lookup($request + ['status' => 'a'], search: true);
            foreach (sqlDAL::$queries as $sql) {
                $this->assertStringContainsString("status = 'i'", $sql);
            }
            $this->lookup($request, search: true, query: []);
            $this->assertStringNotContainsString('status =', implode(sqlDAL::$queries));
        }
    }

    public function testUserGroupTabsKeepTheTotalOnAnEmptyPage(): void
    {
        $request = ['user_groups_id' => 4, 'userGroupShowOnly' => 'permanent', 'current' => 3, 'rowCount' => 6];
        $response = $this->lookup($request, search: true);
        $this->assertSame([], $response['rows']);
        $this->assertSame(12, $response['total']);
        $this->assertSame(0, $this->lookup($request)['total']);
        $this->assertSame([], sqlDAL::$queries);
    }

    public function testUserGroupTabsCountChannelAndAboutMatches(): void
    {
        $this->lookup(['user_groups_id' => 4, 'userGroupShowOnly' => 'permanent'], search: true);
        $this->assertCount(2, sqlDAL::$queries);
        foreach (sqlDAL::$queries as $sql) {
            $this->assertStringContainsString('ug.users_groups_id = 4', $sql);
            $this->assertStringContainsString('CAST(channelName AS', $sql);
            $this->assertStringContainsString('CAST(about AS', $sql);
        }
    }

    public function testEmptyPageKeepsTheTotalAfterTheLastMatchingUserIsEdited(): void
    {
        $response = $this->lookup(['current' => 3, 'rowCount' => 6], search: true);
        $this->assertStringContainsString('LIMIT 12, 6', sqlDAL::rowsQuery());
        $this->assertSame([], $response['rows']);
        $this->assertSame(12, $response['total']);
    }

    public function testOrdinaryListingCountsTheSameSearchFieldsAsItsRows(): void
    {
        foreach ([[], ['isCompany' => 1]] as $request) {
            $response = $this->lookup($request, search: true);
            $this->assertSame(12, $response['total']);
            $this->assertCount(2, sqlDAL::$queries);
            foreach (['name', 'email', 'user', 'channelName', 'about'] as $field) {
                foreach (sqlDAL::$queries as $sql) {
                    $this->assertStringContainsString("CAST({$field} AS", $sql);
                }
            }
        }
    }
}
