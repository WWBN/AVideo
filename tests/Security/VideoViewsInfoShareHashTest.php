<?php

namespace Tests\VideoViewsInfoShareHash;

use PHPUnit\Framework\TestCase;

class ForbiddenPageCalled extends \Exception
{
}

class Video
{
    public static $canEdit = false;
    public static $loaded = [];

    public function __construct($title = '', $filename = '', $id = 0)
    {
        self::$loaded[] = $id;
    }

    public static function canEdit($videos_id)
    {
        return $videos_id > 0 && self::$canEdit;
    }

    public static function getLinkToVideo($videos_id)
    {
        return "/video/{$videos_id}";
    }

    public function getTitle()
    {
        return 'Title';
    }

    public function getDuration_in_seconds()
    {
        return 0;
    }

    public function getClean_title()
    {
        return 'title';
    }
}

class VideoStatistic
{
    const VIEWER_USERS = 'users';
    const VIEWER_GUESTS = 'guests';
    const APP_UNKNOWN = '-';

    public static $requested = [];
    public static $totals = [];

    public static function getViewsApps($videos_id)
    {
        return [];
    }

    public static function getViewsFilters()
    {
        return array_intersect_key($_REQUEST, ['dateFrom' => true, 'dateTo' => true]);
    }

    public static function getAllFromVideos_id($videos_id, $filters)
    {
        self::$requested[] = $videos_id;
        return [['when' => 'now', 'ip' => '203.0.113.7', 'users' => 'viewer', 'location_name' => 'x', 'seconds_watching_video' => 1, 'app' => 'web']];
    }

    public static function getTotalFromVideos_id($videos_id, $filters)
    {
        self::$totals[] = $videos_id;
        return 1;
    }
}

class AVideoPlugin
{
    public static function isEnabledByName($name)
    {
        return false;
    }
}

class AVideoEditor
{
    const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    public static $config;

    public static function printEditor($config)
    {
        self::$config = $config;
    }
}

class Page
{
    public function __construct($title = [])
    {
    }

    public function loadBasicCSSAndJS()
    {
    }

    public function print()
    {
    }
}

function forbiddenPage($message = '')
{
    throw new ForbiddenPageCalled($message);
}

function header($value)
{
}

function csvFormulaEscape($row)
{
    return $row;
}

function __($text)
{
    return $text;
}

/**
 * The "Share link" of view/videoViewsInfo.php opens a video's viewer statistics without login. Its three pages accepted
 * any encrypted value that decoded to an object with videos_id, and other values with that shape are given to anyone.
 * The share hash now carries an HMAC for this purpose and this video.
 *
 * The three real pages and the real encryption/signature helpers are executed; only their dependencies are stubbed.
 */
class VideoViewsInfoShareHashTest extends TestCase
{
    private const VIDEOS_ID = 7;
    private const REFUSED = 'You cannot see this info';
    private const PAGES = ['videoViewsInfo.php', 'videoViewsInfo.json.php', 'videoViewsInfo.csv.php'];

    private static $sources = [];
    private $savedRequest;
    private $savedPost;
    private $savedGlobal;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $functions = file_get_contents($root . '/objects/functions.php');
        foreach (['encrypt_decrypt', 'encryptString', 'decryptString', 'getTokenSaltVerifier', 'getVideoViewsInfoShareSignature', 'isVideoViewsInfoShareHashValid'] as $name) {
            preg_match('/function ' . $name . '\(.*?\n\}/s', $functions, $matches);
            eval('namespace ' . __NAMESPACE__ . '; ' . $matches[0]);
        }
        foreach (self::PAGES as $page) {
            // Replace only the bootstrap and editor includes with the stubs above.
            $source = str_replace(
                "require_once '../videos/configuration.php';",
                '',
                file_get_contents("{$root}/view/{$page}"),
                $count
            );
            self::assertSame(1, $count, $page);
            if ($page === 'videoViewsInfo.php') {
                $source = str_replace("require_once \$global['systemRootPath'] . 'objects/AVideoEditor.php';", '', $source, $count);
                self::assertSame(1, $count, $page);
            }
            self::$sources[$page] = $source;
        }
    }

    protected function setUp(): void
    {
        $this->savedRequest = $_REQUEST;
        $this->savedPost = $_POST;
        $this->savedGlobal = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = [
            'systemRootPath' => '/var/www/html/AVideo/',
            'saltV2' => 'unit-test-salt-v2',
            'salt' => 'unit-test-salt',
        ];
        Video::$canEdit = false;
        Video::$loaded = [];
        VideoStatistic::$requested = [];
        VideoStatistic::$totals = [];
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->savedRequest;
        $_POST = $this->savedPost;
        if ($this->savedGlobal === null) {
            unset($GLOBALS['global']);
        } else {
            $GLOBALS['global'] = $this->savedGlobal;
        }
    }

    private function renderPage($page, array $request)
    {
        $_REQUEST = $request;
        $_POST = [];
        AVideoEditor::$config = null;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; ?>' . self::$sources[$page]);
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /** The hash inside the "Share link" button the owner sees. */
    private function hashMintedByThePage()
    {
        Video::$canEdit = true;
        $html = $this->renderPage('videoViewsInfo.php', ['videos_id' => self::VIDEOS_ID]);
        Video::$canEdit = false;
        $this->assertSame(1, preg_match("/view\/videoViewsInfo\.php\?hash=([^']+)'/", $html, $m));
        return $m[1];
    }

    private function assertRefusedEverywhere($hash)
    {
        foreach (self::PAGES as $page) {
            // videos_id is what the page's own requests add next to the hash; it must not help.
            foreach ([['hash' => $hash], ['hash' => $hash, 'videos_id' => self::VIDEOS_ID]] as $request) {
                try {
                    $this->renderPage($page, $request);
                    $this->fail("{$page} accepted the hash");
                } catch (ForbiddenPageCalled $e) {
                    // One answer for every refused value: it must not tell whether the value decrypted.
                    $this->assertSame(self::REFUSED, $e->getMessage(), $page);
                }
            }
        }
        $this->assertSame([], Video::$loaded);
        $this->assertSame([], VideoStatistic::$requested);
        $this->assertSame([], VideoStatistic::$totals);
    }

    public function testHashMintedByThePageOpensTheStatisticsWithoutLogin(): void
    {
        $hash = $this->hashMintedByThePage();

        $html = $this->renderPage('videoViewsInfo.php', ['hash' => $hash]);
        $this->assertStringContainsString('href="/video/7"', $html);
        // The table and the chart/CSV script now receive parameters before URL encoding.
        $this->assertSame(1, preg_match('/videoViewsInfo\((\{.*\})\);/', $html, $matches));
        $params = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['params'];
        $this->assertSame(['videos_id' => self::VIDEOS_ID, 'hash' => $hash], $params);
        $this->assertSame($params, AVideoEditor::$config['data']);
        $this->assertSame('videoViewsInfo.json.php', AVideoEditor::$config['endpoints']['list']);

        $filters = $params + ['dateFrom' => '2026-12-01', 'dateTo' => '2026-12-31'];
        $page = ['draw' => '4', 'start' => '10', 'length' => '10', 'search' => ['value' => 'view']];
        $json = json_decode($this->renderPage('videoViewsInfo.json.php', $filters + $page));
        $this->assertSame(4, $json->draw);
        $this->assertSame('viewer', $json->data[0]->users);
        $this->assertStringContainsString('viewer', $this->renderPage('videoViewsInfo.csv.php', $filters));
        $this->assertSame([self::VIDEOS_ID, self::VIDEOS_ID], VideoStatistic::$requested);
    }

    public function testTheHashDecidesTheVideoNotTheRequestParameter(): void
    {
        $request = ['hash' => $this->hashMintedByThePage(), 'videos_id' => 8];
        $this->assertStringContainsString('href="/video/7"', $this->renderPage('videoViewsInfo.php', $request));
        $this->renderPage('videoViewsInfo.json.php', $request);
        $this->renderPage('videoViewsInfo.csv.php', $request);
        $this->assertSame([self::VIDEOS_ID], VideoStatistic::$totals);
        $this->assertSame([self::VIDEOS_ID, self::VIDEOS_ID], VideoStatistic::$requested);
    }

    public function testNonStringRequestHashIsRefusedBeforeDecryption(): void
    {
        $this->assertRefusedEverywhere(['unexpected']);
        $this->assertRefusedEverywhere((object) []);
    }

    public function testMalformedHashNeverFallsBackToEditorAccess(): void
    {
        Video::$canEdit = true;
        foreach (['0', [], null] as $hash) {
            $this->assertRefusedEverywhere($hash);
        }
    }

    public function testOldFormatWithOnlyVideosIdIsRefused(): void
    {
        $this->assertRefusedEverywhere(encryptString((object) ['videos_id' => self::VIDEOS_ID]));
    }

    public function testSocketLikeObjectIsRefused(): void
    {
        foreach ([self::VIDEOS_ID, (string) self::VIDEOS_ID] as $videos_id) {
            $this->assertRefusedEverywhere(encryptString(json_encode([
                'sentFrom' => 'browser',
                'from_users_id' => 0,
                'isAdmin' => false,
                'token' => 'token',
                'time' => 1,
                'selfURI' => 'https://example.com/',
                'videos_id' => $videos_id,
                'live_key' => false,
                'purpose' => 'videoViewsInfoShare',
            ])));
        }
    }

    public function testSignatureOfAnotherVideoIsRefused(): void
    {
        $this->assertRefusedEverywhere(encryptString((object) [
            'videos_id' => self::VIDEOS_ID,
            'signature' => getVideoViewsInfoShareSignature(8),
        ]));
    }

    public function testOtherSignatureValuesAreRefused(): void
    {
        $values = [
            null,
            (object) [],
            true,
            '',
            [getVideoViewsInfoShareSignature(self::VIDEOS_ID)],
            // The verifier every getToken() token carries, also for a salt with the same text.
            getTokenSaltVerifier(),
            getTokenSaltVerifier('avideo-video-views-info-share|' . self::VIDEOS_ID),
        ];
        foreach ($values as $signature) {
            $this->assertRefusedEverywhere(encryptString((object) ['videos_id' => self::VIDEOS_ID, 'signature' => $signature]));
        }
    }

    public function testVideosIdMustBeAPositiveInteger(): void
    {
        foreach ([0, -7, '7', '7abc', 7.5, true, null, [7]] as $videos_id) {
            $this->assertRefusedEverywhere(encryptString((object) [
                'videos_id' => $videos_id,
                'signature' => getVideoViewsInfoShareSignature($videos_id),
            ]));
        }
        $this->assertRefusedEverywhere(encryptString((object) [
            'videos_id' => (object) ['id' => self::VIDEOS_ID],
            'signature' => getVideoViewsInfoShareSignature(1),
        ]));
    }

    public function testNonObjectsAndUndecryptableValuesAreRefused(): void
    {
        foreach (['7', '"7"', 'null', '[7]', '[{"videos_id":7}]', 'plain text'] as $plaintext) {
            $this->assertRefusedEverywhere(encryptString($plaintext));
        }
        $this->assertRefusedEverywhere('not-a-hash');
    }

    public function testSignatureDependsOnTheSiteSecrets(): void
    {
        $signature = getVideoViewsInfoShareSignature(self::VIDEOS_ID);
        $this->assertSame($signature, getVideoViewsInfoShareSignature((string) self::VIDEOS_ID));
        foreach (['salt', 'saltV2'] as $secret) {
            $saved = $GLOBALS['global'][$secret];
            $GLOBALS['global'][$secret] = 'another-site';
            $this->assertNotSame($signature, getVideoViewsInfoShareSignature(self::VIDEOS_ID), $secret);
            $GLOBALS['global'][$secret] = $saved;
        }
    }

    public function testOwnerPathIsUnchanged(): void
    {
        foreach (self::PAGES as $page) {
            Video::$canEdit = true;
            $this->assertNotSame('', $this->renderPage($page, ['videos_id' => self::VIDEOS_ID]), $page);
            $this->assertNotSame('', $this->renderPage($page, ['videos_id' => self::VIDEOS_ID, 'hash' => '']), $page);
            Video::$canEdit = false;
            try {
                $this->renderPage($page, ['videos_id' => self::VIDEOS_ID]);
                $this->fail("{$page} skipped Video::canEdit()");
            } catch (ForbiddenPageCalled $e) {
                $this->assertSame(self::REFUSED, $e->getMessage(), $page);
            }
        }
    }
}
