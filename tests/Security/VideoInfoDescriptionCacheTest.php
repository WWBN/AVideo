<?php

namespace Tests\Security\VideoInfoDescriptionCache;

use PHPUnit\Framework\TestCase;

function TimeLogStart(...$args) { return 'fixture'; }
function TimeLogEnd(...$args) {}
function getLanguage() { return 'en_US'; }
function object_to_array($object) { return (array) $object; }
function _json_decode($json) { return json_decode($json); }
function cleanUpRowFromDatabase($row) { return $row; }
function textToLink($text) { return $text; }
class VideoCacheHandler
{
    public function __construct($filename) {}
    public function getCache(...$args) { return (object) ['id' => 42, 'description' => 'Old description', 'descriptionHTML' => '<p>Old description</p>', 'externalOptions' => (object) []]; }
}
class User { public static function decodeExternalOption($value) { return json_decode($value); } }

// Execute the complete production method, exercising its cached return path.
$source = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
$methods = '';
foreach (['getInfo', 'htmlDescription'] as $method) {
    if (!preg_match('/^        (?:public )?static function ' . $method . '\([^\n]*\)\s*\{.*?^        \}/ms', $source, $match)) {
        throw new \RuntimeException('Missing production method: ' . $method);
    }
    $methods .= $match[0];
}
eval('namespace ' . __NAMESPACE__ . '; class Video { '
    . 'public static function forceAudio() { return false; } public static function forceArticle() { return false; }'
    . 'public static function getBlankExternalOptions() { return new \\stdClass(); }'
    . $methods . '}');
unset($source, $methods, $method, $match);

class VideoInfoDescriptionCacheTest extends TestCase
{
    /** @dataProvider descriptions */
    public function testFreshDescriptionReplacesDerivedCachedHtml($description, $expected): void
    {
        $row = Video::getInfo(['id' => 42, 'filename' => 'fixture', 'description' => $description]);
        $this->assertSame($description, $row['description']);
        $this->assertSame($expected, $row['descriptionHTML']);
    }
    public static function descriptions(): array
    {
        return [
            ['<p>New edited description</p>', '<p>New edited description</p>'],
            ['', ''],
            ["Line one\nLine two", "Line one<br />\nLine two"],
            ['AT&T', 'AT&amp;T'],
        ];
    }
    public function testFreshPluginOptionsReplaceCachedOptions(): void
    {
        $options = ['shortSummary' => 'New summary', 'metaDescription' => 'New search snippet', 'videoStartSeconds' => 1];
        $row = Video::getInfo(['id' => 42, 'filename' => 'fixture', 'externalOptions' => json_encode($options)]);
        $this->assertSame($options, json_decode($row['externalOptions'], true));
    }
}
