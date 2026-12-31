const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', 'include', name), 'utf8');
const navbar = read('navbar.php');
const sidebar = read('navbarSidebar.php');

function skipScript() {
    const anchor = navbar.indexOf('<a class="avideo-skip-link"');
    assert.ok(anchor >= 0, 'skip link exists');
    const tag = navbar.indexOf('<script', anchor);
    const start = navbar.indexOf('>', tag) + 1;
    const end = navbar.indexOf('</script>', start);
    assert.ok(tag > anchor && start > tag && end > start);
    return navbar.slice(start, end);
}

function element(id = '', options = {}) {
    return {
        id, attributes: {}, listeners: {}, tabIndex: 0,
        visibility: options.visibility || 'visible',
        classList: {add() {}},
        closest() { return options.excluded ? {} : null; },
        getClientRects() { return options.hidden ? [] : [{}]; },
        setAttribute(name, value) { this.attributes[name] = value; },
        addEventListener(name, handler) { this.listeners[name] = handler; },
        querySelectorAll() { return options.videos || []; },
        focus() {
            if (this.visibility !== 'visible' || options.hidden) return;
            const previous = this.owner.activeElement;
            if (previous !== this) previous?.listeners.blur?.();
            this.owner.activeElement = this;
        },
        scrollIntoView(settings) { this.scrolled = settings.block; },
        before: options.before
    };
}

function setup({main, role, containers = [], occupied = [], home = false, videos = []} = {}) {
    const link = element();
    link.hidden = true;
    const nav = {compareDocumentPosition(node) { return node.before ? 2 : 4; }};
    const document = {
        body: {prepend(node) { this.first = node; }},
        addEventListener(name, handler) {
            assert.equal(name, 'DOMContentLoaded');
            this.ready = handler;
        },
        querySelector(selector) {
            if (selector === '.avideo-skip-link') return link;
            if (selector === 'main') return main;
            if (selector === '[role="main"]') return role;
            if (selector === '.galleryToolbar[data-home="1"]') return home ? {} : null;
            return null;
        },
        querySelectorAll() { return containers; },
        getElementById(id) {
            if (id === 'mainNavBar') return nav;
            return occupied.includes(id) ? {} : null;
        }
    };
    for (const node of [link, main, role, ...containers, ...videos]) {
        if (node) node.owner = document;
    }
    vm.runInNewContext(skipScript(), {
        document, Node: {DOCUMENT_POSITION_FOLLOWING: 4},
        getComputedStyle: node => ({visibility: node.visibility})
    });
    document.ready();
    return {document, link};
}

test('the translated link precedes the visible navbar and both menus have escaped labels', () => {
    const anchor = navbar.indexOf('<a class="avideo-skip-link"');
    assert.ok(anchor > navbar.indexOf('return false;', navbar.indexOf("if (!empty($_GET['avideoIframe'])")));
    assert.ok(anchor < navbar.indexOf('<nav class="navbar navbar-default'));
    assert.ok(navbar.includes("htmlspecialchars(__('Skip to main content'), ENT_QUOTES, 'UTF-8')"));
    assert.ok(navbar.includes(`id="mainNavBar" aria-label="<?php echo htmlspecialchars(__('Main menu'), ENT_QUOTES, 'UTF-8'); ?>"`));
    assert.ok(sidebar.includes(`role="navigation" aria-label="<?php echo htmlspecialchars(__('Menu'), ENT_QUOTES, 'UTF-8'); ?>"`));
});

test('skips earlier, navigation and hidden containers and focuses the first visible content container', () => {
    const ignored = [element('', {before: true}), element('', {excluded: true}), element('', {hidden: true}), element('', {visibility: 'hidden'})];
    const target = element();
    const later = element();
    const {document, link} = setup({containers: [...ignored, target, later]});
    assert.equal(document.body.first, link);
    assert.equal(link.hidden, false);
    assert.equal(link.attributes.href, '#main-content');
    assert.equal(target.id, 'main-content');
    assert.equal(target.attributes.role, 'main');
    assert.equal(target.attributes.tabindex, '-1');
    for (const node of [...ignored, later]) assert.deepEqual(node.attributes, {});
    let prevented = false;
    link.listeners.click({preventDefault() { prevented = true; }});
    assert.ok(prevented);
    assert.equal(document.activeElement, target);
    assert.equal(target.scrolled, 'start');
});

test('keeps existing landmarks and IDs, including the Flix container', () => {
    for (const type of ['main', 'role']) {
        const existing = element('content:one#two');
        const other = element();
        const {link} = setup({[type]: existing, containers: [other]});
        assert.equal(existing.id, 'content:one#two');
        assert.equal(link.attributes.href, '#content%3Aone%23two');
        assert.equal(existing.attributes.tabindex, '-1');
        assert.equal(existing.attributes.role, undefined);
        assert.deepEqual(other.attributes, {});
    }
    const flix = element('mainContainer');
    assert.equal(setup({containers: [flix]}).link.attributes.href, '#mainContainer');
    assert.equal(flix.attributes.role, 'main');
});

test('avoids ID collisions and leaves the link hidden without usable content', () => {
    const main = element();
    const {link} = setup({main, occupied: ['main-content', 'main-content-1']});
    assert.equal(main.id, 'main-content-2');
    assert.equal(link.attributes.href, '#main-content-2');
    for (const missing of [setup({containers: [element('', {excluded: true})]}), setup({main: element('', {visibility: 'hidden'})})]) {
        assert.equal(missing.link.hidden, true);
        assert.equal(missing.link.listeners.click, undefined);
    }
});

test('forward Tab reaches the first available home video only after a skip', () => {
    const videos = [element('', {hidden: true}), element(), element('', {visibility: 'hidden'}), element(), element()];
    videos[1].tabIndex = -1;
    const main = element('', {videos});
    const {document, link} = setup({main, home: true, videos});
    let prevented = 0;
    const tab = {target: main, key: 'Tab', preventDefault() { prevented++; }};
    main.focus();
    main.listeners.keydown?.(tab);
    assert.equal(prevented, 0);
    assert.equal(document.activeElement, main);
    link.focus();
    link.listeners.click({preventDefault() {}});
    main.listeners.keydown({...tab, shiftKey: true});
    main.listeners.keydown({...tab, key: 'Enter'});
    main.listeners.keydown({...tab, target: videos[3]});
    assert.equal(prevented, 0);
    assert.equal(document.activeElement, main);
    main.listeners.keydown(tab);
    assert.equal(prevented, 1);
    assert.equal(document.activeElement, videos[3]);
    main.focus();
    main.listeners.keydown?.(tab);
    assert.equal(prevented, 1);
    assert.equal(document.activeElement, main);
    link.focus();
    link.listeners.click({preventDefault() {}});
    videos.length = 0;
    main.listeners.keydown(tab);
    assert.equal(prevented, 1);
});
