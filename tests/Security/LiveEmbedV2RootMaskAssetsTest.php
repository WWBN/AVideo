<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\LiveEmbedFixtures\State;
use function Tests\Security\LiveEmbedFixtures\renderEmbedV2;
use function Tests\Security\LiveEmbedFixtures\renderPreamble;

require_once dirname(__DIR__) . '/fixtures/live-embed-mask.php';

/**
 * GHSA-79m6-8r2x-ch5g: the webSiteRootURL parameter of plugin/Live/view/videoEmbededV2.php is only given to the player
 * logo button (maskedWebSiteRootURL). Scripts, styles, images, AJAX calls, the other links and the URLs saved in the
 * session always come from the site or its CDN.
 */
class LiveEmbedV2RootMaskAssetsTest extends TestCase
{
    private const SITE = 'https://site.invalid/';
    private const MASK = 'https://mask.invalid/';
    private const MASK_VARIABLE = '/^\s*var maskedWebSiteRootURL = ("[^"\r\n]*");\r?$/m';

    protected function setUp(): void
    {
        State::$row = ['id' => 42, 'key' => 'ordinary-key', 'users_id' => 5];
        State::$rows = State::$groups = State::$userGroups = State::$ppvDenied = State::$events = [];
        State::$admin = State::$logged = State::$hideUserGroups = State::$playlists = State::$ppv = false;
    }

    public function maskProvider()
    {
        return ['plain' => [self::MASK], 'base64' => [base64_encode(self::MASK)]];
    }

    private static function assetURLs($html)
    {
        preg_match_all('/<link\b[^>]*?\shref="([^"]*)"|\s(?:src|poster)="([^"]*)"|url\(([^)]*)\)/i', $html, $matches, PREG_SET_ORDER);
        return array_map(static function ($match) { return end($match); }, $matches);
    }

    private static function maskVariable($html)
    {
        return preg_match(self::MASK_VARIABLE, $html, $match) ? json_decode($match[1]) : null;
    }

    /** @dataProvider maskProvider */
    public function testAssetsNeverUseTheMask($mask)
    {
        $page = renderEmbedV2(['webSiteRootURL' => $mask, 'showCloseButton' => 1]);
        $assets = self::assetURLs($page['html']);
        foreach (['favicon.ico', 'bootstrap.min.css', 'jquery.min.js', 'video-js.min.css', 'poster.jpg', 'video.min.js', 'script.js',
            '.m3u8', 'Offline.jpg', 'after.js', 'fullscreen.css', 'pluginMenu.js', 'logoOverlay.png'] as $file) {
            $this->assertNotEmpty(preg_grep('/' . preg_quote($file, '/') . '/', $assets), "{$file} must be rendered");
        }
        foreach ($assets as $url) {
            $this->assertStringStartsWith(self::SITE, $url);
        }
        // Nothing but the logo variable may carry the mask: no asset, AJAX URL, link or inline style
        $this->assertSame(self::MASK, self::maskVariable($page['html']));
        $this->assertStringNotContainsString('mask.invalid', preg_replace(self::MASK_VARIABLE, '', $page['html']));
        $this->assertSame(self::SITE, $page['cdn']);
        $this->assertStringStartsWith(self::SITE . 'view/js/script.js', $page['url']);
        $this->assertStringContainsString(self::SITE . 'view/js/script.js', $page['session']);
        $this->assertStringNotContainsString('mask.invalid', $page['session'], 'later pages reuse these URLs');
    }

    /** @dataProvider maskProvider */
    public function testOnlyTheLogoVariableShowsTheMask($mask)
    {
        $html = renderEmbedV2(['webSiteRootURL' => $mask, 'showCloseButton' => 1])['html'];
        $this->assertMatchesRegularExpression('#var webSiteRootURL = "https:\\\\/\\\\/site\.invalid\\\\/";#', $html);
        $this->assertMatchesRegularExpression('#var maskedWebSiteRootURL = "https:\\\\/\\\\/mask\.invalid\\\\/";#', $html);
        // Links printed by includes and plugins keep the real site URL
        $this->assertStringContainsString('<a href="' . self::SITE . '" id="closeBtnFull"', $html);
        $this->assertStringContainsString('<a href="' . self::SITE . 'channel/owner"', $html);
        $this->assertStringContainsString("<a class='btn' href='" . self::SITE . 'plugin/User_Controll/page/editor.php', $html);
        $this->assertSame(1, substr_count($html, '</html>'));
    }

    public function testPageChecksRunWithTheRealSiteUrl()
    {
        $response = renderPreamble('plugin/Live/view/videoEmbededV2.php', ['webSiteRootURL' => self::MASK]);
        $this->assertSame(self::MASK, $response['root']);
        $this->assertSame(self::SITE, $response['siteRoot']);
    }

    public function testWithoutAValidMaskThePageIsUnchanged()
    {
        $expected = renderEmbedV2(['showCloseButton' => 1])['html'];
        $this->assertStringContainsString('<a href="' . self::SITE . '" id="closeBtnFull"', $expected);
        $this->assertStringNotContainsString('maskedWebSiteRootURL', $expected);
        $this->assertStringContainsString("var webSiteRootURL = \"https:\\/\\/site.invalid\\/\";\n            var player;", str_replace("\r\n", "\n", $expected));
        foreach ([['webSiteRootURL' => 'not a url'], ['webSiteRootURL' => [self::MASK]], ['webSiteRootURL' => '']] as $query) {
            $this->assertSame($expected, renderEmbedV2($query + ['showCloseButton' => 1])['html']);
        }
    }

    public function testMaskValidationMatchesThePageForBothFormats()
    {
        foreach (['ftp://mask.invalid/', 'javascript://mask.invalid/', self::MASK . "artist's/", self::MASK . 'a"b/', self::MASK . '<name>/',
            self::MASK . 'a`b/', self::MASK . "a\nb/"] as $url) {
            foreach ([$url, base64_encode($url)] as $mask) {
                $html = renderEmbedV2(['webSiteRootURL' => $mask])['html'];
                $this->assertStringNotContainsString('var maskedWebSiteRootURL', $html);
                $this->assertStringNotContainsString('mask.invalid', $html);
            }
        }
    }

    public function testMaskIsALiteralStringInTheScript()
    {
        foreach ([self::MASK . 'music&copy;/${artist}/', 'https://mask.invalid/\\x41$1/', self::MASK . '?a=1&b=%3C/script%3E#top'] as $mask) {
            $this->assertNotFalse(\Tests\Security\LiveEmbedFixtures\isValidURL($mask), $mask);
            foreach ([$mask, base64_encode($mask)] as $value) {
                $html = renderEmbedV2(['webSiteRootURL' => $value])['html'];
                $this->assertSame(1, preg_match(self::MASK_VARIABLE, $html, $match));
                $this->assertSame($mask, json_decode($match[1]));
                // Only the JSON delimiters: no character that can end the string or the script element
                $this->assertSame(0, preg_match('/[<>&\']/', $match[1]), $match[1]);
                $this->assertSame(2, substr_count($match[1], '"'));
            }
        }
    }

    public function testMaskDoesNotChangeTheIncludingPageOrItsHandler()
    {
        $prefix = '<a href="' . self::SITE . 'outer">Outer</a>';
        foreach ([null, 'ob_gzhandler'] as $handler) {
            $html = renderEmbedV2(['webSiteRootURL' => self::MASK, 'showCloseButton' => 1], '', compact('prefix', 'handler'))['html'];
            $this->assertStringStartsWith($prefix . '<!DOCTYPE html>', $html);
            $this->assertSame(1, substr_count($html, '</html>'));
            $this->assertSame(1, substr_count($html, 'id="closeBtnFull"'));
        }
    }

    public function testTheCloseButtonIsOnlyRenderedWhenRequested()
    {
        foreach ([[], ['webSiteRootURL' => self::MASK]] as $query) {
            $this->assertStringNotContainsString('id="closeBtnFull"', renderEmbedV2($query)['html']);
            $this->assertStringContainsString('id="closeBtnFull"', renderEmbedV2($query + ['showCloseButton' => 1])['html']);
        }
    }

    /** @dataProvider maskProvider */
    public function testCloseLeavesThePlayerWhenTheReferrerIsTheMask($mask)
    {
        $query = ['u' => 'channel', 'embedv2' => 1, 'showCloseButton' => 1, 'webSiteRootURL' => $mask];
        $server = [
            'HTTPS' => 'on', 'HTTP_HOST' => 'site.invalid', 'PHP_SELF' => '/plugin/Live/index.php',
            'QUERY_STRING' => http_build_query($query), 'REQUEST_URI' => '/plugin/Live/?' . http_build_query($query),
            'HTTP_REFERER' => self::MASK,
        ];
        $html = renderEmbedV2($query, '', compact('server'))['html'];
        $this->assertStringContainsString('<a href="' . self::SITE . '" id="closeBtnFull"', $html);
        $this->assertSame(self::MASK, self::maskVariable($html));

        $server['HTTP_REFERER'] = self::SITE . 'channel/owner';
        $html = renderEmbedV2($query, '', compact('server'))['html'];
        $this->assertStringContainsString('<a href="' . $server['HTTP_REFERER'] . '" id="closeBtnFull"', $html);
    }

    public function testAConfiguredCdnStillServesTheAssets()
    {
        $page = renderEmbedV2(['webSiteRootURL' => self::MASK, 'showCloseButton' => 1], 'https://cdn.invalid/');
        $this->assertStringContainsString('<script src="https://cdn.invalid/view/js/script.js"', $page['html']);
        $this->assertSame(self::MASK, self::maskVariable($page['html']));
        $this->assertStringNotContainsString('mask.invalid', preg_replace(self::MASK_VARIABLE, '', $page['html']));
    }

    public function testLogoButtonOpensTheMaskedUrl()
    {
        // Behavior is covered by tests/player-logo.test.cjs (node --test)
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayerSkins/logo.js');
        $this->assertStringContainsString("window.open(typeof maskedWebSiteRootURL === 'string' ? maskedWebSiteRootURL : webSiteRootURL, '_blank');", $source);
    }
}
