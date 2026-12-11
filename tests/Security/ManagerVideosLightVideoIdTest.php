<?php

namespace Tests\Security\ManagerVideosLightVideoIdFixtures;

// GHSA-q8hc-j7h7-xq6v: view/managerVideosLight.php checks Video::canEdit() on videos_id, but its
// includes (head.php, managerVideosLight_imageTime.php, PlayerSkins/saveThumbnail.php) pick the
// video again with getVideos_id(), which prefers the v= id on player pages (imageTime=1).
// This test runs the page's real prologue, the real imageTime include and the real saveThumbnail
// include together with the real getVideos_id()/setVideos_id()/isVideo()/getVideoIDFromURL(),
// using in-memory stubs only. It never loads the site configuration and never writes files.

class State
{
    public static $userId;
    public static $selfURI;
    public static $constructed;
    public static $mediaTags;
}

class Forbidden extends \RuntimeException {}

function forbiddenPage($message, $log = false) { throw new Forbidden($message); }
function getSelfURI() { return State::$selfURI; }
function isPlayList() { return false; }
function isEmbed() { return false; }
function isLive() { return false; }
function videosHashToID($id) { return $id; }
function getURL($path) { return $path; }
function __($text) { return $text; }

class AVideoPlugin
{
    public static function isEnabledByName($name) { return false; }
    public static function loadPlugin($name) { return false; }
}

class Video
{
    const OWNER_ID = 2;
    const OWNED_VIDEO = 900;

    public static function canEdit($videos_id, $users_id = 0)
    {
        return State::$userId === 1 || (State::$userId === self::OWNER_ID && intval($videos_id) === self::OWNED_VIDEO);
    }
    private $id;
    public function __construct($title = '', $filename = '', $id = 0) { $this->id = $id; State::$constructed[] = $id; }
    public function getTitle() { return 'title'; }
    public function getDescription() { return 'description'; }
    public function getCategories_id() { return 1; }
    public function getFilename() { return 'file_' . $this->id; }
    public static function getPoster($id) { return 'poster_' . $id . '.jpg'; }
    public static function getVideoLight($id) { return ['filename' => 'file_' . $id]; }
    public static function getVideoFromCleanTitle($name) { return false; }
    public static function getIdFromVideoVar($video) { return 0; }
}

class PlayerSkins
{
    public static function getPlaysinline() { return ''; }
    public static function getMediaTag($filename)
    {
        State::$mediaTags[] = $filename;
        return '';
    }
}

function extractFunction($file, $signature)
{
    $source = file_get_contents($file);
    $start = strpos($source, $signature);
    if ($start === false || strpos($source, $signature, $start + 1) !== false) {
        throw new \RuntimeException('Function not found exactly once: ' . $signature);
    }
    $depth = 0;
    for ($i = strpos($source, '{', $start); $i < strlen($source); $i++) {
        if ($source[$i] === '{') {
            $depth++;
        } elseif ($source[$i] === '}' && --$depth === 0) {
            return substr($source, $start, $i - $start + 1);
        }
    }
    throw new \RuntimeException('Unclosed function: ' . $signature);
}

// Template code up to $endMarker, minus the listed include lines. Fails instead of ever evaluating
// an include, so a changed include line can never load the real site configuration.
function templateSource($relativePath, $endMarker, array $includeLines)
{
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath);
    $end = ($endMarker === null) ? strlen($source) : strpos($source, $endMarker);
    if ($end === false) {
        throw new \RuntimeException('Unexpected layout: ' . $relativePath);
    }
    $source = substr($source, 0, $end);
    foreach ($includeLines as $line) {
        $source = str_replace($line, '', $source, $count);
        if ($count !== 1) {
            throw new \RuntimeException('Include line not found in ' . $relativePath . ': ' . $line);
        }
    }
    if (preg_match('/\b(require|include)(_once)?\b/i', $source)) {
        throw new \RuntimeException('Template still includes a file: ' . $relativePath);
    }
    return $source;
}

$functionsFile = dirname(__DIR__, 2) . '/objects/functions.php';
eval('namespace ' . __NAMESPACE__ . ';'
    . extractFunction($functionsFile, 'function getVideos_id($returnPlaylistVideosIDIfIsSerie')
    . extractFunction($functionsFile, 'function setVideos_id($videos_id)')
    . extractFunction($functionsFile, 'function isVideo()')
    . extractFunction($functionsFile, 'function getVideoIDFromURL($url)'));

class ManagerVideosLightVideoIdTest extends \PHPUnit\Framework\TestCase
{
    private $savedRequest;

    protected function setUp(): void
    {
        $this->savedRequest = $_REQUEST;
        unset($GLOBALS['_getVideos_id'], $GLOBALS['isModeYouTube']);
        State::$constructed = [];
        State::$mediaTags = [];
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->savedRequest;
        unset($GLOBALS['_getVideos_id'], $GLOBALS['isModeYouTube']);
    }

    /** @dataProvider pageCases */
    public function testEveryPartOfThePageUsesTheCheckedVideo($userId, array $params)
    {
        $result = $this->runPage($userId, $params);

        $this->assertFalse($result['denied']);
        $this->assertSame([Video::OWNED_VIDEO], State::$constructed, 'title/description/meta video');
        // What head.php (SEO tags, mediaId, ogSite()) reads.
        $this->assertSame(Video::OWNED_VIDEO, $result['headVideosId']);
        if (!empty($params['imageTime'])) {
            $this->assertSame(['file_' . Video::OWNED_VIDEO], State::$mediaTags, 'imageTime player source');
            $this->assertStringContainsString('videos_id: ' . Video::OWNED_VIDEO . ',', $result['output'], 'saveThumbnail target');
        }
    }

    public function testUserWhoCannotEditTheVideoIsRefusedBeforeAnyVideoIsLoaded()
    {
        $result = $this->runPage(3, ['videos_id' => Video::OWNED_VIDEO, 'imageTime' => 1, 'v' => 901]);

        $this->assertTrue($result['denied']);
        $this->assertSame([], State::$constructed);
        $this->assertSame([], State::$mediaTags);
    }

    public static function pageCases()
    {
        $owned = Video::OWNED_VIDEO;
        return [
            'owner, thumbnail in video time' => [Video::OWNER_ID, ['avideoIframe' => 1, 'videos_id' => $owned, 'imageTime' => 1]],
            'owner, thumbnail in video time, other v' => [Video::OWNER_ID, ['videos_id' => $owned, 'imageTime' => 1, 'v' => 901]],
            'owner, v before videos_id' => [Video::OWNER_ID, ['v' => 901, 'avideoIframe' => 1, 'videos_id' => $owned, 'imageTime' => 1]],
            'owner, thumbnail upload, other v' => [Video::OWNER_ID, ['videos_id' => $owned, 'image' => 1, 'v' => 901]],
            'owner, metadata edit' => [Video::OWNER_ID, ['avideoIframe' => 1, 'videos_id' => $owned, 'image' => 0]],
            'owner, metadata edit, other v' => [Video::OWNER_ID, ['videos_id' => $owned, 'v' => 901]],
            'administrator, thumbnail in video time, other v' => [1, ['videos_id' => $owned, 'imageTime' => 1, 'v' => 901]],
        ];
    }

    private function runPage($userId, array $params)
    {
        State::$userId = $userId;
        State::$selfURI = 'https://example.test/view/managerVideosLight.php?' . http_build_query($params);
        $_REQUEST = $params;

        $prologue = templateSource('view/managerVideosLight.php', '<!DOCTYPE html>', [
            "require_once '../videos/configuration.php';",
        ]);
        $imageTime = templateSource('view/managerVideosLight_imageTime.php', "include __DIR__.'/../plugin/PlayerSkins/saveThumbnail.php';", []);
        $saveThumbnail = templateSource('plugin/PlayerSkins/saveThumbnail.php', null, []);

        $denied = false;
        $headVideosId = null;
        ob_start();
        try {
            // The page runs at file scope, where $isModeYouTube is the global read by isVideo().
            eval('namespace ' . __NAMESPACE__ . '; global $isModeYouTube; ?>' . $prologue);
            $headVideosId = getVideos_id();
            if (!empty($params['imageTime'])) {
                eval('namespace ' . __NAMESPACE__ . '; ?>' . $imageTime);
                eval('namespace ' . __NAMESPACE__ . '; ?>' . $saveThumbnail);
            }
        } catch (Forbidden $exception) {
            $denied = true;
        } finally {
            $output = ob_get_clean();
        }
        return ['denied' => $denied, 'headVideosId' => $headVideosId, 'output' => $output];
    }
}
