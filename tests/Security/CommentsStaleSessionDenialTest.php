<?php

namespace Tests\Security\CommentsStaleSessionDenialFixtures;

class State
{
    public static $sessionCache = [];
    public static $viewerGroups = [];
    public static $isAdmin = false;
}

class ObjectYPT
{
    public static function getSessionCache($name, $lifetime = 60) { return State::$sessionCache[$name] ?? null; }
    public static function setSessionCache($name, $value) { State::$sessionCache[$name] = $value; }
}

class PlaybackAccess
{
    public static function isAllowed($videos_id, $users_id = null) { return true; }
}

class Video
{
    const STATUS_INACTIVE = 'i';
    public function __construct($title = '', $filename = '', $id = 0) {}
    public function getStatus() { return 'a'; }
    public function getUsers_id() { return 1; }
}

class AVideoPlugin
{
    // The plugin answer has its own session cache, so it can still be the old denial after a grant.
    public static function userCanWatchVideo($users_id, $videos_id) { return false; }
}

class UserGroups
{
    public static function getVideosAndCategoriesUserGroups($videos_id) { return [['id' => 5]]; }
    public static function getUserGroups($users_id) { return State::$viewerGroups; }
}

class Comment
{
    public static function getAllComments($videos_id) { return [['id' => 99, 'users_id' => 7]]; }
    public static function getTotalComments($videos_id) { return 1; }
}

function isVideo() { return false; }

$staleDenialRead = function ($file) {
    return file_get_contents(dirname(__DIR__, 2) . '/' . $file);
};
$staleDenialUser = $staleDenialRead('objects/user.php');
$staleDenialStart = strpos($staleDenialUser, 'private static function setCacheWatchVideo(');
$staleDenialEnd = strpos($staleDenialUser, 'public static function canWatchVideoWithAds(', (int) $staleDenialStart);
$staleDenialApi = $staleDenialRead('plugin/API/API.php');
$staleDenialTotal = strpos($staleDenialApi, "\$rows[\$key]['commentsTotal'] = Comment::getTotalComments(");
$staleDenialFrom = strrpos(substr($staleDenialApi, 0, (int) $staleDenialTotal), "\$rows[\$key]['comments'] = ");
$staleDenialTo = strpos($staleDenialApi, "\$rows[\$key]['subscribers']", (int) $staleDenialTotal);
if (!$staleDenialStart || !$staleDenialEnd || !$staleDenialTotal || !$staleDenialFrom || !$staleDenialTo) {
    throw new \RuntimeException('Production comment access code not found');
}
eval('namespace ' . __NAMESPACE__ . '; class User {
    public function __construct($id = 0) {}
    public function getStatus() { return "a"; }
    public function getNameIdentificationBd() { return "author"; }
    public static function getPhoto($id) { return ""; }
    public static function getId() { return 3; }
    public static function isLogged() { return true; }
    public static function isAdmin($id = null) { return State::$isAdmin; }
    ' . substr($staleDenialUser, $staleDenialStart, $staleDenialEnd - $staleDenialStart) . '
}
function attachComments($row) {
    $isAPISecretValid = false;
    $key = 0;
    $rows = [$row];
    ' . substr($staleDenialApi, $staleDenialFrom, $staleDenialTo - $staleDenialFrom) . '
    return $rows[0];
}');
$staleDenialFilter = $staleDenialRead('objects/functionsSecurity.php');
$staleDenialFrom = strpos($staleDenialFilter, 'function filterCachedVideoListResponse(');
$staleDenialTo = strpos($staleDenialFilter, 'function forbiddenPageIfCannotWatchVideo(', $staleDenialFrom);
eval('namespace ' . __NAMESPACE__ . '; ' . substr($staleDenialFilter, $staleDenialFrom, $staleDenialTo - $staleDenialFrom));
unset($staleDenialFilter);
unset($staleDenialRead, $staleDenialUser, $staleDenialStart, $staleDenialEnd, $staleDenialApi, $staleDenialTotal, $staleDenialFrom, $staleDenialTo);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\CommentsStaleSessionDenialFixtures\State;
use Tests\Security\CommentsStaleSessionDenialFixtures\User;
use function Tests\Security\CommentsStaleSessionDenialFixtures\attachComments;
use function Tests\Security\CommentsStaleSessionDenialFixtures\filterCachedVideoListResponse;

/**
 * GHSA-cj8c-xh77-c6mp: get_api_video() keeps its list for one hour, so the comments it stores must not come
 * from a denial the session remembered before the viewer got access. Runs the production canWatchVideo().
 */
class CommentsStaleSessionDenialTest extends TestCase
{
    protected function setUp(): void
    {
        State::$sessionCache = [];
        State::$viewerGroups = [];
        State::$isAdmin = false;
    }

    public static function grants()
    {
        yield 'group' => [[['id' => 5]], false];
        yield 'admin' => [[], true];
    }

    /** @dataProvider grants */
    public function testListBuiltAfterAGrantHasCommentsInTheSameSession($groups, $isAdmin)
    {
        $row = attachComments(['id' => 7]);
        $this->assertSame([], $row['comments']);
        $this->assertSame(1, $row['commentsTotal']);
        $this->assertFalse(State::$sessionCache['canWatchVideo7'], 'The session remembers the denial.');

        State::$viewerGroups = $groups;
        State::$isAdmin = $isAdmin;
        $this->assertFalse(User::canWatchVideo(7), 'The cached answer is still the old one.');
        $this->assertSame(99, attachComments(['id' => 7])['comments'][0]['id']);
    }

    /** @dataProvider grants */
    public function testOuterCacheDoesNotStripNewlyGrantedComments($groups, $isAdmin)
    {
        $row = (object) ['id' => 7, 'filename' => 'movie', 'comments' => [['id' => 99]], 'commentsTotal' => 1];
        $section = (object) ['endpointResponse' => (object) ['rows' => [$row]]];
        $denied = filterCachedVideoListResponse($section, true, false);
        $this->assertSame([], $denied->endpointResponse->rows[0]->comments);
        State::$viewerGroups = $groups;
        State::$isAdmin = $isAdmin;
        // An internal HTTP request can refresh the section while the parent still has its old session data.
        $this->assertFalse(User::canWatchVideo(7));
        $granted = filterCachedVideoListResponse($section, true, false);
        $this->assertSame([['id' => 99]], $granted->endpointResponse->rows[0]->comments);
    }

    public static function endpointGrants()
    {
        foreach (['videosAndroid', 'playlistsVideos'] as $endpoint) {
            foreach (self::grants() as $name => $grant) {
                yield "$endpoint $name" => [$endpoint, ...$grant];
            }
        }
    }

    /** @dataProvider endpointGrants */
    public function testMobileAndPlaylistRowsRespectAGrantInTheSameSession($endpoint, $groups, $isAdmin)
    {
        State::$viewerGroups = $groups;
        State::$isAdmin = $isAdmin;
        State::$sessionCache = ['canWatchVideo7' => false];
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/' . $endpoint . '.json.php');
        $start = strpos($source, "\$videos[\$key]['comments'] = ");
        $end = strpos($source, "\$videos[\$key]['commentsTotal'] = ", $start);
        $key = 0;
        $videos = [['id' => 7]];
        eval('namespace Tests\Security\CommentsStaleSessionDenialFixtures; ' . substr($source, $start, $end - $start));
        $this->assertSame([['id' => 99, 'users_id' => 7]], $videos[0]['comments'], $endpoint);
    }
}
