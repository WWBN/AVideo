const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'help.php'), 'utf8');

function setup(hash = '') {
    const start = source.indexOf('<script>\n$(function () {');
    assert.ok(start >= 0, 'Help initialization script is present');
    const end = source.indexOf('</script>', start);
    assert.ok(end > start);
    const all = [];
    let focused;
    function element(tag, text = '', id = '') {
        const attrs = new Map();
        const listeners = new Map();
        const node = {
            tagName: tag.toUpperCase(), id, hidden: false, children: [], value: '',
            get textContent() { return text + this.children.map(child => child.textContent).join(' '); },
            set textContent(value) { text = value; },
            appendChild(child) { this.children.push(child); return child; },
            setAttribute(name, value) { attrs.set(name, String(value)); },
            getAttribute(name) { return attrs.get(name); },
            hasAttribute(name) { return attrs.has(name); },
            matches(selector) { return selector.split(', ').includes(tag); },
            querySelector(selector) {
                for (const child of this.children) {
                    if (child.matches(selector)) return child;
                    const nested = child.querySelector(selector);
                    if (nested) return nested;
                }
                return null;
            },
            addEventListener(name, listener) { listeners.set(name, listener); },
            fire(name, key) {
                let prevented = false;
                listeners.get(name)({key, preventDefault() { prevented = true; }});
                return prevented;
            },
            focus() { focused = this; },
            scrollIntoView(options) { this.scroll = options.behavior; }
        };
        all.push(node);
        return node;
    }
    const manual = element('div', '', 'helpManual');
    const input = element('input', '', 'helpSearch');
    const list = element('ul', '', 'helpTocList');
    const toggle = element('button', '', 'helpTocToggle');
    toggle.setAttribute('aria-expanded', 'false');
    const empty = element('p', '', 'helpNoResults');
    const intro = manual.appendChild(element('div', 'Intro', 'helpIntro'));
    const admin = manual.appendChild(element('h2', 'Admin'));
    const info = manual.appendChild(element('div'));
    info.setAttribute('data-help-section', '');
    const title = info.appendChild(element('div')).appendChild(element('h3', 'Server info'));
    const copy = info.appendChild(element('button', 'Copy clipboard'));
    const git = manual.appendChild(element('h3', 'Update via git'));
    const body = manual.appendChild(element('p', 'Run git pull'));
    const ftp = manual.appendChild(element('h3', 'Update via FTP'));
    manual.appendChild(element('p', 'Download from GitHub'));
    const videos = manual.appendChild(element('h2', 'Videos', 'Videoshelp'));
    const wrapper = manual.appendChild(element('div'));
    const duplicate = wrapper.appendChild(element('h3', 'Update via git'));
    const unicode = wrapper.appendChild(element('h3', 'Vídeos e áudio'));
    const location = {hash, pathname: '/help', search: ''};
    const document = {getElementById: id => all.find(node => node.id === id), createElement: element};
    vm.runInNewContext(source.slice(start + '<script>'.length, end), {
        document, location, $: ready => ready(),
        window: {matchMedia: () => ({matches: true})},
        history: {pushState(state, title, url) { location.hash = url.slice(url.indexOf('#')); }}
    });
    function search(value) { input.value = value; input.fire('input'); }
    return {search, input, list, toggle, empty, intro, admin, info, title, copy, git, body, ftp, videos, duplicate, unicode, location, focused: () => focused};
}

test('builds nested links, preserves anchors and resolves duplicate and translated headings', () => {
    const page = setup('#Videoshelp');
    assert.equal(page.list.children.length, 2);
    const children = page.list.children[0].children[1].children;
    assert.equal(children.length, 3);
    assert.equal(children[1].children[0].getAttribute('href'), '#update-via-git');
    assert.equal(page.duplicate.id, 'update-via-git-2');
    assert.equal(page.unicode.id, 'vídeos-e-áudio');
    assert.equal(page.videos.id, 'Videoshelp');
    assert.equal(page.focused(), page.videos);
    page.toggle.fire('click');
    assert.equal(page.toggle.getAttribute('aria-expanded'), 'true');
    assert.ok(children[1].children[0].fire('click'));
    assert.equal(page.location.hash, '#update-via-git');
    assert.equal(page.focused(), page.git);
    assert.equal(page.git.tabIndex, -1);
    assert.equal(page.git.scroll, 'instant');
    assert.equal(page.toggle.getAttribute('aria-expanded'), 'false');
});

test('filters cached section text and keeps only matching children and their parent', () => {
    const page = setup();
    page.body.textContent = 'Changed after indexing';
    page.search('  PuLL   GIT ');
    assert.equal(page.admin.hidden, false);
    assert.equal(page.git.hidden, false);
    assert.equal(page.body.hidden, false);
    assert.equal(page.ftp.hidden, true);
    assert.equal(page.info.hidden, true);
    assert.equal(page.title.hidden, true);
    assert.equal(page.videos.hidden, true);
    assert.equal(page.list.children[1].hidden, true);
    assert.equal(page.list.children[0].children[1].children[2].hidden, true);
    assert.equal(page.empty.hidden, true);
    page.search('git');
    assert.equal(page.ftp.hidden, false);
    page.search('clipboard');
    assert.equal(page.info.hidden, false);
    assert.equal(page.title.hidden, false);
    assert.equal(page.info.children[1], page.copy);
    assert.equal(page.git.hidden, true);
    page.search('clipboard pull');
    assert.equal(page.empty.hidden, false);
    assert.ok(page.list.children.every(item => item.hidden));
    assert.equal(page.admin.hidden, true);
    assert.equal(page.intro.hidden, true);
    assert.ok(page.input.fire('keydown', 'Enter'));
    assert.equal(page.input.value, 'clipboard pull');
    assert.ok(page.input.fire('keydown', 'Escape'));
    assert.equal(page.input.value, '');
    assert.equal(page.empty.hidden, true);
    assert.equal(page.intro.hidden, false);
    assert.ok([page.admin, page.info, page.title, page.git, page.body, page.ftp, page.videos].every(node => !node.hidden));
    assert.ok(page.list.children.every(item => !item.hidden));
});
