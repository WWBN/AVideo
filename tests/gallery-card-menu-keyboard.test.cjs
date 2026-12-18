// node --test tests/gallery-card-menu-keyboard.test.cjs
// The card menu (plugin/Gallery/functions.php) holds links, buttons and a <details> list of download formats.
// The keyboard moves only between items the viewer can reach: the formats summary, never the links it hides.
const assert = require('node:assert/strict');
const test = require('node:test');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../plugin/Gallery/view/discovery.js'), 'utf8');
function extract(name) {
    const start = source.indexOf('    function ' + name + '(');
    assert.notEqual(start, -1, name);
    let depth = 0;
    let end = source.indexOf('{', start);
    for (; end < source.length; end++) {
        if (source[end] === '{') depth++;
        else if (source[end] === '}' && --depth === 0) break;
    }
    return source.slice(start, end + 1);
}

function node(tag, {parent = null, rendered = true, open = false, label = tag} = {}) {
    return {
        tag, label, parentElement: parent, open,
        getClientRects() { return rendered ? [{}] : []; },
        matches(selector) { return selector === tag; },
        closest(selector) {
            for (let element = this; element; element = element.parentElement) {
                if (selector === 'details:not([open])' && element.tag === 'details' && !element.open) return element;
            }
            return null;
        },
    };
}

function menuWith(formatsOpen) {
    const menu = node('div');
    const fan = node('a', {parent: node('div', {parent: menu}), label: 'fan'});
    const add = node('button', {parent: node('div', {parent: menu}), label: 'add'});
    const popover = node('a', {parent: node('div', {parent: menu}), rendered: false, label: 'login'});
    const formats = node('details', {parent: menu, open: formatsOpen});
    const summary = node('summary', {parent: formats, label: 'summary'});
    // Chrome still gives boxes to the content of a closed <details>.
    const mp4 = node('a', {parent: node('ul', {parent: formats}), label: 'mp4'});
    menu.querySelectorAll = () => [fan, add, popover, summary, mp4];
    return menu;
}

test('the closed formats list keeps its summary and hides its links', () => {
    const context = {};
    vm.createContext(context);
    vm.runInContext(extract('menuItems'), context);
    assert.deepEqual(Array.from(context.menuItems(menuWith(false)), item => item.label), ['fan', 'add', 'summary']);
    assert.deepEqual(Array.from(context.menuItems(menuWith(true)), item => item.label), ['fan', 'add', 'summary', 'mp4']);
    assert.deepEqual(Array.from(context.menuItems(null)), []);
});

test('the keyboard handlers stay scoped to open card menus', () => {
    assert.match(source, /\$\(root\)\.on\('keydown', '\.galeryDetailsContent > \.dropdown\.open'/);
    assert.match(source, /if \(!pointerOpen\) requestAnimationFrame\(\(\) => menuItems\(menu\)\[0\]\?\.focus\(\)\)/);
});

test('Escape returns from Add to to a visible control even after Bootstrap closes the menu', () => {
    const script = fs.readFileSync(path.join(__dirname, '../view/js/script.js'), 'utf8');
    const start = script.indexOf('function actionButtonPlaylistClick(');
    const end = script.indexOf('\n}', start);
    const handlers = {};
    let focus, visible;
    const toggle = {length: 1, trigger() { focus = 'toggle'; }};
    const button = {
        nextAll() { return this; }, first() { return this; }, attr() { return this; },
        closest() { return this; }, siblings() { return toggle; },
        is() { return visible; }, trigger() { focus = 'button'; },
        webuiPopover(options) {
            if (options.onShow) options.onShow(target);
            return this;
        }
    };
    const target = {
        addClass() { return this; }, attr() { return this; }, find() { return this; },
        off() { return this; }, trigger() {}, on(key, fn) { handlers[key] = fn; return this; }
    };
    const context = {document: target, $: el => el, window: {innerWidth: 390}, __: text => text,
        webSiteRootURL: '/', callFunctionOrLoadScript() {}};
    vm.runInNewContext(script.slice(start, end + 2), context);
    context.actionButtonPlaylistClick(button, 1);
    for (visible of [true, false]) {
        handlers['keydown.playlistPicker']({key: 'Escape'});
        assert.equal(focus, visible ? 'button' : 'toggle');
    }
});
