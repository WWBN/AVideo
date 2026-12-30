const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const bookmark = read('plugin/Bookmark/Bookmark.php');
const view = read('view/modeYoutubeBottom.php');

function section(start, end) {
    const first = bookmark.indexOf(start);
    const last = bookmark.indexOf(end, first + start.length);
    assert.ok(first >= 0 && last > first, `Missing ${start}`);
    return bookmark.slice(first, last);
}

const parser = section('private static function parseDescriptionChapters', 'static function generateChaptersHTML');

function patternBetween(prefix, suffix, flags) {
    const start = parser.indexOf(prefix);
    const end = parser.indexOf(suffix, start + prefix.length);
    assert.ok(start >= 0 && end > start, `Missing pattern ${prefix}`);
    return new RegExp(parser.slice(start + prefix.length, end), flags);
}

test('editor blocks preserve the first chapter after a heading or introductory text', () => {
    const breaks = patternBetween("$text = preg_replace('~", "~i',", 'gi');
    const lines = ['0:00 Intro', '0:10 Setup', '0:30 Demo'];
    for (const tag of ['p', 'li', 'div']) {
        const html = lines.map(line => `<${tag} class="outline">${line}</${tag}>`).join('');
        for (const intro of ['Chapters', '<h2>Chapters</h2>']) {
            const result = (intro + html).replace(breaks, '\n').split('\n').filter(Boolean);
            assert.deepEqual(result, ['Chapters', ...lines]);
        }
    }
    assert.equal('A<br>B<BR />C'.replace(breaks, '\n'), 'A\nB\nC');
    assert.equal('<strong>Intro</strong>'.replace(breaks, '\n'), '<strong>Intro</strong>');
});

test('the chapter line pattern accepts plain text and common separators', () => {
    const pattern = patternBetween("$pattern = '~", "~u';", 'u');
    for (const [line, time, title] of [
        ['0:00 Intro', '0:00', 'Intro'],
        ['  - 01:30 — Setup', '01:30', 'Setup'],
        ['[04:10] Demo', '04:10', 'Demo'],
        ['(1:02:03) – Résumé', '1:02:03', 'Résumé'],
        ['• 00:10: First steps', '00:10', 'First steps'],
        ['* 0:20. A & B', '0:20', 'A & B'],
        ['0:30\u00a0Final', '0:30', 'Final'],
        ['0:40 - ', '0:40', '']
    ]) {
        const match = pattern.exec(line);
        assert.ok(match, line);
        assert.deepEqual(match.slice(1), [time, title]);
    }
    for (const line of ['See 0:00 Intro', '0:60 Invalid', '12:345 Invalid', '0:1 Short', '1:02:70 Invalid', '123:00 Invalid']) {
        assert.equal(pattern.exec(line), null, line);
    }
});

test('PHP parser includes ordering, minimum count and Unicode title bounds', () => {
    assert.ok(parser.includes('html_entity_decode(strip_tags($text)'));
    assert.ok(parser.includes("$title === ''"));
    assert.ok(parser.includes('empty($chapters) && $start !== 0'));
    assert.ok(parser.includes('$start <= $previous'));
    assert.ok(parser.includes('$previous = $start;'));
    assert.ok(parser.includes('count($chapters) >= 3'));
    assert.ok(parser.includes("mb_substr($title, 0, 100, 'UTF-8')"));
    assert.ok(!parser.includes('sort('));
});

test('watch view shares its description guard and uses the saved-first escaped renderer', () => {
    const renderer = section('static function generateChaptersHTML', 'static function generateChaptersJSONLD');
    const saved = renderer.indexOf('self::getPlayerChapters(BookmarkTable::getAllFromVideo($videos_id))');
    const fallback = renderer.indexOf('if (empty($ChaptersData) && is_string($description)');
    const parsed = renderer.indexOf('self::parseDescriptionChapters($description)');
    const output = renderer.indexOf('foreach ($ChaptersData');
    assert.ok(saved >= 0 && saved < fallback && fallback < parsed && parsed < output);
    assert.ok(renderer.includes('playChapter('));
    assert.ok(renderer.includes('data-timestamp='));
    assert.ok(renderer.includes("htmlspecialchars($item['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')"));
    assert.ok(renderer.includes("getURL('plugin/Bookmark/style.css')"));
    assert.ok(view.includes("AVideoPlugin::isEnabledByName('Bookmark')"));
    assert.ok(view.includes("$showVideoDescription = $video['type'] !== Video::$videoTypeNotfound && $video['type'] !== Video::$videoTypeArticle"));
    assert.ok(view.includes("Bookmark::generateChaptersHTML($video['id'], $showVideoDescription ? ($video['description'] ?? null) : null)"));
    assert.ok(view.includes('if ($showVideoDescription) {'));
    assert.equal(bookmark.split('self::parseDescriptionChapters(').length, 2);
});
