const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'view/trending.php'), 'utf8');

function renderScript(next, plugin) {
    const script = source.match(/<script>([\s\S]*?)<\/script\b[^>]*>/i);
    assert.ok(script);
    const events = {};
    const setup = {};
    const document = { querySelector(selector) {
        assert.equal(selector, '.pagination__next');
        return next ? {} : null;
    } };
    function $(selector) {
        if (selector === document) return { ready(fn) { fn(); } };
        if (selector === '#trendingFilters') return { on(event, target, fn) {
            assert.equal(target, 'select');
            events[event] = fn;
        } };
        assert.equal(selector, '.results');
        return { infiniteScroll(options) {
            Object.assign(setup, options);
            return { on(event, fn) { events[event] = fn; } };
        } };
    }
    $.fn = plugin ? { infiniteScroll() {} } : {};
    vm.runInNewContext(script[1], { $, document });
    return { events, setup };
}

test('each native select submits its own form once even without infinite scroll', () => {
    for (const [next, plugin] of [[false, false], [true, false], [false, true], [true, true]]) {
        const { events, setup } = renderScript(next, plugin);
        let submissions = 0;
        for (const name of ['type', 'cat', 'range']) {
            events.change.call({ name, form: { requestSubmit() { submissions++; } } });
        }
        assert.equal(submissions, 3);
        if (next && plugin) {
            assert.equal(setup.path, '.pagination__next');
            assert.equal(setup.append, '.searchResult');
            assert.doesNotThrow(() => events['append.infiniteScroll']());
        } else {
            assert.deepEqual(setup, {});
        }
    }
});

test('time filtering uses the normal listing and restores pagination', () => {
    assert.doesNotMatch(source, /\$trendingArgs\[['"]videosArrayId['"]\]/);
    assert.match(source, /Video::getTotalVideos\(\.\.\.\$trendingArgs\)/);
    assert.match(source, /Video::getAllVideos\(\.\.\.\$trendingArgs\)/);
    assert.match(source, /'today' => 1, 'week' => 7, 'month' => 30/);
    assert.match(source, /created >= DATE_SUB\(NOW\(\), INTERVAL \? DAY\)/);
    assert.match(source, /!empty\(\$recentIds\)[\s\S]*isset\(\$recentIds\[\$row\['id'\]\]\)/);
    assert.match(source, /\$total >= \$trendingOffset[\s\S]*\$videos\[\] = \$row;[\s\S]*\$total\+\+;/);
    assert.match(source, /finally\s*\{[\s\S]*\$_REQUEST\['current'\] = \$trendingPage;[\s\S]*\$_REQUEST\['rowCount'\] = \$trendingPageSize;/);
});

test('the recent-match cutoff preserves the current page and all displayed links', () => {
    const radius = Number(source.match(/\$trendingPageRadius = (\d+);/)?.[1]);
    assert.equal(radius, 5);
    assert.match(source, /\$size = \$trendingPageRadius;/);
    const expression = source.match(/\$trendingWindowLimit = ([^;]+);/)?.[1];
    assert.ok(expression);
    assert.match(expression, /^[\w$()+*\s-]+$/);
    assert.match(source, /\$total\+\+;\s*if \(\$total >= \$trendingWindowLimit\) \{\s*break 2;/);
    for (const page of [1, 2, 6, 12]) {
        const limit = vm.runInNewContext(expression, {
            $trendingPage: page, $trendingPageSize: 10, $trendingPageRadius: radius
        });
        assert.equal(limit, (page + radius - 1) * 10 + 1);
        for (const total of [0, 1, 10, 11, 50, 51, 60, 61, 100, 101, 5000]) {
            const counted = Math.min(total, limit);
            assert.equal(Math.min(Math.ceil(counted / 10), page + radius), Math.min(Math.ceil(total / 10), page + radius));
            assert.equal(counted > page * 10, total > page * 10);
            assert.equal(Math.min(counted, page * 10), Math.min(total, page * 10));
        }
    }
});

test('validated filters and pagination share the same choices', () => {
    assert.match(source, /Category::getAllCategories\([^)]*ignorePagination: true/);
    assert.match(source, /is_string\(\$filterValue\).*isset\(\$choice\[1\]\[\$filterValue\]\)/);
    assert.equal((source.match(/echo \$trendingPageURL\(/g) || []).length, 5);
    assert.match(source, /http_build_query\(\$trendingFilters/);
    assert.match(source, /role="status"/);
    assert.equal((source.match(/tabindex="-1" aria-disabled="true"/g) || []).length, 2);
});

test('an expired page offers filtered recovery only when earlier pages exist', () => {
    const empty = source.match(/<div class="trending-empty[\s\S]*?<\/div>/)?.[0];
    assert.ok(empty);
    const condition = empty.match(/if \((\$pages > 0 && \$_REQUEST\['current'\] > \$pages)\)/)?.[1];
    assert.ok(condition);
    for (const [pages, current, expected] of [[0, 1, false], [0, 3, false], [1, 2, true], [3, 4, true], [3, 3, false]]) {
        assert.equal(vm.runInNewContext(condition, { $pages: pages, $_REQUEST: { current } }), expected);
    }
    assert.match(empty, /echo \$trendingPageURL\(1\);[\s\S]*else[\s\S]*No results found[\s\S]*Clear filters/);
});

test('filter controls have a keyboard focus ring and touch layout', () => {
    const css = fs.readFileSync(path.join(root, 'view/css/trendingFilters.css'), 'utf8');
    assert.match(css, /:focus-visible/);
    assert.match(css, /min-height: 44px/);
    assert.match(css, /prefers-reduced-motion: reduce/);
});
