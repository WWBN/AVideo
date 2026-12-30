<?php

namespace Tests\Unit\PluginEditorRegression;

use PHPUnit\Framework\TestCase;

function _error_log($message, $level = '')
{
}

function __($text)
{
    return $text;
}

/** Any class the extracted methods talk to: setters fill $data, getters read it, the rest is recorded in $calls. */
class Fake
{
    public static $calls = [];
    public static $data = [];

    public function __construct($id = 0)
    {
    }

    public function __call($name, $arguments)
    {
        if (strpos($name, 'get') === 0) {
            return self::$data[substr($name, 3)] ?? null;
        }
        self::$calls[] = [$name, $arguments];
        return 1;
    }

    public static function __callStatic($name, $arguments)
    {
        self::$calls[] = [$name, $arguments];
        return true;
    }
}

class User
{
    public static function isAdmin()
    {
        return true;
    }
}

class sqlDAL
{
    public static $query;

    public static function readSql($sql, $formats = '', $values = [], $refreshCache = false)
    {
        self::$query = [$sql, $formats, $values];
        return true;
    }

    public static function fetchAllAssoc($res)
    {
        return [];
    }

    public static function close($res)
    {
    }
}

class PluginEditorRegressionTest extends TestCase
{
    /** A class with only the listed methods of a real file, over the fakes of this namespace. */
    private function load($file, array $methods, $members = '')
    {
        $source = str_replace("\r\n", "\n", file_get_contents(APP_ROOT . "/{$file}"));
        $code = '';
        foreach ($methods as $method) {
            $this->assertSame(1, preg_match('/^    [a-z ]*function ' . $method . '\(.*?^    }$/ms', $source, $match), $method);
            $code .= $match[0] . "\n";
        }
        foreach (['Wallet', 'WalletLog'] as $class) {
            if (!class_exists(__NAMESPACE__ . "\\{$class}", false)) {
                class_alias(Fake::class, __NAMESPACE__ . "\\{$class}");
            }
        }
        return eval('namespace ' . __NAMESPACE__ . "; return new class { {$members}\n{$code} };");
    }

    protected function setUp(): void
    {
        Fake::$calls = Fake::$data = [];
    }

    private function wallet()
    {
        return $this->load('plugin/YPTWallet/YPTWallet.php', ['saveBalance', 'processStatus'], 'const MANUAL_WITHDRAW = "w"; const MANUAL_ADD = "add";
            public $transfers = [];
            function getDataObject() { return (object) ["manualAddFundsTransferFromUserId" => 1, "manualWithdrawFundsTransferToUserId" => 1]; }
            static function getWallet($id) { return new Fake(); }
            static function transactionNotification() {}
            static function transferBalance(...$transfer) { Fake::$calls[] = ["transfer", $transfer]; return true; }');
    }

    public function testSubscriptionRowsKeepSingleDigitCentsWhenApplyingQuantity(): void
    {
        $stripe = $this->load('plugin/StripeYPT/StripeYPT.php', ['getListSubscriptionsRow', 'getIntervalText', 'addDot']);
        $plan = (object) ['amount' => 5, 'currency' => 'usd', 'interval' => 'month', 'interval_count' => 1, 'nickname' => 'Small'];
        $subscription = (object) [
            'id' => 'example', 'created' => 123, 'metadata' => (object) [],
            'items' => (object) ['data' => [(object) ['plan' => $plan, 'quantity' => 3]]],
        ];
        $row = $stripe::getListSubscriptionsRow($subscription, false);
        $this->assertEqualsWithDelta(0.15, $row['value'], 0.00001);
        $this->assertSame('0.15 USD', $row['value_text']);
        $plan->amount = 1234;
        $this->assertSame('37.02 USD', $stripe::getListSubscriptionsRow($subscription, false)['value_text']);
    }

    public function testRepeatedWalletStatusMovesNoMoney(): void
    {
        $wallet = $this->wallet();
        Fake::$data = ['Status' => 'success', 'Type' => 'add', 'Value' => 10, 'Users_id' => 7, 'Json_data' => '{}'];
        $this->assertTrue($wallet->processStatus(1, 'success'));
        $this->assertSame([], Fake::$calls);
        $wallet->processStatus(1, 'canceled');
        $this->assertSame([['transfer', [7, 1, 10]]], Fake::$calls);
        Fake::$calls = [];
        Fake::$data['Status'] = 'pending';
        $wallet->processStatus(1, 'success');
        $this->assertSame([['transfer', [1, 7, 10]]], Fake::$calls);
    }

    public function testBalanceChangeIsLoggedAsTheDifference(): void
    {
        Fake::$data = ['Balance' => 30.0];
        $this->wallet()->saveBalance(7, 12.5);
        $log = array_values(array_filter(Fake::$calls, function ($call) { return $call[0] === 'addLog'; }));
        $this->assertSame(-17.5, $log[0][1][1]);
        $this->assertSame(30.0, $log[0][1][2]);
    }

    public function testSchedulerRunsOnlyCommandsThatAreDue(): void
    {
        $commands = $this->load('plugin/Scheduler/Objects/Scheduler_commands.php', ['getAllActiveAndReady', 'getRepeatValue', 'setRepeat_hour'], 'static $statusActive = "a"; public $repeat_hour;
            static function isTableInstalled() { return true; } static function getTableName() { return "scheduler_commands"; }');
        $commands::getAllActiveAndReady();
        [$sql, $formats, $values] = sqlDAL::$query;
        $this->assertStringContainsString('time_to_execute <= ?', $sql);
        $this->assertStringNotContainsString('now()', $sql);
        $this->assertSame('i', $formats);
        $this->assertEqualsWithDelta(time(), $values[0], 2);
        $commands->setRepeat_hour('');
        $this->assertNull($commands->repeat_hour, 'A blank field repeats every hour');
        $commands->setRepeat_hour('0');
        $this->assertSame(0, $commands->repeat_hour);
    }

    /** @dataProvider textIdFields */
    public function testTextIdsAreNotPostedWithTheIdSuffix($screen, $column, $name): void
    {
        // objects/security.php turns every request value whose key ends in _id into an integer
        $this->assertMatchesRegularExpression("/'{$column}' => array\(.*'name' => '{$name}'/", file_get_contents(APP_ROOT . "/{$screen}/index_body.php"));
        $this->assertStringContainsString("\$_POST['{$name}']", file_get_contents(APP_ROOT . "/{$screen}/add.json.php"));
        $this->assertStringEndsNotWith('_id', $name);
    }

    public function textIdFields(): array
    {
        return [
            ['plugin/UserNotifications/View/User_notifications', 'element_id', 'notification_element'],
            ['plugin/PayPalYPT/View/PayPalYPT_log', 'agreement_id', 'paypal_agreement'],
            ['plugin/PayPalYPT/View/PayPalYPT_log', 'recurring_payment_id', 'paypal_recurring_payment'],
        ];
    }
}
