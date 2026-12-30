const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'trending.php'), 'utf8');
const start = source.indexOf("$_REQUEST['rowCount'] = 10;");
const end = source.indexOf('$pages = ceil(', start);
const queries = source.slice(start, end);

test('validated ranges use the shared database filter for the count and current page', () => {
    assert.ok(start >= 0 && end > start);
    const days = source.slice(source.indexOf('$trendingDays = ['), source.indexOf('$trendingRanges = ['));
    const ranges = Object.fromEntries(Array.from(days.matchAll(/'([a-z]+)'\s*=>\s*(\d+)/g), match => [match[1], Number(match[2])]));
    assert.deepEqual(ranges, {today: 1, week: 7, month: 30});
    assert.ok(source.includes('is_string($filterValue)') && source.includes('isset($choice[1][$filterValue])'));
    assert.ok(queries.includes("$_GET['sort']['trending'] = 1;"));
    assert.ok(queries.includes('Video::SORT_TYPE_VIEWABLE, false, !isToHidePrivateVideos()'));
    assert.doesNotMatch(queries, /sqlDAL::|\$batchSize|\$recentIds|\bfor\s*\(|\bforeach\s*\(/);
    assert.equal(queries.split('Video::getTotalVideos(').length - 1, 1);
    assert.equal(queries.split('Video::getAllVideos(').length - 1, 1);
    const steps = [
        "if (isset($trendingFilters['range']))",
        "array_key_exists('created', $_GET)",
        "$trendingSavedCreated = $_GET['created'] ?? null;",
        "$_GET['created'] = (string) $trendingDays[$trendingFilters['range']];",
        'try {',
        '$total = Video::getTotalVideos(...$trendingArgs);',
        '$videos = [];',
        "if (!isset($trendingFilters['range']) || $total > ($_REQUEST['current'] - 1) * $_REQUEST['rowCount']) {",
        '$videos = Video::getAllVideos(...$trendingArgs) ?: [];',
        'finally {',
        "if (isset($trendingFilters['range']))",
        'if ($trendingHadCreated)',
        "$_GET['created'] = $trendingSavedCreated;",
        "unset($_GET['created']);"
    ];
    let offset = 0;
    for (const step of steps) {
        const index = queries.indexOf(step, offset);
        assert.ok(index >= offset, `Missing or misplaced query step ${step}`);
        offset = index + step.length;
    }
    assert.doesNotMatch(queries.slice(queries.indexOf('try {')), /\$_REQUEST\[[^\]]+\]\s*=|\$_GET\['(?:page|current|rowCount)'\]/);
    assert.ok(source.includes("$pages = ceil($total / $_REQUEST['rowCount']);"));
    assert.ok(source.includes('http_build_query($trendingFilters,'));
});

test('range changes submit the form and infinite scroll appends cards only with a next link', () => {
    const opening = source.indexOf('<script>');
    const closing = source.indexOf('</script>', opening);
    assert.ok(opening >= 0 && closing > opening);
    const script = source.slice(opening + '<script>'.length, closing);
    for (const [next, plugin] of [[false, true], [true, false], [true, true]]) {
        let change, append, options;
        let submissions = 0;
        let lazyCalls = 0;
        const document = {querySelector(selector) {
            assert.equal(selector, '.pagination__next');
            return next ? {} : null;
        }};
        function $(selector) {
            if (selector === document) return {ready(callback) { callback(); }};
            if (selector === '#trendingFilters') return {on(event, target, callback) {
                assert.equal(event, 'change');
                assert.equal(target, 'select');
                change = callback;
            }};
            assert.equal(selector, '.results');
            return {infiniteScroll(config) {
                options = config;
                return {on(event, callback) {
                    assert.equal(event, 'append.infiniteScroll');
                    append = callback;
                }};
            }};
        }
        $.fn = plugin ? {infiniteScroll() {}} : {};
        vm.runInNewContext(script, {document, $, lazyImage() { lazyCalls++; }});
        change.call({form: {requestSubmit() { submissions++; }}});
        assert.equal(submissions, 1);
        assert.equal(lazyCalls, 1);
        if (next && plugin) {
            assert.equal(options.path, '.pagination__next');
            assert.equal(options.append, '.searchResult');
            append();
            assert.equal(lazyCalls, 2);
        } else {
            assert.equal(options, undefined);
        }
    }
});
