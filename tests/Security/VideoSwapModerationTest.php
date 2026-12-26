<?php

namespace Tests\Security\VideoSwapModerationFixtures;

class State
{
    public static $isAdmin = false;
    public static $isModerator = false;
    // id => [filename, sites_id, duration, status]
    public static $videos = [];
    // Setters, saves and transaction calls, in order.
    public static $operations = [];
}

class EndpointExit extends \RuntimeException
{
}

class User
{
    public static function canUpload()
    {
        return true;
    }

    public static function isAdmin()
    {
        return State::$isAdmin;
    }

    public static function getId()
    {
        return 2;
    }
}

class Permissions
{
    public static function canModerateVideos()
    {
        return State::$isModerator;
    }
}

class AVideoLog
{
    public static $WARNING = 1;
    public static $ERROR = 2;
}

class Video
{
    const STATUS_ACTIVE = 'a';
    const STATUS_ACTIVE_AND_ENCODING = 'k';
    const STATUS_ENCODING = 'e';
    const STATUS_ENCODING_ERROR = 'x';
    const STATUS_DOWNLOADING = 'd';
    const STATUS_TRANFERING = 't';
    const STATUS_UNLISTED = 'u';
    const STATUS_UNPUBLISHED = 'p';

    private $id;
    private $row;

    public function __construct($title, $filename, $id)
    {
        $this->id = intval($id);
        $this->row = State::$videos[$this->id];
    }

    public function userCanManageVideo()
    {
        return true;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getFilename()
    {
        return $this->row[0];
    }

    public function getSites_id()
    {
        return $this->row[1];
    }

    public function getDuration()
    {
        return $this->row[2];
    }

    public function getStatus()
    {
        return $this->row[3];
    }

    public function setFilename($filename, $force = false)
    {
        State::$operations[] = 'setFilename';
        if ($force || empty($this->row[0])) {
            $this->row[0] = $filename;
        }
        return $this->row[0];
    }

    public function setSites_id($sites_id)
    {
        State::$operations[] = 'setSites_id';
        $this->row[1] = $sites_id;
    }

    public function setDuration($duration)
    {
        State::$operations[] = 'setDuration';
        $this->row[2] = $duration;
    }

    public function setStatus($status)
    {
        State::$operations[] = 'setStatus';
        $this->row[3] = $status;
        State::$videos[$this->id][3] = $status;
        return $status;
    }

    public function setVideoHigestResolution($resolution)
    {
        State::$operations[] = 'setVideoHigestResolution';
        return $this->save(false, true);
    }

    public function save($updateVideoGroups = false, $allowOfflineUser = false)
    {
        State::$operations[] = 'save';
        State::$videos[$this->id] = $this->row;
        return $this->id;
    }
}

function header($value)
{
}

function __($text)
{
    return $text;
}

function _error_log($message, $level = 0)
{
}

function forbidIfIsUntrustedRequest($logMsg = '')
{
}

function forbiddenPage($message = '', $logMessage = false)
{
    throw new EndpointExit(json_encode(['error' => true, 'msg' => $message, 'forbiddenPage' => true]));
}

function mysqlBeginTransaction()
{
    State::$operations[] = 'begin';
}

function mysqlCommit()
{
    State::$operations[] = 'commit';
    return true;
}

function mysqlRollback()
{
    State::$operations[] = 'rollback';
}

function endpointExit($output = '')
{
    throw new EndpointExit($output);
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoSwapModerationFixtures\EndpointExit;
use Tests\Security\VideoSwapModerationFixtures\State;

/**
 * GHSA-66w6-56v5-8fqq: with enableVideoModeration on, objects/videoSwap.json.php exchanged the files of a video waiting
 * for approval and a published one while keeping their statuses, so the published video served a file nobody reviewed.
 */
class VideoSwapModerationTest extends TestCase
{
    const REFUSED = 'Only moderators can swap a video that is waiting for approval';

    private $originalGlobal;
    private $originalPost;
    private $hadAdvancedCustom;
    private $originalAdvancedCustom;

    protected function setUp(): void
    {
        global $global;
        $this->originalGlobal = $global;
        $this->originalPost = $_POST;
        $this->hadAdvancedCustom = array_key_exists('advancedCustom', $GLOBALS);
        $this->originalAdvancedCustom = $GLOBALS['advancedCustom'] ?? null;
        // Keeps the endpoint from loading videos/configuration.php.
        $global['systemRootPath'] = '/srv/avideo/';
        State::$isAdmin = false;
        State::$isModerator = false;
    }

    protected function tearDown(): void
    {
        global $global;
        $global = $this->originalGlobal;
        $_POST = $this->originalPost;
        if ($this->hadAdvancedCustom) {
            $GLOBALS['advancedCustom'] = $this->originalAdvancedCustom;
        } else {
            unset($GLOBALS['advancedCustom']);
        }
        State::$operations = [];
        State::$videos = [];
    }

    public function notReviewedPairs()
    {
        return [
            'pending first' => ['p', 'a'],
            'pending second' => ['a', 'p'],
            'pending and unlisted' => ['p', 'u'],
            'both pending' => ['p', 'p'],
            'failed encode first' => ['x', 'a'],
            'failed encode second' => ['a', 'x'],
        ];
    }

    /**
     * @dataProvider notReviewedPairs
     */
    public function testOwnerCannotSwapNotReviewedVideoWhenModerationIsOn($status1, $status2)
    {
        $response = $this->swap($status1, $status2, true);
        $this->assertTrue($response->error);
        $this->assertSame(self::REFUSED, $response->msg);
        $this->assertFalse($response->confirmationRequired);
        $this->assertSame([], State::$operations, 'nothing can be changed before the refusal');
        $this->assertSame('file1', State::$videos[1][0]);
        $this->assertSame('file2', State::$videos[2][0]);
    }

    /**
     * @dataProvider notReviewedPairs
     */
    public function testModeratorAndAdminCanStillSwapNotReviewedVideo($status1, $status2)
    {
        State::$isModerator = true;
        $this->assertSwapped($this->swap($status1, $status2, true), $status1, $status2);

        State::$isModerator = false;
        State::$isAdmin = true;
        $this->assertSwapped($this->swap($status1, $status2, true), $status1, $status2);
    }

    /**
     * @dataProvider notReviewedPairs
     */
    public function testOwnerSwapIsUnchangedWhenModerationIsOff($status1, $status2)
    {
        $this->assertSwapped($this->swap($status1, $status2, false), $status1, $status2);
    }

    public function testOwnerCanSwapTwoApprovedVideosWhenModerationIsOn()
    {
        $this->assertSwapped($this->swap('a', 'a', true), 'a', 'a');
        $this->assertSwapped($this->swap('a', 'u', true), 'a', 'u');
    }

    public function testAdminForceSwapDuringProcessingIsUnchanged()
    {
        State::$isAdmin = true;
        $response = $this->swap('e', 'p', true);
        $this->assertTrue($response->confirmationRequired);
        $this->assertSame([], State::$operations);

        // The force path also swaps the statuses.
        $this->assertSwapped($this->swap('e', 'p', true, true), 'p', 'e');
    }

    private function assertSwapped($response, $expectedStatus1, $expectedStatus2)
    {
        $this->assertFalse($response->error, $response->msg);
        $this->assertSame(['file2', 20, '00:00:20', $expectedStatus1], State::$videos[1]);
        $this->assertSame(['file1', 10, '00:00:10', $expectedStatus2], State::$videos[2]);
        $this->assertCount(2, array_keys(State::$operations, 'setVideoHigestResolution', true));
        $this->assertContains('commit', State::$operations);
    }

    private function swap($status1, $status2, $moderation, $forceSwap = false)
    {
        State::$operations = [];
        State::$videos = [
            1 => ['file1', 10, '00:00:10', $status1],
            2 => ['file2', 20, '00:00:20', $status2],
        ];
        $_POST = ['videos_id_1' => 1, 'videos_id_2' => 2, 'forceSwap' => $forceSwap ? 1 : 0];
        // A function including the endpoint after bootstrap has the settings in global scope only.
        $GLOBALS['advancedCustom'] = (object) [
            'disableVideoSwap' => false,
            'makeSwapVideosOnlyForAdmin' => false,
            'enableVideoModeration' => $moderation,
        ];
        // An early exit must reach the assertions instead of terminating PHPUnit.
        $code = str_replace('die(', 'endpointExit(', file_get_contents(dirname(__DIR__, 2) . '/objects/videoSwap.json.php'));
        try {
            (static function ($videoSwapCode) {
                eval('namespace Tests\\Security\\VideoSwapModerationFixtures; use stdClass; use Exception; ' . substr($videoSwapCode, 5));
            })($code);
        } catch (EndpointExit $exit) {
            return json_decode($exit->getMessage());
        }
        $this->fail('videoSwap.json.php did not send a response');
    }
}
