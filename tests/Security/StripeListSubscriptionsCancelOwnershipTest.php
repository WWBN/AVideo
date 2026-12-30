<?php
namespace StripeListSubscriptionsCancelTests;

use PHPUnit\Framework\TestCase;

// GHSA-5vrr-393p-4c2c: the subscriptions page cancelled any Stripe subscription id for any logged-in user.
// The page now posts to listSubscriptionsCancel.json.php, whose origin check is the autoCSRFGuard() of every *.json.php.
// Loads the real StripeYPT class with an in-memory Stripe double (never the network or the site DB).
$cancelTestSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/StripeYPT/StripeYPT.php');
$cancelTestSource = substr($cancelTestSource, strpos($cancelTestSource, 'class StripeYPT extends'));
$cancelTestSource = str_replace('\\Stripe\\', '\\StripeListSubscriptionsCancelTests\\Gateway\\', $cancelTestSource);
eval('namespace ' . __NAMESPACE__ . '; use RuntimeException; use Exception; ' . $cancelTestSource);

class RequestStopped extends \RuntimeException {}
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
    public static function isEnabledByName($name) { return $name === 'Subscription'; }
}
class SubscriptionTable {
    public static $lookups = [], $updates = [];
    public static function getSubscription($users_id, $plans_id) { self::$lookups[] = [$users_id, $plans_id]; return ['id' => 40 + $users_id]; }
    public static function updateStripeCostumerId($id, $value) { self::$updates[] = [$id, $value]; }
}
class Request { public static $guards = []; }
function _error_log($message, $level = null) { Request::$guards[] = ['log', $level]; }
function __($text) { return $text; }
function header($text) {}
function forbiddenPage($message) { throw new RequestStopped('forbidden'); }

class StripeListSubscriptionsCancelOwnershipTest extends TestCase
{
    protected function setUp(): void {
        User::$logged = true;
        User::$admin = false;
        User::$id = 7;
        Request::$guards = [];
        SubscriptionTable::$lookups = SubscriptionTable::$updates = [];
        Gateway\Subscription::$owners = ['sub_own' => 7, 'sub_other' => 8, 'sub_nometa' => null];
        Gateway\Subscription::$retrieved = Gateway\Subscription::$canceled = [];
        Gateway\Stripe::$keys = Gateway\Stripe::$versions = [];
    }

    private function cancel(array $post) {
        $previous = $_POST;
        $_POST = $post;
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/StripeYPT/listSubscriptionsCancel.json.php');
        $source = str_replace("require_once '../../videos/configuration.php';", '', $source);
        $source = preg_replace('/^<\?php/', '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . $source);
            return json_decode(ob_get_contents())->error ? 'refused' : 'canceled';
        } catch (RequestStopped $stop) {
            return $stop->getMessage();
        } finally {
            ob_end_clean();
            $_POST = $previous;
        }
    }

    public function testUserCannotCancelAnotherUsersSubscription(): void {
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_other'));
        $this->assertSame(['sub_other'], Gateway\Subscription::$retrieved, 'one Stripe read, no extra call');
        $this->assertSame([], Gateway\Subscription::$canceled);
        $this->assertContains(['log', AVideoLog::$SECURITY], Request::$guards);
    }

    public function testSubscriptionWithoutOwnerMetadataIsOnlyCancelableByAdmin(): void {
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_nometa'));
        $this->assertSame([], Gateway\Subscription::$canceled);
        User::$admin = true;
        $this->assertNotEmpty((new StripeYPT())->cancelSubscriptions('sub_nometa'));
        $this->assertSame(['sub_nometa'], Gateway\Subscription::$canceled);
    }

    public function testOwnerAndAdminCanCancel(): void {
        $this->assertSame('canceled', (new StripeYPT())->cancelSubscriptions('sub_own')->status);
        User::$admin = true;
        User::$id = 1;
        $this->assertSame('canceled', (new StripeYPT())->cancelSubscriptions('sub_other')->status);
        $this->assertSame(['sub_own', 'sub_other'], Gateway\Subscription::$canceled);
    }

    /** @dataProvider invalidOwnerMetadata */
    public function testMalformedOwnerMetadataDoesNotMatchByIntegerTruncation($owner): void {
        Gateway\Subscription::$owners['sub_invalid'] = $owner;
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_invalid'));
        $this->assertSame([], Gateway\Subscription::$canceled);
        $this->assertSame([], SubscriptionTable::$updates);
    }

    public static function invalidOwnerMetadata(): array {
        return [
            'numeric prefix' => ['7suffix'],
            'fraction' => ['7.5'],
            'exponent with a different value' => ['7e-1'],
            'nonnumeric' => ['unknown'],
            'zero' => ['0'],
            'empty' => [''],
        ];
    }

    public function testStripeObjectMetadataAndConfigurationAreUsed(): void {
        $subscription = Gateway\Subscription::retrieve('sub_own');
        $this->assertInstanceOf(\Stripe\StripeObject::class, $subscription->metadata);
        $this->assertFalse(empty($subscription->metadata->users_id));
        $this->assertTrue(empty(Gateway\Subscription::retrieve('sub_nometa')->metadata->users_id));
        $this->assertSame('canceled', (new StripeYPT())->cancelSubscriptions('sub_own')->status);
        $this->assertSame(['test_stub'], Gateway\Stripe::$keys);
        $this->assertSame(['2022-11-15'], Gateway\Stripe::$versions);
    }

    public function testUserIdZeroIsNotAnAuthenticatedOwner(): void {
        User::$id = 0;
        User::$logged = false; // Real User::isLogged() rejects an empty session user id.
        Gateway\Subscription::$owners['sub_zero'] = '0';
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_zero'));
        $this->assertSame([], Gateway\Subscription::$retrieved);
        $this->assertSame([], Gateway\Subscription::$canceled);
    }

    public function testLoggedOutAndUnknownSubscriptionsAreNotCanceled(): void {
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_missing'));
        User::$admin = true; // An admin skips the owner check, so only the retrieve result guards cancel().
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_missing'));
        User::$admin = false;
        User::$logged = false;
        $this->assertFalse((new StripeYPT())->cancelSubscriptions('sub_own'));
        $this->assertSame([], Gateway\Subscription::$canceled);
    }

    public function testEndpointDoesNotCancelOrUpdateAnotherUsersSubscription(): void {
        $this->assertSame('refused', $this->cancel(['id' => 'sub_other', 'plans_id' => 3, 'users_id' => 8]));
        $this->assertSame([], Gateway\Subscription::$canceled);
        $this->assertSame([], SubscriptionTable::$updates);
    }

    public function testEndpointCancelsOwnSubscriptionAndUpdatesOnlyTheCallersRow(): void {
        $this->assertSame('canceled', $this->cancel(['id' => 'sub_own', 'plans_id' => 9, 'users_id' => 8]));
        $this->assertSame(['sub_own'], Gateway\Subscription::$canceled);
        $this->assertSame([[7, 3]], SubscriptionTable::$lookups, 'the plan comes from Stripe and the user from the session');
        $this->assertSame([[47, 'canceled']], SubscriptionTable::$updates);
    }

    public function testAdminCancelsAnySubscriptionAndUpdatesTheOwnersRow(): void {
        User::$admin = true;
        User::$id = 1;
        $this->assertSame('canceled', $this->cancel(['id' => 'sub_other']));
        $this->assertSame(['sub_other'], Gateway\Subscription::$canceled);
        $this->assertSame([[48, 'canceled']], SubscriptionTable::$updates);
        $this->assertSame('canceled', $this->cancel(['id' => 'sub_nometa']), 'no local row to update');
        $this->assertCount(1, SubscriptionTable::$updates);
    }

    public function testEndpointRequiresLoginAndAnId(): void {
        $this->assertSame('forbidden', $this->cancel([]));
        $this->assertSame('forbidden', $this->cancel(['id' => ['sub_own']]));
        User::$logged = false;
        $this->assertSame('forbidden', $this->cancel(['id' => 'sub_own']));
        $this->assertSame([], Gateway\Subscription::$retrieved);
    }

    public function testThePageItselfNeverCancels(): void {
        $page = file_get_contents(dirname(__DIR__, 2) . '/plugin/StripeYPT/listSubscriptions.php');
        $this->assertStringNotContainsString('cancelSubscriptions(', $page);
        $this->assertStringNotContainsString('$_GET', $page);
    }
}

namespace StripeListSubscriptionsCancelTests\Gateway;

class Stripe {
    public static $keys = [], $versions = [];
    public static function setApiVersion($version) { self::$versions[] = $version; }
    public static function setApiKey($key) { self::$keys[] = $key; }
}
class Subscription {
    public static $owners = [], $retrieved = [], $canceled = [];
    public $id, $metadata;
    public static function retrieve($id) {
        self::$retrieved[] = $id;
        if (!array_key_exists($id, self::$owners)) { throw new \Exception('No such subscription'); }
        $subscription = new self();
        $subscription->id = $id;
        $subscription->metadata = \Stripe\StripeObject::constructFrom(self::$owners[$id] === null ? [] : ['users_id' => (string) self::$owners[$id], 'plans_id' => '3']);
        return $subscription;
    }
    public function cancel() { self::$canceled[] = $this->id; return (object) ['id' => $this->id, 'status' => 'canceled', 'metadata' => $this->metadata]; }
    public static function all($params) { return (object) ['data' => [], 'has_more' => false]; }
    public static function search($params) { return (object) ['data' => [], 'has_more' => false]; }
}
