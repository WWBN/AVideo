const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const view = read('view/videosList.php');
const css = read('view/css/videosList.css');

function between(source, start, end) {
    const first = source.indexOf(start);
    assert.ok(first >= 0, `Missing ${start}`);
    const last = source.indexOf(end, first + start.length);
    assert.ok(last > first, `Missing ${end}`);
    return source.slice(first + start.length, last);
}

test('empty results contain translated actions and respect channel removal settings', () => {
    const items = between(view, '<div id="videosListItems"', '<script>');
    const empty = between(items, "if ($getVideosListItem === '') {", 'echo $getVideosListItem;');
    assert.ok(empty.includes('fas fa-film'));
    assert.ok(empty.includes("xss_esc(__('No videos found'))"));
    assert.ok(empty.includes('videosListEmptyActions'));
    const conditional = between(empty, "if (!empty($_GET['channelName'])", '<?php } ?>');
    assert.ok(conditional.includes("&& is_string($_GET['channelName'])"));
    assert.ok(conditional.includes('&& empty($advancedCustomUser->hideRemoveChannelFromModeYoutube)'));
    assert.ok(conditional.includes('<button type="button" class="btn btn-default videosListClearFilter"'));
    assert.ok(conditional.includes("xss_esc(__('Clear filters'))"));
    assert.ok(conditional.includes('fas fa-times'));
    const always = empty.slice(empty.indexOf('<?php } ?>') + '<?php } ?>'.length);
    assert.ok(always.includes("xss_esc($global['webSiteRootURL'] . 'trending')"));
    assert.ok(always.includes("xss_esc(__('Trending'))"));
    assert.ok(!empty.includes('tabindex='));
});

test('delegated reset removes only channelName and preserves the video URL', () => {
    const script = between(view, '<script>', '</script>');
    const start = script.indexOf("$(document).on('click', '.videosListClearFilter'");
    assert.ok(start >= 0, 'Missing delegated reset handler');
    const end = script.indexOf('});', start);
    assert.ok(end > start);
    const document = {};
    const destinations = [];
    const location = { href: '', assign: url => destinations.push(url) };
    let click;
    const $ = target => {
        assert.equal(target, document);
        return { on(event, selector, handler) {
            assert.equal(event, 'click');
            assert.equal(selector, '.videosListClearFilter');
            click = handler;
        } };
    };
    vm.runInNewContext(script.slice(start, end + 3), { $, document, URL, window: { location } });
    assert.equal(typeof click, 'function');
    assert.equal(destinations.length, 0);
    const video = 'https://example.test/sub/video/1/lab-video-with-chapters';
    location.href = video + '?channelName=viewer';
    click();
    location.href = video + '?sortBy=newest&channelName=one&tag=a%26b&channelName=two#comments';
    click();
    assert.deepEqual(destinations, [video, video + '?sortBy=newest&tag=a%26b#comments']);
});

test('empty actions wrap and retain large touch targets', () => {
    const row = between(css, '#videosListItems .videosListEmptyActions {', '}');
    assert.ok(row.includes('display: flex'));
    assert.ok(row.includes('flex-wrap: wrap'));
    assert.ok(row.includes('justify-content: center'));
    const buttons = between(css, '#videosListItems .videosListEmptyActions > .btn {', '}');
    assert.ok(buttons.includes('min-height: 44px'));
    assert.ok(buttons.includes('max-width: 100%'));
    assert.ok(buttons.includes('white-space: normal'));
    assert.ok(buttons.includes('overflow-wrap: anywhere'));
});
