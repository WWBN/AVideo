<?php

namespace Tests\Unit\VideosURLPoster {

    // Minimal doubles for the classes the extracted functions call; files live in a per-test temporary folder.
    class Video
    {
        public static $root = '';
        public static $missing = [];

        public static function getSourceFile($filename, $type = ".jpg", $includeS3 = false, $includePath = false)
        {
            if (in_array($filename, self::$missing, true)) {
                return false; // Video::getSourceFile() answers false when the video row does not exist
            }
            return [
                'path' => self::$root . "{$filename}/{$filename}{$type}",
                'url' => "https://cdn.example.com/videos/{$filename}/{$filename}{$type}",
                'url_noCDN' => "https://site.example.com/videos/{$filename}/{$filename}{$type}",
            ];
        }

        public static function getPathToFile($filename)
        {
            return self::$root . pathinfo($filename, PATHINFO_FILENAME) . '/' . $filename;
        }

        public static function getURLToFile($filename)
        {
            return "https://site.example.com/videos/{$filename}";
        }
    }

    class ImagesPlaceHolders
    {
        public static $RETURN_ARRAY = 3;

        private static function placeholder($name)
        {
            return [
                'filename' => "{$name}.webp",
                'path' => "/app/view/img/placeholders/{$name}.webp",
                'url' => "https://cdn.example.com/view/img/placeholders/{$name}.webp",
                'url_noCDN' => "https://site.example.com/view/img/placeholders/{$name}.webp",
                'type' => 'image',
                'format' => 'webp',
            ];
        }

        public static function getArticlesLandscape($return = 0)
        {
            return self::placeholder('articlesLandscape');
        }

        public static function getPdfLandscape($return = 0)
        {
            return self::placeholder('pdfLandscape');
        }

        public static function getZipLandscape($return = 0)
        {
            return self::placeholder('zipLandscape');
        }

        public static function getAudioLandscape($return = 0)
        {
            return self::placeholder('audioLandscape');
        }
    }
}

namespace Tests\Unit {

    use Tests\TestCase;
    use Tests\Unit\VideosURLPoster\Video;

    /**
     * Articles, PDFs, ZIPs and audio have no image among their own files, so objects/videos.json.php (My Videos,
     * Organize, the next-video and Layout autocompletes) took their 'jpg' entry from getVideosURLArticle()/PDF()/ZIP()/
     * Audio(), which always returned the type placeholder: an article with an uploaded poster still showed
     * articlesLandscape in My Videos while the editor and the public listings showed the poster.
     */
    class VideosURLPosterOrPlaceholderTest extends TestCase
    {
        private const FILENAME = 'v_261218143741_v2891';
        private const NS = 'Tests\\Unit\\VideosURLPoster\\';

        private $root = '';

        public static function setUpBeforeClass(): void
        {
            parent::setUpBeforeClass();
            if (function_exists(self::NS . 'getVideosURLArticle')) {
                return;
            }
            // objects/functions.php loads the whole application, so only these functions are evaluated, in this namespace
            $source = file_get_contents(\APP_ROOT . '/objects/functions.php');
            $code = 'namespace Tests\\Unit\\VideosURLPoster;';
            foreach (['getVideosURLPosterOrPlaceholder', 'getVideosURLArticle', 'getVideosURLPDF', 'getVideosURLZIP', 'getVideosURLAudio'] as $name) {
                $code .= "\n" . self::functionSource($source, $name);
            }
            eval($code);
        }

        private static function functionSource($source, $name)
        {
            $tokens = token_get_all($source);
            $count = count($tokens);
            for ($i = 0; $i < $count; $i++) {
                if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                    continue;
                }
                $j = $i + 1;
                while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $name) {
                    continue;
                }
                $code = '';
                $depth = 0;
                $opened = false;
                for ($k = $i; $k < $count; $k++) {
                    $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                    $code .= $text;
                    if ($text === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                        $depth++;
                        $opened = true;
                    } elseif ($text === '}') {
                        $depth--;
                        if ($opened && $depth === 0) {
                            return $code;
                        }
                    }
                }
            }
            throw new \RuntimeException("{$name}() not found in objects/functions.php");
        }

        protected function setUp(): void
        {
            parent::setUp();
            $this->root = rtrim(sys_get_temp_dir(), '/\\') . '/avideo-poster-test-' . uniqid('', true) . '/';
            mkdir($this->root . self::FILENAME, 0777, true);
            Video::$root = $this->root;
            Video::$missing = [];
        }

        protected function tearDown(): void
        {
            // Only the folder this test created under the system temporary directory
            if (strpos($this->root, rtrim(sys_get_temp_dir(), '/\\') . '/avideo-poster-test-') === 0 && is_dir($this->root)) {
                foreach (glob($this->root . '*/*') as $file) {
                    unlink($file);
                }
                foreach (glob($this->root . '*', GLOB_ONLYDIR) as $dir) {
                    rmdir($dir);
                }
                rmdir($this->root);
            }
            parent::tearDown();
        }

        private function createFile($suffix, $content = 'image bytes')
        {
            file_put_contents($this->root . self::FILENAME . '/' . self::FILENAME . $suffix, $content);
        }

        private function call($function, ...$args)
        {
            return call_user_func(self::NS . $function, ...$args);
        }

        private function assertPoster(array $jpg, $suffix)
        {
            $this->assertSame(self::FILENAME . $suffix, $jpg['filename']);
            $this->assertSame('https://cdn.example.com/videos/' . self::FILENAME . '/' . self::FILENAME . $suffix, $jpg['url']);
            $this->assertSame('https://site.example.com/videos/' . self::FILENAME . '/' . self::FILENAME . $suffix, $jpg['url_noCDN']);
            $this->assertSame('image', $jpg['type']);
            $this->assertSame('jpg', $jpg['format']);
            // view/managerVideos_body.php isVManagerGoodImage() only prefers file names shaped like a media file name
            $this->assertMatchesRegularExpression('/_[0-9]{12}_[a-z0-9]{4,5}/', $jpg['filename']);
        }

        public function testArticleWithPosterUsesThePoster()
        {
            $this->createFile('.jpg');
            $files = $this->call('getVideosURLArticle', self::FILENAME);
            $this->assertSame(['jpg'], array_keys($files));
            $this->assertPoster($files['jpg'], '.jpg');
        }

        public function testArticleWithoutPosterKeepsThePlaceholder()
        {
            $files = $this->call('getVideosURLArticle', self::FILENAME);
            $this->assertSame('articlesLandscape.webp', $files['jpg']['filename']);
        }

        public function testLandscapePosterWinsOverPortrait()
        {
            $this->createFile('.jpg');
            $this->createFile('_portrait.jpg');
            $this->assertPoster($this->call('getVideosURLArticle', self::FILENAME)['jpg'], '.jpg');
        }

        public function testPortraitOnlyPosterIsUsedBeforeThePlaceholder()
        {
            $this->createFile('_portrait.jpg');
            $this->assertPoster($this->call('getVideosURLArticle', self::FILENAME)['jpg'], '_portrait.jpg');
        }

        public function testPosterAddedOrRemovedIsSeenOnTheNextCall()
        {
            $this->assertSame('articlesLandscape.webp', $this->call('getVideosURLArticle', self::FILENAME)['jpg']['filename']);
            $this->createFile('.jpg');
            $this->assertPoster($this->call('getVideosURLArticle', self::FILENAME)['jpg'], '.jpg');
            $this->createFile('.jpg', 'replaced image bytes');
            $this->assertPoster($this->call('getVideosURLArticle', self::FILENAME)['jpg'], '.jpg');
            unlink($this->root . self::FILENAME . '/' . self::FILENAME . '.jpg');
            $this->assertSame('articlesLandscape.webp', $this->call('getVideosURLArticle', self::FILENAME)['jpg']['filename']);
        }

        public function testUnknownVideoKeepsThePlaceholder()
        {
            $this->createFile('.jpg');
            Video::$missing = [self::FILENAME];
            $this->assertSame('articlesLandscape.webp', $this->call('getVideosURLArticle', self::FILENAME)['jpg']['filename']);
        }

        public function testPdfAndZipKeepTheirFileAndUseThePoster()
        {
            $pdf = $this->call('getVideosURLPDF', self::FILENAME);
            $this->assertSame('pdfLandscape.webp', $pdf['jpg']['filename']);
            $zip = $this->call('getVideosURLZIP', self::FILENAME);
            $this->assertSame('zipLandscape.webp', $zip['jpg']['filename']);

            $this->createFile('.jpg');
            $pdf = $this->call('getVideosURLPDF', self::FILENAME);
            $this->assertSame(self::FILENAME . '.pdf', $pdf['pdf']['filename']);
            $this->assertPoster($pdf['jpg'], '.jpg');
            $zip = $this->call('getVideosURLZIP', self::FILENAME);
            $this->assertSame(self::FILENAME . '.zip', $zip['zip']['filename']);
            $this->assertPoster($zip['jpg'], '.jpg');
        }

        public function testAudioUsesThePosterOnlyWhenCalledWithAFileName()
        {
            $this->assertSame('audioLandscape.webp', $this->call('getVideosURLAudio', self::FILENAME)['jpg']['filename']);

            $this->createFile('.jpg');
            $this->createFile('.mp3', str_repeat('a', 100));
            $audio = $this->call('getVideosURLAudio', self::FILENAME);
            $this->assertSame(self::FILENAME . '.mp3', $audio['mp3']['filename']);
            $this->assertPoster($audio['jpg'], '.jpg');

            // getVideosURL_V2() extra files: the video's own image list supplies the poster, so this stays as it was
            $mp3Path = $this->root . self::FILENAME . '/' . self::FILENAME . '.mp3';
            $this->assertSame('audioLandscape.webp', $this->call('getVideosURLAudio', $mp3Path, true)['jpg']['filename']);
        }
    }
}
