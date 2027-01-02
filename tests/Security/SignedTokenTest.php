<?php

namespace Tests\Security\SignedToken;

require_once dirname(__DIR__) . '/fixtures/social-login-user.php';

use PHPUnit\Framework\TestCase;
use function Tests\Security\SocialLoginFixtures\extractProductionMethods;

class User { public static function getId() { return 5; } }
function _error_log(...$args) {}

/**
 * encryptString() has no integrity check: any text that decrypts to the expected JSON was accepted as an AI callback
 * token, a dynamic LiveLink and an RTMP publish token. Runs the real issuing and reading methods of the three.
 */
class SignedTokenTest extends TestCase
{
    private $savedGlobal;
    private $savedRequest;

    public static function setUpBeforeClass(): void
    {
        if (class_exists(__NAMESPACE__ . '\AI', false)) {
            return;
        }
        eval('namespace ' . __NAMESPACE__ . '; use stdClass; '
            . extractProductionMethods('objects/functions.php', ['encrypt_decrypt', 'encryptString', 'decryptString', 'getSignedTokenSignature',
                'encryptSignedToken', 'decryptSignedToken', 'addQueryStringParameter', 'fixURLQuery'])
            . extractProductionMethods('objects/functionsPHP.php', ['_json_decode', '_json_encode', '_utf8_encode_recursive', 'is_utf8'])
            . 'class AI {' . extractProductionMethods('plugin/AI/AI.php', ['getTokenForVideo', 'getTokenFromRequest']) . '}'
            . 'class LiveLinks {' . extractProductionMethods('plugin/LiveLinks/LiveLinks.php', ['getDinamicVideoLink', 'decodeDinamicVideoLink']) . '}'
            . 'class Live { public static function getServer() { return "rtmp://live.example.test/live"; }'
            . extractProductionMethods('plugin/Live/Live.php', ['getServerURL', 'getUsersIdFromPublishToken']) . '}');
    }

    protected function setUp(): void
    {
        global $global;
        $this->savedGlobal = $global ?? null;
        $this->savedRequest = $_REQUEST;
        $global = ['salt' => 'fixture', 'saltV2' => 'fixture-salt-v2', 'systemRootPath' => '/fixture/avideo/', 'webSiteRootURL' => 'https://example.test/'];
    }

    protected function tearDown(): void
    {
        global $global;
        $global = $this->savedGlobal;
        $_REQUEST = $this->savedRequest;
    }

    private function dynamicLink($hash)
    {
        $_REQUEST['hash'] = $hash;
        return LiveLinks::decodeDinamicVideoLink();
    }

    private function aiToken($token)
    {
        $_REQUEST['token'] = $token;
        return AI::getTokenFromRequest();
    }

    private function genuineTokens()
    {
        parse_str(parse_url(LiveLinks::getDinamicVideoLink('https://media.example.test/a.m3u8', 'Título', 7), PHP_URL_QUERY), $link);
        parse_str(parse_url(Live::getServerURL(str_repeat('a', 32), 5, false), PHP_URL_QUERY), $publish);
        return ['ai' => AI::getTokenForVideo(17, 42, ['x' => 1]), 'link' => $link['hash'], 'publish' => $publish['e']];
    }

    public function testGenuineTokensAreAcceptedForTheirPurposeOnly()
    {
        $tokens = $this->genuineTokens();
        $this->assertSame(42, $this->aiToken($tokens['ai'])->ai_responses_id);
        $link = $this->dynamicLink($tokens['link']);
        $this->assertSame([7, 'Título', 'https://media.example.test/a.m3u8'], [$link['users_id'], $link['title'], $link['link']]);
        $this->assertSame(5, Live::getUsersIdFromPublishToken($tokens['publish']));

        foreach (['link', 'publish'] as $other) {
            $this->assertFalse($this->aiToken($tokens[$other]), $other);
        }
        foreach (['ai', 'publish'] as $other) {
            $this->assertFalse($this->dynamicLink($tokens[$other]), $other);
        }
        foreach (['ai', 'link'] as $other) {
            $this->assertSame(0, Live::getUsersIdFromPublishToken($tokens[$other]), $other);
        }
    }

    public function testUnsignedOrChangedTokensAreRefused()
    {
        $json = json_encode(['users_id' => 1, 'videos_id' => 2, 'ai_responses_id' => 1, 'title' => 'x', 'videoLink' => 'https://example.test/', 'description' => '<script>']);
        $refused = [encryptString($json), encryptString(str_repeat('0', 16) . $json), encryptString('short'), 'not a token', ''];
        foreach ($this->genuineTokens() as $token) {
            // join the blocks of a genuine token in another order, as GHSA-rvrr-3w52-3523 does
            $blocks = str_split(base64_decode(base64_decode($token)), 16);
            array_splice($blocks, 3, 0, [$blocks[2], $blocks[3]]);
            $refused[] = base64_encode(base64_encode(implode('', $blocks)));
        }
        foreach ($refused as $index => $token) {
            $this->assertFalse($this->aiToken($token), "ai {$index}");
            $this->assertFalse($this->dynamicLink($token), "link {$index}");
            $this->assertSame(0, Live::getUsersIdFromPublishToken($token), "publish {$index}");
            $this->assertSame(0, Live::getUsersIdFromPublishToken(base64_encode($token)), "publish, encoded twice {$index}");
        }
        $this->assertSame(0, Live::getUsersIdFromPublishToken(['array']));
        $this->assertFalse($this->aiToken(['array']));
        $this->assertFalse($this->dynamicLink(['array']));
    }

    public function testTokensOfAnotherInstallationAreRefusedAlsoWithoutSaltV2()
    {
        global $global;
        unset($global['saltV2']);
        $tokens = $this->genuineTokens();
        $this->assertSame(42, $this->aiToken($tokens['ai'])->ai_responses_id);
        $this->assertSame(7, $this->dynamicLink($tokens['link'])['users_id']);
        $this->assertSame(5, Live::getUsersIdFromPublishToken($tokens['publish']));
        $global['salt'] = 'other';
        $this->assertFalse($this->aiToken($tokens['ai']));
        $this->assertFalse($this->dynamicLink($tokens['link']));
        $this->assertSame(0, Live::getUsersIdFromPublishToken($tokens['publish']));
    }

    public function testInvalidInputAndBinaryPlaintextAreRefusedWithoutWarnings()
    {
        foreach ([null, false, 1, [], new \stdClass(), '', 'short', encryptString(str_repeat("\xff", 15)),
            encryptString(str_repeat("\0", 16)), encryptString(str_repeat("\xfe\0", 24))] as $value) {
            $this->assertFalse(decryptSignedToken($value, 'ai-callback'));
        }
    }

    /** Check the 255-character nginx-rtmp budget for these server addresses and common key lengths. */
    public function testTypicalLongPublishAddressesFitAndRoundTrip()
    {
        foreach ([13, 32, 40] as $length) {
            foreach ([5, 1234567, '1234567'] as $users_id) {
                $key = str_repeat('a', $length);
                $url = Live::getServerURL($key, $users_id, false);
                $this->assertLessThanOrEqual(255, strlen($url));
                parse_str(parse_url($url, PHP_URL_QUERY), $query);
                $this->assertDoesNotMatchRegularExpression('~[/+= ]~', $query['e']);
                $this->assertSame((int) $users_id, Live::getUsersIdFromPublishToken($query['e']));
                $before = base64_encode(encryptString(json_encode(['users_id' => $users_id, 'key' => $key])));
                $this->assertLessThanOrEqual(strlen(rtrim($before, '=')), strlen($query['e']));
            }
        }
    }

    public function testTheShortPublishAddressIsUnchanged()
    {
        $this->assertSame('rtmp://live.example.test/live?s=' . str_replace('=', '', encryptString('65f0c1d2e3a4b'))
            . '&webSiteRootURL=' . str_replace('=', '', base64_encode('https://example.test/')), Live::getServerURL('65f0c1d2e3a4b', 5));
    }

    /** The link selection of plugin/LiveLinks/view/Live.php, with die() returned. PHPUnit turns any PHP notice into a failure. */
    public function testTheDynamicLinkPageRefusesEveryOtherHashTheSameWay()
    {
        $page = file_get_contents(dirname(__DIR__, 2) . '/plugin/LiveLinks/view/Live.php');
        $start = strpos($page, "\$_GET['link'] = intval(");
        $end = strpos($page, '// Only a stored link has a page to share');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $code = 'namespace ' . __NAMESPACE__ . '; ' . str_replace('die(', 'return (', substr($page, $start, $end - $start)) . ' return $t;';
        $open = function ($hash = null) use ($code) {
            $_GET['link'] = '0';
            $_REQUEST = isset($hash) ? ['hash' => $hash] : [];
            return eval($code);
        };
        $savedGet = $_GET;
        $marker = $GLOBALS['isDynamicLiveLink'] ?? null;
        try {
            $tokens = $this->genuineTokens();
            $this->assertSame(['id' => -1, 'users_id' => 7, 'title' => 'Título', 'link' => 'https://media.example.test/a.m3u8', 'description' => null], $open($tokens['link']));
            $unsigned = encryptString(json_encode(['videoLink' => 'https://example.test/', 'title' => 'x', 'users_id' => 1, 'description' => 'x']));
            $this->assertSame('Link not found', $open());
            foreach ([$unsigned, '', 'not a token', ['invalid'], $tokens['ai'], $tokens['publish']] as $index => $hash) {
                $this->assertSame('Link not found', $open($hash), (string) $index);
            }
        } finally {
            $_GET = $savedGet;
            $GLOBALS['isDynamicLiveLink'] = $marker;
        }
    }
}
