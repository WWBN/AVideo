<?php

namespace Tests\Security\OwnerUserFieldsMissedSitesFixtures;

use stdClass;

class User
{
    public static $id = 0;
    public static function getId() { return self::$id; }
    public static function isLogged() { return self::$id > 0; }
    public static function getPhoto($id) { return 'photo.png'; }
    public static function getEmailVerifiedIcon($id) { return ''; }
}

class Video
{
    public static $nextRows = [];
    public static function getVideo($id) { return self::$nextRows[$id] ?? false; }
    public static function getImageFromFilename($filename, $type) { return (object) ['poster' => $filename . '.jpg']; }
    public static function getVideoTypeLabels($filename) { return []; }
    public static function getHigestResolution($filename) { return 720; }
    public static function checkIfIsBroken($id) { return false; }
    public static function canViewStatus($id) { return true; }
}

class Permissions
{
    public static $moderator = false;
    public static function canModerateVideos() { return self::$moderator; }
}

class AVideoPlugin
{
    public static function loadPluginIfEnabled($name) { return true; }
}

class PlayList
{
    public static $rows = [];
    public static function getAllFromUser($id, $publicOnly, $status) { return self::$rows; }
}

function header($value) {}
function object_to_array($value) { return (array) $value; }
function humanTiming($value) { return '1 minute'; }
function TimeLogEnd(...$args) {}
function getVideosURL($filename) { return [['type' => 'video', 'url' => $filename . '.mp4']]; }

function extractProductionBlock($file, $signature)
{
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
}

// Execute the real response-building loops without application bootstrap, a database or HTTP requests.
function runProductionBlock($file, $signature, $variables, $result)
{
    $code = extractProductionBlock($file, $signature);
    extract($variables, EXTR_SKIP);
    eval('namespace ' . __NAMESPACE__ . '; ' . $code);
    return $$result;
}

eval('namespace ' . __NAMESPACE__ . '; ' . extractProductionBlock('objects/functionsSecurity.php', 'function getSensitiveUserFields()'));
eval('namespace ' . __NAMESPACE__ . '; ' . extractProductionBlock('objects/functionsSecurity.php', 'function removeSensitiveUserFields(&$data)'));
eval('namespace ' . __NAMESPACE__ . '; ' . extractProductionBlock('objects/functions.php', 'function cleanUpRowFromDatabase(&$row)'));
eval('namespace ' . __NAMESPACE__ . '; class PlaybackAccess {
    public static $denied = [];
    public static function isAllowed($id) { return !in_array($id, self::$denied, true); }
    ' . extractProductionBlock('objects/PlaybackAccess.php', 'public static function filterPlayableFiles(') . '
    ' . extractProductionBlock('objects/PlaybackAccess.php', 'public static function filterVideoRows(') . '
}');
eval('namespace ' . __NAMESPACE__ . '; class API {
    public static $apiSecretValid = false;
    private static function isAPISecretValid() { return self::$apiSecretValid; }
    public static function run($videos) { return self::removeSensitiveUserFieldsFromVideoRows($videos); }
    ' . extractProductionBlock('plugin/API/API.php', 'private static function removeSensitiveUserFieldsFromVideoRows($videos)') . '
    ' . str_replace('exit;', 'return;', extractProductionBlock('plugin/API/API.php', 'public function get_api_favorite($parameters)')) . '
    ' . str_replace('exit;', 'return;', extractProductionBlock('plugin/API/API.php', 'public function get_api_watch_later($parameters)')) . '
}');

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\OwnerUserFieldsMissedSitesFixtures\API;
use Tests\Security\OwnerUserFieldsMissedSitesFixtures\User;
use Tests\Security\OwnerUserFieldsMissedSitesFixtures\Video;
use Tests\Security\OwnerUserFieldsMissedSitesFixtures\Permissions;
use Tests\Security\OwnerUserFieldsMissedSitesFixtures\PlayList;
use Tests\Security\OwnerUserFieldsMissedSitesFixtures\PlaybackAccess;
use function Tests\Security\OwnerUserFieldsMissedSitesFixtures\getSensitiveUserFields;
use function Tests\Security\OwnerUserFieldsMissedSitesFixtures\removeSensitiveUserFields;
use function Tests\Security\OwnerUserFieldsMissedSitesFixtures\runProductionBlock;

/**
 * GHSA-f6qq-wf89-hp83: sites missed by the GHSA-4mrv-gh93-hp2h fix that still returned rows from
 * Video::getAllVideos()/getVideo() with the owner's joined users columns (email, phone, address, flags and the
 * decoded userExternalOptions: channel password, donation webhook secret):
 * plugin/Shorts/row.json.php (public), objects/subscribed.json.php (latestVideos), objects/videos.json.php
 * (nested next_video) and the API favorite/watch_later next_video.
 */
class OwnerUserFieldsMissedSitesTest extends TestCase
{
    private $savedPost;

    protected function setUp(): void
    {
        $this->savedPost = $_POST;
    }

    protected function tearDown(): void
    {
        User::$id = 0;
        API::$apiSecretValid = false;
        Video::$nextRows = [];
        Permissions::$moderator = false;
        PlayList::$rows = [];
        PlaybackAccess::$denied = [];
        $_POST = $this->savedPost;
    }

    private function root()
    {
        return dirname(__DIR__, 2);
    }

    private function videoRow($usersId = 6)
    {
        $row = ['id' => 9, 'users_id' => $usersId, 'title' => 'VOD', 'filename' => 'video_9', 'type' => 'video',
            'clean_title' => 'vod', 'embedlink' => 'https://site/videoEmbed/9', 'channelName' => 'ownerchannel',
            'identification' => 'Owner'];
        foreach (getSensitiveUserFields() as $field) {
            $row[$field] = 'private-' . $field;
        }
        $row['email'] = 'owner@example.invalid';
        $row['userExternalOptions'] = ['ProfilePassword' => 'private-channel', 'donation_notification_secret' => 'private-secret'];
        return $row;
    }

    private function assertNoOwnerFields($row)
    {
        foreach (getSensitiveUserFields() as $field) {
            $this->assertArrayNotHasKey($field, $row, $field);
        }
        $this->assertStringNotContainsString('private-', json_encode($row));
        $this->assertStringNotContainsString('example.invalid', json_encode($row));
    }

    public function testHelperRemovesOwnerFieldsAndKeepsWhatTheClientsRead()
    {
        $row = $this->videoRow();
        removeSensitiveUserFields($row);
        $this->assertNoOwnerFields($row);
        foreach (['id', 'title', 'filename', 'clean_title', 'embedlink', 'channelName', 'identification'] as $field) {
            $this->assertArrayHasKey($field, $row, $field);
        }
    }

    public function testShortsFeedSanitizesEveryRow()
    {
        $source = file_get_contents($this->root() . '/plugin/Shorts/row.json.php');
        $this->assertMatchesRegularExpression(
            '/foreach \(\$videos\[\'data\'\] as \$key => \$video\) \{[^}]*removeSensitiveUserFields\(\$videos\[\'data\'\]\[\$key\]\);/s',
            $source
        );
        $this->assertLessThan(strpos($source, 'echo _json_encode($videos);'), strpos($source, 'removeSensitiveUserFields('));
    }

    public function testSubscribedChannelsSanitizeLatestVideos()
    {
        $source = file_get_contents($this->root() . '/objects/subscribed.json.php');
        $this->assertStringContainsString("removeSensitiveUserFields(\$Subscribes[\$subscribeKey]['latestVideos'][\$videoKey]);", $source);
        $this->assertLessThan(strpos($source, 'json_encode($Subscribes)'), strpos($source, 'removeSensitiveUserFields('));
    }

    public function testVideoManagerSanitizesNestedNextVideoForNonModerators()
    {
        $source = file_get_contents($this->root() . '/objects/videos.json.php');
        $this->assertMatchesRegularExpression(
            '/if \(!Permissions::canModerateVideos\(\)\) \{\s*removeSensitiveUserFields\(\$videos\[\$key\]\);.*?removeSensitiveUserFields\(\$videos\[\$key\]\[\'next_video\'\]\);\s*\}\s*\}/s',
            $source
        );
    }

    public function testApiFavoriteAndWatchLaterSanitizeNextVideo()
    {
        $source = file_get_contents($this->root() . '/plugin/API/API.php');
        $this->assertStringNotContainsString("['next_video'] = Video::getVideo(", $source);
        $this->assertSame(2, substr_count(
            $source,
            "\$nextVideoRows = self::removeSensitiveUserFieldsFromVideoRows([Video::getVideo(\$row[\$key]['videos'][\$key2]['next_videos_id'])]);"
        ));
        $this->assertSame(2, substr_count($source, "\$row[\$key]['videos'][\$key2]['next_video'] = \$nextVideoRows[0];"));
    }

    public function testApiNextVideoRowFollowsGetApiVideoRule()
    {
        User::$id = 3;
        $rows = API::run([$this->videoRow(6)]);
        $this->assertNoOwnerFields($rows[0]);
        $this->assertSame('VOD', $rows[0]['title']);

        User::$id = 6; // the caller's own next video keeps its fields, like get_api_video
        $this->assertSame('owner@example.invalid', API::run([$this->videoRow(6)])[0]['email']);

        User::$id = 0;
        API::$apiSecretValid = true;
        $this->assertSame('owner@example.invalid', API::run([$this->videoRow(6)])[0]['email']);
    }

    public function testMissingNextVideoStaysFalse()
    {
        $this->assertSame([false], API::run([false]));
        $this->assertSame([[]], API::run([[]]));
    }

    public function testShortsProductionLoopSanitizesEveryRowAndPreservesClientData()
    {
        $input = [$this->videoRow(6), $this->videoRow(7)];
        $videos = runProductionBlock('plugin/Shorts/row.json.php', "foreach (\$videos['data'] as \$key => \$video)",
            ['videos' => ['data' => $input]], 'videos');
        foreach ($videos['data'] as $key => $row) {
            $this->assertNoOwnerFields($row);
            $expected = $input[$key];
            removeSensitiveUserFields($expected);
            $expected['images'] = ['poster' => $expected['filename'] . '.jpg'];
            $this->assertSame($expected, $row);
        }
    }

    public function testSubscribedProductionLoopSanitizesAllChannelsWithoutChangingEnvelope()
    {
        $input = [
            ['users_id' => 6, 'photoURL' => 'channel.png', 'latestVideos' => [$this->videoRow(6), $this->videoRow(6)]],
            ['users_id' => 7, 'backgroundURL' => 'background.png', 'latestVideos' => [$this->videoRow(7)]],
            ['users_id' => 8, 'latestVideos' => []],
            ['users_id' => 9, 'latestVideos' => false],
            ['users_id' => 10],
        ];
        $expected = $input;
        foreach ([0, 1] as $key) {
            foreach ($expected[$key]['latestVideos'] as &$video) {
                removeSensitiveUserFields($video);
            }
            unset($video);
        }
        $actual = runProductionBlock('objects/subscribed.json.php', 'foreach ($Subscribes as $subscribeKey => $subscribe)',
            ['Subscribes' => $input], 'Subscribes');
        $this->assertSame($expected, $actual);
        // The shared Gallery input was not sanitized in place.
        $this->assertArrayHasKey('userExternalOptions', $input[0]['latestVideos'][0]);
    }

    public function testManagerProductionLoopPreservesModeratorExceptionAndMissingNextVideo()
    {
        $parent = $this->videoRow(3) + ['next_videos_id' => 10, 'description' => 'Description',
            'name' => 'Owner', 'videoCreation' => '2026-12-01 12:00:00', 'serie_playlists_id' => 0];
        Video::$nextRows = [10 => $this->videoRow(6), 11 => false, 12 => []];
        foreach ([false, true] as $moderator) {
            Permissions::$moderator = $moderator;
            $input = [$parent, array_replace($parent, ['next_videos_id' => 11]),
                array_replace($parent, ['next_videos_id' => 12])];
            $rows = runProductionBlock('objects/videos.json.php', 'foreach ($videos as $key => $value)',
                ['videos' => $input, 'seriePlaylists' => [], 'timeLogName' => 'fixture', 'TimeLogLimit' => 1], 'videos');
            $next = $rows[0]['next_video'];
            $expected = Video::$nextRows[10];
            if ($moderator) {
                $this->assertSame('owner@example.invalid', $rows[0]['email']);
            } else {
                $this->assertNoOwnerFields($rows[0]);
                $this->assertNoOwnerFields($next);
                removeSensitiveUserFields($expected);
            }
            $this->assertSame($expected, $next);
            $this->assertFalse($rows[1]['next_video']);
            $this->assertSame([], $rows[2]['next_video']);
        }
    }

    public static function apiResponseCases()
    {
        foreach (['get_api_favorite', 'get_api_watch_later'] as $method) {
            foreach (['other', 'owner', 'secret', 'missing', 'empty', 'denied'] as $case) {
                yield $method . '-' . $case => [$method, $case];
            }
        }
    }

    /** @dataProvider apiResponseCases */
    public function testApiProductionResponseSanitizesBeforeOutputAndKeepsPlaybackFiltering($method, $case)
    {
        User::$id = $case === 'owner' ? 6 : 3;
        API::$apiSecretValid = $case === 'secret';
        $next = $this->videoRow(6) + ['sources' => [['src' => 'next.mp4']],
            'videosURL' => [['type' => 'video', 'url' => 'next.mp4'], ['type' => 'image', 'url' => 'next.jpg']]];
        if ($case === 'missing') {
            $next = false;
        } elseif ($case === 'empty') {
            $next = [];
        } elseif ($case === 'denied') {
            PlaybackAccess::$denied = [9];
        }
        Video::$nextRows = [10 => $next];
        $parent = ['id' => 1, 'users_id' => 3, 'filename' => 'parent', 'title' => 'Parent', 'next_videos_id' => 10];
        PlayList::$rows = [['id' => 2, 'name' => 'List', 'videos' => [$parent, $parent]]];
        $level = ob_get_level();
        ob_start();
        try {
            (new API())->$method([]);
            $response = json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        $this->assertSame(2, $response[0]['id']);
        $this->assertCount(2, $response[0]['videos']);
        foreach ($response[0]['videos'] as $row) {
            $this->assertSame('Parent', $row['title']);
            $actual = $row['next_video'];
            if (is_array($next) && $next !== []) {
                if (!in_array($case, ['owner', 'secret'], true)) {
                    removeSensitiveUserFields($next);
                    $this->assertNoOwnerFields($actual);
                }
                if ($case === 'denied') {
                    $next['sources'] = [];
                    unset($next['videosURL'][0]);
                }
            }
            $this->assertSame($next, $actual);
        }
    }
}
