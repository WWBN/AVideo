<?php

namespace Tests\Security\CommentListingSortAllowlist;

use PHPUnit\Framework\TestCase;

// GHSA-84wr-2m6x-ccf9: Comment::getMyPostedComments() and Comment::getCommentsOnMyVideos() (objects/myComments.json.php,
// any logged-in user) joined the users table and passed no sort allowlist to BootGrid::getSqlFromPost(), so a
// sort key naming a users column (u.email, u.password, u.recoverPass, ...) became the ORDER BY of the listing.
// The real BootGrid and Comment classes are loaded into this namespace with local stubs; sqlDAL records the SQL.

class AVideoLog
{
    public static $SECURITY = 'security';
}

function _error_log($message, $level = '')
{
    return true;
}

function xss_esc($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function _empty($value)
{
    return empty($value) || (is_string($value) && in_array(strtolower($value), ['false', 'null', '0'], true));
}

function getRowCount()
{
    return 10;
}

function getCurrentPage()
{
    return 1;
}

class User
{
    public static $usersId = 5;
    public static $isAdmin = false;

    public static function isLogged()
    {
        return !empty(self::$usersId);
    }

    public static function getId()
    {
        return self::$usersId;
    }

    public static function isAdmin()
    {
        return self::$isAdmin;
    }
}

class Permissions
{
    public static function canAdminComment()
    {
        return false;
    }
}

class sqlDAL
{
    public static $queries = [];

    public static function readSql($sql, $format = '', $values = [], $refreshCache = false)
    {
        self::$queries[] = $sql;
        return true;
    }

    public static function fetchAllAssoc($res)
    {
        return [];
    }

    public static function num_rows($res)
    {
        return 0;
    }

    public static function close($res)
    {
        return true;
    }
}

$commentSortRepoRoot = dirname(__DIR__, 2);
$commentSortBootGridSource = file_get_contents($commentSortRepoRoot . '/objects/bootGrid.php');
eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^<\?php/', '', $commentSortBootGridSource));

$commentSortClassSource = file_get_contents($commentSortRepoRoot . '/objects/comment.php');
$commentSortClassSource = substr($commentSortClassSource, strpos($commentSortClassSource, 'class Comment {'));
eval('namespace ' . __NAMESPACE__ . '; ' . $commentSortClassSource);
unset($commentSortRepoRoot, $commentSortBootGridSource, $commentSortClassSource);

class CommentListingSortAllowlistTest extends TestCase
{
    private $savedGet;
    private $savedPost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedGet = $_GET;
        $this->savedPost = $_POST;
        $_GET = [];
        $_POST = [];
        sqlDAL::$queries = [];
        User::$usersId = 5;
        User::$isAdmin = false;
    }

    protected function tearDown(): void
    {
        $_GET = $this->savedGet;
        $_POST = $this->savedPost;
        parent::tearDown();
    }

    public function listingProvider()
    {
        return [
            'comments I posted' => ['getMyPostedComments', false],
            'comments on my videos' => ['getCommentsOnMyVideos', false],
            'all comments (admin)' => ['getAllPostedComments', true],
        ];
    }

    public function usersColumnProvider()
    {
        $rows = [];
        foreach ($this->listingProvider() as $label => $listing) {
            foreach (['u.email', 'u.password', 'u.recoverPass', 'u.isAdmin', 'email', 'v.users_id'] as $key) {
                $rows[$label . ' / ' . $key] = [$listing[0], $listing[1], $key];
            }
        }
        return $rows;
    }

    private function runListing($method, $asAdmin)
    {
        User::$isAdmin = $asAdmin;
        Comment::$method(false);
        $this->assertCount(1, sqlDAL::$queries, 'listing must run exactly one query');
        return sqlDAL::$queries[0];
    }

    /**
     * @dataProvider usersColumnProvider
     */
    public function testSortKeyOutsideTheAllowlistNeverReachesOrderBy($method, $asAdmin, $key)
    {
        $_POST['sort'] = [$key => 'ASC'];

        $sql = $this->runListing($method, $asAdmin);

        $this->assertStringNotContainsString('ORDER BY', $sql);
    }

    /**
     * @dataProvider usersColumnProvider
     */
    public function testDataTablesSortKeyOutsideTheAllowlistNeverReachesOrderBy($method, $asAdmin, $key)
    {
        $_GET['columns'][0]['data'] = $key;
        $_GET['order'][0]['column'] = '0';
        $_GET['order'][0]['dir'] = 'desc';

        $sql = $this->runListing($method, $asAdmin);

        $this->assertStringNotContainsString('ORDER BY', $sql);
    }

    /**
     * @dataProvider listingProvider
     */
    public function testDefaultSortOfTheMyCommentsEndpointIsKept($method, $asAdmin)
    {
        // objects/myComments.json.php and myComments.download.php set sort[id]=DESC
        $_POST['sort'] = ['id' => 'DESC'];

        $sql = $this->runListing($method, $asAdmin);

        $this->assertStringContainsString(' ORDER BY  id DESC ', $sql);
        $this->assertStringContainsString(' LIMIT 0, 10 ', $sql);
    }

    /**
     * @dataProvider listingProvider
     */
    public function testAllowedSortKeysAreKeptAndOthersDropped($method, $asAdmin)
    {
        $_POST['sort'] = ['created' => 'DESC', 'u.email' => 'ASC', 'likes' => 'desc', 'u.name' => 'asc'];

        $sql = $this->runListing($method, $asAdmin);

        $this->assertStringContainsString(' ORDER BY  created DESC , likes DESC , u.name ASC ', $sql);
        $this->assertStringNotContainsString('email', substr($sql, strpos($sql, 'ORDER BY')));
    }

    public function testVideoCommentListingKeepsTheSameAllowlist()
    {
        $_POST['sort'] = ['u.password' => 'ASC'];
        Comment::getAllComments(7);
        $this->assertStringNotContainsString('ORDER BY', sqlDAL::$queries[0]);

        sqlDAL::$queries = [];
        $_POST['sort'] = ['c.created' => 'DESC'];
        Comment::getAllComments(7);
        $this->assertStringContainsString(' ORDER BY  c.created DESC ', sqlDAL::$queries[0]);
    }

    public function testSharedAllowlistMatchesThePreviousSiblingList()
    {
        $this->assertSame(
            ['id', 'c.id', 'name', 'u.name', 'user', 'u.user', 'created', 'c.created', 'likes', 'dislikes'],
            Comment::SORT_COLUMNS
        );
    }
}
