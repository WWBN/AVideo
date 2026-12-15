<?php
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/InstallerTestEnvironment.php';

class UpdatePageHttpTest extends TestCase
{
    private $fixture;
    private $url;

    protected function setUp(): void
    {
        if (!extension_loaded('curl') || !function_exists('proc_open')) {
            $this->markTestSkipped('The isolated HTTP fixture requires curl and proc_open.');
        }
        $source = dirname(__DIR__, 2);
        $this->fixture = new InstallerTestEnvironment($source);
        foreach (['objects/Page.php', 'objects/functionsUpdate.php', 'view/update.php', 'view/update.version.php',
            'view/css/update.css', 'updatedb/updateDb.v30.4.sql', 'updatedb/updateDb.v30.2.sql'] as $file) {
            $this->fixture->write($file, file_get_contents($source . '/' . $file));
        }
        foreach (['objects/user.php', 'objects/include_end.php', 'view/include/head.php', 'view/include/navbar.php', 'view/include/footer.php'] as $file) {
            $this->fixture->write($file, '<?php');
        }
        $this->fixture->write('router.php', file_get_contents(dirname(__DIR__) . '/fixtures/update-page-router.php'));
        $this->fixture->write('videos/avideo.log', 'Keep existing log');
        $this->setState();
        $this->url = $this->fixture->startRouter('router.php');
        for ($attempt = 0; $attempt < 50; ++$attempt) {
            if ($this->request()['status'] !== 0) { return; }
            usleep(100000);
        }
        $this->fail('The test PHP server did not start.');
    }

    protected function tearDown(): void
    {
        if ($this->fixture) { $this->fixture->cleanup(); }
        parent::tearDown();
    }

    private function setState($changes = [])
    {
        $this->fixture->write('state.json', json_encode(array_replace([
            'version' => '30.4', 'admin' => true, 'failure' => false, 'queries' => [], 'cacheClears' => 0
        ], $changes)));
    }

    private function state()
    {
        return json_decode(file_get_contents($this->fixture->path('state.json')), true);
    }

    private function request($data = null)
    {
        $client = curl_init($this->url . 'update');
        curl_setopt_array($client, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 10, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false]);
        if ($data !== null) { curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($data)); }
        $body = curl_exec($client);
        $result = ['status' => curl_getinfo($client, CURLINFO_HTTP_CODE), 'body' => $body,
            'redirect' => (string) curl_getinfo($client, CURLINFO_REDIRECT_URL)];
        curl_close($client);
        return $result;
    }

    /** @dataProvider completedFiles */
    public function testCompletedSubmissionRedirectsWithoutRunningSqlOrClearingAssets($filename)
    {
        $response = $this->request(['updateFile' => $filename]);
        $this->assertSame(303, $response['status']);
        $this->assertSame($this->url . 'update?done=1', $response['redirect']);
        $this->assertSame('', $response['body']);
        $this->assertSame([], $this->state()['queries']);
        $this->assertSame(0, $this->state()['cacheClears']);
        $this->assertSame('Keep existing log', file_get_contents($this->fixture->path('videos/avideo.log')));
        $page = $this->request();
        $this->assertSame(200, $page['status']);
        $this->assertStringContainsString('/view/css/update.css?cache=fixture', $page['body']);
        $this->assertStringContainsString('No pending local migrations', $page['body']);
        $this->assertStringNotContainsString('Invalid update file', $page['body']);
    }

    public function completedFiles(): array { return [['updateDb.v30.4.sql'], ['updateDb.v30.2.sql']]; }

    public function testSuccessfulUpdateUsesRedirectAndDoesNotRepeatOnRefreshOrResubmission()
    {
        $this->setState(['version' => '30.3']);
        $this->assertSame(303, $this->request(['updateFile' => 'updateDb.v30.4.sql'])['status']);
        $this->assertSame('30.4', $this->state()['version']);
        $this->assertCount(2, $this->state()['queries']);
        $this->assertSame(1, $this->state()['cacheClears']);
        $this->assertSame(200, $this->request()['status']);
        $this->assertSame(303, $this->request(['updateFile' => 'updateDb.v30.4.sql'])['status']);
        $this->assertCount(2, $this->state()['queries']);
    }

    /** @dataProvider invalidFiles */
    public function testInvalidFilesAreRejectedBeforeRenderingTheDashboardOrChangingData($filename)
    {
        $this->fixture->write('updatedb/updateDb.v99.9.sql', "UPDATE configurations SET version = '99.9';\n");
        $page = $this->request(['updateFile' => $filename]);
        $this->assertSame(403, $page['status']);
        $this->assertStringContainsString('Invalid update file', $page['body']);
        $this->assertStringNotContainsString('version-dashboard', $page['body']);
        $this->assertSame([], $this->state()['queries']);
        $this->assertSame(0, $this->state()['cacheClears']);
    }

    public function invalidFiles(): array
    {
        return [['../updatedb/updateDb.v30.4.sql'], ['updateDb.v99.9.sql'], [['updateDb.v30.4.sql']]];
    }

    public function testNonAdministratorCannotSubmitAnyUpdate()
    {
        $this->setState(['admin' => false, 'version' => '30.3']);
        $this->assertSame(403, $this->request(['updateFile' => 'updateDb.v30.4.sql'])['status']);
        $this->assertSame([], $this->state()['queries']);
        $this->assertSame(0, $this->state()['cacheClears']);
    }

    public function testSqlFailureKeepsTheStyledPageAndOffersThePendingUpdateAgain()
    {
        $this->setState(['version' => '30.3', 'failure' => true]);
        $page = $this->request(['updateFile' => 'updateDb.v30.4.sql']);
        $this->assertSame(200, $page['status']);
        $this->assertStringContainsString('/view/css/update.css?cache=fixture', $page['body']);
        $this->assertStringContainsString('The database update failed.', $page['body']);
        $this->assertStringContainsString('Update Now', $page['body']);
        $this->assertSame('30.3', $this->state()['version']);
        $this->assertCount(1, $this->state()['queries']);
        $this->assertSame('', $page['redirect']);
    }
}
