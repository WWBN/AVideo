<?php

namespace Tests\Security\SubscribersUsersIdBinding;

use PHPUnit\Framework\TestCase;

// GHSA-6wxw-r2qc-frfw: plugin/API/get.json.php merges the JSON body into $parameters after objects/security.php, so
// users_id arrived as raw text in Subscribe::getAllSubscribes(), which wrote it into the SQL text.
// The real BootGrid and Subscribe classes and the real API::get_api_subscribers() are loaded into this namespace with
// local stubs; sqlDAL records the SQL, the formats and the bound values.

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

function getRowCount()
{
    return 10;
}

function getCurrentPage()
{
    return 1;
}

function object_to_array($value)
{
    return (array) $value;
}

class ObjectYPT
{
    public static $cacheKeys = [];
    public static $cachedLists = [];

    public static function getCache($name, $lifetime = 60)
    {
        self::$cacheKeys[] = $name;
        return self::$cachedLists[$name] ?? null;
    }

    public static function setCache($name, $value)
    {
        return true;
    }

    public static function getCacheGlobal($name, $lifetime = 60)
    {
        self::$cacheKeys[] = $name;
        return null;
    }

    public static function setCacheGlobal($name, $value)
    {
        return true;
    }
}

class User
{
    public static function getExtraSubscribers($users_id)
    {
        return 0;
    }
}

class sqlDAL
{
    public static $calls = [];

    public static function readSql($sql, $formats = '', $values = [], $refreshCache = false)
    {
        self::$calls[] = ['sql' => $sql, 'formats' => $formats, 'values' => $values, 'refresh' => $refreshCache];
        return true;
    }

    public static function fetchAssoc($res)
    {
        return null;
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

class ApiObject
{
    public $error;
    public $message;
    public $response;

    public function __construct($message = 'api not started or not found', $error = true, $response = [])
    {
        $this->error = $error;
        $this->message = $message;
        $this->response = $response;
    }
}

$subscribersBindingRepoRoot = dirname(__DIR__, 2);
$subscribersBindingSource = file_get_contents($subscribersBindingRepoRoot . '/objects/bootGrid.php');
eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^<\?php/', '', $subscribersBindingSource));

$subscribersBindingSource = file_get_contents($subscribersBindingRepoRoot . '/objects/subscribe.php');
eval('namespace ' . __NAMESPACE__ . '; ' . substr($subscribersBindingSource, strpos($subscribersBindingSource, 'class Subscribe extends ObjectYPT')));

$subscribersBindingSource = file_get_contents($subscribersBindingRepoRoot . '/plugin/API/API.php');
$subscribersBindingStart = strpos($subscribersBindingSource, 'private function startResponseObject(');
$subscribersBindingSetup = substr($subscribersBindingSource, $subscribersBindingStart, strpos($subscribersBindingSource, 'private function getToPost(', $subscribersBindingStart) - $subscribersBindingStart);
$subscribersBindingStart = strpos($subscribersBindingSource, 'public function get_api_subscribers(');
$subscribersBindingSource = substr($subscribersBindingSource, $subscribersBindingStart, strpos($subscribersBindingSource, '/**', $subscribersBindingStart) - $subscribersBindingStart);
// Subscribe is already loaded in this namespace
$subscribersBindingSource = preg_replace('/^\s*require_once [^\n]+subscribe\.php\';\s*$/m', '', $subscribersBindingSource);
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class ApiFixture { public static $apiSecret = true;'
    . ' public static function isAPISecretValid() { return self::$apiSecret; }'
    . $subscribersBindingSetup
    . $subscribersBindingSource . '}');
unset($subscribersBindingSetup, $subscribersBindingRepoRoot, $subscribersBindingSource, $subscribersBindingStart);

class SubscribersUsersIdBindingTest extends TestCase
{
    // Text that is not an id. The marker must never be found in the SQL.
    private const NOT_AN_ID = '7 MARKER_TEXT';

    private $savedGet;
    private $savedPost;
    private $savedGlobal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedGlobal = $GLOBALS['global'];
        $GLOBALS['global']['mysqli'] = new class {
            public function real_escape_string($value)
            {
                return addslashes($value);
            }
        };
        $this->savedGet = $_GET;
        $this->savedPost = $_POST;
        $_GET = [];
        $_POST = [];
        sqlDAL::$calls = [];
        ObjectYPT::$cacheKeys = [];
        ObjectYPT::$cachedLists = [];
        ApiFixture::$apiSecret = true;
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->savedGlobal;
        $_GET = $this->savedGet;
        $_POST = $this->savedPost;
        parent::tearDown();
    }

    private function onlyCall()
    {
        $this->assertCount(1, sqlDAL::$calls);
        $call = sqlDAL::$calls[0];
        // sqlDAL refuses a statement whose placeholders, formats and values do not match
        // A question mark inside a quoted BootGrid search literal is not a parameter.
        $statement = preg_replace("/'[^']*'/", "''", $call['sql']);
        $this->assertSame(substr_count($statement, '?'), count($call['values']));
        $this->assertSame(strlen($call['formats']), count($call['values']));
        return $call;
    }

    public function listingProvider()
    {
        return [
            'listing' => ['getAllSubscribes'],
            'filtered total' => ['getTotalSubscribesFiltered'],
            'public total' => ['getTotalSubscribes'],
        ];
    }

    /**
     * @dataProvider listingProvider
     */
    public function testUsersIdIsBoundAsInteger($method)
    {
        foreach ([7, '7', self::NOT_AN_ID] as $users_id) {
            sqlDAL::$calls = [];
            Subscribe::$method($users_id);
            $call = $this->onlyCall();
            $this->assertStringContainsString('AND users_id = ?', $call['sql']);
            $this->assertStringNotContainsString('MARKER_TEXT', $call['sql']);
            $this->assertSame('i', $call['formats']);
            $this->assertSame([7], $call['values']);
        }
    }

    /**
     * @dataProvider listingProvider
     */
    public function testEmptyUsersIdStillCoversEveryChannel($method)
    {
        foreach (['', 0, '0', null] as $users_id) {
            sqlDAL::$calls = [];
            Subscribe::$method($users_id);
            $call = $this->onlyCall();
            $this->assertStringNotContainsString('AND users_id =', $call['sql']);
            $this->assertSame([], $call['values']);
        }
    }

    /**
     * @dataProvider listingProvider
     */
    public function testNonNumericUsersIdDoesNotCoverEveryChannel($method)
    {
        Subscribe::$method('MARKER_TEXT');
        $call = $this->onlyCall();
        $this->assertStringContainsString('AND users_id = ?', $call['sql']);
        $this->assertSame([0], $call['values']);
    }

    public function testListingCacheKeyUsesTheIntegerAndSeparatesInvalidFromEmpty()
    {
        foreach ([7, '7', self::NOT_AN_ID, '', 0, 'MARKER_TEXT'] as $users_id) {
            Subscribe::getAllSubscribes($users_id);
        }
        [$int, $text, $suffix, $empty, $zero, $invalid] = ObjectYPT::$cacheKeys;
        $this->assertSame($int, $text);
        $this->assertSame($int, $suffix);
        $this->assertSame($empty, $zero);
        $this->assertNotSame($empty, $invalid);
        $this->assertStringNotContainsString('MARKER_TEXT', implode(ObjectYPT::$cacheKeys));
    }

    public function testBoundZeroCannotReadAnAllChannelsListCachedBeforeTheUpgrade()
    {
        // Before normalization, getAllSubscribes(0) cached the unfiltered list under this key.
        $legacyKey = 'getAllSubscribes_0_a_1_10_' . md5(json_encode(['sort' => null, 'search' => '']));
        ObjectYPT::$cachedLists[$legacyKey] = [['users_id' => 7]];

        $this->assertSame([], Subscribe::getAllSubscribes('00'));
        $this->assertSame([0], $this->onlyCall()['values']);
    }

    public function testSubscribeFromEmailBindsEmailAndUsersId()
    {
        Subscribe::getSubscribeFromEmail('user@example.com', self::NOT_AN_ID);
        $call = $this->onlyCall();
        $this->assertStringContainsString('email = ? AND users_id = ?', $call['sql']);
        $this->assertStringNotContainsString('MARKER_TEXT', $call['sql']);
        $this->assertSame('si', $call['formats']);
        $this->assertSame(['user@example.com', 7], $call['values']);
    }

    public function testSubscribeFromIdKeepsDistinctStatementsForDistinctPairs()
    {
        // sqlDAL::readSql() caches by md5(sql . implode(values)) during the request
        Subscribe::getSubscribeFromID(1, 23);
        Subscribe::getSubscribeFromID(12, 3);
        Subscribe::getSubscribeFromID(self::NOT_AN_ID, self::NOT_AN_ID);
        $keys = [];
        foreach (sqlDAL::$calls as $call) {
            $keys[] = $call['sql'] . implode($call['values']);
            $this->assertStringNotContainsString('MARKER_TEXT', $call['sql']);
        }
        $this->assertCount(3, array_unique($keys));
    }

    public function testApiListsSubscribersForAPositiveInteger()
    {
        foreach ([7, '7', '007'] as $users_id) {
            sqlDAL::$calls = [];
            $response = (new ApiFixture())->get_api_subscribers(['users_id' => $users_id]);
            $this->assertFalse($response->error);
            $this->assertSame([7], $this->onlyCall()['values']);
        }
    }

    public function testApiRefusesAnythingElseBeforeCacheAndQuery()
    {
        foreach ([null, '', 0, '0', -1, '-1', 1.5, 'MARKER_TEXT', self::NOT_AN_ID, '1,2', [7], ['a' => 7]] as $users_id) {
            $response = (new ApiFixture())->get_api_subscribers(['users_id' => $users_id]);
            $this->assertTrue($response->error, json_encode($users_id));
        }
        $this->assertTrue((new ApiFixture())->get_api_subscribers([])->error);
        $this->assertSame([], ObjectYPT::$cacheKeys);
        $this->assertSame([], sqlDAL::$calls);
    }

    /** @dataProvider nonIntegerProvider */
    public function testApiDoesNotCoerceOtherTypesToAnInteger($value)
    {
        $response = (new ApiFixture())->get_api_subscribers(['users_id' => $value]);
        $this->assertTrue($response->error);
        $this->assertSame([], ObjectYPT::$cacheKeys);
        $this->assertSame([], sqlDAL::$calls);
    }

    public function nonIntegerProvider()
    {
        return [[true], [7.0], ['000'], [(string) PHP_INT_MAX . '0']];
    }

    public function testEmailAndChannelPairsDoNotReuseTheSameDalRead()
    {
        Subscribe::getSubscribeFromEmail('reader@site1', 23);
        Subscribe::getSubscribeFromEmail('reader@site12', 3);
        [$first, $second] = sqlDAL::$calls;
        $this->assertSame($first['sql'] . implode($first['values']), $second['sql'] . implode($second['values']));
        $this->assertTrue($first['refresh']);
        $this->assertTrue($second['refresh']);
    }

    public function testApiCacheKeyUsesTheIntegerAndSeparatesChannelAndSearch()
    {
        $api = new ApiFixture();
        $keys = [];
        foreach ([[7, 'first'], ['7', 'first'], ['007', 'first'], [8, 'first'], [7, 'second']] as [$id, $search]) {
            ObjectYPT::$cacheKeys = [];
            $api->get_api_subscribers(['users_id' => $id, 'searchPhrase' => $search]);
            $keys[] = ObjectYPT::$cacheKeys[0];
        }
        $this->assertSame($keys[0], $keys[1]);
        $this->assertSame($keys[0], $keys[2]);
        $this->assertCount(3, array_unique($keys));
    }

    public function testGridSearchSortAndLimitKeepBindings()
    {
        $_GET = ['search' => ['value' => 'Reader?'], 'columns' => [['data' => 'created']], 'order' => [['column' => 0, 'dir' => 'desc']]];
        foreach ([7, ''] as $id) {
            foreach (['getAllSubscribes', 'getTotalSubscribesFiltered'] as $method) {
                sqlDAL::$calls = [];
                Subscribe::$method($id);
                $call = $this->onlyCall();
                $this->assertStringContainsString('CAST(email AS CHAR', $call['sql']);
                $this->assertStringContainsString('%reader?%', $call['sql']);
                $this->assertSame($id === '' ? '' : 'i', $call['formats']);
                $this->assertSame($id === '' ? [] : [7], $call['values']);
                if ($method === 'getAllSubscribes') {
                    $this->assertMatchesRegularExpression('/ORDER BY\s+created DESC\s+LIMIT 0, 10/', $call['sql']);
                } else {
                    $this->assertStringNotContainsString('LIMIT', $call['sql']);
                }
            }
        }
    }

    public function testApiStillRequiresTheSecret()
    {
        ApiFixture::$apiSecret = false;
        $response = (new ApiFixture())->get_api_subscribers(['users_id' => 7]);
        $this->assertTrue($response->error);
        $this->assertSame([], ObjectYPT::$cacheKeys);
        $this->assertSame([], sqlDAL::$calls);
    }
}
