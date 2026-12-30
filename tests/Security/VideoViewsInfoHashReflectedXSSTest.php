<?php

namespace Tests\VideoViewsInfoHashReflectedXSS;

use PHPUnit\Framework\TestCase;

class ForbiddenPageCalled extends \Exception
{
}

class Video
{
    public static $canEdit = false;

    public function __construct($title = '', $filename = '', $id = 0)
    {
    }

    public static function canEdit($videos_id)
    {
        return self::$canEdit;
    }

    public static function getVideosListItem($videos_id)
    {
        return '';
    }

    public function getViews_count()
    {
        return 0;
    }

    public function getTotal_seconds_watching()
    {
        return 0;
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

function __($text)
{
    return $text;
}

function number_format_short($n)
{
    return (string) $n;
}

function seconds2human($s)
{
    return (string) $s;
}

/**
 * GHSA-mhp7-95m8-q2c4: view/videoViewsInfo.php printed the raw request `hash` inside the JavaScript
 * strings that build the videoViewsInfo.json.php / videoViewsInfo.csv.php URLs. decryptString() uses a
 * non-strict base64_decode(), so a share hash followed by characters outside the base64 alphabet still
 * opens the page. The page now writes the share hash it builds itself, JSON-encoded for the script.
 *
 * The real page, encrypt_decrypt()/encryptString()/decryptString() and share-signature helpers are executed; only the
 * page dependencies (Video, Page, forbiddenPage, translation/format helpers) are stubbed.
 */
class VideoViewsInfoHashReflectedXSSTest extends TestCase
{
    private const VIDEOS_ID = 7;
    // Only characters outside the base64 alphabet: base64_decode() skips them.
    private const EXTRA_CHARS = '"<>\'&;';

    private static $pageSource;
    private $savedRequest;
    private $savedGlobal;

    public static function setUpBeforeClass(): void
    {
        $functions = file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php');
        foreach (['encrypt_decrypt', 'encryptString', 'decryptString', 'getVideoViewsInfoShareSignature', 'isVideoViewsInfoShareHashValid'] as $name) {
            preg_match('/function ' . $name . '\(.*?\n\}/s', $functions, $matches);
            eval('namespace ' . __NAMESPACE__ . '; ' . $matches[0]);
        }
        self::$pageSource = file_get_contents(dirname(__DIR__, 2) . '/view/videoViewsInfo.php');
    }

    protected function setUp(): void
    {
        $this->savedRequest = $_REQUEST;
        $this->savedGlobal = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = [
            'systemRootPath' => '/var/www/html/AVideo/',
            'saltV2' => 'unit-test-salt-v2',
            'salt' => 'unit-test-salt',
        ];
        Video::$canEdit = false;
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->savedRequest;
        if ($this->savedGlobal === null) {
            unset($GLOBALS['global']);
        } else {
            $GLOBALS['global'] = $this->savedGlobal;
        }
    }

    private function shareHash($videos_id = self::VIDEOS_ID)
    {
        $obj = new \stdClass();
        $obj->videos_id = $videos_id;
        $obj->signature = getVideoViewsInfoShareSignature($videos_id);
        return encryptString($obj);
    }

    private function renderPage(array $request)
    {
        $_REQUEST = $request;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use stdClass; ?>' . self::$pageSource);
        } finally {
            $html = ob_get_clean();
        }
        return $html;
    }

    private function scriptBlock($html)
    {
        $this->assertSame(1, preg_match('/<script type="text\/javascript">(.*?)<\/script>/s', $html, $m));
        return $m[1];
    }

    /**
     * Evaluates `var url = webSiteRootURL + <literal> [+ <literal>];` the way the browser would,
     * for the function that builds the given endpoint URL.
     */
    private function builtURL($script, $endpoint)
    {
        $pattern = '/var url = webSiteRootURL \+ ("view\/' . preg_quote($endpoint, '/') . '[^;\n]*);/';
        $this->assertSame(1, preg_match($pattern, $script, $m), "URL line for {$endpoint} not found");
        $url = '';
        foreach (preg_split('/\s*\+\s*/', $m[1]) as $literal) {
            $value = json_decode($literal);
            $this->assertIsString($value, "Not a plain string literal: {$literal}");
            $url .= $value;
        }
        return $url;
    }

    public function testShareHashIsBase64WithoutPlusOrSlash(): void
    {
        for ($id = 1; $id <= 300; $id++) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+=*$/', $this->shareHash($id));
        }
    }

    public function testLegitimateShareLinkBuildsTheSameURLs(): void
    {
        $hash = $this->shareHash();
        $script = $this->scriptBlock($this->renderPage(['hash' => $hash]));

        $encodedHash = rawurlencode($hash);
        $this->assertSame("view/videoViewsInfo.json.php?videos_id=7&hash={$encodedHash}", $this->builtURL($script, 'videoViewsInfo.json.php'));
        $this->assertSame("view/videoViewsInfo.csv.php?videos_id=7&hash={$encodedHash}", $this->builtURL($script, 'videoViewsInfo.csv.php'));
    }

    public function testOwnerModeKeepsAnEmptyHash(): void
    {
        Video::$canEdit = true;
        $html = $this->renderPage(['videos_id' => self::VIDEOS_ID]);
        $script = $this->scriptBlock($html);

        $this->assertSame('view/videoViewsInfo.json.php?videos_id=7&hash=', $this->builtURL($script, 'videoViewsInfo.json.php'));
        $this->assertSame('view/videoViewsInfo.csv.php?videos_id=7&hash=', $this->builtURL($script, 'videoViewsInfo.csv.php'));
        // The "Share link" button still offers the share hash.
        $this->assertStringContainsString('view/videoViewsInfo.php?hash=' . $this->shareHash() . "'", $html);
    }

    public function testOwnerModeStillRequiresEditPermission(): void
    {
        $this->expectException(ForbiddenPageCalled::class);
        $this->renderPage(['videos_id' => self::VIDEOS_ID]);
    }

    public function testExtraCharactersAfterTheHashNeverReachTheScript(): void
    {
        $hash = $this->shareHash();
        $requestHash = $hash . self::EXTRA_CHARS;
        // Precondition: the lenient decoding still accepts it, so the page renders.
        $this->assertSame(decryptString($hash), decryptString($requestHash));

        $html = $this->renderPage(['hash' => $requestHash]);
        $script = $this->scriptBlock($html);

        $this->assertStringNotContainsString(self::EXTRA_CHARS, $html);
        $this->assertStringNotContainsString('"<>', $script);
        $this->assertStringNotContainsString('&hash=' . $requestHash, $script);
        $encodedHash = rawurlencode($hash);
        $this->assertSame("view/videoViewsInfo.json.php?videos_id=7&hash={$encodedHash}", $this->builtURL($script, 'videoViewsInfo.json.php'));
        $this->assertSame("view/videoViewsInfo.csv.php?videos_id=7&hash={$encodedHash}", $this->builtURL($script, 'videoViewsInfo.csv.php'));
    }

    public function testHashWithoutAVideoIsStillRefused(): void
    {
        $this->expectException(ForbiddenPageCalled::class);
        $this->renderPage(['hash' => $this->shareHash(0)]);
    }
}
