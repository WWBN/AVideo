<?php

namespace Tests\Security\PlayListsTvBodyShowOnTVFixtures;

class TvState
{
    public static $showTVFeatures = true;
    // playlists_id => show_on_tv
    public static $showOnTV = [];
    public static $channels = [];
    public static $sources = [];
    public static $owners = [];
}

class AVideoPlugin
{
    public static function getObjectData($name) { return (object) ['showTVFeatures' => TvState::$showTVFeatures]; }
}

// No canSee()/status methods on purpose (see the PlayLists::showOnTV() comment).
class PlayList
{
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function getShowOnTV() { return (int) (TvState::$showOnTV[$this->id] ?? 0); }
    public function getUsers_id() { return TvState::$owners[$this->id]; }
}

class LiveTransmitionHistory
{
    public static function getLatestFromUser($id) { return ['key' => 'unrelatedLive', 'live_servers_id' => 1]; }
}

class PlayListsDependencies
{
    public static function getSiteEPGs() { return TvState::$channels; }
    public static function getLinkToM3U8($playlists_id, $key, $live_servers_id)
    {
        TvState::$sources[] = $playlists_id;
        return "https://live.test/live/{$key}_{$playlists_id}/index.m3u8";
    }
    public static function getLivePosterImage($playlists_id) { return "https://site.test/image{$playlists_id}.jpg"; }
    public static function getNameOrSerieTitle($playlists_id) { return "Program {$playlists_id}."; }
}

$tvBodyExtract = function ($signature) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/PlayLists.php');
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
eval('namespace ' . __NAMESPACE__ . '; class PlayLists extends PlayListsDependencies { '
    . $tvBodyExtract('static function getUserEPG(')
    . $tvBodyExtract('static function getPlayListEPG(')
    . $tvBodyExtract('static function getPlaylistLiveKey(')
    . $tvBodyExtract('static function getPlaylistLiveServersID(')
    . $tvBodyExtract('static function getM3U8File(')
    . $tvBodyExtract('static function isPlaylistLive(')
    . $tvBodyExtract('static function getLiveImage(')
    . $tvBodyExtract('static function showTVFeatures()')
    . $tvBodyExtract('static function showOnTV($playlists_id)') . ' }');
unset($tvBodyExtract);

/** Runs the whole real tv_body.php; returns its HTML and the $itemsPerRow that tv.php reads after including it. */
function renderTvBody()
{
    $global = ['systemRootPath' => 'unused, only skips the configuration.php include'];
    $itemsPerRow = null;
    $previousLive = $GLOBALS['isPlaylistLive'] ?? null;
    $GLOBALS['isPlaylistLive'] = [];
    ob_start();
    try {
        eval('namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents(dirname(__DIR__, 2) . '/plugin/PlayLists/tv_body.php'));
    } finally {
        $html = ob_get_clean();
        if ($previousLive === null) {
            unset($GLOBALS['isPlaylistLive']);
        } else {
            $GLOBALS['isPlaylistLive'] = $previousLive;
        }
    }
    return [$html, $itemsPerRow];
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\PlayListsTvBodyShowOnTVFixtures\TvState;
use function Tests\Security\PlayListsTvBodyShowOnTVFixtures\renderTvBody;

/**
 * GHSA-753w-q5gp-9h4r: tv_body.php printed every playlist of the site EPG, including the m3u8 URL that contains the
 * live key, without the PlayLists::showOnTV() filter that the other public TV feeds apply.
 */
class PlayListsTvBodyShowOnTVTest extends TestCase
{
    protected function setUp(): void
    {
        TvState::$owners = TvState::$sources = [];
        TvState::$showTVFeatures = true;
        TvState::$showOnTV = [];
        TvState::$channels = ['generated' => 1];
    }

    private function addChannel($users_id, array $playlists)
    {
        $channel = ['name' => "Channel {$users_id}.", 'icon' => "https://site.test/icon{$users_id}.jpg", 'playlists' => []];
        foreach ($playlists as $playlists_id => $showOnTV) {
            TvState::$showOnTV[$playlists_id] = $showOnTV;
            TvState::$owners[$playlists_id] = $users_id;
            $channel['playlists'][$playlists_id] = [
                'playlists_id' => $playlists_id,
                'playlist_id' => $playlists_id,
                // The Encoder uses the same broadcaster key for multiple playlists.
                'key' => "channelKey{$users_id}",
                'live_servers_id' => 1,
                'isPIDRunning' => true,
                'embedlink' => "https://site.test/embed{$playlists_id}/",
                'link' => "https://site.test/link{$playlists_id}/",
            ];
        }
        TvState::$channels[$users_id] = $channel;
    }

    private function xpath($html)
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $document->loadHTML('<html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($document);
    }

    private function attributes($xpath, $query)
    {
        $values = [];
        foreach ($xpath->query($query) as $attribute) {
            $values[] = $attribute->nodeValue;
        }
        return $values;
    }

    public function testPrintsOnlyThePlaylistsMarkedToShowOnTV()
    {
        $this->addChannel(1, [101 => 0, 102 => 1]);
        list($html) = renderTvBody();

        foreach (['channelKey1_101', 'embed101', 'link101', 'image101', 'Program 101.'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
        $xpath = $this->xpath($html);
        $this->assertSame(['https://live.test/live/channelKey1_102/index.m3u8'], $this->attributes($xpath, '//a/@source'));
        $this->assertSame(['https://site.test/embed102/'], $this->attributes($xpath, '//a/@href'));
        $this->assertSame(['https://site.test/link102/'], $this->attributes($xpath, '//a/@link'));
        $this->assertSame([102], TvState::$sources);
        $this->assertSame(['https://site.test/image102.jpg'], $this->attributes($xpath, '//a/img/@src'));
        $this->assertSame(['https://site.test/image102.jpg'], $this->attributes($xpath, '//a/img/@originalsrc'));
        $this->assertSame(1, $xpath->query('//a[contains(@class, "playListIsLive")]')->length);
        $this->assertStringContainsString('Program 102.', $html);
        $this->assertStringContainsString('Channel 1.', $html);
    }

    public function testMissingKeyDoesNotLookUpAnotherOwnersLastLive()
    {
        $this->addChannel(1, [101 => 1]);
        unset(TvState::$channels[1]['playlists'][101]['key']);
        // The local owner changed since the Encoder wrote the schedule.
        TvState::$owners[101] = 2;
        $previousGlobal = $GLOBALS['global'] ?? null;
        try {
            $GLOBALS['global'] = ['webSiteRootURL' => 'https://site.test/'];
            list($html) = renderTvBody();
        } finally {
            $GLOBALS['global'] = $previousGlobal;
        }
        $this->assertSame([''], $this->attributes($this->xpath($html), '//a/@source'));
        $this->assertSame([], TvState::$sources);
    }

    public function testChannelWithoutPlaylistsOnTVHasNoHeader()
    {
        $this->addChannel(1, [101 => 0]);
        $this->addChannel(2, [201 => 1]);
        list($html) = renderTvBody();

        $this->assertStringNotContainsString('Channel 1.', $html);
        $this->assertStringNotContainsString('icon1.jpg', $html);
        $this->assertStringNotContainsString('channelKey1', $html);
        $this->assertSame([201], TvState::$sources);
        $this->assertStringContainsString('Channel 2.', $html);
        $this->assertSame(1, $this->xpath($html)->query('//div[@class="row"]')->length);
    }

    public function testNothingIsPrintedWhenTheTVFeaturesAreOff()
    {
        TvState::$showTVFeatures = false;
        $this->addChannel(1, [101 => 1]);
        list($html, $itemsPerRow) = renderTvBody();

        $this->assertStringNotContainsString('channelKey1', $html);
        $this->assertStringNotContainsString('Channel 1.', $html);
        $this->assertSame([], TvState::$sources);
        $this->assertSame(0, $this->xpath($html)->query('//a | //h3 | //div[@class="row"]')->length);
        // tv.php prints $itemsPerRow inside its script after including this file
        $this->assertSame(6, $itemsPerRow);
    }

    public function testEmptyEpgPrintsNoChannelAndKeepsItemsPerRow()
    {
        TvState::$channels = [];
        list($html, $itemsPerRow) = renderTvBody();
        $this->assertSame(6, $itemsPerRow);
        $this->assertSame(0, $this->xpath($html)->query('//a | //h3 | //div[@class="row"]')->length);
        $this->assertSame([], TvState::$sources);
    }

    public function testNumberingAndRowsCountOnlyPrintedPlaylists()
    {
        $this->addChannel(1, [101 => 0, 102 => 1, 103 => 1, 104 => 0, 105 => 1, 106 => 1, 107 => 1, 108 => 1, 109 => 1]);
        $this->addChannel(2, [201 => 0, 202 => 1]);
        list($html) = renderTvBody();
        $xpath = $this->xpath($html);

        $this->assertSame(['1', '2', '3', '4', '5', '6', '7', '8'], $this->attributes($xpath, '//div[@channelnumber]/@tabindex'));
        $this->assertSame(['1', '2', '3', '4', '5', '6', '7', '1'], $this->attributes($xpath, '//div/@channelnumber'));
        $this->assertSame(['0', '1', '2', '3', '4', '5', '0', '0'], $this->attributes($xpath, '//div/@tabindexcol'));
        $clearfix = $xpath->query('//div[@class="clearfix"]');
        $this->assertSame(1, $clearfix->length);
        // tv.php refreshes the content of this element, so every row must be inside it and the HTML balanced
        $this->assertSame(2, $xpath->query('//div[@id="tvChannels"]/div[@class="row"]')->length);
        $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
        $this->assertSame(6, $xpath->query('preceding-sibling::div[contains(@class, "videoLinkCol")]', $clearfix->item(0))->length);
    }
}
