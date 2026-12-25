<?php

namespace Tests\Security\SSRFPinnedFetchToFileRedirect;

use PHPUnit\Framework\TestCase;

// ssrfPinnedFetchToFile() followed every redirect of a same-origin URL
// (empty $resolvedIP) with CURLOPT_FOLLOWLOCATION, without isSSRFSafeURL() on each hop, so a
// same-origin URL redirecting to another port of the same host was fetched and saved
// (objects/aVideoEncoder.json.php downloadURL). Runs the real helpers against two local
// PHP built-in servers: one is the configured webSiteRootURL origin, the other a second port.
$fetchSource = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php'));
foreach (['isPrivateOrLoopbackIP', 'isLoopbackIP', 'isSSRFBlockedSpecialPurposeIP', 'ssrfExtractEmbeddedIPv4', 'ssrfResolveHostAddresses', 'ssrfCurlResolveEntry', 'isSSRFSafeURL', 'ssrfResolveRedirectURL', 'ssrfNormalizeRedirectPath', 'ssrfPinnedFetchToFile', 'ssrfPinnedFetch', 'url_get_contents', 'getLocalTLSCertificateFile', 'isSameDomain', 'get_domain', 'isValidURL', 'remove_utf8_bom', 'isValidM3U8Link'] as $fetchFunctionName) {
    if (preg_match('/\nfunction ' . $fetchFunctionName . '\(.*?\n}\n/s', $fetchSource, $fetchMatch)) {
        eval('namespace ' . __NAMESPACE__ . ';' . $fetchMatch[0]);
    }
}
unset($fetchSource, $fetchFunctionName, $fetchMatch);

function isValidURLOrPath($url) { return isValidURL($url); }
function isSameDomainAsMyAVideo($url) { return str_starts_with($url, $GLOBALS['global']['webSiteRootURL']); }
function isDocker() { return false; }
function try_get_contents_from_local($url) { return false; }
function _session_write_close() {}

class FetchLog
{
    public static $messages = [];
    public static $pins = [];
    public static $rejectPin = false;
    public static $connections = [];
    public static $options = []; // cURL options of each request, in order
    public static $plainTransport = []; // https prefix => local http server that answers it
}

// Keep all transport local, including when the environment configures an HTTP proxy.
// DNS answers for the two public-host fixtures exercise the real URL validator;
// CONNECT_TO routes their real cURL transfers to the loopback fixture servers.
function gethostbyname($host)
{
    if (in_array($host, ['encoder.example.test', 'cdn.example.test'], true)) {
        return '93.184.216.34';
    }
    return \gethostbyname($host);
}

function gethostbynamel($host)
{
    $address = gethostbyname($host);
    return $address === $host ? \gethostbynamel($host) : [$address];
}

function socket_addrinfo_lookup($host)
{
    // Resolve only the fixture's numeric address when the sockets extension is loaded.
    return \socket_addrinfo_lookup(gethostbyname($host));
}

function dns_get_record($host, $type)
{
    return gethostbyname($host) === $host ? \dns_get_record($host, $type) : [];
}

function curl_init($url = null)
{
    $ch = \curl_init($url);
    FetchLog::$options[] = [];
    \curl_setopt($ch, CURLOPT_PROXY, '');
    \curl_setopt($ch, CURLOPT_CONNECT_TO, FetchLog::$connections);
    return $ch;
}

function curl_setopt($ch, $option, $value)
{
    FetchLog::$options[array_key_last(FetchLog::$options)][$option] = $value;
    if ($option === CURLOPT_URL) {
        // The PHP built-in server has no TLS: the code under test keeps its https URL, only the transport changes.
        $value = strtr($value, FetchLog::$plainTransport);
    }
    if ($option === CURLOPT_RESOLVE) {
        FetchLog::$pins[] = $value;
        if (FetchLog::$rejectPin) {
            return false;
        }
    }
    return \curl_setopt($ch, $option, $value);
}

function _error_log($message, $type = 0)
{
    FetchLog::$messages[] = $message;
}

function getSelfUserAgent()
{
    return 'AVideoStreamer test';
}

class SSRFPinnedFetchToFileRedirectTest extends TestCase
{
    const ORIGIN_BODY = 'ORIGIN-SERVER-BODY';
    const OTHER_PORT_BODY = 'OTHER-PORT-BODY';

    private static $scratchDir = '';
    private static $processes = [];
    private static $originPort = 0;
    private static $otherPort = 0;
    private static $skipReason = '';
    private $previousGlobal;
    private $previousCertificatePath = false;

    public static function setUpBeforeClass(): void
    {
        if (!function_exists('curl_init')) {
            self::$skipReason = 'The curl extension is required to run ssrfPinnedFetchToFile().';
            return;
        }
        if (!function_exists('proc_open')) {
            self::$skipReason = 'proc_open() is disabled, so the local PHP built-in servers cannot start.';
            return;
        }
        self::$scratchDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-ssrf-fetch-' . bin2hex(random_bytes(6));
        mkdir(self::$scratchDir . DIRECTORY_SEPARATOR . 'origin', 0777, true);
        mkdir(self::$scratchDir . DIRECTORY_SEPARATOR . 'other', 0777, true);
        self::$originPort = self::findFreePort();
        self::$otherPort = self::findFreePort();
        if (!self::$originPort || !self::$otherPort || self::$originPort === self::$otherPort) {
            self::$skipReason = 'Could not reserve two free local ports.';
            return;
        }

        $origin = 'http://127.0.0.1:' . self::$originPort;
        $other = 'http://127.0.0.1:' . self::$otherPort;
        FetchLog::$connections = [
            'encoder.example.test:' . self::$originPort . ':127.0.0.1:' . self::$originPort,
            'cdn.example.test:' . self::$otherPort . ':127.0.0.1:' . self::$otherPort,
        ];
        $routes = [
            '/direct.mp4' => ['status' => 200, 'body' => self::ORIGIN_BODY],
            '/same-origin-redirect.mp4' => ['status' => 302, 'location' => '/direct.mp4'],
            '/other-port-redirect.mp4' => ['status' => 302, 'location' => $other . '/internal.mp4'],
            '/to-origin.mp4' => ['status' => 302, 'location' => $origin . '/direct.mp4'],
            '/to-origin-then-other-port.mp4' => ['status' => 302, 'location' => $origin . '/other-port-redirect.mp4'],
            '/via-origin.mp4' => ['status' => 302, 'location' => $origin . '/public-redirect.mp4'],
            '/playlist' => ['status' => 302, 'location' => '/playlist-body'],
            '/playlist-body' => ['status' => 200, 'body' => "#EXTM3U\n#EXTINF:3,\nsegment.ts\n"],
            '/oversize' => ['status' => 302, 'location' => $origin . '/large-body'],
            '/loop.mp4' => ['status' => 302, 'location' => '/loop.mp4'],
            '/relative-redirect.mp4' => ['status' => 302, 'location' => 'media/clip.mp4?signature=kept'],
            '/media/clip.mp4' => ['status' => 200, 'body' => self::ORIGIN_BODY],
            '/slow-redirect.mp4' => ['status' => 302, 'location' => '/slow-content.mp4', 'delay' => 650000],
            '/slow-content.mp4' => ['status' => 200, 'body' => self::ORIGIN_BODY, 'delay' => 650000],
            '/to-slow-origin.mp4' => ['status' => 302, 'location' => $origin . '/slow-redirect.mp4'],
            '/two-redirects.mp4' => ['status' => 302, 'location' => $origin . '/same-origin-redirect.mp4'],
            '/missing-location.mp4' => ['status' => 302, 'body' => 'REDIRECT-BODY'],
            '/public-redirect.mp4' => ['status' => 302, 'location' => 'http://cdn.example.test:' . self::$otherPort . '/media//clip.mp4?signature=a%2Fb&part=2'],
            '/https-redirect.mp4' => ['status' => 302, 'location' => 'HTTPS://cdn.example.test/clip.mp4'],
            '/slow-public-redirect.mp4' => ['status' => 302, 'location' => 'http://cdn.example.test:' . self::$otherPort . '/slow-content.mp4', 'delay' => 650000],
        ];
        $originRouter = '<?php $routes = ' . var_export($routes, true) . ';'
            . ' file_put_contents(__DIR__ . "/requests.log", $_SERVER["REQUEST_URI"] . "\n", FILE_APPEND);'
            . ' $path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);'
            . ' if ($path === "/large-body") { echo "#EXTM3U\n", str_repeat("x", 2097152); return true; }'
            . ' if (!isset($routes[$path])) { http_response_code(404); echo "missing"; return true; }'
            . ' $route = $routes[$path]; if (!empty($route["delay"])) { usleep($route["delay"]); } http_response_code($route["status"]);'
            . ' if (!empty($route["location"])) { header("Location: " . $route["location"]); return true; }'
            . ' header("Content-Type: video/mp4"); echo $route["body"]; return true;';
        $otherRouter = '<?php file_put_contents(__DIR__ . "/requests.log", $_SERVER["REQUEST_URI"] . "\n", FILE_APPEND);'
            . ' if ($_SERVER["REQUEST_URI"] === "/slow-content.mp4") { usleep(650000); }'
            . ' header("Content-Type: video/mp4"); echo ' . var_export(self::OTHER_PORT_BODY, true) . '; return true;';
        self::startServer('origin', self::$originPort, $originRouter);
        self::startServer('other', self::$otherPort, $otherRouter);
        foreach ([self::$originPort, self::$otherPort] as $port) {
            if (!self::waitForPort($port)) {
                self::$skipReason = "The PHP built-in server on 127.0.0.1:{$port} did not start.";
                return;
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$processes as $process) {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }
        self::$processes = [];
        $tmp = realpath(sys_get_temp_dir());
        $dir = self::$scratchDir ? realpath(self::$scratchDir) : false;
        if ($dir && $tmp && strpos($dir, $tmp) === 0 && $dir !== $tmp) {
            foreach (['origin', 'other', ''] as $sub) {
                foreach (glob($dir . DIRECTORY_SEPARATOR . ($sub === '' ? '' : $sub . DIRECTORY_SEPARATOR) . '*') ?: [] as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
                if ($sub !== '') {
                    @rmdir($dir . DIRECTORY_SEPARATOR . $sub);
                }
            }
            @rmdir($dir);
        }
    }

    private static function findFreePort()
    {
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if (!$server) {
            return 0;
        }
        $name = stream_socket_get_name($server, false);
        fclose($server);
        return (int) substr($name, strrpos($name, ':') + 1);
    }

    private static function startServer($name, $port, $routerCode)
    {
        $dir = self::$scratchDir . DIRECTORY_SEPARATOR . $name;
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'router.php', $routerCode);
        $log = self::$scratchDir . DIRECTORY_SEPARATOR . $name . '-server.log';
        $process = proc_open(
            [PHP_BINARY, '-n', '-S', '127.0.0.1:' . $port, '-t', $dir, $dir . DIRECTORY_SEPARATOR . 'router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            $dir
        );
        if (is_resource($process)) {
            self::$processes[] = $process;
        }
    }

    private static function waitForPort($port)
    {
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket) {
                fclose($socket);
                return true;
            }
            usleep(100000);
        }
        return false;
    }

    protected function setUp(): void
    {
        $this->previousGlobal = $GLOBALS['global'] ?? null;
        if (self::$skipReason !== '') {
            $this->markTestSkipped(self::$skipReason);
        }
        $GLOBALS['global'] = ['webSiteRootURL' => 'http://127.0.0.1:' . self::$originPort . '/'];
        FetchLog::$messages = [];
        FetchLog::$pins = [];
        FetchLog::$rejectPin = false;
        FetchLog::$options = [];
        FetchLog::$plainTransport = [];
        $this->previousCertificatePath = getenv('TLS_CERTIFICATE_FILE');
        foreach (['origin', 'other'] as $name) {
            file_put_contents(self::$scratchDir . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR . 'requests.log', '');
        }
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->previousGlobal;
        if (self::$skipReason === '') {
            putenv('TLS_CERTIFICATE_FILE' . ($this->previousCertificatePath === false ? '' : '=' . $this->previousCertificatePath));
        }
    }

    /** Follows origin -> CDN and returns the TLS options used on each of the two hops. */
    private function tlsOptionsOfEachHop($certificatePath, ...$verifyTLS)
    {
        putenv('TLS_CERTIFICATE_FILE=' . $certificatePath);
        $dest = $this->dest();
        $url = $this->originURL('/public-redirect.mp4');
        $this->assertSame(strlen(self::OTHER_PORT_BODY), ssrfPinnedFetchToFile($url, $dest, null, 30, 5, ...$verifyTLS));
        @unlink($dest);
        $this->assertCount(2, FetchLog::$options);
        return array_map(function ($options) {
            return [$options[CURLOPT_SSL_VERIFYPEER], $options[CURLOPT_SSL_VERIFYHOST], $options[CURLOPT_CAINFO] ?? null];
        }, FetchLog::$options);
    }

    public function testCertificatesAreNotVerifiedByDefault()
    {
        $this->assertSame([[false, 0, null], [false, 0, null]], $this->tlsOptionsOfEachHop(__FILE__));
    }

    public function testVerificationCoversEveryHopAndTrustsTheLocalCertificateOnlyOnTheSiteHost()
    {
        $this->assertSame([[true, 2, __FILE__], [true, 2, null]], $this->tlsOptionsOfEachHop(__FILE__, true));
        $this->assertContains(['cdn.example.test:' . self::$otherPort . ':93.184.216.34'], FetchLog::$pins);
    }

    public function testVerificationWithoutALocalCertificateFileUsesTheSystemAuthorities()
    {
        $this->assertSame([[true, 2, null], [true, 2, null]], $this->tlsOptionsOfEachHop(self::$scratchDir . '/missing.crt', true));
    }

    /** @dataProvider httpsRedirects */
    public function testVerificationRefusesOnlyARedirectFromHttpsToHttp($path, $verifyTLS, $followed)
    {
        FetchLog::$plainTransport = [
            'https://encoder.example.test/' => 'http://encoder.example.test:' . self::$originPort . '/',
            'HTTPS://cdn.example.test/' => 'http://cdn.example.test:' . self::$otherPort . '/',
        ];
        $dest = $this->dest();
        $result = ssrfPinnedFetchToFile('https://encoder.example.test' . $path, $dest, '93.184.216.34', 30, 5, $verifyTLS);
        $requests = file_get_contents(self::$scratchDir . '/other/requests.log');
        if ($followed) {
            $this->assertSame(strlen(self::OTHER_PORT_BODY), $result);
            $this->assertNotSame('', $requests);
            @unlink($dest);
            return;
        }
        $this->assertFalse($result);
        $this->assertFileDoesNotExist($dest);
        $this->assertSame('', $requests, 'The http hop must not be requested');
        $this->assertStringContainsString('HTTPS to HTTP redirect blocked', implode("\n", FetchLog::$messages));
    }

    public function httpsRedirects(): array
    {
        return [
            'https to http, setting off' => ['/public-redirect.mp4', false, true],
            'https to http, setting on' => ['/public-redirect.mp4', true, false],
            'https to https, setting on' => ['/https-redirect.mp4', true, true],
        ];
    }

    private function dest()
    {
        return self::$scratchDir . DIRECTORY_SEPARATOR . 'dest-' . bin2hex(random_bytes(6)) . '.mp4';
    }

    private function originURL($path)
    {
        return 'http://127.0.0.1:' . self::$originPort . $path;
    }

    public function testFixtureOriginIsSameOriginAndOtherPortIsRefused()
    {
        $ip = null;
        $this->assertTrue(isSSRFSafeURL($this->originURL('/direct.mp4'), $ip));
        $this->assertEmpty($ip, 'A same-origin URL leaves the resolved IP empty');
        $this->assertFalse(isSSRFSafeURL('http://127.0.0.1:' . self::$otherPort . '/internal.mp4'));
    }

    public function testPlaylistFollowsRelativeRedirectAndLimitsResponseAfterSiteRedirect()
    {
        $url = 'http://encoder.example.test:' . self::$originPort;
        $this->assertTrue(isValidM3U8Link($url . '/playlist', false, 3, true));
        $this->assertSame("/playlist\n/playlist-body\n", file_get_contents(self::$scratchDir . '/origin/requests.log'));
        $this->assertCount(2, FetchLog::$pins);
        $this->assertFalse(isValidM3U8Link($url . '/oversize', false, 3, true));
        $this->assertCount(3, FetchLog::$pins);
    }

    public function testCurlActuallyUsesTheSuppliedAddressWithoutConnectTo()
    {
        // This fixture name has no CONNECT_TO entry. Only the supplied loopback pin can reach the server.
        $url = 'http://pinned.example.test:' . self::$originPort . '/direct.mp4';
        $this->assertSame(self::ORIGIN_BODY, ssrfPinnedFetch($url, '127.0.0.1', 3));
        $this->assertSame("/direct.mp4\n", file_get_contents(self::$scratchDir . '/origin/requests.log'));
    }

    public function testFirstResponseWithoutLocationMatchesLegacyStreamBehavior()
    {
        $path = '/missing-location.mp4';
        $legacy = 'REDIRECT-BODY';
        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create(['http' => ['follow_location' => 0]]);
            $this->assertSame($legacy, file_get_contents($this->originURL($path), false, $ctx));
        }
        $url = 'http://encoder.example.test:' . self::$originPort . $path;
        $this->assertSame($legacy, url_get_contents($url));
        $this->assertFalse(url_get_contents($url, failOnError: true));
    }

    public function testRejectedPinLeavesNoDownloadOrRequest()
    {
        FetchLog::$rejectPin = true;
        $url = 'http://encoder.example.test:' . self::$originPort . '/direct.mp4';
        $dest = $this->dest();
        $this->assertFalse(ssrfPinnedFetchToFile($url, $dest, '93.184.216.34', 30));
        $this->assertFileDoesNotExist($dest);
        $this->assertSame('', file_get_contents(self::$scratchDir . '/origin/requests.log'));
    }

    public function testPinnedAndStreamRequestsShareOneRedirectLimit()
    {
        $url = 'http://encoder.example.test:' . self::$originPort . '/via-origin.mp4';
        $this->assertFalse(ssrfPinnedFetch($url, '93.184.216.34', 0, 1));
        $this->assertCount(1, FetchLog::$pins);
        $this->assertSame(self::OTHER_PORT_BODY, ssrfPinnedFetch($url, '93.184.216.34', 0, 2));
        $this->assertCount(3, FetchLog::$pins);
    }

    public function testSameOriginRedirectToAnotherPortIsNotFollowed()
    {
        $dest = $this->dest();
        $this->assertFalse(ssrfPinnedFetchToFile($this->originURL('/other-port-redirect.mp4'), $dest, null, 30));
        $this->assertFileDoesNotExist($dest);
        $this->assertStringContainsString('blocked unsafe redirect', implode("\n", FetchLog::$messages));
    }

    public function testExternalRedirectThroughTheOriginToAnotherPortIsNotFollowed()
    {
        // The first hop is pinned (as an external URL is after isSSRFSafeURL()); its Location is the
        // configured origin, which used to recurse into the unchecked follow-redirects request.
        $dest = $this->dest();
        $url = 'http://external.example.test:' . self::$originPort . '/to-origin-then-other-port.mp4';
        $this->assertFalse(ssrfPinnedFetchToFile($url, $dest, '127.0.0.1', 30));
        $this->assertFileDoesNotExist($dest);
        $this->assertStringContainsString('blocked unsafe redirect', implode("\n", FetchLog::$messages));
    }

    public function testSameOriginContentIsWritten()
    {
        $dest = $this->dest();
        $this->assertSame(strlen(self::ORIGIN_BODY), ssrfPinnedFetchToFile($this->originURL('/direct.mp4'), $dest, null, 30));
        $this->assertSame(self::ORIGIN_BODY, file_get_contents($dest));
        @unlink($dest);
    }

    public function testSameOriginRedirectToAnotherPathIsFollowed()
    {
        $dest = $this->dest();
        $this->assertSame(strlen(self::ORIGIN_BODY), ssrfPinnedFetchToFile($this->originURL('/same-origin-redirect.mp4'), $dest, null, 30));
        $this->assertSame(self::ORIGIN_BODY, file_get_contents($dest));
        @unlink($dest);
    }

    public function testPinnedExternalURLRedirectingToTheOriginIsFollowed()
    {
        $dest = $this->dest();
        $url = 'http://external.example.test:' . self::$originPort . '/to-origin.mp4';
        $this->assertSame(strlen(self::ORIGIN_BODY), ssrfPinnedFetchToFile($url, $dest, '127.0.0.1', 30));
        $this->assertSame(self::ORIGIN_BODY, file_get_contents($dest));
        @unlink($dest);
    }

    public function testPinnedExternalURLContentIsWritten()
    {
        $dest = $this->dest();
        $url = 'http://external.example.test:' . self::$otherPort . '/file.mp4';
        $this->assertSame(strlen(self::OTHER_PORT_BODY), ssrfPinnedFetchToFile($url, $dest, '127.0.0.1', 30));
        $this->assertSame(self::OTHER_PORT_BODY, file_get_contents($dest));
        @unlink($dest);
    }

    public function testSameOriginRedirectLoopStopsAtTheLimit()
    {
        $dest = $this->dest();
        $this->assertFalse(ssrfPinnedFetchToFile($this->originURL('/loop.mp4'), $dest, null, 30, 3));
        $this->assertFileDoesNotExist($dest);
        $this->assertStringContainsString('too many redirects', implode("\n", FetchLog::$messages));
    }

    public function testSameOriginHttpErrorIsRejectedAndRemoved()
    {
        $dest = $this->dest();
        $this->assertFalse(ssrfPinnedFetchToFile($this->originURL('/missing.mp4'), $dest, null, 30));
        $this->assertFileDoesNotExist($dest);
        $this->assertStringContainsString('HTTP 404', implode("\n", FetchLog::$messages));
    }

    public function testSameOriginRelativeRedirectIsResolvedAndFollowed()
    {
        $dest = $this->dest();
        $this->assertSame(strlen(self::ORIGIN_BODY), ssrfPinnedFetchToFile($this->originURL('/relative-redirect.mp4'), $dest, null, 30));
        $this->assertSame(self::ORIGIN_BODY, file_get_contents($dest));
        $this->assertSame("/relative-redirect.mp4\n/media/clip.mp4?signature=kept\n", file_get_contents(self::$scratchDir . '/origin/requests.log'));
        @unlink($dest);
    }

    public function testSkippedSetupPreservesGlobalConfiguration()
    {
        $before = $GLOBALS['global'];
        $fixture = new self('testFixtureOriginIsSameOriginAndOtherPortIsRefused');
        self::$skipReason = 'Simulate unavailable local server support.';
        try {
            $fixture->runBare();
        } catch (\PHPUnit\Framework\SkippedTestError $e) {
            // PHPUnit also runs tearDown() when setUp() skips a test.
        } finally {
            self::$skipReason = '';
        }
        $this->assertSame($before, $GLOBALS['global']);
    }

    public function testSameOriginTimeoutCoversTheWholeRedirectChain()
    {
        $dest = $this->dest();
        $this->assertFalse(ssrfPinnedFetchToFile($this->originURL('/slow-redirect.mp4'), $dest, null, 1));
        $this->assertFileDoesNotExist($dest);
    }

    public function testExternalToSameOriginTimeoutCoversTheRemainingChain()
    {
        $dest = $this->dest();
        $url = 'http://external.example.test:' . self::$originPort . '/to-slow-origin.mp4';
        $this->assertFalse(ssrfPinnedFetchToFile($url, $dest, '127.0.0.1', 1));
        $this->assertFileDoesNotExist($dest);
    }

    /** @dataProvider redirectBudgets */
    public function testRedirectBudgetIsSharedAcrossSameOriginAndPinnedHops($pinnedStart, $maxRedirects, $succeeds, $requestCount)
    {
        $dest = $this->dest();
        $url = $pinnedStart
            ? 'http://external.example.test:' . self::$originPort . '/two-redirects.mp4'
            : $this->originURL('/two-redirects.mp4');
        $result = ssrfPinnedFetchToFile($url, $dest, $pinnedStart ? '127.0.0.1' : null, 30, $maxRedirects);
        if ($succeeds) {
            $this->assertSame(strlen(self::ORIGIN_BODY), $result);
            $this->assertSame(self::ORIGIN_BODY, file_get_contents($dest));
        } else {
            $this->assertFalse($result);
            $this->assertFileDoesNotExist($dest);
        }
        $requests = file(self::$scratchDir . '/origin/requests.log', FILE_IGNORE_NEW_LINES);
        $this->assertCount($requestCount, $requests);
    }

    public function redirectBudgets(): array
    {
        return [
            'same origin, zero' => [false, 0, false, 1],
            'same origin, last hop still redirects' => [false, 1, false, 2],
            'same origin, exactly enough' => [false, 2, true, 3],
            'pinned to origin, zero' => [true, 0, false, 1],
            'pinned to origin, last hop still redirects' => [true, 1, false, 2],
            'pinned to origin, exactly enough' => [true, 2, true, 3],
        ];
    }

    public function testMissingLocationIsRejectedAndRemoved()
    {
        $dest = $this->dest();
        $this->assertFalse(ssrfPinnedFetchToFile($this->originURL('/missing-location.mp4'), $dest, null, 30));
        $this->assertFileDoesNotExist($dest);
        $this->assertStringContainsString('without Location', implode("\n", FetchLog::$messages));
    }

    public function testUnopenableDestinationDoesNotMakeARequest()
    {
        $dest = self::$scratchDir . '/nonexistent/dest.mp4';
        $this->assertFalse(@ssrfPinnedFetchToFile($this->originURL('/direct.mp4'), $dest, null, 30));
        $this->assertFileDoesNotExist($dest);
        $this->assertSame('', file_get_contents(self::$scratchDir . '/origin/requests.log'));
        $this->assertStringContainsString('cannot open dest file', implode("\n", FetchLog::$messages));
    }

    /** @dataProvider startingOrigins */
    public function testPublicRedirectIsValidatedPinnedAndKeepsItsSignedQuery($pinnedStart)
    {
        $dest = $this->dest();
        $url = $pinnedStart
            ? 'http://encoder.example.test:' . self::$originPort . '/public-redirect.mp4'
            : $this->originURL('/public-redirect.mp4');
        $ip = null;
        $this->assertTrue(isSSRFSafeURL($url, $ip));
        $this->assertSame(strlen(self::OTHER_PORT_BODY), ssrfPinnedFetchToFile($url, $dest, $ip, 30));
        $this->assertSame(self::OTHER_PORT_BODY, file_get_contents($dest));
        $this->assertContains(['cdn.example.test:' . self::$otherPort . ':93.184.216.34'], FetchLog::$pins);
        $this->assertSame("/media//clip.mp4?signature=a%2Fb&part=2\n", file_get_contents(self::$scratchDir . '/other/requests.log'));
    }

    public function startingOrigins(): array
    {
        return ['configured origin' => [false], 'public encoder' => [true]];
    }

    /** @dataProvider startingOrigins */
    public function testTimeoutBudgetIsPreservedWhenRedirectingToAPublicHost($pinnedStart)
    {
        $dest = $this->dest();
        $url = $pinnedStart
            ? 'http://encoder.example.test:' . self::$originPort . '/slow-public-redirect.mp4'
            : $this->originURL('/slow-public-redirect.mp4');
        $ip = null;
        $this->assertTrue(isSSRFSafeURL($url, $ip));
        $result = ssrfPinnedFetchToFile($url, $dest, $ip, 1);
        if ($pinnedStart) {
            // Entirely external chains retain the existing timeout per request.
            $this->assertSame(strlen(self::OTHER_PORT_BODY), $result);
            $this->assertSame(self::OTHER_PORT_BODY, file_get_contents($dest));
        } else {
            $this->assertFalse($result);
            $this->assertFileDoesNotExist($dest);
        }
    }

    /**
     * The shared resolver (also used by url_get_contents(), ssrfPinnedFetch() and
     * getHeaderContentTypeFromURL()) keeps its existing normalization.
     *
     * @dataProvider redirectPaths
     */
    public function testRelativeRedirectResolutionIsUnchanged($location, $expected)
    {
        $this->assertSame('https://encoder.example.test' . $expected, ssrfResolveRedirectURL('https://encoder.example.test/folder/start.mp4?old=1', $location));
    }

    public function redirectPaths(): array
    {
        return [
            'parent directory' => ['../direct.mp4?signature=a%2Fb&part=2', '/direct.mp4?signature=a%2Fb&part=2'],
            'query only' => ['?signature=new', '/folder/start.mp4?signature=new'],
            'repeated slashes' => ['media//clip.mp4', '/folder/media/clip.mp4'],
            'trailing slashes' => ['media//', '/folder/media/'],
            'final dot' => ['media/.', '/folder/media'],
            'final parent' => ['media/nested/..', '/folder/media'],
        ];
    }
}
