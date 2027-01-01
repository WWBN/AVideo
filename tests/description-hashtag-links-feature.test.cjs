const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'modeYoutubeBottom.php'), 'utf8');
const start = source.indexOf('function avideoLinkifyHashtags($html)');
const end = source.indexOf('$descriptionHTML =', start);
const helper = source.slice(start, end);

function patternBetween(prefix, suffix, flags) {
    const offset = helper.indexOf(prefix);
    assert.notEqual(offset, -1, prefix);
    const from = offset + prefix.length;
    const finish = helper.indexOf(suffix, from);
    assert.ok(finish > from);
    return new RegExp(helper.slice(from, finish), flags);
}

test('both description layouts use sanitized, timestamp-linked HTML', () => {
    assert.ok(start > source.indexOf('itemprop="description"'));
    assert.ok(source.includes("if (!function_exists('avideoLinkifyHashtags'))"));
    assert.ok(source.includes("$descriptionHTML = avideoLinkifyHashtags(linkifyTimestamps(Video::htmlDescription($video['description'])));"));
    assert.equal(source.split('echo $descriptionHTML;').length - 1, 2);
    assert.ok(helper.includes("$global['webSiteRootURL'] . '?search='"));
    assert.ok(helper.includes("htmlspecialchars($searchURL . urlencode($matches[1]), ENT_QUOTES, 'UTF-8')"));
    assert.ok(helper.includes("htmlspecialchars($matches[0], ENT_QUOTES, 'UTF-8')"));
    assert.ok(helper.includes('preg_replace_callback($pattern, $callback, $part) ?? $part'));
});

test('the description token pattern accepts complete Unicode hashtags and excludes fragments and entities', () => {
    const pattern = patternBetween("$pattern = '~", "~u';", 'gu');
    const words = text => Array.from(text.matchAll(pattern), match => match[1]);
    assert.deepEqual(words('#music, (#Música_2) #日本語 #a #music!'), ['music', 'Música_2', '日本語', 'a', 'music']);
    assert.deepEqual(words('#Mu\u0301sica #संगीत #cafe\u0301'), ['Mu\u0301sica', 'संगीत', 'cafe\u0301']);
    assert.deepEqual(words('1:23 #1 #42test #_name ##tag &#39; &#x27; word#part https://example.com/#anchor'), []);
    assert.deepEqual(words('日本語#part e\u0301#part #\u0301word'), []);
    assert.deepEqual(words('#' + 'a'.repeat(50)), ['a'.repeat(50)]);
    assert.deepEqual(words('#' + 'a'.repeat(51)), []);
    assert.deepEqual(words('#' + 'a'.repeat(50) + '\u0301'), []);
});

test('encoded Unicode word characters survive without decoding HTML delimiters', () => {
    const entities = patternBetween("preg_replace_callback('~", "~', function ($entity)", 'g');
    const allowed = patternBetween("return preg_match('~", "~u', $character)", 'u');
    const pattern = patternBetween("$pattern = '~", "~u';", 'gu');
    const characters = new Map([['&#2306;', '\u0902'], ['&#x940;', '\u0940'], ['&#769;', '\u0301'], ['&eacute;', 'é'], ['&#39;', "'"], ['&lt;', '<'], ['&gt;', '>'], ['&amp;', '&'], ['&#35;', '#'], ['&quot;', '"']]);
    const decode = text => text.replace(entities, entity => {
        const character = characters.get(entity) || entity;
        return allowed.test(character) ? character : entity;
    });
    const text = decode('#स&#2306;ग&#x940;त #cafe&#769; #caf&eacute;');
    assert.deepEqual(Array.from(text.matchAll(pattern), match => match[1]), ['संगीत', 'cafe\u0301', 'café']);
    const escaped = '&#39; &lt; &gt; &amp; &#35;music &quot;';
    assert.equal(decode(escaped), escaped);
    assert.ok(helper.includes("html_entity_decode($entity[0], ENT_QUOTES | ENT_HTML5, 'UTF-8')"));
    assert.ok(helper.indexOf('html_entity_decode(') < helper.indexOf('preg_replace_callback($pattern'));
});

test('the helper guards existing anchors and literal text regions', () => {
    assert.ok(helper.includes('PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY'));
    assert.ok(helper.includes('(?:a|script|style|code|pre)'));
    assert.ok(helper.includes("$tag[1] === '/' ? max(0, $depth - 1) : $depth + 1"));
    assert.ok(helper.includes('elseif ($depth === 0 &&'));
    assert.ok(helper.includes('class="descriptionHashtag"'));
});
