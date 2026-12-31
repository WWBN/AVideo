<?php

namespace Tests\Unit\BookmarkTranscriptFixtures;

use PHPUnit\Framework\TestCase;

class PluginAbstract
{
}

class Video
{
    public static $filename = '';

    public function __construct($title, $filename, $id)
    {
    }

    public function getFilename()
    {
        return self::$filename;
    }
}

function getVideosDir()
{
    return BookmarkTranscriptChaptersTest::$videosDir;
}

/** Chapter suggestions of plugin/Bookmark/editorVideo.php come from the subtitles when the video has them. */
class BookmarkTranscriptChaptersTest extends TestCase
{
    public static $videosDir = '';

    public static function setUpBeforeClass(): void
    {
        // Only the class: the file also loads the configuration and declares global functions.
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Bookmark/Bookmark.php');
        $start = strpos($source, 'class Bookmark extends PluginAbstract');
        $end = strpos($source, 'function getVTTChapterTracks(');
        eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));
    }

    protected function setUp(): void
    {
        self::$videosDir = str_replace('\\', '/', sys_get_temp_dir()) . '/avideo-chapters-' . bin2hex(random_bytes(6)) . '/';
        Video::$filename = 'video_test';
        mkdir(self::$videosDir . 'video_test', 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob(self::$videosDir . 'video_test/*') as $file) {
            unlink($file);
        }
        rmdir(self::$videosDir . 'video_test');
        rmdir(self::$videosDir);
    }

    private static function time($seconds)
    {
        return sprintf('%02d:%02d:%06.3f', intdiv((int) $seconds, 3600), intdiv((int) $seconds, 60) % 60, fmod($seconds, 60));
    }

    /** Somebody who speaks all the time, 4 seconds per line, except the lines in $special (start => [end, text]). */
    private static function transcript($duration, array $special = [], $newLine = "\n")
    {
        $vtt = "WEBVTT{$newLine}{$newLine}";
        for ($start = 0; $start < $duration; $start += 4) {
            list($end, $text) = $special[$start] ?? [$start + 4, "words without an end {$start}"];
            $vtt .= self::time($start) . ' --> ' . self::time($end) . "{$newLine}{$text}{$newLine}{$newLine}";
        }
        return $vtt;
    }

    public function testChaptersStartAfterAPauseOrTheEndOfASentence()
    {
        $vtt = self::transcript(400, [
            0 => [4, 'Welcome to the course.'],
            44 => [45, 'that is all for the introduction'],
            48 => [52, 'first we install the server. Then we test it.'],
            84 => [88, 'and it is ready.'],
            88 => [92, 'Now open the administration page'],
        ]);
        $chapters = Bookmark::getChaptersFromTranscript($vtt, 400);
        $this->assertSame(['time' => 0, 'title' => 'Welcome to the course'], $chapters[0]);
        $this->assertSame(['time' => 48, 'title' => 'First we install the server'], $chapters[1]);
        $this->assertSame(88, $chapters[2]['time']);
        $this->assertStringStartsWith('Now open the administration page', $chapters[2]['title']);
    }

    /** @dataProvider durations */
    public function testChaptersAreOrderedFewAndInsideTheVideo($duration)
    {
        $chapters = Bookmark::getChaptersFromTranscript(self::transcript($duration), $duration);
        $this->assertGreaterThanOrEqual(3, count($chapters));
        $this->assertLessThanOrEqual(10, count($chapters));
        $this->assertSame(0, $chapters[0]['time']);
        for ($i = 1; $i < count($chapters); $i++) {
            $this->assertGreaterThan($chapters[$i - 1]['time'], $chapters[$i]['time']);
            $this->assertLessThan($duration, $chapters[$i]['time']);
            $this->assertNotSame('', $chapters[$i]['title']);
            $this->assertLessThanOrEqual(60, mb_strlen($chapters[$i]['title'], 'UTF-8'));
        }
    }

    public function durations()
    {
        return [[120], [301], [3600], [14400]];
    }

    public function testDurationComesFromTheSubtitlesWhenUnknown()
    {
        $vtt = self::transcript(400);
        $this->assertSame(Bookmark::getChaptersFromTranscript($vtt, 400), Bookmark::getChaptersFromTranscript($vtt, 0));
    }

    public function testFormatsOfOtherTranscribers()
    {
        $expected = Bookmark::getChaptersFromTranscript(self::transcript(400), 400);
        $this->assertSame($expected, Bookmark::getChaptersFromTranscript(self::transcript(400, [], "\r\n"), 400), 'Windows line breaks');

        // no hours, line numbers, position settings and tags
        $vtt = "\xEF\xBB\xBFWEBVTT\nKind: captions\n\n";
        for ($start = 0, $i = 1; $start < 400; $start += 4, $i++) {
            $vtt .= $i . "\n" . substr(self::time($start), 3) . ' --> ' . substr(self::time($start + 4), 3)
                . " align:start position:0%\n<v Ana><i>words without</i>\nan end {$start}</v>\n\n";
        }
        $this->assertSame($expected, Bookmark::getChaptersFromTranscript($vtt, 400));
    }

    public function testTitles()
    {
        $title = function ($text) {
            return Bookmark::getChaptersFromTranscript(self::transcript(400, [0 => [4, $text]]), 400)[0]['title'];
        };
        $this->assertSame('Okay. Now the settings', $title('- [Music] okay. Now the settings.'), 'a very short sentence takes the next one');
        $this->assertSame('Tom & Jerry "live"', $title('Tom &amp; Jerry &quot;live&quot;.'));
        $this->assertSame('École de musique à Paris', $title('école de musique à Paris.'));
        $this->assertSame('这是一个关于视频平台的介绍', $title('这是一个关于视频平台的介绍。下一句。'));
        $this->assertSame(60, mb_strlen($title(str_repeat('视', 200)), 'UTF-8'));
        $long = $title('this sentence is much longer than the limit of sixty characters and has no end');
        $this->assertSame('This sentence is much longer than the limit of sixty', $long, 'words are not cut');
    }

    public function testNoSuggestionWithoutUsefulSubtitles()
    {
        $silentStart = "WEBVTT\n\n00:03:00.000 --> 00:03:04.000\nHello everybody.\n\n";
        foreach (['', 'WEBVTT', "WEBVTT\n\n", 'not a subtitle', "WEBVTT\n\n00:00:00.000 --> 00:06:00.000\n[Music]\n\n", $silentStart, self::transcript(60)] as $vtt) {
            $this->assertSame([], Bookmark::getChaptersFromTranscript($vtt, strlen($vtt) > 500 ? 60 : 400));
        }
    }

    public function testSubtitleFileOfTheVideo()
    {
        $dir = self::$videosDir . 'video_test/video_test';
        $this->assertSame([], Bookmark::getSuggestedChapters(1, 400), 'no file');

        // The chapters that the plugin exports are not speech.
        file_put_contents("{$dir}.Chapters.en.vtt", self::transcript(400));
        file_put_contents("{$dir}.vtt", 'WEBVTT');
        $this->assertSame([], Bookmark::getSuggestedChapters(1, 400));

        file_put_contents("{$dir}.pt_BR.vtt", self::transcript(400, [0 => [4, 'Bem-vindo ao curso.']]));
        $this->assertSame('Bem-vindo ao curso', Bookmark::getSuggestedChapters(1, 400)[0]['title']);

        file_put_contents("{$dir}.vtt", self::transcript(400, [0 => [4, 'The default subtitle.']]));
        $this->assertSame('The default subtitle', Bookmark::getSuggestedChapters(1, 400)[0]['title']);

        Video::$filename = '';
        $this->assertSame([], Bookmark::getSuggestedChapters(1, 400), 'video that does not exist');
    }
}
