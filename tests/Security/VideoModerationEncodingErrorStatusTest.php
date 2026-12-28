<?php

namespace Tests\Security\VideoModerationEncodingErrorFixtures;

class State
{
    public static $isAdmin = false;
    public static $isModerator = false;
    public static $isVideoAdmin = false;
    public static $moderation = true;
    public static $rows = [];
    // Statuses written to the database, in order.
    public static $writes = [];
}

class User
{
    public static function isAdmin()
    {
        return State::$isAdmin;
    }
}

class Permissions
{
    public static function canModerateVideos()
    {
        return State::$isModerator || self::canAdminVideos();
    }

    public static function canAdminVideos()
    {
        return State::$isAdmin || State::$isVideoAdmin;
    }
}

class AVideoPlugin
{
    public static function getDataObject($name)
    {
        if ($name !== 'CustomizeAdvanced') {
            throw new \LogicException('Unexpected plugin settings: ' . $name);
        }
        return (object) ['enableVideoModeration' => State::$moderation, 'defaultVideoStatus' => (object) ['value' => 'a']];
    }

    public static function loadPlugin($name)
    {
    }

    public static function onNewVideo($videos_id)
    {
    }

    public static function onVideoSetStatus($videos_id, $oldStatus, $newStatus)
    {
    }
}

class Scheduler
{
    public static function isActiveFromVideosId($videos_id)
    {
        return false;
    }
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
        State::$writes[] = $values[0];
        return true;
    }
}

function _error_log($message, $type = 0)
{
}

function clearCache($firstPageOnly = false)
{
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

// Runs the lines of plugin/MobileManager/upload.php that choose the status of an uploaded image.
function setMobileImageStatus($video)
{
    global $advancedCustom;
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/MobileManager/upload.php');
    $start = strpos($source, 'if ($type == "image") {');
    $end = strpos($source, 'make_path(', (int) $start);
    if ($start === false || $end === false) {
        throw new \RuntimeException('Image branch of the mobile upload not found');
    }
    $type = 'image';
    eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start) . '}');
}

// The real status constants and methods from objects/video.php run against an in-memory row.
(static function () {
    $source = file_get_contents(dirname(__DIR__, 2) . '/objects/video.php');
    preg_match_all('/^\s*const STATUS_\w+ = \'\w\';/m', $source, $constants);
    eval('namespace ' . __NAMESPACE__ . ';
class Video {
    ' . implode("\n", $constants[0]) . '
    public static $videoTypeEmbed = "embed";
    public static $videoTypeLinkVideo = "linkVideo";
    public static $videoTypePdf = "pdf";
    public static $videoTypeArticle = "article";
    public static $videoTypeZip = "zip";
    public static $videoTypeGallery = "gallery";
    private $id;
    private $status;
    private $type = "video";
    public function __construct($title = "", $filename = "", $id = 0) {
        $this->id = $id;
        $this->status = State::$rows[$id] ?? null;
    }
    public static function withStatus($status) {
        State::$rows[10] = $status;
        return new self("", "", 10);
    }
    public function getStatus() { return $this->status; }
    public function getTitle() { return "Test video"; }
    public function isScheduledForRelease() { return false; }
    public static function clearCache($videos_id) { }
    ' . extractBlock($source, 'const NOT_REVIEWED_STATUSES = [', '[', ']') . ';
    ' . extractBlock($source, 'public static $statusDesc = [', '[', ']') . ';
    ' . extractBlock($source, 'public function setStatus(') . '
    ' . extractBlock($source, 'public function setAutoStatus(') . '
}');
})();

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoModerationEncodingErrorFixtures\State;
use Tests\Security\VideoModerationEncodingErrorFixtures\Video;
use function Tests\Security\VideoModerationEncodingErrorFixtures\setMobileImageStatus;

/**
 * GHSA-4r39-59q8-7mff: with CustomizeAdvanced enableVideoModeration on, a video in "encoding error" was not reviewed
 * yet, but setStatus() let its owner move it to a public status. The same applies to a saved video in "encoding" and
 * to an image posted through plugin/MobileManager/upload.php.
 */
class VideoModerationEncodingErrorStatusTest extends TestCase
{
    private $originalGlobal;
    private $originalAdvancedCustom;
    private $originalPost;
    private $originalRequest;

    protected function setUp(): void
    {
        global $global, $advancedCustom;
        $this->originalGlobal = $global;
        $this->originalAdvancedCustom = $advancedCustom;
        $this->originalPost = $_POST;
        $this->originalRequest = $_REQUEST;
        $global['mysqli'] = (object) ['errno' => 0, 'error' => ''];
        $_POST = [];
        $_REQUEST = [];
        State::$isAdmin = false;
        State::$isModerator = false;
        State::$isVideoAdmin = false;
        State::$rows = [10 => Video::STATUS_ENCODING_ERROR];
        State::$writes = [];
        $this->setModeration(true);
    }

    protected function tearDown(): void
    {
        global $global, $advancedCustom;
        $global = $this->originalGlobal;
        $advancedCustom = $this->originalAdvancedCustom;
        $_POST = $this->originalPost;
        $_REQUEST = $this->originalRequest;
    }

    private function setModeration($enabled)
    {
        global $advancedCustom;
        // Empty, so the methods must load the plugin settings by themselves.
        $advancedCustom = null;
        State::$moderation = $enabled;
    }

    private function assertRefused($from, $to)
    {
        State::$writes = [];
        $video = Video::withStatus($from);
        $this->assertFalse($video->setStatus($to), "{$from} to {$to}");
        $this->assertSame($from, $video->getStatus(), "{$from} to {$to}");
        $this->assertSame([], State::$writes, "{$from} to {$to} must not be written");
    }

    private function assertAllowed($from, $to)
    {
        State::$writes = [];
        $video = Video::withStatus($from);
        $this->assertSame($to, $video->setStatus($to), "{$from} to {$to}");
        $this->assertSame($to, $video->getStatus(), "{$from} to {$to}");
        $this->assertSame([$to], State::$writes, "{$from} to {$to}");
    }

    public function testFirstEncoderRequestCannotOverwriteFailureBeforeTheFirstSave()
    {
        $_POST['fail'] = 1;
        $video = new Video();
        $this->assertSame(Video::STATUS_ENCODING_ERROR, $video->setAutoStatus());
        $this->assertFalse($video->setStatus(Video::STATUS_ENCODING));
        $this->assertSame(Video::STATUS_ENCODING_ERROR, $video->getStatus());
        $this->assertSame([], State::$writes);

        $this->setModeration(false);
        $this->assertSame(Video::STATUS_ENCODING, $video->setStatus(Video::STATUS_ENCODING));
    }

    public function testRetryWithPreloadedSettingsKeepsModerationDuringEncoding()
    {
        global $advancedCustom;
        $this->setModeration(false);
        $advancedCustom = (object) ['enableVideoModeration' => true];
        $video = Video::withStatus(Video::STATUS_ENCODING_ERROR);
        $this->assertFalse($video->setStatus(Video::STATUS_ENCODING));
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->setAutoStatus());
        $this->assertFalse($video->setStatus(Video::STATUS_ENCODING));
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->getStatus());
        $this->assertSame([Video::STATUS_UNPUBLISHED], State::$writes);
    }

    public function testNonModeratorCannotMoveFailedVideoToAnotherStatus()
    {
        $allowed = [Video::STATUS_UNPUBLISHED, Video::STATUS_ENCODING_ERROR];
        foreach (array_diff(array_keys(Video::$statusDesc), $allowed) as $status) {
            $this->assertRefused(Video::STATUS_ENCODING_ERROR, $status);
        }
        // setStatus() turns an empty status into active.
        $this->assertRefused(Video::STATUS_ENCODING_ERROR, '');
    }

    public function testFailedUploadCannotBePublishedByItsOwner()
    {
        $_POST['fail'] = 1;
        $video = Video::withStatus(Video::STATUS_INACTIVE);
        $this->assertSame(Video::STATUS_ENCODING_ERROR, $video->setAutoStatus(Video::STATUS_ACTIVE));
        $this->assertFalse($video->setStatus(Video::STATUS_ACTIVE));
        $this->assertSame([Video::STATUS_ENCODING_ERROR], State::$writes);
    }

    public function testEncoderCanMoveFailedVideoToUnpublishedAndThenOnlyModeratorsPublishIt()
    {
        $video = Video::withStatus(Video::STATUS_ENCODING_ERROR);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->setAutoStatus(Video::STATUS_ACTIVE));
        $this->assertFalse($video->setStatus(Video::STATUS_ACTIVE));
        State::$isModerator = true;
        $this->assertSame(Video::STATUS_ACTIVE, $video->setStatus(Video::STATUS_ACTIVE));
        $this->assertSame([Video::STATUS_UNPUBLISHED, Video::STATUS_ACTIVE], State::$writes);
    }

    public function testEncoderCanReportAnotherFailure()
    {
        $_POST['fail'] = 1;
        $video = Video::withStatus(Video::STATUS_ENCODING_ERROR);
        $this->assertSame(Video::STATUS_ENCODING_ERROR, $video->setAutoStatus());
    }

    public function testFailureDoesNotUndoTheExistingUnpublishedLock()
    {
        $_POST['fail'] = 1;
        $video = Video::withStatus(Video::STATUS_UNPUBLISHED);
        $this->assertFalse($video->setAutoStatus());
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->getStatus());
        $this->assertSame([], State::$writes);
    }

    public function testModeratorAndAdminKeepEveryStatus()
    {
        foreach (['isModerator', 'isAdmin'] as $role) {
            State::$isModerator = $role === 'isModerator';
            State::$isAdmin = $role === 'isAdmin';
            foreach (array_keys(Video::$statusDesc) as $status) {
                $this->assertAllowed(Video::STATUS_ENCODING_ERROR, $status);
            }
        }
    }

    public function testDelegatedVideoAdminCanApproveWithoutSiteAdminRights()
    {
        State::$isVideoAdmin = true;
        $this->assertAllowed(Video::STATUS_ENCODING_ERROR, Video::STATUS_ACTIVE);
        $this->assertAllowed(Video::STATUS_UNPUBLISHED, Video::STATUS_ACTIVE);
    }

    public function testNothingChangesWithoutModeration()
    {
        $this->setModeration(false);
        foreach (array_keys(Video::$statusDesc) as $status) {
            $this->assertAllowed(Video::STATUS_ENCODING_ERROR, $status);
        }
        $this->assertRefused(Video::STATUS_UNPUBLISHED, Video::STATUS_ACTIVE);
    }

    public function testOwnerKeepsChangingReviewedVideosAndEncodingStatuses()
    {
        $this->assertAllowed(Video::STATUS_ACTIVE, Video::STATUS_UNLISTED);
        $this->assertAllowed(Video::STATUS_INACTIVE, Video::STATUS_ACTIVE);
        $this->assertAllowed(Video::STATUS_ENCODING, Video::STATUS_ENCODING_ERROR);
        $this->assertAllowed(Video::STATUS_ENCODING, Video::STATUS_UNPUBLISHED);
        $this->assertRefused(Video::STATUS_UNPUBLISHED, Video::STATUS_ACTIVE);
    }

    public function testNonModeratorCannotPublishVideoThatIsStillEncoding()
    {
        $allowed = [Video::STATUS_UNPUBLISHED, Video::STATUS_ENCODING_ERROR, Video::STATUS_ENCODING];
        foreach (array_keys(Video::$statusDesc) as $status) {
            if (in_array($status, $allowed, true)) {
                $this->assertAllowed(Video::STATUS_ENCODING, $status);
            } else {
                $this->assertRefused(Video::STATUS_ENCODING, $status);
            }
        }
        // setStatus() turns an empty status into active.
        $this->assertRefused(Video::STATUS_ENCODING, '');
    }

    public function testStaffKeepEveryStatusForEncodingVideo()
    {
        foreach (['isModerator', 'isVideoAdmin', 'isAdmin'] as $role) {
            State::$isModerator = $role === 'isModerator';
            State::$isVideoAdmin = $role === 'isVideoAdmin';
            State::$isAdmin = $role === 'isAdmin';
            foreach (array_keys(Video::$statusDesc) as $status) {
                $this->assertAllowed(Video::STATUS_ENCODING, $status);
            }
        }
    }

    public function testEncodingVideoIsUnchangedWithoutModeration()
    {
        $this->setModeration(false);
        foreach (array_keys(Video::$statusDesc) as $status) {
            $this->assertAllowed(Video::STATUS_ENCODING, $status);
        }
    }

    public function testEncoderCallbacksStillFinishOrFailAnEncodingVideo()
    {
        $video = Video::withStatus(Video::STATUS_ENCODING);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->setAutoStatus(Video::STATUS_ACTIVE));

        $_POST['fail'] = 1;
        $video = Video::withStatus(Video::STATUS_ENCODING);
        $this->assertSame(Video::STATUS_ENCODING_ERROR, $video->setAutoStatus());
        $this->assertSame([Video::STATUS_UNPUBLISHED, Video::STATUS_ENCODING_ERROR], State::$writes);
    }

    public function testFirstMetadataOnlyEncoderRequestStillStartsEncoding()
    {
        $video = new Video();
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->setAutoStatus());
        $this->assertSame(Video::STATUS_ENCODING, $video->setStatus(Video::STATUS_ENCODING));
    }

    public function testWebUploadIntoBookedVideoStillEndsUnpublished()
    {
        // Same calls as view/mini-upload-form/upload.php.
        $video = Video::withStatus(Video::STATUS_ENCODING);
        $this->assertFalse($video->setStatus(Video::STATUS_INACTIVE));
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->setAutoStatus(Video::STATUS_INACTIVE));
        $this->assertSame([Video::STATUS_UNPUBLISHED], State::$writes);
    }

    public function testRecordingTransferringAndDownloadingAreNotPartOfThisRule()
    {
        $this->assertAllowed(Video::STATUS_RECORDING, Video::STATUS_ENCODING);
        $this->assertAllowed(Video::STATUS_TRANFERING, Video::STATUS_ACTIVE);
        $this->assertAllowed(Video::STATUS_DOWNLOADING, Video::STATUS_ACTIVE);
    }

    public function testMobileImageUploadWaitsForReviewOnlyWithModeration()
    {
        global $advancedCustom;
        $video = new Video();
        setMobileImageStatus($video);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->getStatus());

        $this->setModeration(false);
        $video = new Video();
        setMobileImageStatus($video);
        $this->assertSame(Video::STATUS_ACTIVE, $video->getStatus());

        // The settings already loaded by the bootstrap are used first.
        $advancedCustom = (object) ['enableVideoModeration' => true];
        $video = new Video();
        setMobileImageStatus($video);
        $this->assertSame(Video::STATUS_UNPUBLISHED, $video->getStatus());
    }
}
