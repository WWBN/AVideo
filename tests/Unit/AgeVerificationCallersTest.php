<?php

namespace Tests\Unit\AgeVerificationCallers;

use PHPUnit\Framework\TestCase;

class State
{
    public static $enabled = false;
    public static $suffix = '';
    public static $user = 0;
    public static $include = false;
    public static $installed = false;
}
class AgeVerification
{
    const API_PARAMETER_IGNORE = 'ignoreAgeVerification';
    public static function setIncludeRestrictedInListings($include) { State::$include = $include; }
    public static function isInstalled() { return State::$installed; }
    public static function isEnabled() { return State::$enabled; }
    public static function getCacheKeySuffix($forImages = false) { return State::$suffix . ($forImages && State::$suffix !== '' ? '_images' : ''); }
    public static function getVideosSQLFilter($alias) { return State::$enabled ? " AND {$alias}categories_id NOT IN (2) " : ''; }
}
class User
{
    public static function getId() { return State::$user; }
}
class Permissions
{
    public static $moderator = false;
    public static function canModerateVideos() { return self::$moderator; }
}
class CacheHandler {}
class Video { public static function getFeedFilterCacheKey() { return 'filters'; } }
function getRequestUniqueString() { return State::$suffix; }
function getVideoListVisibilityCacheKey() { return 'visibility'; }

$source = file_get_contents(dirname(__DIR__, 2) . '/objects/Object.php');
$start = strpos($source, 'class VideosListCacheHandler');
$end = strpos($source, 'class VideoCacheHandler', $start);
eval('namespace ' . __NAMESPACE__ . '; ' . substr($source, $start, $end - $start));

$source = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/API.php');
$start = strpos($source, '    public function get($parameters)');
$end = strpos($source, '    private function startResponseObject', $start);
eval('namespace ' . __NAMESPACE__ . '; class API { ' . substr($source, $start, $end - $start) . ' public function get_api_probe($parameters) { return State::$include; } }');

$source = file_get_contents(dirname(__DIR__, 2) . '/objects/category.php');
$start = strpos($source, '        $this->nextVideoOrder = intval($this->nextVideoOrder);');
$end = strpos($source, '        $insert_row = sqlDAL::writeSql', $start);
eval('namespace ' . __NAMESPACE__ . '; class CategoryWrite {
    public $nextVideoOrder = 0, $parentId = 0, $id = 0, $name = "Category", $clean_name = "category", $description = "Description";
    public function getIconClass() { return "fa fa-folder"; }
    public function getUsers_id() { return 9; }
    public function getSuggested() { return 1; }
    public function getPrivate() { return 0; }
    public function getAllow_download() { return 1; }
    public function getOrder() { return 5; }
    public function getAge_restricted() { return 1; }
    public function build() { ' . substr($source, $start, $end - $start) . ' return [$sql, $format, $values]; }
}');

class AgeVerificationCallersTest extends TestCase
{
    protected function setUp(): void
    {
        State::$enabled = false;
        State::$suffix = '';
        State::$user = 0;
        $_REQUEST = [];
        $_GET = [];
    }

    private function cacheSuffix()
    {
        $method = new \ReflectionMethod(VideosListCacheHandler::class, 'getCacheSufix');
        return $method->invoke(new VideosListCacheHandler());
    }

    public function testDisabledVideoCacheKeyMatchesThePreFeatureContract()
    {
        $expected = ['users_id' => 0, 'requestUniqueString' => '', 'listingVisibility' => 'visibility',
            'tagFormatVersion' => 2, 'videoPasswordFormatVersion' => 1, 'liveUserFieldsFormatVersion' => 1,
            'nextVideoFormatVersion' => 1, 'bearerSecretFormatVersion' => 1, 'videoMenuURLFormatVersion' => 1,
            'commentsWatchGateFormatVersion' => 1];
        foreach (['noRelated', 'APIName', 'catName', 'rowCount', 'APISecret', 'sort', 'search', 'searchPhrase',
            'current', 'tags_id', 'channelName', 'videoType', 'is_serie', 'user', 'videos_id', 'clean_title',
            'video_password', 'playlist', 'playlist_id', 'created', 'minViews', 'id', 'doNotShowCatChilds', 'doNotShowCats'] as $key) {
            $expected[$key] = null;
        }
        $this->assertSame(md5(json_encode($expected)), $this->cacheSuffix());
        State::$enabled = true;
        $this->assertNotSame(md5(json_encode($expected)), $this->cacheSuffix());
    }

    private function outputCacheName($file, $startText, $endText, $variable)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
        $start = strpos($source, $startText);
        $end = strpos($source, $endText, $start);
        $code = substr($source, $start, $end - $start);
        return eval('namespace ' . __NAMESPACE__ . '; ' . $code . ' return $' . $variable . ';');
    }

    public function testFeedCacheSeparatesAgeAndOwnerWithoutChangingDisabledKeys()
    {
        $name = function () { return $this->outputCacheName('feed/index.php', '$cacheName = "feedCache"', '$rows = ObjectYPT::getCache', 'cacheName'); };
        $this->assertSame('feedCache' . md5(json_encode([])) . '_visibility_filters', $name());
        State::$enabled = true;
        State::$suffix = '_avrequired';
        $required = $name();
        State::$suffix = '_avverified';
        $this->assertNotSame($required, $name());
        State::$suffix = '_avrequired';
        State::$user = 9;
        $this->assertNotSame($required, $name());
    }

    public function testSitemapCacheSeparatesAgeAndOwnerWithoutChangingDisabledKeys()
    {
        $name = function () { return $this->outputCacheName('view/sitemap.xml.php', '$name = "sitemap.xml."', '$lifetime =', 'name'); };
        $this->assertSame('sitemap.xml.' . md5(json_encode([])), $name());
        State::$enabled = true;
        State::$suffix = '_avrequired';
        $required = $name();
        State::$suffix = '_avverified';
        $this->assertNotSame($required, $name());
        State::$suffix = '_avrequired';
        State::$user = 9;
        $this->assertNotSame($required, $name());
    }

    public function testApiParsesTheFlagOnEveryGetAndResetsIt()
    {
        $api = new API();
        foreach ([true, 1, '1', 'true'] as $value) {
            $this->assertTrue($api->get(['APIName' => 'probe', 'ignoreAgeVerification' => $value]));
            $this->assertFalse($api->get(['APIName' => 'probe']));
        }
        foreach ([false, 0, '0', 'false', [], ['1']] as $value) {
            $this->assertFalse($api->get(['APIName' => 'probe', 'ignoreAgeVerification' => $value]));
        }
    }

    public function testPlaylistQueryAppliesAgeFilterBeforeItsCacheIsRead()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/playlist.php');
        $start = strpos($source, 'public static function getVideosFromPlaylist(');
        $start = strpos($source, '$sql =', $start);
        $end = strpos($source, 'cleanSearchVar();', $start);
        $query = substr($source, $start, $end - $start);
        $read = function () use ($query) { return eval('namespace ' . __NAMESPACE__ . '; ' . $query . ' return $sql;'); };
        $this->assertStringNotContainsString('categories_id', $read());
        State::$enabled = true;
        $this->assertStringContainsString('v.categories_id NOT IN (2)', $read());
    }

    public function testAllPlaylistImageCachesUseTheViewerAndResponseContext()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/playlist.php');
        $sql = 'playlist fixture query';
        $row = ['id' => 12];
        $playlists_id = 3;
        foreach ([
            ['$suffix = \'getVideosFromPlaylist_v2_\'', 'suffix', 'getVideosFromPlaylist_v2_' . md5($sql)],
            ['$suffixVideo = "Video_v2_', 'suffixVideo', 'Video_v2_12'],
            ['$cacheName = "getRandomImageFromPlayList_', 'cacheName', 'getRandomImageFromPlayList_3'],
        ] as [$prefix, $variable, $legacy]) {
            $start = strpos($source, $prefix);
            $this->assertNotFalse($start);
            $statement = substr($source, $start, strpos($source, ';', $start) - $start + 1);
            State::$suffix = '';
            $this->assertSame($legacy, eval('namespace ' . __NAMESPACE__ . '; ' . $statement . ' return $' . $variable . ';'));
            State::$suffix = '_avrequired';
            $this->assertSame($legacy . '_avrequired_images', eval('namespace ' . __NAMESPACE__ . '; ' . $statement . ' return $' . $variable . ';'));
        }
    }

    public function testCategoryWriteBindingsMatchBeforeAndAfterMigration()
    {
        foreach ([false, true] as $installed) {
            State::$installed = $installed;
            foreach ([0, 7] as $id) {
                $category = new CategoryWrite();
                $category->id = $id;
                [$sql, $format, $values] = $category->build();
                $this->assertSame(substr_count($sql, '?'), strlen($format));
                $this->assertSame(count($values), strlen($format));
                $this->assertSame($installed, strpos($sql, 'age_restricted') !== false);
                if ($id) {
                    $this->assertSame(7, end($values));
                    if ($installed) { $this->assertSame(1, $values[count($values) - 2]); }
                } elseif ($installed) {
                    $this->assertSame(1, end($values));
                }
            }
        }
    }

    public function testCategorySaveKeepsTheStoredFlagWhenTheClientDoesNotSendIt()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/categoryAddNew.json.php');
        $start = strpos($source, '$objCat->setAllow_download(');
        $end = strpos($source, '$objCat->setOrder(', $start);
        $code = substr($source, $start, $end - $start);
        $apply = function (array $post) use ($code) {
            $_POST = $post + ['allow_download' => 1];
            $objCat = new class {
                public $age_restricted = 1;
                public function setAllow_download($value) {}
                public function setAge_restricted($value) { $this->age_restricted = empty($value) ? 0 : 1; }
            };
            eval($code);
            return $objCat->age_restricted;
        };
        $this->assertSame(1, $apply([]));
        $this->assertSame(0, $apply(['age_restricted' => '0']));
        $this->assertSame(1, $apply(['age_restricted' => '1']));
        $_POST = [];
    }

    public function testManagementListsKeepAgeRestrictedVideosForModerators()
    {
        $sites = [
            'objects/videos.json.php' => '$showUnlisted = false;',
            'objects/videos.txt.php' => 'if(!User::isLogged())',
        ];
        foreach ($sites as $file => $endMarker) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
            $start = strpos($source, '$showOnlyLoggedUserVideos = true;');
            $end = strpos($source, $endMarker, $start);
            $this->assertNotFalse($start, $file);
            $this->assertNotFalse($end, $file);
            $code = substr($source, $start, $end - $start);
            foreach ([false, true] as $moderator) {
                Permissions::$moderator = $moderator;
                State::$include = false;
                eval('namespace ' . __NAMESPACE__ . '; ' . $code);
                $this->assertSame($moderator, State::$include, "{$file} moderator=" . var_export($moderator, true));
                $this->assertSame(!$moderator, $showOnlyLoggedUserVideos, $file);
            }
        }
        Permissions::$moderator = false;
        State::$include = false;
    }

    public function testAgeGateRunsBeforeOtherPluginsCanRedirect()
    {
        $sites = [
            'view/modeYoutube.php' => ['AgeVerification::requireForVideo($videos_id);', "AVideoPlugin::getModeYouTube(\$videos_id);\r\n// Check a different"],
            'view/videoEmbeded.php' => ["AgeVerification::requireForVideo(\$video['id']);", "AVideoPlugin::getEmbed(\$video['id']);"],
            'plugin/Live/view/modeYoutubeLive.php' => ['AgeVerification::requireForLive($user_id);', 'AVideoPlugin::getModeYouTubeLive($user_id);'],
            'plugin/Live/view/videoEmbeded.php' => ['AgeVerification::requireForLive($user_id);', 'AVideoPlugin::getModeYouTubeLive($user_id);'],
            'plugin/Live/view/videoEmbededV2.php' => ['AgeVerification::requireForLive($user_id);', 'AVideoPlugin::getModeYouTubeLive($user_id);'],
        ];
        foreach ($sites as $file => [$gate, $hook]) {
            $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/' . $file));
            $hook = str_replace("\r\n", "\n", $hook);
            $hookAt = strpos($source, $hook);
            $this->assertNotFalse($hookAt, $file);
            $gateAt = strrpos(substr($source, 0, $hookAt), $gate);
            $this->assertNotFalse($gateAt, "{$file}: the age gate must run before the plugin hook loop");
            $between = substr($source, $gateAt + strlen($gate), $hookAt - $gateAt - strlen($gate));
            $this->assertStringNotContainsString('AVideoPlugin::', $between, $file);
        }
    }

    public function testInitialFocusUsesTheActiveStateBeforeStylesArrive()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/js/ageVerification.js');
        $start = strpos($source, '    function focusCard(');
        $this->assertNotFalse($start);
        $end = strpos($source, '    function showDenied(', $start);
        $script = substr($source, $start, $end - $start);
        $file = tempnam(sys_get_temp_dir(), 'age-focus-') . '.cjs';
        $code = 'const assert = require("node:assert/strict"); let focused;'
            . $script
            // Both states appear visible until the asynchronous stylesheet arrives.
            . 'function card(denied) { return {hasClass: () => denied, find: state => ({find: () => ({'
            . 'filter() {return this;}, first() {return this;}, trigger() {focused = state;}'
            . '})})}; }'
            . 'focusCard(card(true)); assert.equal(focused, ".avideoAgeGate-state-denied");'
            . 'focusCard(card(false)); assert.equal(focused, ".avideoAgeGate-state-ask");';
        file_put_contents($file, $code);
        try {
            $process = proc_open(['node', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $this->assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $output . $errors);
        } finally {
            unlink($file);
            unlink(substr($file, 0, -4));
        }
    }

    public function testMetadataSaveWaitsForDelayedCroppersAndStopsAfterClosing()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/managerCategories_body.php');
        $start = strpos($source, 'setTimeout(function exportImagesWhenReady()');
        $this->assertNotFalse($start);
        $end = strpos($source, '}, 1000);', $start) + strlen('}, 1000);');
        $croppie1 = ['id' => 'fixturePhoto', 'getCroppieFunction' => 'exported++;'];
        $croppie2 = ['id' => 'fixtureBackground'];
        ob_start();
        eval('?>' . substr($source, $start, $end - $start));
        $script = ob_get_clean();
        $file = tempnam(sys_get_temp_dir(), 'age-cropper-') . '.cjs';
        $code = 'const assert = require("node:assert/strict"); let queue = [], ready = false, open = true, exported = 0;'
            . 'function setTimeout(fn) { queue.push(fn); }'
            . 'function $(selector) { return {hasClass: () => open, data: () => ready}; }'
            . $script
            . 'const run = queue.shift(); run(); assert.equal(exported, 0); assert.equal(queue.length, 1);'
            . 'ready = true; queue.shift()(); assert.equal(exported, 1);'
            . 'ready = false; open = false; run(); assert.equal(queue.length, 0); assert.equal(exported, 1);';
        file_put_contents($file, $code);
        try {
            $process = proc_open(['node', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $this->assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $output . $errors);
        } finally {
            unlink($file);
            unlink(substr($file, 0, -4));
        }
    }
}
