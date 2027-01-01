const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '..', 'view', 'include', file), 'utf8');
const page = read('navbarSearch.php');
const start = page.indexOf('<script>');
const end = page.indexOf('</script>', start);
assert.ok(start >= 0 && end > start);
const script = page.slice(start + '<script>'.length, end);

test('reset is a translated non-submit button before Search', () => {
    const markup = read('navbarSearchDropdown.php');
    const footer = markup.slice(markup.indexOf('class="panel-footer searchFilterFooter"'));
    const reset = footer.indexOf('id="searchFilterReset"');
    assert.ok(reset > 0 && reset < footer.indexOf('type="submit"'));
    const button = footer.slice(footer.lastIndexOf('<button', reset), footer.indexOf('</button>', reset));
    assert.ok(button.includes('type="button"'));
    assert.ok(button.includes(' hidden'));
    assert.ok(button.includes("__('Reset filters')"));
});

function setup(withBar) {
    const inputs = [true, false, false].map((checked, i) => ({checked, defaultChecked: checked, name: 'filter' + i}));
    const mirrors = withBar ? inputs.map(input => ({...input})) : [];
    const handlers = {};
    const removed = [];
    const reset = {};
    const document = {};
    let ready;
    let focused;
    let keyword;
    function $(selector) {
        if (selector === document) return {ready(fn) { ready = fn; }};
        if (typeof selector === 'object') return {is: cls => cls === '.form-check-input'};
        if (selector === '#searchFilterPanel input') return {filter: fn => inputs.filter(input => fn.call(input))};
        if (selector === '#searchFilterPanel input, #searchOptionsMenu .form-check-input') {
            return {each: fn => [...inputs, ...mirrors].forEach(input => fn.call(input))};
        }
        if (selector === '#searchFilterPanel .tab-pane.active .form-check-input:enabled:visible') {
            return {first: () => ({length: 1, trigger(event) { if (event === 'focus') focused = inputs[1]; }})};
        }
        if (selector === '#searchFormInput') return {val(value) { keyword = value; }};
        return {
            on(event, ...args) { handlers[selector + ':' + event] = args.pop(); },
            prop(key, value) { if (selector === '#searchFilterReset') reset[key] = value; },
            each() {}, toggleClass() {}
        };
    }
    const context = {document, $, getSearchParam: () => 'lab'};
    if (withBar) context.Cookies = {remove(name, options) { assert.equal(options.path, '/'); removed.push(name); }};
    vm.runInNewContext(script, context);
    context.updateSearchSelectedValues = () => {};
    ready();
    return {inputs, mirrors, handlers, reset, removed, context, focus: () => focused, keyword: () => keyword};
}

for (const withBar of [false, true]) {
    test('reset restores checked and unchecked defaults ' + (withBar ? 'with mirrored filters' : 'without the optional bar or cookies'), () => {
        const state = setup(withBar);
        const {inputs, mirrors, handlers, reset, context} = state;
        const change = handlers['#searchFilterPanel:change'];
        assert.equal(reset.hidden, true);
        assert.equal(context.searchFilterIsDirty(), false);
        inputs[0].checked = false;
        change();
        assert.equal(reset.hidden, false);
        inputs[0].checked = true;
        change();
        assert.equal(reset.hidden, true);
        for (const input of [...inputs, ...mirrors]) input.checked = !input.defaultChecked;
        change();
        assert.equal(reset.hidden, false);
        let stopped = false;
        handlers['#searchFilterReset:click']({stopPropagation() { stopped = true; }});
        assert.equal(stopped, true);
        assert.deepEqual(inputs.map(input => input.checked), [true, false, false]);
        assert.ok(mirrors.every(input => input.checked === input.defaultChecked));
        assert.equal(context.searchFilterIsDirty(), false);
        assert.equal(reset.hidden, true);
        assert.equal(state.focus(), inputs[1]);
        assert.equal(state.keyword(), 'lab');
        if (withBar) assert.deepEqual([...new Set(state.removed)], inputs.map(input => input.name));
        inputs.length = 0;
        assert.equal(context.searchFilterIsDirty(), false);
    });
}
