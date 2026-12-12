<?php

namespace Tests\Security\YPTWalletPublicSort;

use PHPUnit\Framework\TestCase;

// Run the real wallet methods and BootGrid query builder with an isolated database stub.
class PluginAbstract
{
}

function xss_esc($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function getRowCount()
{
    return 10;
}

function getCurrentPage()
{
    return 2;
}

function cleanUpRowFromDatabase($row)
{
    return $row;
}

class User
{
    public static function getNameIdentificationById($id)
    {
        return 'recipient@example.test';
    }

    public static function getBackground($id)
    {
        return 'background.jpg';
    }

    public static function getPhoto($id)
    {
        return 'photo.jpg';
    }
}

class WalletSortResult
{
    private $rows = [[
        'id' => 7, 'user_id' => 7, 'user' => 'recipient', 'name' => '',
        'email' => 'recipient@example.test', 'balance' => 25, 'about' => 'About',
    ]];

    public function fetch_assoc()
    {
        return array_shift($this->rows);
    }
}

class WalletSortDatabase
{
    public $queries = [];

    public function query($sql)
    {
        $this->queries[] = $sql;
        return new WalletSortResult();
    }

    public function real_escape_string($text)
    {
        return addslashes($text);
    }
}

$walletSortRepoRoot = dirname(__DIR__, 2);
$walletSortBootGridSource = file_get_contents($walletSortRepoRoot . '/objects/bootGrid.php');
eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^<\?php/', '', $walletSortBootGridSource));
$walletSortClassSource = file_get_contents($walletSortRepoRoot . '/plugin/YPTWallet/YPTWallet.php');
$walletSortClassSource = substr($walletSortClassSource, strpos($walletSortClassSource, 'class YPTWallet extends'));
eval('namespace ' . __NAMESPACE__ . '; ' . $walletSortClassSource);
unset($walletSortRepoRoot, $walletSortBootGridSource, $walletSortClassSource);

class YPTWalletPublicSortTest extends TestCase
{
    private $savedGet;
    private $savedPost;
    private $savedGlobal;
    private $database;
    private $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        global $global;
        $this->savedGet = $_GET;
        $this->savedPost = $_POST;
        $this->savedGlobal = $global;
        $_GET = [];
        $_POST = [];
        $this->database = new WalletSortDatabase();
        $global = ['mysqli' => $this->database];
        $this->wallet = new YPTWallet();
    }

    protected function tearDown(): void
    {
        global $global;
        $_GET = $this->savedGet;
        $_POST = $this->savedPost;
        $global = $this->savedGlobal;
        parent::tearDown();
    }

    public function privateSortProvider()
    {
        $cases = [];
        foreach (['email', 'u.email', 'balance'] as $key) {
            foreach (['ASC', 'DESC'] as $direction) {
                $cases[$key . ' ' . $direction] = [$key, $direction];
            }
        }
        return $cases;
    }

    private function query()
    {
        $this->assertCount(1, $this->database->queries);
        return $this->database->queries[0];
    }

    /** @dataProvider privateSortProvider */
    public function testPublicListingIgnoresPrivateSortKeys($key, $direction)
    {
        $_POST['sort'] = [$key => $direction];
        $rows = $this->wallet->getAllUsersPublicFields();

        $this->assertStringNotContainsString('ORDER BY', $this->query());
        $this->assertStringContainsString(' LIMIT 10, 10 ', $this->database->queries[0]);
        $this->assertSame([
            'id' => 7, 'user_id' => 7, 'user' => 'recipient',
            'identification' => 'recipient@example.test',
            'background' => 'background.jpg', 'photo' => 'photo.jpg',
        ], $rows[0]);
    }

    /** @dataProvider privateSortProvider */
    public function testPublicListingAlsoIgnoresDataTablesPrivateSortKeys($key, $direction)
    {
        $_GET['columns'][0]['data'] = $key;
        $_GET['order'][0] = ['column' => 0, 'dir' => strtolower($direction)];
        $this->wallet->getAllUsersPublicFields();

        $this->assertStringNotContainsString('ORDER BY', $this->query());
    }

    /** @dataProvider privateSortProvider */
    public function testDefaultAdminListingStillAcceptsPrivateSortKeys($key, $direction)
    {
        $_POST['sort'] = [$key => $direction];
        $rows = $this->wallet->getAllUsers();

        $this->assertStringContainsString(' ORDER BY  ' . $key . ' ' . $direction . ' ', $this->query());
        $this->assertSame('recipient@example.test', $rows[0]['email']);
        $this->assertSame(25, $rows[0]['balance']);
    }

    public function testOtherSortKeysRemainAllowedAndPrivateKeysAreDroppedFromMixedSort()
    {
        $keys = ['id', 'u.id', 'user_id', 'name', 'u.name', 'user', 'u.user', 'status', 'u.status'];
        $_POST['sort'] = array_fill_keys(array_merge($keys, ['email', 'u.email', 'balance']), 'ASC');
        $this->wallet->getAllUsersPublicFields();

        $expected = ' ORDER BY ' . implode(',', array_map(fn($key) => ' ' . $key . ' ASC ', $keys));
        $this->assertStringContainsString($expected . ' LIMIT 10, 10 ', $this->query());
    }

    public function testPublicRecipientLookupKeepsEmailSearch()
    {
        $_POST['searchPhrase'] = 'recipient@example.test';
        $_POST['sort'] = ['email' => 'ASC'];
        $this->wallet->getAllUsersPublicFields();
        $sql = $this->query();

        // Assert the real query's search predicates; the stub does not evaluate SQL.
        foreach (['name', 'email', 'user'] as $field) {
            $this->assertStringContainsString(
                'CAST(' . $field . " AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci LIKE _utf8mb4 '%recipient@example.test%'",
                $sql
            );
        }
        $this->assertStringNotContainsString('ORDER BY', $sql);
    }

    public function testActiveOnlyAndExplicitDefaultOptionStayCompatible()
    {
        $_POST['sort'] = ['balance' => 'DESC'];
        $this->wallet->getAllUsers(false, false);
        $sql = $this->query();
        $this->assertStringNotContainsString("AND status = 'a'", $sql);
        $this->assertStringContainsString(' ORDER BY  balance DESC ', $sql);

        $this->database->queries = [];
        $this->wallet->getAllUsersPublicFields(false);
        $sql = $this->query();
        $this->assertStringNotContainsString("AND status = 'a'", $sql);
        $this->assertStringNotContainsString('ORDER BY', $sql);

        $this->database->queries = [];
        $this->wallet->getAllUsers(true, true);
        $sql = $this->query();
        $this->assertStringContainsString("AND status = 'a'", $sql);
        $this->assertStringNotContainsString('ORDER BY', $sql);
    }
}
