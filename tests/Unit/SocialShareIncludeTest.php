<?php

use PHPUnit\Framework\TestCase;

/**
 * Runs the real view/include/social.php and clipboard input helper in a separate PHP process.
 * The tests bootstrap declares its own global Video class, so the template cannot be included here.
 */
class SocialShareIncludeTest extends TestCase
{
    private function renderSocial(string $setup, bool $fromEmbed = false): array
    {
        $root = dirname(__DIR__, 2);
        $functions = file_get_contents($root . '/objects/functions.php') . "\n" . file_get_contents($root . '/objects/functionsPHP.php');
        $stubs = '';
        $helpers = ['getInputCopyToClipboard', 'getSEOTitle', 'safeString', '_strlen', '_substr',
            'getSocialModal', 'socialModalWasAdded', 'getVideos_id', 'videosHashToID'];
        if ($fromEmbed) {
            array_push($helpers, 'isValidURL', 'parseVideos', 'fixURL', 'appendParams', 'addQueryStringParameter', 'fixURLQuery');
        }
        foreach ($helpers as $name) {
            $this->assertSame(1, preg_match('/^function ' . $name . '\(.*?^\}/ms', $functions, $helper), $name);
            $stubs .= $helper[0];
        }
        $stubs .= 'function isVideo() { return false; }'
            . 'function isLive() { return []; }'
            . 'function __($text) { return $text; }'
            . 'function getCSSAnimationClassAndStyle() { return ""; }'
            . 'class Video { public static $urlTypeShort = "short"; private $id;'
            . ' public function __construct($title = "", $filename = "", $id = 0) { $this->id = $id; }'
            . ' public static function getLinkToVideo($id) { return "https://site.test/video/" . $id; }'
            . ' public function getTitle() { return "Saved title " . $this->id; } }'
            . 'class Live { public static function getTitleTextFromHTML($html) { return "Live title"; } }'
            . 'class SocialMedias { public function __construct() {} }'
            . 'class AVideoPlugin { public static function getObjectData($name) { return (object) ["showShareButton_Facebook" => true]; } }'
            . '$global = ["social_medias" => ["Facebook" => (object) ["iclass" => "fab fa-facebook", "img" => ""]]];';
        $render = 'include $argv[1];';
        if ($fromEmbed) {
            $embed = file_get_contents($root . '/view/videoEmbeded.php');
            $this->assertSame(1, preg_match('/^\$title = str_replace\(.*?(?=^\$photo = )/ms', $embed, $title));
            $this->assertSame(1, preg_match('/^ *<!-- embed <\?php echo basename.*?<\/iframe>/ms', $embed, $iframe));
            $this->assertSame(1, preg_match('/^ *<a <\?php if \(empty\(\$isDynamicLiveLink\).*?<\/a>/ms', $embed, $overlay));
            $this->assertSame(1, preg_match('/^ *\$social = getSocialModal\(.*?;/ms', $embed, $modal));
            $stubs .= 'function getURL($path) { return $path; }'
                . 'function getIncludeFileContent($path, $vars) { global $global; extract($vars); ob_start(); include $path; return ob_get_clean(); }'
                . '$global["systemRootPath"] = dirname($argv[1], 3) . "/";'
                . '$config = new class { public function getWebSiteTitle() { return "Site"; } };';
            // Rendering the iframe can change the URL before the title and Share dialog use it.
            $render = $title[0] . 'if (isset($evideo)) { $photo = ""; ?>' . $iframe[0] . $overlay[0]
                . '<?php } ' . $modal[0] . 'echo $social["html"];';
        }
        $code = $stubs . $setup . $render . 'echo "\nDONE";';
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
        $this->assertStringContainsString('value="https://site.test/video/5"', $output);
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

    public static function externalEmbedRequests(): array
    {
        $link = 'https://media.example.test/watch?a=1&b=2';
        return [
            'external only' => [0, $link],
            'with a local video in the request' => [31, $link],
            'YouTube gallery' => [0, 'https://www.youtube.com/embed/abcDEF12345'],
            'Vimeo player with autoplay' => [0, 'https://vimeo.com/76979871', true],
        ];
    }

    public function testLocalEmbedSharesItsOwnVideo(): void
    {
        [$code, $output, $errors] = $this->renderSocial(
            '$_REQUEST["videos_id"] = 42; $video = ["id" => 31, "title" => "Embed title"]; $url = "https://media.example.test/player";',
            true
        );
        $this->assertSame(0, $code, $errors);
        $this->assertStringContainsString('title=Saved title 31', $output);
        $this->assertStringContainsString('value="https://site.test/video/31"', $output);
    }

    /** @dataProvider externalEmbedRequests */
    public function testExternalEmbedSharesTheOriginalTitleAndLink(int $requestId, string $link, bool $autoplay = false): void
    {
        $title = "Don't stop & keep &amp; literal";
        [$code, $output, $errors] = $this->renderSocial(
            '$_REQUEST["videos_id"] = ' . $requestId . ';'
            . '$url = ' . var_export($link, true) . ';'
            . '$embedConfig = new class { public function isAutoplay() { return ' . var_export($autoplay, true) . '; } };'
            . '$video = ["id" => 0, "videoLink" => $url, "title" => ' . var_export(htmlspecialchars($title, ENT_QUOTES, 'UTF-8'), true) . '];'
            . '$evideo = (object) $video;',
            true
        );
        $this->assertSame(0, $code, $errors);
        $dom = new DOMDocument();
        @$dom->loadHTML($output);
        if ($autoplay) {
            $this->assertSame('//player.vimeo.com/video/76979871?autoplay=1', $dom->getElementsByTagName('iframe')->item(0)->getAttribute('src'));
        }
        $this->assertSame($link, $dom->getElementsByTagName('a')->item(0)->getAttribute('href'));
        $href = (new DOMXPath($dom))->query('//a[contains(@class, "icoFacebook")]')->item(0)->getAttribute('href');
        parse_str(parse_url($href, PHP_URL_QUERY), $params);
        $this->assertSame($link, $params['u']);
        $this->assertSame($title . ' - Site', $params['title']);
        $this->assertCopyControls($dom, $link);
    }

    private function assertCopyControls(DOMDocument $dom, string $link): void
    {
        $copy = (new DOMXPath($dom))->query('//a[contains(@class, "icoCopy")]')->item(0)->getAttribute('onclick');
        $this->assertSame(1, preg_match('/^copyToClipboard\((["\'])((?:(?!\1)[^\\\\]|\\\\.)*)\1\);\$\(this\)/', $copy, $match), $copy);
        $this->assertSame($link, json_decode('"' . $match[2] . '"'));
        $this->assertSame($link, $dom->getElementsByTagName('input')->item(0)->getAttribute('value'));
    }

    public function testCopyButtonKeepsTheWholeLinkInsideTheJavaScriptString(): void
    {
        // The embed page shares the videoLink of an evideo token (GHSA-vjr3-hmwp-vmcj). isValidURL() accepts character
        // references and backslashes, and the browser decodes the attribute before it runs the handler.
        $links = ['https://site.test/live/0/Channel?live_schedule=3', 'https://site.test/liveLink/5/Local', 'https://site.test/play/7/2',
            'https://site.test/R&copy;2026', 'https://site.test/v?a=1&b=2', 'https://site.test/&#39;);x();//', 'https://site.test/&amp;#39;);x();//', 'https://site.test/?a=\\'];
        foreach ($links as $link) {
            [$code, $output, $errors] = $this->renderSocial('$url = ' . var_export($link, true) . '; $title = "Shared";');
            $this->assertSame(0, $code, $errors);
            $dom = new DOMDocument();
            @$dom->loadHTML($output);
            $this->assertCopyControls($dom, $link);
        }
    }
}
