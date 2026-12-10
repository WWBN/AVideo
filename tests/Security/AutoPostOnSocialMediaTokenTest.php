<?php

use PHPUnit\Framework\TestCase;

/**
 * GHSA-rmw8-79xr-8xpc: plugin/AutoPostOnSocialMedia/post.json.php and autopost.json.php accepted any getToken()
 * value, including the globalToken every public page renders, so a visitor could make the site post any video to
 * its social accounts. They now accept, besides CLI and an admin session, only the token Scheduler::run() adds to
 * the callback URL (getToken(60, 'SchedulerCallback')), which they also refused before, breaking scheduled posts.
 * Runs the real endpoint files in a child process (tests/fixtures/autopost-social-media-endpoints.php).
 */
class AutoPostOnSocialMediaTokenTest extends TestCase
{
    private function runEndpoint(array $scenario): array
    {
        $command = [PHP_BINARY, dirname(__DIR__) . '/fixtures/autopost-social-media-endpoints.php', base64_encode(json_encode($scenario))];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $this->assertSame(0, $exitCode, $stdout . $stderr);
        $response = json_decode($stdout, true);
        $this->assertIsArray($response, $stdout . $stderr);
        return $response;
    }

    /** @dataProvider refusedRequests */
    public function testRequestsWithoutSchedulerTokenAreRefused(array $scenario, array $expected): void
    {
        $this->assertSame($expected, $this->runEndpoint($scenario));
    }

    public function refusedRequests(): array
    {
        $post = ['error' => true, 'msg' => 'Forbbiden', 'videos_id' => 0];
        $autopost = ['error' => true, 'msg' => 'Forbbiden'];
        return [
            'post with page globalToken' => [['endpoint' => 'post', 'token' => 'page', 'videos_id' => 7], $post],
            'post with daily page token' => [['endpoint' => 'post', 'token' => 'pageDaily', 'videos_id' => 7], $post],
            'post with token for another purpose' => [['endpoint' => 'post', 'token' => 'otherPurpose', 'videos_id' => 7], $post],
            'post without token' => [['endpoint' => 'post', 'videos_id' => 7], $post],
            'autopost with page globalToken' => [['endpoint' => 'autopost', 'token' => 'page'], $autopost],
            'autopost with daily page token' => [['endpoint' => 'autopost', 'token' => 'pageDaily'], $autopost],
            'autopost without token' => [['endpoint' => 'autopost'], $autopost],
        ];
    }

    /** @dataProvider allowedRequests */
    public function testLegitimateCallersStillPost(array $scenario, int $videosId): void
    {
        $response = $this->runEndpoint($scenario);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame($videosId, $response['videos_id']);
        $this->assertSame(['posted' => $videosId], $response['response']);
    }

    public function allowedRequests(): array
    {
        return [
            // Scheduler::run() calls autopost.json.php, which includes post.json.php in the same request
            'scheduler callback to autopost' => [['endpoint' => 'autopost', 'token' => 'scheduler'], 42],
            'scheduler token on post' => [['endpoint' => 'post', 'token' => 'scheduler', 'videos_id' => 7], 7],
            // "Post On Twitter" and "Autopost now" buttons use the admin session, no token
            'admin post button' => [['endpoint' => 'post', 'admin' => true, 'videos_id' => 7], 7],
            'admin autopost now button' => [['endpoint' => 'autopost', 'admin' => true], 42],
            'command line with video id argument' => [['endpoint' => 'post', 'cli' => true, 'argv1' => '9'], 9],
        ];
    }
}
