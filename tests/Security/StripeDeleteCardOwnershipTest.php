<?php
namespace StripeDeleteCardTests;

use PHPUnit\Framework\TestCase;

// GHSA-f75w-9xh3-h8pq: deleteCard() detached any Stripe payment method id, even one attached to another customer.
// Loads the real StripeYPT class and deleteCard.json.php with an in-memory Stripe double (never the network or the site DB).
$deleteCardTestSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/StripeYPT/StripeYPT.php');
$deleteCardTestSource = substr($deleteCardTestSource, strpos($deleteCardTestSource, 'class StripeYPT extends'));
$deleteCardTestSource = str_replace('\\Stripe\\', '\\StripeDeleteCardTests\\Gateway\\', $deleteCardTestSource);
eval('namespace ' . __NAMESPACE__ . '; use RuntimeException; use Exception; ' . $deleteCardTestSource);

class RequestStopped extends \RuntimeException {}
class stdClass extends \stdClass {} // the endpoint's unqualified "new stdClass()" resolves inside this namespace
class PluginAbstract {}
class AVideoLog { public static $ERROR = 1, $WARNING = 2, $SECURITY = 3; }
class User {
    public static $logged = true, $admin = false, $id = 7;
    public static function isLogged() { return self::$logged; }
    public static function isAdmin() { return self::$admin; }
    public static function getId() { return self::$id; }
}
class AVideoPlugin {
    public static function getDataObject($name) { return (object) ['Restrictedkey' => 'test_stub']; }
    public static function loadPlugin($name) { return new StripeYPT(); }
    public static function loadPluginIfEnabled($name) { return new StripeYPT(); }
}
class SubscriptionTable {
    // subscription row id => [users_id, Stripe customer id]
    public static $rows = [];
    private $row;
    public function __construct($id) { $this->row = self::$rows[$id] ?? [0, '']; }
    public function getUsers_id() { return $this->row[0]; }
    public function getStripe_costumer_id() { return $this->row[1]; }
}
class Log { public static $entries = []; }
function _error_log($message, $level = null) { Log::$entries[] = $level; }
function __($text) { return $text; }
function header($value) {}
function forbiddenPage($message = '') { throw new RequestStopped('forbidden'); }

class StripeDeleteCardOwnershipTest extends TestCase
{
    protected function setUp(): void {
        User::$logged = true;
        User::$admin = false;
        User::$id = 7;
        Log::$entries = [];
        SubscriptionTable::$rows = [40 => [7, 'cus_own'], 41 => [8, 'cus_other']];
        Gateway\PaymentMethod::$customers = [
            'pm_own' => 'cus_own',
            'pm_other' => 'cus_other',
            'pm_unattached' => null,
            'pm_expanded_own' => (object) ['id' => 'cus_own'],
            'pm_expanded_other' => (object) ['id' => 'cus_other'],
        ];
        Gateway\PaymentMethod::$retrieved = Gateway\PaymentMethod::$detached = [];
    }

    private function callEndpoint(array $post) {
        $previous = [$_POST, $_REQUEST];
        $_POST = $_REQUEST = $post;
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/StripeYPT/deleteCard.json.php');
        $source = str_replace("require_once '../../videos/configuration.php';", '', $source);
        $source = preg_replace(['/^<\?php/', '/\?>\s*$/'], '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . ';' . $source);
            return json_decode(ob_get_contents());
        } catch (RequestStopped $stop) {
            return $stop->getMessage();
        } finally {
            ob_end_clean();
            [$_POST, $_REQUEST] = $previous;
        }
    }

    public function testCardOfAnotherCustomerIsNotDetached(): void {
        $this->assertFalse((new StripeYPT())->deleteCard('cus_own', 'pm_other'));
        $this->assertSame(['pm_other'], Gateway\PaymentMethod::$retrieved);
        $this->assertSame([], Gateway\PaymentMethod::$detached);
        $this->assertContains(AVideoLog::$SECURITY, Log::$entries);
    }

    public function testOwnCardIsDetachedWithoutPrintingAnything(): void {
        $this->expectOutputString('');
        $this->assertNotEmpty((new StripeYPT())->deleteCard('cus_own', 'pm_own'));
        $this->assertSame(['pm_own'], Gateway\PaymentMethod::$detached);
    }

    public function testExpandedCustomerObjectIsCompared(): void {
        $this->assertFalse((new StripeYPT())->deleteCard('cus_own', 'pm_expanded_other'));
        $this->assertNotEmpty((new StripeYPT())->deleteCard('cus_own', 'pm_expanded_own'));
        $this->assertSame(['pm_expanded_own'], Gateway\PaymentMethod::$detached);
    }

    public function testUnattachedUnknownOrEmptyCustomerIsNotDetached(): void {
        $this->assertFalse((new StripeYPT())->deleteCard('cus_own', 'pm_unattached'));
        $this->assertFalse((new StripeYPT())->deleteCard('cus_own', 'pm_missing'));
        $this->assertFalse((new StripeYPT())->deleteCard('', 'pm_unattached'));
        $this->assertFalse((new StripeYPT())->deleteCard(null, 'pm_own'));
        $this->assertSame([], Gateway\PaymentMethod::$detached);
    }

    public function testEndpointRemovesOwnCard(): void {
        $response = $this->callEndpoint(['paymentMethodId' => 'pm_own', 'subscription_id' => 40]);
        $this->assertFalse($response->error);
        $this->assertSame('', $response->msg);
        $this->assertSame(['pm_own'], Gateway\PaymentMethod::$detached);
    }

    public function testEndpointRefusesCardOfAnotherCustomer(): void {
        $response = $this->callEndpoint(['paymentMethodId' => 'pm_other', 'subscription_id' => 40]);
        $this->assertTrue($response->error);
        $this->assertSame('An error occurred', $response->msg);
        $this->assertSame([], Gateway\PaymentMethod::$detached);
    }

    public function testEndpointRefusesAnotherUsersSubscriptionBeforeStripe(): void {
        $this->assertSame('forbidden', $this->callEndpoint(['paymentMethodId' => 'pm_other', 'subscription_id' => 41]));
        $this->assertSame([], Gateway\PaymentMethod::$retrieved);
        $this->assertSame([], Gateway\PaymentMethod::$detached);
    }
}

namespace StripeDeleteCardTests\Gateway\Exception;

class ApiErrorException extends \Exception {}

namespace StripeDeleteCardTests\Gateway;

class Stripe {
    public static function setApiVersion($version) {}
    public static function setApiKey($key) {}
}
class PaymentMethod {
    public static $customers = [], $retrieved = [], $detached = [];
    public $id, $customer;
    public static function retrieve($id) {
        self::$retrieved[] = $id;
        if (!array_key_exists($id, self::$customers)) { throw new Exception\ApiErrorException('No such PaymentMethod'); }
        $paymentMethod = new self();
        $paymentMethod->id = $id;
        $paymentMethod->customer = self::$customers[$id];
        return $paymentMethod;
    }
    public function detach() { self::$detached[] = $this->id; $this->customer = null; return $this; }
}
