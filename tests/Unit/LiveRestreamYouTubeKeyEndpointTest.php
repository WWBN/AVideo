<?php

namespace Tests\Unit\YouTubeKeyEndpoint;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/plugin/Live/standAloneFiles/restreamProfiles.php';
require_once dirname(__DIR__, 2) . '/plugin/Live/Objects/LiveRestreamDestinationInfo.php';
if (!class_exists(__NAMESPACE__ . '\\LiveRestreamDestinationInfo', false)) {
    class_alias(\LiveRestreamDestinationInfo::class, __NAMESPACE__ . '\\LiveRestreamDestinationInfo');
}

class Fixture
{
    public static $answer;
    public static $posts;
    public static $saves;
    public static $provider;
    public static $logs;
    public static $statuses;
    public static $historyUsersId;
    public static $historyKey;
    public static $streamTitle;
}
class LiveTransmitionHistory
{
    public function __construct($id) {}
    public function getUsers_id() { return Fixture::$historyUsersId; }
    public function getKey() { return Fixture::$historyKey; }
}
class AVideoLog
{
    public static $WARNING = 'warning';
}
class LiveTransmition
{
    public static function keyExists($key)
    {
        return ['users_id' => 5, 'title' => Fixture::$streamTitle ?: 'Fixture', 'stream_title_is_custom' => !empty(Fixture::$streamTitle)];
    }
    public static function getFromDbByUser($user) { return ['title' => 'Fixture', 'description' => '', 'users_id' => $user, 'live_servers_id' => 1]; }
}
class Live
{
    public static function getBroadcastTitleHTML($key, $row) { return $row['title']; }
    public static function getPosterThumbsImage($user, $server) { return 'https://example.test/poster.jpg'; }
}
class ObjectYPT
{
}
function __($text) { return $text; }
function object_to_array($value) { return json_decode(json_encode($value), true); }

// Keep endpoint dependencies isolated, but exercise the real reconnect classifier.
(function () {
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/Objects/Live_restreams.php');
    $source = substr($source, strpos($source, 'class Live_restreams'));
    $source = str_replace('class Live_restreams extends ObjectYPT', 'class SourceLive_restreams extends ObjectYPT', $source);
    eval('namespace ' . __NAMESPACE__ . '; use \\stdClass;' . $source);
})();

class Live_restreams extends SourceLive_restreams
{
    public function getUsers_id() { return 5; }
    public function getId() { return 7; }
    public function getName() { return 'youtube : channel@example.com'; }
    public static function getYouTubeBroadcastIdToReuse($id, $history) { return $history === 123 ? 'oldVideo123' : ''; }
    public static function saveYouTubeBroadcastFromRestreamerResponse($id, $history, $answer) { Fixture::$saves[] = [$id, $history, $answer]; }
    public static function saveDestinationStatus($id, $changes) { Fixture::$statuses[] = [$id, $changes]; return true; }
}
function postVariables($url, $data, $httpOnly) { Fixture::$posts[] = [$url, $data]; return Fixture::$answer; }
function _error_log($message) { Fixture::$logs[] = $message; }

class LiveRestreamYouTubeKeyEndpointTest extends TestCase
{
    private $savedGlobal;
    private $savedRequest;

    protected function setUp(): void
    {
        $this->savedGlobal = $GLOBALS['global'];
        $this->savedRequest = $_REQUEST;
        $GLOBALS['global'] = [];
        Fixture::$posts = Fixture::$saves = Fixture::$statuses = [];
        Fixture::$provider = 'youtube';
        Fixture::$logs = [];
        Fixture::$historyUsersId = 5;
        Fixture::$historyKey = 'abc-2';
        Fixture::$streamTitle = '';
        Fixture::$answer = json_encode(['error' => false, 'broadcast_id' => 'oldVideo123', 'stream_key' => 'FAKE_KEY', 'reused_broadcast' => true, 'broadcast_status_check_supported' => true]);
        if (!\function_exists(__NAMESPACE__ . '\\invokeOAuthEndpoint')) {
            $endpointSource = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/view/Live_restreams/getLiveKey.json.php'));
            $endpointStart = strpos($endpointSource, '$lt = LiveTransmition::getFromDbByUser');
            $endpointEnd = strrpos($endpointSource, 'echo $response;') + strlen('echo $response;');
            $this->assertNotFalse($endpointStart);
            $endpointBody = substr($endpointSource, $endpointStart, $endpointEnd - $endpointStart);
            $endpointBody = str_replace('exit;', 'return;', $endpointBody);
            eval('namespace ' . __NAMESPACE__ . '; function invokeOAuthEndpoint($Live_restreams) { global $global; $parametersJson = (object) ["restream.ypt.me" => (object) [Fixture::$provider => (object) []]];' . $endpointBody . '}');
        }
    }

    protected function tearDown(): void
    {
        $GLOBALS['global'] = $this->savedGlobal;
        $_REQUEST = $this->savedRequest;
    }

    private function runRequest($query)
    {
        $_REQUEST = $query;
        ob_start();
        try { invokeOAuthEndpoint(new Live_restreams()); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }

    public function testCurrentStreamerAddsItsOwnCapabilityAndKeepsReuseSessionScoped(): void
    {
        $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123, 'reuseBroadcast' => 1]));
        $this->assertTrue($answer->broadcast_validation_supported);
        $this->assertSame('oldVideo123', Fixture::$posts[0][1]['reuse_broadcast_id']);
        $this->assertCount(1, Fixture::$saves);
        Fixture::$posts = [];
        $this->runRequest(['liveTransmitionHistory_id' => 124, 'reuseBroadcast' => 1]);
        $this->assertArrayNotHasKey('reuse_broadcast_id', Fixture::$posts[0][1]);
    }

    public function testStreamWithItsOwnTitleSendsItAsPlainTextOnlyForTheOwnersHistory(): void
    {
        Fixture::$historyKey = 'abc';
        $this->runRequest(['liveTransmitionHistory_id' => 123]);
        $this->assertSame('Fixture', Fixture::$posts[0][1]['title']);

        Fixture::$posts = [];
        Fixture::$historyKey = 'abc-2';
        $this->runRequest(['liveTransmitionHistory_id' => 123]);
        $this->assertSame('Fixture', Fixture::$posts[0][1]['title']);

        Fixture::$posts = [];
        Fixture::$streamTitle = 'Dance &amp; Music';
        $this->runRequest(['liveTransmitionHistory_id' => 123]);
        $this->assertSame('Dance & Music', Fixture::$posts[0][1]['title']);

        // a history row of another user never changes the title
        Fixture::$posts = [];
        Fixture::$historyUsersId = 6;
        $this->runRequest(['liveTransmitionHistory_id' => 123]);
        $this->assertSame('Fixture', Fixture::$posts[0][1]['title']);

        // without a history id the stream is unknown: default title
        Fixture::$posts = [];
        Fixture::$historyUsersId = 5;
        $this->runRequest([]);
        $this->assertSame('Fixture', Fixture::$posts[0][1]['title']);
    }

    public function testManualStartAndOlderBrokerKeepTheirPreviousContract(): void
    {
        Fixture::$answer = json_encode(['error' => false, 'stream_key' => 'FAKE_KEY']);
        $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123]));
        $this->assertFalse(isset($answer->broadcast_validation_supported));
        $this->assertArrayNotHasKey('reuse_broadcast_id', Fixture::$posts[0][1]);
    }

    public function testStatusUsesOnlyTheReadOnlyBrokerUrlAndNeverSaves(): void
    {
        Fixture::$answer = json_encode(['error' => false, 'broadcast_id' => 'oldVideo123', 'broadcast_status' => 'complete']);
        $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123, 'checkYouTubeBroadcast' => 'oldVideo123']));
        $this->assertSame('complete', $answer->broadcast_status);
        $this->assertSame('https://restream.ypt.me/youtube_broadcast_status.php', Fixture::$posts[0][0]);
        $this->assertSame('oldVideo123', Fixture::$posts[0][1]['check_broadcast_id']);
        $this->assertArrayNotHasKey('reuse_broadcast_id', Fixture::$posts[0][1]);
        $this->assertSame([], Fixture::$saves);
    }

    public function testInvalidOrStaleStatusChecksNeverReachTheBroker(): void
    {
        foreach (['otherVideo123', ['oldVideo123']] as $id) {
            $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123, 'checkYouTubeBroadcast' => $id]));
            $this->assertTrue($answer->error);
        }
        $this->assertSame([], Fixture::$posts);
    }

    public function testConnectionThatMustBeRenewedGetsAnActionableMessage(): void
    {
        Fixture::$answer = json_encode(['error' => true, 'msg' => ['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']]]);
        $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123]));
        $this->assertTrue($answer->error);
        $this->assertStringContainsString('reconnect your YouTube account', $answer->msg);
        $this->assertStringNotContainsString('UNAUTHENTICATED', $answer->msg);
        $this->assertTrue($answer->needsReconnect);
        $this->assertSame('expired', $answer->reconnectReason);
        $this->assertSame('youtube', $answer->reconnectProvider);
        $this->assertSame('YouTube', $answer->reconnectProviderLabel);
        $this->assertStringContainsString(Fixture::$answer, implode("\n", Fixture::$logs));
    }

    public function testTwitchRawErrorGetsFriendlyTextForCurrentAndOlderRestreamers(): void
    {
        Fixture::$provider = 'twitch';
        Fixture::$answer = json_encode(['error' => true, 'msg' => false, 'rawData' => '{"error":"Unauthorized","status":401,"message":"Invalid OAuth token"}']);
        $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123]));
        $this->assertTrue($answer->error);
        $this->assertTrue($answer->needsReconnect);
        $this->assertSame('twitch', $answer->reconnectProvider);
        $this->assertStringContainsString('reconnect your Twitch account', $answer->msg);
        // Older _getLiveKey() implementations prefer rawData over msg when nonempty.
        $this->assertEmpty($answer->rawData);
        $this->assertStringNotContainsString('Invalid OAuth token', $answer->msg);
        $this->assertStringContainsString(Fixture::$answer, implode("\n", Fixture::$logs));
    }

    public function testQuotaErrorIsPreservedDespiteMissingRefreshToken(): void
    {
        Fixture::$answer = json_encode(['error' => true, 'msg' => ['error' => ['code' => 403, 'errors' => [['reason' => 'quotaExceeded']]]], 'access_token' => ['msg' => 'Refresh failed: No refresh token available.']]);
        $answer = $this->runRequest(['liveTransmitionHistory_id' => 123]);
        $this->assertSame(Fixture::$answer, $answer);
        $this->assertFalse(isset(json_decode($answer)->needsReconnect));
    }

    public function testNonJsonAndFailedAnswersArePreservedWithoutWarnings(): void
    {
        foreach (['<html>Unavailable</html>', '', 'null', '{"error":true}'] as $answer) {
            Fixture::$answer = $answer;
            $this->assertSame($answer, $this->runRequest(['liveTransmitionHistory_id' => 123]));
        }
        $this->assertSame('no_answer', Fixture::$statuses[0][1]['last']['reason'], 'a broker that does not answer is remembered');
    }

    public function testChannelThatCannotGoLiveGetsAnActionableMessageAndIsRemembered(): void
    {
        // Light and Truth TV, 2026-11-21: the raw 403 only reached the log.
        Fixture::$answer = json_encode(['error' => true, 'msg' => ['error' => ['code' => 403, 'message' => 'The user is not enabled for live streaming.',
            'errors' => [['reason' => 'liveStreamingNotEnabled']]]], 'rawData' => '{"error":{"code":403}}']);
        $answer = json_decode($this->runRequest(['liveTransmitionHistory_id' => 123]));
        $this->assertTrue($answer->error);
        $this->assertSame('live_disabled', $answer->restreamProblem);
        $this->assertStringContainsString('YouTube Studio', $answer->msg);
        $this->assertStringContainsString('"youtube : channel@example.com"', $answer->msg, 'plain text, no HTML entities');
        $this->assertEmpty($answer->rawData, 'older restreamers prefer rawData');
        $this->assertFalse(isset($answer->needsReconnect));
        $this->assertSame([[7, ['last' => Fixture::$statuses[0][1]['last']]]], Fixture::$statuses);
        $this->assertSame('live_disabled', Fixture::$statuses[0][1]['last']['reason']);
    }

    public function testOnlyRealLivesUpdateTheLastResult(): void
    {
        Fixture::$answer = json_encode(['error' => false, 'live_url' => 'https://www.youtube.com/watch?v=SgKX4uKjEAk', 'stream_key' => 'FAKE_KEY']);
        $this->runRequest([]);
        $this->assertSame([], Fixture::$statuses, 'opening the key link from the panel is not a live');
        $this->runRequest(['liveTransmitionHistory_id' => 123]);
        $this->assertSame('ok', Fixture::$statuses[0][1]['last']['state']);
        $this->assertSame('https://www.youtube.com/watch?v=SgKX4uKjEAk', Fixture::$statuses[0][1]['last']['live_url']);
        $this->assertStringNotContainsString('FAKE_KEY', json_encode(Fixture::$statuses));
    }
}
