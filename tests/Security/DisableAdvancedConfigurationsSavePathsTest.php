<?php

namespace Tests\Security\DisableAdvancedConfigurationsSavePaths;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class Fixture
{
    public static $name;
    public static $stored;
    public static $saved;
    public static $writes;
    public static $uuid;
    public static $runtimeReads;
    public static $adsSaved;
    public static $binaryUuid;
}

class EndpointStopped extends RuntimeException {}
function header($value) {}
function __($value) { return $value; }
function forbidIfIsUntrustedRequest($label) {}
function isGlobalTokenValid() { return true; }
function forbiddenPage($message, $log = false) { throw new EndpointStopped($message); }
function _json_decode($value) { return json_decode($value); }

class User
{
    public static function isAdmin() { return true; }
}

class AVideoLog
{
    public static $SECURITY = 'security';
    public static $ERROR = 'error';
}

class Plugin
{
    public $pluginversion = '1.0';
    public function __construct($id = 0) {}
    public function getName() { return Fixture::$name; }
    public function getUuid() { return Fixture::$uuid; }
    public function getObject_data() { return Fixture::$stored; }
    public function loadFromUUID($uuid) { Fixture::$uuid = $uuid; }
    public function setName($name) { Fixture::$name = $name; }
    public function setDirName($name) {}
    public function setStatus($status) {}
    public function setObject_data($value) { Fixture::$saved = $value; }
    public function save() { ++Fixture::$writes; return 1; }
    public static function getPluginByUUID($uuid) { return ['object_data' => Fixture::$stored]; }
    public static function getPluginByName($name) { return ['id' => 1, 'name' => Fixture::$name, 'uuid' => Fixture::$uuid]; }
    public static function getOrCreatePluginByName($name, $status = 'inactive') { return self::getPluginByName($name); }
    public static function encryptIfNeed($value) { return $value; }
    public static function getTableName() { return 'plugins'; }
}

class sqlDAL
{
    public static function readSql($sql, $types, $values) {
        $matches = Fixture::$binaryUuid ? Fixture::$uuid === $values[0]
            : strcasecmp(rtrim(Fixture::$uuid, ' '), rtrim($values[0], ' ')) === 0;
        return $matches ? ['id' => 1] : false;
    }
    public static function fetchAssoc($result) { return $result; }
    public static function close($result) {}
}

class AVideoPlugin
{
    public static function getObjectData($name) {
        ++Fixture::$runtimeReads;
        return PluginAbstract::getObjectDataFromDatabase('fixture-uuid');
    }
    public static function loadPlugin($name) {
        $uuids = ['Cache' => 'fixture-uuid', 'Live' => 'live-uuid', 'PlayerSkins' => 'player-uuid', 'ADs' => 'ads-uuid'];
        if (!isset($uuids[$name])) {
            return false;
        }
        return new class($uuids[$name]) {
            private $uuid;
            public function __construct($uuid) { $this->uuid = $uuid; }
            public function getUUID() { return $this->uuid; }
        };
    }
}

// Resolve UUIDs through this fixture's loader, rather than the bootstrap's loader-less global mock.
$savePathsDangerousSource = substr(file_get_contents(\APP_ROOT . '/objects/dangerousConfigurations.php'), 5);
// Class/function names passed as strings do not inherit an eval's namespace.
$savePathsDangerousSource = str_replace("'AVideoPlugin'", var_export(__NAMESPACE__ . '\\AVideoPlugin', true), $savePathsDangerousSource);
$savePathsDangerousSource = str_replace("'getPluginUUIDFromCode'", var_export(__NAMESPACE__ . '\\getPluginUUIDFromCode', true), $savePathsDangerousSource);
eval('namespace ' . __NAMESPACE__ . ';' . $savePathsDangerousSource);

// Use the real reader: existing installations can hold plain JSON or addcslashes(JSON, '\\').
// In particular, quoted FFmpeg options and Windows paths differ between those formats.
$savePathsReaderSource = file_get_contents(\APP_ROOT . '/plugin/Plugin.abstract.php');
$savePathsReaderStart = strpos($savePathsReaderSource, '    static function getObjectDataFromDatabase(');
$savePathsReaderEnd = strpos($savePathsReaderSource, '    public function getDataObject()', $savePathsReaderStart);
eval('namespace ' . __NAMESPACE__ . '; class PluginAbstract {'
    . substr($savePathsReaderSource, $savePathsReaderStart, $savePathsReaderEnd - $savePathsReaderStart) . '}');

$savePathsAdsSource = file_get_contents(\APP_ROOT . '/plugin/ADs/ADs.php');
$savePathsAdsStart = strpos($savePathsAdsSource, '    public static function saveAdsHTML(');
$savePathsAdsEnd = strpos($savePathsAdsSource, '    public function getUserOptions()', $savePathsAdsStart);
$savePathsUpdateStart = strpos($savePathsReaderSource, '    function updateParameter(');
$savePathsUpdateEnd = strpos($savePathsReaderSource, '    public function getWalletConfigurationHTML(', $savePathsUpdateStart);
eval('namespace ' . __NAMESPACE__ . '; use stdClass; class ADs {'
    . 'public function getName() { return "ADs"; }'
    . 'public function getDataObject() { return (object) ["leaderBoardTop" => "old"]; }'
    . 'public function setDataObject($object) { Fixture::$adsSaved = $object; return 1; }'
    . substr($savePathsReaderSource, $savePathsUpdateStart, $savePathsUpdateEnd - $savePathsUpdateStart)
    . substr($savePathsAdsSource, $savePathsAdsStart, $savePathsAdsEnd - $savePathsAdsStart) . '}');

class SecureVideosDirectory
{
    public function getUUID() { return 'fixture-uuid'; }
    public function getDataObject() { return PluginAbstract::getObjectDataFromDatabase($this->getUUID()); }
}

class DisableAdvancedConfigurationsSavePathsTest extends TestCase
{
    private $savedGlobals;

    protected function setUp(): void
    {
        require_once \APP_ROOT . '/admin/functions.php';
        foreach (['global', '_POST', 'config'] as $name) {
            $this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['global'] = ['systemRootPath' => \APP_ROOT . '/', 'disableAdvancedConfigurations' => 1];
        $_POST = [];
        Fixture::$saved = null;
        Fixture::$writes = 0;
        Fixture::$uuid = 'fixture-uuid';
        Fixture::$runtimeReads = 0;
        Fixture::$adsSaved = null;
        Fixture::$binaryUuid = false;
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    private function runEndpoint($file)
    {
        $global =& $GLOBALS['global'];
        $source = file_get_contents(\APP_ROOT . $file);
        $source = preg_replace('/^\s*require_once .*;\r?$/m', '', $source);
        $source = preg_replace('/^<\?php|\?>\s*$/', '', $source);
        // Endpoint validation terminates the request; keep that behavior inside the test process.
        $source = preg_replace('/\bdie\((.*)\);/', 'throw new EndpointStopped($1);', $source);
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use stdClass;' . $source);
        } catch (EndpointStopped $exception) {
            return $exception->getMessage();
        } finally {
            ob_end_clean();
        }
        return '';
    }

    public function testNonObjectJsonCannotEraseLockedSettings(): void
    {
        Fixture::$name = 'Cache';
        Fixture::$stored = '{"cacheDir":"/srv/custom-cache/"}';
        foreach (['[]', 'null', '"text"', '0', '{broken'] as $json) {
            $_POST = ['id' => 1, 'object_data' => $json];
            $this->runEndpoint('/objects/pluginAddDataObject.json.php');
            $this->assertSame(0, Fixture::$writes, $json . ' must be rejected before saving');
            $this->assertNull(Fixture::$saved);
        }
    }

    public function testManagerJsonKeepsTheSameRuntimeValueForBothStoredJsonFormats(): void
    {
        foreach ([
            'Cache' => ['cacheDir' => 'C:\\media\\cache', 'label' => 'old'],
            'Rebroadcaster' => ['ffmpegParameters' => '-vf "scale=1280:720"', 'label' => 'old'],
        ] as $pluginName => $stored) {
            foreach ([false, true] as $legacyEscaping) {
                Fixture::$name = $pluginName;
                $json = json_encode((object) $stored);
                Fixture::$stored = $legacyEscaping ? addcslashes($json, '\\') : $json;
                $before = PluginAbstract::getObjectDataFromDatabase('fixture-uuid');
                $_POST = ['id' => 1, 'object_data' => '{"label":"new"}'];
                $this->runEndpoint('/objects/pluginAddDataObject.json.php');
                $this->assertNotNull(Fixture::$saved);
                Fixture::$stored = Fixture::$saved;
                $after = PluginAbstract::getObjectDataFromDatabase('fixture-uuid');
                $key = $pluginName === 'Cache' ? 'cacheDir' : 'ffmpegParameters';
                $this->assertSame($before->$key, $after->$key, $pluginName . ': locked runtime value changed');
                $this->assertSame('new', $after->label);
            }
        }
    }

    public function testManagerJsonStillEditsCatalogSettingsWhenTheFlagIsOff(): void
    {
        $GLOBALS['global']['disableAdvancedConfigurations'] = 0;
        Fixture::$name = 'Cache';
        Fixture::$stored = '{"cacheDir":"/srv/old/"}';
        $_POST = ['id' => 1, 'object_data' => '{"cacheDir":"/srv/new/"}'];
        $this->runEndpoint('/objects/pluginAddDataObject.json.php');
        $this->assertSame(1, Fixture::$writes);
        $this->assertSame('/srv/new/', json_decode(Fixture::$saved)->cacheDir);
    }

    public function testAdminFormPreservesWindowsPathsAtRuntimeWithEitherFlag(): void
    {
        foreach ([1, 0] as $flag) {
            $GLOBALS['global']['disableAdvancedConfigurations'] = $flag;
            Fixture::$name = 'Cache';
            Fixture::$stored = addcslashes(json_encode((object) ['cacheDir' => 'C:\\new\\temp', 'label' => 'old']), '\\');
            $_POST = ['pluginName' => 'Cache', 'pluginsList' => 'cacheDir|label', 'cacheDir' => 'D:\\new\\temp', 'label' => 'new'];
            $this->runEndpoint('/admin/save.json.php');
            $this->assertNotNull(Fixture::$saved);
            Fixture::$stored = Fixture::$saved;
            $after = PluginAbstract::getObjectDataFromDatabase('fixture-uuid');
            $expected = $flag ? 'C:\\new\\temp' : 'D:\\new\\temp';
            $this->assertSame($expected, $after->cacheDir);
            $this->assertSame('new', $after->label);
        }
    }

    public function testDedicatedVideosPathEditorHonorsTheFlag(): void
    {
        if (!is_file(\APP_ROOT . '/plugin/SecureVideosDirectory/page/editorSave.php')) {
            $this->markTestSkipped('The separately distributed SecureVideosDirectory plugin is not installed');
        }
        foreach ([1, 0] as $flag) {
            $GLOBALS['global']['disableAdvancedConfigurations'] = $flag;
            Fixture::$name = 'SecureVideosDirectory';
            foreach ([['/srv/stored-videos/', '/srv/submitted-videos/'], ['C:\\new\\temp', 'D:\\new\\temp']] as $paths) {
                Fixture::$stored = addcslashes(json_encode((object) ['videosAbsolutePath' => $paths[0]]), '\\');
                $_POST = ['videosAbsolutePath' => $paths[1]];
                $this->runEndpoint('/plugin/SecureVideosDirectory/page/editorSave.php');
                Fixture::$stored = Fixture::$saved;
                $after = PluginAbstract::getObjectDataFromDatabase('fixture-uuid');
                $this->assertSame($paths[$flag ? 0 : 1], $after->videosAbsolutePath);
            }
        }
    }

    public function testRenamedRowWithCaseVariantUuidKeepsItsLockedSettings(): void
    {
        Fixture::$name = 'RenamedLive';
        Fixture::$uuid = 'LIVE-UUID';
        Fixture::$stored = '{"server":"rtmp://stored/live","label":"old"}';
        $_POST = ['id' => 1, 'object_data' => '{"server":"rtmp://changed/live","label":"new"}'];
        $this->runEndpoint('/objects/pluginAddDataObject.json.php');
        $after = json_decode(stripslashes(Fixture::$saved));
        $this->assertSame('rtmp://stored/live', $after->server);
        $this->assertSame('new', $after->label);
    }

    public function testSwitchCanCreateAndToggleARowWithoutRemovingItsUuidLock(): void
    {
        Fixture::$stored = null;
        $_POST = ['uuid' => 'LIVE-UUID', 'name' => 'RenamedLive', 'dir' => 'Live', 'enable' => 'true'];
        $this->runEndpoint('/objects/pluginSwitch.json.php');
        $this->assertSame(1, Fixture::$writes);
        $this->assertSame('LIVE-UUID', Fixture::$uuid);
        $this->assertSame('RenamedLive', Fixture::$name);
        $_POST = ['id' => 1, 'object_data' => '{"server":"rtmp://changed/live","label":"new"}'];
        $this->runEndpoint('/objects/pluginAddDataObject.json.php');
        $after = json_decode(Fixture::$saved);
        $this->assertFalse(property_exists($after, 'server'), 'An absent stored setting must still use its plugin default');
        $this->assertSame('new', $after->label);
        $_POST = ['uuid' => 'LIVE-UUID', 'name' => 'Live', 'dir' => 'Live', 'enable' => 'false'];
        $this->runEndpoint('/objects/pluginSwitch.json.php');
        $this->assertSame(3, Fixture::$writes);
    }

    public function testAdminRejectsAnotherPluginsRowBeforeReadingRuntimeSettings(): void
    {
        Fixture::$name = 'PlayerSkins';
        Fixture::$uuid = 'live-uuid';
        Fixture::$stored = '{"server":"rtmp://stored/live","label":"old"}';
        $_POST = ['pluginName' => 'PlayerSkins', 'label' => 'new'];
        $this->runEndpoint('/admin/save.json.php');
        $this->assertSame(0, Fixture::$runtimeReads, 'Runtime reads may auto-install default plugins and delete rows by name');
        $this->assertSame(0, Fixture::$writes);
    }

    public function testAdminAcceptsItsOwnCaseVariantUuid(): void
    {
        Fixture::$name = 'Cache';
        Fixture::$uuid = 'FIXTURE-UUID';
        Fixture::$stored = '{"cacheDir":"/srv/stored/","label":"old"}';
        $_POST = ['pluginName' => 'Cache', 'label' => 'new'];
        $this->runEndpoint('/admin/save.json.php');
        $this->assertSame(1, Fixture::$writes);
        $this->assertSame('new', json_decode(Fixture::$saved)->label);
    }

    public function testUuidWithDatabasePaddingCannotAvoidTheLock(): void
    {
        Fixture::$name = 'RenamedLive';
        Fixture::$uuid = 'live-uuid ';
        Fixture::$stored = '{"server":"rtmp://stored/live"}';
        $_POST = ['id' => 1, 'object_data' => '{"server":"rtmp://changed/live"}'];
        $this->runEndpoint('/objects/pluginAddDataObject.json.php');
        $this->assertSame('rtmp://stored/live', json_decode(stripslashes(Fixture::$saved))->server);
        $this->assertTrue(isPluginRowForCode('Live', ['id' => 1, 'uuid' => 'LIVE-UUID ']));
    }

    public function testAdminDoesNotConfuseDifferentRowsOnABinaryUuidColumn(): void
    {
        Fixture::$name = 'Cache';
        Fixture::$uuid = 'FIXTURE-UUID';
        Fixture::$binaryUuid = true;
        Fixture::$stored = '{"label":"old"}';
        $_POST = ['pluginName' => 'Cache', 'label' => 'new'];
        $this->runEndpoint('/admin/save.json.php');
        $this->assertSame(0, Fixture::$runtimeReads);
        $this->assertSame(0, Fixture::$writes);
    }

    public function testPlayerThemeCannotOverwriteAnotherPluginsRenamedRow(): void
    {
        Fixture::$name = 'PlayerSkins';
        Fixture::$uuid = 'live-uuid';
        Fixture::$stored = '{"server":"rtmp://stored/live"}';
        $_POST = ['skin' => 'default'];
        $this->runEndpoint('/admin/playerUpdate.json.php');
        $this->assertSame(0, Fixture::$writes);
        $this->assertSame(0, Fixture::$runtimeReads);
    }

    public function testPlayerThemeStillSavesItsOwnRowWithEitherFlag(): void
    {
        foreach ([1, 0] as $flag) {
            $GLOBALS['global']['disableAdvancedConfigurations'] = $flag;
            Fixture::$name = 'PlayerSkins';
            Fixture::$uuid = 'player-uuid';
            Fixture::$stored = '{"skin":"old"}';
            Fixture::$writes = 0;
            $_POST = ['skin' => 'default'];
            $this->runEndpoint('/admin/playerUpdate.json.php');
            $this->assertSame(1, Fixture::$writes);
            $this->assertSame('default', json_decode(Fixture::$saved)->skin);
        }
    }

    public function testAdsImageSaveCannotOverwriteAnotherPluginsRenamedRow(): void
    {
        Fixture::$name = 'ADs';
        Fixture::$uuid = 'live-uuid';
        Fixture::$stored = '{"server":"rtmp://stored/live"}';
        ADs::saveAdsHTML('leaderBoardTop');
        $this->assertSame(0, Fixture::$writes, 'The name-selected row belongs to Live');
        $this->assertSame('', Fixture::$adsSaved->leaderBoardTop);
    }

    public function testAdsImageSavePreservesTheExistingFlagOffBehavior(): void
    {
        $GLOBALS['global']['disableAdvancedConfigurations'] = 0;
        Fixture::$name = 'ADs';
        Fixture::$uuid = 'ads-uuid';
        ADs::saveAdsHTML('leaderBoardTop');
        $this->assertSame(1, Fixture::$writes);
        $this->assertSame('', json_decode(Fixture::$saved)->leaderBoardTop);
    }
}
