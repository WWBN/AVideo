<?php

namespace Tests\Security\VideoMetadataStatusFixtures;

class MetaState
{
    // videos_id => status; the owner of every fixture video is user 7.
    public static $statuses = [];
    public static $userId = 0;
    public static $isAdmin = false;
    public static $canModerate = false;
    public static $cache = [];
    public static $isVideoPage = false;
    public static $series = [];
    public static $canWatch = true;
    public static $passwordOk = true;
    public static $headers = [];
    public static $embedCalls = [];
}

class User
{
    public function __construct($id = 0) {}
    public function getIsAdmin() { return MetaState::$isAdmin; }
    public static function getId() { return MetaState::$userId; }
    public static function isAdmin() { return MetaState::$isAdmin; }
    public static function isLogged() { return !empty(MetaState::$userId); }
    public static function getNameIdentificationById($id) { return 'Fixture Owner'; }
    public static function canWatchVideoWithAds($id) { return MetaState::$canWatch; }
}

// Evaluated core code uses the unqualified global class name.
class stdClass extends \stdClass {}

class Permissions
{
    public static function canAdminVideos() { return false; }
    public static function canModerateVideos() { return MetaState::$canModerate; }
}

class ObjectYPT
{
    public static function getCacheGlobal($name, $lifetime = 60) { return MetaState::$cache[$name] ?? null; }
    public static function setCacheGlobal($name, $value) { MetaState::$cache[$name] = $value; }
    public static function getCacheFileName($name) { return '/fixture/private-cache/' . $name . '.cache'; }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return false; }
    public static function loadPlugin($name) {}
    public static function loadPluginIfEnabled($name) { return new CustomizeUser(); }
    public static function getEmbed($id) { MetaState::$embedCalls[] = ['hook', $id]; }
}

// Disabled age verification: the views call it before the plugin hooks.
class AgeVerification
{
    public static function requireForVideo($videos_id) { return true; }
    public static function requireForLive($users_id) { return true; }
}

class PlayLists
{
    public static function isPlayListASerie($id) { return Video::getVideoLight(MetaState::$series[$id] ?? 0); }
    public static function getLink($id, $embed = false, $index = 0) { return "https://site.test/playlist/{$id}"; }
}

class CustomizeUser
{
    public static function canDownloadVideos() { return false; }
    public static function videoPasswordIsGood($id) { return MetaState::$passwordOk; }
}

class Configuration
{
    public static function getOGImage() { return 'https://site.test/site-og.png'; }
    public static function getOGImagePath() { return '/var/www/site-og.png'; }
}

class SiteConfig
{
    public function getWebSiteTitle() { return 'Fixture Site'; }
    public function getLogo() { return 'https://site.test/logo.png'; }
    public function getFavicon($url = false) { return 'https://site.test/favicon.png'; }
}

class Category { public static function getCategory($id) { return ['name' => 'Fixture']; } }

function getSEODescription($text, $max = 0) { return $text; }
function getSEOTitle($text, $max = 0) { return $text; }
function emptyHTML($text) { return trim(strip_tags((string) $text)) === ''; }
function _empty($text) { return empty($text); }
function parseVideos($url) { return $url; }
function isImageNotFound($url) { return empty($url); }
function isVideo() { return MetaState::$isVideoPage; }
function isLive($force = false) { return false; }
function isLiveLink() { return false; }
function isChannel() { return false; }
function getSelfURI() { return 'https://site.test/'; }
// getOpenGraphSite() gives the home page its listing canonical; these pages are not the home page.
function isFirstPage() { return false; }
function setVideos_id($id) { $GLOBALS['_getVideos_id'] = $id; }
function getPlayListCurrentVideosId() { return 0; }
function videosHashToID($id) { return is_numeric($id) ? intval($id) : 0; }
function getURL($url) { return $url; }
function html2plainText($text) { return strip_tags($text); }
function getimgsize($path) { return false; }
function _json_decode($text) { return json_decode($text); }
function printJSString($value, $return = false) { return json_encode($value); }
function getDeviceID() { return 'fixture-device'; }
function __($text) { return $text; }
function getSources($filename) { return '<source src="https://site.test/videos/' . $filename . '.mp4">'; }
function header($header) { MetaState::$headers[] = $header; }
class MetadataForbidden extends \RuntimeException {}
function forbiddenPage($message) { throw new MetadataForbidden($message); }
function _json_encode($value) { return json_encode($value); }
function TimeLogStart($name) { return $name; }
function TimeLogEnd(...$args) {}
function durationToSeconds($duration) { return 60; }
// The real helper asks MySQL; the fixture has no database, so read the date in the PHP time zone.
function convertDatabaseDateToUnixTime($date) { return intval(strtotime((string) $date)); }

eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents(dirname(__DIR__, 2) . '/objects/images.php'));

$metaExtract = function ($file, $signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException("{$signature} not found in {$file}");
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            return substr($source, $start, $index - $start + 1);
        }
    }
    throw new \RuntimeException("{$signature} has no end in {$file}");
};

// The real status rule (getViewableStatus + canViewStatus) with the data access replaced.
eval('namespace ' . __NAMESPACE__ . '; class Video {
    const STATUS_ACTIVE = "a";
    const STATUS_ACTIVE_AND_ENCODING = "k";
    const STATUS_INACTIVE = "i";
    const STATUS_SCHEDULED_RELEASE_DATE = "h";
    const STATUS_UNLISTED = "u";
    const STATUS_UNLISTED_BUT_SEARCHABLE = "s";
    const STATUS_FANS_ONLY = "f";
    const STATUS_UNPUBLISHED = "p";
    const STATUS_DRAFT = "c";
    const SORT_TYPE_VIEWABLE = "viewable";
    public static $videoTypeAudio = "audio", $videoTypeLinkAudio = "linkAudio", $videoTypePdf = "pdf",
        $videoTypeArticle = "article", $videoTypeImage = "image", $videoTypeEmbed = "embed",
        $videoTypeSerie = "serie", $videoTypeShort = "short", $videoTypeVideo = "video";
    public static $urlTypeShort = "URLShort";
    private $id;
    public function __construct($title = "", $filename = "", $id = 0) { $this->id = $id; }
    public function getStatus() { return MetaState::$statuses[$this->id] ?? null; }
    public static function isOwner($videos_id, $users_id = 0) { return isset(MetaState::$statuses[$videos_id]) && $users_id === 7; }
    public static function getIdFromVideoVar($video): int { return intval($video["id"] ?? 0); }
    public function getId() { return isset(MetaState::$statuses[$this->id]) ? $this->id : null; }
    public static function unsetAddView($id) { MetaState::$embedCalls[] = ["unset", $id]; }
    public function getTitle() { return "Title{$this->id}"; }
    public function getDescription() { return "Description{$this->id}"; }
    public function getExternalOptions() { return "{}"; }
    public function getUsers_id() { return 7; }
    public function getClean_title() { return "clean{$this->id}"; }
    public function getCreated() { return "2026-01-01 10:00:00"; }
    public function getFilename() { return "v_file{$this->id}"; }
    public function getSerie_playlists_id() { return 0; }
    public static function getRelatedMovies($id) { return []; }
    public static function getHigherVideoPathFromID($id) { return "videos/v_file{$id}.mp4"; }
    public static function getTags($id) { return []; }
    public static function getImageFromFilename_($filename, $type) { return self::getImageFromFilename($filename); }
    public static function getImageFromID($id) { return (object) ["default" => ["url" => self::getPoster($id)]]; }
    public static function getLink($id, $clean = "", $embed = false) { return self::getLinkToVideo($id, $clean, $embed); }
    public static function getVideoLight($videos_id) {
        if (!isset(MetaState::$statuses[$videos_id])) {
            return false;
        }
        return ["id" => $videos_id, "title" => "Title{$videos_id}", "description" => "Description{$videos_id}",
            "filename" => "v_file{$videos_id}", "duration" => "00:01:00", "duration_in_seconds" => 60,
            "created" => "2026-01-01 10:00:00", "modified" => "2026-01-01 10:00:00", "views_count" => 3, "type" => "video"];
    }
    public static function getVideoFromCleanTitle($clean) {
        return preg_match("/^clean(\\d+)$/", $clean, $m) ? self::getVideoLight((int) $m[1]) : false;
    }
    public static function getVideo($id, ...$options) {
        return self::canViewStatus($id) ? self::getVideoLight($id) : false;
    }
    public static function getPoster($videos_id) { return "https://site.test/videos/v_file{$videos_id}/v_file{$videos_id}.jpg"; }
    public static function getItemPropDuration($duration) { return "PT0H1M0S"; }
    public static function getLinkToVideo($videos_id, $clean = "", $embed = false) { return "https://site.test/video/{$videos_id}" . ($embed ? "/embed" : ""); }
    public static function getPermaLink($videos_id) { return "https://site.test/v/{$videos_id}"; }
    public static function getCanonicalLink($videos_id) { return "https://site.test/video/{$videos_id}"; }
    public static function getHigestResolution($filename) { return ["url" => "https://site.test/videos/{$filename}/{$filename}.mp4"]; }
    public static function getSourceFile($filename, $type = "", $includeS3 = false, $pathOnly = false) { return ["path" => "/var/www/videos/{$filename}{$type}"]; }
    public static function getImageFromFilename($filename) {
        $url = "https://site.test/videos/{$filename}/{$filename}.jpg";
        return (object) ["posterPortraitThumbs" => "", "posterPortrait" => "", "posterPortraitPath" => "",
            "posterLandscapeThumbs" => "", "posterLandscape" => $url];
    }
    ' . $metaExtract('objects/video.php', 'public static function getViewableStatus(') . '
    ' . $metaExtract('objects/video.php', 'public static function canViewStatus(') . '
    ' . $metaExtract('objects/video.php', 'public static function canEdit(') . '
    ' . $metaExtract('objects/video.php', 'static function getSeoTags(') . '
    public static function getInfo($video) { return $video + ["identification" => "Fixture Owner", "category" => "Category{$video["id"]}"]; }
    public static function getMediaSessionPosters($videos_id) { return [512 => ["url" => self::getPoster($videos_id)]]; }
    ' . $metaExtract('objects/video.php', 'public static function getMediaSession(') . '
}');

eval('namespace ' . __NAMESPACE__ . '; class PlaylistMediaConsumer {
    ' . $metaExtract('plugin/PlayLists/PlayLists.php', 'static function videosToPlaylist(') . '
}');

foreach (['function getLdJson(', 'function getItemprop(', 'function getVideos_id(', 'function getVideoIDFromURL(', 'function getMediaSession('] as $metaSignature) {
    eval('namespace ' . __NAMESPACE__ . '; ' . $metaExtract('objects/functions.php', $metaSignature));
}
eval('namespace ' . __NAMESPACE__ . '; ' . $metaExtract('objects/functionsSecurity.php', 'function forbiddenPageIfCannotWatchVideo('));

$metaFooter = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayerSkins/mediaSession.php');
eval('namespace ' . __NAMESPACE__ . '; function renderMediaFooter() { ?>' . $metaFooter . '<?php }');
$metaEndpoint = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayerSkins/mediaSession.json.php');
$metaEndpoint = str_replace('exit;', 'return;', $metaEndpoint);
eval('namespace ' . __NAMESPACE__ . '; function renderMediaJson() { global $global; ?>' . $metaEndpoint . '<?php }');
$metaLatest = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/latestOrLive.php');
$metaLatestStart = strpos($metaLatest, '$objectToReturnToParentIframe->mediaSession = Video::getMediaSession(');
$metaLatestEnd = strpos($metaLatest, ';', $metaLatestStart);
eval('namespace ' . __NAMESPACE__ . '; function latestMediaPayload($id) { $video = ["id" => $id]; $objectToReturnToParentIframe = new stdClass(); '
    . substr($metaLatest, $metaLatestStart, $metaLatestEnd - $metaLatestStart + 1)
    . ' return _json_encode($objectToReturnToParentIframe); }');
unset($metaFooter, $metaEndpoint, $metaLatest, $metaLatestStart, $metaLatestEnd);
foreach (['function determineOgType(', 'function getMetaTagsContentType(', 'function getMetaTagsContentVideoType(',
    'function generateMetaTags(', 'function getOpenGraphSite(', 'function getOpenGraphVideo('] as $metaSignature) {
    eval('namespace ' . __NAMESPACE__ . '; ' . $metaExtract('objects/functionsOpenGraph.php', $metaSignature));
}

// Execute the real dispatcher without including its global-namespace dependency twice.
foreach (['function getOpenGraph(', 'function ogSite('] as $metaSignature) {
    $metaCode = $metaExtract('objects/functions.php', $metaSignature);
    $metaCode = str_replace("include_once \$global['systemRootPath'] . 'objects/functionsOpenGraph.php';", '', $metaCode);
    eval('namespace ' . __NAMESPACE__ . '; ' . $metaCode);
}

$metaOgPage = file_get_contents(dirname(__DIR__, 2) . '/view/og.php');
eval('namespace ' . __NAMESPACE__ . '; function renderOgPage() { ?>' . $metaOgPage . '<?php }');

// Execute the poster endpoint, replacing only bootstrap and process termination.
$metaPoster = file_get_contents(dirname(__DIR__, 2) . '/view/videoGetPoster.php');
$metaPoster = str_replace("require_once '../videos/configuration.php';", '', $metaPoster);
$metaPoster = str_replace('exit;', 'return;', $metaPoster);
eval('namespace ' . __NAMESPACE__ . '; function redirectPoster() { ' . substr($metaPoster, 5) . ' }');

// Execute the embed's actual selection block with the real request resolver above.
$metaEmbed = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/view/videoEmbeded.php'));
$metaEmbedStart = strpos($metaEmbed, '    $videos_id = getVideos_id();');
$metaEmbedEnd = strpos($metaEmbed, "\n}\n", $metaEmbedStart);
if ($metaEmbedStart === false || $metaEmbedEnd === false) {
    throw new \RuntimeException('Embed selection block not found');
}
eval('namespace ' . __NAMESPACE__ . '; function selectEmbeddedVideo() { $video = false; '
    . substr($metaEmbed, $metaEmbedStart, $metaEmbedEnd - $metaEmbedStart) . ' return $video; }');
$metaEmbedPreparationEnd = strpos($metaEmbed, 'if ($video[\'status\']', $metaEmbedEnd);
eval('namespace ' . __NAMESPACE__ . '; function prepareEmbeddedVideo() { $video = false; '
    . substr($metaEmbed, $metaEmbedStart, $metaEmbedEnd - $metaEmbedStart)
    . substr($metaEmbed, $metaEmbedEnd + 2, $metaEmbedPreparationEnd - $metaEmbedEnd - 2) . ' return $video; }');
unset($metaPoster, $metaEmbed, $metaEmbedStart, $metaEmbedEnd);

// The start of plugin/PlayerSkins/seo.php, up to the first HTML it prints.
$metaSeo = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayerSkins/seo.php');
$metaSeoStart = strpos($metaSeo, '$videos_id = getVideos_id();');
$metaSeoEnd = strpos($metaSeo, 'function extractKeywords', $metaSeoStart);
eval('namespace ' . __NAMESPACE__ . '; function seoRendersVideo() { '
    . substr($metaSeo, $metaSeoStart, $metaSeoEnd - $metaSeoStart) . ' return true; }');

// Render the complete SEO template with data/provider boundaries replaced above.
// Its final process exit becomes a return so PHPUnit can inspect the rendered page.
$metaKeywords = $metaExtract('plugin/PlayerSkins/seo.php', 'function extractKeywords(');
eval('namespace ' . __NAMESPACE__ . '; ' . $metaKeywords);
$metaSeo = str_replace($metaKeywords, '', $metaSeo);
$metaSeo = str_replace("require_once \$global['systemRootPath'] . 'objects/playlist.php';", '', $metaSeo);
$metaSeo = str_replace('exit;', 'return;', $metaSeo);
eval('namespace ' . __NAMESPACE__ . '; function renderSeoPage() { global $global; ?>' . $metaSeo . '<?php }');
unset($metaExtract, $metaSignature, $metaSeo, $metaSeoStart, $metaSeoEnd, $metaCode, $metaOgPage, $metaKeywords);

function capture(callable $call)
{
    ob_start();
    $returned = $call();
    return ob_get_clean() . (is_string($returned) ? $returned : '');
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoMetadataStatusFixtures\MetaState;
use Tests\Security\VideoMetadataStatusFixtures\SiteConfig;
use Tests\Security\VideoMetadataStatusFixtures\Video;
use function Tests\Security\VideoMetadataStatusFixtures\capture;
use function Tests\Security\VideoMetadataStatusFixtures\getLdJson;
use function Tests\Security\VideoMetadataStatusFixtures\getItemprop;
use function Tests\Security\VideoMetadataStatusFixtures\getOpenGraphVideo;
use function Tests\Security\VideoMetadataStatusFixtures\getVideos_id;
use function Tests\Security\VideoMetadataStatusFixtures\seoRendersVideo;
use function Tests\Security\VideoMetadataStatusFixtures\ogSite;
use function Tests\Security\VideoMetadataStatusFixtures\renderOgPage;
use function Tests\Security\VideoMetadataStatusFixtures\renderSeoPage;
use function Tests\Security\VideoMetadataStatusFixtures\redirectPoster;
use function Tests\Security\VideoMetadataStatusFixtures\selectEmbeddedVideo;
use Tests\Security\VideoMetadataStatusFixtures\ImagesPlaceHolders;
use Tests\Security\VideoMetadataStatusFixtures\PlaylistMediaConsumer;
use function Tests\Security\VideoMetadataStatusFixtures\renderMediaFooter;
use function Tests\Security\VideoMetadataStatusFixtures\renderMediaJson;
use function Tests\Security\VideoMetadataStatusFixtures\latestMediaPayload;
use Tests\Security\VideoMetadataStatusFixtures\MetadataForbidden;
use function Tests\Security\VideoMetadataStatusFixtures\prepareEmbeddedVideo;

/**
 * Page metadata must respect the current viewer's status visibility, including cached output.
 */
class VideoMetadataStatusTest extends TestCase
{
    private const ACTIVE = 1;
    private const DRAFT = 2;
    private const SCHEDULED = 3;
    private const UNPUBLISHED = 4;
    private const INACTIVE = 5;
    private const UNLISTED = 6;

    private $savedGlobals = [];

    protected function setUp(): void
    {
        foreach (['config', 'global', 'advancedCustom', '_GET', '_REQUEST', '_getVideos_id', '_getSeoTags'] as $name) {
            $this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['config'] = new SiteConfig();
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.test/', 'systemRootPath' => dirname(__DIR__, 2) . '/'];
        $GLOBALS['advancedCustom'] = (object) ['keywords' => 'Fixture keywords'];
        unset($GLOBALS['_getVideos_id'], $GLOBALS['_getSeoTags']);
        $_GET = [];
        $_REQUEST = [];
        MetaState::$statuses = [
            self::ACTIVE => 'a',
            self::DRAFT => 'c',
            self::SCHEDULED => 'h',
            self::UNPUBLISHED => 'p',
            self::INACTIVE => 'i',
            self::UNLISTED => 'u',
        ];
        MetaState::$userId = 0;
        MetaState::$isAdmin = false;
        MetaState::$canModerate = false;
        MetaState::$cache = [];
        MetaState::$isVideoPage = false;
        MetaState::$series = [];
        MetaState::$canWatch = true;
        MetaState::$passwordOk = true;
        MetaState::$headers = [];
        MetaState::$embedCalls = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    public function refusedStatusProvider(): array
    {
        return [
            'draft' => [self::DRAFT],
            'scheduled' => [self::SCHEDULED],
            'unpublished' => [self::UNPUBLISHED],
            'inactive' => [self::INACTIVE],
        ];
    }

    private function assertDescribesNothingOf(int $videos_id, string $html): void
    {
        $this->assertStringNotContainsString("Title{$videos_id}", $html);
        $this->assertStringNotContainsString("Description{$videos_id}", $html);
        $this->assertStringNotContainsString("v_file{$videos_id}", $html);
        $this->assertStringNotContainsString('application/ld+json', $html);
        $this->assertStringNotContainsString('itemprop=', $html);
    }

    private function assertDescribesVideo(int $videos_id, string $html): void
    {
        $this->assertStringContainsString("Title{$videos_id}", $html);
        $this->assertStringContainsString("Description{$videos_id}", $html);
        $this->assertStringContainsString("v_file{$videos_id}", $html);
    }

    /**
     * @dataProvider refusedStatusProvider
     */
    public function testAnonymousViewerGetsNoMetadataForRefusedStatus(int $videos_id): void
    {
        $og = capture(function () use ($videos_id) { return getOpenGraphVideo($videos_id); });
        $this->assertDescribesNothingOf($videos_id, $og);
        $this->assertStringContainsString('property="og:title" content="Fixture Site"', $og, 'OpenGraph falls back to the site metadata');
        $this->assertStringContainsString("property='og:image' content='https://site.test/site-og.png'", $og);

        $this->assertDescribesNothingOf($videos_id, capture(function () use ($videos_id) { return getLdJson($videos_id); }));
        $this->assertDescribesNothingOf($videos_id, capture(function () use ($videos_id) { return getItemprop($videos_id); }));

        $_REQUEST['videos_id'] = $videos_id;
        $this->assertSame('', seoRendersVideo(), 'seo.php stops before printing the video');
    }

    /**
     * @dataProvider refusedStatusProvider
     */
    public function testCleanTitleLookupIsCheckedToo(int $videos_id): void
    {
        $_GET['videoName'] = "clean{$videos_id}";
        $this->assertDescribesNothingOf($videos_id, capture(function () { return getLdJson(0); }));
        $this->assertDescribesNothingOf($videos_id, capture(function () { return getItemprop(0); }));
    }

    public function testCachedMetadataIsNotServedToRefusedViewer(): void
    {
        // Filled by the owner's visit.
        MetaState::$userId = 7;
        capture(function () { return getLdJson(self::DRAFT); });
        capture(function () { return getItemprop(self::DRAFT); });
        $this->assertNotEmpty(MetaState::$cache);

        MetaState::$userId = 0;
        $this->assertDescribesNothingOf(self::DRAFT, capture(function () { return getLdJson(self::DRAFT); }));
        $this->assertDescribesNothingOf(self::DRAFT, capture(function () { return getItemprop(self::DRAFT); }));
    }

    /**
     * @dataProvider refusedStatusProvider
     */
    public function testOwnerAdminAndModeratorKeepFullMetadata(int $videos_id): void
    {
        foreach (['owner', 'admin', 'moderator'] as $who) {
            MetaState::$userId = $who === 'owner' ? 7 : 99;
            MetaState::$isAdmin = $who === 'admin';
            MetaState::$canModerate = $who === 'moderator';
            MetaState::$cache = [];

            $this->assertDescribesVideo($videos_id, capture(function () use ($videos_id) { return getOpenGraphVideo($videos_id); }));
            $ldJson = capture(function () use ($videos_id) { return getLdJson($videos_id); });
            $this->assertDescribesVideo($videos_id, $ldJson);
            $this->assertStringContainsString('application/ld+json', $ldJson);
            $this->assertStringContainsString('itemprop="name"', capture(function () use ($videos_id) { return getItemprop($videos_id); }));
            $_REQUEST['videos_id'] = $videos_id;
            $this->assertTrue(seoRendersVideo(), "{$who} still gets seo.php");
        }
    }

    public function testPublicAndUnlistedVideosAreUnchangedForAnonymousViewer(): void
    {
        foreach ([self::ACTIVE, self::UNLISTED] as $videos_id) {
            $og = capture(function () use ($videos_id) { return getOpenGraphVideo($videos_id); });
            $this->assertDescribesVideo($videos_id, $og);
            $this->assertStringContainsString("content=\"https://site.test/videos/v_file{$videos_id}/v_file{$videos_id}.mp4\"", $og);
            $ldJson = capture(function () use ($videos_id) { return getLdJson($videos_id); });
            $this->assertDescribesVideo($videos_id, $ldJson);
            $this->assertStringContainsString('application/ld+json', $ldJson);
            $this->assertStringContainsString("itemprop=\"name\" content=\"Title{$videos_id}\"", capture(function () use ($videos_id) { return getItemprop($videos_id); }));
            $_REQUEST['videos_id'] = $videos_id;
            $this->assertTrue(seoRendersVideo());
        }

        $_GET['videoName'] = 'clean' . self::ACTIVE;
        $this->assertDescribesVideo(self::ACTIVE, capture(function () { return getLdJson(0); }));
    }

    public function testUploadDateIsIso8601WithTimeZoneOffset(): void
    {
        $isoDate = '/2026-01-01T10:00:00[+-][0-9]{2}:[0-9]{2}/';
        $this->assertMatchesRegularExpression('/"uploadDate":\s*"' . trim($isoDate, '/') . '"/', capture(function () { return getLdJson(self::ACTIVE); }));
        $this->assertMatchesRegularExpression('/itemprop="uploadDate" content="' . trim($isoDate, '/') . '"/', capture(function () { return getItemprop(self::ACTIVE); }));
    }

    /** @dataProvider refusedStatusProvider */
    public function testSeoTagsRespectStatusBeforeReturningOwnerCache(int $videos_id): void
    {
        MetaState::$userId = 7;
        $ownerTags = Video::getSeoTags($videos_id);
        $this->assertDescribesVideo($videos_id, $ownerTags['body']);
        $this->assertStringContainsString("Description{$videos_id}", $ownerTags['head']);
        $this->assertSame($ownerTags, Video::getSeoTags($videos_id));

        MetaState::$userId = 0;
        $deniedTags = Video::getSeoTags($videos_id);
        $this->assertSame('', $deniedTags['head']);
        $this->assertSame('', $deniedTags['body']);
        $this->assertDescribesNothingOf($videos_id, json_encode($deniedTags));

        MetaState::$userId = 7;
        $this->assertSame($ownerTags, Video::getSeoTags($videos_id));
    }

    public function testOgPageSupportsBothVideoIdParameters(): void
    {
        foreach (['v', 'videos_id'] as $parameter) {
            $_GET = $_REQUEST = [$parameter => self::ACTIVE];
            $html = capture(function () { renderOgPage(); });
            $this->assertDescribesVideo(self::ACTIVE, $html);
            $this->assertStringContainsString('application/ld+json', $html);
            $this->assertStringContainsString('twitter:title', $html);
            $this->assertStringContainsString('rel="canonical"', $html);

            $_GET = $_REQUEST = [$parameter => self::DRAFT];
            $this->assertDescribesNothingOf(self::DRAFT, capture(function () { renderOgPage(); }));
        }
    }

    public function testMissingVideoFallsBackToSiteEvenForPrivilegedViewers(): void
    {
        foreach (['anonymous', 'admin', 'moderator'] as $viewer) {
            MetaState::$isAdmin = $viewer === 'admin';
            MetaState::$userId = $viewer === 'anonymous' ? 0 : 99;
            MetaState::$canModerate = $viewer === 'moderator';
            foreach ([0, 'not-a-number', 999] as $id) {
                $html = capture(function () use ($id) { return getOpenGraphVideo($id); });
                $this->assertStringContainsString('content="Fixture Site"', $html);
                $this->assertStringNotContainsString('v_file', $html);
                $this->assertStringNotContainsString('application/ld+json', capture(function () use ($id) { return getLdJson($id); }));
                $this->assertStringNotContainsString('itemprop=', capture(function () use ($id) { return getItemprop($id); }));
            }
        }
    }

    public function testDispatcherResolvesSeriesAndCleanTitleWithStatusVisibility(): void
    {
        foreach ([self::ACTIVE, self::DRAFT] as $id) {
            unset($GLOBALS['_getVideos_id']);
            MetaState::$series = [10 => $id];
            $_REQUEST = ['playlists_id' => 10];
            $html = capture(function () { ogSite(); });
            if ($id === self::ACTIVE) {
                $this->assertDescribesVideo($id, $html);
            } else {
                $this->assertDescribesNothingOf($id, $html);
            }

            unset($GLOBALS['_getVideos_id']);
            MetaState::$isVideoPage = true;
            $_REQUEST = $_GET = ['videoName' => "clean{$id}"];
            $html = capture(function () { ogSite(); });
            if ($id === self::ACTIVE) {
                $this->assertDescribesVideo($id, $html);
            } else {
                $this->assertDescribesNothingOf($id, $html);
            }
            MetaState::$isVideoPage = false;
        }
    }

    public function testAllowedMetadataIsStillWrittenToCacheAndStatusChangesAreChecked(): void
    {
        foreach (['getLdJson', 'getItemprop'] as $name) {
            $call = '\\Tests\\Security\\VideoMetadataStatusFixtures\\' . $name;
            capture(function () use ($call) { return $call(self::ACTIVE); });
            $cached = MetaState::$cache[$name . self::ACTIVE];
            $this->assertDescribesVideo(self::ACTIVE, $cached);
            $this->assertStringContainsString($cached, capture(function () use ($call) { return $call(self::ACTIVE); }));
            MetaState::$statuses[self::ACTIVE] = 'c';
            $this->assertSame('', capture(function () use ($call) { return $call(self::ACTIVE); }));
            MetaState::$statuses[self::ACTIVE] = 'a';
        }
    }

    public function testFullSeoTemplateKeepsStatusAndPlayableSourceRules(): void
    {
        foreach ([self::ACTIVE, self::UNLISTED, self::DRAFT] as $id) {
            $_REQUEST = ['videos_id' => $id];
            $html = capture(function () { renderSeoPage(); });
            if ($id === self::DRAFT) {
                $this->assertSame('', $html);
                MetaState::$userId = 7;
                $html = capture(function () { renderSeoPage(); });
            }
            $this->assertDescribesVideo($id, $html);
            $this->assertStringContainsString('application/ld+json', $html);
            $this->assertStringContainsString('<source ', $html);
            MetaState::$userId = 0;
        }

        $_REQUEST = ['videos_id' => self::ACTIVE];
        foreach (['canWatch', 'passwordOk'] as $rule) {
            MetaState::${$rule} = false;
            $html = capture(function () { renderSeoPage(); });
            $this->assertDescribesVideo(self::ACTIVE, $html);
            $this->assertStringNotContainsString('<source ', $html);
            MetaState::${$rule} = true;
        }
    }

    public function testPagesWithoutAVideoKeepSiteMetadata(): void
    {
        $this->assertSame('', capture(function () { renderSeoPage(); }));
        $html = capture(function () { ogSite(); });
        $this->assertStringContainsString('content="Fixture Site"', $html);
        $this->assertStringNotContainsString('v_file', $html);
        $this->assertStringNotContainsString('application/ld+json', capture(function () { getLdJson(0); }));
        $this->assertStringNotContainsString('itemprop=', capture(function () { getItemprop(0); }));
    }

    /** @dataProvider refusedStatusProvider */
    public function testPosterRedirectUsesPlaceholderOnlyForStatusRefusedViewer(int $videos_id): void
    {
        $_REQUEST = ['videos_id' => $videos_id];
        foreach (['anonymous', 'other-user', 'owner', 'admin', 'moderator'] as $viewer) {
            MetaState::$userId = $viewer === 'owner' ? 7 : ($viewer === 'anonymous' ? 0 : 99);
            MetaState::$isAdmin = $viewer === 'admin';
            MetaState::$canModerate = $viewer === 'moderator';
            MetaState::$headers = [];
            $this->assertSame('', capture(function () { redirectPoster(); }));
            $expected = in_array($viewer, ['anonymous', 'other-user'], true)
                ? ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL)
                : Video::getPoster($videos_id);
            $this->assertSame(['Location: ' . $expected], MetaState::$headers);
        }
    }

    public function testPosterRedirectKeepsPublicUnlistedGroupAndPasswordBehavior(): void
    {
        foreach ([self::ACTIVE, self::UNLISTED] as $videos_id) {
            $_REQUEST = ['videos_id' => $videos_id];
            MetaState::$canWatch = MetaState::$passwordOk = false;
            MetaState::$headers = [];
            redirectPoster();
            $this->assertSame(['Location: ' . Video::getPoster($videos_id)], MetaState::$headers);
        }
    }

    /** @dataProvider refusedStatusProvider */
    public function testEmbedCleanTitleFallbackCannotBypassStatusWithConflictingRequest(int $videos_id): void
    {
        MetaState::$isVideoPage = true;
        $_GET = $_REQUEST = ['videoName' => "clean{$videos_id}"];
        $this->assertSame($videos_id, getVideos_id());
        $this->assertFalse(selectEmbeddedVideo());

        // A POST videoName overrides the GET value in PHP's normal GP request order.
        unset($GLOBALS['_getVideos_id']);
        $_GET = ['videoName' => "clean{$videos_id}"];
        $_REQUEST = ['videoName' => 'missing'];
        $this->assertEmpty(getVideos_id());
        $this->assertFalse(selectEmbeddedVideo());

        foreach (['owner', 'admin', 'moderator'] as $viewer) {
            MetaState::$userId = $viewer === 'owner' ? 7 : 99;
            MetaState::$isAdmin = $viewer === 'admin';
            MetaState::$canModerate = $viewer === 'moderator';
            $this->assertSame($videos_id, selectEmbeddedVideo()['id']);
        }
    }

    /** @dataProvider refusedStatusProvider */
    public function testMediaSessionDescribesOnlyStatusVisibleVideos(int $videos_id): void
    {
        foreach (['anonymous', 'other-user', 'owner', 'admin', 'moderator'] as $viewer) {
            MetaState::$userId = $viewer === 'owner' ? 7 : ($viewer === 'anonymous' ? 0 : 99);
            MetaState::$isAdmin = $viewer === 'admin';
            MetaState::$canModerate = $viewer === 'moderator';
            $json = json_encode(Video::getMediaSession($videos_id));
            if (in_array($viewer, ['anonymous', 'other-user'], true)) {
                $this->assertSame('{}', $json, "{$viewer} gets no media session metadata");
            } else {
                $this->assertStringContainsString("Title{$videos_id}", $json, "{$viewer} keeps the title");
                $this->assertStringContainsString("v_file{$videos_id}", $json, "{$viewer} keeps the artwork");
            }
        }
    }

    public function testMediaSessionUnchangedForPublicAndUnlistedVideos(): void
    {
        MetaState::$canWatch = MetaState::$passwordOk = false;
        foreach ([self::ACTIVE, self::UNLISTED] as $videos_id) {
            $session = Video::getMediaSession($videos_id);
            $this->assertSame("Title{$videos_id}", $session->title);
            $this->assertSame("Category{$videos_id}", $session->album);
            $this->assertStringContainsString("v_file{$videos_id}", $session->artwork[0]['src']);
        }
        $this->assertSame('{}', json_encode(Video::getMediaSession(999)));
    }

    public function testEmbedCleanTitleResolutionAndFallbackKeepVisibleVideos(): void
    {
        MetaState::$isVideoPage = true;
        foreach ([self::ACTIVE, self::UNLISTED] as $videos_id) {
            foreach (["clean{$videos_id}", 'missing'] as $requestName) {
                unset($GLOBALS['_getVideos_id']);
                $_GET = ['videoName' => "clean{$videos_id}"];
                $_REQUEST = ['videoName' => $requestName];
                $this->assertSame($videos_id, selectEmbeddedVideo()['id']);
            }
        }
    }

    public function testRefusedEmbedStopsBeforeViewStateAndPluginHooks(): void
    {
        MetaState::$isVideoPage = true;
        $_GET = ['videoName' => 'clean' . self::DRAFT];
        $_REQUEST = ['videoName' => 'missing'];
        try {
            prepareEmbeddedVideo();
            $this->fail('The refused video must stop the embed');
        } catch (MetadataForbidden $exception) {
            $this->assertSame('Video not found', $exception->getMessage());
        }
        $this->assertSame([], MetaState::$embedCalls);

        MetaState::$userId = 7;
        $this->assertSame(self::DRAFT, prepareEmbeddedVideo()['id']);
        $this->assertSame([['unset', self::DRAFT], ['hook', self::DRAFT]], MetaState::$embedCalls);
    }

    public function testEmptyMediaSessionIsSafeInEveryNamedConsumer(): void
    {
        MetaState::$isVideoPage = true;
        $_REQUEST = ['videos_id' => self::DRAFT];
        $this->assertSame('{"title":""}', trim(capture(function () { renderMediaJson(); })));
        $footer = capture(function () { renderMediaFooter(); });
        $this->assertStringContainsString('new MediaMetadata({"title":""})', $footer);
        $this->assertStringNotContainsString('v_file2', $footer);
        $this->assertSame('{"mediaSession":{}}', latestMediaPayload(self::DRAFT));
        $rows = [Video::getVideoLight(self::DRAFT) + ['categories_id' => 1]];
        $playlist = PlaylistMediaConsumer::videosToPlaylist($rows);
        $this->assertSame('{}', json_encode($playlist['videos'][0]['media_session']));

        MetaState::$userId = 7;
        $session = Video::getMediaSession(self::DRAFT);
        $this->assertSame(json_encode($session), trim(capture(function () { renderMediaJson(); })));
        $this->assertStringContainsString('new MediaMetadata(' . json_encode($session) . ')', capture(function () { renderMediaFooter(); }));
        $this->assertEquals($session, PlaylistMediaConsumer::videosToPlaylist($rows)['videos'][0]['media_session']);
        $this->assertSame(json_encode((object) ['mediaSession' => $session]), latestMediaPayload(self::DRAFT));
    }
}
