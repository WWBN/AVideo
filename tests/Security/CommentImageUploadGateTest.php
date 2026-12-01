<?php

namespace Tests\Security\CommentImageUploadFixtures;

// Stubs for the authorization block of view/mini-upload-form/imageUpload.json.php
// (never loads videos/configuration.php and never writes files).
class DeniedFixture extends \Exception {}
class ForbiddenFixture extends \Exception {}

class UploadGateState
{
    public static $canComment = false;
    public static $videos = [];
    public static $watchable = [];
}

function forbiddenPageIfCannotWatchVideo($videos_id)
{
    if (empty($videos_id)) {
        return;
    }
    if (empty(UploadGateState::$watchable[$videos_id])) {
        throw new ForbiddenFixture('forbidden ' . $videos_id);
    }
}

class User
{
    public static function getId()
    {
        return 5;
    }
    public static function canComment()
    {
        return UploadGateState::$canComment;
    }
}

class Video
{
    // Keep the former gate executable when checking that the regression test fails before the fix.
    public static function canEdit($id)
    {
        return false;
    }

    public static function getVideoLight($id, $refreshCache = false)
    {
        return UploadGateState::$videos[$id] ?? false;
    }
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\CommentImageUploadFixtures\DeniedFixture;
use Tests\Security\CommentImageUploadFixtures\ForbiddenFixture;
use Tests\Security\CommentImageUploadFixtures\UploadGateState;

/**
 * Issue #10707: a user who may comment on a video must be able to attach an image to that comment
 * even when the video belongs to someone else; users who cannot comment or cannot watch the video
 * are still refused, before the upload folder is created.
 */
class CommentImageUploadGateTest extends TestCase
{
    private static $gate;

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/mini-upload-form/imageUpload.json.php');
        $start = strpos($source, '$videoId = intval(');
        $end = strpos($source, '$targetDir =', $start);
        self::$gate = str_replace('die(', 'throw new DeniedFixture(', substr($source, $start, $end - $start));
    }

    protected function setUp(): void
    {
        UploadGateState::$canComment = true;
        UploadGateState::$videos = [654 => ['id' => 654, 'users_id' => 7], 596 => ['id' => 596, 'users_id' => 1]];
        UploadGateState::$watchable = [654 => true];
    }

    private function runGate($videos_id)
    {
        $_POST = ['videos_id' => $videos_id];
        eval('namespace Tests\Security\CommentImageUploadFixtures; ' . self::$gate);
        return $videoId;
    }

    public function testCommenterCanUploadToAnotherUsersVideo()
    {
        $this->assertSame(654, $this->runGate('654'));
    }

    public function testUserWhoCannotCommentIsRefused()
    {
        UploadGateState::$canComment = false;
        $this->expectException(DeniedFixture::class);
        $this->runGate('654');
    }

    public function testVideoTheUserCannotWatchIsRefused()
    {
        $this->expectException(ForbiddenFixture::class);
        $this->runGate('596');
    }

    public function testMissingOrInvalidVideoIsRefused()
    {
        foreach (['0', '-3', 'abc', '99999999'] as $value) {
            try {
                $this->runGate($value);
                $this->fail('accepted videos_id ' . $value);
            } catch (DeniedFixture $e) {
                $this->assertStringContainsString('Invalid video ID', $e->getMessage());
            }
        }
    }

    public function testGateRunsBeforeTheUploadFolderIsCreated()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/mini-upload-form/imageUpload.json.php');
        $this->assertLessThan(strpos($source, 'make_path('), strpos($source, 'forbiddenPageIfCannotWatchVideo($videoId)'));
        $this->assertLessThan(strpos($source, 'make_path('), strpos($source, 'User::canComment()'));
    }
}
