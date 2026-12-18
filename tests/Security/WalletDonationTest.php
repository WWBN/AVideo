<?php

namespace Tests\WalletDonation;

use PHPUnit\Framework\TestCase;

class User
{
    public static $logged = true;
    public static function isLogged() { return self::$logged; }
    public static function getId() { return 7; }
    public static function idExists($id) { return $id === 8 || $id === 7; }
    public static function getNameIdentification() { return 'Donor'; }
    public static function getNameIdentificationById($id) { return 'Creator'; }
    public static function getDonationButtons($owner)
    {
        return [(object) ['index' => '0', 'value' => 5, 'thankyou' => 'Thanks {user}']];
    }
}
class Video
{
    public function getUsers_id() { return 8; }
    public function getFilename() { return 'test-video'; }
}
class Captcha
{
    public static function validation($code) { return $code === 'fixture'; }
}
class ChatAccess
{
    public function canReadRoom($room, $history) { return $room === 8 && in_array($history, [0, 50], true); }
}
class AVideoPlugin
{
    public static $wallet, $enabled, $notifications, $throw;
    public static function getDataObjectIfEnabled($name)
    {
        return (object) ['allowWalletDirectTransferDonation' => self::$enabled, 'UsersCanCustomizeWalletDirectTransferDonation' => true, 'charLimit' => 255];
    }
    public static function loadPluginIfEnabled($name) { return $name === 'YPTWallet' ? self::$wallet : ($name === 'Chat2' ? new ChatAccess() : false); }
    public static function afterDonation(...$args)
    {
        self::$notifications[] = $args;
        if (self::$throw) {
            throw new \RuntimeException('Optional notification unavailable');
        }
    }
}
class AVideoLog { public static $ERROR = 'error'; }
class YPTWallet
{
    public $credits = [], $balance = 10;
    public static function getStep() { return '0.01'; }
    public function getBalance($id) { return $this->balance; }
    public static function formatCurrency($value) { return '$' . number_format($value, 2); }
    public function processPaymentOnce($provider, $ids, $user, $transfer)
    {
        if (isset($this->credits[$ids[0]])) {
            return true;
        }
        if (!$transfer()) {
            throw new \RuntimeException('Transfer declined');
        }
        $this->credits[$ids[0]] = true;
        return true;
    }
    public function transferBalance($from, $to, $value, $description)
    {
        if ($from !== 7 || !User::idExists($to) || $value > $this->balance) {
            return false;
        }
        $this->balance -= $value;
        return true;
    }
}
class Denied extends \RuntimeException {}
function _error_log(...$args) {}
function __($text) { return $text; }
function getToken($expires) { return 'fixture'; }
function xss_esc($value) { return htmlspecialchars($value, ENT_QUOTES); }
function forbiddenPage(...$args) { throw new Denied(); }
function forbidIfInvalidToken() { if (($_POST['globalToken'] ?? '') !== 'fixture') forbiddenPage(); }
function forbidIfNotPost() { if ($_SERVER['REQUEST_METHOD'] !== 'POST') forbiddenPage(); }
function forbidIfIsUntrustedRequest(...$args) { if (!empty($_POST['untrusted'])) forbiddenPage(); }

class WalletDonationTest extends TestCase
{
    private $post, $method;

    protected function setUp(): void
    {
        $this->post = $_POST;
        $this->method = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        User::$logged = AVideoPlugin::$enabled = true;
        AVideoPlugin::$notifications = [];
        AVideoPlugin::$throw = false;
        AVideoPlugin::$wallet = new YPTWallet();
        if (!class_exists(__NAMESPACE__ . '\WalletDonation', false)) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/CustomizeUser/Objects/WalletDonation.php');
            eval('namespace ' . __NAMESPACE__ . '; use stdClass, RuntimeException; ' . substr($source, 5));
        }
    }

    protected function tearDown(): void
    {
        $_POST = $this->post;
        if ($this->method === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->method;
        }
    }

    private function send($options = [])
    {
        $_POST = $options + ['users_id' => '8', 'value' => '3.25', 'globalToken' => 'fixture',
            'captcha' => 'fixture', 'message' => 'Nice!', 'live_transmitions_history_id' => '50', 'donationId' => str_repeat('a', 32)];
        // Run the actual endpoint after bootstrap. Return early JSON responses instead of exiting PHPUnit.
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/CustomizeUser/donate.json.php');
        $source = substr($source, strpos($source, 'forbidIfNotPost('));
        $source = preg_replace('/die\((json_encode\(.*?\))\);/s', 'return $1;', $source);
        $source = str_replace('echo json_encode(', 'return json_encode(', $source);
        return json_decode(eval('namespace ' . __NAMESPACE__ . '; use Throwable; ' . $source));
    }

    public function testPreparationAndFailedRequestsNeverMoveFunds()
    {
        $this->assertFalse($this->send(['prepare' => '1'])->error);
        foreach ([['value' => '-1'], ['value' => '3.001'], ['value' => '0'], ['value' => []], ['value' => '1e3'],
            ['buttonIndex' => '5'], ['buttonIndex' => '0', 'expectedValue' => '4'], ['users_id' => 99, 'videos_id' => 1],
            ['users_id' => 7], ['value' => 14], ['captcha' => ''], ['message' => str_repeat('x', 256)]] as $input) {
            $this->assertTrue($this->send($input)->error);
        }
        $this->assertSame(10, AVideoPlugin::$wallet->balance);
        $this->assertSame([], AVideoPlugin::$notifications);
    }

    public function testWrongSessionCannotReceiveDonation()
    {
        $this->expectException(Denied::class);
        try {
            $this->send(['live_transmitions_history_id' => '53']);
        } finally {
            $this->assertSame(10, AVideoPlugin::$wallet->balance);
            $this->assertSame([], AVideoPlugin::$notifications);
        }
    }

    public function testPresetRetryCreditsAndNotifiesOnce()
    {
        $preset = ['buttonIndex' => '0', 'expectedValue' => '5.00'];
        $this->assertFalse($this->send($preset)->duplicate);
        $this->assertTrue($this->send($preset)->duplicate);
        $this->assertSame(5.0, AVideoPlugin::$wallet->balance);
        $this->assertCount(1, AVideoPlugin::$notifications);
        $notice = AVideoPlugin::$notifications[0];
        $this->assertSame([7, 5.0, 0, 8], array_slice($notice, 0, 4));
        $this->assertSame('Thanks {user}', $notice[4]->thankyou);
        $this->assertSame(50, $notice[4]->live_transmitions_history_id);
    }

    public function testCommittedVideoDonationSurvivesNotificationFailure()
    {
        AVideoPlugin::$throw = true;
        $result = $this->send(['videos_id' => '12']);
        $this->assertFalse($result->error);
        $this->assertSame(6.75, $result->walletBalance);
        $this->assertFalse(isset($result->extraParameters->live_transmitions_history_id));
        $this->assertSame([7, 3.25, 12, 0], array_slice(AVideoPlugin::$notifications[0], 0, 4));
    }

    public function testEntryChecksRunBeforeTransfer()
    {
        foreach (['guest', 'origin', 'token', 'method', 'disabled'] as $case) {
            User::$logged = $case !== 'guest';
            AVideoPlugin::$enabled = $case !== 'disabled';
            $_SERVER['REQUEST_METHOD'] = $case === 'method' ? 'GET' : 'POST';
            try {
                $this->send(['untrusted' => $case === 'origin', 'globalToken' => $case === 'token' ? '' : 'fixture']);
                $this->fail('Expected rejection of ' . $case);
            } catch (Denied $expected) {
                $this->assertSame(10, AVideoPlugin::$wallet->balance);
            }
        }
    }
}
