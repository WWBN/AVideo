<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * The /evideo/{token} watch page was removed. Links already shared must open the /evideoEmbed/{token} page, and the
 * site must not create new /evideo/ links.
 */
class EvideoWatchPageRemovedTest extends TestCase
{
    private static function source($file)
    {
        return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
    }

    public function testOldLinksRedirectPermanentlyToTheEmbedPage()
    {
        $htaccess = self::source('.htaccess');
        $this->assertSame(1, substr_count($htaccess, 'RewriteRule ^evideo/'));
        $this->assertSame(1, preg_match('/^ *RewriteCond %\{REQUEST_URI\} (\S+)\n *RewriteRule (\^evideo\/\S+) (\S+) \[([^]]+)\]$/m', $htaccess, $rule));
        [, $condition, $pattern, $target, $flags] = $rule;
        $this->assertSame('%1/evideoEmbed/$1', $target);
        // The substitution has no new query string. Apache retains the original player parameters.
        $this->assertEqualsCanonicalizing(['R=301', 'L', 'QSA'], explode(',', $flags));

        foreach (['' => 'site root', '/tube' => 'subfolder', '/tv/evideo' => 'nested subfolder'] as $folder => $label) {
            foreach (['TUZ6a0dBPT0=', 'TUZ6a0dBPT0=/', 'aZ990A==/', 'evideo/'] as $path) {
                $this->assertSame(1, preg_match("~{$condition}~", "{$folder}/evideo/{$path}", $base), $label);
                $this->assertSame(1, preg_match("~{$pattern}~", "evideo/{$path}", $token), $label);
                $this->assertSame("{$folder}/evideoEmbed/" . rtrim($path, '/'), strtr($target, ['%1' => $base[1], '$1' => $token[1]]), $label);
            }
        }
        foreach (['evideoEmbed/TUZ6a0dBPT0=', 'evideoOther/abc', 'evideo/', 'evideo/abc/extra', 'video/evideo', 'playlist/2/1'] as $path) {
            $this->assertSame(0, preg_match("~{$pattern}~", $path), $path);
        }
        $this->assertStringContainsString('RewriteRule ^evideoEmbed/([a-zA-z0-9=]+)/?$ view/videoEmbeded.php?evideo=$1 [QSA]', $htaccess);
    }

    public function testWatchPageDoesNotReadTheToken()
    {
        $this->assertDoesNotMatchRegularExpression('/\bevideo|decodeEvideo/', self::source('view/modeYoutube.php'));
    }

    /** Runs the real endpoint, which ends the request, in its own process. */
    public function testUrl2EmbedReturnsTheEmbedPageInBothLinks()
    {
        $code = '$global = ["systemRootPath" => "/", "webSiteRootURL" => "https://site.test/tube/"];'
            . 'class User { public static function getId() { return 7; } }'
            . 'function isValidURL($url) { return true; }'
            . 'function parseVideos($url, $autoplay) { return $url; }'
            . 'function encryptString($text) { return base64_encode($text); }'
            . '$_REQUEST["url"] = "https://vimeo.com/76979871";'
            . 'include $argv[1];';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, dirname(__DIR__, 2) . '/view/url2Embed.json.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $this->assertSame('', $errors);
        $response = json_decode($output);
        $this->assertFalse($response->error);
        $this->assertStringStartsWith('https://site.test/tube/evideoEmbed/', $response->playLink);
        $this->assertSame($response->playEmbedLink, $response->playLink);
        $token = json_decode(base64_decode(substr($response->playLink, strlen('https://site.test/tube/evideoEmbed/'))));
        $this->assertSame('https://vimeo.com/76979871', $token->videoLink);
    }

    public function testYouTubeGalleryLinksOpenTheEmbedPageInFullScreen()
    {
        $gallery = self::source('plugin/YouTubeAPI/gallerySection.php');
        $this->assertStringContainsString("\$youtubeEmbedLink = \"{\$global['webSiteRootURL']}evideoEmbed/\"", $gallery);
        $this->assertStringNotContainsString('/evideo/', str_replace('}evideo/', '/evideo/', $gallery));
        // plugin/Gallery/fullscreen.js opens a.evideo in full screen.
        $this->assertSame(2, preg_match_all('/<a class="(?:h6 )?evideo" href="<\?php echo \$youtubeEmbedLink; \?>"/', $gallery));
        $this->assertStringContainsString("$('a.evideo').click(", self::source('plugin/Gallery/fullscreen.js'));
    }
}
