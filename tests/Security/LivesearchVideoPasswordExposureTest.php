<?php

namespace Tests\Security\LivesearchFixtures;

// Stubs for Livesearch::search() / API_get_search_videos() from plugin/Livesearch/Livesearch.php (a nested
// plugin repository). The methods are extracted from the source and evaluated here, so videos/configuration.php
// and the database are never loaded.
class SearchState
{
    public static $rows = [];
    public static $sql = [];
}

class Video
{
    const STATUS_ACTIVE = 'a';
    const STATUS_UNLISTED_BUT_SEARCHABLE = 's';
    const STATUS_UNLISTED = 'u';

    public static $statusDesc = ['a' => 'Active', 's' => 'Unlisted but Searchable', 'u' => 'Unlisted'];

    public static function getPermaLink($videos_id, $embed = false)
    {
        return 'https://example.test/' . ($embed ? 'vEmbed/' : 'video/') . $videos_id;
    }

    public static function getImageFromFilename_($filename, $type = 'video')
    {
        return ['poster' => 'https://example.test/videos/' . $filename . '.jpg'];
    }
}

class ObjectYPT
{
    public static function getSqlOrderByFromPost()
    {
        return ' ORDER BY id DESC ';
    }

    public static function getSqlLimit()
    {
        return ' LIMIT 0, 5 ';
    }

    public static function getCache($name, $lifetime = 60)
    {
        return null;
    }

    public static function setCache($name, $value)
    {
        return true;
    }
}

class sqlDAL
{
    public static function readSql($sql, $format = '', $values = [])
    {
        SearchState::$sql[] = $sql;
        return 'result';
    }

    public static function fetchAllAssoc($result)
    {
        return SearchState::$rows;
    }

    public static function fetchAssoc($result)
    {
        return ['total' => count(SearchState::$rows)];
    }
}

class User
{
    public static function getId()
    {
        return 0;
    }
}

class stdClass extends \stdClass
{
}

class ApiObject
{
    public $error;
    public $msg;
    public $response;

    public function __construct($msg = '', $error = true, $response = [])
    {
        $this->msg = $msg;
        $this->error = $error;
        $this->response = $response;
    }
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\LivesearchFixtures\SearchState;

/**
 * plugin/Livesearch/myVideos.json.php (the footer live search, no login) returns the rows of
 * Livesearch::search() as they are. Those rows come from SELECT * on search_index, which copies
 * videos.video_password (a bcrypt hash, or the plaintext of a video not re-saved since hashing).
 * search() must drop that column and keep every other field the live-search UI and the API use.
 */
class LivesearchVideoPasswordExposureTest extends TestCase
{
    const METHODS = ['search', 'API_get_search_videos'];

    public static function setUpBeforeClass(): void
    {
        $path = dirname(__DIR__, 2) . '/plugin/Livesearch/Livesearch.php';
        if (class_exists('Tests\\Security\\LivesearchFixtures\\Livesearch', false) || !is_file($path)) {
            return;
        }
        $source = file_get_contents($path);
        $methods = [];
        foreach (self::METHODS as $name) {
            $methods[] = self::extractMethod($source, $name);
        }
        eval('namespace Tests\Security\LivesearchFixtures; class Livesearch { '
            . 'static function searchTotalCount() { return count(SearchState::$rows); } '
            . implode("\n", $methods) . ' }');
    }

    private static function extractMethod($source, $name)
    {
        $match = [];
        self::assertSame(1, preg_match('/(public|private|protected|static|\s)+function\s+' . $name . '\s*\(/', $source, $match, PREG_OFFSET_CAPTURE), "method {$name} not found");
        $start = $match[0][1];
        $open = strpos($source, '{', $start);
        $depth = 0;
        $length = strlen($source);
        for ($i = $open; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($source, $start, $i - $start + 1);
                }
            }
        }
        self::fail("method {$name} has no closing brace");
    }

    private static function indexRow($id, $videoPassword)
    {
        return [
            'id' => $id,
            'users_id' => 7,
            'categories_id' => 3,
            'channelName' => 'channel' . $id,
            'title' => 'Title ' . $id,
            'description' => 'Description ' . $id,
            'category_name' => 'Category',
            'tags' => 'tag1, tag2',
            'likes' => 1,
            'dislikes' => 0,
            'duration_in_seconds' => 60,
            'status' => 'a',
            'type' => 'video',
            'filename' => 'video_' . $id,
            'only_for_paid' => 0,
            'video_password' => $videoPassword,
            'made_for_kids' => 0,
            'views_count' => 10,
            'poster_image_path' => '',
            'metadata' => '{}',
            'is_private' => 0,
            'relevance' => 1,
        ];
    }

    protected function setUp(): void
    {
        if (!is_file(dirname(__DIR__, 2) . '/plugin/Livesearch/Livesearch.php')) {
            $this->markTestSkipped('The separately distributed Livesearch plugin is not installed');
        }
        SearchState::$rows = [
            self::indexRow(1, '$2y$10$abcdefghijklmnopqrstuuJ0H6Q1z8b1lLxWQ5cGx9mYw2pQh6sJe'),
            self::indexRow(2, 'legacy-plaintext'),
            self::indexRow(3, null),
        ];
        SearchState::$sql = [];
        $_REQUEST = [];
    }

    protected function tearDown(): void
    {
        $_REQUEST = [];
    }

    public function testSearchRowsDoNotCarryTheVideoPassword(): void
    {
        $rows = \Tests\Security\LivesearchFixtures\Livesearch::search('Title');

        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('video_password', $row);
        }
        $this->assertStringNotContainsString('legacy-plaintext', json_encode($rows));
        $this->assertStringNotContainsString('$2y$10$', json_encode($rows));
    }

    public function testSearchKeepsEveryOtherFieldUnchanged(): void
    {
        $expected = SearchState::$rows;
        foreach ($expected as $key => $row) {
            unset($expected[$key]['video_password']);
        }

        $rows = \Tests\Security\LivesearchFixtures\Livesearch::search('Title');

        $this->assertSame($expected, $rows);
        // fields read by the live-search UI (plugin/Livesearch/footer.php)
        foreach (['id', 'channelName', 'category_name', 'filename', 'title'] as $field) {
            $this->assertArrayHasKey($field, $rows[0]);
        }
    }

    public function testAnonymousLiveSearchListsOnlySearchableStatuses(): void
    {
        // myVideos.json.php calls search() with the default arguments
        \Tests\Security\LivesearchFixtures\Livesearch::search('Title');

        $this->assertCount(1, SearchState::$sql);
        $this->assertStringContainsString("status IN ('a', 's')", SearchState::$sql[0]);
        $this->assertStringContainsString('FROM search_index', SearchState::$sql[0]);
    }

    public function testMyVideosEndpointOutputsTheSearchRows(): void
    {
        $endpoint = file_get_contents(dirname(__DIR__, 2) . '/plugin/Livesearch/myVideos.json.php');
        $this->assertStringContainsString('$rows = Livesearch::search($_REQUEST[\'searchPhrase\']);', $endpoint);
        $this->assertStringContainsString('die(_json_encode($rows));', $endpoint);
    }

    public function testApiSearchStillOmitsTheVideoPasswordAndKeepsItsFields(): void
    {
        $object = \Tests\Security\LivesearchFixtures\Livesearch::API_get_search_videos([
            'search' => 'Title',
            'users_id' => 0,
            'categories_id' => 0,
            'is_private' => null,
            'searchableOnly' => '',
            'rowCount' => 10,
            'current' => 1,
            'ignoreCache' => 1,
        ]);

        $this->assertCount(3, $object->response->videos);
        foreach ($object->response->videos as $video) {
            $this->assertArrayNotHasKey('video_password', $video);
            $this->assertArrayHasKey('url', $video);
            $this->assertArrayHasKey('urlEmbed', $video);
            $this->assertArrayHasKey('images', $video);
            $this->assertArrayHasKey('title', $video);
        }
    }
}
