<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-m8f6-j929-7gm2: saveVideo() in view/managerVideos_body.php built JavaScript code from the values of the
 * .externalOptions inputs, which editVideo() fills from videos.externalOptions (writable by the video owner through
 * objects/videoAddNew.json.php). The values must be copied as data, never evaluated.
 */
class ManagerVideosExternalOptionsEvalTest extends TestCase
{
    private static function getExternalOptionsLoop()
    {
        $source = file_get_contents(__DIR__ . '/../../view/managerVideos_body.php');
        $start = strpos($source, "$('.externalOptions').each(function(i, obj) {");
        self::assertNotFalse($start, 'saveVideo() externalOptions loop not found');
        $end = strpos($source, "\n        });", $start);
        self::assertNotFalse($end, 'end of the externalOptions loop not found');
        return substr($source, $start, $end - $start) . "\n        });";
    }

    public function testLoopDoesNotEvaluateInputValues()
    {
        $loop = self::getExternalOptionsLoop();
        $this->assertStringNotContainsString('eval(', $loop);
        $this->assertStringNotContainsString('new Function', $loop);
        $this->assertStringContainsString('externalOptionsObject[name] = $(this).val();', $loop);
    }

    public function testLoopKeepsValuesAsDataWhenRunInNode()
    {
        $node = trim((string) @shell_exec(stripos(PHP_OS, 'WIN') === 0 ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('node is not available');
        }
        $node = strtok($node, "\r\n");

        $values = [
            'videoStartSeconds' => '";globalThis.GHSA_M8F6=1;//',
            'videoSkipIntroSecond' => '00:01:30',
            'views_count' => 'a\\nb "quoted" \\" end',
            'pluginText' => "first line\nsecond line\r\nlast line",
        ];
        $elements = [];
        foreach ($values as $id => $value) {
            $elements[] = ['id' => $id, 'v' => $value];
        }

        $script = 'var elements = ' . json_encode($elements) . ";\n"
            . "function \$(x) {\n"
            . "  if (typeof x === 'string') { return { each: function (cb) { elements.forEach(function (e, i) { cb.call(e, i, e); }); } }; }\n"
            . "  return { attr: function () { return x.id; }, val: function () { return x.v; } };\n"
            . "}\n"
            . "var externalOptionsObject = {};\n"
            . self::getExternalOptionsLoop() . "\n"
            . "process.stdout.write(JSON.stringify({ obj: externalOptionsObject, ran: typeof globalThis.GHSA_M8F6 !== 'undefined' }));\n";

        $file = tempnam(sys_get_temp_dir(), 'ghsa-m8f6');
        file_put_contents($file, $script);
        try {
            $output = shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file));
        } finally {
            @unlink($file);
        }

        $result = json_decode((string) $output, true);
        $this->assertIsArray($result, 'node output: ' . $output);
        $this->assertFalse($result['ran'], 'an input value was executed as code');
        $this->assertSame($values, $result['obj']);
    }
}
