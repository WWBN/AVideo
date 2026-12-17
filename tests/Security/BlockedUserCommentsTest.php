<?php

use PHPUnit\Framework\TestCase;

/**
 * ReportVideo "block user" applies to comments on the website (maintainer decision 2026-12-17, GHSA-r66g-vm4m-m29q):
 * the blocker does not see the blocked user's comments/replies in viewer lists, and a video owner's block refuses
 * new comments/replies from that user (site and API). Admins are never refused; a disabled plugin changes nothing.
 * Runs the production endpoints/methods through tests/block-user-comments-regression.php.
 */
class BlockedUserCommentsTest extends TestCase
{
    // viewer 7 (also owner of video 91) blocked user 9
    private const BLOCKS = ['7' => [9]];

    private function run_scenario(array $scenario): array
    {
        $output = [];
        $exitCode = 0;
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/block-user-comments-regression.php')
            . ' ' . escapeshellarg(base64_encode(json_encode($scenario))) . ' 2>&1';
        exec($command, $output, $exitCode);
        $text = implode("\n", $output);
        $this->assertSame(0, $exitCode, $text);
        $result = json_decode($text, true);
        $this->assertIsArray($result, $text);
        $this->assertIsArray($result['output'], $text);
        return $result;
    }

    /**
     * Executes the production comment loader of view/videoComments.php and its AJAX callbacks in Node,
     * feeding it endpoint responses ($pages); $steps is the JavaScript that drives it and asserts.
     */
    private function runCommentsLoader(array $pages, string $steps): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/view/videoComments.php');
        $start = strpos($source, '        var lastLoadedPage =');
        $end = strpos($source, '        function saveComment()', $start);
        $saveStart = strpos($source, '        var commentSavePending =', $end);
        $saveEnd = strpos($source, '        function pinComment(', $saveStart);
        $loader = preg_replace('/<\?php.*?\?>/s', '"translated"',
            substr($source, $start, $end - $start) . substr($source, $saveStart, $saveEnd - $saveStart));
        $script = <<<'JS'
const assert = require('node:assert/strict');
const elements = new Map(), added = [];
let pending;
function $(selector) {
    if (!elements.has(selector)) elements.set(selector, {
        visible: true, val() { return ''; },
        prop() { return this; }, text(value) { this.label = value; return this; }, empty() { added.length = 0; return this; },
        find() { return { length: added.length }; },
        show() { this.visible = true; return this; },
        toggle(value) { this.visible = value; return this; }
    });
    return elements.get(selector);
}
$.ajax = options => { pending = options; };
const webSiteRootURL = '/', commentVideos_id = 91;
const modal = { showPleaseWait() {}, hidePleaseWait() {} };
function avideoResponse() {}
function empty(value) { return !value; }
function addQueryStringParameter(url, key, value) { return url + '&' + key + '=' + value; }
function addComment(row) { added.push(row.id); }
JS;
        $script .= "\n" . $loader . "\nconst pages = " . json_encode($pages) . ";\n" . $steps;
        $process = proc_open(['node', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $output);
    }

    private function videoPageRows(): array
    {
        return [
            ['id' => 1, 'users_id' => 9, 'responses' => []],
            ['id' => 2, 'users_id' => 8, 'responses' => [
                ['id' => 3, 'users_id' => 9, 'responses' => []],
                ['id' => 4, 'users_id' => 8, 'responses' => [['id' => 5, 'users_id' => 9, 'responses' => []]]],
            ]],
        ];
    }

    public function testVideoPageListHidesBlockedAuthorsAndTheirReplies(): void
    {
        $result = $this->run_scenario(['endpoint' => 'comments', 'blocks' => self::BLOCKS, 'rows' => $this->videoPageRows(), 'request' => ['video_id' => 91]]);
        $rows = $result['output']['rows'];
        $this->assertSame([2], array_column($rows, 'id'));
        $this->assertSame([4], array_column($rows[0]['responses'], 'id'));
        $this->assertSame([], $rows[0]['responses'][0]['responses']);
        // pagination still uses the SQL total
        $this->assertSame(2, $result['output']['total']);
    }

    public function testVideoPageRepliesRequestHidesBlockedAuthors(): void
    {
        $replies = [['id' => 3, 'users_id' => 9, 'responses' => []], ['id' => 4, 'users_id' => 8, 'responses' => []]];
        $result = $this->run_scenario(['endpoint' => 'comments', 'blocks' => self::BLOCKS, 'rows' => $replies, 'request' => ['video_id' => 91, 'comments_id' => 2]]);
        $this->assertSame([4], array_column($result['output']['rows'], 'id'));
    }

    public function testFilteredEmptyPageKeepsLaterCommentsReachable(): void
    {
        $firstPage = $this->run_scenario([
            'endpoint' => 'comments', 'blocks' => self::BLOCKS,
            'rows' => array_fill(0, 10, ['id' => 1, 'users_id' => 9, 'responses' => []]),
            'total' => 11, 'request' => ['video_id' => 91],
        ]);
        $lastPage = $this->run_scenario([
            'endpoint' => 'comments', 'blocks' => self::BLOCKS,
            'rows' => [['id' => 11, 'users_id' => 8, 'responses' => []]],
            'total' => 11, 'request' => ['video_id' => 91],
        ]);
        $this->assertSame([], $firstPage['output']['rows']);

        $this->runCommentsLoader([$firstPage['output'], $lastPage['output']], <<<'JS'
getComments(0, 1);
pending.success(pages[0]);
pending.complete();
assert.equal($('#commentLoadMoreBtn').visible, true, 'A filtered empty page must allow loading later comments');
getComments(0, lastLoadedPage + 1);
assert.match(pending.url, /&current=2$/);
pending.success(pages[1]);
pending.complete();
assert.deepEqual(added, [11]);
assert.equal($('#commentLoadMoreBtn').visible, false, 'The final SQL page must hide Load more');
JS);
    }

    public function testEmptyPageWithNothingHiddenEndsLoadMore(): void
    {
        // getTotalComments() also counts comments of inactive users, which getAllComments() never returns:
        // 25 counted, 5 listed. An empty page that the block filter did not empty is the end of the list.
        $firstPage = $this->run_scenario([
            'endpoint' => 'comments', 'blocks' => self::BLOCKS,
            'rows' => array_fill(0, 5, ['id' => 1, 'users_id' => 8, 'responses' => []]),
            'total' => 25, 'request' => ['video_id' => 91],
        ]);
        $emptyPage = $this->run_scenario([
            'endpoint' => 'comments', 'blocks' => self::BLOCKS, 'rows' => [], 'total' => 25, 'request' => ['video_id' => 91],
        ]);
        $this->runCommentsLoader([$firstPage['output'], $emptyPage['output']], <<<'JS'
getComments(0, 1);
pending.success(pages[0]);
pending.complete();
getComments(0, lastLoadedPage + 1);
pending.success(pages[1]);
pending.complete();
assert.equal($('#commentLoadMoreBtn').visible, false, 'An empty page with nothing hidden must hide Load more');
JS);
    }

    public function testEmptyStateAfterFilteringAndReload(): void
    {
        $this->runCommentsLoader([
            ['rows' => [], 'hiddenRows' => 10, 'total' => 11, 'rowCount' => 10],
            ['rows' => [], 'hiddenRows' => 1, 'total' => 11, 'rowCount' => 10],
            ['rows' => [['id' => 5]], 'hiddenRows' => 0, 'total' => 11, 'rowCount' => 10],
            ['rows' => [], 'hiddenRows' => 0, 'total' => 0, 'rowCount' => 10],
            ['rows' => [], 'hiddenRows' => 0, 'total' => 11, 'rowCount' => 10],
        ], <<<'JS'
function load(index, page) {
    getComments(0, page);
    pending.success(pages[index]);
    pending.complete();
}
load(0, 1);
assert.equal($('#commentStatus').label, '');
load(1, 2);
assert.equal($('#commentLoadMoreBtn').visible, false);
assert.equal($('#commentStatus').label, 'translated', 'All pages hidden should show the empty state');
load(2, 1);
load(1, 2);
assert.equal($('#commentStatus').label, '', 'A visible earlier comment still exists');
load(4, 1);
assert.equal($('#commentStatus').label, '', 'An unfiltered nonzero total keeps the previous status');
load(0, 1);
load(4, 2);
assert.equal($('#commentStatus').label, 'translated', 'A filtered list may end with an inactive-only page');
load(3, 1);
assert.equal($('#commentStatus').label, 'translated');
assert.equal($('#commentLoadMoreBtn').visible, false);
JS);
    }

    public function testShortFilteredPageEndsDespiteInactiveAuthorsInTotal(): void
    {
        $page = $this->run_scenario([
            'endpoint' => 'comments', 'blocks' => self::BLOCKS, 'request' => ['video_id' => 91],
            'rows' => [['id' => 1, 'users_id' => 9]], 'total' => 25,
        ]);
        $this->runCommentsLoader([$page['output']], <<<'JS'
getComments(0, 1);
pending.success(pages[0]);
pending.complete();
assert.equal($('#commentLoadMoreBtn').visible, false, 'A short SQL page has no next page');
assert.equal($('#commentStatus').label, 'translated');
JS);
    }

    public function testPostingClearsFilteredEmptyStateOnlyOnSuccess(): void
    {
        $this->runCommentsLoader([['rows' => [], 'hiddenRows' => 1, 'total' => 1, 'rowCount' => 10]], <<<'JS'
getComments(0, 1);
pending.success(pages[0]);
pending.complete();
assert.equal($('#commentStatus').label, 'translated');
_saveComment('first post', 91, 0, 0);
pending.success({error: true});
pending.complete();
assert.equal($('#commentStatus').label, 'translated');
_saveComment('second post', 91, 0, 0);
pending.success({error: false, comment: {id: 12}, replyed_to: 0});
pending.complete();
assert.deepEqual(added, [12]);
assert.equal($('#commentStatus').label, '', 'The new visible comment replaces the empty state');
JS);
    }

    public function testLargeBlockListFiltersSiteButKeepsLegacyApiOutput(): void
    {
        $scenario = ['blocks' => self::BLOCKS, 'largeList' => true, 'rows' => $this->videoPageRows(), 'request' => ['video_id' => 91]];
        $this->assertSame($scenario['rows'], $this->run_scenario(['endpoint' => 'apiFilter'] + $scenario)['output']);
        $result = $this->run_scenario(['endpoint' => 'comments'] + $scenario);
        $this->assertSame(1, $result['blockReads'], 'Read a large block list only once per tree');
        $rows = $result['output']['rows'];
        $this->assertSame([2], array_column($rows, 'id'));
        $this->assertSame([4], array_column($rows[0]['responses'], 'id'));
        $scenario['rows'] = [$scenario['rows'][1]];
        $scenario['rows'][0]['users_id'] = 7;
        $posted = $this->run_scenario(['endpoint' => 'myComments'] + $scenario)['output']['rows'];
        $this->assertSame([4], array_column($posted[0]['responses'], 'id'));
    }

    public function testCommentsManagerIsNotFiltered(): void
    {
        $result = $this->run_scenario(['endpoint' => 'comments', 'blocks' => self::BLOCKS, 'canAdminComment' => true, 'rows' => $this->videoPageRows(), 'request' => ['video_id' => 0]]);
        $this->assertSame($this->videoPageRows(), $result['output']['rows']);
        $this->assertSame(0, $result['output']['hiddenRows']);
    }

    public function testDisabledPluginLeavesVideoPageListUnchanged(): void
    {
        $result = $this->run_scenario(['endpoint' => 'comments', 'pluginEnabled' => false, 'blocks' => self::BLOCKS, 'rows' => $this->videoPageRows(), 'request' => ['video_id' => 91]]);
        $this->assertSame($this->videoPageRows(), $result['output']['rows']);
        $this->assertSame(0, $result['output']['hiddenRows']);
    }

    public function testLoggedOutViewerListIsUnchanged(): void
    {
        $rows = $this->videoPageRows();
        $result = $this->run_scenario(['endpoint' => 'comments', 'viewer' => 0, 'blocks' => self::BLOCKS, 'rows' => $rows, 'request' => ['video_id' => 91]]);
        $this->assertSame($rows, $result['output']['rows']);
    }

    public function testSingleCommentForEditIsNotFiltered(): void
    {
        $result = $this->run_scenario(['endpoint' => 'comments', 'blocks' => ['7' => [8]], 'request' => ['video_id' => 91, 'id' => 3]]);
        $this->assertSame([3], array_column($result['output']['rows'], 'id'));
        $this->assertSame(0, $result['output']['hiddenRows']);
    }

    public function testAdminAllCommentsModerationListIsNotFiltered(): void
    {
        $rows = $this->videoPageRows();
        $result = $this->run_scenario(['endpoint' => 'myComments', 'admin' => true, 'blocks' => self::BLOCKS, 'rows' => $rows, 'request' => ['type' => 'all']]);
        $this->assertSame($rows, $result['output']['rows']);
    }

    /** @dataProvider videosWithoutBlockedOwner */
    public function testMissingVideoOrOwnerDoesNotRefuseComment($videoId, array $owners): void
    {
        $result = $this->run_scenario(['endpoint' => 'ownerBlockCheck', 'viewer' => 9, 'blocks' => self::BLOCKS, 'owners' => $owners, 'request' => ['videos_id' => $videoId]]);
        $this->assertFalse($result['output']['blocked']);
    }

    public function videosWithoutBlockedOwner(): array
    {
        return [
            'missing' => [null, [91 => 7]],
            'zero' => [0, [91 => 7]],
            'invalid' => ['invalid', [91 => 7]],
            'negative' => [-1, [91 => 7]],
            'not found' => [404, [91 => 7]],
            'no owner' => [91, [91 => 0]],
        ];
    }

    public function testMyPostedCommentsHideRepliesFromBlockedAuthors(): void
    {
        $rows = [['id' => 10, 'users_id' => 7, 'responses' => [['id' => 11, 'users_id' => 9, 'responses' => []], ['id' => 12, 'users_id' => 8, 'responses' => []]]]];
        $result = $this->run_scenario(['endpoint' => 'myComments', 'blocks' => self::BLOCKS, 'rows' => $rows, 'request' => ['type' => 'posted']]);
        $this->assertSame([12], array_column($result['output']['rows'][0]['responses'], 'id'));

        // comments received on my videos is the owner's moderation list
        $result = $this->run_scenario(['endpoint' => 'myComments', 'blocks' => self::BLOCKS, 'rows' => $rows, 'request' => ['type' => 'received']]);
        $this->assertSame($rows, $result['output']['rows']);
    }

    /** @dataProvider addCommentRequests */
    public function testSiteAddComment(array $scenario, bool $refused): void
    {
        $result = $this->run_scenario($scenario + ['endpoint' => 'commentAddNew', 'blocks' => self::BLOCKS]);
        $this->assertSame($refused, $result['output']['error'], $result['raw']);
        if ($refused) {
            $this->assertSame('You cannot comment on this video', $result['output']['msg']);
            $this->assertSame([], $result['saved']);
            $expected = ['_avideo_last_comment' => 0, '_avideo_count_comments_91' => 0];
            $expected['_avideo_count_comments_' . ($scenario['request']['video'] ?? 91)] = 0;
            $this->assertSame($expected, $result['commentsSession']);
        } else {
            $this->assertCount(1, $result['saved']);
        }
    }

    public function addCommentRequests(): array
    {
        return [
            'blocked user new comment' => [['viewer' => 9, 'request' => ['video' => 91, 'comment' => 'hello there']], true],
            'blocked user reply' => [['viewer' => 9, 'request' => ['video' => 91, 'comments_id' => 2, 'comment' => 'hello there']], true],
            'blocked on parent video only' => [['viewer' => 9, 'owners' => [91 => 7, 92 => 8], 'request' => ['video' => 92, 'comments_id' => 2, 'comment' => 'hello there']], true],
            'block after 1000 others' => [['viewer' => 9, 'largeList' => true, 'request' => ['video' => 91, 'comment' => 'hello there']], true],
            'ordinary reply without video id' => [['viewer' => 8, 'request' => ['comments_id' => 2, 'comment' => 'hello there']], false],
            'blocked user reply without video id' => [['viewer' => 9, 'request' => ['comments_id' => 2, 'comment' => 'hello there']], true],
            'blocked user edits an existing comment' => [['viewer' => 9, 'request' => ['video' => 91, 'id' => 3, 'comment' => 'edited text']], false],
            'blocked admin is never refused' => [['viewer' => 9, 'admin' => true, 'request' => ['video' => 91, 'comment' => 'hello there']], false],
            'plugin disabled' => [['viewer' => 9, 'pluginEnabled' => false, 'request' => ['video' => 91, 'comment' => 'hello there']], false],
            'user not blocked' => [['viewer' => 8, 'request' => ['video' => 91, 'comment' => 'hello there']], false],
            'owner on own video' => [['viewer' => 7, 'request' => ['video' => 91, 'comment' => 'hello there']], false],
        ];
    }

    /** @dataProvider apiCommentRequests */
    public function testApiSetComment(array $scenario, bool $refused): void
    {
        $result = $this->run_scenario($scenario + ['endpoint' => 'apiSetComment', 'blocks' => self::BLOCKS]);
        $this->assertSame($refused, $result['output']['error']);
        if ($refused) {
            $this->assertSame('You cannot comment on this video', $result['output']['msg']);
            $this->assertSame([], $result['saved']);
        } else {
            $this->assertCount(1, $result['saved']);
        }
    }

    public function apiCommentRequests(): array
    {
        return [
            'blocked user new comment' => [['viewer' => 9, 'request' => ['videos_id' => 91, 'comment' => 'hello there']], true],
            'blocked on parent video only' => [['viewer' => 9, 'owners' => [91 => 7, 92 => 8], 'request' => ['videos_id' => 92, 'comments_id' => 2, 'comment' => 'hello there']], true],
            'block after 1000 others' => [['viewer' => 9, 'largeList' => true, 'request' => ['videos_id' => 91, 'comment' => 'hello there']], true],
            'ordinary reply' => [['viewer' => 8, 'request' => ['videos_id' => 91, 'comments_id' => 2, 'comment' => 'hello there']], false],
            'blocked user reply' => [['viewer' => 9, 'request' => ['videos_id' => 91, 'comments_id' => 2, 'comment' => 'hello there']], true],
            'blocked user edits an existing comment' => [['viewer' => 9, 'request' => ['videos_id' => 91, 'id' => 3, 'comment' => 'edited text']], false],
            'blocked admin is never refused' => [['viewer' => 9, 'admin' => true, 'request' => ['videos_id' => 91, 'comment' => 'hello there']], false],
            'plugin disabled' => [['viewer' => 9, 'pluginEnabled' => false, 'request' => ['videos_id' => 91, 'comment' => 'hello there']], false],
            'user not blocked' => [['viewer' => 8, 'request' => ['videos_id' => 91, 'comment' => 'hello there']], false],
        ];
    }
}
