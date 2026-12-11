const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function fixture() {
    const source = fs.readFileSync(path.join(__dirname, '../view/managerVideos_body.php'), 'utf8');
    const fields = [{id: 'managerFilter_paid', value: 'yes', filter: 'paid', icon: 'fas fa-dollar-sign', label: ' Paid users ', option: ' Yes '}];
    class Node {
        constructor() { this.attrs = {}; this.children = []; this.classes = {}; }
        attr(key, value) { if (value === undefined) return this.attrs[key]; this.attrs[key] = value; return this; }
        prop(key, value) { return this.attr(key, value); }
        text(value) { if (value === undefined) return this.value || ''; this.value = value; return this; }
        append(child) { this.children.push(child); return this; }
        empty() { this.children = []; return this; }
        toggleClass(key, enabled) { this.classes[key] = enabled; return this; }
    }
    const chips = new Node(), count = new Node(), toggle = new Node(), panel = new Node().prop('hidden', true);
    const nodes = {'#managerActiveFilters': chips, '#managerMoreFiltersCount': count, '#managerMoreFiltersToggle': toggle, '#managerMoreFilters': panel};
    function $(arg) {
        if (arg === '.managerFilterField') return {each(callback) { fields.forEach(field => callback.call(field)); }};
        if (arg === '.searchFieldsNames:checked') return {each() {}};
        if (fields.includes(arg)) return {
            data(key) { return arg[key]; },
            find() { return new Node().text(arg.option); }
        };
        if (typeof arg === 'string' && arg.startsWith('label[')) return new Node().text(fields[0].label);
        return nodes[arg] || new Node();
    }
    // No $.trim: the page also runs with the declared jQuery 4 dependency.
    $.each = (values, callback) => Object.entries(values).forEach(([name, value]) => callback(name, value));
    function addParam(url, name, value) {
        const result = new URL(url); result.searchParams.set(name, value); return result.href;
    }
    const context = { $, webSiteRootURL: 'https://example.test/', addGetParam: addParam, addQueryStringParameter: addParam,
        filterStatus: 'a', filterType: 'video', filterCategory: 'lessons', filterOnlyMyVideos: 1, filterDateRange: '2026-12-01 - 2026-12-11' };
    for (const name of ['getManagerExtraFilters', 'renderManagerActiveFilters', 'toggleManagerMoreFilters', 'getGridURL']) {
        const start = source.indexOf(`        function ${name}(`);
        const end = source.indexOf('\n        }', start) + '\n        }'.length;
        assert.ok(start >= 0 && end > start, `${name} must exist`);
        vm.runInNewContext(source.slice(start, end).replace(/<\?php[\s\S]*?\?>/g, '"Remove filter"'), context);
    }
    return {context, fields, chips, count, toggle, panel};
}

test('active filter chips render without removed jQuery helpers and clear on redraw', () => {
    const f = fixture();
    assert.equal(f.context.renderManagerActiveFilters(), 1);
    assert.equal(f.chips.children[0].children[1].text(), 'Paid users: Yes');
    assert.equal(f.count.text(), 1);
    assert.equal(f.toggle.classes['btn-info'], true);
    f.fields[0].value = '';
    assert.equal(f.context.renderManagerActiveFilters(), 0);
    assert.equal(f.chips.children.length, 0);
    assert.equal(f.count.classes.hidden, true);
});

test('extra filter parameters coexist with existing manager filters and disappear when cleared', () => {
    const f = fixture();
    const url = new URL(f.context.getGridURL());
    assert.equal(url.searchParams.get('managerFilter[paid]'), 'yes');
    for (const [name, expected] of Object.entries({status: 'a', type: 'video', catName: 'lessons', onlyMyVideos: '1', dateRange: '2026-12-01 - 2026-12-11'})) {
        assert.equal(url.searchParams.get(name), expected);
    }
    f.fields[0].value = '';
    assert.equal(new URL(f.context.getGridURL()).searchParams.has('managerFilter[paid]'), false);
});

test('more filters toggles the panel and its accessibility state independently of selections', () => {
    const f = fixture();
    f.context.toggleManagerMoreFilters();
    assert.equal(f.panel.prop('hidden'), false);
    assert.equal(f.toggle.attr('aria-expanded'), 'true');
    f.context.toggleManagerMoreFilters(false);
    assert.equal(f.panel.prop('hidden'), true);
    assert.equal(f.fields[0].value, 'yes');
});
