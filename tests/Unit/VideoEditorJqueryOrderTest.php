<?php

use PHPUnit\Framework\TestCase;

final class VideoEditorJqueryOrderTest extends TestCase
{
    public function testLayoutKeepsJqueryBeforeTheCompatibilityAdapter(): void
    {
        $root = dirname(__DIR__, 2);
        $layout = file_get_contents($root . '/plugin/Layout/Layout.php');
        $start = strpos($layout, '    static function shouldIgnoreJS(');
        $end = strpos($layout, "\n    }", $start) + strlen("\n    }");
        if (!class_exists('VideoEditorScriptRoutingFixture', false)) {
            eval('class VideoEditorScriptRoutingFixture {' . substr($layout, $start, $end - $start) . '}');
        }

        foreach (['view/include/head.php', 'view/videoEmbeded.php'] as $file) {
            $template = file_get_contents($root . '/' . $file);
            preg_match_all('~<script[^\r\n]*node_modules/jquery/dist/jquery\.min\.js[^\r\n]*</script>~', $template, $tags);
            $this->assertCount(1, $tags[0], $file);
            $this->assertTrue(VideoEditorScriptRoutingFixture::shouldIgnoreJS($tags[0][0]), $file . ' must not defer a second jQuery until after the adapter');
        }
        $head = file_get_contents($root . '/view/include/head.php');
        preg_match('~<script[^\r\n]*jquery-legacy-compat\.js[^\r\n]*</script>~', $head, $adapter);
        $this->assertNotEmpty($adapter);
        $this->assertTrue(VideoEditorScriptRoutingFixture::shouldIgnoreJS($adapter[0]));
        $this->assertLessThan(strpos($head, 'jquery-legacy-compat.js'), strpos($head, 'node_modules/jquery/dist/jquery.min.js'));
    }
}
