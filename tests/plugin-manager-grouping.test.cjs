const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Runs the real functions of the plugin manager page that organize the list ("Group by").
const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'managerPlugins_body.php'), 'utf8').replace(/\r\n/g, '\n');
const ctx = vm.createContext({
    pluginManagerText: {enabled: 'Enabled', disabled: 'Disabled', deprecated: 'Deprecated', free: 'Free', premium: 'Premium', other: 'Other'},
    pluginTagNames: {LOGIN: 'Login', ADS: 'Ads'}
});
['pluginRowTags', 'pluginRowGroup', 'pluginGroupPositions'].forEach((name) => {
    const match = source.match(new RegExp('\\n    function ' + name + '\\([\\s\\S]*?\\n    }\\n'));
    assert.ok(match, name + ' not found');
    vm.runInContext(match[0], ctx);
});

const tag = (key) => ['info', key, '', key];
const rows = [
    {name: 'oldOn', enabled: true, isDeprecated: true, isCorePlugin: true, tags: [tag('FREE'), tag('LOGIN'), tag('DEPRECATED')]},
    {name: 'loginOff', enabled: false, isCorePlugin: true, tags: [tag('FREE'), tag('LOGIN')]},
    {name: 'noTagOn', enabled: true, isCorePlugin: false, tags: [tag('PREMIUM'), 'update']},
    {name: 'loginOn', enabled: true, isCorePlugin: false, tags: [tag('PREMIUM'), tag('RECOMMENDED'), tag('LOGIN'), tag('ADS')]},
    {name: 'oldOff', enabled: false, isDeprecated: true, isCorePlugin: true, tags: [tag('DEPRECATED')]},
    {name: 'adsOff', enabled: false, isCorePlugin: true, tags: [tag('FREE'), tag('ADS')]}
];
const order = (by) => {
    const positions = ctx.pluginGroupPositions(rows, by);
    return rows.map((row, i) => [positions[i], i, row.name]).sort((a, b) => a[0] - b[0] || a[1] - b[1]).map((item) => item[2]);
};

test('by status: enabled, disabled, then deprecated even when enabled', () => {
    assert.deepEqual(order('status'), ['noTagOn', 'loginOn', 'loginOff', 'adsOff', 'oldOn', 'oldOff']);
});

test('by category: alphabetical, enabled first inside each one, without category and deprecated last', () => {
    assert.deepEqual(order('category'), ['adsOff', 'loginOn', 'loginOff', 'noTagOn', 'oldOn', 'oldOff']);
});

test('by type: free, premium, then deprecated', () => {
    assert.deepEqual(order('type'), ['loginOff', 'adsOff', 'noTagOn', 'loginOn', 'oldOn', 'oldOff']);
});

test('without groups the order is kept and only deprecated plugins go to the end', () => {
    assert.deepEqual(order('none'), ['loginOff', 'noTagOn', 'loginOn', 'adsOff', 'oldOn', 'oldOff']);
});
