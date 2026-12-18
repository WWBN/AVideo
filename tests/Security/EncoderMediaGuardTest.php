<?php

namespace Tests\Security\EncoderMediaGuard;

use PHPUnit\Framework\TestCase;

// Run the real guard with an isolated counter, without changing the site's database.
$guard = file_get_contents(dirname(__DIR__, 2) . '/objects/EncoderMediaGuard.php');
eval('namespace ' . __NAMESPACE__ . '; use finfo; ' . substr($guard, 5));
unset($guard);

function rateLimitIncrementAndGet($key, $seconds)
{
    TestCase::assertSame(600, $seconds);
    return EncoderMediaGuardTest::$counts[$key] = (EncoderMediaGuardTest::$counts[$key] ?? 0) + 1;
}

class EncoderMediaGuardTest extends TestCase
{
    public static $counts = [];

    public function testSharedDemoCountsOnlyNewVideosAcrossAddresses()
    {
        global $global;
        $saved = $global;
        self::$counts = [];
        try {
            $global = ['disableAdvancedConfigurations' => true];
            for ($i = 0; $i < 4; $i++) {
                $this->assertTrue(EncoderMediaGuard::allowCreation(0, 11));
            }
            $this->assertFalse(EncoderMediaGuard::allowCreation(0, 11));
            $this->assertTrue(EncoderMediaGuard::allowCreation(53, 11));
            $this->assertTrue(EncoderMediaGuard::allowCreation(0, 12));
            $global['disableAdvancedConfigurations'] = false;
            $this->assertTrue(EncoderMediaGuard::allowCreation(0, 11));
            $this->assertSame(5, self::$counts['demo_encoder_create_11']);
        } finally {
            $global = $saved;
        }
    }

    public function testIncomingContent()
    {
        $file = tempnam(sys_get_temp_dir(), 'encoder-guard-');
        try {
            foreach (['', 'not media', '<?php /* inert */', '<html>error</html>', 'ID3<?php /* inert */'] as $content) {
                file_put_contents($file, $content);
                $this->assertFalse(EncoderMediaGuard::accepts($file, 'mp4'));
                $this->assertFalse(EncoderMediaGuard::accepts($file, 'zip'));
            }
            file_put_contents($file, "#EXTM3U\n#EXT-X-VERSION:3\n");
            $this->assertTrue(EncoderMediaGuard::accepts($file, 'm3u8'));
            file_put_contents($file, "PK\x03\x04" . str_repeat("\0", 60));
            $this->assertTrue(EncoderMediaGuard::accepts($file, 'zip'));
            $this->assertFalse(EncoderMediaGuard::accepts($file, 'mp4'));
            file_put_contents($file, 'RIFF' . pack('V', 16036) . 'WAVEfmt ' .
                pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', 16000) . str_repeat("\0", 16000));
            $this->assertTrue(EncoderMediaGuard::accepts($file, 'mp3'));
        } finally {
            unlink($file);
        }
    }

    public function testDeliveryOrder()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/aVideoEncoder.json.php');
        $previous = 0;
        foreach (['useVideoHashOrLogin();', 'if (!User::canUpload()', 'Video::canEncoderEdit(',
            'deduplicateByEncoderQueueId($video, $obj);', 'EncoderMediaGuard::allowCreation(',
            'EncoderMediaGuard::accepts(', "dieJsonResponse(\$obj, 'missing-encoder-media')",
            '$video->removeVideoFiles();', 'decideMoveUploadedToVideos(', '$video->save();'] as $step) {
            $position = strpos($source, $step);
            $this->assertNotFalse($position, $step);
            $this->assertGreaterThan($previous, $position, $step);
            $previous = $position;
        }
    }
}
