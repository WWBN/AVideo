<?php

namespace Tests\Security\UrlGetContentsPinnedFirstRequest;

use PHPUnit\Framework\TestCase;

// GHSA-8m42-xf4j-88h4: url_get_contents() validated the URL with isSSRFSafeURL() but made the
// first request with file_get_contents(), which resolves the host name again. Only redirect
// hops were pinned to the validated address. The real url_get_contents()/ssrfPinnedFetch()
// run here against recorded transports; nothing goes to the network.
$source = str_replace("\r\n", "\n", \file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php'));
foreach (['url_get_contents', 'ssrfPinnedFetch', 'ssrfCurlResolveEntry', 'remove_utf8_bom', 'isValidM3U8Link', 'isSameDomain', 'get_domain'] as $functionName) {
    if (preg_match('/\nfunction ' . $functionName . '\(.*?\n}\n/s', $source, $match)) {
        eval('namespace ' . __NAMESPACE__ . '; use ErrorException; ' . $match[0]);
    }
}
unset($source, $functionName, $match);

class Transport
{
    public static $validatedIP;
    public static $resolveFails;
    public static $docker;
    public static $fopen;
    public static $streamURLs;
    public static $streamOptions;
    public static $curlOptions;
    public static $responses;
    public static $current;
    public static $wgetCalls;
}

function isValidURLOrPath($url) { return true; }
function isValidURL($url) { return str_starts_with($url, 'http'); }
function isSSRFSafeURL($url, &$ip = null)
{
    // Same-origin URLs pass without resolving, so no address is returned for them.
    $ip = str_starts_with($url, 'https://avideo.example/') ? null : Transport::$validatedIP;
    return true;
}
function isDocker() { return Transport::$docker; }
function try_get_contents_from_local($url) { return false; }
function getSelfUserAgent() { return 'AVideo test'; }
function getCDN() { return 'https://cdn.example/'; }
$domainSource = str_replace("\r\n", "\n", \file_get_contents(dirname(__DIR__, 2) . '/objects/functionsAVideo.php'));
preg_match('/\nfunction isSameDomainAsMyAVideo\(.*?\n}\n/s', $domainSource, $domainMatch);
eval('namespace ' . __NAMESPACE__ . ';' . $domainMatch[0]);
unset($domainSource, $domainMatch);
function session_name() { return 'PHPSESSID'; }
function session_id() { return 'test'; }
function _session_write_close() {}
function ini_get($name) { return $name === 'default_socket_timeout' ? '60' : Transport::$fopen; }
function function_exists($name) { return $name === 'curl_init'; }
function file_get_contents($url, $include, $context)
{
    Transport::$streamURLs[] = $url;
    Transport::$streamOptions[] = stream_context_get_options($context);
    return 'stream body';
}
function get_headers($url, $associative, $context = null)
{
    Transport::$streamURLs[] = $url;
    return ['Content-Length' => 100];
}
function _error_log($message, $type = 0) {}
function ssrfResolveRedirectURL($base, $location) { return $location; }
function curl_init() { Transport::$curlOptions[] = []; return count(Transport::$curlOptions) - 1; }
function curl_setopt($handle, $key, $value)
{
    Transport::$curlOptions[$handle][$key] = $value;
    return $key !== CURLOPT_RESOLVE || !Transport::$resolveFails;
}
function curl_exec($handle)
{
    Transport::$current = array_shift(Transport::$responses) ?? ['body' => false];
    return Transport::$current['body'];
}
function curl_error($handle) { return ''; }
function curl_getinfo($handle, $key)
{
    return $key === CURLINFO_HTTP_CODE ? (Transport::$current['status'] ?? 0) : (Transport::$current['headerSize'] ?? 0);
}
function curl_close($handle) {}
function wget($url, $file, $debug) { ++Transport::$wgetCalls; return false; }
function getTmpDir($name) { return sys_get_temp_dir() . DIRECTORY_SEPARATOR; }

class UrlGetContentsPinnedFirstRequestTest extends TestCase
{
    private $previousGlobal;

    protected function setUp(): void
    {
        $this->previousGlobal = $GLOBALS['global'] ?? null;
        $GLOBALS['global'] = ['webSiteRootURL' => 'https://avideo.example/'];
        Transport::$validatedIP = '203.0.113.10';
        Transport::$resolveFails = Transport::$docker = false;
        Transport::$fopen = true;
        Transport::$streamURLs = [];
        Transport::$streamOptions = [];
        Transport::$curlOptions = [];
        Transport::$responses = [];
        Transport::$wgetCalls = 0;
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->previousGlobal;
    }

    public function testFirstRequestConnectsToTheValidatedAddress()
    {
        Transport::$responses = [['body' => 'pinned body', 'status' => 200, 'headerSize' => 0]];
        $this->assertSame('pinned body', url_get_contents('https://remote.test/epg.xml', '', 5));
        $this->assertSame([], Transport::$streamURLs, 'The host name must not be resolved again');
        $this->assertCount(1, Transport::$curlOptions);
        $this->assertSame(['remote.test:443:203.0.113.10'], Transport::$curlOptions[0][CURLOPT_RESOLVE]);
        $this->assertSame(5, Transport::$curlOptions[0][CURLOPT_TIMEOUT]);
        $this->assertFalse(Transport::$curlOptions[0][CURLOPT_FOLLOWLOCATION]);
    }

    public function testCheckedPlaylistUsesOnePinnedRequestWithTheSizeLimit()
    {
        Transport::$responses = [['body' => "#EXTM3U\n", 'status' => 200]];
        $this->assertTrue(isValidM3U8Link('https://remote.test/live', true, 3, true));
        $this->assertSame([], Transport::$streamURLs);
        $this->assertCount(1, Transport::$curlOptions);
        $this->assertSame(['remote.test:443:203.0.113.10'], Transport::$curlOptions[0][CURLOPT_RESOLVE]);
        $this->assertSame(2 * 1024 * 1024, Transport::$curlOptions[0][CURLOPT_MAXFILESIZE]);
        $this->assertSame(3, Transport::$curlOptions[0][CURLOPT_TIMEOUT]);
    }

    public function testCheckedPlaylistRejectsOversizeBodyWithoutContentLength()
    {
        Transport::$responses = [['body' => "#EXTM3U\n" . str_repeat('x', 2 * 1024 * 1024), 'status' => 200]];
        $this->assertFalse(isValidM3U8Link('https://remote.test/live', true, 3, true));
    }

    public function testPlaylistStopsDuringAnUnknownLengthTransfer()
    {
        Transport::$responses = [['body' => "#EXTM3U\n", 'status' => 200]];
        $this->assertTrue(isValidM3U8Link('https://remote.test/live', true, 3, true));
        $options = Transport::$curlOptions[0];
        $this->assertFalse($options[CURLOPT_NOPROGRESS] ?? true);
        $progress = $options[CURLOPT_PROGRESSFUNCTION];
        $this->assertSame(0, $progress(null, 0, 2097152, 0, 0));
        $this->assertSame(1, $progress(null, 0, 2097153, 0, 0));
    }

    public function testSitePlaylistWithoutStreamsSkipsGetHeadersAndChecksBodySize()
    {
        Transport::$fopen = false;
        Transport::$responses = [['body' => "#EXTM3U\n" . str_repeat('x', 2 * 1024 * 1024), 'status' => 200]];
        $this->assertFalse(isValidM3U8Link('https://avideo.example/live', true, 3, true));
        $this->assertSame([], Transport::$streamURLs);
    }

    public function testFailedPinSetupStopsBeforeTheRequest()
    {
        Transport::$resolveFails = true;
        Transport::$responses = [['body' => 'unreachable', 'status' => 200]];
        $this->assertFalse(url_get_contents('https://remote.test/'));
        $this->assertCount(1, Transport::$responses);
        $this->assertSame([], Transport::$streamURLs);
    }

    public function testUpgradePreservesAgentAndRemovesBomWithoutFopen()
    {
        Transport::$fopen = false;
        $headers = "HTTP/1.1 301 Moved\r\nLocation: https://remote.test/data\r\n\r\n";
        Transport::$responses = [
            ['body' => $headers, 'status' => 301, 'headerSize' => strlen($headers)],
            ['body' => "\xEF\xBB\xBF{}", 'status' => 200],
        ];
        $this->assertSame('{}', url_get_contents('http://remote.test/data'));
        $this->assertSame('AVideo test', Transport::$curlOptions[0][CURLOPT_USERAGENT]);
        $this->assertSame(['remote.test:443:203.0.113.10'], Transport::$curlOptions[1][CURLOPT_RESOLVE]);
    }

    public function testDockerSelfRequestIsRewrittenAfterValidation()
    {
        Transport::$docker = true;
        $this->assertSame('stream body', url_get_contents('https://avideo.example/status'));
        $this->assertSame(['http://localhost/status'], Transport::$streamURLs);
        $this->assertSame([], Transport::$curlOptions);
    }

    public function testIPv6PinIsBracketed()
    {
        Transport::$validatedIP = '2001:4860:4860::8888';
        Transport::$responses = [['body' => 'v6 body', 'status' => 200, 'headerSize' => 0]];
        $this->assertSame('v6 body', url_get_contents('http://remote.test:8080/'));
        $this->assertSame(['remote.test:8080:[2001:4860:4860::8888]'], Transport::$curlOptions[0][CURLOPT_RESOLVE]);
        $this->assertSame(60, Transport::$curlOptions[0][CURLOPT_LOW_SPEED_TIME], 'No timeout keeps the stream idle limit');
    }

    public function testPinnedFailureDoesNotRetryWithAnUnpinnedTransport()
    {
        Transport::$responses = [['body' => false]];
        $this->assertFalse(url_get_contents('https://remote.test/epg.xml'));
        $this->assertCount(1, Transport::$curlOptions);
        $this->assertSame([], Transport::$streamURLs);
        $this->assertSame(0, Transport::$wgetCalls);
    }

    public function testStrictModeIsPassedToThePinnedRequest()
    {
        Transport::$responses = [['body' => 'error page', 'status' => 500, 'headerSize' => 0]];
        $this->assertFalse(url_get_contents('https://remote.test/', '', 0, false, false, true, true, true));
        $this->assertTrue(Transport::$curlOptions[0][CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, Transport::$curlOptions[0][CURLOPT_SSL_VERIFYHOST]);
    }

    public function testLocalReadsStayOnTheStreamPath()
    {
        $this->assertSame('stream body', url_get_contents('php://input'));
        $this->assertSame('stream body', url_get_contents('/tmp/progress.txt'));
        $this->assertSame([], Transport::$curlOptions);
    }

    public function testSameHostDifferentPortGetsAPinAndKeepsCookieOnlyOnFirstHop()
    {
        $headers = "HTTP/1.1 302 Found\r\nLocation: https://remote.test/end\r\n\r\n";
        Transport::$responses = [
            ['body' => $headers, 'status' => 302, 'headerSize' => strlen($headers)],
            ['body' => 'ok', 'status' => 200],
        ];
        $this->assertSame('ok', url_get_contents('https://avideo.example:8443/start'));
        $this->assertSame(['avideo.example:8443:203.0.113.10'], Transport::$curlOptions[0][CURLOPT_RESOLVE]);
        $this->assertSame('PHPSESSID=test', Transport::$curlOptions[0][CURLOPT_COOKIE]);
        $this->assertArrayNotHasKey(CURLOPT_COOKIE, Transport::$curlOptions[1]);
    }

    public function testSiteRedirectWithoutFopenStillChecksTheNextHop()
    {
        Transport::$fopen = false;
        $headers = "HTTP/1.1 302 Found\r\nLocation: https://remote.test/end\r\n\r\n";
        Transport::$responses = [
            ['body' => $headers, 'status' => 302, 'headerSize' => strlen($headers)],
            ['body' => 'ok', 'status' => 200],
        ];
        $this->assertSame('ok', url_get_contents('https://avideo.example/start'));
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, Transport::$curlOptions[0]);
        $this->assertSame('PHPSESSID=test', Transport::$curlOptions[0][CURLOPT_COOKIE]);
        $this->assertSame(['remote.test:443:203.0.113.10'], Transport::$curlOptions[1][CURLOPT_RESOLVE]);
        $this->assertArrayNotHasKey(CURLOPT_COOKIE, Transport::$curlOptions[1]);
    }

    public function testSameOriginRequestKeepsTheStreamPath()
    {
        $this->assertSame('stream body', url_get_contents('https://avideo.example/plugin/Live/stats.json.php'));
        $this->assertSame(['https://avideo.example/plugin/Live/stats.json.php'], Transport::$streamURLs);
        $this->assertSame([], Transport::$curlOptions);
    }

    public function testCustomContextSessionAndUncheckedCallersKeepTheStreamPath()
    {
        $this->assertSame('stream body', url_get_contents('https://remote.test/a', stream_context_create([])));
        $this->assertSame('stream body', url_get_contents('https://avideo.example/b', '', 0, false, true));
        $this->assertSame('stream body', url_get_contents('https://remote.test/b', '', 0, false, true, false));
        $this->assertSame('stream body', url_get_contents('https://remote.test/c', '', 0, false, false, false));
        $this->assertSame(['https://remote.test/a', 'https://avideo.example/b', 'https://remote.test/b', 'https://remote.test/c'], Transport::$streamURLs);
        $this->assertSame([], Transport::$curlOptions);
    }

    public function testPinnedRedirectToTheSiteFallsBackOnceWithoutLooping()
    {
        $headers = "HTTP/1.1 302 Found\r\nLocation: https://avideo.example/back\r\n\r\n";
        Transport::$responses = [['body' => $headers, 'status' => 302, 'headerSize' => strlen($headers)]];
        $this->assertSame('stream body', url_get_contents('https://remote.test/start'));
        $this->assertCount(1, Transport::$curlOptions);
        $this->assertSame(['https://avideo.example/back'], Transport::$streamURLs);
        $this->assertStringNotContainsString('Cookie:', Transport::$streamOptions[0]['http']['header']);
    }

    public function testExplicitSessionStillPinsCheckedRemoteRequest()
    {
        Transport::$responses = [['body' => 'ok', 'status' => 200]];
        $this->assertSame('ok', url_get_contents('https://remote.test/b', '', 0, false, true));
        $this->assertSame([], Transport::$streamURLs);
        $this->assertSame(['remote.test:443:203.0.113.10'], Transport::$curlOptions[0][CURLOPT_RESOLVE]);
        $this->assertSame('PHPSESSID=test', Transport::$curlOptions[0][CURLOPT_COOKIE]);
    }

    public function testCdnPlaylistPreservesFirstCookieAndLimitsRedirectBackToSite()
    {
        Transport::$fopen = false;
        $headers = "HTTP/1.1 302 Found\r\nLocation: https://avideo.example/back\r\n\r\n";
        Transport::$responses = [
            ['body' => $headers, 'status' => 302, 'headerSize' => strlen($headers)],
            ['body' => "#EXTM3U\n", 'status' => 200],
        ];
        $this->assertTrue(isValidM3U8Link('https://cdn.example/live', true, 3, true));
        $this->assertSame('PHPSESSID=test', Transport::$curlOptions[0][CURLOPT_COOKIE] ?? null);
        $this->assertArrayNotHasKey(CURLOPT_COOKIE, Transport::$curlOptions[1]);
        $this->assertSame(2 * 1024 * 1024, Transport::$curlOptions[1][CURLOPT_MAXFILESIZE]);
    }

    public function testDefaultErrorBodyAndEmptySuccessArePreserved()
    {
        Transport::$responses = [
            ['body' => 'missing', 'status' => 404],
            ['body' => '', 'status' => 204],
        ];
        $this->assertSame('missing', url_get_contents('https://remote.test/missing'));
        $this->assertSame('', url_get_contents('https://remote.test/empty'));
        $this->assertCount(2, Transport::$curlOptions);
    }
}
