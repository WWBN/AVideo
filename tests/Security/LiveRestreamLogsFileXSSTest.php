<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-g7xq-rcwq-267r: logFile is written by the restreamer log callback
 * (plugin/Live/view/Live_restreams_logs/add.json.php) and was concatenated as HTML in the admin
 * restream-logs DataTable, which also loads on the Live editor page. The shared editor escapes every
 * column unless its type is "html" or the screen has its own renderer (tests/avideo-editor.test.cjs
 * covers the escaping), so this screen must use neither.
 */
class LiveRestreamLogsFileXSSTest extends TestCase
{
    public function testLogFileIsRenderedAsText()
    {
        $view = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/view/Live_restreams_logs/index_body.php');
        $this->assertStringContainsString("'logFile' => __('Log'),", $view, 'a column without a type is text');
        $this->assertStringNotContainsString("'html'", $view);
        $this->assertStringNotContainsString('columns:', $view, 'a custom renderer of the screen would skip the escaping');
        $this->assertStringNotContainsString('row.logFile', $view);
        $component = file_get_contents(dirname(__DIR__, 2) . '/view/js/avideoEditor.js');
        $this->assertStringContainsString('text: function (value, row, column) { return esc(optionText(column, value)); }', $component);
        $this->assertStringContainsString("renderers[column.type] ? column.type : 'text'", $component);
    }
}
