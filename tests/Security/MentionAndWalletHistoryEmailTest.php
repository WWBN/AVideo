<?php

namespace Tests\Security\MentionAndWalletHistoryEmail;

use PHPUnit\Framework\TestCase;

function __($text)
{
    return $text;
}

function extractMethod($file, $signature)
{
    $source = file_get_contents($file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Missing method: ' . $signature);
    }
    $depth = 0;
    for ($i = strpos($source, '{', $start); $i < strlen($source); $i++) {
        if ($source[$i] === '{') {
            $depth++;
        } elseif ($source[$i] === '}' && --$depth === 0) {
            return substr($source, $start, $i - $start + 1);
        }
    }
    throw new \RuntimeException('Unclosed method: ' . $signature);
}

function header($value) {}
function xss_esc($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function local_get_contents($file) { return file_get_contents($file); }

class Permissions
{
    public static function canAdminUsers() { return false; }
}

class UserGroups
{
    public static function getUserGroups($id) { return []; }
}

class BootGrid
{
    public static function getSqlFromPost($fields) { return ''; }
}

class sqlDAL
{
    public static function readSql($sql) { return true; }
    public static function fetchAllAssoc($result) { return User::$rows; }
    public static function close($result) {}
}

class Subscribe
{
    public static function getButton($id) { return ''; }
}

// Keep the production transformations and renderer; isolate only their site/DB dependencies.
$userMethods = '';
foreach (['public static function getMentionNameFromRow(', 'public function getNameIdentificationBd(',
    'public static function getNameIdentificationById(', 'public static function getAllUsers(',
    'private static function getUserInfoFromRow(', 'public static function decodeExternalOption('] as $signature) {
    $userMethods .= extractMethod(dirname(__DIR__, 2) . '/objects/user.php', $signature) . "\n";
}
$userMethods = preg_replace('/require_once[^;]+;/', '', $userMethods);
eval('namespace ' . __NAMESPACE__ . '; #[\\AllowDynamicProperties] class User {
    public static $rows = [];
    public static $admin = false;
    public function __construct($id) { foreach (self::$rows[$id] as $key => $value) { $this->$key = $value; } }
    public static function isLogged() { return true; }
    public static function isAdmin() { return self::$admin; }
    public static function getId() { return 7; }
    public static function getPhoto($id) { return self::$rows[$id]["photoURL"]; }
    public static function getBackground($id) { return ""; }
    public static function getTags($id) { return []; }
    public static function getChannelLink($id) { return "https://example.test/channel/" . $id; }
    public static function getEmailVerifiedIcon($id) { return ""; }
    ' . $userMethods . '
}');
eval('namespace ' . __NAMESPACE__ . '; ' . extractMethod(dirname(__DIR__, 2) . '/objects/functions.php', 'function cleanUpRowFromDatabase('));
$renderer = extractMethod(dirname(__DIR__, 2) . '/objects/video.php', 'public static function getCreatorHTML(');
eval('namespace ' . __NAMESPACE__ . '; class Video {' . preg_replace('/require_once[^;]+;/', '', $renderer) . '}');

/**
 * GHSA-4qwx-v26q-j485 / GHSA-cpjq-fvhr-pj69 hardening: the @mention autocomplete must not fall back
 * to the account email, and the wallet history header honors users_id only for admins.
 */
class MentionAndWalletHistoryEmailTest extends TestCase
{
    private $savedGlobals;

    protected function setUp(): void
    {
        $this->savedGlobals = [];
        foreach (['advancedCustomUser', 'advancedCustom', 'global', '_GET', '_POST', '_REQUEST'] as $key) {
            $this->savedGlobals[$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
        }
        $GLOBALS['advancedCustomUser'] = new \stdClass();
        $GLOBALS['advancedCustom'] = new \stdClass();
        $GLOBALS['global'] = [
            'systemRootPath' => dirname(__DIR__, 2) . '/',
            'showChannelPhotoOnVideoItem' => true,
            'showChannelNameOnVideoItem' => true,
        ];
        User::$rows = [];
        User::$admin = false;
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $key => [$exists, $value]) {
            if ($exists) {
                $GLOBALS[$key] = $value;
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }

    private function readSource($relative)
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
    }

    public function testMentionNameUsesNameFirst()
    {
        $row = ['name' => 'Jane Doe', 'email' => 'jane@example.test', 'user' => 'jane', 'channelName' => 'janechannel'];
        $this->assertSame('Jane Doe', User::getMentionNameFromRow($row));
    }

    public function testMentionNameNeverReturnsEmail()
    {
        $row = ['name' => '', 'email' => 'nameless@example.test', 'user' => 'nameless@example.test', 'channelName' => 'nameless1'];
        $name = User::getMentionNameFromRow($row);
        $this->assertSame('nameless1', $name);
        $this->assertStringNotContainsString('@', $name);
    }

    public function testMentionNameUsesPlainUsername()
    {
        $row = ['name' => '', 'email' => 'bob@example.test', 'user' => 'bob', 'channelName' => 'bobchannel'];
        $this->assertSame('bob', User::getMentionNameFromRow($row));
    }

    public function testMentionNameRespectsSiteOwnerSettings()
    {
        $GLOBALS['advancedCustomUser']->doNotIdentifyByName = true;
        $GLOBALS['advancedCustomUser']->doNotIdentifyByUserName = true;
        $row = ['name' => 'Jane Doe', 'email' => 'jane@example.test', 'user' => 'jane', 'channelName' => 'janechannel'];
        $this->assertSame('janechannel', User::getMentionNameFromRow($row));
    }

    public function testMentionNameFallsBackToUnknownUser()
    {
        $row = ['name' => '', 'email' => 'x@example.test', 'user' => 'x@example.test', 'channelName' => ''];
        $this->assertSame('Unknown User', User::getMentionNameFromRow($row));
    }

    public function testMentionEndpointDoesNotReturnRawIdentification()
    {
        $source = $this->readSource('objects/mention.json.php');
        $this->assertStringContainsString('User::getMentionNameFromRow($value)', $source);
        $this->assertDoesNotMatchRegularExpression("/'value'\\s*=>\\s*\\\$value\\['identification'\\]/", $source);
    }

    private function mentionItem(array $row)
    {
        User::$rows = [42 => array_merge([
            'id' => 42, 'name' => '', 'user' => 'bob', 'email' => 'bob@example.test',
            'channelName' => 'bobchannel', 'emailVerified' => 1, 'externalOptions' => null,
            'photoURL' => 'https://example.test/profile.png',
        ], $row)];
        $source = $this->readSource('objects/mention.json.php');
        $source = preg_replace('/^<\?php|require_once[^;]+;/', '', $source);
        $_REQUEST['term'] = '@bob';
        $savedGet = $_GET;
        $savedPost = $_POST;
        $savedRequest = $_REQUEST;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . ';' . $source);
            $items = json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            ob_end_clean();
            $_GET = $savedGet;
            $_POST = $savedPost;
            $_REQUEST = $savedRequest;
        }
        return $items[0];
    }

    public function testMentionRowsRetainNameUsernameAndChannel()
    {
        $this->mentionItem(['name' => 'Jane Doe']);
        $row = User::getAllUsers(true)[0];
        $this->assertSame('Jane Doe', $row['name']);
        $this->assertSame('bob', $row['user']);
        $this->assertSame('bobchannel', $row['channelName']);
    }

    public function testMentionLabelRemovesEmailFromBothNameSlots()
    {
        $item = $this->mentionItem([]);
        $this->assertSame('bob', $item['value']);
        $this->assertStringNotContainsString('bob@example.test', $item['label']);
        $this->assertStringContainsString('alt="bob Photo"', $item['label']);
        $this->assertSame(2, substr_count($item['label'], 'bob'));
    }

    public function testMentionLabelPreservesMarkupForWhitespaceName()
    {
        $item = $this->mentionItem(['name' => ' ']);
        $this->assertSame('bob', $item['value']);
        $this->assertStringContainsString('<div class="videoCreatorSmall clearfix">', $item['label']);
        $this->assertStringContainsString('alt="bob Photo"', $item['label']);
    }

    public function testMentionLabelPreservesPhotoUrlContainingIdentification()
    {
        $url = 'https://example.test/avatar/bob@example.test.png';
        $item = $this->mentionItem(['photoURL' => $url]);
        $this->assertStringContainsString('src="' . $url . '"', $item['label']);
        $this->assertStringContainsString('alt="bob Photo"', $item['label']);
    }

    public function testMentionLabelDoesNotDependOnEnrichedIdentification()
    {
        $item = $this->mentionItem(['externalOptions' => base64_encode(serialize(['identification' => 'alias']))]);
        $this->assertStringNotContainsString('bob@example.test', $item['label']);
    }

    public function testMentionLabelEscapesNameInAttributeAndText()
    {
        $item = $this->mentionItem(['name' => 'Jane & Team']);
        $this->assertSame('Jane & Team', $item['value']);
        $this->assertStringContainsString('alt="Jane &amp; Team Photo"', $item['label']);
        $this->assertSame(2, substr_count($item['label'], 'Jane &amp; Team'));
    }

    public function testMentionLabelRespectsHiddenPhotoAndNameSettings()
    {
        $GLOBALS['global']['showChannelPhotoOnVideoItem'] = false;
        $GLOBALS['global']['showChannelNameOnVideoItem'] = false;
        $item = $this->mentionItem([]);
        $this->assertStringContainsString('src="" alt=" Photo"', $item['label']);
        $this->assertStringContainsString('btn btn-link hidden', $item['label']);
    }

    public function testCreatorRendererKeepsDefaultIdentificationAndChannelLink()
    {
        $this->mentionItem([]);
        $label = Video::getCreatorHTML(42, '', true);
        $this->assertStringContainsString('alt="bob@example.test Photo"', $label);
        $this->assertStringContainsString("href='https://example.test/channel/42'", $label);
    }

    /** @dataProvider walletUserProvider */
    public function testWalletHistorySelectsExpectedUser($admin, $requestedId, $expectedId)
    {
        User::$admin = $admin;
        $savedGet = $_GET;
        $_GET['users_id'] = $requestedId;
        $source = $this->readSource('plugin/YPTWallet/view/history.php');
        $start = strpos($source, '// Only admins');
        $end = strpos($source, 'AVideoPlugin::loadPluginIfEnabled(', $start);
        try {
            $actualId = eval('namespace ' . __NAMESPACE__ . ';' . substr($source, $start, $end - $start) . '; return $users_id;');
            $this->assertSame($expectedId, $actualId);
        } finally {
            $_GET = $savedGet;
        }
    }

    public static function walletUserProvider()
    {
        return [[false, '42', 7], [false, '7', 7], [false, '', 7], [true, '42', 42], [true, '', 7]];
    }

    public function testWalletHistoryHonorsUsersIdOnlyForAdmins()
    {
        $source = $this->readSource('plugin/YPTWallet/view/history.php');
        $this->assertStringContainsString("if (!empty(\$_GET['users_id']) && User::isAdmin()) {", $source);
        $this->assertStringNotContainsString("\$users_id = !empty(\$_GET['users_id']) ? \$_GET['users_id'] : User::getId();", $source);
        $guard = strpos($source, 'User::isAdmin()');
        $header = strpos($source, 'User::getNameIdentificationById($users_id)');
        $this->assertNotFalse($header);
        $this->assertLessThan($header, $guard, 'the admin check must run before the header is rendered');
    }
}
