const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const directory = path.join(__dirname, '..', 'plugin', 'PlayerSkins');
const source = fs.readFileSync(path.join(directory, 'subtitleDefault.js'), 'utf8');
const key = 'avideoSubtitleLang';

function track(language, kind = 'subtitles', mode = 'disabled') {
    return {language, kind, mode};
}

function fixture(tracks = [], storage = new Map()) {
    const events = {};
    const timers = [];
    const labels = {};
    const listen = (name, callback) => {
        (events[name] ||= []).push(callback);
    };
    const emit = (name, event) => (events[name] || []).forEach(callback => callback(event));
    const root = {
        addEventListener: listen,
        querySelectorAll: () => [{setAttribute(name, value) { labels[name] = value; }}]
    };
    tracks.addEventListener = listen;
    const player = {textTracks: () => tracks, one: listen, el: () => root};
    const window = {
        avideoSubtitlesLabel: 'Legendas',
        localStorage: {getItem: name => storage.get(name), setItem: (name, value) => storage.set(name, value)},
        setTimeout: callback => timers.push(callback)
    };
    const document = {documentElement: {lang: ''}};
    vm.runInNewContext(source, {window, document});
    const select = lang => window.avideoSelectSubtitleByLang(player, lang);
    function init(siteLang, pageLang) {
        window.avideoSiteLang = siteLang;
        document.documentElement.lang = pageLang;
        window.avideoInitSubtitles(player);
    }
    function activate(type, keyboardKey, checked = false) {
        const item = {classList: {contains: () => false}, getAttribute: () => String(checked)};
        emit(type, {type, key: keyboardKey, target: {closest: () => item}});
    }
    return {window, tracks, select, init, events, emit, labels, storage, activate,
        flush() { while (timers.length) timers.shift()(); }};
}

test('ready initialization resolves the site locale before late tracks arrive', () => {
    for (const [site, page, expected] of [
        ['PT_BR', 'en-US', 'pt-br'],
        ['', 'fr_CA', 'fr-ca'],
        [undefined, 'de-DE', 'de-de'],
        [{}, 'es', 'es'],
        ['<invalid>', '', 'en-us'],
        [null, 'not a locale', 'en-us']
    ]) {
        const chapters = Object.freeze(track('en', 'chapters', 'hidden'));
        const f = fixture([chapters]);
        f.init(site, page);
        assert.equal(f.window.avideoSiteLang, expected);
        f.tracks.push(track('ja'), track(expected.split('-')[0], 'captions'));
        f.emit('addtrack');
        assert.deepEqual(f.tracks.map(t => t.mode), ['hidden', 'disabled', 'showing']);
        assert.equal(f.storage.size, 0);
    }
});

test('selects an exact normalized language before fallback and preserves unrelated tracks', () => {
    const chapters = Object.freeze(track('pt-BR', 'chapters', 'hidden'));
    const metadata = Object.freeze(track('pt', 'metadata', 'showing'));
    const f = fixture([chapters, metadata, track('pt'), track('en', 'captions', 'showing'), track('PT_br')]);
    f.select('pt-BR');
    const modes = () => f.tracks.map(t => t.mode);
    assert.deepEqual(modes(), ['hidden', 'showing', 'disabled', 'disabled', 'showing']);
    f.select('ja');
    f.select(null);
    f.select('pt-<invalid>');
    assert.deepEqual(modes(), ['hidden', 'showing', 'disabled', 'disabled', 'showing']);
    f.select('pt_PT');
    assert.equal(f.tracks[2].mode, 'showing');
    assert.equal(f.tracks[4].mode, 'disabled');
    assert.equal(f.storage.size, 0);
    assert.deepEqual(f.labels, {'aria-label': 'Legendas', title: 'Legendas'});
});

test('handles empty players, metadata and late tracks without duplicate listeners or automatic writes', () => {
    const f = fixture();
    f.window.avideoSelectSubtitleByLang(null, 'en');
    f.window.avideoSelectSubtitleByLang({textTracks: () => null}, 'en');
    f.select('en_US');
    f.select('pt-BR');
    assert.equal(f.events.loadedmetadata.length, 1);
    assert.equal(f.events.addtrack.length, 1);
    f.tracks.push(track('pt-PT', 'captions'));
    f.emit('loadedmetadata');
    assert.equal(f.tracks[0].mode, 'showing');
    f.tracks.push(track('pt_BR'));
    f.emit('addtrack');
    f.emit('change');
    assert.equal(f.tracks[0].mode, 'disabled');
    assert.equal(f.tracks[1].mode, 'showing');
    assert.equal(f.storage.size, 0);
});

test('ending a scroll on the checked item leaves automatic selection active', () => {
    const f = fixture([track('pt'), track('en')]);
    f.select('pt-BR');
    f.activate('touchend', undefined, true);
    f.flush();
    assert.equal(f.storage.size, 0);
    f.tracks.push(track('pt-BR'));
    f.emit('addtrack');
    assert.deepEqual(f.tracks.map(t => t.mode), ['disabled', 'disabled', 'showing']);
    f.activate('touchend');
    f.tracks[2].mode = 'disabled';
    f.tracks[1].mode = 'showing';
    f.emit('change');
    f.flush();
    assert.equal(f.storage.get(key), 'en');
});

test('keyboard selection persists the final language and a click on Off prevents future selection', () => {
    const f = fixture([track('pt'), track('en', 'captions')]);
    f.select('pt-BR');
    f.activate('keydown', 'ArrowDown');
    f.flush();
    assert.equal(f.storage.size, 0);
    f.activate('keydown', 'Enter');
    f.tracks[0].mode = 'disabled';
    f.emit('change');
    f.tracks[1].mode = 'showing';
    f.emit('change');
    f.flush();
    assert.equal(f.storage.get(key), 'en');
    f.select('pt');
    f.emit('addtrack');
    assert.equal(f.tracks[1].mode, 'showing');
    const next = fixture([track('pt'), track('en')], f.storage);
    next.init('', 'pt-BR');
    assert.equal(next.tracks[1].mode, 'showing');
    next.activate('click');
    next.tracks[1].mode = 'disabled';
    next.emit('change');
    next.flush();
    assert.equal(f.storage.get(key), 'off');
    const later = fixture([track('en')], f.storage);
    later.init('', '');
    later.emit('loadedmetadata');
    assert.equal(later.tracks[0].mode, 'disabled');
});

test('blocked storage still allows automatic selection and protects the manual choice', () => {
    const f = fixture([track('pt'), track('en')]);
    Object.defineProperty(f.window, 'localStorage', {get() { throw new Error('blocked'); }});
    f.select('pt');
    assert.equal(f.tracks[0].mode, 'showing');
    f.activate('touchend');
    f.tracks[0].mode = 'disabled';
    f.tracks[1].mode = 'showing';
    f.emit('change');
    f.flush();
    f.select('pt');
    f.emit('loadedmetadata');
    assert.equal(f.tracks[1].mode, 'showing');
});

test('PlayerSkins supplies the translated label and initializes the locale at player ready', () => {
    const php = fs.readFileSync(path.join(directory, 'PlayerSkins.php'), 'utf8');
    assert.ok(php.includes("getURL('plugin/PlayerSkins/subtitleDefault.js')"));
    assert.ok(php.includes("json_encode($global['_lang']"));
    assert.ok(php.includes("json_encode(__('Subtitles')"));
    assert.ok(php.includes('window.avideoInitSubtitles(player)'));
});
