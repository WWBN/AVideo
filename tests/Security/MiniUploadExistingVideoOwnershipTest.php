<?php

namespace Tests\Security\MiniUploadExistingVideoFixtures;

class State
{
    public static $currentUser = 0;
    public static $videosAdmins = [];
    public static $moderators = [];
    // id => [users_id, users_id_company, title, filename]
    public static $videos = [];
    // Database writes and the save() call, in order.
    public static $operations = [];
}

class User
{
    public static function canUpload()
    {
        return State::$currentUser !== 0;
    }

    public static function isLogged()
    {
        return State::$currentUser !== 0;
    }

    public static function getId()
    {
        return State::$currentUser;
    }
}

class Permissions
{
    public static function canAdminVideos()
    {
        return in_array(State::$currentUser, State::$videosAdmins, true);
    }

    public static function canModerateVideos()
    {
        return in_array(State::$currentUser, State::$moderators, true);
    }
}

class AVideoPlugin
{
    public static function getObjectDataIfEnabled($name)
    {
        return null;
    }

    public static function loadPluginIfEnabled($name)
    {
        return false;
    }
}

function session_write_close()
{
}

function header($value)
{
}

function cleanString($text)
{
    return $text;
}

function textToLink($text)
{
    return $text;
}

function forbiddenPage($message = '')
{
    throw new \RuntimeException('forbidden: ' . $message);
}

// These cases are same-site uploads; the origin check is covered by NonJsonEndpointOriginCheckTest.
function forbidIfIsUntrustedRequest($logMsg = '')
{
}

function endpointExit($output = '')
{
    throw new \RuntimeException('endpoint exit: ' . $output);
}

function decideMoveUploadedToVideos($tmp_name, $filename, $type)
{
    throw new \RuntimeException('Unexpected file move in an in-memory fixture');
}

function extractCallable($source, $signature)
{
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException($signature . ' not found');
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            return substr($source, $start, $index - $start + 1);
        }
    }
    throw new \RuntimeException($signature . ' has no closing brace');
}

// The real ownership rule from objects/video.php runs against in-memory rows.
$miniUploadUserCanManage = extractCallable(file_get_contents(dirname(__DIR__, 2) . '/objects/video.php'), 'public function userCanManageVideo(');
eval('namespace ' . __NAMESPACE__ . ';
class Video {
    const STATUS_ACTIVE = "a";
    const STATUS_INACTIVE = "i";
    public static $types = ["mp4", "webm", "mp3", "ogg", "pdf", "jpg", "jpeg", "png", "gif", "webp", "zip"];
    private $id;
    private $users_id;
    private $users_id_company;
    private $title = "";
    private $filename = "";
    private $type = "";
    public function __construct($title = "", $filename = "", $id = 0) {
        // Video::load() resolves the row through getVideoLight(), which casts its ID to an integer.
        $id = intval($id);
        if (!empty($id) && isset(State::$videos[$id])) {
            $this->id = $id;
            list($this->users_id, $this->users_id_company, $this->title, $this->filename) = State::$videos[$id];
        }
        if (!empty($title)) { $this->title = $title; }
        if (!empty($filename)) { $this->filename = $filename; }
    }
    public static function getDurationFromFile($file) { return "0:00:10"; }
    public function getId() { return $this->id; }
    public function getUsers_id() { return $this->users_id; }
    public function getUsers_id_company() { return $this->users_id_company; }
    public function getFilename() { return $this->filename; }
    public function getTitle() { return $this->title; }
    public function setTitle($title) { $this->title = $title; }
    public function setDescription($description) { }
    public function setDuration($duration) { }
    public function getType() { return $this->type; }
    public function setType($type, $force = true) { $this->type = $type; }
    public function setStatus($status) {
        // Video::setStatus() runs UPDATE videos SET status immediately for an existing row.
        if (!empty($this->id)) { State::$operations[] = "status:" . $status; }
        return $status;
    }
    public function setAutoStatus($default = "a") { return $this->setStatus($default); }
    public function save() {
        State::$operations[] = "save";
        throw new \RuntimeException("save reached");
    }
    ' . $miniUploadUserCanManage . '
}');
unset($miniUploadUserCanManage);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\MiniUploadExistingVideoFixtures\State;

/**
 * GHSA-66m8-8pvx-g5qh: view/mini-upload-form/upload.php (/fileUpload) loaded the requested videos_id and changed its
 * status in the database (setStatus()/setAutoStatus()) before Video::save() checked that the caller may manage it.
 */
class MiniUploadExistingVideoOwnershipTest extends TestCase
{
    const OWNER = 2;
    const UPLOADER = 3;
    const COMPANY = 4;
    const VIDEOS_ADMIN = 7;
    const MODERATOR = 8;
    const BOOKED_VIDEO = 10;
    const NORMAL_VIDEO = 11;

    private $originalGlobal;
    private $originalAdvancedCustomUser;
    private $originalFiles;
    private $originalRequest;
    private $originalPost;

    protected function setUp(): void
    {
        global $global, $advancedCustomUser;
        $this->originalGlobal = $global;
        $this->originalAdvancedCustomUser = $advancedCustomUser;
        $this->originalFiles = $_FILES;
        $this->originalRequest = $_REQUEST;
        $this->originalPost = $_POST;
        $global['systemRootPath'] = '/srv/avideo/';
        $advancedCustomUser = (object) ['userCanChangeVideoOwner' => false];
        State::$currentUser = 0;
        State::$videosAdmins = [self::VIDEOS_ADMIN];
        State::$moderators = [self::MODERATOR];
        State::$operations = [];
        State::$videos = [
            self::BOOKED_VIDEO => [self::OWNER, self::COMPANY, 'Video automatically booked', 'v_booked'],
            self::NORMAL_VIDEO => [self::OWNER, self::COMPANY, 'Owner video', 'v_owner'],
        ];
        $_POST = [];
        $_REQUEST = [];
    }

    protected function tearDown(): void
    {
        global $global, $advancedCustomUser;
        $global = $this->originalGlobal;
        $advancedCustomUser = $this->originalAdvancedCustomUser;
        $_FILES = $this->originalFiles;
        $_REQUEST = $this->originalRequest;
        $_POST = $this->originalPost;
        State::$operations = [];
    }

    public function testUploaderCannotChangeAnotherUsersVideoStatusThroughVideosId()
    {
        State::$currentUser = self::UPLOADER;
        foreach ([self::BOOKED_VIDEO, self::NORMAL_VIDEO] as $videos_id) {
            State::$operations = [];
            $this->assertSame('forbidden: Permission denied', $this->upload(['videos_id' => $videos_id]), "video {$videos_id}");
            $this->assertSame([], State::$operations, "video {$videos_id} must not be written");
        }
    }

    public function testUploaderCannotChangeAnotherUsersVideoStatusThroughFileVideoId()
    {
        State::$currentUser = self::UPLOADER;
        $this->assertSame('forbidden: Permission denied', $this->upload([], self::BOOKED_VIDEO));
        $this->assertSame([], State::$operations);
    }

    public function testOwnerBookedVideoFlowIsUnchanged()
    {
        State::$currentUser = self::OWNER;
        $this->assertSame('save reached', $this->upload(['videos_id' => self::BOOKED_VIDEO]));
        $this->assertSame(['status:i', 'status:i', 'save'], State::$operations);
    }

    public function testOwnerCompanyVideosAdminAndModeratorCanStillUploadToTheVideo()
    {
        foreach ([self::OWNER, self::COMPANY, self::VIDEOS_ADMIN, self::MODERATOR] as $users_id) {
            State::$currentUser = $users_id;
            State::$operations = [];
            $this->assertSame('save reached', $this->upload(['videos_id' => self::NORMAL_VIDEO]), "user {$users_id}");
            $this->assertSame(['status:i', 'save'], State::$operations, "user {$users_id}");
        }
    }

    public function testExistingVideoIdsUseTheSameIntegerConversionAsVideoLoad()
    {
        State::$currentUser = self::UPLOADER;
        // A non-empty PHP array becomes 1 in Video::getVideoLight(), regardless of its contents.
        State::$videos[1] = State::$videos[self::NORMAL_VIDEO];
        foreach ([self::NORMAL_VIDEO . 'suffix', [self::NORMAL_VIDEO]] as $videos_id) {
            State::$operations = [];
            $this->assertSame('forbidden: Permission denied', $this->upload(['videos_id' => $videos_id]));
            $this->assertSame([], State::$operations);

            State::$operations = [];
            $this->assertSame('forbidden: Permission denied', $this->upload([], $videos_id));
            $this->assertSame([], State::$operations);
        }
    }

    public function testOwnerChangeSettingPreservesStoredOwnerCompanyAndStaffPermissions()
    {
        global $advancedCustomUser;
        $advancedCustomUser->userCanChangeVideoOwner = true;
        foreach ([self::OWNER, self::COMPANY, self::VIDEOS_ADMIN, self::MODERATOR, self::UPLOADER] as $users_id) {
            State::$currentUser = $users_id;
            State::$operations = [];
            $allowed = $users_id !== self::UPLOADER;
            $this->assertSame($allowed ? 'save reached' : 'forbidden: Permission denied', $this->upload(['videos_id' => self::NORMAL_VIDEO]));
            $this->assertSame($allowed ? ['status:i', 'save'] : [], State::$operations);
        }
    }

    public function testNewUploadAndUnknownVideosIdKeepTheCurrentPath()
    {
        State::$currentUser = self::UPLOADER;
        $this->assertSame('save reached', $this->upload([]));
        $this->assertSame(['save'], State::$operations);

        State::$operations = [];
        $this->assertSame('save reached', $this->upload(['videos_id' => 999]));
        $this->assertSame(['save'], State::$operations);
    }

    private function upload(array $request, $fileVideoId = null)
    {
        $_REQUEST = $request;
        $_FILES = ['upl' => ['error' => 0, 'name' => 'my_clip.mp4', 'tmp_name' => '/nonexistent/upload.tmp', 'type' => 'video/mp4', 'size' => 1]];
        if ($fileVideoId !== null) {
            $_FILES['upl']['videoId'] = $fileVideoId;
        }
        $code = \file_get_contents(dirname(__DIR__, 2) . '/view/mini-upload-form/upload.php');
        // An early exit must fail assertions instead of terminating PHPUnit; video.php is replaced by the fixture class.
        $code = str_replace(
            ['die(', "require_once \$global['systemRootPath'] . 'objects/video.php';"],
            ['endpointExit(', ''],
            $code
        );
        ob_start();
        try {
            (static function ($miniUploadCode) {
                eval('namespace Tests\\Security\\MiniUploadExistingVideoFixtures; use stdClass; ' . substr($miniUploadCode, 5));
            })($code);
            return ob_get_contents();
        } catch (\RuntimeException $exception) {
            return $exception->getMessage();
        } finally {
            ob_end_clean();
        }
    }
}
