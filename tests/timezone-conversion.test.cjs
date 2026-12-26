const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const moment = require('moment-timezone');

const source = fs.readFileSync(path.join(__dirname, '../view/js/script.js'), 'utf8').replace(/\r\n/g, '\n');
const extract = name => source.match(new RegExp('^function ' + name + '\\([\\s\\S]*?^}', 'm'))[0];

// $ is empty on purpose: jQuery 4 has no $.trim.
function load(dbTimezone) {
    const context = {moment, $: {}, _serverDBTimezone: dbTimezone, getServerTime() {}, consolelog() {}};
    vm.runInNewContext(['momentFromTimezone', 'convertDBDateToLocal', 'convertDateFromTimezoneToLocal', 'checkMoment']
        .map(extract).join('\n'), context);
    return context;
}
const local = iso => moment(iso).format('YYYY-MM-DD HH:mm:ss');

test('convertDateFromTimezoneToLocal accepts zone names and fixed offsets', () => {
    const {convertDateFromTimezoneToLocal: convert} = load();
    assert.equal(convert('2026-07-01 12:00:00', ' America/New_York '), local('2026-07-01T16:00:00Z'));
    assert.equal(convert('2026-07-01 12:00:00', 'EST'), local('2026-07-01T17:00:00Z'));
    assert.equal(convert('2026-07-01 12:00:00', 'MST'), local('2026-07-01T19:00:00Z'));
    assert.equal(convert('2026-07-01 12:00:00', '-03:00'), local('2026-07-01T15:00:00Z'));
    assert.equal(convert('2026-07-01 12:00:00', '-03'), local('2026-07-01T15:00:00Z'));
    assert.equal(convert('2026-07-01 12:00:00', '+0545'), local('2026-07-01T06:15:00Z'));
    assert.equal(convert('2026-07-01 12:00:00', '+05:30'), local('2026-07-01T06:30:00Z'));
    assert.equal(convert('now', 'UTC'), 'now');
});

test('missing zones and names absent from Moment data use UTC without a lookup error', t => {
    const errors = t.mock.method(console, 'error', () => {});
    const {convertDateFromTimezoneToLocal: convert} = load();
    for (const zone of [undefined, 'Factory', 'Unknown/Zone']) {
        assert.equal(convert('2026-07-01 12:00:00', zone), local('2026-07-01T12:00:00Z'));
    }
    assert.equal(errors.mock.callCount(), 0);
});

test('fixed offsets use the same hour widths and bounds as PHP', () => {
    const {convertDateFromTimezoneToLocal: convert} = load();
    const date = '2026-07-01 12:00:00';
    assert.equal(convert(date, '-3'), local('2026-07-01T15:00:00Z'));
    assert.equal(convert(date, 'GMT-03'), local('2026-07-01T15:00:00Z'));
    assert.equal(convert(date, 'gmt+05:30'), local('2026-07-01T06:30:00Z'));
    assert.equal(convert(date, 'Etc/GMT+3'), local('2026-07-01T15:00:00Z'));
    assert.equal(convert(date, '+5:30'), local('2026-07-01T06:30:00Z'));
    assert.equal(convert(date, '+545'), local('2026-07-01T06:15:00Z'));
    assert.equal(convert(date, '+14:01'), local('2026-07-01T12:00:00Z'));
    assert.equal(convert(date, '+05:60'), local('2026-07-01T12:00:00Z'));
});

test('convertDBDateToLocal reads the database date in the server zone or offset', () => {
    const twoHoursAgo = moment.utc().subtract(2, 'hours');
    for (const [zone, minutes] of [['UTC', 0], ['-03:00', -180], ['+05:30', 330], ['Asia/Tokyo', 540]]) {
        const date = twoHoursAgo.clone().add(minutes, 'minutes').format('YYYY-MM-DD HH:mm:ss');
        assert.equal(load(zone).convertDBDateToLocal(date), '2 hours ago', zone);
    }
});

test('pages that prefill the server time also provide the database zone before conversion', () => {
    const head = fs.readFileSync(path.join(__dirname, '../view/include/head.php'), 'utf8');
    const block = head.match(/<script id="infoForNonCachedPages">([\s\S]*?)<\/script>/)[1];
    assert.match(block, /var _serverDBTimezone\s*=\s*.*getDatabaseTimezoneName\(\)/);
});

test('a cached page keeps the original date while the database timezone loads', () => {
    const context = load();
    let requests = 0;
    context.getServerTime = () => requests++;
    assert.equal(context.convertDBDateToLocal('2026-01-01 01:02:03'), '2026-01-01 01:02:03');
    assert.equal(requests, 1);
});
