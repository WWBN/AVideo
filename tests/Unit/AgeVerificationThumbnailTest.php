<?php
namespace Tests\Unit\AgeVerificationThumbnail;

use AVideoTests\AgeThumbnail\AgeVerification;
use AVideoTests\AgeThumbnail\State;
use AVideoTests\AgeThumbnail\PosterProbe;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/fixtures/age-thumbnail.php';

class AgeVerificationThumbnailTest extends TestCase
{
    protected function setUp(): void
    {
        State::$json = false;
        $GLOBALS['_getPoster'] = [];
        State::$user = 0;
        State::$queries = [];
        State::$videos = [['filename' => 'restricted', 'categories_id' => 2, 'users_id' => 5]];
        State::$images = (object)['poster' => 'https://cdn.example.test/image.jpg', 'thumbsGif' => 'https://cdn.example.test/image.gif'];
        $this->configure();
        $this->setProperty('restrictedFilenames', null);
        $this->setProperty('blurThumbnailsInJson', false);
        if (property_exists(AgeVerification::class, 'restrictedFilenamesIdentity')) {
            $this->setProperty('restrictedFilenamesIdentity', null);
        }
    }

    private function setProperty($name, $value)
    {
        (new \ReflectionProperty(AgeVerification::class, $name))->setValue(null, $value);
    }

    private function configure()
    {
        $this->setProperty('settings', (object)['mode' => 'categories', 'method' => 'birthdate',
            'minimumAge' => 18, 'rememberDays' => 30, 'message' => '', 'exitURL' => '']);
        $this->setProperty('status', AgeVerification::STATUS_REQUIRED);
        $this->setProperty('statusIdentity', [$_SESSION['user']['id'] ?? 0, $_SESSION['user']['isAdmin'] ?? 0, $_SESSION['user']['birth_date'] ?? '']);
        $this->setProperty('restrictedCategoriesIds', [2]);
        $this->setProperty('installed', true);
        $this->setProperty('includeRestrictedInListings', true);
    }

    public function testThumbnailMemoFollowsOwnerChangesInTheSameRequest()
    {
        State::$user = 5;
        $this->assertSame(State::$images, AgeVerification::blurRestrictedImages(State::$images, 'restricted'));
        State::$user = 6;
        $blurred = AgeVerification::blurRestrictedImages(State::$images, 'restricted');
        $this->assertNotSame(State::$images, $blurred);
        $this->assertStringContainsString('ageGate=1', $blurred->poster);
        $this->assertFalse($blurred->thumbsGif);
    }

    public function testResetCacheDiscardsThePreviousThumbnailDecision()
    {
        $this->assertNotSame(State::$images, AgeVerification::blurRestrictedImages(State::$images, 'restricted'));
        State::$videos[0]['categories_id'] = 1;
        AgeVerification::resetCache();
        $this->configure();
        $this->assertSame(State::$images, AgeVerification::blurRestrictedImages(State::$images, 'restricted'));
    }

    public function testOnlyTheRequestedFilenameIsQueriedAndRepeatedImagesUseTheMemo()
    {
        for ($i = 0; $i < 100; ++$i) {
            State::$videos[] = ['filename' => 'other_' . $i, 'categories_id' => 2, 'users_id' => 5];
        }
        AgeVerification::blurRestrictedImages(State::$images, 'restricted');
        AgeVerification::blurRestrictedImages(State::$images, 'restricted');
        $this->assertCount(1, State::$queries);
        $this->assertStringContainsString('filename = ?', State::$queries[0][0]);
        $this->assertStringContainsString('LIMIT 1', State::$queries[0][0]);
        $this->assertSame('restricted', State::$queries[0][2][0]);
    }

    public function testUrlMarkerPreservesProviderQueryBytesPortAndFragment()
    {
        $url = 'https://cdn.example.test:443/image.jpg?folder.name=a%20b&literal=a%2Bb&empty=#view';
        $images = (object)['poster' => $url];
        $blurred = AgeVerification::blurRestrictedImages($images, 'restricted');
        $this->assertSame($url, $images->poster);
        $this->assertSame('https://cdn.example.test:443/image.jpg?folder.name=a%20b&literal=a%2Bb&empty=&ageGate=1#view', $blurred->poster);
        $twice = AgeVerification::blurRestrictedImages($blurred, 'restricted');
        $this->assertSame($blurred->poster, $twice->poster);
    }

    public function testImageCacheSuffixSeparatesOwnersAndJsonWithoutChangingDisabledKeys()
    {
        $anonymous = AgeVerification::getCacheKeySuffix(true);
        State::$user = 5;
        $owner = AgeVerification::getCacheKeySuffix(true);
        $this->assertNotSame($anonymous, $owner);
        State::$json = true;
        $this->assertNotSame($owner, AgeVerification::getCacheKeySuffix(true));
        $this->setProperty('settings', (object)['mode' => 'disabled']);
        $this->assertSame('', AgeVerification::getCacheKeySuffix(true));
    }

    public function testSiteJsonRowKeepsTheBlurButAppJsonDoesNot()
    {
        State::$json = true;
        // App/API JSON: images unchanged
        $this->assertSame(State::$images, AgeVerification::blurRestrictedImages(State::$images, 'restricted'));
        AgeVerification::setBlurThumbnailsInJson(true);
        $blurred = AgeVerification::blurRestrictedImages(State::$images, 'restricted');
        $this->assertStringContainsString('ageGate=1', $blurred->poster);
        $this->assertFalse($blurred->thumbsGif);
        // Still only for unverified viewers
        $this->setProperty('status', AgeVerification::STATUS_VERIFIED);
        $this->assertSame(State::$images, AgeVerification::blurRestrictedImages(State::$images, 'restricted'));

        // The home page Shorts row (JSON) asks for it before listing the videos
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/Shorts/row.json.php');
        $call = strpos($source, 'AgeVerification::setBlurThumbnailsInJson(true);');
        $this->assertNotFalse($call);
        $this->assertLessThan(strpos($source, 'Video::getAllVideos('), $call);
    }

    public function testSiteJsonBlurUsesSeparateListingAndImageSnapshots()
    {
        State::$json = true;
        $appListingKey = AgeVerification::getCacheKeySuffix();
        $appImageKey = AgeVerification::getCacheKeySuffix(true);
        $snapshots = [$appImageKey => AgeVerification::blurRestrictedImages(State::$images, 'restricted')];

        AgeVerification::setBlurThumbnailsInJson(true);
        $siteImageKey = AgeVerification::getCacheKeySuffix(true);
        $this->assertNotSame($appListingKey, AgeVerification::getCacheKeySuffix());
        $this->assertArrayNotHasKey($siteImageKey, $snapshots, 'Site JSON must not reuse raw app images');
        $snapshots[$siteImageKey] = AgeVerification::blurRestrictedImages(State::$images, 'restricted');
        $this->assertStringContainsString('ageGate=1', $snapshots[$siteImageKey]->poster);

        AgeVerification::setBlurThumbnailsInJson(false);
        $this->assertSame(State::$images, $snapshots[AgeVerification::getCacheKeySuffix(true)]);
        $this->assertSame($appListingKey, AgeVerification::getCacheKeySuffix());

        $this->setProperty('settings', (object)['mode' => 'disabled']);
        AgeVerification::setBlurThumbnailsInJson(true);
        $this->assertSame('', AgeVerification::getCacheKeySuffix());
        $this->assertSame('', AgeVerification::getCacheKeySuffix(true));
    }

    public function testApiDeclaresJsonBeforeItConstructsImageObjects()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/plugin/API/get.json.php');
        $start = strpos($source, 'allowOrigin(true);');
        $end = strpos($source, '$obj = $plugin->get($parameters);', $start) + strlen('$obj = $plugin->get($parameters);');
        $result = eval('namespace AVideoTests\\AgeThumbnail; ' . substr($source, $start, $end - $start) . ' return $obj;');
        $this->assertSame(State::$images, $result);
        $this->assertSame([], State::$queries);
    }

    public function testBackgroundBlurDoesNotFilterTheContainerAndItsControls()
    {
        $css = file_get_contents(dirname(__DIR__, 2) . '/view/css/ageVerification.css');
        $start = strpos($css, '/* Age-restricted videos listed');
        $rules = substr($css, $start);
        $this->assertDoesNotMatchRegularExpression('/\[style\*="ageGate=1"\]\s*\{[^}]*filter\s*:/s', $rules);
        $this->assertMatchesRegularExpression('/\[style\*="ageGate=1"\][^\{]*::before\s*\{[^}]*filter\s*:\s*blur/s', $rules);
    }

    public function testPosterMemoDoesNotReuseBlurAcrossViewerJsonAndResetChanges()
    {
        $this->assertStringContainsString('ageGate=1', PosterProbe::getPoster(12));
        State::$user = 5;
        $this->assertSame(State::$images->poster, PosterProbe::getPoster(12));
        State::$user = 0;
        State::$json = true;
        $this->assertSame(State::$images->poster, PosterProbe::getPoster(12));
        State::$json = false;
        State::$videos[0]['categories_id'] = 1;
        AgeVerification::resetCache();
        $this->configure();
        $this->assertSame(State::$images->poster, PosterProbe::getPoster(12));
        $this->setProperty('settings', (object)['mode' => 'disabled']);
        $GLOBALS['_getPoster'][12] = 'legacy disabled memo';
        $this->assertSame('legacy disabled memo', PosterProbe::getPoster(12));
    }
}
