const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const php = read('view/trending.php');
const css = read('view/css/trendingFilters.css');
const formEnd = php.indexOf('</form>', php.indexOf('id="trendingFilters"'));
const results = php.indexOf('if ($trendingEmpty)', formEnd);
const chips = php.slice(formEnd, results);

test('active chips appear after the form and before either results state', () => {
    assert.ok(formEnd >= 0 && results > formEnd);
    const guard = chips.indexOf('if (!empty($trendingFilters))');
    const list = chips.indexOf('id="trendingActiveFilters"');
    const loop = chips.indexOf('foreach ($trendingFilters as $filterName => $filterValue)');
    const item = chips.indexOf('class="trending-chip label label-default"');
    assert.ok(guard >= 0 && guard < list && list < loop && loop < item);
    assert.ok(chips.includes('if (!isset($trendingChoices[$filterName][1][$filterValue]))'));
    assert.ok(chips.includes('$chipLabel = $trendingChoices[$filterName][1][$filterValue];'));
    assert.ok(chips.includes('<span><?php echo xss_esc($chipLabel); ?></span>'));
    assert.ok(chips.includes('aria-label="<?php echo xss_esc($chipLabel); ?>"'));
    assert.ok(chips.includes('title="<?php echo xss_esc($chipLabel); ?>"'));
    assert.ok(chips.includes('&times;</a>'));
});

test('each removal URL is built from a fresh copy of validated filters without pagination', () => {
    const copy = chips.indexOf('$remaining = $trendingFilters;');
    const remove = chips.indexOf('unset($remaining[$filterName]);');
    const build = chips.indexOf("$removeURL = $trendingURL . ($remaining ? '?' . http_build_query($remaining, '', '&', PHP_QUERY_RFC3986) : '');");
    const link = chips.indexOf('<a class="trending-chip-remove" href="<?php echo xss_esc($removeURL); ?>"');
    assert.ok(copy >= 0 && copy < remove && remove < build && build < link);
    for (const unwanted of ['$_GET', '$_REQUEST', 'current=', '$trendingPageURL', 'unset($trendingFilters']) {
        assert.ok(!chips.includes(unwanted), unwanted);
    }
});

function declarations(sheet, selector) {
    const start = sheet.indexOf(selector + ' {');
    assert.ok(start >= 0, selector);
    const body = sheet.slice(sheet.indexOf('{', start) + 1, sheet.indexOf('}', start));
    return Object.fromEntries(body.split(';').filter(part => part.trim()).map(part => part.split(':').map(value => value.trim())));
}

test('chips wrap and preserve reachable removal targets at both breakpoints', () => {
    const list = declarations(css, '.trending-chips');
    assert.equal(list.display, 'flex');
    assert.equal(list['flex-wrap'], 'wrap');
    const chip = declarations(css, '.trending-chip.label');
    assert.equal(chip['white-space'], 'normal');
    assert.equal(chip['overflow-wrap'], 'anywhere');
    const mobile = css.indexOf('@media (max-width: 767px)');
    assert.ok(mobile > 0);
    const selector = '.trending-chip .trending-chip-remove';
    const desktopTarget = declarations(css.slice(0, mobile), selector);
    const phoneTarget = {...desktopTarget, ...declarations(css.slice(mobile), selector)};
    for (const [target, minimum] of [[desktopTarget, 24], [phoneTarget, 36]]) {
        assert.equal(target.flex, 'none');
        assert.ok(parseFloat(target['min-width']) >= minimum);
        assert.ok(parseFloat(target['min-height']) >= minimum);
    }
    const focus = css.indexOf('.trending-chip-remove:focus-visible');
    assert.ok(focus >= 0);
    assert.ok(css.slice(focus, css.indexOf('}', focus)).includes('outline: 2px solid currentColor;'));
});
