<?php

use PHPUnit\Framework\TestCase;

/**
 * The "Now Playing" gallery block and the latestOrLive tab title showed the live title's HTML
 * (Live::getTitleFromKey() adds <small>(index)</small>, icons and comments) as literal text.
 */
class LatestOrLiveTitleTextTest extends TestCase
{
    private static function source($path)
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    private static function titleText($title)
    {
        $source = self::source('plugin/Live/latestOrLive.php');
        if (!preg_match('/^\$objectToReturnToParentIframe->titleText = [^\r\n]+;/m', $source, $match)) {
            throw new \RuntimeException('titleText assignment not found');
        }
        $objectToReturnToParentIframe = new stdClass();
        $objectToReturnToParentIframe->title = $title;
        eval($match[0]);
        return $objectToReturnToParentIframe->titleText;
    }

    public function testLiveTitleMarkupBecomesPlainText()
    {
        $html = ' <i class="fas fa-lock"></i><!-- user status=i users_id=1  --> &zwnj;My &amp; "Live" <small class="text-muted pull-right">(4)</small>';
        $this->assertSame('My & "Live" (4)', self::titleText($html));
        $this->assertSame('(2)', self::titleText('&zwnj; <small class="text-muted pull-right">(2)</small>'));
        $this->assertSame('Plain VOD title', self::titleText('Plain VOD title'));
        $this->assertSame('', self::titleText(''));
    }

    public function testOutputsUseThePlainTitleAndKeepTheHtmlTitleForOtherParents()
    {
        $latest = self::source('plugin/Live/latestOrLive.php');
        $this->assertStringContainsString("<title><?php echo htmlspecialchars(\$objectToReturnToParentIframe->titleText, ENT_QUOTES, 'UTF-8'); ?></title>", $latest);
        $this->assertStringNotContainsString('<title><?php echo $objectToReturnToParentIframe->title; ?>', $latest);
        $this->assertStringContainsString('$objectToReturnToParentIframe->title = Live::getTitleFromKey(', $latest);

        $gallery = self::source('plugin/Gallery/view/BigVideoLive.php');
        $this->assertStringContainsString("typeof event.data.titleText === 'string' ? event.data.titleText", $gallery);
        $this->assertStringNotContainsString(".galleryLiveTitle').text(event.data.title)", $gallery);
    }
}
