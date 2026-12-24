const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Runs the real functions of the plugin manager page that show the wiki guide of each plugin.
const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'managerPlugins_body.php'), 'utf8').replace(/\r\n/g, '\n');
const ctx = vm.createContext({pluginManagerText: {setupGuide: 'Setup guide'}});
['pluginEscapeHTML', 'pluginGuideLink', 'pluginDescriptionHTML'].forEach((name) => {
    const match = source.match(new RegExp('\\n    function ' + name + '\\([\\s\\S]*?\\n    }\\n'));
    assert.ok(match, name + ' not found');
    vm.runInContext(match[0], ctx);
});

const wikiURL = 'https://github.com/WWBN/AVideo/wiki/Live-Plugin';
const icon = "<i class='fas fa-question-circle'></i>";

test('the guide link is shown only for plugins with a public guide', () => {
    const html = ctx.pluginGuideLink({name: 'Live', wikiURL});
    assert.match(html, /href="https:\/\/github\.com\/WWBN\/AVideo\/wiki\/Live-Plugin"/);
    assert.match(html, /aria-label="Setup guide: Live"/);
    assert.equal(ctx.pluginGuideLink({name: 'Custom', wikiURL: ''}), '');
    assert.equal(ctx.pluginGuideLink({name: 'Custom'}), '');
});

test('the Help link of the description is not repeated beside the guide link', () => {
    const link = "<a href='" + wikiURL + "' target='_blank'>" + icon + ' Help</a>';
    [
        'About<br><small>' + link + '</small>',
        'About<br>' + link,
        'About<small>' + link.replace(icon, '') + '</small>'
    ].forEach((description) => {
        assert.equal(ctx.pluginDescriptionHTML({description, wikiURL}), 'About');
        assert.equal(ctx.pluginDescriptionHTML({description}), description);
    });
});

test('everything else in the description is kept', () => {
    [
        'Run <code>php x.php</code><br><a href="https://example.com/">Help</a>',
        'See the <a href="' + wikiURL + '">Setup guide</a>.',
        '<a href="https://example.com/">Site</a> and <a href="' + wikiURL + '#restream">Restream</a>'
    ].forEach((description) => {
        assert.equal(ctx.pluginDescriptionHTML({description, wikiURL}), description);
    });
    assert.equal(ctx.pluginDescriptionHTML({wikiURL}), '');
});
