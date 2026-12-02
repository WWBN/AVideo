<?php

namespace Tests\Security\ApiVideoOwnerUserFieldsFixtures;

class User
{
    public static $id = 0;
    public static function getId() { return self::$id; }
    public static function getNameIdentificationById($users_id) { return 'Commenter'; }
    public static function getChannelLink($users_id) { return 'https://site/channel/commenter'; }
    public static function getPhoto($users_id) { return 'https://site/photo.png'; }
}

class Video
{
    public static $row = [];
    public static function getVideo($videos_id) { return self::$row; }
    public static function getImageFromFilename($filename) { return (object) ['poster' => 'https://site/poster.jpg']; }
}

function xss_esc_back($text) { return $text; }
function markDownToHTML($text) { return $text; }
function textToLink($text) { return $text; }
function linkifyTimestamps($text) { return $text; }
function humanTiming($time) { return '1 minute'; }

$apiOwnerFieldsExtract = function ($file, $signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new \RuntimeException('Production code not found: ' . $signature);
    }
    $depth = 0;
    for ($index = strpos($source, '{', $start); $index < strlen($source); $index++) {
        if ($source[$index] === '{') {
            $depth++;
        } elseif ($source[$index] === '}' && --$depth === 0) {
            break;
        }
    }
    return substr($source, $start, $index - $start + 1);
};
eval('namespace ' . __NAMESPACE__ . '; ' . $apiOwnerFieldsExtract('objects/functionsSecurity.php', 'function getSensitiveUserFields()'));
eval('namespace ' . __NAMESPACE__ . '; ' . $apiOwnerFieldsExtract('objects/functionsSecurity.php', 'function removeSensitiveUserFields(&$data)'));
eval('namespace ' . __NAMESPACE__ . '; class API {
    public static $apiSecretValid = false;
    private static function isAPISecretValid() { return self::$apiSecretValid; }
    public static function run($videos) { return self::removeSensitiveUserFieldsFromVideoRows($videos); }
    ' . $apiOwnerFieldsExtract('plugin/API/API.php', 'private static function removeSensitiveUserFieldsFromVideoRows($videos)') . '
}');
eval('namespace ' . __NAMESPACE__ . '; class Comment {
    static function fixCommentText($subject) { return $subject; }
    static function getTotalComments($videos_id, $comments_id) { return 0; }
    static function userCanAdminComment($id) { return false; }
    static function userCanEditComment($id) { return false; }
    ' . $apiOwnerFieldsExtract('objects/comment.php', 'static function addExtraInfo2($row)') . '
}');
unset($apiOwnerFieldsExtract);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\ApiVideoOwnerUserFieldsFixtures\API;
use Tests\Security\ApiVideoOwnerUserFieldsFixtures\Comment;
use Tests\Security\ApiVideoOwnerUserFieldsFixtures\User;
use Tests\Security\ApiVideoOwnerUserFieldsFixtures\Video;
use function Tests\Security\ApiVideoOwnerUserFieldsFixtures\getSensitiveUserFields;

/**
 * GHSA-4mrv-gh93-hp2h: APIName=program (videos_id), video_from_program/audio_from_program (no playlists_id) and every
 * comment listing (APIName=comment, objects/comments.json.php, videosAndroid/playlistsVideos comments) returned video
 * rows from Video::getAllVideos()/getVideo() with the owner's joined users columns (email, names, phone, flags).
 */
class ApiVideoOwnerUserFieldsTest extends TestCase
{
    protected function tearDown(): void
    {
        User::$id = 0;
        API::$apiSecretValid = false;
        Video::$row = [];
    }

    private function videoRow($usersId = 6)
    {
        $row = ['id' => 9, 'users_id' => $usersId, 'title' => 'VOD', 'filename' => 'video_9', 'type' => 'video',
            'categories_id' => 1, 'duration' => '00:01:00', 'link' => 'https://site/video/9', 'clean_title' => 'vod',
            'channelName' => 'ownerchannel', 'identification' => 'Owner', 'video_password' => ''];
        foreach (getSensitiveUserFields() as $field) {
            $row[$field] = 'private-' . $field;
        }
        $row['email'] = 'owner@example.invalid';
        return $row;
    }

    private function withoutSensitiveFields($row)
    {
        foreach (getSensitiveUserFields() as $field) {
            unset($row[$field]);
        }
        return $row;
    }

    public function testAnonymousProgramRowsLoseOnlyTheOwnerFields()
    {
        $input = [$this->videoRow(6), $this->videoRow(7)];
        $rows = API::run($input);
        $this->assertSame([$this->withoutSensitiveFields($input[0]), $this->withoutSensitiveFields($input[1])], $rows);
        $this->assertStringNotContainsString('example.invalid', json_encode($rows));
    }

    public function testOwnRowsAndApiSecretKeepTheFieldsLikeGetApiVideo()
    {
        User::$id = 6;
        $rows = API::run([$this->videoRow(6), $this->videoRow(7)]);
        $this->assertSame('owner@example.invalid', $rows[0]['email']);
        $this->assertArrayNotHasKey('email', $rows[1]);

        User::$id = 0;
        API::$apiSecretValid = true;
        $input = [$this->videoRow(7)];
        $this->assertSame($input, API::run($input));
    }

    public function testNonArrayInputIsReturnedUnchanged()
    {
        $this->assertFalse(API::run(false));
        $this->assertSame([], API::run([]));
    }

    public function testCommentEmbeddedVideoDoesNotCarryTheOwnerFields()
    {
        Video::$row = $this->videoRow(6) + ['description' => 'long text'];
        User::$id = 6; // even the owner: comment readers only use the video's title/link/id
        $comment = Comment::addExtraInfo2(['id' => 1, 'videos_id' => 9, 'users_id' => 3, 'comment' => 'hello',
            'created' => '2026-12-01 10:00:00']);
        foreach (getSensitiveUserFields() as $field) {
            $this->assertArrayNotHasKey($field, $comment['video'], $field);
        }
        $this->assertSame(9, $comment['video']['id']);
        $this->assertSame('VOD', $comment['video']['title']);
        $this->assertSame('https://site/video/9', $comment['video']['link']);
        $this->assertArrayNotHasKey('description', $comment['video']);
        $this->assertSame('Commenter', $comment['userName']);
        $this->assertStringNotContainsString('example.invalid', json_encode($comment));
    }

    public function testProgramEndpointsSanitizeTheirRows()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/API.php');
        $this->assertStringContainsString(
            '$obj->videos = self::removeSensitiveUserFieldsFromVideoRows(PlayList::getAllFromPlaylistsID($parameters[\'playlists_id\']));',
            $source
        );
        $this->assertMatchesRegularExpression(
            '/\$videos = self::removeSensitiveUserFieldsFromVideoRows\(\$videos\);\s*\$parameters = array_merge\(\$parameters, PlayLists::videosToPlaylist\(\$videos/',
            $source
        );
    }
}
