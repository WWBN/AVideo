<?php

use PHPUnit\Framework\TestCase;

/**
 * Runs the real view/include/social.php in a separate PHP process, with only the helpers it calls stubbed.
 * The tests bootstrap declares its own global Video class, so the template cannot be included here.
 */
class SocialShareIncludeTest extends TestCase
{
    private function renderSocial(string $setup): array
    {
        $stubs = 'function getVideos_id() { return 0; }'
            . 'function isLive() { return []; }'
            . 'function getSEOTitle($text) { return $text; }'
            . 'function __($text) { return $text; }'
            . 'function getCSSAnimationClassAndStyle() { return ""; }'
            . 'function getInputCopyToClipboard($id, $value) { echo "COPY=" . $value; }'
            . 'class Video { public static $urlTypeShort = "short"; private $id;'
            . ' public function __construct($title = "", $filename = "", $id = 0) { $this->id = $id; }'
            . ' public static function getLinkToVideo($id) { return "https://site.test/video/" . $id; }'
            . ' public function getTitle() { return "Saved title " . $this->id; } }'
            . 'class Live { public static function getTitleTextFromHTML($html) { return "Live title"; } }'
            . 'class SocialMedias { public function __construct() {} }'
            . 'class AVideoPlugin { public static function getObjectData($name) { return (object) ["showShareButton_Facebook" => true]; } }'
            . '$global = ["social_medias" => ["Facebook" => (object) ["iclass" => "fab fa-facebook", "img" => ""]]];';
        $code = $stubs . $setup . ' include $argv[1]; echo "\nDONE";';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, dirname(__DIR__, 2) . '/view/include/social.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $output, $errors];
    }

    public function testVideoWithoutTitleInTheVariablesLoadsTheTitleAndRenders(): void
    {
        // view/managerVideosLight.php (title and thumbnail editors) reaches this through PlayerSkins::getSocialModal()
        // with only the video id: the template loads the title itself.
        [$code, $output, $errors] = $this->renderSocial('$video = ["id" => 5];');
        $this->assertSame(0, $code, $errors);
        $this->assertStringEndsWith('DONE', $output, $errors);
        $this->assertStringContainsString('title=Saved title 5', $output);
        $this->assertStringContainsString('COPY=https://site.test/video/5', $output);
    }

    public function testVideoWithTitleKeepsThatTitle(): void
    {
        [$code, $output, $errors] = $this->renderSocial('$video = ["id" => 6, "title" => "Given"];');
        $this->assertSame(0, $code, $errors);
        $this->assertStringContainsString('title=Given', $output);
    }

    public function testNonVideoShareWithALiveTitleUsesTheLiveTitleText(): void
    {
        [$code, $output, $errors] = $this->renderSocial('$url = "https://site.test/live/1"; $title = "Live&zwnj; title";');
        $this->assertSame(0, $code, $errors);
        $this->assertStringContainsString('title=' . rawurlencode('Live title'), $output);
    }
}
