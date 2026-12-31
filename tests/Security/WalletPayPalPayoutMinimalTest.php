<?php

namespace Tests\Security\WalletPayPalPayoutMinimal;

use PHPUnit\Framework\TestCase;

class User
{
    public static function isLogged() { return true; }
    public static function getId() { return 7; }
    public static function getUserName() { return 'tester'; }
}

// Prepared-statement read (binary protocol), the one transferBalance() uses.
class Wallet
{
    public static function getFromUserForUpdate($users_id) { return YPTWalletStub::$balance === null ? false : new self(); }
    public function getId() { return 3; }
    public function getBalance() { return floatval(YPTWalletStub::$balance); }
    public function getCrypto_wallet_address() { return ''; }
}

class WalletLog
{
    public static $logs;
    public static function addLog($wallet_id, $value, $balance, $description, $json_data)
    {
        self::$logs[] = ['value' => $value, 'json' => json_decode($json_data)];
        return count(self::$logs);
    }
}

class AVideoPlugin
{
    public static $settings;
    public static function getObjectData($name) { return self::$settings; }
    public static function getDataObjectIfEnabled($name) { return self::$settings; }
    public static function loadPluginIfEnabled($name) { return self::$settings ? new YPTWallet() : false; }
    public static function getWalletConfigurationHTML($users_id, $wallet, $settings) { return ''; }
}

// Keeps the balance in memory; the currency methods come from the real plugin.
class YPTWalletStub
{
    const MANUAL_WITHDRAW = 'Manual Withdraw';
    public static $balance;
    public static $textBalance; // balance as the page reads it (text protocol), when it differs
    public static $transfers;
    public function getDataObject() { return AVideoPlugin::$settings; }
    public function getBalanceFormated($users_id) { return (string) self::$balance; }
    public static function getUserBalance() { return self::$textBalance ?? self::$balance; }
    public function getBalance($users_id) { return self::getUserBalance(); }
    public function getOrCreateWallet($users_id) { return new Wallet(); }
    public static function transferBalance($from, $to, $value)
    {
        return self::transferBalanceToSiteOwner($from, $value, '', false);
    }
    public static function setLogInfo($id, $information) {}
    public static function setLogDescription($id, $description) {}
    public static function transferBalanceToSiteOwner($users_id, $value, $description, $force)
    {
        if ($value > self::$balance) {
            return false;
        }
        self::$transfers[] = -$value;
        self::$balance -= $value;
        return 1;
    }
    public static function transferBalanceFromSiteOwner($users_id, $value, $description, $force)
    {
        self::$transfers[] = $value;
        self::$balance += $value;
        return 2;
    }
}

class PayPalStub
{
    public static $payouts;
    public static $messages;
    public static $refuse;
    public static function getUserReceiverEmail($users_id) { return 'receiver@example.com'; }
    public static function Payout($email, $value, $currency, $note, $subject)
    {
        self::$payouts[] = [$value, $currency];
        self::$messages = [$note, $subject];
        if (self::$refuse) {
            return (object) ['error' => true, 'msg' => 'refused'];
        }
        $result = (object) ['batch_header' => (object) ['payout_batch_id' => 'BATCH']];
        return (object) ['error' => false, 'msg' => '', 'response' => (object) ['result' => $result]];
    }
}

class Config
{
    public function getWebSiteTitle() { return 'Test site'; }
}

class Page
{
    public function __construct($title) {}
    public function print() {}
}

function header($value) {}
function _error_log($message) {}
function __($text) { return $text; }
function _json_decode($text) { return json_decode($text); }
function mysqlBeginTransaction() {}
function mysqlCommit() {}
function mysqlRollback() {}

class WalletPayPalPayoutMinimalTest extends TestCase
{
    private $post, $config, $global;

    public static function setUpBeforeClass(): void
    {
        $wallet = self::method('plugin/YPTWallet/YPTWallet.php', 'formatCurrency')
            . self::method('plugin/YPTWallet/YPTWallet.php', 'exchange')
            . self::method('plugin/YPTWallet/YPTWallet.php', 'positiveAmount')
            . self::method('plugin/YPTWallet/YPTWallet.php', 'exchangeToRealCurrency');
        eval('namespace ' . __NAMESPACE__ . '; class YPTWallet extends YPTWalletStub {' . $wallet . '}');
        $payout = self::method('plugin/PayPalYPT/PayPalYPT.php', 'WalletPayout');
        eval('namespace ' . __NAMESPACE__ . '; use stdClass; class PayPalYPT extends PayPalStub {' . $payout . '}');
    }

    protected function setUp(): void
    {
        $this->post = $_POST;
        $this->config = $GLOBALS['config'] ?? null;
        $GLOBALS['config'] = new Config();
        $this->global = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://test.invalid/'];
        YPTWalletStub::$balance = 0;
        YPTWalletStub::$textBalance = null;
        YPTWalletStub::$transfers = [];
        WalletLog::$logs = [];
        PayPalStub::$payouts = [];
        PayPalStub::$messages = [];
        PayPalStub::$refuse = false;
        $this->settings(true, '2');
    }

    protected function tearDown(): void
    {
        $_POST = $this->post;
        $GLOBALS['config'] = $this->config;
        $GLOBALS['global'] = $this->global;
    }

    private static function method($file, $name)
    {
        $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
        $found = preg_match('/^    public static function ' . $name . '\(.*?^    }$/ms', $source, $match);
        return $found ? $match[0] . "\n" : '';
    }

    private function settings($virtual, $rate, $cut = '10')
    {
        AVideoPlugin::$settings = (object) [
            'currency' => 'USD',
            'currency_symbol' => '$',
            'decimalPrecision' => 2,
            'virtual_currency' => 'HEART',
            'virtual_currency_symbol' => 'H',
            'virtual_currency_decimalPrecision' => 2,
            'virtual_currency_enable' => $virtual,
            'virtual_currency_exchange_rate' => $rate,
            'withdrawFundsSiteCutPercentage' => (object) ['value' => $cut],
            'enableAutoWithdrawFundsPagePaypal' => true,
            'manualWithdrawFundsTransferToUserId' => 1,
            'manualWithdrawFundsNotifyEmail' => '',
            'withdrawFundsOptions' => '[5,10]',
            'withdraw_funds_text' => '',
            'manualWithdrawFundsPageButton' => 'Request Withdraw',
        ];
    }

    // Runs the real endpoint; its includes are removed and its JSON is returned instead of exiting.
    private function withdraw($value)
    {
        global $config, $global;
        $_POST = ['value' => $value, 'information' => ''];
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/YPTWallet/view/manualWithdrawFunds.json.php');
        $source = preg_replace('/require_once\s+[^;]+;/', '', $source);
        $source = str_replace('die(json_encode($obj));', 'return json_encode($obj);', $source);
        return json_decode(eval('namespace ' . __NAMESPACE__ . '; use stdClass; ?>' . $source));
    }

    // Renders the real page without its includes and returns the amounts it offers.
    private function pageOptions()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/YPTWallet/view/manualWithdrawFunds.php');
        $source = preg_replace('/require_once\s+[^;]+;/', '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
        } finally {
            $html = ob_get_clean();
        }
        preg_match_all('/<option value="([^"]*)"/', $html, $matches);
        return $matches[1];
    }

    /**
     * The page offers the whole balance and the whole amount is debited, so it must not be rounded up when printed.
     *
     * @testWith [12345.6789012346, 11111.11]
     *           [1000000.6666666667, 900000.6]
     *           [18.0, 16.2]
     *           [12.5, 11.25]
     */
    public function testFullBalanceOfferedByThePageCanBeWithdrawn($balance, $payout): void
    {
        $this->settings(false, '2');
        $precision = ini_set('precision', '14'); // PHP default
        try {
            YPTWalletStub::$balance = $balance;
            $options = $this->pageOptions();
            $this->assertSame(['5', '10'], array_slice($options, 0, 2));
            $this->assertCount(3, $options);
            $this->assertFalse($this->withdraw($options[2])->error);
        } finally {
            ini_set('precision', $precision);
        }
        $this->assertSame([-$balance], YPTWalletStub::$transfers);
        $this->assertEquals([[$payout, 'USD']], PayPalStub::$payouts);
    }

    /**
     * @testWith [true]
     *           [false]
     */
    public function testFullBalanceOptionIsIndependentOfJsonPrecision($automatic): void
    {
        AVideoPlugin::$settings->enableAutoWithdrawFundsPagePaypal = $automatic;
        $precision = ini_set('precision', '17');
        $serializePrecision = ini_set('serialize_precision', '14');
        try {
            foreach ([0.0, 1e-10, 12345.6789012346, 9999999999.999998] as $balance) {
                YPTWalletStub::$balance = $balance;
                $options = $this->pageOptions();
                $this->assertSame($balance, floatval(end($options)));
            }
        } finally {
            ini_set('serialize_precision', $serializePrecision);
            ini_set('precision', $precision);
        }
    }

    /**
     * The page reads the balance through the text protocol and transferBalance() through the binary one, so the full
     * balance it offers can be larger than the real one by float noise.
     *
     * @testWith [true]
     *           [false]
     */
    public function testFullBalanceWithFloatNoiseDebitsTheExactBalance($automatic): void
    {
        $this->settings(false, '2');
        AVideoPlugin::$settings->enableAutoWithdrawFundsPagePaypal = $automatic;
        $exact = 1.3599999999999999;
        $this->assertGreaterThan($exact, 1.36);
        YPTWalletStub::$balance = $exact;
        YPTWalletStub::$textBalance = 1.36;
        $options = $this->pageOptions();

        $response = $this->withdraw(end($options));
        $this->assertFalse($response->error, $response->msg);
        $this->assertSame([-$exact], YPTWalletStub::$transfers);
        $this->assertSame(0.0, YPTWalletStub::$balance);
        if ($automatic) {
            $this->assertSame([[1.22, 'USD']], PayPalStub::$payouts); // 1.36 - 10% = 1.224
        } else {
            $this->assertSame([], PayPalStub::$payouts);
            $this->assertCount(1, WalletLog::$logs);
            $this->assertSame($exact, WalletLog::$logs[0]['json']->value);
            $this->assertEqualsWithDelta(1.224, WalletLog::$logs[0]['value'], 1e-9);
        }
    }

    /**
     * @testWith [true, "1.37"]
     *           [false, "1.37"]
     *           [true, "1.3600002"]
     *           [false, "1.3600002"]
     */
    public function testValueAboveTheBalanceIsStillRefused($automatic, $value): void
    {
        $this->settings(false, '2');
        AVideoPlugin::$settings->enableAutoWithdrawFundsPagePaypal = $automatic;
        YPTWalletStub::$balance = 1.3599999999999999;

        $response = $this->withdraw($value);
        $this->assertTrue($response->error);
        if (!$automatic) {
            $this->assertSame('We could not transfer funds, please check your balance', $response->msg);
        }
        $this->assertSame([], YPTWalletStub::$transfers);
        $this->assertSame([], PayPalStub::$payouts);
        $this->assertSame([], WalletLog::$logs);
    }

    /**
     * @testWith [true, 1.36, "1.35999999"]
     *           [false, 1.36, "1.35999999"]
     *           [true, 0, "0.00000001"]
     *           [false, 0, "0.00000001"]
     *           [true, null, "1.36"]
     *           [false, null, "1.36"]
     */
    public function testToleranceOnlyLowersAValueToAPositiveBalance($automatic, $balance, $value): void
    {
        $this->settings(false, '2');
        AVideoPlugin::$settings->enableAutoWithdrawFundsPagePaypal = $automatic;
        YPTWalletStub::$balance = $balance;

        $this->assertSame(empty($balance), $this->withdraw($value)->error);
        $this->assertSame(empty($balance) ? [] : [-floatval($value)], YPTWalletStub::$transfers);
    }

    public function testVirtualCurrencyWithdrawalPaysRealCurrencyAndDebitsTheFullAmount(): void
    {
        YPTWalletStub::$balance = YPTWallet::exchange(9);
        $this->assertEquals(18, YPTWalletStub::$balance);

        $this->assertFalse($this->withdraw('18')->error);
        $this->assertEquals([[8.10, 'USD']], PayPalStub::$payouts);
        $this->assertStringContainsString('$8.10 USD', PayPalStub::$messages[0]);
        $this->assertStringContainsString('$8.10 USD', PayPalStub::$messages[1]);
        $this->assertEquals([-18], YPTWalletStub::$transfers);
        $this->assertEquals(0, YPTWalletStub::$balance);
    }

    /** @dataProvider sameValueSettings */
    public function testWithdrawalWithoutConversionStillDebitsTheFullAmount($virtual, $rate): void
    {
        $this->settings($virtual, $rate);
        YPTWalletStub::$balance = 9;

        $this->assertFalse($this->withdraw('9')->error);
        $this->assertEquals([[8.10, 'USD']], PayPalStub::$payouts);
        $this->assertEquals([-9], YPTWalletStub::$transfers);
    }

    public function sameValueSettings(): array
    {
        // With virtual currency off the default rate (2) must be ignored.
        return ['rate 1' => [true, '1'], 'virtual currency off' => [false, '2']];
    }

    public function testOldSignatureDebitsTheSameWalletAmount(): void
    {
        YPTWalletStub::$balance = 18;
        $this->assertFalse(PayPalYPT::WalletPayout(7, 18)->error);
        $this->assertEquals([[9, 'USD']], PayPalStub::$payouts);
        $this->assertEquals([-18], YPTWalletStub::$transfers);
    }

    public function testOldSignatureAcceptsNumericWhitespace(): void
    {
        YPTWalletStub::$balance = 12.5;
        $this->assertFalse(PayPalYPT::WalletPayout(7, " +12.50 ")->error);
        $this->assertSame([[6.25, 'USD']], PayPalStub::$payouts);
        $this->assertSame([-12.5], YPTWalletStub::$transfers);
    }

    public function testConversionAloneDoesNotRoundToCents(): void
    {
        $this->assertSame(0.015, YPTWallet::exchangeToRealCurrency('0.03'));
        $this->settings(false, '0');
        $this->assertSame(0.015, YPTWallet::exchangeToRealCurrency('0.015'));
    }

    public function testDirectCallsValidateBothAmountsBeforeAnyDebit(): void
    {
        YPTWalletStub::$balance = 18;
        foreach (['18abc', ' ', [18], true, NAN, INF, 0, -1] as $invalid) {
            $this->assertTrue(PayPalYPT::WalletPayout(7, $invalid)->error);
            $this->assertTrue(PayPalYPT::WalletPayout(7, $invalid, 18)->error);
            $this->assertTrue(PayPalYPT::WalletPayout(7, 9, $invalid)->error);
        }
        $this->assertTrue(PayPalYPT::WalletPayout(7, 9, 8)->error);
        $this->assertSame([], YPTWalletStub::$transfers);
        $this->assertSame([], PayPalStub::$payouts);
    }

    public function testDisabledAutomaticPayoutDoesNotDebitThenRefund(): void
    {
        AVideoPlugin::$settings->enableAutoWithdrawFundsPagePaypal = false;
        YPTWalletStub::$balance = 18;
        $this->assertTrue(PayPalYPT::WalletPayout(7, 18)->error);
        $this->assertSame([], YPTWalletStub::$transfers);
        $this->assertSame([], PayPalStub::$payouts);
    }

    /** @dataProvider invalidValues */
    public function testInvalidValuesAreRefusedBeforeAnyDebit($value): void
    {
        YPTWalletStub::$balance = 18;
        $response = $this->withdraw($value);
        $this->assertTrue($response->error);
        $this->assertSame('Invalid value', $response->msg);
        $this->assertFalse($response->response ?? null);
        $this->assertSame('18', $response->walletBalance ?? null);
        $this->assertSame([], YPTWalletStub::$transfers);
        $this->assertSame([], PayPalStub::$payouts);
    }

    public function invalidValues(): array
    {
        return [['1e999'], ['-1e999'], ['NAN'], ['INF'], ['18abc'], ["\x0018"], ["18\0"], ['0'], ['-1'], [''], [' '], [null], [['18']]];
    }

    public function testDisabledWalletIsRefusedBeforeAnyDebit(): void
    {
        AVideoPlugin::$settings = false;
        YPTWalletStub::$balance = 18;
        $this->assertSame('Plugin not enabled', $this->withdraw('18')->msg);
        $this->assertSame('YPTWallet plugin is disabled', PayPalYPT::WalletPayout(7, 18)->msg);
        $this->assertSame([], YPTWalletStub::$transfers);
        $this->assertSame([], PayPalStub::$payouts);
    }

    /** @dataProvider invalidRates */
    public function testInvalidExchangeRateIsRefusedBeforeAnyDebit($rate): void
    {
        $this->settings(true, $rate);
        YPTWalletStub::$balance = 18;
        $this->assertTrue($this->withdraw('18')->error);
        $this->assertSame([], YPTWalletStub::$transfers);
        $this->assertSame([], PayPalStub::$payouts);
    }

    public function invalidRates(): array
    {
        return [['0'], ['-2'], [''], [' '], [null], ['2abc'], ["\x000.25"], [NAN], [INF], ['1e-308'], ['1e-306'], ['8e-17']];
    }

    /** @dataProvider centBoundaries */
    public function testPayoutUsesWholeCentsAfterCutAndConversion($virtual, $rate, $cut, $amount, $expected): void
    {
        $this->settings($virtual, $rate, $cut);
        YPTWalletStub::$balance = 25;
        $response = $this->withdraw($amount);
        $this->assertSame($expected === null, $response->error);
        $this->assertEquals($expected === null ? [] : [[$expected, 'USD']], PayPalStub::$payouts);
        $this->assertSame($expected === null ? [] : [-floatval($amount)], YPTWalletStub::$transfers);
    }

    public function centBoundaries(): array
    {
        return [
            'below the minimum' => [false, '2', '0', '0.0099', null],
            'below the minimum after conversion' => [true, '2', '0', '0.0199', null],
            'below the minimum after cut' => [true, '3', '90', '0.29', null],
            'exactly one cent after cut and conversion' => [true, '3', '90', '0.30', 0.01],
            'just below three cents' => [false, '2', '0', '0.02999', 0.02],
            'difference smaller than the float tolerance' => [false, '2', '0', '0.0299999999', 0.03],
            'fractional rate' => [true, '2.5', '0', '0.0749', 0.02],
            'spaces around the rate' => [true, ' 2.5 ', '50', '25', 5.0],
            'spaces around the amount' => [true, '2.5', '0', ' 12.50 ', 5.0],
            'numeric rate' => [true, 2.5, '0', '12.50', 5.0],
            'exact cent after fractional rate' => [true, '1.5', '0', '0.15', 0.10],
            'scientific notation' => [true, '1.2e+0', '0', '+1.2e-2', 0.01],
            'rate below one and large cut' => [true, '0.5', '99', '10.50', 0.21],
            'fractional cut leaving one cent' => [true, '0.01', '99.9', '0.10', 0.01],
            'full cut' => [true, '0.5', '100', '10.50', null],
            'full cut with a positive float remainder' => [true, '1e-15', '100', '0.119', null],
            'negative cut lost in float subtraction' => [true, '2.5', '-1e-16', '12.50', null],
            'cut above one hundred percent' => [true, '0.5', '150', '10.50', null],
            'negative cut' => [true, '0.5', '-10', '10.50', null],
        ];
    }

    /**
     * These amounts times 100 are not exact in floating point (0.29 * 100 = 28.999999999999996).
     *
     * @testWith ["0.29"]
     *           ["0.57"]
     *           ["1.15"]
     *           ["4.35"]
     *           ["19.99"]
     */
    public function testExactCentsArePreserved($amount): void
    {
        $this->settings(false, '2', '0');
        YPTWalletStub::$balance = 20;
        $this->assertFalse($this->withdraw($amount)->error);
        $this->assertSame([[floatval($amount), 'USD']], PayPalStub::$payouts);
        $this->assertSame([-floatval($amount)], YPTWalletStub::$transfers);
    }

    public function testPayoutIsRoundedDownToWholeCents(): void
    {
        $this->settings(true, '3', '0');
        YPTWalletStub::$balance = 5;
        $this->assertFalse($this->withdraw('5')->error); // 1.6666...
        $this->assertSame([[1.66, 'USD']], PayPalStub::$payouts);
        $this->assertStringContainsString('$1.66 USD', PayPalStub::$messages[0]);
        $this->assertSame([-5.0], YPTWalletStub::$transfers);
    }

    /**
     * @testWith [true]
     *           [false]
     */
    public function testRefusedPayoutRestoresExactlyTheDebit($virtual): void
    {
        $this->settings($virtual, '2');
        YPTWalletStub::$balance = 18;
        PayPalStub::$refuse = true;
        $response = $this->withdraw('18');
        $this->assertTrue($response->error);
        $this->assertSame('PayPal Payout error: refused', $response->msg);
        $this->assertEquals([-18, 18], YPTWalletStub::$transfers);
        $this->assertEquals(18, YPTWalletStub::$balance);
    }
}
