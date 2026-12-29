// node --test tests/player-logo.test.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const logo = fs.readFileSync(path.join(__dirname, '../plugin/PlayerSkins/logo.js'), 'utf8');

const site = 'https://site.invalid/';
const mask = 'https://mask.invalid/';
for (const [name, value, expected] of [
    ['logo defaults to the site', undefined, site],
    ['logo opens the visible mask', mask, mask],
    ['logo ignores a named DOM element', { id: 'maskedWebSiteRootURL' }, site],
]) {
    test(name, () => {
        const opened = [];
        let Logo;
        const context = {
            webSiteRootURL: site,
            document: {},
            $: () => ({ ready: (callback) => callback() }),
            window: { open: (...args) => opened.push(args) },
            videojs: {
                getComponent: () => class {},
                registerComponent: (name, component) => { if (name === 'Logo') Logo = component; }
            },
            player: { getChild: () => ({ getChild: () => null, addChild() {} }) },
            getPlayerButtonIndex: () => 1
        };
        if (value !== undefined) context.maskedWebSiteRootURL = value;
        vm.runInNewContext(logo, context);
        Logo.prototype.handleClick();
        assert.deepEqual(opened, [[expected, '_blank']]);
        assert.equal(context.webSiteRootURL, site);
    });
}
