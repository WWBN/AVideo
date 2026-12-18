<?php

use PHPUnit\Framework\TestCase;

/**
 * Age verification (objects/AgeVerification.php): birth dates, the remembered cookie, the categories
 * that inherit the restriction and the SQL added to listings.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AgeVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        if (!function_exists('__')) {
            eval('function __($text) { return $text; }');
        }
        if (!class_exists('User')) {
            eval('class User {
                public static $id = 0;
                public static $admin = false;
                public static $birth = "";
                public static function getId() { return self::$id; }
                public static function isAdmin() { return self::$admin; }
                public static function isLogged() { return !empty(self::$id); }
                public static function getBirthIfIsSet() { return self::$birth; }
            }');
        }
        if (!function_exists('isCommandLineInterface')) {
            eval('function isCommandLineInterface() { return false; }');
        }
        require_once APP_ROOT . '/objects/AgeVerification.php';
        AgeVerification::resetCache();
    }

    /** Puts the class in a known state without a database or plugin. */
    private function setState($mode, $status, array $restrictedIds)
    {
        $settings = new stdClass();
        $settings->mode = $mode;
        $settings->method = AgeVerification::METHOD_BIRTHDATE;
        $settings->minimumAge = 18;
        $settings->rememberDays = 30;
        $settings->message = '';
        $settings->exitURL = '';
        // includeRestrictedInListings false = an API listing (it filters); the site default is covered by
        // testSiteListingsKeepRestrictedVideosWithBlurredImages().
        $values = ['settings' => $settings, 'status' => $status, 'statusIdentity' => [$_SESSION['user']['id'] ?? 0, $_SESSION['user']['isAdmin'] ?? 0, $_SESSION['user']['birth_date'] ?? ''], 'restrictedCategoriesIds' => $restrictedIds,
            'includeRestrictedInListings' => false, 'restrictedFilenames' => null, 'restrictedFilenamesIdentity' => intval(User::getId())];
        foreach ($values as $name => $value) {
            $property = new ReflectionProperty('AgeVerification', $name);
            $property->setValue(null, $value);
        }
    }

    private function noonOf($date)
    {
        return (new DateTime($date . ' 12:00:00', new DateTimeZone('UTC')))->getTimestamp();
    }

    public function testCalculateAgeCountsWholeYears()
    {
        $now = $this->noonOf('2026-06-15');
        $this->assertSame(18, AgeVerification::calculateAge('2008-06-15', $now));
        $this->assertSame(17, AgeVerification::calculateAge('2008-06-16', $now));
        $this->assertSame(30, AgeVerification::calculateAge('1996/01/02', $now));
    }

    public function testInvalidBirthDatesAreRefused()
    {
        $now = $this->noonOf('2026-06-15');
        foreach (['', 'abc', '2026-02-30', '2027-01-01', '1800-01-01', '15/06/2000', null, ['2000-01-01']] as $value) {
            $this->assertNull(AgeVerification::calculateAge($value, $now), var_export($value, true));
        }
    }

    public function testVerifiedCookie()
    {
        $now = $this->noonOf('2026-06-15');
        $value = AgeVerification::getVerifiedCookieValue(18, $now - 86400);
        $this->assertTrue(AgeVerification::isVerifiedCookieValid($value, 18, 30, $now));
        // A higher minimum age asks again
        $this->assertFalse(AgeVerification::isVerifiedCookieValid($value, 21, 30, $now));
        // Expired after the remembered days, kept forever with 0 days
        $old = AgeVerification::getVerifiedCookieValue(18, $now - 31 * 86400);
        $this->assertFalse(AgeVerification::isVerifiedCookieValid($old, 18, 30, $now));
        $this->assertTrue(AgeVerification::isVerifiedCookieValid($old, 18, 0, $now));
        // Malformed or from the future
        $this->assertFalse(AgeVerification::isVerifiedCookieValid('1', 18, 30, $now));
        $this->assertFalse(AgeVerification::isVerifiedCookieValid('18:' . ($now + 86400), 18, 30, $now));
        $this->assertFalse(AgeVerification::isVerifiedCookieValid(['18:1'], 18, 30, $now));
    }

    public function testSubcategoriesInheritTheRestriction()
    {
        $rows = [
            ['id' => 1, 'parentId' => 0, 'age_restricted' => 0],
            ['id' => 2, 'parentId' => 0, 'age_restricted' => 1],
            ['id' => 3, 'parentId' => 2, 'age_restricted' => 0],
            ['id' => 4, 'parentId' => 3, 'age_restricted' => 0],
            ['id' => 5, 'parentId' => 1, 'age_restricted' => 0],
            // A parent loop must not hang
            ['id' => 6, 'parentId' => 7, 'age_restricted' => 0],
            ['id' => 7, 'parentId' => 6, 'age_restricted' => 0],
        ];
        $this->assertSame([2, 3, 4], AgeVerification::computeRestrictedCategoriesIds($rows));
    }

    public function testDisabledModeChangesNothing()
    {
        $this->setState(AgeVerification::MODE_DISABLED, AgeVerification::STATUS_REQUIRED, [2, 3]);
        $this->assertSame('', AgeVerification::getVideosSQLFilter('v.'));
        $this->assertSame('', AgeVerification::getCategoriesSQLFilter('c.'));
        $this->assertSame('', AgeVerification::getCacheKeySuffix());
        $this->assertFalse(AgeVerification::videoRequiresVerification(10));
    }

    /**
     * Reading the CustomizeAdvanced settings can build the plugin-list cache key (Cache::getCacheDir()), which asks
     * for the age verification cache key again. That recursed until the server ran out of memory.
     */
    public function testReadingTheSettingsCannotRecurseThroughTheCacheKey()
    {
        // The bootstrap already defines AVideoPlugin without getDataObjectIfEnabled(), so run in a clean PHP process.
        $script = '<?php
function __($text) { return $text; }
function isCommandLineInterface() { return false; }
class AVideoPlugin {
    public static $calls = 0;
    public static function getDataObjectIfEnabled($name) {
        self::$calls++;
        if (self::$calls > 3) {
            echo "RECURSION";
            exit(1);
        }
        AgeVerification::getCacheKeySuffix();
        $obj = new stdClass();
        $obj->ageVerificationMode = (object) ["value" => "categories"];
        return $obj;
    }
}
require ' . var_export(APP_ROOT . '/objects/AgeVerification.php', true) . ';
echo AgeVerification::getMode(), "|", AVideoPlugin::$calls, "|";
echo AgeVerification::isEnabled() ? "enabled" : "disabled", "|", AVideoPlugin::$calls;
';
        $file = tempnam(sys_get_temp_dir(), 'agev');
        file_put_contents($file, $script);
        try {
            $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -n -d memory_limit=64M ' . escapeshellarg($file) . ' 2>&1');
        } finally {
            unlink($file);
        }
        $this->assertSame('categories|1|enabled|1', trim((string) $output));
    }

    public function testCategoriesModeHidesRestrictedContentUntilVerified()
    {
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2, 3]);
        $this->assertSame(' AND (v.categories_id IS NULL OR v.categories_id NOT IN (2,3)) ', AgeVerification::getVideosSQLFilter('v.'));
        $this->assertSame(' AND c.id NOT IN (2,3) ', AgeVerification::getCategoriesSQLFilter('c.'));
        $this->assertSame(' AND id NOT IN (2,3) ', AgeVerification::getCategoriesSQLFilter(''));
        $this->assertStringStartsWith('_avrequired_', AgeVerification::getCacheKeySuffix());

        // The viewer's own videos stay listed
        User::$id = 7;
        $this->assertSame(' AND (v.categories_id IS NULL OR v.categories_id NOT IN (2,3) OR v.users_id = 7) ', AgeVerification::getVideosSQLFilter('v.'));

        // The alias is never put into the SQL as given
        $this->assertStringNotContainsString(';', AgeVerification::getVideosSQLFilter("v.;DROP"));

        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_VERIFIED, [2, 3]);
        $this->assertSame('', AgeVerification::getVideosSQLFilter('v.'));
        $this->assertStringStartsWith('_avverified_', AgeVerification::getCacheKeySuffix());
    }

    public function testBlurredThumbnailsGetAGateThatClosesInsteadOfLeaving()
    {
        global $global;
        $global['systemRootPath'] = APP_ROOT . '/';
        $global['webSiteRootURL'] = 'https://site.test/';
        foreach ([
            'isContentTypeJson' => 'function isContentTypeJson() { return !empty($GLOBALS["ageVerificationTestJson"]); }',
            'getURL' => 'function getURL($path) { return "https://site.test/" . $path; }',
            'getHomePageURL' => 'function getHomePageURL() { return "https://site.test/"; }',
            'getSelfURI' => 'function getSelfURI() { return "https://site.test/"; }',
            'addQueryStringParameter' => 'function addQueryStringParameter($url, $name, $value) { return $url . (strpos($url, "?") === false ? "?" : "&") . $name . "=" . $value; }',
        ] as $function => $code) {
            if (!function_exists($function)) {
                eval($code);
            }
        }
        foreach ([AgeVerification::METHOD_CONFIRM, AgeVerification::METHOD_BIRTHDATE] as $method) {
            $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2]);
            (new ReflectionProperty('AgeVerification', 'settings'))->getValue()->method = $method;
            (new ReflectionProperty('AgeVerification', 'assetsPrinted'))->setValue(null, false);
            $html = AgeVerification::getThumbnailGateHTML();
            $this->assertStringContainsString('<template id="avideoAgeGateThumbnails"', $html, $method);
            $this->assertStringContainsString('data-badge-age="18+"', $html);
            $this->assertStringContainsString('avideoAgeGate-overlay-thumbnails', $html);
            $this->assertStringContainsString('view/js/ageVerification.js', $html);
            // Over a listing, the secondary button closes the gate; it never sends the viewer away from the site
            $this->assertStringContainsString('data-age-gate-cancel', $html, $method);
            $this->assertStringNotContainsString('href="https://site.test/" class="avideoAgeGate-btn', $html, $method);
        }
        // The normal gate page still offers "Leave"
        $page = AgeVerification::getCardHTML(AgeVerification::CONTEXT_VIDEO);
        $this->assertStringContainsString('href="https://site.test/" class="avideoAgeGate-btn', $page);
        $this->assertStringNotContainsString('data-age-gate-cancel', $page);

        // Nothing to open for a verified viewer, in JSON or in the other modes
        foreach ([[AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_VERIFIED], [AgeVerification::MODE_SITE, AgeVerification::STATUS_REQUIRED], [AgeVerification::MODE_DISABLED, AgeVerification::STATUS_REQUIRED]] as $state) {
            $this->setState($state[0], $state[1], [2]);
            $this->assertSame('', AgeVerification::getThumbnailGateHTML());
        }
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2]);
        $GLOBALS['ageVerificationTestJson'] = true;
        $this->assertSame('', AgeVerification::getThumbnailGateHTML());
        $GLOBALS['ageVerificationTestJson'] = false;
    }

    public function testSiteListingsKeepRestrictedVideosWithBlurredImages()
    {
        if (!function_exists('isContentTypeJson')) {
            eval('function isContentTypeJson() { return !empty($GLOBALS["ageVerificationTestJson"]); }');
        }
        if (!function_exists('addQueryStringParameter')) {
            eval('function addQueryStringParameter($url, $name, $value) { return $url . (strpos($url, "?") === false ? "?" : "&") . $name . "=" . $value; }');
        }
        // Site pages list the restricted videos; only the API (setIncludeRestrictedInListings(false)) leaves them out
        $this->assertTrue((new ReflectionProperty('AgeVerification', 'includeRestrictedInListings'))->getDefaultValue());

        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2]);
        AgeVerification::setIncludeRestrictedInListings(true);
        $this->assertSame('', AgeVerification::getVideosSQLFilter('v.'));
        $this->assertSame('', AgeVerification::getCategoriesSQLFilter('c.'));
        (new ReflectionProperty('AgeVerification', 'restrictedFilenames'))->setValue(null, ['restricted' => true, 'free' => false]);

        $images = (object) [
            'poster' => 'https://site.test/videos/r.jpg',
            'thumbsJpg' => 'https://site.test/videos/r_thumbsV2.jpg?cache=1',
            'thumbsGif' => 'https://site.test/videos/r.gif',
            'gifPortrait' => 'https://site.test/videos/r_portrait.gif',
            'spectrumSource' => '',
        ];
        $this->assertTrue(AgeVerification::mustBlurThumbnails());
        $blurred = AgeVerification::blurRestrictedImages($images, 'restricted');
        $this->assertSame('https://site.test/videos/r.jpg?ageGate=1', $blurred->poster);
        $this->assertSame('https://site.test/videos/r_thumbsV2.jpg?cache=1&ageGate=1', $blurred->thumbsJpg);
        $this->assertFalse($blurred->thumbsGif, 'No hover animation');
        $this->assertFalse($blurred->gifPortrait);
        $this->assertSame('', $blurred->spectrumSource);
        // The shared images cache object is not changed
        $this->assertSame('https://site.test/videos/r.jpg', $images->poster);

        $this->assertSame($images, AgeVerification::blurRestrictedImages($images, 'free'));
        $this->assertSame([], AgeVerification::blurRestrictedImages([], 'restricted'));

        // JSON responses (API, apps) keep the images; verified viewers and the other modes too
        $GLOBALS['ageVerificationTestJson'] = true;
        $this->assertSame($images, AgeVerification::blurRestrictedImages($images, 'restricted'));
        $this->assertSame('', AgeVerification::getHeadHTML());
        $GLOBALS['ageVerificationTestJson'] = false;
        foreach ([[AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_VERIFIED], [AgeVerification::MODE_SITE, AgeVerification::STATUS_REQUIRED], [AgeVerification::MODE_DISABLED, AgeVerification::STATUS_REQUIRED]] as $state) {
            $this->setState($state[0], $state[1], [2]);
            (new ReflectionProperty('AgeVerification', 'restrictedFilenames'))->setValue(null, ['restricted' => true]);
            $this->assertSame($images, AgeVerification::blurRestrictedImages($images, 'restricted'));
        }
    }

    public function testSiteModeDoesNotFilterListings()
    {
        $this->setState(AgeVerification::MODE_SITE, AgeVerification::STATUS_REQUIRED, []);
        $this->assertSame('', AgeVerification::getVideosSQLFilter('v.'));
        $this->assertTrue(AgeVerification::videoRequiresVerification(10));
        $this->assertTrue(AgeVerification::requireForVideo(10), 'Site mode must reach the footer overlay');
        $this->assertStringStartsWith('_avrequired_', AgeVerification::getCacheKeySuffix());
    }

    public function testApiCanIncludeRestrictedVideosFlagged()
    {
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2, 3]);
        $this->assertFalse(AgeVerification::getAPIInfo()['includesRestrictedVideos']);

        AgeVerification::setIncludeRestrictedInListings(true);
        $this->assertSame('', AgeVerification::getVideosSQLFilter('v.'));
        $this->assertSame('', AgeVerification::getCategoriesSQLFilter('c.'));
        // A listing with the restricted videos never shares the cache of the filtered one
        $this->assertStringStartsWith('_avrequired_', AgeVerification::getCacheKeySuffix());
        $this->assertStringEndsWith('i', AgeVerification::getCacheKeySuffix());
        $this->assertTrue(AgeVerification::getAPIInfo()['includesRestrictedVideos']);

        $restricted = AgeVerification::getVideoRowInfo(['categories_id' => 3, 'users_id' => 9]);
        $this->assertSame(['ageRestricted' => true, 'ageVerificationRequired' => true, 'ageVerificationMinimumAge' => 18], $restricted);
        $free = AgeVerification::getVideoRowInfo((object) ['categories_id' => 1, 'users_id' => 9]);
        $this->assertSame(['ageRestricted' => false, 'ageVerificationRequired' => false, 'ageVerificationMinimumAge' => 0], $free);

        // The owner and a verified viewer do not need to confirm
        User::$id = 9;
        $this->assertFalse(AgeVerification::getVideoRowInfo(['categories_id' => 3, 'users_id' => 9])['ageVerificationRequired']);
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_VERIFIED, [2, 3]);
        $info = AgeVerification::getVideoRowInfo(['categories_id' => 3, 'users_id' => 1]);
        $this->assertTrue($info['ageRestricted']);
        $this->assertFalse($info['ageVerificationRequired']);
    }

    public function testSiteModeFlagsEveryVideo()
    {
        $this->setState(AgeVerification::MODE_SITE, AgeVerification::STATUS_REQUIRED, []);
        $this->assertTrue(AgeVerification::getVideoRowInfo(['categories_id' => 1, 'users_id' => 9])['ageVerificationRequired']);
        $this->setState(AgeVerification::MODE_DISABLED, AgeVerification::STATUS_VERIFIED, []);
        $this->assertSame([], AgeVerification::getVideoRowInfo(['categories_id' => 1, 'users_id' => 9]));
    }

    public function testOnlyTheConfiguredMethodIsAccepted()
    {
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2]);
        $response = AgeVerification::processVerificationRequest(['confirm' => 1]);
        $this->assertTrue($response['error']);
    }

    public function testStatusFollowsAuthenticationChangesInTheSameRequest()
    {
        $this->setState(AgeVerification::MODE_CATEGORIES, null, [2]);
        $_GET['ignoreCommandLineInterface'] = 1;
        $_SESSION['user'] = [];
        $this->assertSame(AgeVerification::STATUS_REQUIRED, AgeVerification::getStatus());
        User::$id = 8;
        User::$birth = '2000-01-01';
        $_SESSION['user'] = ['id' => 8, 'birth_date' => User::$birth];
        $this->assertSame(AgeVerification::STATUS_VERIFIED, AgeVerification::getStatus());
        User::$birth = date('Y') . '-01-01';
        $_SESSION['user']['birth_date'] = User::$birth;
        $this->assertSame(AgeVerification::STATUS_DENIED, AgeVerification::getStatus());
    }

    public function testListingRowsRespectTheAgePolicyWithoutExtraLookups()
    {
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2]);
        $rows = [['id' => 1, 'filename' => 'free', 'categories_id' => 1, 'users_id' => 9],
            ['id' => 2, 'filename' => 'restricted', 'categories_id' => 2, 'users_id' => 9]];
        $this->assertSame([$rows[0]], AgeVerification::filterVideoRows($rows));
        $live = ['id' => 3, 'categories_id' => 2, 'users_id' => 8];
        $this->assertSame([$live], AgeVerification::filterVideoRows([$live]));
        User::$id = 9;
        $this->assertSame($rows, AgeVerification::filterVideoRows($rows));
        User::$id = 0;
        AgeVerification::setIncludeRestrictedInListings(true);
        $this->assertSame($rows, AgeVerification::filterVideoRows($rows));
        AgeVerification::setIncludeRestrictedInListings(false);
        $this->setState(AgeVerification::MODE_DISABLED, AgeVerification::STATUS_REQUIRED, [2]);
        $this->assertSame($rows, AgeVerification::filterVideoRows($rows));
    }

    public function testCacheSeparatesGateStateAndSettings()
    {
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [2]);
        $required = AgeVerification::getCacheKeySuffix();
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_DENIED, [2]);
        $this->assertNotSame($required, AgeVerification::getCacheKeySuffix());
        $this->setState(AgeVerification::MODE_SITE, AgeVerification::STATUS_REQUIRED, [2]);
        $this->assertNotSame($required, AgeVerification::getCacheKeySuffix());
        $this->setState(AgeVerification::MODE_CATEGORIES, AgeVerification::STATUS_REQUIRED, [3]);
        $this->assertNotSame($required, AgeVerification::getCacheKeySuffix());
    }

    public function testSiteModeKeepsTheVideoOwnerExemption()
    {
        $source = file_get_contents(APP_ROOT . '/objects/AgeVerification.php');
        $start = strpos($source, '    public static function videoRequiresVerification(');
        $end = strpos($source, '    /** Shows the gate page', $start);
        eval('namespace AgeOwnerFixture; class Video { public static function getVideoLight($id) { return ["users_id" => 9, "categories_id" => 2]; } } class_alias("User", __NAMESPACE__ . "\\User"); class AgeVerification extends \AgeVerification { ' . substr($source, $start, $end - $start) . ' }');
        $this->setState(AgeVerification::MODE_SITE, AgeVerification::STATUS_REQUIRED, []);
        User::$id = 9;
        $this->assertFalse(\AgeOwnerFixture\AgeVerification::videoRequiresVerification(10));
        User::$id = 8;
        $this->assertTrue(\AgeOwnerFixture\AgeVerification::videoRequiresVerification(10));
    }

    public function testAccountAndPolicyPagesStayAvailableInSiteMode()
    {
        $_GET['ignoreCommandLineInterface'] = 1;
        if (!function_exists('isContentTypeJson')) {
            eval('function isContentTypeJson() { return false; }');
        }
        $method = new ReflectionMethod('AgeVerification', 'isPageWithoutSiteGate');
        foreach (['user.php', 'userSignUp.php', 'userRecoverPass.php', 'userVerifyEmail.php', 'help.php', 'about.php', 'policies.php', 'diditReturn.php'] as $script) {
            $_SERVER['SCRIPT_FILENAME'] = '/var/www/html/AVideo/view/' . $script;
            $this->assertTrue($method->invoke(null), $script);
        }
        $_SERVER['SCRIPT_FILENAME'] = '/var/www/html/AVideo/view/index.php';
        $this->assertFalse($method->invoke(null));
    }
}
