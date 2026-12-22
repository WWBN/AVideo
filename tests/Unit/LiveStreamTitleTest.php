<?php

namespace Tests\Unit\LiveStreamTitleFixture;

use PHPUnit\Framework\TestCase;

/**
 * Individual Stream Titles: one title per simultaneous stream (users_id + live_index).
 * Runs the real LiveStreamTitle class and the real Live title methods against stubs.
 */
class Fixture
{
    /** users_id => [live_index => title] rows of live_stream_titles */
    public static $rows = [];
    public static $reads = 0;
    public static $writes = [];
    public static $enabledPlugins = [];
    /** keyExists() row */
    public static $keyRow = [];
    public static $userStatus = 'a';
    public static $userName = '';
    public static $multiple = true;
    public static $installed = true;
    public static $active = [];
    public static $failWrite = false;
}
class AVideoLog
{
    public static $ERROR = 'error';
}
class ObjectYPT
{
    public static function isTableInstalled($table) { return Fixture::$installed; }
}
class sqlDAL
{
    public static function readSql($sql, $types = '', $values = [], $refreshCache = false)
    {
        Fixture::$reads++;
        if (str_contains($sql, 'live_transmitions_history')) {
            return new \ArrayIterator(Fixture::$active);
        }
        $rows = [];
        foreach (Fixture::$rows[$values[0]] ?? [] as $index => $title) {
            $rows[] = ['live_index' => $index, 'title' => $title];
        }
        return new \ArrayIterator($rows);
    }
    public static function fetchAssoc($res)
    {
        if (!$res->valid()) {
            return false;
        }
        $row = $res->current();
        $res->next();
        return $row;
    }
    public static function close($res) {}
    public static function writeSql($sql, $types = '', $values = [])
    {
        Fixture::$writes[] = [$sql, $types, $values];
        return !Fixture::$failWrite;
    }
}
class AVideoPlugin
{
    public static function getDataObject($name) { return (object) ['allowMultipleLivesPerUser' => Fixture::$multiple]; }
    public static function isEnabledByName($name) { return !empty(Fixture::$enabledPlugins[$name]); }
}
class Playlists_schedules
{
    public static function iskeyPlayListScheduled($key) { return preg_match('/-ps-[0-9]+$/', $key) ? ['playlists_schedules' => 1] : false; }
    public static function getDynamicTitle($id) { return 'Playlist title'; }
}
class Rebroadcaster
{
    public static function isKeyARebroadcast($key) { return preg_match('/-RB-(\d+)-/', $key, $m) ? ['videos_id' => (int) $m[1]] : false; }
}
class Video
{
    public function getTitle() { return 'Original video'; }
}
class VideoPlaylistScheduler
{
    public static function keyIsAPlaylistScheduler($key) { return strpos($key, 'LIVEINDEX') !== false; }
    public static function keyIsAPlaylistLoop($key) { return preg_match('/-loop[0-9]+$/', $key) === 1; }
}
class LiveTransmition
{
    public static function keyExists($key) { return Fixture::$keyRow; }
}
class LiveTransmitionHistory
{
    public static function getTableName() { return 'live_transmitions_history'; }
    public static function getActiveLives($server, $check, $owner) {
        if ($check || $owner !== 7) { throw new \LogicException('Expected read-only owner lookup'); }
        return Fixture::$active;
    }
}
function getURL($url) { return $url; }
class User
{
    public function __construct($id) {}
    public function getStatus() { return Fixture::$userStatus; }
    public static function getNameIdentificationById($id) { return Fixture::$userName; }
}
function __($text) { return $text; }
function _error_log($message, $level = '') {}

function liveStreamTitleProductionMethod($name)
{
    $tokens = token_get_all(file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/Live.php'));
    foreach ($tokens as $index => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }
        $nameIndex = $index + 1;
        while (is_array($tokens[$nameIndex]) && $tokens[$nameIndex][0] === T_WHITESPACE) {
            $nameIndex++;
        }
        if (!is_array($tokens[$nameIndex]) || $tokens[$nameIndex][1] !== $name) {
            continue;
        }
        $method = '';
        $depth = 0;
        $started = false;
        for ($i = $index; $i < count($tokens); $i++) {
            $text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
            $method .= $text;
            if ($text === '{' || (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                $started = true;
            } elseif ($text === '}') {
                $depth--;
                if ($started && $depth === 0) {
                    return $method;
                }
            }
        }
    }
    throw new \RuntimeException("Live::{$name} not found");
}

(function () {
    $live = 'class Live {
        public static function cleanUpKey($key) { return preg_replace("/[-_].*$/", "", $key); }
        public static function getLiveServersIdRequest() { return 2; }
        public static function getLinkToLiveFromUsers_idAndLiveServer($user, $server, $index) { return "/live/$server/channel/$index"; }
        public static function getLivePosterImageRelativePath($user, $server, $ppv, $playlist, $index, $format, $schedule, $url, $resolve = true) {
            if ($resolve) { throw new \LogicException("Server selection can fetch stats"); }
            return "/image/$server/$index";
        }
        public static function getPosterThumbsImage(...$args) { return "/thumb"; }
        public static function isPrivate($key) { return false; }
        public static function isPasswordProtected($key) { return false; }
        public static ' . liveStreamTitleProductionMethod('getLiveParametersFromKey') . '
        public static ' . liveStreamTitleProductionMethod('getBroadcastTitleHTML') . '
        public static ' . liveStreamTitleProductionMethod('getTitleFromKey') . '
        public static ' . liveStreamTitleProductionMethod('getTitleTextFromKey') . '
        public static ' . liveStreamTitleProductionMethod('getTitleTextFromHTML') . '
        private static ' . liveStreamTitleProductionMethod('hasVisibleTitleText') . '
        private static ' . liveStreamTitleProductionMethod('getChannelTitleFromLiveRow') . '
    }';
    eval('namespace ' . __NAMESPACE__ . '; ' . $live);
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/Objects/LiveStreamTitle.php');
    // class_exists('Live') looks up the global class: point it at the stubs of this namespace
    $source = str_replace("class_exists('", "class_exists(__NAMESPACE__ . '\\\\", $source);
    eval('namespace ' . __NAMESPACE__ . '; ?>' . $source);
})();

class LiveStreamTitleTest extends TestCase
{
    protected function setUp(): void
    {
        Fixture::$rows = [];
        Fixture::$reads = 0;
        Fixture::$writes = [];
        Fixture::$enabledPlugins = ['PlayLists' => true, 'Rebroadcaster' => true, 'VideoPlaylistScheduler' => true];
        Fixture::$keyRow = ['key' => 'abc', 'users_id' => 7, 'title' => 'AVideo Live Showcase', 'channelName' => 'Showcase', 'stream_title_is_custom' => 0];
        Fixture::$userStatus = 'a';
        Fixture::$userName = '';
        Fixture::$multiple = Fixture::$installed = true;
        Fixture::$active = [];
        Fixture::$failWrite = false;
        LiveStreamTitle::clearRequestCache();
    }

    public function testIndexAndTitleAreNormalized(): void
    {
        $this->assertSame('4', LiveStreamTitle::normalizeIndex('4'));
        $this->assertSame('studio-b', LiveStreamTitle::normalizeIndex('studio-b</>"'));
        $this->assertSame('', LiveStreamTitle::normalizeIndex('false'));
        $this->assertSame('', LiveStreamTitle::normalizeIndex(['4']));
        $this->assertSame(100, strlen(LiveStreamTitle::normalizeIndex(str_repeat('9', 300))));

        $this->assertSame('Urban Dance Sessions', LiveStreamTitle::normalizeTitle("  Urban <b>Dance</b>\n Sessions&zwnj; "));
        $this->assertSame('', LiveStreamTitle::normalizeTitle('<i></i>   '));
        $this->assertSame(255, mb_strlen(LiveStreamTitle::normalizeTitle(str_repeat('á', 400)), 'UTF-8'));
    }

    public function testOnlyPlainUserStreamsCanHaveTheirOwnTitle(): void
    {
        $this->assertSame('4', LiveStreamTitle::getCustomizableIndexFromKey('abc-4'));
        $this->assertSame('studio', LiveStreamTitle::getCustomizableIndexFromKey('abc-studio'));
        // no index: the main stream always uses the default title
        $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc'));
        // titles that belong to another feature
        $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc-2_15'));
        $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc-ps-3'));
        $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc-RB-5-x'));
        $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc-LIVEINDEX'));
        $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc-loop2'));
    }

    public function testEachStreamGetsOnlyItsOwnTitleEscaped(): void
    {
        Fixture::$rows[7] = ['2' => 'Contemporary Dance Studio', '4' => 'Live Music & "Sessions"'];
        $this->assertSame('', LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-1'));
        $this->assertSame('Contemporary Dance Studio', LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-2'));
        $this->assertSame('Live Music &amp; &quot;Sessions&quot;', LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-4'));
        $this->assertSame('', LiveStreamTitle::getCustomTitleHTMLFromKey(8, 'abc-4'));
        // one query per user and request, whatever the number of cards
        $reads = Fixture::$reads;
        LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-3');
        LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-4');
        $this->assertSame($reads, Fixture::$reads);
    }

    public function testManagedAndAmbiguousIndexesNeverAliasAnOrdinaryStream(): void
    {
        Fixture::$enabledPlugins = [];
        foreach (['ps-3', 'RB-5-x', 'inputBroadcast-2', 'outputBroadcast-7', 'loop2', '2_hi', '2_low', '2_mid', '2_playlist', str_repeat('a', 101)] as $index) {
            $this->assertSame('', LiveStreamTitle::getCustomizableIndexFromKey('abc-' . $index), $index);
        }
        $this->assertSame('studio-b', LiveStreamTitle::getCustomizableIndexFromKey('abc-studio-b'));
    }

    public function testDisabledOrNotInstalledSkipsTitleQuery(): void
    {
        Fixture::$rows[7] = [2 => 'Custom'];
        Fixture::$multiple = false;
        $this->assertSame('', LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-2'));
        $this->assertSame('AVideo Live Showcase (2)', Live::getTitleTextFromKey('abc-2', 'Old custom title'));
        Fixture::$multiple = true;
        Fixture::$installed = false;
        $this->assertSame('', LiveStreamTitle::getCustomTitleHTMLFromKey(7, 'abc-2'));
        $this->assertSame(0, Fixture::$reads);
    }

    public function testPanelUsesReadOnlyHistoryAcrossServersAndNeverSerializesTheKey(): void
    {
        Fixture::$active = [
            ['key' => 'abc-Cam', 'live_servers_id' => 4],
            ['key' => 'abc-Cam', 'live_servers_id' => 1],
            ['key' => 'abc-cam', 'live_servers_id' => 3],
            ['key' => 'abc-Cam_hi', 'live_servers_id' => 4],
            ['key' => 'other-4', 'live_servers_id' => 4],
        ];
        Fixture::$rows[7] = ['Cam' => 'Music', 'cam' => 'Art', '5' => 'Saved', 'loop3' => 'Reserved'];
        $rows = LiveStreamTitle::getPanelStreams(7, 'abc', '6');
        $this->assertCount(4, $rows);
        $this->assertStringNotContainsString('abc', json_encode($rows));
        $items = array_column($rows, null, 'live_index');
        $this->assertSame('/live/4/channel/Cam', $items['Cam']['link']);
        $this->assertSame('/live/3/channel/cam', $items['cam']['link']);
        $this->assertSame('next', $items[6]['status']);
        $this->assertSame('offline', $items[5]['status']);
        $this->assertCount(3, LiveStreamTitle::getPanelStreams(7, 'abc', 'RB-4-x'));
    }

    public function testHistoryMatchesExactActiveKeysOnAllServersAndChecksTheWrite(): void
    {
        $this->assertSame(0, LiveStreamTitle::updateActiveHistoryTitle(7, 'abc', 'Cam', 'Offline'));
        $this->assertSame([], Fixture::$writes);
        Fixture::$active = [['id' => 12], ['id' => 13]];
        $this->assertSame(2, LiveStreamTitle::updateActiveHistoryTitle(7, 'abc', 'Cam', 'Art &amp; Music'));
        $this->assertCount(1, Fixture::$writes);
        [$sql, $types, $values] = Fixture::$writes[0];
        $this->assertStringContainsString('users_id = ? AND CAST(`key` AS BINARY) = ? AND finished IS NULL', $sql);
        $this->assertSame(['Art &amp; Music', 7, 'abc-Cam'], $values);
        Fixture::$failWrite = true;
        $this->expectException(\RuntimeException::class);
        LiveStreamTitle::updateActiveHistoryTitle(7, 'abc', 'Cam', 'Failed');
    }

    public function testCustomTitleOutranksAnOldDecoratedTitle(): void
    {
        Fixture::$keyRow['title'] = 'Music';
        Fixture::$keyRow['stream_title_is_custom'] = 1;
        $this->assertSame('Music', Live::getTitleTextFromKey('abc-4', '&zwnj;Old (4)'));
        Fixture::$keyRow['stream_title_is_custom'] = 0;
        Fixture::$keyRow['title'] = '';
        $this->assertSame('Showcase (4)', Live::getTitleTextFromKey('abc-4', '&zwnj; <small>(4)</small>'));
    }

    public function testHistoryFitsTheEscapedMaximumAfterInstallAndUpgrade(): void
    {
        $dir = dirname(__DIR__, 2) . '/plugin/Live/install/';
        $this->assertStringContainsString(trim(file_get_contents($dir . 'updateV15.4.sql')), file_get_contents($dir . 'install.sql'));
        $size = strlen(htmlspecialchars(str_repeat('"', LiveStreamTitle::MAX_TITLE_LENGTH), ENT_QUOTES, 'UTF-8'));
        foreach (['install.sql', 'updateV15.5.sql'] as $file) {
            $this->assertMatchesRegularExpression('/live_transmitions_history[^;]+title.?\s+VARCHAR\(' . $size . '\)/is', file_get_contents($dir . $file));
        }
    }

    public function testSavingAnEmptyTitleRestoresTheDefault(): void
    {
        $this->assertTrue(LiveStreamTitle::setTitle(7, '3', '  Creative <b>Movement</b> '));
        $this->assertStringStartsWith('INSERT INTO live_stream_titles', Fixture::$writes[0][0]);
        $this->assertSame([7, '3', 'Creative Movement', 'Creative Movement'], Fixture::$writes[0][2]);

        $this->assertTrue(LiveStreamTitle::setTitle(7, '3', ''));
        $this->assertStringStartsWith('DELETE FROM live_stream_titles', Fixture::$writes[1][0]);
        $this->assertSame([7, '3'], Fixture::$writes[1][2]);

        $this->assertFalse(LiveStreamTitle::setTitle(7, '', 'Main'));
        $this->assertFalse(LiveStreamTitle::setTitle(0, '3', 'Nobody'));
        $this->assertCount(2, Fixture::$writes);
    }

    public function testRebroadcastCardKeepsTheResolvedStreamTitleAndPlaylistPriority(): void
    {
        Fixture::$keyRow['title'] = 'Evening replay';
        $this->assertSame('Evening replay', Live::getTitleFromKey('abc-RB-5-x', 'Old title'));
        $this->assertSame('Playlist title', Live::getTitleFromKey('abc-RB-5-ps-3'));
    }

    public function testDefaultTitleKeepsTheNumberAndOwnTitleDoesNot(): void
    {
        $this->assertSame('AVideo Live Showcase (4)', Live::getTitleTextFromKey('abc-4', 'AVideo Live Showcase'));

        Fixture::$keyRow['title'] = 'Live Music Sessions';
        Fixture::$keyRow['stream_title_is_custom'] = 1;
        // the caller passes the default title; the stream's own title wins and gets no number
        $this->assertSame('Live Music Sessions', Live::getTitleTextFromKey('abc-4', 'AVideo Live Showcase'));
    }

    public function testStreamWithoutAnyTitleShowsTheChannelNameNeverOnlyANumber(): void
    {
        Fixture::$keyRow['title'] = '';
        $this->assertSame('Showcase (4)', Live::getTitleTextFromKey('abc-4', ''));

        Fixture::$keyRow['channelName'] = '';
        Fixture::$userName = 'Daniel';
        $this->assertSame('Daniel (2)', Live::getTitleTextFromKey('abc-2', '&zwnj;'));

        Fixture::$userName = '';
        $this->assertSame('Live', Live::getTitleTextFromKey('abc', ' '));
    }

    public function testBroadcastHistoryAndCardsUseCurrentDefaultExactlyOnce(): void
    {
        $this->assertSame('AVideo Live Showcase (4)', Live::getTitleTextFromKey('abc-4', 'Old (4)'));
        // history, recordings, API and restream keep the default title as before (no index): every
        // single-stream user publishes on <key>-1, so a suffix would turn "Show on <date>" into "Show (1) on <date>"
        $this->assertSame('AVideo Live Showcase', Live::getBroadcastTitleHTML('abc-1', Fixture::$keyRow));
        $this->assertSame('AVideo Live Showcase', Live::getBroadcastTitleHTML('abc-4', Fixture::$keyRow));
        Fixture::$keyRow['title'] = '&nbsp;';
        $this->assertSame('Showcase', Live::getBroadcastTitleHTML('abc-4', Fixture::$keyRow));
        $this->assertSame('Showcase (4)', Live::getTitleTextFromKey('abc-4'));
        $this->assertSame('', LiveStreamTitle::normalizeTitle("\u{200B}"));
        Fixture::$keyRow['title'] = 'A &amp; B';
        Fixture::$keyRow['stream_title_is_custom'] = 1;
        $this->assertSame('A &amp; B', Live::getBroadcastTitleHTML('abc-4', Fixture::$keyRow));
        Fixture::$keyRow['stream_title_is_custom'] = 0;
        $this->assertSame('A &amp; B', Live::getBroadcastTitleHTML('abc-ps-4', Fixture::$keyRow));
        Fixture::$keyRow['scheduled'] = 1;
        $this->assertSame('A &amp; B', Live::getBroadcastTitleHTML('abc-4', Fixture::$keyRow));
    }

    public function testPublishAndCardTemplatesPreserveTheStreamAndLiteralTitle(): void
    {
        $root = dirname(__DIR__, 2) . '/plugin/Live/';
        $publish = file_get_contents($root . 'on_publish.php');
        $this->assertStringContainsString('LiveTransmition::keyExists($publishedKey)', $publish);
        $this->assertStringContainsString('$lth->setKey($publishedKey)', $publish);
        $this->assertSame(2, substr_count($publish, 'Live::getBroadcastTitleHTML('));
        $source = file_get_contents($root . 'Live.php');
        $this->assertStringContainsString('strtr($global[\'getLiveApplicationModelArray\']', $source);
        $this->assertSame(2, substr_count($source, 'self::getBroadcastTitleHTML($key, $lt)'), 'reconciliation and media metadata');
        $this->assertStringContainsString('self::getBroadcastTitleHTML($key, $lt)', $source);
        $this->assertStringContainsString('Live::getBroadcastTitleHTML(', file_get_contents($root . '../API/API.php'));
    }

    public function testCaseSensitiveReconnectionsAndRecordingLookup(): void
    {
        $history = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/Objects/LiveTransmitionHistory.php');
        $this->assertStringContainsString('ORDER BY (CAST(lth.`key` AS BINARY) = ?)', $history);
        $this->assertStringContainsString('CAST(`key` AS BINARY) = ?', $history);
    }

    public function testLivePageAndSocialMetadataKeepLiteralTextAndRequestedIndex(): void
    {
        Fixture::$keyRow['title'] = 'R&amp;D &quot;Now&quot;';
        Fixture::$keyRow['stream_title_is_custom'] = 1;
        $this->assertSame('R&D "Now"', Live::getTitleTextFromKey('abc-4'));
        $root = dirname(__DIR__, 2);
        $page = file_get_contents($root . '/plugin/Live/view/modeYoutubeLive.php');
        $this->assertStringNotContainsString('$livePageTitle = getSEOTitle(', $page);
        $this->assertStringNotContainsString('title_liveKey_', $page);
        $this->assertStringContainsString('htmlspecialchars($livePageTitle, ENT_QUOTES', $page);
        $og = file_get_contents($root . '/objects/functionsOpenGraph.php');
        $this->assertStringContainsString('htmlspecialchars($title, ENT_QUOTES', $og);
        $social = file_get_contents($root . '/view/include/social.php');
        $this->assertStringContainsString('Live::getTitleTextFromKey($live[\'key\']', $social);
        $this->assertStringNotContainsString('$livet[\'live_index\']', $social);
    }

    public function testPlayerPageUsesTheStreamOfTheRequestedIndex(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/view/modeYoutubeLive.php');
        $this->assertStringContainsString('$playerLiveKey = setLiveKey($livet[\'key\'], Live::getLiveServersIdRequest(), @$_REQUEST[\'live_index\']);', $source);
        $this->assertStringContainsString('Live::getTitleFromKey($playerStreamKey, $livet[\'title\'])', $source);
        $this->assertStringContainsString('Live::getDescriptionFromKey($playerStreamKey, $livet[\'description\'])', $source);
        // key_with_index is the latest history row of the user: another stream when several are live
        $this->assertStringNotContainsString('getTitleFromKey($livet[\'key_with_index\']', $source);
        $this->assertStringNotContainsString('getLiveControls($livet[\'key_with_index\']', $source);
    }
}
