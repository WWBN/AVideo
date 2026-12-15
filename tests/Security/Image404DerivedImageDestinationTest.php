<?php

namespace Tests\Security\Image404DerivedImageDestinationFixtures;

// Runs the real thumbnail/Roku block of view/img/image404.php, the real getImage404DerivedImagePath() and the real
// Video path helpers against a temporary systemRootPath. The image converters are stubbed: they record the
// destination and create the file there, so a destination outside the video folder shows up on disk.

class State
{
    public static $conversions = [];
    public static $image404Block = '';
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

function error_log($message)
{
}

function recordConversion($source, $destination)
{
    State::$conversions[] = $destination;
    if (is_dir(dirname($destination))) {
        @file_put_contents($destination, 'converted');
    }
    return true;
}

function convertThumbsIfNotExists($source, $destination)
{
    return recordConversion($source, $destination);
}

function convertImageToRoku($source, $destination)
{
    return recordConversion($source, $destination);
}

foreach ([
    'functions.php' => ['function isWindowsServer(', 'function hasLastSlash(', 'function addLastSlash('],
    'functionsFile.php' => ['function fixPath(', 'function getVideosDir('],
] as $image404HelperFile => $image404Signatures) {
    $image404HelperSource = file_get_contents(dirname(__DIR__, 2) . '/objects/' . $image404HelperFile);
    foreach ($image404Signatures as $image404Signature) {
        eval('namespace ' . __NAMESPACE__ . '; ' . extractCallable($image404HelperSource, $image404Signature));
    }
}
unset($image404HelperFile, $image404Signatures, $image404HelperSource);

$image404VideoSource = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
$image404Methods = '';
foreach ([
    'public static function getStoragePath(',
    'public static function getPaths(',
    'public static function getPathToFile(',
    'public static function getCleanFilenameFromFile(',
] as $image404Signature) {
    $image404Methods .= extractCallable($image404VideoSource, $image404Signature) . "\n";
}
eval('namespace ' . __NAMESPACE__ . '; class Video {' . $image404Methods . '}');

$image404ImagesSource = file_get_contents(dirname(__DIR__, 2) . '/objects/functionsImages.php');
if (strpos($image404ImagesSource, 'function getImage404DerivedImagePath(') !== false) {
    eval('namespace ' . __NAMESPACE__ . '; ' . extractCallable($image404ImagesSource, 'function getImage404DerivedImagePath('));
}

$image404PageSource = file_get_contents(dirname(__DIR__, 2) . '/view/img/image404.php');
$image404BlockStart = strpos($image404PageSource, '// Fetch requested image URL');
$image404BlockEnd = strpos($image404PageSource, '// If a 404 image needs to be shown');
State::$image404Block = substr($image404PageSource, $image404BlockStart, $image404BlockEnd - $image404BlockStart);
unset($image404VideoSource, $image404Methods, $image404Signature, $image404ImagesSource, $image404PageSource, $image404BlockStart, $image404BlockEnd);

/**
 * Executes the image404.php thumbnail/Roku block for one request; returns the image it would serve.
 */
function runImage404($requestURI)
{
    global $global;
    $_GET = [];
    $_SERVER['REQUEST_URI'] = $requestURI;
    $file = 'placeholder.png';
    $type = 'image/png';
    eval('namespace ' . __NAMESPACE__ . '; ' . State::$image404Block);
    return $file;
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\Image404DerivedImageDestinationFixtures\State;

use function Tests\Security\Image404DerivedImageDestinationFixtures\runImage404;

class Image404DerivedImageDestinationTest extends TestCase
{
    private $originalGlobal;
    private $originalServer;
    private $originalGet;
    private $scratchDir;
    private $root;

    protected function setUp(): void
    {
        global $global;
        $this->originalGlobal = $global;
        $this->originalServer = $_SERVER;
        $this->originalGet = $_GET;

        $this->scratchDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-image404-' . bin2hex(random_bytes(6));
        mkdir($this->scratchDir . '/install/videos/v_250101120000_vab12', 0777, true);
        mkdir($this->scratchDir . '/install/outside', 0777, true);
        mkdir($this->scratchDir . '/install/videos/ab c', 0777, true);
        $this->root = str_replace('\\', '/', realpath($this->scratchDir . '/install')) . '/';
        file_put_contents($this->root . 'videos/v_250101120000_vab12/v_250101120000_vab12.jpg', 'poster');
        file_put_contents($this->root . 'videos/ab c/ab c.jpg', 'poster');

        $global = is_array($global) ? $global : [];
        $global['systemRootPath'] = $this->root;
        $global['avideo_resolutions'] = [240, 360, 480, 540, 720, 1080, 1440, 2160];
        $GLOBALS['__getPaths'] = [];
        State::$conversions = [];
    }

    protected function tearDown(): void
    {
        global $global;
        $global = $this->originalGlobal;
        $_SERVER = $this->originalServer;
        $_GET = $this->originalGet;
        $GLOBALS['__getPaths'] = [];
        $this->removeScratchDir();
    }

    private function removeScratchDir()
    {
        $tmp = realpath(sys_get_temp_dir());
        $dir = realpath($this->scratchDir);
        if ($tmp === false || $dir === false || strpos($dir, $tmp . DIRECTORY_SEPARATOR . 'avideo-image404-') !== 0) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            // Directory links must be unlinked, not passed to rmdir() on Unix.
            $item->isLink() || !$item->isDir() ? unlink($item->getPathname()) : rmdir($item->getPathname());
        }
        rmdir($dir);
    }

    private function normalizedConversions()
    {
        return array_map(function ($path) {
            return preg_replace('#/+#', '/', str_replace('\\', '/', $path));
        }, State::$conversions);
    }

    private function videoFile($suffix)
    {
        return $this->root . "videos/v_250101120000_vab12/v_250101120000_vab12{$suffix}";
    }

    private function assertNothingWrittenOutsideVideoFolder()
    {
        $this->assertSame(['.', '..'], scandir($this->root . 'outside'));
        $this->assertSame(['.', '..', 'v_250101120000_vab12.jpg'], array_values(array_diff(
            scandir($this->root . 'videos/v_250101120000_vab12'),
            ['v_250101120000_vab12_thumbsV2.jpg', 'v_250101120000_vab12_roku.jpg']
        )));
    }

    public function testMissingThumbnailIsCreatedInTheVideoFolder()
    {
        $served = runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12_thumbsV2.jpg');

        $this->assertSame(realpath($this->videoFile('.jpg')), realpath($served));
        $this->assertSame([$this->videoFile('_thumbsV2.jpg')], $this->normalizedConversions());
        $this->assertFileExists($this->videoFile('_thumbsV2.jpg'));
    }

    public function testSubFolderInstallAndQueryStringStillUseTheVideoFolder()
    {
        $served = runImage404('/AVideo/videos/v_250101120000_vab12/v_250101120000_vab12_thumbsV2.jpg?cache=123');

        $this->assertSame(realpath($this->videoFile('.jpg')), realpath($served));
        $this->assertSame([$this->videoFile('_thumbsV2.jpg')], $this->normalizedConversions());
    }

    public function testQueryStringDoesNotChooseTheThumbnailFileName()
    {
        runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12_thumbsV2.jpg?x=.png');

        $this->assertSame([$this->videoFile('_thumbsV2.jpg')], $this->normalizedConversions());
        $this->assertNothingWrittenOutsideVideoFolder();
    }

    public function testDotDotSegmentsDoNotMoveTheThumbnailOutOfTheVideoFolder()
    {
        runImage404('/videos/../outside/v_250101120000_vab12_thumbsV2.jpg');

        $this->assertSame([$this->videoFile('_thumbsV2.jpg')], $this->normalizedConversions());
        $this->assertNothingWrittenOutsideVideoFolder();
    }

    public function testMissingRokuImageIsCreatedInTheVideoFolder()
    {
        $served = runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12_roku.jpg');

        $this->assertSame(realpath($this->videoFile('.jpg')), realpath($served));
        $this->assertSame([$this->videoFile('_roku.jpg')], $this->normalizedConversions());
        $this->assertFileExists($this->videoFile('_roku.jpg'));
    }

    public function testDotDotSegmentsDoNotMoveTheRokuImageOutOfTheVideoFolder()
    {
        runImage404('/videos/../outside/v_250101120000_vab12_roku.jpg?x=.gif');

        $this->assertSame([$this->videoFile('_roku.jpg')], $this->normalizedConversions());
        $this->assertNothingWrittenOutsideVideoFolder();
    }

    public function testInvalidFileNameWritesNothingAndServesThePlaceholder()
    {
        $served = runImage404('/videos/ab c/ab c_thumbsV2.jpg');

        $this->assertSame('placeholder.png', $served);
        $this->assertSame([], State::$conversions);
        $this->assertFileDoesNotExist($this->root . 'videos/ab c/ab c_thumbsV2.jpg');
    }

    public function testHelperRefusesNamesThatAreNotPlainFileNames()
    {
        $poster = $this->videoFile('.jpg');
        foreach (['', '..', '../v_250101120000_vab12', 'v_250101120000_vab12/x', 'a b', 'abc..', "abc\0", 'v_250101120000_vab12_thumbsV2', 'v_250101120000_vab12_Roku'] as $name) {
            $this->assertFalse(\Tests\Security\Image404DerivedImageDestinationFixtures\getImage404DerivedImagePath($name, $poster, '_thumbsV2.jpg'), $name);
        }
        $this->assertFalse(\Tests\Security\Image404DerivedImageDestinationFixtures\getImage404DerivedImagePath(null, $poster, '_roku.jpg'));
        $this->assertFalse(\Tests\Security\Image404DerivedImageDestinationFixtures\getImage404DerivedImagePath('v_250101120000_vab12', $poster, '_thumbsV2.png'));
        // The poster of another folder: the destination would not sit next to it
        $this->assertFalse(\Tests\Security\Image404DerivedImageDestinationFixtures\getImage404DerivedImagePath('v_250101120000_vab12', $this->root . 'outside/v_250101120000_vab12.jpg', '_thumbsV2.jpg'));
    }

    public function testHelperRefusesATrailingNewline()
    {
        $this->assertFalse(\Tests\Security\Image404DerivedImageDestinationFixtures\getImage404DerivedImagePath("v_250101120000_vab12\n", $this->videoFile('.jpg'), '_thumbsV2.jpg'));
    }

    public function testThumbnailPosterLookupIsUnchangedForNamesOutsideTheirOwnFolder()
    {
        // As before the change, the thumbnail branch only reads videos/<name>/<name>.jpg; a name whose poster
        // lives in another folder (resolution suffix, portrait) keeps getting the placeholder and nothing is written
        file_put_contents($this->videoFile('_720.jpg'), 'resolution poster');
        file_put_contents($this->videoFile('_portrait.jpg'), 'portrait poster');
        foreach (['_720', '_portrait'] as $variant) {
            $served = runImage404('/AVideo/videos/v_250101120000_vab12/v_250101120000_vab12' . $variant . '_thumbsV2.jpg?cache=123');
            $this->assertSame('placeholder.png', $served, $variant);
            $this->assertFileDoesNotExist($this->videoFile($variant . '_thumbsV2.jpg'));
        }
        $this->assertSame([], State::$conversions);
    }

    public function testDerivedImagesAreNeverUsedAsTheSourceOfAnotherDerivedImage()
    {
        file_put_contents($this->videoFile('_thumbsV2.jpg'), 'thumbnail');
        file_put_contents($this->videoFile('_roku.jpg'), 'roku');
        foreach (['_thumbsV2_thumbsV2.jpg', '_thumbsV2_roku.jpg', '_roku_roku.jpg', '_roku_thumbsV2.jpg', '_ROKU_roku.jpg'] as $suffix) {
            $served = runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12' . $suffix);
            $this->assertSame('placeholder.png', $served, $suffix);
        }
        $this->assertSame([], State::$conversions);
        $this->assertSame(
            ['.', '..', 'v_250101120000_vab12.jpg', 'v_250101120000_vab12_roku.jpg', 'v_250101120000_vab12_thumbsV2.jpg'],
            scandir($this->root . 'videos/v_250101120000_vab12')
        );
        // The video's own derived images are still served from its poster
        $this->assertSame(realpath($this->videoFile('.jpg')), realpath(runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12_roku.jpg')));
        $this->assertSame(realpath($this->videoFile('.jpg')), realpath(runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12_thumbs.jpg')));
    }

    public function testLegacyThumbnailServesThePosterWithoutConversion()
    {
        $served = runImage404('/AVideo/videos/v_250101120000_vab12/v_250101120000_vab12_thumbs.jpg?cache=123');

        $this->assertSame(realpath($this->videoFile('.jpg')), realpath($served));
        $this->assertSame([], State::$conversions);
    }

    public function testLegitimateFilenamesUseTheSameFoldersAsTheVideoPathHelpers()
    {
        foreach ([
            'v_250101120000_vab12',
            'video_170101120000_vab12',
            'v123456789_abcde',
            'Example_Video_YPTuniqid_5f123456789ab.12345678',
            'Trip_HD_YPTuniqid_5a1b2c3d4e5f6.12345678',
            '_YPTuniqid_5a01ef79b04ec6.24051213',
            'serie_playlists_5f1234567890a',
            'video.12345678',
            'older-video_name',
            'v_250101120000_vab12_720',
            'v_250101120000_vab12_HD',
            'v_250101120000_vab12_portrait',
        ] as $name) {
            $poster = \Tests\Security\Image404DerivedImageDestinationFixtures\Video::getPathToFile($name . '.jpg');
            if (!is_dir(dirname($poster))) {
                mkdir(dirname($poster), 0777, true);
            }
            file_put_contents($poster, 'poster');
            foreach (['_thumbsV2.jpg', '_roku.jpg'] as $suffix) {
                $destination = \Tests\Security\Image404DerivedImageDestinationFixtures\getImage404DerivedImagePath($name, $poster, $suffix);
                $this->assertNotFalse($destination, $name . $suffix);
                $this->assertSame(realpath(dirname($poster)), realpath(dirname($destination)));
                $this->assertSame($name . $suffix, basename(str_replace('\\', '/', $destination)));
                $served = runImage404('/videos/' . basename(dirname($poster)) . '/' . $name . $suffix . '?cache=123');
                if ($suffix === '_thumbsV2.jpg' && basename(dirname($poster)) !== $name) {
                    // Unchanged: the thumbnail branch reads only videos/<name>/<name>.jpg
                    $this->assertSame('placeholder.png', $served, $name . $suffix);
                    $this->assertFileDoesNotExist($destination);
                    continue;
                }
                $this->assertSame(realpath($poster), realpath($served), $name . $suffix);
                $this->assertFileExists($destination);
            }
        }
    }

    public function testSymlinkedVideosFolderKeepsDerivedImagesBesideThePoster()
    {
        global $global;
        $linkedRoot = $this->scratchDir . '/linked-install/';
        mkdir($linkedRoot);
        if (!@symlink($this->root . 'videos', $linkedRoot . 'videos')) {
            $this->markTestSkipped('Creating directory symlinks is not permitted on this host');
        }
        $global['systemRootPath'] = $linkedRoot;
        $GLOBALS['__getPaths'] = [];
        foreach (['_thumbsV2.jpg', '_roku.jpg'] as $suffix) {
            $served = runImage404('/videos/v_250101120000_vab12/v_250101120000_vab12' . $suffix);
            $this->assertSame(realpath($this->videoFile('.jpg')), realpath($served));
            $this->assertFileExists($this->videoFile($suffix));
        }
        // Exercise teardown here too: a directory symlink must not make cleanup fail.
        // Its target stays present until the link is removed, regardless of iteration order.
        $this->assertTrue(symlink($linkedRoot, $linkedRoot . 'self'));
        $this->removeScratchDir();
        $this->assertDirectoryDoesNotExist($this->scratchDir);
    }

    public function testImage404NoLongerBuildsTheDestinationFromTheRequest()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/img/image404.php');
        $this->assertStringNotContainsString('{$global[\'systemRootPath\']}{$imageURL}', $source);
        $this->assertSame(2, substr_count($source, 'getImage404DerivedImagePath('));
    }
}
