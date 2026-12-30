<?php

namespace Tests\VideoPathsFixture;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/videoPathsFixture.php';

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name) { return false; }
}

class VideoPathsRefreshTest extends TestCase
{
    private $saved;
    private $children = [];

    protected function setUp(): void
    {
        foreach (['global', '_getCache', 'VideoGetSourceFile', 'videosPaths', '_getVideoType', 'forceDeviceType'] as $key) {
            $this->saved[$key] = $GLOBALS[$key] ?? null;
            unset($GLOBALS[$key]);
        }
        State::$root = sys_get_temp_dir() . '/avideo-paths-' . bin2hex(random_bytes(8));
        mkdir(State::$root . '/permanentCache', 0700, true);
        touch(State::$root . '/events');
        State::$device = 'web';
        State::$variant = '';
        State::$now = null;
        State::$lifetime = 0;
        State::$failedName = '';
        State::$throwOnLaunch = false;
        State::$denyMain = State::$fail = false;
        State::$media = ['mp4' => [720 => 'clip.mp4'], 'mp3' => 'clip.mp3'];
        $GLOBALS['global'] = ['systemRootPath' => State::$root . '/', 'webSiteRootURL' => 'https://fixture.invalid/'];
        unset($GLOBALS['_getVideoType']['clip']);
    }

    protected function tearDown(): void
    {
        touch(State::$root . '/release');
        touch(State::$root . '/go');
        foreach ($this->children as $child) {
            if (is_resource($child)) {
                proc_close($child);
            }
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(State::$root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir(State::$root);
        foreach ($this->saved as $key => $value) {
            if ($value === null) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }
    }

    private function child($mode, $argument)
    {
        $child = proc_open([PHP_BINARY, __DIR__ . '/videoPathsFixture.php', State::$root, $mode, $argument], [], $pipes);
        $this->assertIsResource($child);
        $this->children[] = $child;
        return $child;
    }

    private function seed($name = 'clip', $age = 601)
    {
        $file = State::$root . '/permanentCache/getVideosPaths_' . $name . '_0.tmp';
        file_put_contents($file, json_encode(['mp4' => [720 => 'old.mp4']]));
        touch($file, time() - $age);
        clearstatcache();
        return $file;
    }

    private function tickets()
    {
        return array_map(function ($line) {
            $this->assertMatchesRegularExpression('/ [0-9a-f]+$/', $line);
            return substr(strrchr($line, ' '), 1);
        }, file(State::$root . '/commands', FILE_IGNORE_NEW_LINES));
    }

    public function testRokuSourceAndTypeShareOneRefreshAndKeepTheOldSource()
    {
        $this->seed();
        $this->assertSame('old.mp4', Video::getSourceFileURL('clip', false, 'video'));
        $this->assertSame('MP4', Video::getVideoTypeText('clip'));
        $this->assertSame(1, State::events('launch'));
        $this->assertSame(0, State::events('compute'));
        $counts = VideoPathsRefresh::drain($this->tickets()[0]);
        $this->assertSame(['computed' => 1, 'temporary' => 1, 'main' => 1], $counts);
        $this->assertSame(1, State::events('compute'));
        $this->assertSame(1, State::events('main'));
        $this->assertSame('clip.mp4', Video::getSourceFileURL('clip', false, 'video'));
        $this->assertSame('clip.mp3', Video::getSourceFileURL('clip', false, 'audio'));
        $this->assertSame(1, State::events('launch'));
    }

    public function testConcurrentReadersAndSlowOwner()
    {
        $this->seed();
        $readers = [];
        for ($i = 0; $i < 6; $i++) {
            $readers[] = $this->child('reader', (string)$i);
        }
        foreach ($readers as $i => $reader) {
            waitFor('ready' . $i);
        }
        touch(State::$root . '/go');
        foreach ($readers as $reader) {
            $this->assertSame(0, proc_close($reader));
        }
        $this->assertSame(1, State::events('launch'));
        $runner = $this->child('worker', $this->tickets()[0]);
        waitFor('started');
        State::$now = time() + 120;
        Video::getVideosPaths('clip');
        $this->assertSame(1, State::events('launch'));
        touch(State::$root . '/release');
        $this->assertSame(0, proc_close($runner));
        $this->assertSame(1, State::events('compute'));
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(1, State::events('launch'));
    }

    public function testDistinctVideosDrainWithoutMoreRequests()
    {
        State::$denyMain = true;
        for ($i = 0; $i < 24; $i++) {
            $this->seed('clip' . $i);
            Video::getVideosPaths('clip' . $i);
        }
        $this->assertLessThanOrEqual(2, State::events('launch'));
        $completed = 0;
        foreach ($this->tickets() as $ticket) {
            $counts = VideoPathsRefresh::drain($ticket);
            $this->assertSame(0, $counts['main']);
            $completed += $counts['temporary'];
        }
        $this->assertSame(24, $completed);
        $this->assertSame(24, State::events('compute'));
        for ($i = 0; $i < 24; $i++) {
            $this->assertSame(State::$media, Video::getVideosPaths('clip' . $i));
        }
        $this->assertLessThanOrEqual(2, State::events('launch'));
    }

    public function testColdMissFreshFallbackInvalidDataAndForcedRefresh()
    {
        State::$denyMain = true;
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(1, State::events('compute'));
        $this->assertSame(0, State::events('dispatch'));
        $file = glob(State::$root . '/permanentCache/*.tmp')[0];
        foreach (['', '{', 'null', '42', '"string"', '{"mp4":"invalid"}', '{"mp3":[]}', '{"bad":42}'] as $bad) {
            file_put_contents($file, $bad);
            $this->assertSame(State::$media, Video::getVideosPaths('clip'));
            $this->assertSame(State::$media, json_decode(file_get_contents($file), true));
        }
        State::$media = ['m3u8' => ['url' => 'changed.m3u8']];
        $this->assertSame(State::$media, Video::getVideosPaths('clip', false, 0, true));
        $this->assertSame('changed.m3u8', Video::getSourceFileURL('clip'));
        $GLOBALS['global']['disableAsyncGetVideosPaths'] = true;
        State::$media = [];
        $this->assertSame([], Video::getVideosPaths('clip'));
        unset($GLOBALS['global']['disableAsyncGetVideosPaths']);
        $this->assertSame([], Video::getVideosPaths('clip'));
        $this->assertSame(0, State::events('dispatch'));
        $this->assertSame(11, State::events('compute'));
    }

    public function testRebuildDoesNotPublishARequestLocalMissOrOldSource(): void
    {
        $source = str_replace("\r", '', file_get_contents(APP_ROOT . '/objects/video.php'));
        $method = extractMethod($source, '_getVideosPaths');
        // Mirror the two request-local lookups in Video::getSourceFile before the storage provider runs.
        $video = eval('namespace ' . __NAMESPACE__ . '; return new class {
            public static function getSourceFile($filename, $type, $s3) {
                return $GLOBALS["VideoGetSourceFile"][md5($filename . $type . $s3)]
                    ?? $GLOBALS["videosPaths"][$filename][$type][intval($s3)]
                    ?? ["url" => $type === "_720.mp4" ? "new.mp4" : ""];
            }
            ' . $method . ' };');
        $GLOBALS['global']['avideo_resolutions'] = [720];
        foreach ([false, true] as $s3) {
            $GLOBALS['VideoGetSourceFile'][md5('clip_720.mp4' . $s3)] = ['url' => false];
            $GLOBALS['videosPaths']['clip']['_720.mp4'][intval($s3)] = ['url' => 'old.mp4'];
            $GLOBALS['VideoGetSourceFile'][md5('other_720.mp4' . $s3)] = ['url' => 'other.mp4'];
            $this->assertSame(['mp4' => [720 => 'new.mp4']], $video::_getVideosPaths('clip', $s3, 1));
            $this->assertSame('other.mp4', $video::getSourceFile('other', '_720.mp4', $s3)['url']);
        }
    }

    public function testKeyIsolation()
    {
        State::$denyMain = true;
        foreach ([['web', '', false], ['web', '', true], ['ios', '', false], ['ios', 'mobile', false], ['ios', 'other', false]] as $i => [$device, $variant, $s3]) {
            State::$device = $device;
            State::$variant = $variant;
            State::$media = ['mp4' => ["version$i.mp4"]];
            $this->assertSame(State::$media, Video::getVideosPaths('clip', $s3));
        }
        $GLOBALS['global']['webSiteRootURL'] = 'https://second.invalid/';
        State::$media = ['webm' => ['other.webm']];
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(6, State::events('compute'));
    }

    public function testFailedAndDelayedStartRecoverWithBackoff()
    {
        $this->seed();
        State::$fail = true;
        Video::getVideosPaths('clip');
        State::$fail = false;
        Video::getVideosPaths('clip');
        $this->assertSame(1, State::events('dispatch'));
        State::$now = time() + 61;
        Video::getVideosPaths('clip');
        State::$now += 61;
        Video::getVideosPaths('clip');
        $this->assertSame(2, State::events('launch'));
        [$late, $current] = $this->tickets();
        VideoPathsRefresh::drain($late);
        $this->assertSame(0, State::events('compute'));
        VideoPathsRefresh::drain($current);
        $this->assertSame(1, State::events('compute'));
    }

    public function testForceWinsOverInFlightRefresh()
    {
        $this->seed();
        State::$denyMain = true;
        Video::getVideosPaths('clip');
        $this->assertSame(1, State::events('launch'));
        $owner = $this->child('worker', $this->tickets()[0]);
        waitFor('started');
        State::$media = ['mp4' => ['changed.mp4']];
        Video::getVideosPaths('clip', false, 0, true);
        touch(State::$root . '/release');
        $this->assertSame(0, proc_close($owner));
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
    }

    public function testOwnerCrashAndProviderFailureDoNotStarveOtherJobs()
    {
        State::$denyMain = true;
        $this->seed();
        Video::getVideosPaths('clip');
        $child = $this->child('crash', $this->tickets()[0]);
        $this->assertSame(75, proc_close($child));
        Video::getVideosPaths('clip');
        $this->assertSame(1, State::events('dispatch'));
        State::$now = time() + 31;
        Video::getVideosPaths('clip');
        $other = 'other';
        while ((crc32($other) & 1) !== (crc32('clip') & 1)) {
            $other .= 'x';
        }
        $this->seed($other);
        Video::getVideosPaths($other);
        State::$failedName = 'clip';
        VideoPathsRefresh::drain($this->tickets()[1]);
        $this->assertSame(State::$media, Video::getVideosPaths($other));
        $this->assertSame('old.mp4', Video::getSourceFileURL('clip', false, 'video'));
        $this->assertSame(2, State::events('dispatch'));
        State::$now += 31;
        State::$failedName = '';
        Video::getVideosPaths('clip');
        VideoPathsRefresh::drain($this->tickets()[2]);
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(3, State::events('dispatch'));
    }

    public function testInvalidationWinsWhileTheWorkerIsComputing()
    {
        $this->seed();
        Video::getVideosPaths('clip');
        $child = $this->child('worker', $this->tickets()[0]);
        waitFor('started');
        (new VideoPathsRefresh('clip', false))->invalidate();
        touch(State::$root . '/release');
        $this->assertSame(0, proc_close($child));
        State::$media = ['webm' => ['current.webm']];
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(2, State::events('compute'));
        $this->assertSame(1, State::events('main'));
    }

    public function testAnExpiredProviderUrlIsNotReturnedFromEitherLayer()
    {
        State::$lifetime = 100;
        Video::getVideosPaths('clip', true);
        State::$now = time() + 91;
        $this->assertSame(State::$media, Video::getVideosPaths('clip', true));
        $this->assertSame(1, State::events('dispatch'));
        State::$now += 15;
        State::$media = ['mp4' => ['renewed.mp4']];
        $this->assertSame(State::$media, Video::getVideosPaths('clip', true));
        VideoPathsRefresh::drain($this->tickets()[0]);
        $this->assertSame(2, State::events('compute'));
    }

    public function testMainCacheIsSiteSpecificAndOutlivesTheFallbackWindow()
    {
        State::$lifetime = 21600;
        Video::getVideosPaths('clip');
        State::$now = time() + 601;
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(0, State::events('dispatch'));
        State::$lifetime = 0;
        $GLOBALS['global']['webSiteRootURL'] = 'https://second.invalid/';
        State::$media = ['mp3' => 'other.mp3'];
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
    }

    public function testAnOldMainEntryCannotHideAForcedChangeAfterARejectedWrite()
    {
        Video::getVideosPaths('clip');
        State::$denyMain = true;
        State::$media = ['mp3' => 'new.mp3'];
        $this->assertSame(State::$media, Video::getVideosPaths('clip', false, 0, true));
        State::$denyMain = false;
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(2, State::events('compute'));
        $this->assertSame(0, State::events('dispatch'));
    }

    public function testFreshAndNextFallbackWindowWithNoMainCacheAdmission()
    {
        State::$denyMain = true;
        Video::getVideosPaths('clip');
        State::$now = time() + 599;
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(0, State::events('launch'));
        State::$now += 1;
        Video::getVideosPaths('clip');
        Video::getVideosPaths('clip');
        $this->assertSame(1, State::events('launch'));
        State::$now = null;
        VideoPathsRefresh::drain($this->tickets()[0]);
        $this->assertSame(State::$media, Video::getVideosPaths('clip'));
        $this->assertSame(1, State::events('launch'));
        $this->assertSame(2, State::events('compute'));
    }

    public function testStaleStartCannotRepublishANewerSnapshot()
    {
        State::$denyMain = true;
        Video::getVideosPaths('clip');
        $file = glob(State::$root . '/permanentCache/*.tmp')[0];
        touch($file, time() - 601);
        Video::getVideosPaths('clip');
        $child = $this->child('worker', $this->tickets()[0]);
        waitFor('started');
        $new = ['mp3' => 'new.mp3'];
        file_put_contents($file . '.replacement', json_encode($new));
        rename($file . '.replacement', $file);
        touch(State::$root . '/release');
        $this->assertSame(0, proc_close($child));
        $this->assertSame($new, Video::getVideosPaths('clip'));
    }

    public function testFailedDispatchCannotBreakAStaleRead()
    {
        $this->seed();
        State::$throwOnLaunch = true;
        $this->assertSame('old.mp4', Video::getSourceFileURL('clip', false, 'video'));
        $this->assertSame('old.mp4', Video::getSourceFileURL('clip', false, 'video'));
        $this->assertSame(1, State::events('dispatch'));
    }

    public function testResolutionRetryDoesNotReenterStaleCache()
    {
        $this->seed();
        mkdir(State::$root . '/media');
        touch(State::$root . '/media/clip_432.mp4');
        $this->assertSame(State::$media, Video::getVideosPaths('clip', false, 0, true));
        $this->assertSame(0, State::events('dispatch'));
        $this->assertSame(1, State::events('main'));
    }
}
