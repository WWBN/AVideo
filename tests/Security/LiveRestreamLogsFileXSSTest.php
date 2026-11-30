<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-g7xq-rcwq-267r: logFile is written by the restreamer log callback
 * (plugin/Live/view/Live_restreams_logs/add.json.php) and was concatenated as HTML in the admin
 * restream-logs DataTable, which also loads on the Live editor page.
 */
class LiveRestreamLogsFileXSSTest extends TestCase
{
    private function getLogFileRender()
    {
        $view = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/view/Live_restreams_logs/index_body.php');
        $start = strpos($view, '"data": "logFile"');
        $this->assertNotFalse($start, 'logFile column not found');
        $end = strpos($view, '"data": "live_transmitions_history_id"', $start);
        $this->assertNotFalse($end, 'column after logFile not found');
        return substr($view, $start, $end - $start);
    }

    public function testLogFileIsRenderedAsText()
    {
        $render = $this->getLogFileRender();
        $this->assertStringContainsString("var logFileText = $('<span>').text(data === null || data === undefined ? '' : String(data)).html();", $render);
        $this->assertStringContainsString("+ '<i class=\"fas fa-terminal\"></i> ' + logFileText + '</a>'", $render);
        $this->assertDoesNotMatchRegularExpression('/\+\s*data\s*\+/', $render, 'the raw logFile value must not be concatenated into HTML');
    }
}
