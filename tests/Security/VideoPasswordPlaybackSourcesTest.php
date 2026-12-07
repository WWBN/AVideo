<?php

namespace Tests\Security\VideoPasswordSourcesFixtures;

// GHSA-qfhq-f5r9-5p84: Video::getVideo()/getAllVideos() filter status and user groups but not video_password.
// The production snippets that turn such a row into playable sources (view/infoFromURL.php, the autoplay block of
// view/modeYoutube.php, the VOD fallback of plugin/Live/latestOrLive.php) and the password check they share with the
// watch page (CustomizeUser::getModeYouTube()/videoPasswordIsGood(), Video::verifyVideoPassword()) are extracted from
// the source and evaluated against these stubs, so videos/configuration.php and the database are never loaded.
class State
{
    public static $passwords = [];
    public static $playbackRefused = [];
    public static $statusRefused = [];
    public static $customizeUserEnabled = true;
    public static $passwordProtectionEnabled = true;
    public static $catalog = [];
}

class PasswordFormShown extends \RuntimeException
{
}

class NotFound extends \RuntimeException
{
}

// Video::verifyVideoPassword() is added from objects/video.php below.
class VideoStub
{
    const SORT_TYPE_VIEWABLENOTUNLISTED = 'viewableNotUnlisted';
    public static $videoTypeVideo = 'video';
    public static $videoTypeLinkVideo = 'linkVideo';
    private $fixtureId;
    public function __construct($title = '', $filename = '', $id = 0) { $this->fixtureId = $id; }
    public function getVideo_password() { return State::$passwords[$this->fixtureId] ?? ''; }
    public static function getVideoLight($id) { return ['id' => $id]; }
    public static function canVideoBePurchased($id) { return false; }
    public static function canViewStatus($id) { return !in_array($id, State::$statusRefused, true); }
    public static function getURLFriendly($id, $embed = false) { return 'https://example.test/' . ($embed ? 'vEmbed/' : 'video/') . $id; }
    public static function getPoster($id) { return 'poster-' . $id . '.jpg'; }
    public static function getAllVideos() { return array_slice(State::$catalog, 0, $_REQUEST['rowCount'] ?? $_POST['rowCount'] ?? count(State::$catalog)); }
}

class User
{
    public static function canWatchVideoWithAds($id) { return true; }
}

class PlaybackAccess
{
    public static function isAllowed($id) { return !in_array($id, State::$playbackRefused, true); }
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name)
    {
        return ($name === 'CustomizeUser' && State::$customizeUserEnabled) ? new CustomizeUser() : false;
    }
}

function __($text) { return $text; }
function _error_log($message) {}
function _session_start() {}
function isValidURL($url) { return false; }
function forbiddenPage($message = '') { throw new \RuntimeException('forbidden: ' . $message); }
function videoNotFound($message) { throw new NotFound($message); }
function getSources($filename, $returnArray = false) { return [['src' => 'https://example.test/videos/' . $filename . '.mp4']]; }
function getSourceFromURL($url) { return [['src' => $url]]; }
function getVideosURL_V2($filename) { return ['jpg' => ['url' => $filename . '.jpg']]; }

function extractBlock($source, $signature, $file)
{
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException("Production code not found in {$file}: {$signature}");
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

function readSource($file)
{
    return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
}

function between($source, $from, $to, $file)
{
    $start = strpos($source, $from);
    $end = $start === false ? false : strpos($source, $to, $start + strlen($from));
    if ($start === false || $end === false) {
        throw new \RuntimeException("Production snippet not found in {$file}");
    }
    return substr($source, $start + strlen($from), $end - $start - strlen($from));
}

$customizeUserSource = readSource('plugin/CustomizeUser/CustomizeUser.php');
$getModeYouTube = extractBlock($customizeUserSource, 'public function getModeYouTube($videos_id)', 'CustomizeUser.php');
// The watch page includes the password form and exits; the stub records that the form was shown instead.
$getModeYouTube = preg_replace(
    '/include\s+"\{\$global\[\'systemRootPath\'\]\}plugin\/CustomizeUser\/confirmVideoPassword\.php";\s*exit;/',
    'throw new PasswordFormShown();',
    $getModeYouTube,
    -1,
    $formReplacements
);
if ($formReplacements !== 1) {
    throw new \RuntimeException('Password form include not found in CustomizeUser::getModeYouTube()');
}
eval('namespace ' . __NAMESPACE__ . '; class CustomizeUser {'
    . ' public function getDataObject() { return (object) ["userCanProtectVideosWithPassword" => State::$passwordProtectionEnabled]; } '
    . $getModeYouTube . ' '
    . extractBlock($customizeUserSource, 'public function getEmbed($videos_id)', 'CustomizeUser.php') . ' '
    . extractBlock($customizeUserSource, 'public static function videoPasswordIsGood($videos_id)', 'CustomizeUser.php')
    . ' }');
eval('namespace ' . __NAMESPACE__ . '; class Video extends VideoStub { '
    . extractBlock(readSource('objects/video.php'), 'public static function verifyVideoPassword(', 'objects/video.php') . ' }');

$latestOrLiveSource = readSource('plugin/Live/latestOrLive.php');
if (strpos($latestOrLiveSource, 'function latestOrLiveCanPlayVOD(') !== false) {
    eval('namespace ' . __NAMESPACE__ . '; ' . extractBlock($latestOrLiveSource, 'function latestOrLiveCanPlayVOD(', 'latestOrLive.php'));
}
eval('namespace ' . __NAMESPACE__ . '; ' . extractBlock($latestOrLiveSource, 'function latestOrLiveGetPermittedVOD(', 'latestOrLive.php'));

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoPasswordSourcesFixtures as F;

class VideoPasswordPlaybackSourcesTest extends TestCase
{
    private const PASSWORD_VIDEO = 10;
    private const OPEN_VIDEO = 11;
    private const OLDER_OPEN_VIDEO = 12;

    protected function setUp(): void
    {
        $_REQUEST = [];
        $_POST = [];
        $_SESSION = [];
        F\State::$passwords = [self::PASSWORD_VIDEO => password_hash('secret', PASSWORD_BCRYPT)];
        F\State::$playbackRefused = [];
        F\State::$statusRefused = [];
        F\State::$customizeUserEnabled = true;
        F\State::$passwordProtectionEnabled = true;
        F\State::$catalog = [
            $this->row(self::PASSWORD_VIDEO),
            $this->row(self::OPEN_VIDEO),
            $this->row(self::OLDER_OPEN_VIDEO),
        ];
    }

    private function row($id)
    {
        return ['id' => $id, 'filename' => 'file' . $id, 'type' => 'video', 'title' => 'Title ' . $id,
            'users_id' => 2, 'url' => 'https://example.test/video/' . $id, 'video_password' => empty(F\State::$passwords[$id]) ? '' : '1'];
    }

    /** view/infoFromURL.php from its friendly/embed URLs to the poster: returns the JSON object. */
    private function infoFromURL($videos_id)
    {
        $file = 'view/infoFromURL.php';
        $snippet = F\between(F\readSource($file), '$obj->error = false;', '$obj->poster = ', $file);
        $run = eval('namespace Tests\Security\VideoPasswordSourcesFixtures; return function ($video, $obj) {' . $snippet . ' return $obj; };');
        return $run($this->row($videos_id), (object) ['videos_id' => $videos_id]);
    }

    /** The view/modeYoutube.php block that builds the autoplay variables printed by modeYoutubeBottomRight.php. */
    private function modeYoutubeAutoplay($videos_id)
    {
        $file = 'view/modeYoutube.php';
        $source = F\readSource($file);
        $if = F\extractBlock($source, "if (!empty(\$autoPlayVideo) && !empty(\$autoPlayVideo['filename'])", $file);
        $rest = substr($source, strpos($source, $if) + strlen($if));
        $this->assertMatchesRegularExpression('/^\s*else\s*\{/', $rest);
        $else = F\extractBlock($rest, 'else', $file);
        $run = eval('namespace Tests\Security\VideoPasswordSourcesFixtures; return function ($autoPlayVideo) {'
            . $if . ' ' . $else . ' return compact("autoPlaySources", "autoPlayURL", "autoPlayPoster", "autoPlayThumbsSprit"); };');
        return $run($this->row($videos_id));
    }

    public function autoplayAccessProvider()
    {
        return [
            'visible unprotected' => [false, false, false, true, true],
            'visible password missing' => [false, false, true, false, true],
            'visible password accepted' => [false, false, true, true, true],
            'hidden unprotected' => [true, false, false, true, true],
            'hidden password missing' => [true, false, true, false, true],
            'hidden password accepted' => [true, false, true, true, true],
            'group refused unprotected' => [false, true, false, true, true],
            'group refused password missing' => [false, true, true, false, true],
            'group refused password accepted' => [false, true, true, true, true],
            'visible password option off' => [false, false, true, false, false],
            'hidden password option off' => [true, false, true, false, false],
        ];
    }

    /** @dataProvider autoplayAccessProvider */
    public function testAutoplayCombinesStatusGroupAndPasswordRules($hidden, $groupRefused, $protected, $passwordAccepted, $passwordOption)
    {
        $id = $protected ? self::PASSWORD_VIDEO : self::OPEN_VIDEO;
        F\State::$statusRefused = $hidden ? [$id] : [];
        F\State::$playbackRefused = $groupRefused ? [$id] : [];
        F\State::$passwordProtectionEnabled = $passwordOption;
        if ($passwordAccepted) {
            $_REQUEST['video_password'] = 'secret';
        }
        $autoplay = $this->modeYoutubeAutoplay($id);
        if ($hidden || $groupRefused) {
            $this->assertSame([
                'autoPlaySources' => [], 'autoPlayURL' => '', 'autoPlayPoster' => '', 'autoPlayThumbsSprit' => '',
            ], $autoplay);
        } else {
            $sources = $protected && !$passwordAccepted && $passwordOption ? []
                : [['src' => 'https://example.test/videos/file' . $id . '.mp4']];
            $this->assertSame([
                'autoPlaySources' => $sources, 'autoPlayURL' => 'https://example.test/video/' . $id,
                'autoPlayPoster' => 'file' . $id . '.jpg', 'autoPlayThumbsSprit' => '',
            ], $autoplay);
        }
    }

    /** plugin/Live/latestOrLive.php VOD branch from the newest row to the sources it prints. */
    private function latestOrLiveVOD()
    {
        $file = 'plugin/Live/latestOrLive.php';
        $snippet = F\between(F\readSource($file), "\$video = \$videos[0];", '//var_dump($sources', $file);
        $run = eval('namespace Tests\Security\VideoPasswordSourcesFixtures; return function ($videos, $categories_id, $users_id) {'
            . ' $video = $videos[0];' . $snippet . ' return compact("video", "sources"); };');
        return $run(F\State::$catalog, 0, 0);
    }

    /** CustomizeUser::getModeYouTube(), which both the watch page and the embed (getEmbed()) run. */
    private function watchPageShowsPasswordForm($videos_id)
    {
        try {
            (new F\CustomizeUser())->getModeYouTube($videos_id);
            return false;
        } catch (F\PasswordFormShown $e) {
            return true;
        }
    }

    public function testWithoutThePasswordNoOutputHasPlayableSources()
    {
        $this->assertTrue($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO));

        $info = $this->infoFromURL(self::PASSWORD_VIDEO);
        $this->assertSame([], $info->sources);
        $this->assertSame('https://example.test/video/' . self::PASSWORD_VIDEO, $info->friendly, 'metadata is kept');

        $autoplay = $this->modeYoutubeAutoplay(self::PASSWORD_VIDEO);
        $this->assertSame([], $autoplay['autoPlaySources']);
        $this->assertSame('https://example.test/video/' . self::PASSWORD_VIDEO, $autoplay['autoPlayURL'], 'autoplay still opens the watch page');

        $vod = $this->latestOrLiveVOD();
        $this->assertSame(self::OPEN_VIDEO, $vod['video']['id'], 'falls back to the newest video this viewer may play');
        $this->assertSame('https://example.test/videos/file' . self::OPEN_VIDEO . '.mp4', $vod['sources'][0]['src']);
    }

    public function testWrongPasswordIsRefusedLikeTheWatchPage()
    {
        $_REQUEST['video_password'] = 'wrong';
        $this->assertTrue($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO));
        $this->assertSame([], $this->infoFromURL(self::PASSWORD_VIDEO)->sources);
        $this->assertSame([], $this->modeYoutubeAutoplay(self::PASSWORD_VIDEO)['autoPlaySources']);
        $this->assertSame(self::OPEN_VIDEO, $this->latestOrLiveVOD()['video']['id']);
    }

    public function testRightPasswordInTheRequestKeepsTheSources()
    {
        $_REQUEST['video_password'] = 'secret';
        $this->assertFalse($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO));
        $_SESSION = [];
        $this->assertNotEmpty($this->infoFromURL(self::PASSWORD_VIDEO)->sources);
        $this->assertNotEmpty($_SESSION['video_password_token'][self::PASSWORD_VIDEO]);
        $_SESSION = [];
        $this->assertNotEmpty($this->modeYoutubeAutoplay(self::PASSWORD_VIDEO)['autoPlaySources']);
        $this->assertNotEmpty($_SESSION['video_password_token'][self::PASSWORD_VIDEO]);
        $_SESSION = [];
        $vod = $this->latestOrLiveVOD();
        $this->assertSame(self::PASSWORD_VIDEO, $vod['video']['id']);
        $this->assertNotEmpty($vod['sources']);
        $this->assertNotEmpty($_SESSION['video_password_token'][self::PASSWORD_VIDEO]);
    }

    public function testPasswordEnteredEarlierInTheSessionKeepsTheSources()
    {
        $_SESSION['video_password_token'][self::PASSWORD_VIDEO] = hash('sha256', F\State::$passwords[self::PASSWORD_VIDEO]);
        $this->assertFalse($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO));
        $this->assertNotEmpty($this->infoFromURL(self::PASSWORD_VIDEO)->sources);
        $this->assertNotEmpty($this->modeYoutubeAutoplay(self::PASSWORD_VIDEO)['autoPlaySources']);
        $this->assertSame(self::PASSWORD_VIDEO, $this->latestOrLiveVOD()['video']['id']);
    }

    /**
     * The watch page has no owner/admin exception to the video password (videoPasswordIsGood() does not read the
     * viewer), so the owner/admin passes these outputs exactly when the watch page plays: once the password is given.
     */
    public function testOwnerAndAdminFollowTheWatchPagePasswordRule()
    {
        $this->assertSame($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO), empty($this->infoFromURL(self::PASSWORD_VIDEO)->sources));
        $_REQUEST['video_password'] = 'secret';
        $this->assertSame($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO), empty($this->infoFromURL(self::PASSWORD_VIDEO)->sources));
        $this->assertSame($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO), empty($this->modeYoutubeAutoplay(self::PASSWORD_VIDEO)['autoPlaySources']));
    }

    public function testVideosWithoutPasswordAreUnchanged()
    {
        $this->assertFalse($this->watchPageShowsPasswordForm(self::OPEN_VIDEO));
        $this->assertNotEmpty($this->infoFromURL(self::OPEN_VIDEO)->sources);
        $this->assertNotEmpty($this->modeYoutubeAutoplay(self::OPEN_VIDEO)['autoPlaySources']);

        F\State::$catalog = [$this->row(self::OPEN_VIDEO), $this->row(self::OLDER_OPEN_VIDEO)];
        $this->assertSame(self::OPEN_VIDEO, $this->latestOrLiveVOD()['video']['id']);
    }

    public function testWithoutCustomizeUserThereIsNoPasswordRuleAnywhere()
    {
        F\State::$customizeUserEnabled = false;
        $this->assertNotEmpty($this->infoFromURL(self::PASSWORD_VIDEO)->sources);
        $this->assertNotEmpty($this->modeYoutubeAutoplay(self::PASSWORD_VIDEO)['autoPlaySources']);
        $this->assertSame(self::PASSWORD_VIDEO, $this->latestOrLiveVOD()['video']['id']);
    }

    public function testPasswordProtectionOptionOffMatchesTheWatchPage()
    {
        F\State::$passwordProtectionEnabled = false;
        $this->assertFalse($this->watchPageShowsPasswordForm(self::PASSWORD_VIDEO));
        $this->assertNotEmpty($this->infoFromURL(self::PASSWORD_VIDEO)->sources);
        $this->assertNotEmpty($this->modeYoutubeAutoplay(self::PASSWORD_VIDEO)['autoPlaySources']);
        $this->assertSame(self::PASSWORD_VIDEO, $this->latestOrLiveVOD()['video']['id']);
        (new F\CustomizeUser())->getEmbed(self::PASSWORD_VIDEO);
    }

    public function testPlaybackGroupRuleStillApplies()
    {
        F\State::$playbackRefused = [self::OPEN_VIDEO];
        $this->assertSame([], $this->infoFromURL(self::OPEN_VIDEO)->sources);
        $this->assertSame([], $this->modeYoutubeAutoplay(self::OPEN_VIDEO)['autoPlaySources']);
        $this->assertSame('', $this->modeYoutubeAutoplay(self::OPEN_VIDEO)['autoPlayURL']);
        $this->assertSame(self::OLDER_OPEN_VIDEO, $this->latestOrLiveVOD()['video']['id']);
    }

    public function testNoPlayableVideoLeftIsNotFound()
    {
        F\State::$catalog = [$this->row(self::PASSWORD_VIDEO)];
        $this->expectException(F\NotFound::class);
        $this->latestOrLiveVOD();
    }

    public function testFallbackChecksTheEntireCandidateWindow()
    {
        F\State::$catalog = [];
        for ($id = 100; $id < 200; $id++) {
            F\State::$catalog[] = $this->row($id);
            if ($id < 199) {
                F\State::$passwords[$id] = F\State::$passwords[self::PASSWORD_VIDEO];
            }
        }
        $this->assertSame(199, $this->latestOrLiveVOD()['video']['id']);
    }

    public function testEmbedHookShowsTheFormUntilThePasswordIsAccepted()
    {
        try {
            (new F\CustomizeUser())->getEmbed(self::PASSWORD_VIDEO);
            $this->fail('The embed must run the password form before playback');
        } catch (F\PasswordFormShown $e) {
            $this->assertTrue(true);
        }
        $_REQUEST['video_password'] = 'secret';
        (new F\CustomizeUser())->getEmbed(self::PASSWORD_VIDEO);
        unset($_REQUEST['video_password']);
        (new F\CustomizeUser())->getEmbed(self::PASSWORD_VIDEO);
        (new F\CustomizeUser())->getEmbed(self::OPEN_VIDEO);
        $this->assertNotEmpty($_SESSION['video_password_token'][self::PASSWORD_VIDEO]);
    }

    /** The embed prints sources only after the getEmbed() hook, which runs the watch page check above. */
    public function testEmbedRunsTheWatchPagePasswordCheckBeforePrintingSources()
    {
        $embed = F\readSource('view/videoEmbeded.php');
        $hook = strpos($embed, "AVideoPlugin::getEmbed(\$video['id']);");
        $this->assertNotFalse($hook);
        $this->assertGreaterThan($hook, strpos($embed, 'getSources('));
        $getEmbed = F\extractBlock(F\readSource('plugin/CustomizeUser/CustomizeUser.php'), 'public function getEmbed($videos_id)', 'CustomizeUser.php');
        $this->assertStringContainsString('$this->getModeYouTube($videos_id);', $getEmbed);
    }
}
