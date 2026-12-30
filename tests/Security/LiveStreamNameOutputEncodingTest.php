<?php

namespace Tests\Security\LiveStreamNameOutputEncoding;

require_once dirname(__DIR__) . '/fixtures/social-login-user.php';

use PHPUnit\Framework\TestCase;
use function Tests\Security\SocialLoginFixtures\extractProductionMethods;

/**
 * GHSA-fq35-v3mm-qp72: on_publish.php checks only the stream key at the start of the published name, so every page that prints
 * the name must encode it. The production code runs here with test doubles and its output is read back with a DOM parser:
 * the name must stay plain text in one attribute or cell, and still be the exact value socket.js looks for.
 */
class LiveStreamNameOutputEncodingTest extends TestCase
{
    const CARD_FIELDS = ['html', 'htmlExtra', 'htmlExtraVideoPage', 'htmlExtraVideoListItem'];

    public static function setUpBeforeClass(): void
    {
        if (class_exists(__NAMESPACE__ . '\\Live', false)) {
            return;
        }
        $functions = extractProductionMethods('objects/functionsSocket.php', ['getSocketLiveClassName', 'getSocketLivePublicClassName', 'addSocketLivePublicClassToLabels'])
            . str_replace('"LiveUsers"', '"' . __NAMESPACE__ . '\\\\LiveUsers"', extractProductionMethods('objects/functions.php', ['getLiveUsersLabelLive', 'getLivePlaylistId']))
            . extractProductionMethods('objects/functionsPHP.php', ['is_utf8', '_utf8_encode_recursive', '_json_encode'])
            . extractProductionMethods('plugin/Gallery/functions.php', ['createGalleryLiveSectionVideo']);
        eval('namespace ' . __NAMESPACE__ . ";\n" . self::stubs() . $functions
            . "class Live extends LiveStub {\n" . extractProductionMethods('plugin/Live/Live.php', ['getLiveApplicationModelArray', 'getLiveParametersFromKey',
                'getLiveKeyFromRequest', 'cleanUpKey', 'isAdaptiveTransmition', 'isPlayListTransmition', 'isSubTransmition']) . "}\n"
            . "class LiveStreamTitle {\nconst MAX_INDEX_LENGTH = 100;\n" . extractProductionMethods('plugin/Live/Objects/LiveStreamTitle.php', ['normalizeIndex']) . "}\n"
            . 'class LiveNames { ' . extractProductionMethods('plugin/Live/Objects/LiveTransmition.php', ['keyNameFix']) . "}\n");
    }

    private static function stubs()
    {
        return <<<'PHP'
class AVideoPlugin
{
    public static function getObjectData($name) { return (object) ['doNotShowOnlineOfflineLabel' => false]; }
    public static function isEnabledByName($name) { return $name === 'LiveUsers'; }
}
class LiveStub
{
    public static function getPosterThumbsImage(...$args) { return 'poster.jpg'; }
    public static function getCurrentLiveServersId() { return 1; }
    public static function isLiveAndIsReadyFromKey(...$args) { return true; }
}
class LiveTransmition { public static function getFromDbByUser($id) { return ['categories_id' => 1]; } }
class LiveTransmitionHistory
{
    public static $rows = [];
    public static function getActiveLives() { return self::$rows; }
}
class ImagesPlaceHolders
{
    public static $RETURN_URL = 1;
    public static function getVideoAnimationLandscape($type) { return 'placeholder.gif'; }
}
class User
{
    public function __construct($id) {}
    public function getNameIdentificationBd() { return 'Streamer'; }
    public static function getNameIdentificationById($id) { return 'Streamer'; }
    public static function getPhoto($id) { return 'photo.jpg'; }
    public static function getChannelLink($id) { return 'https://site.test/channel/5'; }
    public static function getEmailVerifiedIcon($id) { return ''; }
}
class LiveUsers
{
    public static function getTotalUsers($key, $live_servers_id) { return 3; }
    // same markup as the LiveUsers plugin
    public static function getLabels($class, $totalViews, $viewsClass, $counterClass, $type)
    {
        return '<div class="' . $viewsClass . '"><b class="total_on ' . $class . ' liveUsersOnline"></b></div>'
            . '<div class="' . $viewsClass . '"><b class="views_on_' . $class . ' liveUsersViews">' . $totalViews . '</b></div>';
    }
}
function __($text) { return $text; }
function isLiveLink() { return false; }
function getURL($path) { return 'https://site.test/' . $path; }
function getSocketLivePublicId($key) { return hash('sha256', $key); }
function getGalleryColsCSSClass(...$args) { return 'col-lg-2'; }
function getVideoImagewithHoverAnimation(...$args) { return '<img src="poster.jpg">'; }
function getSEOTitle($title) { return $title; }
function xss_esc_once($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }

PHP;
    }

    public static function names()
    {
        return [
            'main stream' => ['65f0c1d2e3a4b', true],
            'second stream' => ['65f0c1d2e3a4b-2', true],
            'playlist' => ['65f0c1d2e3a4b_12', true],
            'playlist schedule' => ['65f0c1d2e3a4b-ps-7', true],
            'rebroadcast' => ['65f0c1d2e3a4b-RB-15-1', true],
            'double quote and tag' => ['65f0c1d2e3a4b-x"><u>y</u>', false],
            'single quote and tag' => ["65f0c1d2e3a4b-x'><u>y</u>", false],
        ];
    }

    private function parse($html)
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//u')->length, 'the stream name added an element');
        return $xpath;
    }

    private function assertHasClass($class, \DOMElement $element)
    {
        $this->assertStringContainsString(" {$class} ", ' ' . $element->getAttribute('class') . ' ');
    }

    private function card($name)
    {
        global $global;
        $global['systemRootPath'] = dirname(__DIR__, 2) . '/';
        return Live::getLiveApplicationModelArray(['users_id' => 5, 'title' => 'Title', 'link' => 'https://site.test/live', 'imgJPG' => 'a.jpg',
            'type' => 'live', 'LiveUsersLabelLive' => getLiveUsersLabelLive($name, 1), 'uid' => "live_1_{$name}", 'class' => "live_{$name}"]);
    }

    /** @dataProvider names */
    public function testLiveCardsKeepTheNameInsideTheirAttributes($name, $isOrdinary)
    {
        $card = $this->card($name);
        // socket.js and menuRight.php compare className with the decoded class
        $this->assertSame("live_1_{$name}", $card['className']);
        foreach (self::CARD_FIELDS as $field) {
            $root = $this->parse($card[$field])->query('/html/body/*');
            $this->assertSame(1, $root->length, $field);
            $this->assertHasClass("live_1_{$name}", $root->item(0));
            $this->assertStringEndsWith("live_1_{$name}", $root->item(0)->getAttribute('id'));
            if ($isOrdinary) {
                $this->assertStringContainsString("live_1_{$name} ", $card[$field]);
            }
        }
    }

    /** @dataProvider names */
    public function testViewerCountersKeepTheNameInsideTheirClass($name)
    {
        $labels = $this->parse(getLiveUsersLabelLive($name, 1))->query('//b');
        $this->assertSame(2, $labels->length);
        $this->assertHasClass("total_on_live_{$name}_1", $labels->item(0));
        // the public class is built from the published name, not from its encoded form
        $this->assertHasClass('total_on_live_' . hash('sha256', $name) . '_1', $labels->item(0));
        $this->assertHasClass("views_on_total_on_live_{$name}_1", $labels->item(1));
        $this->assertSame(hash('sha256', $name) . '_1', $labels->item(1)->getAttribute('data-live-views'));
    }

    /** @dataProvider names */
    public function testGalleryLiveSectionKeepsTheNameInsideItsClass($name)
    {
        $video = ['id' => 1, 'users_id' => 5, 'title' => 'Title', 'className' => "live_1_{$name}", 'href' => 'https://site.test/live',
            'link' => 'https://site.test/live', 'poster' => 'poster.jpg', 'category' => 'Default', 'clean_category' => 'default', 'description' => ''];
        ob_start();
        createGalleryLiveSectionVideo($video, 1000);
        $root = $this->parse(ob_get_clean())->query('/html/body/*');
        $this->assertSame(1, $root->length);
        $this->assertHasClass("live_1_{$name}", $root->item(0));
        $this->assertHasClass('live_1_' . hash('sha256', $name), $root->item(0));
        $this->assertHasClass('galleryVideo', $root->item(0));
    }

    /** @dataProvider names */
    public function testAdminActiveLivesTabPrintsTheNameAsText($name)
    {
        LiveTransmitionHistory::$rows = [['users_id' => 5, 'title' => 'Title', 'key' => $name]];
        ob_start();
        eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/tabs/tabAdmin.php'));
        $cells = $this->parse(ob_get_clean())->query('//tbody/tr/td');
        $this->assertSame(3, $cells->length);
        $this->assertSame($name, $cells->item(1)->textContent);
    }

    public static function requestedIndexes()
    {
        return ['none' => ['', ''], 'index' => ['2', '-2'], 'rebroadcast' => ['RB-15-1', '-RB-15-1'],
            'quotes and tag' => ['x"\'><u>y</u>', '-xuyu']];
    }

    /**
     * The embed pages build the printed name with keyNameFix(), which cleans the requested live_index but not the stored
     * key, so the label must also clean a name that has other characters.
     * @dataProvider requestedIndexes
     */
    public function testOnlineLabelPrintsOnlyStreamNameCharacters($index, $suffix)
    {
        global $global;
        $global['systemRootPath'] = dirname(__DIR__, 2) . '/';
        $global['webSiteRootURL'] = 'https://site.test/';
        $request = $_REQUEST;
        $_REQUEST = ['live_index' => $index];
        try {
            $requestedName = LiveNames::keyNameFix('65f0c1d2e3a4b');
        } finally {
            $_REQUEST = $request;
        }
        $name = '65f0c1d2e3a4b' . $suffix;
        $this->assertSame($name, $requestedName);
        $this->assertOnlineLabelPrints($name, $requestedName);
        $this->assertOnlineLabelPrints($name, '65f0c1d2e3a4b' . ($index === '' ? '' : "-{$index}"));
    }

    private function assertOnlineLabelPrints($name, $streamName)
    {
        global $global;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents($global['systemRootPath'] . 'plugin/Live/view/onlineLabel.php'));
        } finally {
            $html = ob_get_clean();
        }
        $label = $this->parse(strstr($html, '<script', true))->query('/html/body/*');
        $this->assertSame(1, $label->length);
        $this->assertHasClass("liveViewStatusClass_{$name}_1", $label->item(0));
        $this->assertSame(str_replace('-', '_', "liveViewStatusID_{$name}_1"), $label->item(0)->getAttribute('id'));
        $this->assertStringContainsString('data: {"name": "' . $name . '"}', $html);
        $this->assertStringContainsString('function getStats' . str_replace('-', '_', "liveViewStatusID_{$name}_1") . '()', $html);
        $this->assertStringNotContainsString('<u>', $html);
    }

    /** @dataProvider names */
    public function testMobileChatFrameKeepsTheNameInsideItsClass($name)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/MobileYPT/index.php');
        $this->assertSame(1, preg_match('/\$iframeClass = .*?<\/iframe>\';/s', $source, $code));
        $mobileLive = ['key' => $name, 'live_servers_id' => 1];
        $iframeURL = 'https://site.test/chat';
        eval($code[0]);
        $frame = $this->parse($html)->query('/html/body/*');
        $this->assertSame(1, $frame->length);
        // the class socket.js looks for
        $this->assertSame("yptchat2IframeClass_{$name}_1", $frame->item(0)->getAttribute('class'));
    }

    public static function embeddedNames()
    {
        return self::names() + ['comment and script tag' => ['65f0c1d2e3a4b-<!--<script>&amp;']];
    }

    /**
     * The menu writes the first stats inside its script block; the browser must read the same className and key as before.
     * @dataProvider embeddedNames
     */
    public function testLiveMenuKeepsTheNameInsideItsEmbeddedStats($name)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/view/menuRight.php');
        $this->assertSame(1, preg_match('/echo \'processViewerLiveStats\(.*;/', $source, $code));
        $_menuRightStats = ['applications' => [['className' => "live_{$name}_1", 'key' => $name]]];
        ob_start();
        eval($code[0]);
        $script = ob_get_clean();
        $this->assertDoesNotMatchRegularExpression('/[<>&]/', $script);
        $this->assertSame(1, preg_match('/^processViewerLiveStats\((.*)\);$/s', $script, $argument));
        $this->assertSame($_menuRightStats, json_decode($argument[1], true));
    }

    /**
     * The embed page posts the raw history key to its parent page from a script block.
     * @dataProvider embeddedNames
     */
    public function testLatestOrLiveKeepsTheNameInsideItsPostedMessage($name)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/latestOrLive.php');
        $this->assertSame(1, preg_match('/parent\.postMessage\(<\?php .*?\?>, "\*"\);/', $source, $code));
        $objectToReturnToParentIframe = (object) ['key' => $name, 'title' => '<b>Title</b> & more'];
        ob_start();
        eval('namespace ' . __NAMESPACE__ . '; ?>' . $code[0]);
        $script = ob_get_clean();
        $this->assertDoesNotMatchRegularExpression('/[<>&]/', $script);
        $this->assertSame(1, preg_match('/^parent\.postMessage\((.*), "\*"\);$/s', $script, $argument));
        $this->assertSame(['key' => $name, 'title' => '<b>Title</b> & more'], json_decode($argument[1], true));
    }
}
