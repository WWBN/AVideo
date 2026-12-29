<?php

namespace Tests\Unit\YPTWalletNano;

use PHPUnit\Framework\TestCase;

function __($text)
{
    return $text;
}

function _error_log($message, $level = '')
{
    Fixture::$logs[] = $message;
}

function _session_start()
{
}

class AVideoLog
{
    public static $ERROR = 'error';
    public static $WARNING = 'warning';
}

class Fixture
{
    const ACCOUNT = 'nano_1111111111111111111111111111111111111111111111111111hifc8npp';
    const OTHER_ACCOUNT = 'nano_3333333333333333333333333333333333333333333333333333hifc8npp';

    public static $settings;
    public static $rows = [];
    public static $processed = [];
    public static $credits = [];
    public static $logs = [];
    public static $calls = [];
    public static $rate = 5.0;
    /** Blocks the fake node knows: hash => [raw, unix time, confirmed, to account, pocketed]. */
    public static $blocks = [];
    public static $nodeError = false;
    /** A busy account: every history page holds 200 unrelated receives, each page one minute older. */
    public static $busyHistory = false;

    public static function reset()
    {
        self::$settings = (object) ['NanoReceivingAccount' => self::ACCOUNT, 'NanoRPCURL' => '', 'NanoQuoteMinutes' => 30,
            'NanoMarginPercent' => 0, 'currency' => 'USD'];
        self::$rows = self::$processed = self::$credits = self::$logs = self::$calls = self::$blocks = [];
        self::$rate = 5.0;
        self::$nodeError = self::$busyHistory = false;
        $_SESSION = [];
    }

    /** A stored quote row, as createQuote() saves it, made $age seconds ago. */
    public static function quote($raw, $age, $usersId = 7, $value = 10, $status = 'pending')
    {
        $id = count(self::$rows) + 1;
        $created = time() - $age;
        self::$rows[$id] = ['id' => $id, 'users_id' => $usersId, 'wallet_id' => 100 + $usersId, 'value' => 0,
            'status' => $status, 'type' => 'nanoQuote', 'information' => $raw, 'created' => date('Y-m-d H:i:s', $created),
            'json_data' => json_encode(['account' => self::ACCOUNT, 'raw' => $raw, 'value' => $value, 'currency' => 'USD',
                'margin' => 0, 'minutes' => 30, 'created' => $created])];
        return $id;
    }

    public static function send($hash, $raw, $time, $pocketed = false, $confirmed = true, $to = self::ACCOUNT)
    {
        self::$blocks[$hash] = compact('raw', 'time', 'pocketed', 'confirmed', 'to');
    }

    /** Answers like a Nano node for the blocks in $blocks. */
    public static function node($action, array $params)
    {
        self::$calls[] = $action;
        if (self::$nodeError) {
            throw new \RuntimeException('Nano node did not answer ' . $action);
        }
        switch ($action) {
            case 'validate_account_number':
                return ['valid' => '1'];
            case 'receivable':
                $blocks = [];
                foreach (self::$blocks as $hash => $b) {
                    // `threshold` keeps blocks of at least that many raw (integers as strings).
                    $atLeast = strlen($b['raw']) !== strlen($params['threshold'])
                        ? strlen($b['raw']) > strlen($params['threshold'])
                        : strcmp($b['raw'], $params['threshold']) >= 0;
                    if (!$b['pocketed'] && $b['to'] === $params['account'] && $atLeast) {
                        $blocks[$hash] = ['amount' => $b['raw'], 'source' => 'nano_sender'];
                    }
                }
                return ['blocks' => $blocks];
            case 'account_history':
                if (self::$busyHistory) {
                    $page = isset($params['head']) ? intval(substr($params['head'], 4)) : 0;
                    $entry = ['type' => 'state', 'subtype' => 'receive', 'amount' => '1', 'link' => str_repeat('B', 64),
                        'local_timestamp' => (string) (time() - ($page + 1) * 60)];
                    return ['history' => array_fill(0, 200, $entry), 'previous' => 'PAGE' . ($page + 1)];
                }
                $history = [];
                foreach (array_reverse(self::$blocks, true) as $hash => $b) {
                    if ($b['pocketed'] && $b['to'] === $params['account']) {
                        $history[] = ['type' => 'state', 'subtype' => 'receive', 'amount' => $b['raw'], 'link' => $hash,
                            'local_timestamp' => (string) ($b['time'] + 5)];
                    }
                }
                return ['history' => $history];
            case 'blocks_info':
                $blocks = [];
                foreach ($params['hashes'] as $hash) {
                    if (isset(self::$blocks[$hash])) {
                        $b = self::$blocks[$hash];
                        $blocks[$hash] = ['confirmed' => $b['confirmed'] ? 'true' : 'false', 'subtype' => 'send', 'amount' => $b['raw'],
                            'local_timestamp' => (string) $b['time'], 'contents' => ['link_as_account' => $b['to']]];
                    }
                }
                return ['blocks' => $blocks];
        }
        throw new \RuntimeException("unexpected {$action}");
    }
}

class Wallet
{
    private $usersId;

    public function __construct($usersId)
    {
        $this->usersId = $usersId;
    }

    public function getId()
    {
        return 100 + $this->usersId;
    }

    public function getBalance()
    {
        return 0;
    }
}

class WalletPlugin
{
    public function getOrCreateWallet($usersId)
    {
        return new Wallet($usersId);
    }

    /** Same contract as YPTWallet::processPaymentOnce(): once per provider + payment id, for every wallet. */
    public function processPaymentOnce($provider, $paymentIds, $usersId, callable $process)
    {
        $key = $provider . ':' . $paymentIds[0];
        if (isset(Fixture::$processed[$key])) {
            return true;
        }
        if ($process() !== true) {
            throw new \RuntimeException('Payment processing failed');
        }
        Fixture::$processed[$key] = true;
        return true;
    }

    public function addBalance($usersId, $value, $description = '', $json = '{}')
    {
        Fixture::$credits[] = ['users_id' => $usersId, 'value' => $value, 'json' => json_decode($json, true)];
    }
}

class AVideoPlugin
{
    public static function getObjectData($name)
    {
        return Fixture::$settings;
    }

    public static function loadPlugin($name)
    {
        return new WalletPlugin();
    }
}

class YPTWallet
{
    public static function formatCurrency($value)
    {
        return '$' . number_format($value, 2);
    }

    public static function exchange($value)
    {
        return $value;
    }
}

class WalletLog
{
    private $id;

    public static function addLog($walletId, $value, $balance, $description, $json, $status, $type, $information)
    {
        $id = count(Fixture::$rows) + 1;
        Fixture::$rows[$id] = ['id' => $id, 'users_id' => $walletId - 100, 'wallet_id' => $walletId, 'value' => $value,
            'status' => $status, 'type' => $type, 'information' => $information, 'created' => date('Y-m-d H:i:s'),
            'json_data' => $json];
        return $id;
    }

    public function __construct($id)
    {
        $this->id = $id;
    }

    public function getJson_data()
    {
        return Fixture::$rows[$this->id]['json_data'];
    }

    public function setJson_data($json)
    {
        Fixture::$rows[$this->id]['json_data'] = $json;
    }

    public function setStatus($status)
    {
        Fixture::$rows[$this->id]['status'] = $status;
    }

    public function save()
    {
        return $this->id;
    }
}

/** Answers the few queries YPTWalletNano makes from Fixture::$rows. */
class sqlDAL
{
    public static function readSql($sql, $formats, $values, $refresh = false)
    {
        if (strpos($sql, 'GET_LOCK') !== false || strpos($sql, 'RELEASE_LOCK') !== false) {
            return new \ArrayObject([['l' => 1]]);
        }
        $rows = array_values(array_filter(Fixture::$rows, function ($row) {
            return $row['type'] === 'nanoQuote';
        }));
        if (strpos($sql, 'l.id = ?') !== false) {
            $rows = array_values(array_filter($rows, function ($row) use ($values) {
                return $row['id'] === $values[0] && $row['users_id'] === $values[1];
            }));
        } elseif (strpos($sql, "l.status = 'pending'") !== false) {
            $rows = array_values(array_filter($rows, function ($row) use ($values) {
                return $row['users_id'] === $values[0] && $row['status'] === 'pending';
            }));
            usort($rows, function ($a, $b) {
                return $b['id'] - $a['id'];
            });
        } elseif (strpos($sql, 'created >= ?') !== false) {
            $rows = array_values(array_filter($rows, function ($row) use ($values) {
                return $row['created'] >= $values[1];
            }));
        }
        // A real result is an object even when it has no rows.
        return new \ArrayObject($rows);
    }

    public static function fetchAssoc($res)
    {
        return $res->getArrayCopy()[0] ?? null;
    }

    public static function fetchAllAssoc($res)
    {
        return $res->getArrayCopy();
    }

    public static function close($res)
    {
    }
}

$nanoCode = file_get_contents(\APP_ROOT . '/plugin/YPTWallet/plugins/YPTWalletNano/YPTWalletNano.php');
$nanoCode = preg_replace('/^<\?php\s*global \$global;\s*require_once[^\n]*\n/', '', $nanoCode);
$nanoCode = str_replace('class YPTWalletNano extends YPTWalletPlugin', 'class YPTWalletNano', $nanoCode);
eval('namespace ' . __NAMESPACE__ . '; use RuntimeException; use InvalidArgumentException; use stdClass; ' . $nanoCode);

/** The plugin with the network replaced by the fake node and a fixed rate. */
class TestNano extends YPTWalletNano
{
    public static function rpc($action, array $params, $rpcUrl = null)
    {
        return Fixture::node($action, $params);
    }

    public static function rate($currency)
    {
        return Fixture::$rate;
    }
}

class YPTWalletNanoTest extends TestCase
{
    protected function setUp(): void
    {
        Fixture::reset();
    }

    private function hash($n)
    {
        return str_pad(strtoupper(dechex($n)), 64, 'A', STR_PAD_LEFT);
    }

    private function status($id)
    {
        return Fixture::$rows[$id]['status'];
    }

    public function testQuoteAmountsHaveSixDecimalsAndRejectImpossibleAmounts()
    {
        $this->assertSame(Fixture::ACCOUNT, TestNano::settings()['account']);
        $raw = TestNano::quoteRaw(1.2345, 7);
        $this->assertSame('1235007' . str_repeat('0', 24), $raw);
        $this->assertSame('1.235007', TestNano::rawToXno($raw));
        $this->expectException(\InvalidArgumentException::class);
        TestNano::quoteRaw(1e13, 7);
    }

    public function testRpcSettingIsLockedWhenAdvancedConfigurationsAreDisabled()
    {
        require_once \APP_ROOT . '/objects/dangerousConfigurations.php';
        $this->assertTrue(\isDangerousConfigKey('YPTWallet', 'NanoRPCURL'));
    }

    public function testStoredNodeIsUsedAndEmptyMeansTheDefault()
    {
        // The lock keeps the stored URL; it is used like every other locked setting.
        Fixture::$settings->NanoRPCURL = ' https://node.example/rpc ';
        $this->assertSame('https://node.example/rpc', TestNano::settings()['rpc']);
        Fixture::$settings->NanoRPCURL = '';
        $this->assertSame(TestNano::DEFAULT_RPC, TestNano::settings()['rpc']);
    }

    public function testSendInsideTheWindowCreditsOnce()
    {
        $raw = TestNano::quoteRaw(50, 42);
        $id = Fixture::quote($raw, 600);
        Fixture::send($this->hash(1), $raw, time() - 300);

        $this->assertSame('paid', TestNano::check(TestNano::getQuote($id, 7), 7));
        $this->assertSame('paid', TestNano::check(TestNano::getQuote($id, 7), 7));
        $this->assertCount(1, Fixture::$credits);
        $this->assertSame(7, Fixture::$credits[0]['users_id']);
        $this->assertSame('success', $this->status($id));
    }

    public function testAlreadyPocketedSendIsFound()
    {
        $raw = TestNano::quoteRaw(50, 43);
        $id = Fixture::quote($raw, 600);
        Fixture::send($this->hash(2), $raw, time() - 300, true);

        $this->assertSame('paid', TestNano::check(TestNano::getQuote($id, 7), 7));
        $this->assertCount(1, Fixture::$credits);
    }

    public function testSendAfterThePaymentWindowIsNotCreditedAtTheOldRate()
    {
        $raw = TestNano::quoteRaw(50, 44);
        // Shown for 30 minutes six days ago; the buyer pays now.
        $id = Fixture::quote($raw, 6 * 86400);
        Fixture::send($this->hash(3), $raw, time() - 60);

        $this->assertSame('canceled', TestNano::check(TestNano::getQuote($id, 7), 7));
        $this->assertSame([], Fixture::$credits);
        $this->assertSame('canceled', $this->status($id));
    }

    public function testSendInTheGracePeriodCounts()
    {
        $raw = TestNano::quoteRaw(50, 45);
        $id = Fixture::quote($raw, 3 * 3600);
        // 40 minutes after the quote: 10 minutes after it stopped being shown, inside the 15-minute grace.
        Fixture::send($this->hash(4), $raw, time() - 3 * 3600 + 40 * 60);

        $this->assertSame('paid', TestNano::check(TestNano::getQuote($id, 7), 7));
    }

    public function testExpiredQuoteWaitsForTheGracePeriodThenCloses()
    {
        $expired = Fixture::quote(TestNano::quoteRaw(50, 46), 35 * 60);
        $this->assertSame('expired', TestNano::check(TestNano::getQuote($expired, 7), 7));
        $this->assertSame('pending', $this->status($expired));

        $over = Fixture::quote(TestNano::quoteRaw(50, 47), 60 * 60);
        $this->assertSame('canceled', TestNano::check(TestNano::getQuote($over, 7), 7));
    }

    public function testRefusesUnconfirmedOrMisdirectedSends()
    {
        $raw = TestNano::quoteRaw(50, 48);
        $id = Fixture::quote($raw, 600);
        Fixture::send($this->hash(5), $raw, time() - 300, false, false);
        Fixture::send($this->hash(6), $raw, time() - 300, false, true, Fixture::OTHER_ACCOUNT);
        Fixture::send($this->hash(7), TestNano::quoteRaw(50, 49), time() - 300);

        $this->assertSame('waiting', TestNano::check(TestNano::getQuote($id, 7), 7));
        $this->assertSame([], Fixture::$credits);
    }

    public function testNodeErrorKeepsTheQuoteOpenButNotForever()
    {
        Fixture::$nodeError = true;
        $recent = Fixture::quote(TestNano::quoteRaw(50, 50), 2 * 86400);
        try {
            TestNano::check(TestNano::getQuote($recent, 7), 7);
            $this->fail('A node error must not decide the quote');
        } catch (\RuntimeException $e) {
            $this->assertSame('pending', $this->status($recent));
        }

        $old = Fixture::quote(TestNano::quoteRaw(50, 51), 8 * 86400);
        $this->assertSame('canceled', TestNano::check(TestNano::getQuote($old, 7), 7));
    }

    public function testNewTopUpReusesTheOpenQuoteAndOpenQuotesAreLimited()
    {
        $first = TestNano::createQuote(7, '10');
        $this->assertSame($first, TestNano::createQuote(7, '10.00'));
        TestNano::createQuote(7, '20');
        TestNano::createQuote(7, '50');
        try {
            TestNano::createQuote(7, '100');
            $this->fail('A fourth open quote must be refused');
        } catch (YPTWalletNanoUserError $e) {
            $this->assertStringContainsString('open Nano payments', $e->getMessage());
        }
        // Another user is not affected.
        $this->assertNotSame($first, TestNano::createQuote(8, '10'));
    }

    public function testInvalidAmountsAreUserErrors()
    {
        foreach (['0', '-5', 'abc', '1e400'] as $value) {
            try {
                TestNano::createQuote(7, $value);
                $this->fail("{$value} must be refused");
            } catch (YPTWalletNanoUserError $e) {
                $this->assertSame('Invalid amount', $e->getMessage());
            }
        }
        Fixture::$rate = 1e9;
        $this->expectException(YPTWalletNanoUserError::class);
        TestNano::createQuote(7, '1000');
    }

    public function testNodeErrorsAreNotShownToTheBuyer()
    {
        Fixture::$nodeError = true;
        try {
            TestNano::createQuote(7, '10');
            $this->fail('The node error must be thrown');
        } catch (\RuntimeException $e) {
            $this->assertNotInstanceOf(YPTWalletNanoUserError::class, $e);
        }
    }

    public function testAmountStaysReservedForAWeekAfterTheQuoteClosed()
    {
        $xno = 50;
        // Closed a few hours ago: a late send of these amounts must not fund a newer quote.
        for ($tag = 1; $tag <= 999; $tag++) {
            Fixture::quote(TestNano::quoteRaw($xno, $tag), 3 * 3600, 7, 10, 'canceled');
        }
        $this->assertNull(TestNano::freeAmount($xno));
        $this->assertNotNull(TestNano::freeAmount(51));

        Fixture::$rows = [];
        for ($tag = 1; $tag <= 999; $tag++) {
            Fixture::quote(TestNano::quoteRaw($xno, $tag), 9 * 86400, 7, 10, 'canceled');
        }
        $this->assertNotNull(TestNano::freeAmount($xno));
    }

    public function testLateSendOfAClosedQuoteAmountCreditsNobody()
    {
        $raw = TestNano::quoteRaw(50, 60);
        $closed = Fixture::quote($raw, 3 * 3600, 7, 10, 'canceled');
        $this->assertNotSame($raw, TestNano::freeAmount(50));
        Fixture::send($this->hash(9), $raw, time() - 60);

        $this->assertSame('canceled', TestNano::check(TestNano::getQuote($closed, 7), 7));
        $this->assertSame([], Fixture::$credits);
    }

    public function testReconcileStopsAtTheFirstNodeFailure()
    {
        for ($i = 0; $i < 5; $i++) {
            Fixture::quote(TestNano::quoteRaw(50, 200 + $i), 600 + $i);
        }
        Fixture::$nodeError = true;
        TestNano::reconcileUser(7);

        // The page waits for the node once, not once per open quote.
        $this->assertSame(['receivable'], Fixture::$calls);
    }

    public function testOneQuoteWithTooMuchHistoryDoesNotStopTheOthers()
    {
        Fixture::$busyHistory = true;
        // More than 25 history pages since the oldest quote; one page since the newest.
        $old = Fixture::quote(TestNano::quoteRaw(50, 300), 2 * 3600);
        Fixture::quote(TestNano::quoteRaw(50, 301), 30);
        TestNano::reconcileUser(7);

        $this->assertSame(2, count(array_keys(Fixture::$calls, 'receivable')));
        $this->assertSame('pending', $this->status($old));
    }

    public function testReconcileChecksTheOldestQuotesAndSharesNodeAnswers()
    {
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = Fixture::quote(TestNano::quoteRaw(50, 100 + $i), 2 * 3600 - $i * 60);
        }
        TestNano::reconcileUser(7);

        foreach (array_slice($ids, 0, 5) as $id) {
            $this->assertSame('canceled', $this->status($id));
        }
        foreach (array_slice($ids, 5) as $id) {
            $this->assertSame('pending', $this->status($id));
        }
        $this->assertSame(1, count(array_keys(Fixture::$calls, 'account_history')));

        // At most once every 30 seconds per session.
        Fixture::$calls = [];
        TestNano::reconcileUser(7);
        $this->assertSame([], Fixture::$calls);
    }
}
