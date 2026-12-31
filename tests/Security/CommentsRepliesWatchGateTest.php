<?php

namespace Tests\Security\CommentsRepliesFixtures;

// Stubs for the list branch of objects/comments.json.php (never loads videos/configuration.php).
class ForbiddenFixture extends \Exception {}

class CommentsGateState
{
    public static $comments = [];
    public static $watchable = [];
    public static $editable = [];
    public static $canAdminComment = false;
    public static $getAllCommentsCalls = [];
    public static $rows = [['id' => 99]];
}

function forbiddenPageIfCannotWatchVideo($videos_id)
{
    if (empty($videos_id)) {
        return;
    }
    if (empty(CommentsGateState::$watchable[$videos_id])) {
        throw new ForbiddenFixture('forbidden ' . $videos_id);
    }
}

class Comment
{
    public static function getComment($id)
    {
        return CommentsGateState::$comments[$id] ?? false;
    }
    public static function getAllComments($videoId = 0, $comments_id_pai = 'NULL', $video_owner_users_id = 0, $includeResponses = false)
    {
        CommentsGateState::$getAllCommentsCalls[] = [$videoId, $comments_id_pai];
        return CommentsGateState::$rows;
    }
    public static function getTotalComments($videoId = 0, $comments_id_pai = 'NULL')
    {
        return 1;
    }
    // nobody blocked (ReportVideo): rows unchanged; the block filter is covered by BlockedUserCommentsTest
    public static function removeBlockedUsersComments($comments)
    {
        return $comments;
    }
    public static function addExtraInfo($comments)
    {
        return $comments;
    }
}

class User
{
    public function __construct($users_id = 0)
    {
    }
    public static function canWatchVideo($videos_id)
    {
        return !empty(CommentsGateState::$watchable[$videos_id]);
    }
    public static function getPhoto($users_id)
    {
        return 'photo' . $users_id;
    }
    public function getNameIdentificationBd()
    {
        return 'author';
    }
}

class Video
{
    public static function canEdit($videos_id)
    {
        return !empty(CommentsGateState::$editable[$videos_id]);
    }
}

class Permissions
{
    public static function canAdminComment()
    {
        return CommentsGateState::$canAdminComment;
    }
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\CommentsRepliesFixtures\CommentsGateState;
use Tests\Security\CommentsRepliesFixtures\ForbiddenFixture;

/**
 * GHSA-fchf-c8x4-gj76: comments.json.php?comments_id=<parent> without video_id must not return the
 * replies of a video the caller cannot watch.
 * GHSA-cj8c-xh77-c6mp: the same rule applies to the comments embedded in the video lists.
 */
class CommentsRepliesWatchGateTest extends TestCase
{
    private static $branch;

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/comments.json.php');
        $start = strpos($source, 'if(empty($_REQUEST[\'id\'])){');
        $end = strpos($source, '$comments = Comment::addExtraInfo2InRows', $start);
        self::$branch = substr($source, $start, $end - $start);
    }

    protected function setUp(): void
    {
        CommentsGateState::$comments = [
            1 => ['id' => 1, 'videos_id' => 10, 'comments_id_pai' => null], // parent on restricted video 10
            2 => ['id' => 2, 'videos_id' => 20, 'comments_id_pai' => null], // parent on public video 20
        ];
        CommentsGateState::$watchable = [20 => true];
        CommentsGateState::$editable = [];
        CommentsGateState::$canAdminComment = false;
        CommentsGateState::$getAllCommentsCalls = [];
        CommentsGateState::$rows = [['id' => 99]];
        $_POST = ['sort' => ['id' => 'DESC']];
    }

    private function run_branch(array $request)
    {
        $_REQUEST = $request;
        $comments = null;
        eval('namespace Tests\Security\CommentsRepliesFixtures; ' . self::$branch);
        return $comments;
    }

    public function testRepliesOfUnwatchableVideoAreRefusedWithoutVideoId()
    {
        $this->expectException(ForbiddenFixture::class);
        try {
            $this->run_branch(['video_id' => 0, 'comments_id' => 1]);
        } finally {
            $this->assertSame([], CommentsGateState::$getAllCommentsCalls);
        }
    }

    public function testRepliesOfWatchableVideoStillLoadWithoutVideoId()
    {
        $this->assertSame([['id' => 99]], $this->run_branch(['video_id' => 0, 'comments_id' => 2]));
    }

    public function testVideoPageRequestIsUnchanged()
    {
        // The watch page always sends video_id; that path is gated by video_id and filtered by it in SQL.
        $this->assertSame([['id' => 99]], $this->run_branch(['video_id' => 20, 'comments_id' => 2]));
        $this->assertSame([[20, 2]], CommentsGateState::$getAllCommentsCalls);
    }

    public function testCommentModeratorAndVideoEditorKeepAccessInCommentsManager()
    {
        CommentsGateState::$canAdminComment = true;
        $this->assertSame([['id' => 99]], $this->run_branch(['video_id' => 0, 'comments_id' => 1]));

        CommentsGateState::$canAdminComment = false;
        CommentsGateState::$editable = [10 => true];
        $this->assertSame([['id' => 99]], $this->run_branch(['video_id' => 0, 'comments_id' => 1]));
    }

    public function testUnknownParentReturnsTheSameAsBefore()
    {
        $this->assertSame([['id' => 99]], $this->run_branch(['video_id' => 0, 'comments_id' => 404]));
    }

    public static function videoListProvider()
    {
        return [
            'mobile list' => ['objects/videosAndroid.json.php', 'videos'],
            'playlist videos' => ['objects/playlistsVideos.json.php', 'videos'],
            'API video' => ['plugin/API/API.php', 'rows'],
        ];
    }

    // Runs the production lines that attach comments and commentsTotal to one row of a video list
    private function run_video_list($file, $variable, $row, $isAPISecretValid = false)
    {
        CommentsGateState::$rows = [['id' => 99, 'users_id' => 7, 'comment' => 'text']];
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
        $total = strpos($source, '$' . $variable . "[\$key]['commentsTotal'] = Comment::getTotalComments(");
        $this->assertNotFalse($total, $file);
        $start = strrpos(substr($source, 0, $total), '$' . $variable . "[\$key]['comments'] = ");
        $end = strpos($source, '$' . $variable . "[\$key]['subscribers']", $total);
        $this->assertNotFalse($start, $file);
        $this->assertNotFalse($end, $file);
        $key = 0;
        $$variable = [$row];
        eval('namespace Tests\Security\CommentsRepliesFixtures; ' . substr($source, $start, $end - $start));
        return $$variable[0];
    }

    /**
     * @dataProvider videoListProvider
     */
    public function testVideoListHidesCommentsOfUnwatchableVideoAndKeepsTheTotal($file, $variable)
    {
        $row = $this->run_video_list($file, $variable, ['id' => 10]);
        $this->assertSame([], $row['comments']);
        $this->assertSame(1, $row['commentsTotal']);
        $this->assertSame([], CommentsGateState::$getAllCommentsCalls);
    }

    /**
     * @dataProvider videoListProvider
     */
    public function testVideoListKeepsCommentsOfWatchableVideoEvenWithPassword($file, $variable)
    {
        foreach ([['id' => 20], ['id' => 20, 'video_password' => '1']] as $video) {
            $row = $this->run_video_list($file, $variable, $video);
            $this->assertCount(1, $row['comments']);
            $this->assertSame(99, $row['comments'][0]['id']);
            $this->assertSame('text', $row['comments'][0]['comment']);
            $this->assertSame(1, $row['commentsTotal']);
        }
    }

    public function testApiSecretKeepsCommentsOfRestrictedVideo()
    {
        $row = $this->run_video_list('plugin/API/API.php', 'rows', ['id' => 10], true);
        $this->assertSame(99, $row['comments'][0]['id']);
        $this->assertSame('author', $row['comments'][0]['userName']);
    }

    public function testWatchCheckUsedForCommentsDoesNotReadTheVideoPassword()
    {
        // The video password is not a comment gate (maintainer decision 2026-09-01)
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/user.php');
        $start = strpos($source, 'public static function canWatchVideo(');
        $end = strpos($source, 'public static function canWatchVideoWithAds(', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $this->assertStringNotContainsStringIgnoringCase('password', substr($source, $start, $end - $start));
    }

    public function testApiListCacheExcludesSnapshotsSavedBeforeTheCommentRule()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/Object.php');
        $this->assertStringContainsString("'commentsWatchGateFormatVersion' => 1", $source);
    }
}
