const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'trending.php'), 'utf8');

test('Trending validates ranking choices and maps them to exclusive video sorts', () => {
    for (const [key, label] of [['hot', 'Hot'], ['views', 'Most watched'], ['popular', 'Most popular']]) {
        assert.ok(source.includes(`'${key}' => __('${label}')`));
    }
    assert.ok(source.includes("'order' => [__('Sort'), $trendingSorts]"));
    assert.ok(source.includes('is_string($filterValue) && $filterValue !== array_key_first($choice[1]) && isset($choice[1][$filterValue])'));
    const start = source.indexOf("$_GET['sort'] = match ($trendingFilters['order'] ?? 'hot')");
    const end = source.indexOf('$total = Video::getTotalVideos');
    assert.ok(start >= 0 && end > start);
    const sort = source.slice(start, end);
    assert.ok(sort.includes("'views' => ['views_count' => 'DESC']"));
    assert.ok(sort.includes("'popular' => ['likes' => 'DESC']"));
    assert.ok(sort.includes("default => ['trending' => 1]"));
    assert.ok(sort.includes("$_POST['sort'] = $_GET['sort']"));
});

test('Hidden views remove the ranking before shared option rendering and validation', () => {
    const start = source.indexOf('$trendingSorts =');
    const end = source.indexOf('$trendingChoices =');
    assert.ok(start >= 0 && end > start);
    assert.ok(source.slice(start, end).includes("if (!empty($advancedCustom->doNotDisplayViews)) {\n    unset($trendingSorts['views']);\n}"));
    assert.ok(source.indexOf('foreach ($trendingChoices as $filterName => $choice)') > end);
});

test('The selected ranking uses the shared form, accessible chip and pagination paths', () => {
    assert.ok(source.includes("$filterName === 'order' ? 'trendingSort'"));
    assert.ok(source.includes('$selectedValue = $trendingFilters[$filterName] ?? array_key_first($filterOptions)'));
    assert.ok(source.includes('$trendingQuery = http_build_query($trendingFilters'));
    assert.ok(source.includes("$trendingQuery . '&') . 'current='"));
    assert.ok(source.includes('$trendingPageURL($i)'));
    assert.ok(source.includes("$trendingPageURL($_REQUEST['current'] + 1)"));
    assert.ok(source.includes('$remaining = $trendingFilters;'));
    assert.ok(source.includes('unset($remaining[$filterName]);'));
    assert.ok(source.includes(`aria-label="<?php echo xss_esc(__('Reset') . ' ' . $chipLabel); ?>"`));
});

test('Submitting Hot omits order while alternative rankings and other filters survive', () => {
    const start = source.indexOf('<script>');
    const end = source.indexOf('</script>', start);
    assert.ok(start >= 0 && end > start);
    let onFormData;
    let onChange;
    const form = {
        addEventListener(name, handler) {
            if (name === 'formdata') onFormData = handler;
        }
    };
    const document = {
        getElementById(id) {
            assert.equal(id, 'trendingFilters');
            return form;
        },
        querySelector() { return null; }
    };
    function $(target) {
        if (target === document) return { ready(callback) { callback(); } };
        assert.equal(target, '#trendingFilters');
        return { on(event, selector, callback) {
            assert.equal(event, 'change');
            assert.equal(selector, 'select');
            onChange = callback;
        } };
    }
    vm.runInNewContext(source.slice(start + '<script>'.length, end), { document, $ });
    assert.equal(typeof onFormData, 'function');
    let submissions = 0;
    onChange.call({ form: { requestSubmit() { submissions++; } } });
    assert.equal(submissions, 1);
    for (const order of ['hot', 'views', 'popular']) {
        const formData = new Map([['type', 'video'], ['range', 'week'], ['cat', 'science'], ['order', order]]);
        onFormData({ formData });
        assert.equal(formData.get('order'), order === 'hot' ? undefined : order);
        assert.equal(formData.get('type'), 'video');
        assert.equal(formData.get('range'), 'week');
        assert.equal(formData.get('cat'), 'science');
    }
});
