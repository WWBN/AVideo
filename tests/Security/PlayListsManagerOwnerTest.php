<?php

namespace Tests\Security\PlayListsManagerOwnerFixtures;

// Stubs for getPlaylistOwnerUsersId() in plugin/PlayLists/managerPlaylists.php (never loads videos/configuration.php).
class OwnerState
{
    public static $currentUserId = 2;
    public static $isAdmin = false;
    public static $manageAll = false;
}

class User
{
    public static function getId()
    {
        return OwnerState::$currentUserId;
    }

    public static function isAdmin()
    {
        return OwnerState::$isAdmin;
    }
}

class PlayLists
{
    public static function canManageAllPlaylists()
    {
        return OwnerState::$isAdmin || OwnerState::$manageAll;
    }
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\PlayListsManagerOwnerFixtures\OwnerState;

/**
 * GHSA-5qvx-p4hr-jg4m: managerPlaylists.php listed any user's private playlists (and Favorites/Watch Later)
 * for the PlaylistOwnerUsersId parameter. Only users who can manage all playlists may pick another owner.
 */
class PlayListsManagerOwnerTest extends TestCase
{
    private $requestBackup;

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/managerPlaylists.php');
        $function = self::extractOwnerFunction($source);
        eval('namespace Tests\Security\PlayListsManagerOwnerFixtures; ' . $function);
    }

    private static function extractOwnerFunction($source)
    {
        // Follow the tokenizer-based extraction used by LiveStandAloneTokenTest.
        $tokens = token_get_all($source);
        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }
            $nameIndex = $index + 1;
            while (isset($tokens[$nameIndex]) && is_array($tokens[$nameIndex])
                && in_array($tokens[$nameIndex][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $nameIndex++;
            }
            if (!isset($tokens[$nameIndex]) || !is_array($tokens[$nameIndex])
                || $tokens[$nameIndex][0] !== T_STRING || $tokens[$nameIndex][1] !== 'getPlaylistOwnerUsersId') {
                continue;
            }
            $function = '';
            $depth = 0;
            for ($position = $index; $position < count($tokens); $position++) {
                $part = $tokens[$position];
                $function .= is_array($part) ? $part[1] : $part;
                if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($part === '}' && --$depth === 0) {
                    return $function;
                }
            }
            break;
        }
        self::fail('getPlaylistOwnerUsersId() is missing or has no closing brace');
    }

    /** @dataProvider ownerFunctionSources */
    public function testExtractionPreservesTheWholeFunction($function)
    {
        $source = '<?php ' . $function . "\n\$outside = 99;";
        $this->assertSame($function, self::extractOwnerFunction($source));
    }

    public static function ownerFunctionSources()
    {
        return [
            'closing brace in string' => ["function getPlaylistOwnerUsersId() { \$label = '}'; return 2; }"],
            'opening brace in string' => ["function getPlaylistOwnerUsersId() { \$label = '{'; return 2; }"],
            'brace in comment' => ["function getPlaylistOwnerUsersId() { /* } */ return 2; }"],
            'interpolated string' => ['function getPlaylistOwnerUsersId() { $owner = 2; $label = "}{$owner}"; return $owner; }'],
            'return type' => ['function getPlaylistOwnerUsersId(): int { return 2; }'],
        ];
    }

    protected function setUp(): void
    {
        $this->requestBackup = $_REQUEST;
        $_REQUEST = [];
        OwnerState::$currentUserId = 2;
        OwnerState::$isAdmin = false;
        OwnerState::$manageAll = false;
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->requestBackup;
    }

    private function owner()
    {
        return \Tests\Security\PlayListsManagerOwnerFixtures\getPlaylistOwnerUsersId();
    }

    public function testRegularUserCannotSelectAnotherOwner()
    {
        $_REQUEST['PlaylistOwnerUsersId'] = 3;
        $this->assertSame(2, $this->owner());
    }

    public function testRegularUserGetsOwnPlaylistsWithoutParameter()
    {
        $this->assertSame(2, $this->owner());
    }

    public function testRegularUserKeepsOwnIdInPaginationLinks()
    {
        $_REQUEST['PlaylistOwnerUsersId'] = 2;
        $this->assertSame(2, $this->owner());
    }

    public function testRegularUserCannotUseUsersIdParameter()
    {
        $_REQUEST['users_id'] = 3;
        $this->assertSame(2, $this->owner());
    }

    public function testAdminCanSelectAnotherOwner()
    {
        OwnerState::$isAdmin = true;
        $_REQUEST['PlaylistOwnerUsersId'] = 3;
        $this->assertSame(3, $this->owner());
    }

    public function testAdminCanStillUseUsersIdParameter()
    {
        OwnerState::$isAdmin = true;
        $_REQUEST['users_id'] = 4;
        $this->assertSame(4, $this->owner());
    }

    public function testManageAllPlaylistsPermissionCanSelectAnotherOwner()
    {
        OwnerState::$manageAll = true;
        $_REQUEST['PlaylistOwnerUsersId'] = 3;
        $this->assertSame(3, $this->owner());
    }
}
