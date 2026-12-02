<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

class ManagerVideosNextTitleEncodingTest extends TestCase
{
    public function testNextTitleIsAssignedThroughDomProperties()
    {
        $source = file_get_contents(__DIR__ . '/../../view/managerVideos_body.php');
        $start = strpos($source, "var nextIsSet = '';");
        $this->assertNotFalse($start);
        $end = strpos($source, "var suggestBtn = '';", $start);
        $this->assertNotFalse($end);
        $block = substr($source, $start, $end - $start);

        $node = trim((string) @shell_exec(stripos(PHP_OS, 'WIN') === 0 ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('node is not available');
        }
        $node = strtok($node, "\r\n");
        $titles = [
            'A normal next video',
            "Lesson's next step",
            "Next' onmouseover='globalThis.nextTitleRan=1' data-extra='title",
            'A longer title that should retain its full tooltip',
            'Quotes " and & < >',
        ];
        // A DOM spy checks that stored titles reach inert properties, rather than an HTML parser.
        $script = <<<'JS'
var document = { createElement: function(tag) {
    var element = { tag: tag, attributes: {}, setAttribute: function(name, value) { this.attributes[name] = value; } };
    Object.defineProperty(element, 'outerHTML', { get: function() {
        return JSON.stringify({tag: this.tag, className: this.className, attributes: this.attributes, title: this.title, text: this.textContent});
    } });
    return element;
} };
var results = [];
JS;
        $script .= "\nvar titles = " . json_encode($titles) . ";\n";
        $script .= "[null, []].concat(titles.map(function(title) { return {title: title}; })).forEach(function(next) {\n"
            . "var row = {next_video: next};\n" . $block . "\nresults.push(nextIsSet);\n});\n"
            . "process.stdout.write(JSON.stringify(results));\n";
        $file = tempnam(sys_get_temp_dir(), 'manager-next-title');
        file_put_contents($file, $script);
        try {
            $output = shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file));
        } finally {
            @unlink($file);
        }
        $results = json_decode((string) $output, true);
        $this->assertIsArray($results, 'node output: ' . $output);
        $this->assertSame('', array_shift($results));
        $this->assertSame('', array_shift($results));
        foreach ($titles as $index => $title) {
            $result = json_decode($results[$index], true);
            $this->assertIsArray($result, 'The next title must be serialized from a DOM element');
            $this->assertSame([
                'tag' => 'span',
                'className' => 'label label-success',
                'attributes' => ['data-toggle' => 'tooltip'],
                'title' => $title,
                'text' => 'Next video: ' . (strlen($title) > 20 ? substr($title, 0, 18) . '..' : $title),
            ], $result);
        }
    }
}
