const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const page = fs.readFileSync(path.join(__dirname, '..', 'view', 'channelBody.php'), 'utf8');
const identity = page.indexOf('<div class="channel-identity">');
const headingEnd = page.indexOf('</h1>', identity);
const social = page.indexOf('<ul class="social-network', headingEnd);
const stats = page.slice(headingEnd, social);

test('channel statistics follow the heading and reuse the tab count', () => {
    assert.ok(identity >= 0 && headingEnd > identity && social > headingEnd);
    assert.ok(stats.includes('<p class="channel-stats text-muted">'));
    assert.ok(stats.includes("$uploadedTotalVideos . ' ' . __('Videos')"));
    assert.ok(page.includes('<span class="badge"><?php echo $uploadedTotalVideos; ?></span>'));
    assert.ok(!stats.includes('Video::getTotalVideos('));
    assert.ok(!stats.includes('Video::getAllVideos('));
    assert.ok(stats.includes('$showChannelVideosTab && !User::hasBLockedUser($user_id)'));
});

test('view totals require an unfiltered complete listing and the display setting', () => {
    const guards = [
        "if ($channelSearch === '' && empty($advancedCustom->doNotDisplayViews)",
        'count($uploadedVideos) === $uploadedTotalVideos',
        "array_column($uploadedVideos, 'views_count')",
        'count($channelViewCounts) === $uploadedTotalVideos',
        "array_filter($channelViewCounts, 'is_numeric')",
        'number_format(array_sum($channelViewCounts))',
        "__('Views')"
    ];
    let previous = -1;
    for (const guard of guards) {
        const position = stats.indexOf(guard);
        assert.ok(position > previous, guard);
        previous = position;
    }
});

test('the date pattern accepts database dates and rejects malformed values', () => {
    const marker = "preg_match('/";
    const start = stats.indexOf(marker);
    assert.ok(start >= 0);
    const end = stats.indexOf("/D', $channelCreated", start);
    assert.ok(end > start);
    const pattern = new RegExp(stats.slice(start + marker.length, end));
    for (const date of ['2022-01-01', '2024-02-29 00:00:00', '2025-12-31 23:59:59']) {
        assert.equal(pattern.exec(date)[1], date.slice(0, 4));
    }
    for (const date of ['', 'yesterday', '2024', '2024-01-01 24:00:00', '2024-01-01 00:60:00', '2024-01-01<script>']) {
        assert.equal(pattern.test(date), false);
    }
    assert.ok(stats.includes('checkdate((int) $channelDate[2], (int) $channelDate[3], (int) $channelDate[1])'));
    assert.ok(stats.includes("__('Joined') . ' ' . $channelDate[1]"));
});

test('the line is escaped, noninteractive and styled independently of available tabs', () => {
    assert.ok(stats.includes('if (!empty($channelStats))'));
    assert.ok(stats.includes('htmlspecialchars($channelStat, ENT_QUOTES | ENT_SUBSTITUTE'));
    assert.ok(stats.includes('<span aria-hidden="true">&middot;</span>'));
    assert.ok(!stats.includes('tabindex'));
    const start = page.indexOf('.channel-layout .channel-identity .channel-stats {');
    assert.ok(start >= 0 && start < identity);
    const css = page.slice(start, page.indexOf('}', start));
    assert.ok(css.includes('flex-wrap: wrap'));
    assert.ok(css.includes('overflow-wrap: anywhere'));
    assert.ok(css.includes('font-size: 13px'));
    assert.ok(!css.includes('color:'));
});

test('mobile statistics can shrink and wrap within the header', () => {
    const start = page.indexOf('.channel-layout .channel-identity .channel-stats > span');
    assert.ok(start >= 0);
    const css = page.slice(start, page.indexOf('}', start));
    for (const declaration of ['min-width: 0', 'max-width: 100%', 'white-space: normal', 'overflow-wrap: anywhere']) {
        assert.ok(css.includes(declaration), declaration);
    }
});
