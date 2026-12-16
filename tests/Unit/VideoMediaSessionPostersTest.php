<?php

namespace Tests\Unit\VideoMediaSessionPostersFixtures;

// Runs the real Video::getMediaSessionPosters(), the real getMediaSessionPosters() helper, Video::getSourceFile(),
// Video::getImageFromID(), the Video path helpers and the real constructor/load/getFilename(), against a temporary
// systemRootPath. The database row, plugins, CDN, URL builder and the image converter are stubbed: the converter records
// its arguments and writes the file it was given.

class State
{
    public static $conversions = [];
    public static $convertWrites = true;
    public static $defaultIsLandscape = true;
    public static $videos = [];
    public static $blur = false;
    public static $mp4Enabled = false;
    public static $mp4Calls = [];
    public static $mp4Writes = '';
}

function extractCallable($source, $signature)
{
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException($signature . ' not found');
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            return substr($source, $start, $index - $start + 1);
        }
    }
    throw new \RuntimeException($signature . ' has no closing brace');
}

function make_path($path)
{
}

function getCDN()
{
    return 'https://cdn.example.test/';
}

function canUseCDN($videos_id)
{
    return true;
}

function TimeLogStart($name)
{
}

function TimeLogEnd($name, $line, $limit = 0.7)
{
}

function addQueryStringParameter($url, $varname, $value)
{
    if (empty($url)) {
        return $url;
    }
    return $url . (strpos($url, '?') === false ? '?' : '&') . $varname . '=' . $value;
}

function defaultIsLandscape()
{
    return State::$defaultIsLandscape;
}

function convertImageIfNotExists($source, $destination, $width, $height, $scaleUp = true)
{
    State::$conversions[] = [$source, $destination, $width, $height];
    if (State::$convertWrites && is_dir(dirname($destination)) && !file_exists($destination)) {
        file_put_contents($destination, str_repeat('m', 2048));
    }
    // Like the real converter: the destination comes back even when nothing was written
    return $destination;
}

function getURL($relativePath, $ignoreCDN = false)
{
    // The real getURL() starts the same way (the real getRelativePath() runs here); cache and CDN parts are left out
    return 'https://site.example.test/' . getRelativePath(str_replace('\\', '/', $relativePath));
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name)
    {
        return false;
    }

    public static function isEnabledByName($name)
    {
        return $name === 'MP4ThumbsAndGif' && State::$mp4Enabled;
    }

    public static function modifyURL($source)
    {
        return $source;
    }
}

class MP4ThumbsAndGif
{
    public static function getImageIfNotExists($videos_id, $type)
    {
        State::$mp4Calls[] = [$videos_id, $type];
        if (!empty(State::$mp4Writes)) {
            file_put_contents(State::$mp4Writes, str_repeat('g', 2048));
        }
    }
}

class AgeVerification
{
    const BLUR_PARAMETER = 'ageGate';
}

class ImagesPlaceHolders
{
    public static $RETURN_URL = 2;

    public static function getVideoPlaceholder($type = 0)
    {
        return 'https://site.example.test/view/img/video-placeholder-gray.png';
    }
}

foreach ([
    'functions.php' => ['function isWindowsServer(', 'function hasLastSlash(', 'function addLastSlash(', 'function getRelativePath(', 'function getMediaSessionPosters('],
    'functionsFile.php' => ['function fixPath(', 'function getVideosDir('],
] as $mediaHelperFile => $mediaSignatures) {
    $mediaHelperSource = file_get_contents(dirname(__DIR__, 2) . '/objects/' . $mediaHelperFile);
    foreach ($mediaSignatures as $mediaSignature) {
        eval('namespace ' . __NAMESPACE__ . '; ' . extractCallable($mediaHelperSource, $mediaSignature));
    }
}

$mediaVideoSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
$mediaVideoMethods = '';
foreach ([
    'public function __construct(',
    'public function load(',
    'public function getFilename(',
    'public static function getStoragePath(',
    'public static function getPaths(',
    'public static function getPathToFile(',
    'public static function getCleanFilenameFromFile(',
    'public static function getSourceFile(',
    'public static function getImageFromID(',
    'public static function getMediaSessionPosters(',
] as $mediaSignature) {
    $mediaVideoMethods .= extractCallable($mediaVideoSource, $mediaSignature) . "\n";
}
eval('namespace ' . __NAMESPACE__ . '; class Video {
    protected $filename;
    protected $id;
    protected $rotation;
    protected $zoom;
    public static function getVideoLight($id, $refreshCache = false)
    {
        return isset(State::$videos[$id]) ? ["id" => $id, "filename" => State::$videos[$id]] : false;
    }
    public static function getVideoFromFileNameLight($fileName)
    {
        $id = array_search(self::getCleanFilenameFromFile($fileName), State::$videos, true);
        return $id === false ? false : ["id" => $id, "sites_id" => 0, "modified" => "2025-01-01 12:00:00"];
    }
    // URL-only image list, as the real getImageFromFilename() returns it (State::$blur: AgeVerification::blurRestrictedImages())
    public static function getImageFromFilename($filename, $type = "video")
    {
        $jpg = self::getSourceFile($filename, ".jpg");
        $portrait = self::getSourceFile($filename, "_portrait.jpg");
        $images = ["posterLandscape" => $jpg["url"], "posterPortrait" => $portrait["url"]];
        if (State::$blur) {
            foreach ($images as $name => $url) {
                if (!empty($url)) {
                    $images[$name] = addQueryStringParameter($url, AgeVerification::BLUR_PARAMETER, 1);
                }
            }
        }
        return $images;
    }
' . $mediaVideoMethods . '}');
unset($mediaHelperFile, $mediaSignatures, $mediaHelperSource, $mediaSignature, $mediaVideoSource, $mediaVideoMethods);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Unit\VideoMediaSessionPostersFixtures\State;
use Tests\Unit\VideoMediaSessionPostersFixtures\Video;

class VideoMediaSessionPostersTest extends TestCase
{
    private const FILENAME = 'v_250101120000_vms12';
    private const SIZES = [96, 128, 192, 256, 384, 512];

    private $originalGlobal;
    private $originalAdvancedCustom;
    private $scratchDir;
    private $root;

    protected function setUp(): void
    {
        global $global, $advancedCustom;
        $this->originalGlobal = $global;
        $this->originalAdvancedCustom = $advancedCustom;

        $this->scratchDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-media-session-' . bin2hex(random_bytes(6));
        mkdir($this->scratchDir . '/install/videos/' . self::FILENAME, 0777, true);
        $this->root = str_replace('\\', '/', realpath($this->scratchDir . '/install')) . '/';

        $global = is_array($global) ? $global : [];
        $global['systemRootPath'] = $this->root;
        $global['webSiteRootURL'] = 'https://site.example.test/';
        $global['avideo_resolutions'] = [240, 360, 480, 540, 720, 1080, 1440, 2160];
        $advancedCustom = (object) ['videosCDN' => '', 'usePreloadLowResolutionImages' => 1];

        $this->resetCaches();
        State::$conversions = [];
        State::$convertWrites = true;
        State::$defaultIsLandscape = true;
        State::$videos = [7 => self::FILENAME];
        State::$blur = false;
        State::$mp4Enabled = false;
        State::$mp4Calls = [];
        State::$mp4Writes = '';
    }

    protected function tearDown(): void
    {
        global $global, $advancedCustom;
        $global = $this->originalGlobal;
        $advancedCustom = $this->originalAdvancedCustom;
        $this->resetCaches();
        $this->removeScratchDir();
    }

    private function resetCaches()
    {
        $GLOBALS['__getPaths'] = [];
        $GLOBALS['videosPaths'] = [];
        $GLOBALS['VideoGetSourceFile'] = [];
    }

    private function removeScratchDir()
    {
        $tmp = realpath(sys_get_temp_dir());
        $dir = realpath($this->scratchDir);
        if ($tmp === false || $dir === false || strpos($dir, $tmp . DIRECTORY_SEPARATOR . 'avideo-media-session-') !== 0) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isLink() || !$item->isDir() ? unlink($item->getPathname()) : rmdir($item->getPathname());
        }
        rmdir($dir);
    }

    private function videoFile($suffix)
    {
        return $this->root . 'videos/' . self::FILENAME . '/' . self::FILENAME . $suffix;
    }

    private function writePoster($suffix)
    {
        // getSourceFile() ignores images under 1000 bytes
        file_put_contents($this->videoFile($suffix), str_repeat('p', 2048));
    }

    private function normalize($path)
    {
        return preg_replace('#/+#', '/', str_replace('\\', '/', $path));
    }

    private function assertPostersFrom($posters, $sourceSuffix)
    {
        $base = $this->videoFile(substr($sourceSuffix, 0, -4));
        $this->assertSame(self::SIZES, array_keys($posters));
        foreach ($posters as $size => $poster) {
            // URL only: no filesystem path leaves the helper
            $this->assertSame(['url'], array_keys($poster));
            $this->assertSame('https://site.example.test/videos/' . self::FILENAME . '/' . self::FILENAME . substr($sourceSuffix, 0, -4) . "_{$size}.jpg", $poster['url']);
            $this->assertFileExists("{$base}_{$size}.jpg");
        }
        $this->assertStringNotContainsString($this->root, json_encode($posters));
        $this->assertSame(array_map(function ($size) use ($sourceSuffix, $base) {
            return [$this->videoFile($sourceSuffix), "{$base}_{$size}.jpg", $size, $size];
        }, self::SIZES), array_map(function ($conversion) {
            return [$this->normalize($conversion[0]), $this->normalize($conversion[1]), $conversion[2], $conversion[3]];
        }, State::$conversions));
    }

    public function testLandscapePosterProducesAllArtworkSizes()
    {
        $this->writePoster('.jpg');

        $this->assertPostersFrom(Video::getMediaSessionPosters(7), '.jpg');
        $this->assertSame([], State::$mp4Calls);
    }

    public function testPortraitPosterIsUsedWhenItIsTheOnlyPoster()
    {
        $this->writePoster('_portrait.jpg');

        $this->assertPostersFrom(Video::getMediaSessionPosters(7), '_portrait.jpg');
    }

    public function testPortraitDefaultPrefersThePortraitPoster()
    {
        State::$defaultIsLandscape = false;
        $this->writePoster('.jpg');
        $this->writePoster('_portrait.jpg');

        $this->assertPostersFrom(Video::getMediaSessionPosters(7), '_portrait.jpg');
    }

    public function testLandscapeDefaultPrefersTheLandscapePoster()
    {
        $this->writePoster('.jpg');
        $this->writePoster('_portrait.jpg');

        $this->assertPostersFrom(Video::getMediaSessionPosters(7), '.jpg');
    }

    public function testMissingPosterReturnsNoArtworkAndConvertsNothing()
    {
        $this->assertSame([], Video::getMediaSessionPosters(7));
        $this->assertSame([], State::$conversions);
        $this->assertSame([], State::$mp4Calls);
    }

    public function testMissingPosterIsCreatedByMP4ThumbsAndGifOnce()
    {
        State::$mp4Enabled = true;
        State::$mp4Writes = $this->videoFile('.jpg');

        $this->assertPostersFrom(Video::getMediaSessionPosters(7), '.jpg');
        $this->assertSame([[7, 'jpg']], State::$mp4Calls);
    }

    public function testMP4ThumbsAndGifIsAskedOnlyOnceWhenItCreatesNothing()
    {
        State::$mp4Enabled = true;

        $this->assertSame([], Video::getMediaSessionPosters(7));
        $this->assertSame([[7, 'jpg']], State::$mp4Calls);
        $this->assertSame([], State::$conversions);
    }

    public function testExistingPosterDoesNotCallMP4ThumbsAndGif()
    {
        State::$mp4Enabled = true;
        $this->writePoster('.jpg');

        $this->assertPostersFrom(Video::getMediaSessionPosters(7), '.jpg');
        $this->assertSame([], State::$mp4Calls);
    }

    public function testBlurredPosterReturnsNoArtwork()
    {
        State::$blur = true;
        $this->writePoster('.jpg');

        $this->assertSame([], Video::getMediaSessionPosters(7));
        $this->assertSame([], State::$conversions);
    }

    public function testUnknownVideoReturnsNoArtwork()
    {
        $this->writePoster('.jpg');

        $this->assertSame([], Video::getMediaSessionPosters(999));
        $this->assertSame([], State::$conversions);
    }

    public function testFailedConversionReturnsNoArtwork()
    {
        State::$convertWrites = false;
        $this->writePoster('.jpg');

        $this->assertSame([], Video::getMediaSessionPosters(7));
        $this->assertCount(count(self::SIZES), State::$conversions);
    }

    public function testHelperNeverConvertsANonJpgSourceOverItself()
    {
        $png = $this->videoFile('.png');
        file_put_contents($png, str_repeat('p', 2048));

        $this->assertSame([], \Tests\Unit\VideoMediaSessionPostersFixtures\getMediaSessionPosters($png));
        $this->assertSame([], State::$conversions);
        $this->assertSame(str_repeat('p', 2048), file_get_contents($png));
    }
}
