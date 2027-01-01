const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const php = read('view/trending.php');
const css = read('view/css/trendingFilters.css');

function categoryNav() {
    const start = php.indexOf('<nav id="trendingCategoryChips"');
    const end = php.indexOf('</nav>', start);
    assert.ok(start > php.indexOf('</form>'), 'Category navigation follows the filter form');
    assert.ok(end > start && end < php.indexOf('id="trendingActiveFilters"'));
    assert.ok(php.slice(php.indexOf('</form>'), start).includes('if (!empty($trendingCategories))'));
    return php.slice(start, end);
}

test('category links share the translated select options and selection state', () => {
    const nav = categoryNav();
    assert.ok(php.includes("'cat' => [__('Category'), ['' => __('All')] + $trendingCategories]"));
    assert.ok(nav.includes("xss_esc($trendingChoices['cat'][0])"));
    assert.ok(nav.includes("foreach ($trendingChoices['cat'][1] as $categoryValue => $categoryLabel)"));
    assert.ok(nav.includes('$categoryValue = (string) $categoryValue;'));
    assert.ok(nav.includes("$categoryActive = ($trendingFilters['cat'] ?? '') === $categoryValue;"));
    assert.ok(nav.includes("$categoryActive ? 'btn-primary active' : 'btn-default'"));
    assert.ok(nav.includes(`$categoryActive ? ' aria-current="true"' : ''`));
    assert.ok(nav.includes('xss_esc($categoryLabel)'));
    assert.ok(!nav.includes('tabindex='));
});

test('links retain validated filters including sort and omit pagination', () => {
    const nav = categoryNav();
    const choices = php.slice(php.indexOf('$trendingChoices = ['), php.indexOf('$trendingFilters = [];'));
    const keys = choices.split('\n').map(line => line.trim().split("'")[1]).filter(Boolean);
    for (const key of ['type', 'cat', 'range', 'order']) {
        assert.ok(keys.includes(key), key + ' remains available');
    }
    assert.ok(!keys.includes('current') && !keys.includes('page'));
    assert.ok(nav.includes('$categoryFilters = $trendingFilters;'));
    assert.ok(nav.includes("if ($categoryValue === '')"));
    assert.ok(nav.includes("unset($categoryFilters['cat']);"));
    assert.ok(nav.includes("$categoryFilters['cat'] = $categoryValue;"));
    assert.ok(nav.includes("$trendingURL . ($categoryFilters ? '?' . http_build_query($categoryFilters, '', '&', PHP_QUERY_RFC3986) : '')"));
    assert.ok(nav.includes('href="<?php echo xss_esc($categoryURL); ?>"'));
    assert.ok(!nav.includes('$_GET') && !nav.includes('$_REQUEST'));
});

function declarations(selector) {
    const start = css.indexOf(selector + ' {');
    assert.notEqual(start, -1, selector);
    const body = css.slice(css.indexOf('{', start) + 1, css.indexOf('}', start));
    return Object.fromEntries(body.split(';').map(s => s.trim()).filter(Boolean).map(s => s.split(':').map(v => v.trim())));
}

test('chips stay on one scrollable row with visible keyboard focus and touch targets', () => {
    const row = declarations('.trending-category-chips');
    const list = declarations('.trending-category-chips ul');
    const link = declarations('.trending-category-chips .btn');
    assert.equal(row['overflow-x'], 'auto');
    assert.equal(row['white-space'], 'nowrap');
    assert.equal(row['scrollbar-width'], 'thin');
    assert.equal(list.display, 'flex');
    assert.equal(list['flex-wrap'] || 'nowrap', 'nowrap');
    assert.equal(declarations('.trending-category-chips li').flex, '0 0 auto');
    assert.ok(parseFloat(link['min-height']) >= 36);
    assert.ok(parseFloat(declarations('.trending-category-chips .btn:focus-visible').outline) >= 2);
    const mobile = css.slice(css.indexOf('@media (max-width: 767px)'));
    assert.ok(mobile.includes('.trending-category-chips .btn {\n        min-height: 44px;'));
    const reduced = css.slice(css.indexOf('@media (prefers-reduced-motion: reduce)'));
    assert.ok(reduced.includes('.trending-category-chips .btn,') && reduced.includes('transition: none;'));
});
