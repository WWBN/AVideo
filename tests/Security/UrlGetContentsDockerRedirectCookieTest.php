<?php

namespace Tests\Security\UrlGetContentsDockerRedirectCookie;

use PHPUnit\Framework\TestCase;

// GHSA-8m42-xf4j-88h4 follow-up: url_get_contents() drops the session cookie when a stream
// redirect goes to another host. In Docker the first URL is rewritten to http://localhost/,
// so an absolute redirect back to the site itself must not count as another host.
// Route both transports to an ephemeral loopback listener without changing the requested
// URL or Host. The server checks that the first hop really used the Docker rewrite.
$dockerSource = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/objects/functions.php'));
foreach (['url_get_contents', 'remove_utf8_bom', 'isSameDomain', 'get_domain', 'isValidURLOrPath', 'isValidURL',
    'isSSRFSafeURL', 'isPrivateOrLoopbackIP', 'isLoopbackIP', 'isSSRFBlockedSpecialPurposeIP', 'ssrfExtractEmbeddedIPv4',
    'ssrfResolveRedirectURL', 'ssrfNormalizeRedirectPath', 'ssrfPinnedFetch', 'ssrfCurlResolveEntry'] as $dockerFunctionName) {
    if (preg_match('/\nfunction ' . $dockerFunctionName . '\(.*?\n}\n/s', $dockerSource, $dockerMatch)) {
        eval('namespace ' . __NAMESPACE__ . '; use ErrorException; ' . $dockerMatch[0]);
    }
}
$dockerSource = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/objects/functionsAVideo.php'));
preg_match('/\nfunction isSameDomainAsMyAVideo\(.*?\n}\n/s', $dockerSource, $dockerMatch);
eval('namespace ' . __NAMESPACE__ . ';' . $dockerMatch[0]);
unset($dockerSource, $dockerFunctionName, $dockerMatch);

function ssrfResolveHostAddresses($host) { return $host === 'other.example.test' ? ['8.8.8.8'] : []; }
function getCDN() { return $GLOBALS['global']['webSiteRootURL']; }
function stream_context_create($options)
{
    $options['http']['proxy'] = 'tcp://' . UrlGetContentsDockerRedirectCookieTest::$listener;
    return \stream_context_create($options);
}
function ini_get($name)
{
    return $name === 'allow_url_fopen' && UrlGetContentsDockerRedirectCookieTest::$curlOnly ? false : \ini_get($name);
}
function function_exists($name)
{
    return $name === 'curl_init' ? UrlGetContentsDockerRedirectCookieTest::$curlOnly : \function_exists($name);
}
function curl_init()
{
    $ch = \curl_init();
    \curl_setopt($ch, CURLOPT_PROXY, '');
    \curl_setopt($ch, CURLOPT_CONNECT_TO, ['::' . UrlGetContentsDockerRedirectCookieTest::$listener]);
    return $ch;
}
function isDocker() { return true; }
function try_get_contents_from_local($url) { return false; }
function session_name() { return 'PHPSESSID'; }
function session_id() { return 'fixture-session'; }
function _session_write_close() {}
function getSelfUserAgent() { return 'AVideo test'; }
function _error_log($message, $type = 0) {}

class UrlGetContentsDockerRedirectCookieTest extends TestCase
{
    public static $listener;
    public static $curlOnly = false;
    private static $scratchDir = '';
    private static $process = null;
    private static $skipReason = '';
    private $previousGlobal;

    public static function setUpBeforeClass(): void
    {
        if (!\function_exists('proc_open')) {
            self::$skipReason = 'proc_open() is required for the local server.';
            return;
        }
        $probe = @stream_socket_server('tcp://127.0.0.1:0');
        if (!$probe) {
            self::$skipReason = 'A loopback listener is required.';
            return;
        }
        self::$listener = stream_socket_get_name($probe, false);
        fclose($probe);
        self::$scratchDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'avideo-docker-redirect-' . bin2hex(random_bytes(6));
        mkdir(self::$scratchDir, 0777, true);
        file_put_contents(self::$scratchDir . DIRECTORY_SEPARATOR . 'router.php', <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/view/videosListEPG.php' || $path === '/another/view/videosListEPG.php') {
    if (isset($_GET['redirect'])) {
        if (empty($_POST['APISecret'])) {
            exit('missing initial POST');
        }
        $target = ['same' => '127.0.0.1', 'other' => 'other.example.test',
            'path' => '127.0.0.1/another', 'port' => 'other.example.test:8080'][$_GET['redirect']];
        header('Location: http://' . $target . $path, true, 302);
        exit;
    }
    echo $_SERVER['REQUEST_METHOD'] . (file_get_contents('php://input') === '' ? ' empty' : ' body');
    exit;
}
if ($path !== '/landing' && ($_SERVER['HTTP_HOST'] !== 'localhost' || ($_COOKIE['PHPSESSID'] ?? '') !== 'fixture-session')) {
    echo 'unexpected first request';
    exit;
}
if ($path === '/to-site') {
    header('Location: http://127.0.0.1/landing', true, 302);
    exit;
}
if ($path === '/to-other-host') {
    header('Location: http://other.example.test/landing', true, 302);
    exit;
}
echo $_SERVER['HTTP_HOST'] . ' cookie=' . ($_COOKIE['PHPSESSID'] ?? 'none');
PHP
        );
        self::$process = proc_open(
            [PHP_BINARY, '-n', '-S', self::$listener, '-t', self::$scratchDir, self::$scratchDir . DIRECTORY_SEPARATOR . 'router.php'],
            [['pipe', 'r'], ['file', self::$scratchDir . DIRECTORY_SEPARATOR . 'server.log', 'a'], ['file', self::$scratchDir . DIRECTORY_SEPARATOR . 'server.log', 'a']],
            $pipes
        );
        for ($i = 0; $i < 50; $i++) {
            $connection = @stream_socket_client('tcp://' . self::$listener, $errno, $errstr, 0.2);
            if ($connection) {
                fclose($connection);
                return;
            }
            usleep(100000);
        }
        self::fail('The local PHP built-in server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
        if (self::$scratchDir !== '' && str_starts_with(self::$scratchDir, sys_get_temp_dir())) {
            array_map('unlink', glob(self::$scratchDir . DIRECTORY_SEPARATOR . '*'));
            @rmdir(self::$scratchDir);
        }
    }

    protected function setUp(): void
    {
        $this->previousGlobal = $GLOBALS['global'] ?? null;
        if (self::$skipReason !== '') {
            $this->markTestSkipped(self::$skipReason);
        }
        $GLOBALS['global'] = ['webSiteRootURL' => 'http://127.0.0.1/'];
    }

    protected function tearDown(): void
    {
        self::$curlOnly = false;
        $GLOBALS['global'] = $this->previousGlobal;
    }

    public function testRewrittenSelfRequestKeepsTheCookieOnARedirectBackToTheSite()
    {
        if (!ini_get('allow_url_fopen')) {
            $this->markTestSkipped('The stream path requires allow_url_fopen.');
        }
        $this->assertSame('127.0.0.1 cookie=fixture-session', url_get_contents('http://127.0.0.1/to-site', '', 5, false, true));
    }

    public function testRedirectToAnotherHostStillDropsTheCookie()
    {
        if (!ini_get('allow_url_fopen')) {
            $this->markTestSkipped('The stream path requires allow_url_fopen.');
        }
        $this->assertSame('other.example.test cookie=none', url_get_contents('http://127.0.0.1/to-other-host', '', 5, false, true));
    }

    public function testEncoderPostRedirectKeepsCredentialsOnlyForTheSameEndpoint()
    {
        $context = stream_context_create(['http' => ['method' => 'POST', 'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => 'APISecret=fixture']]);
        $url = 'http://127.0.0.1/view/videosListEPG.php?redirect=';
        $fetch = static fn($target) => url_get_contents($target, $context, 5, requireSSRFSafe: false,
            sendSessionCookie: false, restrictPostRedirects: true);
        $this->assertSame('POST body', $fetch($url . 'same'));
        $this->assertSame('GET empty', $fetch($url . 'other'));
        $this->assertSame('GET empty', $fetch($url . 'path'));
        $this->assertSame('GET empty', $fetch(str_replace('127.0.0.1', 'other.example.test', $url) . 'port'));
    }

    public function testCurlOnlyDockerRedirectKeepsSessionOnlyOnTheSite()
    {
        if (!\function_exists('curl_init')) {
            $this->markTestSkipped('The cURL path requires ext-curl.');
        }
        self::$curlOnly = true;
        $this->assertSame('localhost cookie=fixture-session', url_get_contents('http://127.0.0.1/to-site', '', 5, false, true));
        $this->assertSame('other.example.test cookie=none', url_get_contents('http://127.0.0.1/to-other-host', '', 5, false, true));
    }
}
