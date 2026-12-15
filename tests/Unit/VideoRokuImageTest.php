<?php

namespace Tests\Unit\VideoRokuImageFixtures;

// Runs the real Video::getRokuImage(), Video::getSourceFile() and the Video path helpers, plus the real
// getImage404DerivedImagePath(), plus the real constructor/load/getFilename(), against a temporary systemRootPath.
// The database row, plugins, CDN and the
// Roku converter are stubbed: the converter records its arguments and writes the file it was given.

class State
{
    public static $conversions = [];
    public static $convertWrites = true;
    public static $defaultIsLandscape = true;
    public static $videos = [];
    public static $storagePlugin = '';
    public static $addressCalls = [];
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

function convertImageToRoku($source, $destination)
{
    State::$conversions[] = [$source, $destination];
    if (State::$convertWrites && is_dir(dirname($destination))) {
        file_put_contents($destination, str_repeat('r', 2048));
    }
    return $destination;
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name)
    {
        return $name === State::$storagePlugin ? new RemoteStorage() : false;
    }

    public static function modifyURL($source)
    {
        return $source;
    }
}

class RemoteStorage
{
    public function getDataObject()
    {
        return (object) ['enable_storage' => true, 'useS3DirectLink' => true, 'useDirectLink' => true];
    }

    public function getAddress($filename)
    {
        State::$addressCalls[] = $filename;
        return ['url' => 'https://storage.example.test/' . $filename];
    }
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
    'functions.php' => ['function isWindowsServer(', 'function hasLastSlash(', 'function addLastSlash('],
    'functionsFile.php' => ['function fixPath(', 'function getVideosDir('],
    'functionsImages.php' => ['function getImage404DerivedImagePath('],
] as $rokuHelperFile => $rokuSignatures) {
    $rokuHelperSource = file_get_contents(dirname(__DIR__, 2) . '/objects/' . $rokuHelperFile);
    foreach ($rokuSignatures as $rokuSignature) {
        eval('namespace ' . __NAMESPACE__ . '; ' . extractCallable($rokuHelperSource, $rokuSignature));
    }
}

$rokuVideoSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
$rokuVideoMethods = '';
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
    'public static function getRokuImage(',
] as $rokuSignature) {
    $rokuVideoMethods .= extractCallable($rokuVideoSource, $rokuSignature) . "\n";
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
    // URL-only image list, as the real getImageFromFilename() returns it
    public static function getImageFromFilename($filename, $type = "video")
    {
        $jpg = self::getSourceFile($filename, ".jpg");
        $portrait = self::getSourceFile($filename, "_portrait.jpg");
        return ["posterLandscape" => $jpg["url"], "posterPortrait" => $portrait["url"]];
    }
' . $rokuVideoMethods . '}');
unset($rokuHelperFile, $rokuSignatures, $rokuHelperSource, $rokuSignature, $rokuVideoSource, $rokuVideoMethods);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Unit\VideoRokuImageFixtures\State;
use Tests\Unit\VideoRokuImageFixtures\Video;

class VideoRokuImageTest extends TestCase
{
    private const FILENAME = 'v_250101120000_vab12';
    private const PLACEHOLDER = 'https://site.example.test/view/img/video-placeholder-gray.png';

    private $originalGlobal;
    private $originalAdvancedCustom;
    private $scratchDir;
    private $root;

    protected function setUp(): void
    {
        global $global, $advancedCustom;
        $this->originalGlobal = $global;
        $this->originalAdvancedCustom = $advancedCustom;

        $this->scratchDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-roku-image-' . bin2hex(random_bytes(6));
        mkdir($this->scratchDir . '/install/videos/' . self::FILENAME, 0777, true);
        mkdir($this->scratchDir . '/install/outside', 0777, true);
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
        State::$storagePlugin = '';
        State::$addressCalls = [];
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
        if ($tmp === false || $dir === false || strpos($dir, $tmp . DIRECTORY_SEPARATOR . 'avideo-roku-image-') !== 0) {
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

    private function normalizedConversions()
    {
        return array_map(function ($conversion) {
            return [$this->normalize($conversion[0]), $this->normalize($conversion[1])];
        }, State::$conversions);
    }

    private function assertOnlyVideoFolderFiles(array $expected)
    {
        $this->assertSame(['.', '..'], scandir($this->root . 'outside'));
        $this->assertSame(['.', '..', 'outside', 'videos'], scandir($this->root));
        $this->assertSame(['.', '..', self::FILENAME], scandir($this->root . 'videos'));
        $expected = array_merge(['.', '..'], $expected);
        sort($expected);
        $this->assertSame($expected, scandir($this->root . 'videos/' . self::FILENAME));
        foreach (State::$conversions as $conversion) {
            $this->assertStringStartsWith($this->root, $this->normalize($conversion[1]));
        }
    }

    private function assertRokuURL($url, $base = 'https://cdn.example.test/')
    {
        $this->assertNotSame(self::PLACEHOLDER, $url);
        $this->assertStringStartsWith($base . 'videos/' . self::FILENAME . '/' . self::FILENAME . '_roku.jpg?cache=', $url);
    }

    public function testExistingPosterIsConvertedAndTheRokuImageURLIsReturned()
    {
        $this->writePoster('.jpg');

        $url = Video::getRokuImage(7);

        $this->assertRokuURL($url);
        $this->assertSame([[$this->videoFile('.jpg'), $this->videoFile('_roku.jpg')]], $this->normalizedConversions());
        $this->assertFileExists($this->videoFile('_roku.jpg'));
        $this->assertOnlyVideoFolderFiles([self::FILENAME . '.jpg', self::FILENAME . '_roku.jpg']);
    }

    public function testExistingRokuImageIsNotConvertedAgain()
    {
        $this->writePoster('.jpg');
        file_put_contents($this->videoFile('_roku.jpg'), str_repeat('r', 2048));

        $this->assertRokuURL(Video::getRokuImage(7));
        $this->assertSame([], State::$conversions);
    }

    /** @dataProvider sourceLookupModes */
    public function testPreviouslyMissingRokuImageIsResolvedAfterConversion($includeS3)
    {
        $this->writePoster('.jpg');
        $missing = Video::getSourceFile(self::FILENAME, '_roku.jpg', $includeS3);
        $this->assertEmpty($missing['url']);

        $this->assertRokuURL(Video::getRokuImage(7));
        $this->assertFileExists($this->videoFile('_roku.jpg'));
    }

    /** @dataProvider sourceLookupModes */
    public function testRemovedRokuImageDoesNotReturnItsCachedURLWhenConversionFails($includeS3)
    {
        $this->writePoster('.jpg');
        file_put_contents($this->videoFile('_roku.jpg'), str_repeat('r', 2048));
        $cached = Video::getSourceFile(self::FILENAME, '_roku.jpg', $includeS3, true);
        $this->assertNotEmpty($cached['url']);
        unlink($this->videoFile('_roku.jpg'));
        State::$convertWrites = false;

        $url = Video::getRokuImage(7);

        $this->assertStringStartsWith('https://cdn.example.test/videos/' . self::FILENAME . '/' . self::FILENAME . '.jpg?cache=', $url);
        $this->assertFileDoesNotExist($this->videoFile('_roku.jpg'));
    }

    public static function sourceLookupModes()
    {
        return ['default' => [false], 'include storage' => [true]];
    }

    /** @dataProvider remoteStoragePlugins */
    public function testRemoteOnlyPosterIsMissingBeforeStorageAddressResolution($plugin)
    {
        State::$storagePlugin = $plugin;

        $poster = Video::getSourceFile(self::FILENAME, '.jpg', false, true);

        $this->assertFalse($poster['path']);
        $this->assertFalse($poster['url']);
        $this->assertSame(self::PLACEHOLDER, Video::getRokuImage(7));
        $this->assertSame([], State::$addressCalls);
        $this->assertSame([], State::$conversions);
    }

    public static function remoteStoragePlugins()
    {
        return array_map(function ($plugin) {
            return [$plugin];
        }, ['AWS_S3', 'Blackblaze_B2', 'FTP_Storage', 'CDN', 'YPTStorage']);
    }

    public function testMissingPosterReturnsThePlaceholderAndWritesNothing()
    {
        $this->assertSame(self::PLACEHOLDER, Video::getRokuImage(7));
        $this->assertSame([], State::$conversions);
        $this->assertOnlyVideoFolderFiles([]);
    }

    public function testUnknownVideoReturnsThePlaceholder()
    {
        $this->writePoster('.jpg');

        $this->assertSame(self::PLACEHOLDER, Video::getRokuImage(999));
        $this->assertSame([], State::$conversions);
    }

    public function testPortraitPosterIsUsedOnlyWhenPortraitIsTheDefault()
    {
        $this->writePoster('_portrait.jpg');

        $this->assertSame(self::PLACEHOLDER, Video::getRokuImage(7));
        $this->assertSame([], State::$conversions);

        $this->resetCaches();
        State::$defaultIsLandscape = false;
        $this->assertRokuURL(Video::getRokuImage(7));
        $this->assertSame([[$this->videoFile('_portrait.jpg'), $this->videoFile('_roku.jpg')]], $this->normalizedConversions());
        $this->assertOnlyVideoFolderFiles([self::FILENAME . '_portrait.jpg', self::FILENAME . '_roku.jpg']);
    }

    public function testLandscapePosterIsPreferredWhenPortraitIsTheDefault()
    {
        State::$defaultIsLandscape = false;
        $this->writePoster('.jpg');
        $this->writePoster('_portrait.jpg');

        $this->assertRokuURL(Video::getRokuImage(7));
        $this->assertSame([[$this->videoFile('.jpg'), $this->videoFile('_roku.jpg')]], $this->normalizedConversions());
    }

    public function testVideosCDNIsUsedForTheRokuImageURL()
    {
        global $advancedCustom;
        $advancedCustom->videosCDN = 'https://videos-cdn.example.test';
        $this->writePoster('.jpg');

        $this->assertRokuURL(Video::getRokuImage(7), 'https://videos-cdn.example.test/');
    }

    public function testFailedConversionReturnsThePosterURL()
    {
        State::$convertWrites = false;
        $this->writePoster('.jpg');

        $url = Video::getRokuImage(7);

        $this->assertStringStartsWith('https://cdn.example.test/videos/' . self::FILENAME . '/' . self::FILENAME . '.jpg?cache=', $url);
        $this->assertCount(1, State::$conversions);
        $this->assertOnlyVideoFolderFiles([self::FILENAME . '.jpg']);
    }

    public function testImageFromIDKeepsItsURLOnlyDefault()
    {
        $this->writePoster('.jpg');

        $images = Video::getImageFromID(7);

        $this->assertSame(['url'], array_keys($images->default));
        $this->assertStringNotContainsString($this->root, json_encode($images));
    }

    /** @dataProvider posterTypes */
    public function testRokuLookupKeepsTheRequestSourceCacheForInternalPathReaders($suffix)
    {
        State::$defaultIsLandscape = $suffix === '.jpg';
        $this->writePoster($suffix);

        $url = Video::getRokuImage(7);

        $this->assertStringNotContainsString($this->root, $this->normalize($url));
        // Unchanged getSourceFile() cache: Video::isMP3LengthValid(), PlayLists::getImage() and the PlayerSkins
        // spectrum check read 'path' from a later lookup that an earlier includePath lookup cached.
        $source = Video::getSourceFile(self::FILENAME, $suffix);
        $this->assertArrayHasKey('path', $source);
        $this->assertSame($this->videoFile($suffix), $this->normalize($source['path']));
    }

    public static function posterTypes()
    {
        return ['landscape' => ['.jpg'], 'portrait' => ['_portrait.jpg']];
    }
}
