<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-79m6-8r2x-ch5g: plugin/AD_Server/log.php is a public tracking endpoint that echoes the request
 * "label" back. It must answer as JSON with nosniff and hex-encode markup characters, while keeping
 * the AdClicked redirect and the response fields unchanged.
 *
 * Run the endpoint, its referrer helper and VastCampaignsLogs in a child process (log.php may
 * exit). Stub the database write and record headers sent before the first body byte.
 */
class AdServerLogJsonResponseTest extends TestCase
{
    private const MARKUP_LABEL = "<b>x</b>&'\"";

    private function runLog(array $request, array $server = [])
    {
        $root = dirname(__DIR__, 2);
        $functions = file_get_contents($root . '/objects/functions.php');
        $this->assertSame(1, preg_match('/^function storeAndGetExternalReferrer\(\).*?^\}/ms', $functions, $referrer));
        $source = file_get_contents($root . '/plugin/AD_Server/Objects/VastCampaignsLogs.php') . "\n"
            . file_get_contents($root . '/plugin/AD_Server/log.php');
        $source = preg_replace('/^<\?php/m', '', $source);
        $source = preg_replace('/^\s*require_once\s[^;]+;\s*$/m', '', $source);

        $harness = <<<'PHP'
<?php
namespace AdServerLogHarness;

use stdClass;

error_reporting(E_ALL);
ini_set('display_errors', '1');
$GLOBALS['adLogHeaders'] = [];
function header($value) {
    // The buffer captures the body for the test. Model a response without buffering.
    if (ob_get_length() === 0) {
        $GLOBALS['adLogHeaders'][] = $value;
    }
}
function _session_start() {}
function _session_write_close() {}
function getRealIpAddr() { return '192.0.2.1'; }
function xss_esc($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
class User { public static function isLogged() { return false; } public static function getId() { return 0; } }
class AD_Server { const STATUS_THAT_DETERMINE_AD_WAS_PLAYED = 'start'; const AD_CLICKED = 'AdClicked'; }
class AVideoPlugin { public static function getDataObject($name) { return (object) ['onlyRewardLoggedUsers' => true]; } }
class ObjectYPT {
    public function __construct($id) {}
    public function save() {
        $GLOBALS['adLogStoredType'] = $this->type;
        $GLOBALS['adLogStoredAgent'] = $this->user_agent;
        return 1;
    }
}
class VastCampaignsVideos {
    public function __construct($id) {}
    public function getVast_campaigns_id() { return 1; }
    public function getLink() { return 'https://advertiser.example/landing'; }
}
class VastCampaigns { public function __construct($id) {} public function addView() {} }

$input = json_decode(base64_decode($argv[1]), true);
$_REQUEST = $input['request'];
$_SERVER = $input['server'] + ['HTTP_HOST' => 'streamer.example'];
ob_start();
register_shutdown_function(function () {
    $body = ob_get_clean();
    echo json_encode(['headers' => $GLOBALS['adLogHeaders'], 'body' => $body,
        'stored' => $GLOBALS['adLogStoredType'] ?? null, 'agent' => $GLOBALS['adLogStoredAgent'] ?? null]);
});
// include_config.php first collects the referrer before starting its output buffer.
storeAndGetExternalReferrer();
PHP;
        $harness .= "\n" . $referrer[0] . "\n" . $source;

        $file = tempnam(sys_get_temp_dir(), 'adlog');
        file_put_contents($file, $harness);
        try {
            $arg = base64_encode(json_encode(['request' => $request, 'server' => $server]));
            $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg($arg));
        } finally {
            unlink($file);
        }
        $result = json_decode((string) $output, true);
        $this->assertIsArray($result, 'log.php harness output: ' . $output);
        return $result;
    }

    public function testPlayerClickWithoutCampaignReturnsJsonWithNosniff(): void
    {
        $result = $this->runLog(['label' => 'AdClicked', 'videos_id' => '5', 'video_position' => '3']);

        $this->assertContains('Content-Type: application/json; charset=utf-8', $result['headers']);
        $this->assertContains('X-Content-Type-Options: nosniff', $result['headers']);
        $this->assertSame('AdClicked', json_decode($result['body'])->label);
    }

    public function testLabelMarkupCharactersAreHexEncoded(): void
    {
        $result = $this->runLog(['label' => self::MARKUP_LABEL, 'video_position' => '0']);

        foreach (['<', '>', '&', "'"] as $char) {
            $this->assertStringNotContainsString($char, $result['body']);
        }
        $this->assertStringContainsString('\u003Cb\u003E', $result['body']);
        $this->assertStringContainsString('\u0026\u0027\u0022', $result['body']);
        // Decoding gives back the exact value, so JSON consumers see no change.
        $this->assertSame(self::MARKUP_LABEL, json_decode($result['body'])->label);
    }

    public function testResponseFieldsAreUnchanged(): void
    {
        $result = $this->runLog(['label' => 'Impression', 'videos_id' => '7', 'campaign_has_videos_id' => '0', 'video_position' => '12']);
        $body = json_decode($result['body'], true);

        $this->assertSame([
            'videos_id' => 7, 'label' => 'Impression', 'users_id' => 'null',
            'campaign_has_videos_id' => 0, 'video_position' => 12, 'externalReferrer' => '', 'save' => 1,
        ], $body);
        $this->assertSame('Impression', $result['stored']);
    }

    public function testVastTrackingWithoutPositionReturnsCleanJson(): void
    {
        // VAST.php supplies no video_position, including on click-through URLs.
        $result = $this->runLog(['label' => 'Impression', 'videos_id' => '7', 'campaign_has_videos_id' => '3']);

        $this->assertContains('Content-Type: application/json; charset=utf-8', $result['headers']);
        $this->assertContains('X-Content-Type-Options: nosniff', $result['headers']);
        $this->assertSame(0, json_decode($result['body'])->video_position);
        $this->assertSame('Impression', $result['stored']);
    }

    public function testMissingLabelKeepsNullWithoutWarningOutput(): void
    {
        $result = $this->runLog(['video_position' => '0']);
        $body = json_decode($result['body'], true);

        $this->assertIsArray($body, $result['body']);
        $this->assertArrayHasKey('label', $body);
        $this->assertNull($body['label']);
    }

    public function testAppWithoutRefererKeepsJsonHeadersAndUserAgent(): void
    {
        $result = $this->runLog(['label' => 'Impression'], ['HTTP_USER_AGENT' => 'ExampleApp/1.0']);

        $this->assertContains('Content-Type: application/json; charset=utf-8', $result['headers']);
        $this->assertContains('X-Content-Type-Options: nosniff', $result['headers']);
        $this->assertSame('', json_decode($result['body'])->externalReferrer);
        $this->assertSame('ExampleApp/1.0', $result['agent']);
    }

    public function testMissingUserAgentKeepsExternalReferrerAndNullAgent(): void
    {
        $result = $this->runLog(['label' => 'Impression'], ['HTTP_REFERER' => 'https://partner.example/a?x=1&y=2']);

        $body = json_decode($result['body']);
        $this->assertIsObject($body, $result['body']);
        $this->assertSame('https://partner.example/a?x=1&amp;y=2', $body->externalReferrer);
        $this->assertSame('Impression', $result['stored']);
        $this->assertNull($result['agent']);
    }

    public function testAdClickedStillRedirectsWithoutJsonBody(): void
    {
        $result = $this->runLog(['label' => 'AdClicked', 'campaign_has_videos_id' => '3']);

        $this->assertSame(['Location: https://advertiser.example/landing'], $result['headers']);
        $this->assertSame('', $result['body']);
        $this->assertSame('AdClicked', $result['stored']);
    }

    public function testImaSdkOriginIsStillIgnored(): void
    {
        $result = $this->runLog(['label' => 'Impression', 'video_position' => '0'], ['HTTP_ORIGIN' => 'https://imasdk.googleapis.com']);

        $this->assertSame([], $result['headers']);
        $this->assertSame('Ignore this log, it may give us fake records', $result['body']);
        $this->assertNull($result['stored']);
    }
}
