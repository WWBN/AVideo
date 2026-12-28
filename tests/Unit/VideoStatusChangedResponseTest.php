<?php

namespace Tests\Unit\VideoStatusChangedFixtures;

class State
{
    public static $isModerator = false;
    public static $canManage = true;
    public static $saveResult = true;
    // videos_id => status, the "database"
    public static $rows = [];
}

class EndpointExit extends \RuntimeException
{
}

class User
{
    public static function canUpload() { return true; }
    public static function isAdmin() { return false; }
    public static function getId() { return 2; }
    public static function getAge() { return 30; }
}

class Permissions
{
    public static function canModerateVideos() { return State::$isModerator; }
    public static function canAdminVideos() { return false; }
}

class AVideoPlugin
{
    public static function getDataObject($name) { return (object) ['enableVideoModeration' => true]; }
    public static function onNewVideo($videos_id) {}
    public static function saveVideosAddNew($post, $videos_id) {}
    public static function onVideoSetStatus($videos_id, $oldStatus, $newStatus) {}
}

class AVideoLog
{
    public static $WARNING = 1;
}

class sqlDAL
{
    public static function writeSql($sql, $formats = '', $values = [])
    {
        State::$rows[$values[1]] = $values[0];
        return true;
    }
}

class API
{
    public static function isAPISecretValid() { return false; }
}

function __($text) { return $text; }
function _error_log($message, $type = 0) {}
function header($value) {}
function error_reporting($level = null) { return 0; }
function clearCache($firstPageOnly = false) {}
function clearFirstPageCache() { return true; }
function getElapsedTime() { return 0; }
function TimeLogEnd($file, $line) {}
function forbidIfIsUntrustedRequest($logMsg = '') {}
function cleanUpRowFromDatabase($row) { return $row; }
function endpointExit($output = '') { throw new EndpointExit($output); }

function readSource($file)
{
    return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
}

function extractBlock($source, $signature, $open = '{', $close = '}')
{
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException($signature . ' not found');
    }
    $depth = 0;
    for ($index = strpos($source, $open, $start); $index < strlen($source); $index++) {
        if ($source[$index] === $open) {
            $depth++;
        } elseif ($source[$index] === $close && --$depth === 0) {
            return substr($source, $start, $index - $start + 1);
        }
    }
    throw new \RuntimeException($signature . ' has no closing ' . $close);
}

// The real Video::setStatus(), API::set_api_video_save() and ApiObject run against in-memory rows.
(static function () {
    $video = readSource('objects/video.php');
    preg_match_all('/^\s*const STATUS_\w+ = \'\w\';/m', $video, $constants);
    eval('namespace ' . __NAMESPACE__ . ';
class Video {
    ' . implode("\n", $constants[0]) . '
    public static $videoTypeEmbed = "embed";
    public static $videoTypeLinkVideo = "linkVideo";
    public function getType() { return ""; }
    private $id;
    private $status;
    public function __construct($title = "", $filename = "", $id = 0, $refreshCache = false) {
        // Like Video::load(): without a row the id stays empty.
        $this->id = isset(State::$rows[$id]) ? $id : null;
        $this->status = State::$rows[$id] ?? null;
    }
    public function getId() { return $this->id; }
    public function userCanManageVideo() { return State::$canManage; }
    public static function canEdit($videos_id) { return State::$canManage; }
    public function getCreated() { return "2026-01-01 00:00:00"; }
    public function save($updateVideoGroups = false, $allowOfflineUser = false) {
        return State::$saveResult ? ($this->id ?: 99) : false;
    }
    public static function getVideoLight($videos_id, $refreshCache = false) {
        return ["id" => $videos_id, "status" => State::$rows[$videos_id] ?? ""];
    }
    public static function clearCache($videos_id, $a = false, $b = false, $c = false) { return true; }
    ' . extractBlock($video, 'const NOT_REVIEWED_STATUSES = [', '[', ']') . ';
    ' . extractBlock($video, 'public static $statusDesc = [', '[', ']') . ';
    ' . extractBlock($video, 'public function setStatus(') . '
}');

    $api = readSource('plugin/API/API.php');
    // With its PHP attribute, so a deprecated dynamic property is noticed.
    $class = strpos($api, "\nclass ApiObject\n");
    $attributesStart = strrpos(substr($api, 0, $class), ')]') + 2;
    eval('namespace ' . __NAMESPACE__ . ';'
        . substr($api, $attributesStart, $class - $attributesStart) . "\n"
        . extractBlock($api, "class ApiObject\n"));
    eval('namespace ' . __NAMESPACE__ . '; class VideoSaveApi extends API { '
        . extractBlock($api, 'public function set_api_video_save(') . ' }');
})();

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Unit\VideoStatusChangedFixtures\EndpointExit;
use Tests\Unit\VideoStatusChangedFixtures\State;
use Tests\Unit\VideoStatusChangedFixtures\Video;
use Tests\Unit\VideoStatusChangedFixtures\VideoSaveApi;
use function Tests\Unit\VideoStatusChangedFixtures\readSource;

/**
 * Video::setStatus() returns false when it refuses a change (e.g. moderation), but these callers answer success.
 * The optional statusChanged field tells the client what happened; the older fields must not change.
 */
class VideoStatusChangedResponseTest extends TestCase
{
    private const PENDING = 10;
    private const PUBLISHED = 11;
    private const DELETED = 12;

    private $originalGlobal;
    private $originalPost;
    private $originalRequest;

    protected function setUp(): void
    {
        global $global;
        $this->originalGlobal = $global;
        $this->originalPost = $_POST;
        $this->originalRequest = $_REQUEST;
        // Keeps the endpoint from loading videos/configuration.php; objects/user.php and video.php are stubs here.
        $global['systemRootPath'] = '/srv/avideo/';
        $global['mysqli'] = (object) ['errno' => 0, 'error' => ''];
        $global['lastBeforeSaveVideoMessage'] = 'not saved';
        $_POST = [];
        $_REQUEST = [];
        State::$isModerator = false;
        State::$canManage = true;
        State::$saveResult = true;
        State::$rows = [self::PENDING => Video::STATUS_UNPUBLISHED, self::PUBLISHED => Video::STATUS_ACTIVE];
        // Dynamic properties and similar deprecations would end up in the JSON of a site that displays errors.
        set_error_handler(static function ($type, $message) {
            throw new \ErrorException($message, 0, $type);
        }, E_DEPRECATED);
    }

    protected function tearDown(): void
    {
        global $global;
        restore_error_handler();
        $global = $this->originalGlobal;
        $_POST = $this->originalPost;
        $_REQUEST = $this->originalRequest;
    }

    private function videoStatus($ids, $status)
    {
        $_POST = ['id' => $ids, 'status' => $status];
        $code = preg_replace('/^\s*require_once[^\n]*\n/m', '', readSource('objects/videoStatus.json.php'));
        $code = str_replace('die(', 'endpointExit(', substr($code, 5));
        try {
            (static function ($videoStatusCode) {
                eval('namespace Tests\Unit\VideoStatusChangedFixtures; use stdClass; ' . $videoStatusCode);
            })($code);
        } catch (EndpointExit $exit) {
            return json_decode($exit->getMessage(), true);
        }
        $this->fail('videoStatus.json.php did not send a response');
    }

    // Run the entire save-to-JSON path, including the switch from Video to the response object.
    private function videoAddNew(array $post)
    {
        $_POST = $post;
        $source = readSource('objects/videoAddNew.json.php');
        $start = strpos($source, '$resp = $videoLinkChanged ?');
        $this->assertNotFalse($start);
        $code = substr($source, $start);
        return (static function ($videoAddNewCode) {
            global $global;
            $msg = $info = $infoObj = '';
            $rowsPath = [];
            $isNewVideo = empty($_POST['id']);
            $videoLinkChanged = false;
            $statusThatTheUserCanUpdate = [[Video::STATUS_DRAFT, ''], [Video::STATUS_ACTIVE, ''], [Video::STATUS_INACTIVE, '']];
            $obj = new Video('', '', $_POST['id'] ?? 0, true);
            ob_start();
            try {
                eval('namespace Tests\Unit\VideoStatusChangedFixtures; use stdClass; ' . $videoAddNewCode);
                return json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR);
            } finally {
                ob_end_clean();
            }
        })($code);
    }

    private function apiVideoSave(array $parameters)
    {
        return json_decode(json_encode((new VideoSaveApi())->set_api_video_save($parameters)), true);
    }

    public function testVideoStatusReportsEachVideo()
    {
        $response = $this->videoStatus([self::PENDING, self::PUBLISHED], Video::STATUS_INACTIVE);
        $row = ['error' => false, 'status' => Video::STATUS_INACTIVE, 'msg' => ''];
        $this->assertEquals([
            'error' => false,
            'status' => [
                $row + ['videos_id' => self::PENDING, 'statusChanged' => false],
                $row + ['videos_id' => self::PUBLISHED, 'statusChanged' => true],
            ],
            'msg' => '',
        ], $response);
        $this->assertFalse($response['status'][0]['statusChanged']);
        $this->assertTrue($response['status'][1]['statusChanged']);
        $this->assertSame([self::PENDING => Video::STATUS_UNPUBLISHED, self::PUBLISHED => Video::STATUS_INACTIVE], State::$rows);
    }

    public function testVideoStatusAcceptsTheModeratorAndKeepsThePermissionError()
    {
        State::$isModerator = true;
        $response = $this->videoStatus(self::PENDING, Video::STATUS_ACTIVE);
        $this->assertFalse($response['error']);
        $this->assertTrue($response['status'][0]['statusChanged']);

        State::$isModerator = false;
        State::$canManage = false;
        $response = $this->videoStatus(self::PUBLISHED, Video::STATUS_INACTIVE);
        $this->assertTrue($response['error']);
        $this->assertTrue($response['status'][0]['error']);
        $this->assertSame('You can not Manage This Video', $response['status'][0]['msg']);
        $this->assertFalse($response['status'][0]['statusChanged']);
    }

    public function testAVideoThatDoesNotExistIsNotReportedAsChanged()
    {
        // A moderator passes the permission checks also for a video that was deleted meanwhile.
        State::$isModerator = true;
        $rows = State::$rows;
        $response = $this->videoStatus(self::DELETED, Video::STATUS_INACTIVE);
        $this->assertFalse($response['error']);
        $this->assertFalse($response['status'][0]['error']);
        $this->assertFalse($response['status'][0]['statusChanged']);

        $response = $this->videoAddNew(['id' => self::DELETED, 'videoStatus' => Video::STATUS_INACTIVE]);
        $this->assertFalse($response['statusChanged']);
        $this->assertSame($rows, State::$rows);
    }

    public function testVideoAddNewOnlyAddsTheField()
    {
        $without = $this->videoAddNew(['id' => self::PENDING]);
        $this->assertArrayNotHasKey('statusChanged', $without);
        $this->assertTrue($without['status']);

        $refused = $this->videoAddNew(['id' => self::PENDING, 'videoStatus' => Video::STATUS_ACTIVE]);
        $this->assertFalse($refused['statusChanged']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::PENDING]);
        unset($refused['statusChanged']);
        $this->assertSame($without, $refused);

        $accepted = $this->videoAddNew(['id' => self::PUBLISHED, 'videoStatus' => Video::STATUS_INACTIVE]);
        $this->assertTrue($accepted['statusChanged']);
        $this->assertTrue($accepted['status']);
        $this->assertSame('', $accepted['msg']);
        $this->assertSame(Video::STATUS_INACTIVE, State::$rows[self::PUBLISHED]);
    }

    public function testVideoAddNewReportsFalseWhenTheStatusWasNotApplied()
    {
        // Not a status that the user can choose.
        $response = $this->videoAddNew(['id' => self::PUBLISHED, 'videoStatus' => Video::STATUS_ENCODING]);
        $this->assertFalse($response['statusChanged']);

        // Video::setStatus() writes nothing for a video without an id.
        $response = $this->videoAddNew(['videoStatus' => Video::STATUS_ACTIVE]);
        $this->assertTrue($response['isNewVideo']);
        $this->assertFalse($response['statusChanged']);

        State::$saveResult = false;
        $response = $this->videoAddNew(['id' => self::PUBLISHED, 'videoStatus' => Video::STATUS_INACTIVE]);
        $this->assertFalse($response['status']);
        $this->assertSame('not saved', $response['msg']);
        $this->assertFalse($response['statusChanged']);
    }

    public function testApiVideoSaveOnlyAddsTheField()
    {
        $without = $this->apiVideoSave(['videos_id' => self::PENDING]);
        $this->assertArrayNotHasKey('statusChanged', $without);
        $this->assertFalse($without['error']);
        $this->assertSame(self::PENDING, $without['response']);

        $refused = $this->apiVideoSave(['videos_id' => self::PENDING, 'status' => Video::STATUS_ACTIVE]);
        $this->assertFalse($refused['statusChanged']);
        $this->assertSame(Video::STATUS_UNPUBLISHED, State::$rows[self::PENDING]);
        unset($refused['statusChanged']);
        $this->assertSame($without, $refused);

        $accepted = $this->apiVideoSave(['videos_id' => self::PUBLISHED, 'status' => Video::STATUS_INACTIVE]);
        $this->assertTrue($accepted['statusChanged']);
        $this->assertFalse($accepted['error']);
        $this->assertSame(self::PUBLISHED, $accepted['response']);
        $this->assertSame(Video::STATUS_INACTIVE, State::$rows[self::PUBLISHED]);
    }
}
