<?php

namespace Tests\Unit\LiveRecordingInfo;

use PHPUnit\Framework\TestCase;

class RecordingState
{
    public static $admin = true;
    public static $enabled = true;
    public static $videos = [];
    public static $histories = [];
    public static $reads = [];
    public static $status = 200;
}

class User
{
    public static function isAdmin() { return RecordingState::$admin; }
}

class AVideoPlugin
{
    public static function isEnabledByName($name) { return RecordingState::$enabled; }
}

class Video
{
    public static function getVideoLight($id)
    {
        RecordingState::$reads[] = $id;
        return RecordingState::$videos[$id] ?? [];
    }
}

class LiveTransmitionHistory
{
    private $row;
    public function __construct($id) { $this->row = RecordingState::$histories[$id] ?? []; }
    public function getId() { return $this->row['id'] ?? null; }
    public function getTitle() { return $this->row['title']; }
    public function getCreated() { return $this->row['created']; }
    public function getFinished() { return $this->row['finished']; }
    public function getMax_viewers_sametime() { return $this->row['max_viewers_sametime']; }
}

class Page
{
    public function __construct($title, $bodyClass = '') {}
    public function setIncludeNavbar($value) {}
    public function setIncludeFooter($value) {}
    public function setExtraStyles($value) {}
    public function print() {}
}

class RecordingForbidden extends \RuntimeException {}
function forbiddenPage($message, $log = false) { throw new RecordingForbidden($message); }
function __($text) { return $text; }
function http_response_code($code) { RecordingState::$status = $code; }
function getDatabaseTimezoneName() { return 'UTC'; }

class LiveRecordingInfoTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingState::$admin = RecordingState::$enabled = true;
        RecordingState::$status = 200;
        RecordingState::$reads = [];
        RecordingState::$videos = [
            7 => ['id' => 7, 'title' => 'Recorded <video>', 'duration' => '00:03:24', 'live_transmitions_history_id' => 42],
            8 => ['id' => 8, 'live_transmitions_history_id' => null],
            9 => ['id' => 9, 'live_transmitions_history_id' => 99],
        ];
        RecordingState::$histories = [42 => [
            'id' => 42, 'title' => 'Original <broadcast>', 'created' => '2026-12-10 10:00:00',
            'finished' => '2026-12-10 10:05:00', 'max_viewers_sametime' => 12,
            'key' => 'PRIVATE-STREAM-KEY', 'json' => 'PRIVATE-SETTINGS',
        ]];
    }

    private function render($request)
    {
        $previous = $_REQUEST;
        $_REQUEST = $request;
        $source = file_get_contents(APP_ROOT . '/plugin/Live/view/recordingInfo.php');
        // Execute the production view, replacing only installation bootstrap and data access.
        $source = preg_replace('/^require_once[^\r\n]+;\s*$/m', '', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
            return ob_get_contents();
        } finally {
            ob_end_clean();
            $_REQUEST = $previous;
        }
    }

    public function testDisplaysTheVideosOriginalSessionWithoutPrivateSettings(): void
    {
        // A request-supplied session must not override the video's saved provenance.
        $html = $this->render(['videos_id' => 7, 'live_transmitions_history_id' => 99]);
        $this->assertSame([7], RecordingState::$reads);
        $this->assertSame(200, RecordingState::$status);
        foreach (['Original &lt;broadcast&gt;', 'Recorded &lt;video&gt;', '2026-12-10 10:00:00', '2026-12-10 10:05:00', '00:03:24', '#42', '>12<', 'UTC'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('PRIVATE-', $html);
    }

    public function testNonAdministratorsAreDeniedBeforeReadingVideos(): void
    {
        RecordingState::$admin = false;
        try {
            $this->render(['videos_id' => 7]);
            $this->fail('Expected permission refusal');
        } catch (RecordingForbidden $exception) {
            $this->assertSame([], RecordingState::$reads);
        }
    }

    public function testDisabledPluginDoesNotExposeHistory(): void
    {
        RecordingState::$enabled = false;
        $this->expectException(RecordingForbidden::class);
        $this->render(['videos_id' => 7]);
    }

    public function testMissingVideosUnlinkedUploadsAndDeletedHistoryHaveAnEmptyState(): void
    {
        foreach ([[], ['videos_id' => -1], ['videos_id' => []], ['videos_id' => 999], ['videos_id' => 8], ['videos_id' => 9]] as $request) {
            $html = $this->render($request);
            $this->assertSame(404, RecordingState::$status);
            $this->assertStringContainsString('Original broadcast information is no longer available.', $html);
            $this->assertStringNotContainsString('recording-info-grid', $html);
        }
    }

    public function testUnknownEndDurationAndAudienceAreNotReportedAsZero(): void
    {
        RecordingState::$histories[42]['finished'] = null;
        RecordingState::$histories[42]['max_viewers_sametime'] = 0;
        RecordingState::$videos[7]['duration'] = '00:00:00';
        $html = $this->render(['videos_id' => 7]);
        $this->assertSame(3, substr_count($html, '<dd>Not recorded</dd>'));
    }
}
