<?php

namespace Tests\NavbarNoNavbarLink;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-93fc-93xg-8863: with ?noNavbar=1, view/include/navbar.php prints a "show the navbar again" link built
 * from basename($_SERVER['PHP_SELF']) and the query string. PHP_SELF carries PATH_INFO already decoded by the
 * web server, so the last path segment reached the href attribute verbatim. The link now points to the script
 * itself (SCRIPT_NAME) and the whole href is HTML-attribute encoded. Same root cause as getSelfURI()
 * (tests/Security/SelfURIPathInfoXSSTest.php, GHSA-qmxq-pxm6-q5w8), whose path samples are reused here.
 *
 * The real navbar.php is rendered in a separate PHP process, with only the helpers its noNavbar branch calls
 * stubbed, so no application bootstrap, session or plugin class of this test process is involved.
 */
class NavbarNoNavbarLinkPathInfoTest extends TestCase
{
    private const PATH_INFO_SAMPLES = [
        '/x</script><svg onload=alert(1)>',
        '/x" autofocus onfocus=alert(1) x="',
        "/x';alert(1);//",
        '/x</style><svg onload=alert(1)>',
        "/x\\\n`{}|^",
    ];

    private static function renderNavbar(array $server, array $get)
    {
        $navbar = dirname(__DIR__, 2) . '/view/include/navbar.php';
        $code = '<?php
            function TimeLogStart($name) { return $name; }
            function TimeLogEnd($name, $line, $tolerance = 0) {}
            function isInfiniteScroll() { return false; }
            function isIframe() { return false; }
            function _session_start() {}
            $_SESSION = [];
            $_SERVER = array_merge($_SERVER, ' . var_export($server, true) . ');
            foreach (["SCRIPT_NAME", "PHP_SELF"] as $key) {
                if (!array_key_exists($key, ' . var_export($server, true) . ')) {
                    unset($_SERVER[$key]);
                }
            }
            $_GET = ' . var_export($get, true) . ';
            include ' . var_export($navbar, true) . ';';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=E_ALL'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start the PHP child process.');
        }
        fwrite($pipes[0], $code);
        fclose($pipes[0]);
        $html = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0 || trim($errors) !== '') {
            throw new \RuntimeException("navbar.php child process failed ({$exitCode}): {$errors}");
        }
        return $html;
    }

    /**
     * Parses the rendered fragment and returns the elements and the link attributes a browser would see.
     */
    private static function parseLink($html)
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<!DOCTYPE html><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $elements = [];
        foreach ($document->getElementsByTagName('body')->item(0)->getElementsByTagName('*') as $element) {
            $elements[] = $element->nodeName;
        }
        $links = $document->getElementsByTagName('a');
        $attributes = [];
        if ($links->length === 1) {
            foreach ($links->item(0)->attributes as $attribute) {
                $attributes[$attribute->name] = $attribute->value;
            }
        }
        return [$elements, $attributes];
    }

    public function testDecodedPathInfoStaysInsideTheHrefAndIsDropped()
    {
        foreach (['/view/about.php', '/view/index.php', '/plugin/Live/view/x.php'] as $script) {
            foreach (self::PATH_INFO_SAMPLES as $pathInfo) {
                $html = self::renderNavbar(['SCRIPT_NAME' => $script, 'PHP_SELF' => $script . $pathInfo, 'PATH_INFO' => $pathInfo], ['noNavbar' => '1']);
                [$elements, $attributes] = self::parseLink($html);
                $this->assertSame(['a', 'i', 'nav'], $elements, $pathInfo);
                $this->assertSame(['href', 'class', 'style'], array_keys($attributes), $pathInfo);
                $this->assertSame(basename($script) . '?noNavbar=0', $attributes['href'], $pathInfo);
            }
        }
    }

    public function testWithoutScriptNameThePhpSelfFallbackIsStillEncoded()
    {
        foreach (self::PATH_INFO_SAMPLES as $pathInfo) {
            $phpSelf = '/view/about.php' . $pathInfo;
            $html = self::renderNavbar(['PHP_SELF' => $phpSelf], ['noNavbar' => '1']);
            [$elements, $attributes] = self::parseLink($html);
            $this->assertSame(['a', 'i', 'nav'], $elements, $pathInfo);
            $this->assertSame(['href', 'class', 'style'], array_keys($attributes), $pathInfo);
            $this->assertSame(basename($phpSelf) . '?noNavbar=0', $attributes['href'], $pathInfo);
        }
    }

    public function testNormalPagesKeepTheirQueryStringAndNoNavbarZero()
    {
        $html = self::renderNavbar(['SCRIPT_NAME' => '/view/modeYoutube.php', 'PHP_SELF' => '/view/modeYoutube.php'], ['v' => '12', 'noNavbar' => '1']);
        $this->assertStringContainsString('<a href="modeYoutube.php?v=12&amp;noNavbar=0" class="btn btn-default"', $html);
        [, $attributes] = self::parseLink($html);
        $this->assertSame('modeYoutube.php?v=12&noNavbar=0', $attributes['href']);

        $html = self::renderNavbar(['SCRIPT_NAME' => '/view/channel.php', 'PHP_SELF' => '/view/channel.php'], ['channelName' => "O'Reilly \"media\"", 'current' => '2', 'noNavbar' => '1']);
        [$elements, $attributes] = self::parseLink($html);
        $this->assertSame(['a', 'i', 'nav'], $elements);
        $this->assertSame('channel.php?channelName=O%27Reilly+%22media%22&current=2&noNavbar=0', $attributes['href']);
        parse_str(parse_url($attributes['href'], PHP_URL_QUERY), $query);
        $this->assertSame(['channelName' => "O'Reilly \"media\"", 'current' => '2', 'noNavbar' => '0'], $query);
    }
}
