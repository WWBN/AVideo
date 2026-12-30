<?php

namespace Tests\Security\EvideoTokenFixtures;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-vjr3-hmwp-vmcj: Video::decodeEvideo() copied the fields of the evideo token to the page. The token is only
 * encrypted (no integrity check), so its fields are untrusted: text must leave encoded and URLs must be http(s).
 * Runs the real decodeEvideo() and helpers, extracted from the sources, with a real encryptString() round trip.
 */
class EvideoTokenFieldsEncodingTest extends TestCase
{
    const MARKUP = '</title><img src=x onerror=alert(1)>"\'><script>alert(2)</script>';

    private $get;
    private $global;

    public static function setUpBeforeClass(): void
    {
        if (class_exists(__NAMESPACE__ . '\Video', false)) {
            return;
        }
        $helpers = [
            'objects/functions.php' => ['encrypt_decrypt', 'encryptString', 'decryptString', 'isValidURL', 'cleanString', 'safeString', 'getSEOTitle', 'fixURL', 'appendParams', 'parseVideos', 'getIframePaths', 'addQueryStringParameter', 'fixURLQuery'],
            'objects/functionsSecurity.php' => ['xss_esc_back', 'xss_esc_once'],
            'objects/functionsPHP.php' => ['_json_decode', '_strlen', '_substr'],
            'objects/functionsFile.php' => ['mime_content_type_per_filename'],
            'locale/function.php' => ['__', 'textToLink'],
        ];
        $code = 'function _error_log($message, $type = "") {}';
        foreach ($helpers as $file => $names) {
            foreach ($names as $name) {
                $code .= self::extract($file, "/^function {$name}\(.*?^\}/ms");
            }
        }
        $methods = '';
        foreach (['sanitizeEvideo' => false, 'decodeEvideo' => true, 'htmlDescription' => true, 'getLinkToVideo' => true, 'showYoutubeModeOptions' => true] as $name => $required) {
            $methods .= self::extract('objects/video.php', "/^        (?:public|private) static function {$name}\(.*?^        \}/ms", $required);
        }
        foreach (['getLink', 'getPermaLink', 'getPermaLinkFromCleanTitle', 'getURLFriendlyFromCleanTitle', 'getVideoFromFileName', 'forceAudio', 'forceArticle', 'getIncludeType'] as $name) {
            $methods .= self::extract('objects/video.php', "/^        public static function {$name}\(.*?^        \}/ms");
        }
        $setup = self::extract('plugin/PlayerSkins/PlayerSkins.php', '/^    static function getDataSetup\(.*?^    \}/ms');
        $setup .= self::extract('plugin/PlayerSkins/PlayerSkins.php', '/^    static function getMediaTag\(.*?^    \}/ms');
        $code .= <<<'PHP'
function isVideoPlayerHasProgressBar() { return true; }
function getMVideo($html) { return $html; }
function getSources($filename) { return '<source src="' . $filename . '.mp4">'; }
class PlaybackAccess {
    public static $checked = [];
    public static function isAllowed($id) { self::$checked[] = $id; return $id === 0 || $id === 31; }
}
class AVideoPlugin {
    public static function getObjectData($name) { return (object) ['showPictureInPicture' => true, 'playerCustomDataSetup' => '']; }
    public static function dataSetup() { return ''; }
    public static function modifyURL($url, $id) { return $url; }
}
class PlayerSkins {
    public static function includeFullscreenBlock() { return false; }
    public static function getPlaysinline() { return ''; }
    public static function playerJSCodeOnLoad($id, $url = '') { return false; }
    public static function isYoutubeIntegrationEnabled() { return true; }
PHP;
        $videoClass = <<<'PHP'
class Video {
    public static $videoTypeLinkVideo = 'linkVideo', $videoTypeEmbed = 'embed', $videoTypeLinkAudio = 'linkAudio';
    public static $typeOptions = ['audio', 'video', 'embed', 'article'];
    public static $iframeAllowAttributes = 'allowfullscreen';
    public static $videoTypeVideo = 'video', $videoTypeNotfound = 'notfound';
    public static $urlTypeFriendly = 'URLFriendly', $urlTypeShort = 'URLShort';
    public function __construct($title = '', $filename = '', $id = 0) {}
    public function getType() { return 'video'; }
    public function getClean_title() { return 'local-title'; }
    public static function get_id_from_clean_title($title) { return $title === 'local-title' ? 31 : false; }
    public static function getCleanFilenameFromFile($filename) { return $filename; }
    public static function getImageFromFilename($filename) { return (object) ['poster' => $filename . '.jpg']; }
PHP;
        eval('namespace ' . __NAMESPACE__ . '; use stdClass; ' . $code . $setup . '}' . $videoClass . $methods . '}');
    }

    private static function extract($file, $pattern, $required = true)
    {
        $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
        if (!preg_match($pattern, $source, $match)) {
            self::assertFalse($required, "{$pattern} not found in {$file}");
            return '';
        }
        return $match[0] . "\n";
    }

    protected function setUp(): void
    {
        global $global;
        $this->get = $_GET;
        $this->global = $global;
        $global = ['systemRootPath' => '/var/www/html/AVideo/', 'salt' => 'test-salt', 'saltV2' => 'test-salt-v2'];
    }

    protected function tearDown(): void
    {
        global $global;
        $_GET = $this->get;
        $global = $this->global;
    }

    private static function decode($fields)
    {
        $_GET['evideo'] = encryptString(json_encode($fields));
        return Video::decodeEvideo();
    }

    /** The value printed as text and inside both kinds of quoted attributes adds no element, attribute or comment end. */
    private function assertInert($value, $label)
    {
        $this->assertIsString($value, $label);
        $this->assertDoesNotMatchRegularExpression('/[<>"\']/', $value, $label);
    }

    public function testIndexRoutesExternalTokensToEmbedAndKeepsLocalWatchSelectors()
    {
        global $global;
        $global['webSiteRootURL'] = 'https://site.test/tube/';
        self::decode(['videoLink' => 'https://vimeo.com/76979871']);
        $token = $_GET['evideo'];
        $_GET = ['evideo' => $token, 'autoplay' => '1'];
        $paths = getIframePaths();
        $this->assertSame($global['systemRootPath'] . 'view/videoEmbeded.php', $paths['path']);
        $this->assertFalse($paths['modeYoutube']);
        parse_str(parse_url($paths['url'], PHP_URL_QUERY), $query);
        $this->assertSame($_GET, $query);

        foreach (['v' => '31', 'videoName' => 'title', 'playlist_id' => '3', 'liveVideoName' => 'live'] as $key => $value) {
            $_GET = [$key => $value, 'evideo' => $token];
            $this->assertSame('view/modeYoutube.php', getIframePaths()['relative'], $key);
        }
        $_GET = [];
        $this->assertSame('view/index_firstPage.php', getIframePaths()['relative']);
    }

    public function testLocalWatchOptionsIgnoreAnExternalToken()
    {
        global $video;
        $saved = $video;
        try {
            $video = ['id' => 31, 'type' => 'video'];
            self::decode(['videoLink' => 'https://vimeo.com/76979871']);
            $this->assertTrue(Video::showYoutubeModeOptions());
            $video = ['id' => 31, 'type' => Video::$videoTypeNotfound];
            self::decode(['views_count' => 12]);
            $this->assertFalse(Video::showYoutubeModeOptions());
        } finally {
            $video = $saved;
        }
    }

    public function testParseVideosConvertsOldLinksToPlayableEmbedLinks()
    {
        $expected = self::decode(['videoLink' => 'https://vimeo.com/76979871']);
        $site = 'https://site.test/tube';
        $url = parseVideos($site . '/evideo/' . $_GET['evideo'], 1);
        $this->assertStringStartsWith($site . '/evideoEmbed/', $url);
        $_GET['evideo'] = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame($expected['video'], Video::decodeEvideo()['video']);
    }

    public function testOrdinaryVideoTitlePathIsUnchanged()
    {
        $video = ['title' => 'A &amp; B | ' . str_repeat('long', 35)];
        $line = self::extract('view/modeYoutube.php', '/^\/\/ make sure the title tag.*?(?=^if \(!empty\(\$video\[.users_id.\]\) && User::hasBlockedUser)/ms');
        eval('namespace ' . __NAMESPACE__ . '; ' . $line);
        $this->assertSame(getSEOTitle($video['title']), $titleTag);
    }

    public function testTokenTextPreservesLiteralNumbersAndOneLevelOfHtmlEntities()
    {
        $original = 'Session #039; Fran&ccedil;ais &amp; HTML &amp;amp;';
        $visible = 'Session #039; Français & HTML &amp;';
        $v = self::decode(['title' => $original, 'description' => $original, 'creator' => $original]);
        foreach ([$v['video']['title'], $v['evideo']->description, $v['video']['creator']] as $encoded) {
            $this->assertSame($visible, html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }

    public function testArticleRendersDescriptionOnceAndKeepsOrdinaryHtml()
    {
        $template = self::extract('view/include/article.php', '/^ *<\/h1>.*?(?=^ *<script>)/ms');
        $render = static function ($evideo, $video) use ($template) {
            ob_start();
            try {
                eval('namespace ' . __NAMESPACE__ . '; ?>' . $template);
                return trim(substr(trim(ob_get_contents()), strlen('</h1>')));
            } finally {
                ob_end_clean();
            }
        };
        $v = self::decode(['description' => "Q&A: 'Live'\nPart <2>"]);
        $this->assertSame("Q&amp;A: &#039;Live&#039;<br />\nPart &lt;2&gt;", $render($v['evideo'], $v['video']));
        $v = self::decode(['description' => self::MARKUP]);
        $this->assertSame(htmlspecialchars(self::MARKUP, ENT_QUOTES, 'UTF-8'), $render($v['evideo'], $v['video']));
        $v = self::decode(['description' => '0', 'videos_id' => 7, 'webSiteRootURL' => 'https://example.test/']);
        $this->assertSame('0', $render($v['evideo'], $v['video']));
        $v = self::decode(['videos_id' => 7, 'webSiteRootURL' => 'https://example.test/']);
        $this->assertSame($v['video']['description'], $render($v['evideo'], $v['video']));
        $this->assertSame('<p>Local</p>', $render(false, ['description' => '<p>Local</p>']));
        $this->assertSame('Q&amp;A', $render(false, ['description' => 'Q&A']));
    }

    public function testNonStringRequestIsInvalid()
    {
        $_GET['evideo'] = ['not a token'];
        $this->assertSame(['evideo' => false, 'video' => []], Video::decodeEvideo());
    }

    public function testShortcutsUseTheValidatedLinkAndCount()
    {
        global $advancedCustom;
        $saved = $advancedCustom;
        try {
            $advancedCustom = (object) ['embedAutoplay' => 1, 'embedLoop' => 0, 'embedStartMuted' => 0, 'embedShowinfo' => 0, 'embedControls' => (object) ['value' => 1]];
            foreach (['https://www.youtube.com/embed/abcDEF12345?a=2&b=3', 'https://vimeo.com/76979871'] as $url) {
                self::decode(['videoLink' => $url, 'views_count' => '12']);
                $this->assertSame($url, Video::getLinkToVideo(0));
                $this->assertSame(parseVideos($url, 1), Video::getLinkToVideo(0, '', true));
                $this->assertTrue(Video::showYoutubeModeOptions());
            }
            self::decode(['title' => 'No views']);
            $this->assertFalse(Video::showYoutubeModeOptions());
        } finally {
            $advancedCustom = $saved;
        }
    }

    public function testTokenNeverReplacesTheLinkOfALocalVideo()
    {
        global $advancedCustom, $advancedCustomUser, $global;
        $saved = [$advancedCustom, $advancedCustomUser];
        try {
            $global['webSiteRootURL'] = 'https://example.test/';
            $advancedCustom = (object) ['embedAutoplay' => 0, 'embedLoop' => 0, 'embedStartMuted' => 0, 'embedShowinfo' => 0, 'embedControls' => (object) ['value' => 1]];
            $advancedCustomUser = (object) ['addChannelNameOnLinks' => false];
            $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/managerPlaylists.php');
            $this->assertSame(2, preg_match_all('/onclick="(avideoModalIframe\(\'<\?php echo Video::getPermaLink\(.*?)">/', $source, $buttons));
            $render = static function () use ($buttons) {
                $row = ['id' => 31];
                ob_start();
                try {
                    eval('namespace ' . __NAMESPACE__ . '; ?>' . implode("\n", $buttons[1]));
                    return [Video::getLinkToVideo(31), Video::getLinkToVideo(31, '', true), ob_get_contents()];
                } finally {
                    ob_end_clean();
                }
            };
            $_GET = [];
            $expected = $render();
            $this->assertSame('https://example.test/video/31/local-title', $expected[0]);
            // isValidURL() accepts these: a local page prints its links in attributes and inline handlers.
            foreach (['https://www.youtube.com/embed/abcDEF12345', 'https://media.example.test/&#39;);x();//', 'https://media.example.test/?a=\\'] as $link) {
                $v = self::decode(['videoLink' => $link]);
                $this->assertSame($link, $v['video']['videoLink']);
                $this->assertSame($expected, $render(), $link);
                $this->assertSame($link, Video::getLinkToVideo($v['video']['id'], $v['video']['clean_title']));
            }
        } finally {
            [$advancedCustom, $advancedCustomUser] = $saved;
        }
    }

    public function testLocalLinksResolvedByCleanTitleIgnoreTheToken()
    {
        global $advancedCustom, $advancedCustomUser, $global;
        $saved = [$advancedCustom, $advancedCustomUser];
        try {
            $global['webSiteRootURL'] = 'https://example.test/';
            $advancedCustom = (object) ['embedAutoplay' => 0, 'embedLoop' => 0, 'embedStartMuted' => 0, 'embedShowinfo' => 0, 'embedControls' => (object) ['value' => 1]];
            $advancedCustomUser = (object) ['addChannelNameOnLinks' => false];
            $link = 'https://vimeo.com/76979871';
            // Even a matching external title must not change the local export in objects/videos.txt.php.
            $v = self::decode(['title' => 'Local title', 'videoLink' => $link]);
            $slug = $v['video']['clean_title'];
            $this->assertSame('local-title', $slug);
            $this->assertSame('https://example.test/video/31/local-title', Video::getURLFriendlyFromCleanTitle($slug));
            $this->assertSame('https://example.test/video/31', Video::getPermaLinkFromCleanTitle($slug));
            $this->assertSame(Video::getLink(31, $slug, true), Video::getURLFriendlyFromCleanTitle($slug, true));
            $this->assertSame($link, Video::getLink($v['video']['id'], $slug));
            $this->assertSame(parseVideos($link), Video::getLink(0, $slug, true));
        } finally {
            [$advancedCustom, $advancedCustomUser] = $saved;
        }
    }

    public function testPlayerSetupKeepsVideoLinkAsAJavaScriptString()
    {
        global $video, $global, $disableYoutubeIntegration;
        $saved = [$video, $disableYoutubeIntegration];
        try {
            $global['webSiteRootURL'] = 'https://example.test/';
            $disableYoutubeIntegration = false;
            $_GET['isEmbedded'] = 'y';
            foreach (['https://www.youtube.com/embed/abcDEF12345?a=2&b=3', 'https://example.test/?a=\\'] as $url) {
                $video = self::decode(['videoLink' => $url])['video'];
                $setup = PlayerSkins::getDataSetup();
                $this->assertSame(1, preg_match('/src: ("(?:[^"\\\\]|\\\\.)*")\}/', $setup, $match));
                $this->assertSame($url, json_decode($match[1]));
                unset($_GET['evideo']);
                $video = ['id' => 31, 'videoLink' => $url];
                $this->assertSame($setup, PlayerSkins::getDataSetup(), 'Local YouTube sources must keep the same URL.');
            }
        } finally {
            [$video, $disableYoutubeIntegration] = $saved;
        }
    }

    public function testWatchPlayerUsesTheExternalLinkWithoutLookingUpALocalFile()
    {
        global $config, $global, $isVideoTypeEmbed, $video, $disableYoutubeIntegration;
        $saved = [$config, $isVideoTypeEmbed, $video, $disableYoutubeIntegration, $_REQUEST];
        try {
            $config = new class { public function getAutoplay() { return false; } };
            $isVideoTypeEmbed = 1;
            $disableYoutubeIntegration = false;
            $_REQUEST = [];
            $global['webSiteRootURL'] = 'https://example.test/';
            $url = 'https://www.youtube.com/embed/abcDEF12345';
            $video = self::decode(['videoLink' => $url, 'filename' => 'ignored'])['video'];
            $this->assertSame('embed', Video::getIncludeType($video));
            $this->assertFalse($video['filename']);
            $this->assertStringContainsString('id="mainVideo"', PlayerSkins::getMediaTag($video['filename']));
            $this->assertSame('y', $_GET['isEmbedded']);
            $this->assertStringContainsString(json_encode($url), PlayerSkins::getDataSetup());
            $video = self::decode(['videoLink' => 'https://vimeo.com/76979871'])['video'];
            $this->assertStringContainsString('src="//player.vimeo.com/video/76979871"', PlayerSkins::getMediaTag($video['filename']));
            $video = self::decode(['videoLink' => 'not a URL'])['video'];
            $this->assertSame('', PlayerSkins::getMediaTag($video['filename']));
        } finally {
            [$config, $isVideoTypeEmbed, $video, $disableYoutubeIntegration, $_REQUEST] = $saved;
        }
    }

    public function testLocalMediaStillChecksTheLocalRowBeforeRendering()
    {
        global $_getVideoFromFileName, $getSourcesLastLine, $t, $t_insensitive;
        $saved = [$_getVideoFromFileName, $getSourcesLastLine, $t, $t_insensitive, $_REQUEST];
        try {
            $getSourcesLastLine = $t = $t_insensitive = $_REQUEST = [];
            // Seed the real getVideoFromFileName() cache for the existing ignoreGroup=true lookup.
            $_getVideoFromFileName = [];
            foreach (['allowed' => 31, 'denied' => 32] as $filename => $id) {
                $_getVideoFromFileName[$filename . '_1_'] = [
                    'id' => $id, 'filename' => $filename, 'title' => 'Local', 'type' => 'video', 'externalOptions' => null,
                ];
            }
            foreach ([false, true] as $withToken) {
                $_GET = [];
                if ($withToken) {
                    self::decode(['videoLink' => 'https://vimeo.com/76979871']);
                }
                PlaybackAccess::$checked = [];
                $html = PlayerSkins::getMediaTag('allowed');
                $this->assertStringContainsString('poster="allowed.jpg"', $html);
                $this->assertStringContainsString('src="allowed.mp4"', $html);
                $this->assertSame('', PlayerSkins::getMediaTag('denied'));
                $this->assertSame(31, $_GET['isMediaPlaySite']);
                $this->assertSame('<video id="live"></video>', PlayerSkins::getMediaTag(false, '<video id="live"></video>'));
                $this->assertSame([31, 32], PlaybackAccess::$checked);
            }
        } finally {
            [$_getVideoFromFileName, $getSourcesLastLine, $t, $t_insensitive, $_REQUEST] = $saved;
            PlaybackAccess::$checked = [];
        }
    }

    public function testExternalPlayerAttributesKeepLiteralUrlCharacters()
    {
        global $config, $isVideoTypeEmbed, $t, $t_insensitive;
        $saved = [$config, $isVideoTypeEmbed, $t, $t_insensitive, $_REQUEST];
        try {
            $t = $t_insensitive = $_REQUEST = [];
            $config = new class { public function getAutoplay() { return false; } };
            $url = 'https://media.example.test/R&copy;2026';
            $poster = $url . '/poster.jpg';
            foreach (['iframe' => $url, 'source' => $url . '/index.m3u8'] as $tag => $link) {
                $v = self::decode(['videoLink' => $link, 'thumbnails' => $poster]);
                $html = PlayerSkins::getMediaTag($v['video']['filename']);
                $dom = new \DOMDocument();
                @$dom->loadHTML($html);
                $this->assertSame($link, $dom->getElementsByTagName($tag)->item(0)->getAttribute('src'));
                if ($tag === 'source') {
                    $this->assertSame($poster, $dom->getElementsByTagName('video')->item(0)->getAttribute('poster'));
                }
            }
        } finally {
            [$config, $isVideoTypeEmbed, $t, $t_insensitive, $_REQUEST] = $saved;
        }
    }

    public function testExternalEmbedPageKeepsTheSameIframeTitleAndShareUrl()
    {
        $init = self::extract('view/videoEmbeded.php', '/^\$url = Video::getLink\(.*?(?=^\$photo = )/ms');
        $template = self::extract('view/videoEmbeded.php', '/^ *<!-- embed <\?php echo basename.*?<\/iframe>/ms');
        $template .= self::extract('view/videoEmbeded.php', '/^ *<a <\?php if \(empty\(\$isDynamicLiveLink\).*?<\/a>/ms');
        $link = 'https://media.example.test/R&copy;2026';
        ['video' => $video, 'evideo' => $evideo] = self::decode(['videoLink' => $link, 'title' => 'Tom &amp; Jerry&#39;s Q&amp;A']);
        $config = new class { public function getWebSiteTitle() { return 'Site'; } };
        $photo = '';
        $embedConfig = new class { public function isAutoplay() { return false; } };
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ' . $init);
            $this->assertSame($link, $url);
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $template);
            $dom = new \DOMDocument();
            @$dom->loadHTML(ob_get_contents());
            $this->assertSame($link, $dom->getElementsByTagName('iframe')->item(0)->getAttribute('src'));
            $this->assertSame($link, $dom->getElementsByTagName('a')->item(0)->getAttribute('href'));
            $this->assertSame("Tom & Jerry's Q&A - Site", trim($dom->getElementsByTagName('a')->item(0)->textContent));
            $this->assertSame($link, $url, 'The share dialog needs the URL before HTML encoding.');
        } finally {
            ob_end_clean();
        }
    }

    public function testTextFieldsLeaveEncodedInBothResults()
    {
        $v = self::decode([
            'videoLink' => 'https://www.youtube.com/embed/abcDEF12345',
            'title' => self::MARKUP,
            'description' => self::MARKUP,
            'creator' => self::MARKUP,
            'duration' => self::MARKUP,
            'filename' => self::MARKUP,
            'type' => self::MARKUP,
            'channelTitle' => self::MARKUP,
        ]);
        foreach (['title', 'description', 'creator', 'duration', 'clean_title'] as $name) {
            $this->assertInert($v['video'][$name], "video {$name}");
        }
        foreach (get_object_vars($v['evideo']) as $name => $value) {
            $this->assertInert((string) $value, "evideo {$name}");
        }
        // Encoded, not lost, and never the raw HTML branch of htmlDescription().
        $this->assertSame(self::MARKUP, htmlspecialchars_decode($v['video']['title'], ENT_QUOTES));
        $this->assertStringNotContainsString('<', Video::htmlDescription($v['video']['description']));
    }

    public function testAlreadyEncodedMarkupIsNotDecoded()
    {
        $encoded = htmlspecialchars(self::MARKUP, ENT_QUOTES, 'UTF-8');
        foreach ([$encoded, htmlspecialchars($encoded, ENT_QUOTES, 'UTF-8')] as $title) {
            $v = self::decode(['title' => $title, 'description' => $title]);
            $this->assertInert($v['video']['title'], $title);
            $this->assertInert($v['video']['description'], $title);
        }
    }

    public function testInvalidUrlsAreRejected()
    {
        foreach ([self::MARKUP, 'javascript://example.test/%0aalert(1)', 'https://example.test/" onerror="alert(1)', 'plain text', ['https://example.test/']] as $url) {
            $v = self::decode(['title' => 'x', 'videos_id' => 7, 'videoLink' => $url, 'webSiteRootURL' => $url, 'thumbnails' => $url, 'poster' => $url]);
            foreach (['videoLink', 'webSiteRootURL', 'thumbnails', 'poster'] as $name) {
                $this->assertEmpty($v['evideo']->$name, $name);
            }
            $this->assertEmpty($v['video']['videoLink']);
            $this->assertEmpty($v['video']['description'], 'No remote description request without a valid site URL.');
        }
    }

    public function testNumericFieldsAreIntegers()
    {
        $v = self::decode(['title' => 'x', 'webSiteRootURL' => 'https://example.test/', 'videos_id' => '7"});alert(1);//', 'users_id' => '3x', 'views_count' => '12<b>']);
        $this->assertSame(7, $v['evideo']->videos_id);
        $this->assertSame(3, $v['evideo']->users_id);
        $this->assertSame(12, $v['evideo']->views_count);
        $this->assertSame(12, $v['video']['views_count']);
        $this->assertStringNotContainsString('alert', $v['video']['description']);
    }

    public function testRemoteDescriptionScriptUsesAnEncodedUrlAndPlainText()
    {
        // The last one passes FILTER_VALIDATE_URL: its backslash must not escape the end of the JavaScript string.
        foreach (['https://example.test/', 'https://example.test/?a=\\'] as $root) {
            $v = self::decode(['title' => 'x', 'videos_id' => 7, 'webSiteRootURL' => $root]);
            $script = $v['video']['description'];
            $this->assertSame(1, preg_match('/url: ("(?:[^"\\\\]|\\\\.)*"),\s*dataType: "json",\s*jsonp: false,/', $script, $match), $root);
            $this->assertSame($root . 'plugin/API/get.json.php?APIName=video&videos_id=7', json_decode($match[1]));
            $this->assertStringNotContainsString('.html(', $script);
            $this->assertStringContainsString('.text(', $script);
        }
    }

    public function testNonObjectsAndNestedValuesAreIgnored()
    {
        foreach (['"text"', '[1,2]', '12', 'not json'] as $plain) {
            $_GET['evideo'] = encryptString($plain);
            $this->assertSame(['evideo' => false, 'video' => []], Video::decodeEvideo(), $plain);
        }
        $v = self::decode(['title' => ['a'], 'description' => ['b' => self::MARKUP], 'views_count' => [1], 'videos_id' => [1], 'duration' => [1]]);
        $this->assertSame('', $v['video']['title']);
        $this->assertSame('', $v['video']['description']);
        $this->assertSame('', $v['video']['duration']);
        $this->assertSame(0, $v['video']['views_count']);
    }

    public function testNormalTokenKeepsItsValues()
    {
        $thumbs = 'https://i.ytimg.com/vi/abcDEF12345/hqdefault.jpg?sqp=a&rs=b';
        $v = self::decode([
            'id' => 'abcDEF12345',
            'title' => 'Plain title 2026 ação',
            'description' => "First line\nSecond line",
            'thumbnails' => $thumbs,
            'poster' => $thumbs,
            'webSiteRootURL' => 'https://example.test/',
            'videoLink' => 'https://www.youtube.com/embed/abcDEF12345',
            'channelTitle' => 'My channel',
            'creator' => 'My channel',
            'duration' => '01:02:03',
            'views_count' => 5,
        ]);
        $this->assertSame('abcDEF12345', $v['evideo']->id);
        $this->assertSame('Plain title 2026 ação', $v['evideo']->title);
        $this->assertSame('Plain title 2026 ação', $v['video']['title']);
        $this->assertSame("First line\nSecond line", $v['video']['description']);
        $this->assertSame($thumbs, $v['evideo']->thumbnails);
        $this->assertSame($thumbs, $v['evideo']->poster);
        $this->assertSame('https://example.test/', $v['evideo']->webSiteRootURL);
        $this->assertSame('https://www.youtube.com/embed/abcDEF12345', $v['video']['videoLink']);
        $this->assertSame('My channel', $v['video']['creator']);
        $this->assertSame('01:02:03', $v['video']['duration']);
        $this->assertSame(5, $v['video']['views_count']);
        $this->assertSame('embed', $v['video']['type']);
        $this->assertSame('', $v['video']['status'], 'The embed status check must not read a missing key or a token-supplied status.');
    }

    public function testVisibleTitleIsTheSameForRawAndYouTubeEncodedTitles()
    {
        foreach (["Tom & Jerry - Don't stop", 'Tom &amp; Jerry - Don&#39;t stop'] as $title) {
            $v = self::decode(['title' => $title, 'videoLink' => 'https://www.youtube.com/embed/abcDEF12345']);
            $this->assertSame("Tom & Jerry - Don't stop", html_entity_decode($v['video']['title'], ENT_QUOTES, 'UTF-8'));
        }
        // Token of view/url2Embed.json.php: no title, description or image.
        $v = self::decode(['videos_id' => 0, 'videoLink' => 'https://vimeo.com/76979871', 'title' => '', 'description' => '', 'webSiteRootURL' => 'https://example.test/', 'thumbnails' => false, 'poster' => false, 'filename' => '', 'type' => 'embed', 'users_id' => 1]);
        $this->assertSame('https://vimeo.com/76979871', $v['video']['videoLink']);
        $this->assertSame('', $v['video']['title']);
        $this->assertSame('', $v['video']['description']);
        $this->assertEmpty($v['evideo']->thumbnails);
    }
}
