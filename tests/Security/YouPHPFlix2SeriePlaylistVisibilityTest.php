<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-mvgf-pqvr-74cf: plugin/YouPHPFlix2/view/modeFlixSerie.php listed the videos of any playlist that has a serie,
 * without PlayList::canSee(), so a private playlist could be listed by anyone. The YouPHPFlix2 home page
 * (modeFlixBody.php) expanded the playlist of every listed serie video the same way.
 *
 * modeFlixSerie.php runs in a separate PHP process with stub classes (the real PlayList::canSee() is copied from
 * objects/playlist.php), so no database or site configuration is loaded. Homepage tests execute the production
 * loops and stop at the member-read boundary; they do not render the entire homepage or bootstrap.
 */
class YouPHPFlix2SeriePlaylistVisibilityTest extends TestCase
{
    private const REFUSED = 'You cannot see this playlist';
    private const ALLOWED = 'PLAYLIST_MEMBERS_READ';

    private static function root()
    {
        return str_replace('\\', '/', dirname(__DIR__, 2));
    }

    private static function extractMethod($file, $signature)
    {
        $source = file_get_contents(self::root() . '/' . $file);
        $start = strpos($source, $signature);
        if ($start === false) {
            throw new \RuntimeException('Production code not found: ' . $signature);
        }
        $depth = 0;
        for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
            if ($source[$index] === '{') {
                $depth++;
            } elseif ($source[$index] === '}' && --$depth === 0) {
                break;
            }
        }
        return substr($source, $start, $index - $start + 1);
    }

    /**
     * Runs the real modeFlixSerie.php for playlist 5 and returns its output.
     */
    private function runModeFlixSerie($status, $owner, $userId, $isAdmin = false)
    {
        $state = ['status' => $status, 'owner' => $owner, 'userId' => $userId, 'isAdmin' => $isAdmin];
        $canSee = self::extractMethod('objects/playlist.php', 'public static function canSee($playlist_id, $users_id)');
        $fixtureRoot = tempnam(sys_get_temp_dir(), 'flixroot');
        unlink($fixtureRoot);
        mkdir($fixtureRoot);
        mkdir($fixtureRoot . '/objects');
        // Deliberately leave PlayList unloaded until the endpoint requires its dependency.
        file_put_contents($fixtureRoot . '/objects/playlist.php', '<?php
class PlayListStub {
    public function __construct($id) {}
    public function getStatus() { return $GLOBALS["state"]["status"]; }
    public function getUsers_id() { return $GLOBALS["state"]["owner"]; }
    public static function getAllFromPlaylistsID($id) { echo "PLAYLIST_MEMBERS_READ"; return []; }
}
class PlayList extends PlayListStub { ' . $canSee . ' }
');
        $script = '<?php
$state = json_decode(' . var_export(json_encode($state), true) . ', true);
$global = ["systemRootPath" => ' . var_export(str_replace('\\', '/', $fixtureRoot) . '/', true) . '];
class AVideoLog { public static $SECURITY = "SECURITY"; }
function _session_write_close() {}
// The real _error_log() prints nothing; printing here would send output before http_response_code().
$loggedLevels = "";
function _error_log($message, $type = "") { $GLOBALS["loggedLevels"] .= "LOG_LEVEL=" . $type; }
function __($text) { return $text; }
class User {
    public static function getId() { return $GLOBALS["state"]["userId"]; }
    public static function isAdmin() { return $GLOBALS["state"]["isAdmin"]; }
}
class Video { public static function getVideoFromSeriePlayListsId($id) { return ["id" => 7]; } }
class AVideoPlugin {
    public static function getObjectData($name) { return (object) ["pageDots" => false, "PlayListAutoPlay" => false]; }
}
register_shutdown_function(function () { echo $GLOBALS["loggedLevels"] . "HTTP_STATUS=" . (http_response_code() ?: 200); });
$_REQUEST = ["playlists_id" => "5"];
include ' . var_export(self::root() . '/plugin/YouPHPFlix2/view/modeFlixSerie.php', true) . ';
';
        $file = tempnam(sys_get_temp_dir(), 'flixserie');
        file_put_contents($file, $script);
        try {
            $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
        } finally {
            unlink($file);
            unlink($fixtureRoot . '/objects/playlist.php');
            rmdir($fixtureRoot . '/objects');
            rmdir($fixtureRoot);
        }
        return (string) $output;
    }

    public function testPrivatePlaylistIsRefusedToGuests()
    {
        $output = $this->runModeFlixSerie('private', 2, 0);
        $this->assertStringContainsString(self::REFUSED, $output);
        $this->assertStringNotContainsString(self::ALLOWED, $output);
        $this->assertStringContainsString('HTTP_STATUS=403', $output);
        $this->assertStringContainsString('LOG_LEVEL=SECURITY', $output);
    }

    public function testPrivatePlaylistIsRefusedToOtherUsers()
    {
        $this->assertStringContainsString(self::REFUSED, $this->runModeFlixSerie('private', 2, 3));
    }

    public function testPrivatePlaylistIsListedForItsOwnerAndAdmins()
    {
        $this->assertStringContainsString(self::ALLOWED, $this->runModeFlixSerie('private', 2, 2));
        $this->assertStringContainsString(self::ALLOWED, $this->runModeFlixSerie('private', 2, 3, true));
    }

    public function testPublicAndUnlistedPlaylistsStayListedForGuests()
    {
        $this->assertStringContainsString(self::ALLOWED, $this->runModeFlixSerie('public', 2, 0));
        $this->assertStringContainsString(self::ALLOWED, $this->runModeFlixSerie('unlisted', 2, 0));
    }

    public function testSpecialPlaylistsRetainOwnerAndAdminAccessOnly()
    {
        foreach (['favorite', 'watch_later'] as $status) {
            foreach ([0, 3] as $userId) {
                $output = $this->runModeFlixSerie($status, 2, $userId);
                $this->assertStringContainsString('HTTP_STATUS=403', $output);
                $this->assertStringNotContainsString(self::ALLOWED, $output);
            }
            $this->assertStringContainsString(self::ALLOWED, $this->runModeFlixSerie($status, 2, 2));
            $this->assertStringContainsString(self::ALLOWED, $this->runModeFlixSerie($status, 2, 3, true));
        }
    }

    public function testMatchingNumericStringOwnerIdsRemainSupported()
    {
        $output = $this->runModeFlixSerie('private', '2', '2');
        $this->assertStringContainsString(self::ALLOWED, $output);
        $this->assertStringContainsString('HTTP_STATUS=200', $output);
    }

    public function testHomePageChecksTheSeriePlaylistBeforeListingIt()
    {
        $source = file_get_contents(self::root() . '/plugin/YouPHPFlix2/view/modeFlixBody.php');
        $loop = strpos($source, 'foreach ($programs as $serie) {');
        $this->assertNotFalse($loop, 'modeFlixBody.php programs loop not found');
        $check = strpos($source, '!PlayList::canSee($serie[\'serie_playlists_id\'], User::getId())', $loop);
        $listing = strpos($source, 'PlayList::getAllFromPlaylistsID($serie[\'serie_playlists_id\'])', $loop);
        $this->assertNotFalse($check, 'modeFlixBody.php no longer checks the serie playlist');
        $this->assertNotFalse($listing);
        $this->assertLessThan($listing, $check, 'The playlist must be checked before its videos are read');
    }

    /** Execute the production foreach block, stopping at the first member read. */
    private function runHomePageLoop($file, $loopSignature, $status, $userId, $isAdmin = false)
    {
        $source = file_get_contents(self::root() . '/' . $file);
        $start = strpos($source, $loopSignature);
        $this->assertNotFalse($start);
        $loop = '';
        $depth = 0;
        $opened = false;
        $tokens = token_get_all('<?php ' . substr($source, $start));
        array_shift($tokens);
        foreach ($tokens as $token) {
            $loop .= is_array($token) ? $token[1] : $token;
            if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $opened = true;
                $depth++;
            } elseif ($token === '}' && --$depth === 0 && $opened) {
                break;
            }
        }
        $state = ['status' => $status, 'owner' => 2, 'userId' => $userId, 'isAdmin' => $isAdmin];
        $canSee = self::extractMethod('objects/playlist.php', 'public static function canSee($playlist_id, $users_id)');
        $script = '<?php
$state = ' . var_export($state, true) . ';
class User {
    public static function getId() { return $GLOBALS["state"]["userId"]; }
    public static function isAdmin() { return $GLOBALS["state"]["isAdmin"]; }
}
class MemberRead extends Exception {}
class PlayList {
    public function __construct($id) {}
    public function getStatus() { return $GLOBALS["state"]["status"]; }
    public function getUsers_id() { return $GLOBALS["state"]["owner"]; }
    public static function getAllFromPlaylistsID($id) { throw new MemberRead("MEMBERS_READ=" . $id); }
    ' . $canSee . '
}
$plRows = [["id" => 5]];
$programs = [["serie_playlists_id" => 5]];
try { ' . $loop . ' } catch (MemberRead $e) { echo $e->getMessage(); }
';
        $tempFile = tempnam(sys_get_temp_dir(), 'flixloop');
        file_put_contents($tempFile, $script);
        try {
            return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tempFile) . ' 2>&1');
        } finally {
            unlink($tempFile);
        }
    }

    public static function homePageLoops()
    {
        return [
            'Flix series' => ['plugin/YouPHPFlix2/view/modeFlixBody.php', 'foreach ($programs as $serie) {'],
            'Flix featured playlists' => ['plugin/YouPHPFlix2/view/modeFlixBody.php', 'foreach ($plRows as $pl) {'],
            'Gallery featured playlists' => ['plugin/Gallery/view/mainArea.php', 'foreach ($plRows as $pl) {'],
        ];
    }

    /** @dataProvider homePageLoops */
    public function testHomePageLoopsAuthorizeBeforeReadingMembers($file, $loop)
    {
        foreach (['private', 'favorite', 'watch_later'] as $status) {
            foreach ([0, 3] as $userId) {
                $this->assertSame('', $this->runHomePageLoop($file, $loop, $status, $userId));
            }
            $this->assertSame('MEMBERS_READ=5', $this->runHomePageLoop($file, $loop, $status, 2));
            $this->assertSame('MEMBERS_READ=5', $this->runHomePageLoop($file, $loop, $status, 3, true));
        }
        foreach (['public', 'unlisted'] as $status) {
            $this->assertSame('MEMBERS_READ=5', $this->runHomePageLoop($file, $loop, $status, 0));
        }
    }

    /**
     * Runs the production part of plugin/PlayerSkins/seo.php that builds $relatedVideos (from "$video = new Video(" to
     * the end of its first PHP block) for a video of the given type whose serie playlist is 5.
     */
    private function runSeoRelatedVideos($type, $status, $userId, $isAdmin = false, $playlistId = null)
    {
        $source = file_get_contents(self::root() . '/plugin/PlayerSkins/seo.php');
        $start = strpos($source, '$video = new Video(');
        $end = strpos($source, '?>', (int) $start);
        $this->assertNotFalse($start, 'seo.php no longer builds $video');
        $this->assertNotFalse($end);
        $block = substr($source, $start, $end - $start);
        $state = ['type' => $type, 'playlistId' => $playlistId ?? ($type === 'serie' ? 5 : 0),
            'status' => $status, 'owner' => 2, 'userId' => $userId, 'isAdmin' => $isAdmin];
        $canSee = self::extractMethod('objects/playlist.php', 'public static function canSee($playlist_id, $users_id)');
        $fixtureRoot = tempnam(sys_get_temp_dir(), 'seoroot');
        unlink($fixtureRoot);
        mkdir($fixtureRoot . '/objects', 0777, true);
        file_put_contents($fixtureRoot . '/objects/playlist.php', '<?php
class PlayList {
    public function __construct($id) {}
    public function getStatus() { return $GLOBALS["state"]["status"]; }
    public function getUsers_id() { return $GLOBALS["state"]["owner"]; }
    ' . $canSee . '
}
');
        $script = '<?php
$state = ' . var_export($state, true) . ';
$global = ["systemRootPath" => ' . var_export(str_replace('\\', '/', $fixtureRoot) . '/', true) . '];
$advancedCustom = (object) ["keywords" => ""];
$videos_id = 9;
class User {
    public static function getId() { return $GLOBALS["state"]["userId"]; }
    public static function isAdmin() { return $GLOBALS["state"]["isAdmin"]; }
    public static function canWatchVideoWithAds($id) { return true; }
}
class Video {
    public static $videoTypeSerie = "serie";
    public function __construct($title, $filename, $id) {}
    public function getType() { return $GLOBALS["state"]["type"]; }
    public function getSerie_playlists_id() { return $GLOBALS["state"]["playlistId"]; }
    public function getTitle() { return ""; }
    public function getDescription() { return ""; }
    public static function canViewStatus($id) { return true; }
    public static function getRelatedMovies($id) { return [["id" => 11, "title" => "member"]]; }
}
class AVideoPlugin { public static function loadPluginIfEnabled($name) { return false; } }
function extractKeywords($text) { return []; }
' . $block . '
echo "RELATED=" . count($relatedVideos);
';
        $tempFile = tempnam(sys_get_temp_dir(), 'seorel');
        file_put_contents($tempFile, $script);
        try {
            return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tempFile) . ' 2>&1');
        } finally {
            unlink($tempFile);
            unlink($fixtureRoot . '/objects/playlist.php');
            rmdir($fixtureRoot . '/objects');
            rmdir($fixtureRoot);
        }
    }

    public function testSeoPageOmitsMembersOfAPrivateSeriePlaylist()
    {
        $this->assertSame('RELATED=0', $this->runSeoRelatedVideos('serie', 'private', 0));
        $this->assertSame('RELATED=0', $this->runSeoRelatedVideos('serie', 'private', 3));
    }

    public function testSeoPageKeepsRelatedVideosWhenThePlaylistIsVisible()
    {
        $this->assertSame('RELATED=1', $this->runSeoRelatedVideos('serie', 'private', 2));
        $this->assertSame('RELATED=1', $this->runSeoRelatedVideos('serie', 'private', 3, true));
        $this->assertSame('RELATED=1', $this->runSeoRelatedVideos('serie', 'public', 0));
        $this->assertSame('RELATED=1', $this->runSeoRelatedVideos('serie', 'unlisted', 0));
        // A normal video's related list does not depend on any playlist.
        $this->assertSame('RELATED=1', $this->runSeoRelatedVideos('video', 'private', 0));
    }

    public function testSeoPageChecksPlaylistIdIndependentlyOfVideoType()
    {
        // Editing an existing serie's link/type does not clear its playlist association.
        foreach (['video', 'audio', 'linkVideo', 'article', '', null] as $type) {
            $this->assertSame('RELATED=0', $this->runSeoRelatedVideos($type, 'private', 0, false, 5));
            $this->assertSame('RELATED=0', $this->runSeoRelatedVideos($type, 'private', 3, false, '5'));
            $this->assertSame('RELATED=1', $this->runSeoRelatedVideos($type, 'private', 2, false, 5));
            $this->assertSame('RELATED=1', $this->runSeoRelatedVideos($type, 'public', 0, false, 5));
        }
    }
}
