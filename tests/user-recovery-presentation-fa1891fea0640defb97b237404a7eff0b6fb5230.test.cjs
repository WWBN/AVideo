const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

const read = path => readFileSync(resolve(__dirname, '..', path), 'utf8');
const close = read('view/include/navbarCloseButton.php');
const search = read('view/include/navbarSearch.php').split('<script>')[0];
const css = read('view/css/navbar.css').replace(/\/\*[\s\S]*?\*\//g, '');

function tags(markup, name) {
    const safe = markup.replace(/<\?php[\s\S]*?\?>/g, php => {
        const translation = /__\(\s*['"](\w+)['"]\s*\)/.exec(php);
        return translation ? 'translated-' + translation[1] : 'php';
    });
    return Array.from(safe.matchAll(new RegExp('<' + name + '\\b([^>]*)>', 'gi')), match =>
        Object.fromEntries(Array.from(match[1].matchAll(/([\w:-]+)\s*=\s*(["'])(.*?)\2/g), a => [a[1], a[3]])));
}

test('The dedicated close link has a localized accessible name and a decorative icon', () => {
    const link = tags(close, 'a').find(t => t.id === 'buttonMyNavbar');
    assert.equal(link?.['aria-label'], 'translated-Close');
    assert.match(close, /htmlspecialchars\(\s*__\('Close'\),\s*ENT_QUOTES,\s*'UTF-8'\)/);
    assert.equal(tags(close, 'i').find(t => t.class?.split(/\s+/).includes('fa-times'))?.['aria-hidden'], 'true');
});

test('Search controls retain their translated names in all icon states', () => {
    const buttons = tags(search, 'button');
    assert.equal(buttons.find(t => t['aria-controls'] === 'mysearch')?.['aria-label'], 'translated-Search');
    assert.equal(buttons.find(t => t.id === 'filterButton')?.['aria-label'], 'translated-Filters');
    assert.equal(buttons.find(t => t.id === 'buttonSearch')?.['aria-label'], 'translated-Search');
    assert.equal(tags(search, 'input').find(t => t.id === 'searchFormInput')?.['aria-label'], 'translated-Search');
    const icons = [...tags(search, 'i'), ...tags(search, 'span')];
    for (const glyph of ['faa-shake', 'fa-sliders-h', 'notLoadingIcon', 'loadingIcon', 'notFoundIcon']) {
        const matches = icons.filter(t => t.class?.split(/\s+/).includes(glyph));
        assert.equal(matches.length, glyph === 'faa-shake' ? 2 : 1, glyph);
        for (const icon of matches) assert.equal(icon['aria-hidden'], 'true', glyph);
    }
});

test('Each close and search control has a visible inset keyboard focus outline', () => {
    const rules = Array.from(css.matchAll(/([^{}]+)\{([^{}]*)\}/g));
    for (const selector of ['a#buttonMyNavbar', '#searchNavItem .navbar-toggle', '#filterButton', '#searchFormInput', '#buttonSearch']) {
        const key = '#mainNavBar ' + selector + ':focus-visible';
        const matches = rules.filter(rule => rule[1].split(',').some(item => item.trim().replace(/\s+/g, ' ') === key));
        const declarations = matches.map(rule => rule[2]).join(';');
        assert.match(declarations, /\boutline\s*:\s*[1-9]\d*px\s+solid\s+currentColor\b/i, key);
        assert.match(declarations, /\boutline-offset\s*:\s*-[1-9]\d*px\b/, key);
        assert.doesNotMatch(declarations, /\boutline\s*:\s*(?:none|0)\b/, key);
    }
});
