<?php

namespace Tests\GalleryDiscovery;

use PHPUnit\Framework\TestCase;

function getSearchVar()
{
    return $_REQUEST['search'] ?? '';
}

function isInfiniteScroll()
{
    return !empty($_GET['isInfiniteScroll']);
}

class Video
{
    const SORT_TYPE_VIEWABLENOTUNLISTED = 'catalog';
    public static $catalog = [];
    public static $requested = [];

    public static function getAllVideos($status, $logged = false, $ignoreGroup = false, $ids = [])
    {
        TestCase::assertSame(self::SORT_TYPE_VIEWABLENOTUNLISTED, $status);
        TestCase::assertFalse($ignoreGroup);
        if ($ids) {
            self::$requested = $ids;
            return self::$catalog;
        }
        return [];
    }

    public static function getViewableStatus($showUnlisted)
    {
        return ['a'];
    }
}

class User
{
    public static $id = 0;

    public static function getId()
    {
        return self::$id;
    }

    public static function isLogged()
    {
        return self::$id > 0;
    }
}

class sqlDAL
{
    public static $visits;

    public static function readSql($sql, $types, $values)
    {
        TestCase::assertSame([42], $values);
        TestCase::assertStringContainsString('ORDER BY id DESC LIMIT 100', $sql);
        return true;
    }

    public static function fetchAssoc($result)
    {
        return array_shift(self::$visits);
    }

    public static function close($result)
    {
        TestCase::assertSame([], self::$visits);
    }
}

class GalleryDiscoveryTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // Load production helpers in this fixture's isolated namespace.
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Gallery/discovery.php');
        eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, 5));
    }

    private function video($id, $channel = 2, $category = 4, $status = 'a')
    {
        return [
            'id' => $id, 'users_id' => $channel, 'categories_id' => $category,
            'status' => $status, 'duration_in_seconds' => 100
        ];
    }

    public function testInitialLayoutAssetsAreNotDeferred()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Layout/Layout.php');
        self::assertSame(1, preg_match('/static \\$criticalCSS = array\\((.*?)^\\s*\\);/ms', $source, $matches));
        foreach (['view/css/auth.css', 'view/css/directory.css', 'view/css/ageVerification.css',
                  'plugin/PlayLists/style.css', 'plugin/Gallery/view/discovery.css', 'plugin/YouPHPFlix2/view/css/style.css'] as $asset) {
            self::assertStringContainsString("'" . $asset . "'", $matches[1]);
        }
    }

    public function testGuestDoesNotReadHistory()
    {
        self::assertSame([], galleryPersonalRows((object) []));
    }

    public function testLatestVisitWinsBeforeLimitingAndCatalogFiltering()
    {
        $original = [$_REQUEST, $_GET, $_POST];
        try {
            User::$id = 42;
            $_REQUEST = $_GET = $_POST = ['sort' => ['title' => 'ASC'], 'current' => 3];
            $before = [$_REQUEST, $_GET, $_POST];
            sqlDAL::$visits = [];
            self::assertSame([], galleryPersonalRows((object) []));
            sqlDAL::$visits = [['videos_id' => 1, 'lastVideoTime' => 0]];
            foreach (range(1, 30) as $id) {
                sqlDAL::$visits[] = ['videos_id' => $id, 'lastVideoTime' => 20];
            }
            Video::$catalog = [$this->video(5), $this->video(2), $this->video(3, 2, 4, 'u')];
            $rows = galleryPersonalRows((object) ['ForYou' => true]);
            self::assertSame(range(2, 25), Video::$requested);
            self::assertSame([2, 5], array_column($rows['ContinueWatching'], 'id'));
            self::assertSame($before, [$_REQUEST, $_GET, $_POST]);
        } finally {
            User::$id = 0;
            Video::$catalog = Video::$requested = [];
            [$_REQUEST, $_GET, $_POST] = $original;
        }
    }

    public function testResumeUsesPlayerCutoffAndLatestPosition()
    {
        $history = [$this->video(1), $this->video(2), $this->video(3), $this->video(4), $this->video(5, 2, 4, 'u')];
        $rows = galleryRankRows($history, [1 => 94, 2 => 95, 3 => 0, 4 => 120, 5 => 50], []);
        self::assertSame([1], array_column($rows['ContinueWatching'], 'id'));
        self::assertSame([], $rows['ForYou']);
    }

    public function testBothLayoutsOnlyOfferPersonalRowsOnHome()
    {
        global $global;
        $original = [$_GET, $_REQUEST, $global];
        try {
            $_GET = $_REQUEST = $global = [];
            self::assertTrue(galleryIsDiscoveryHome());
            $_GET = $_REQUEST = ['search' => '0'];
            self::assertFalse(galleryIsDiscoveryHome());
            foreach (['search', 'catName', 'showOnly', 'tags_id', 'page', 'isInfiniteScroll'] as $filter) {
                $_GET = $_REQUEST = [$filter => '2'];
                self::assertFalse(galleryIsDiscoveryHome(), $filter);
            }
            $_GET = $_REQUEST = [];
            $global['isChannel'] = true;
            self::assertFalse(galleryIsDiscoveryHome());
        } finally {
            [$_GET, $_REQUEST, $global] = $original;
        }
    }

    public function testSearchForZeroHidesTheShowcaseLikeAnyOtherSearch()
    {
        // The title and galleryIsDiscoveryHome() treat "0" as a search; empty($_GET['search']) would still show
        // the live player and the featured videos above its results.
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Gallery/view/mainArea.php');
        self::assertStringNotContainsString("empty(\$_GET['search'])", $source);
        self::assertSame(2, substr_count($source, "if (getSearchVar() === '' && !isInfiniteScroll()) {"));
    }

    public function testResumeFollowsVisitOrderEvenWhenCatalogReturnsDifferentOrder()
    {
        $rows = galleryRankRows([$this->video(2), $this->video(1)], [1 => 20, 7 => 60, 2 => 33], []);
        self::assertSame([1, 2], array_column($rows['ContinueWatching'], 'id'));
        self::assertSame(['ContinueWatching' => [], 'ForYou' => []], galleryRankRows([], [], []));
    }

    public function testRecommendationsRespectHistoryAndStableTies()
    {
        $history = [$this->video(1), $this->video(2, 3)];
        $candidates = [
            $this->video(1), $this->video(3, 9, 8), $this->video(4, 9),
            $this->video(5), $this->video(6, 3), $this->video(5), $this->video(7, 3, 7)
        ];
        $rows = galleryRankRows($history, [1 => 99, 2 => 60], $candidates);
        self::assertSame([2], array_column($rows['ContinueWatching'], 'id'));
        self::assertSame([5, 6, 4, 7], array_column($rows['ForYou'], 'id'));
        self::assertSame([], galleryRankRows([], [], $candidates)['ForYou']);
    }
}
