const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'view', 'channelBody.php'), 'utf8');

function between(start, end) {
    const from = source.indexOf(start);
    assert.ok(from >= 0, `Missing ${start}`);
    const to = source.indexOf(end, from + start.length);
    assert.ok(to > from, `Missing ${end}`);
    return source.slice(from + start.length, to);
}

test('the channel options sort videos by date or view count', () => {
    const table = between('$channelSortOptions = [', '];');
    const options = new Map();
    for (const line of table.trim().split('\n')) {
        const entry = line.trim().match(/^'([a-z]+)' => \['([a-z_]+)', '(ASC|DESC)', __\('([^']+)'\)\],$/);
        assert.ok(entry, line);
        options.set(entry[1], entry.slice(2));
    }
    assert.deepEqual([...options.keys()], ['newest', 'oldest', 'views']);
    const videos = [
        { id: 1, created: 2, views_count: 90 },
        { id: 2, created: 1, views_count: 40 },
        { id: 3, created: 3, views_count: 10 }
    ];
    function order(key) {
        const [column, direction] = options.get(key);
        const sign = direction === 'ASC' ? 1 : -1;
        return [...videos].sort((a, b) => sign * (a[column] - b[column])).map(video => video.id);
    }
    assert.deepEqual(order('newest'), [3, 1, 2]);
    assert.deepEqual(order('oldest'), [2, 1, 3]);
    assert.deepEqual(order('views'), [1, 2, 3]);
    assert.deepEqual([...options.values()].map(option => option[2]), ['Newest', 'Oldest', 'Most watched']);
});

test('only the Videos query receives the validated selection', () => {
    const setup = between("$channelSort = $_GET['sort'] ?? 'newest';", '$rowCount                 = 25;');
    assert.ok(setup.includes('if (!is_string($channelSort) || !array_key_exists($channelSort, $channelSortOptions))'));
    assert.ok(setup.includes("$channelSort = 'newest';"));
    assert.ok(setup.includes("unset($_GET['sort'], $_REQUEST['sort']);"));
    assert.ok(setup.includes("$_POST['sort'] = ['created' => 'DESC'];"));
    const query = between('if (!empty($uploadedTotalVideos)) {', '$channelHasVideos = !empty($uploadedVideos);');
    const lookup = query.indexOf('[$channelSortColumn, $channelSortDirection] = $channelSortOptions[$channelSort];');
    const assignment = query.indexOf("$_POST['sort'] = [$channelSortColumn => $channelSortDirection];");
    const fetch = query.indexOf('$uploadedVideos = Video::getAllVideos(');
    const cleanup = query.indexOf("unset($_POST['sort']);");
    assert.ok(lookup >= 0 && assignment > lookup && fetch > assignment && cleanup > fetch);
    assert.equal(query.split('Video::getAllVideos(').length, 2);
});

test('the labelled sort form submits once, retains search and resets pagination', () => {
    const form = between('<form class="channel-video-sort"', '</form>');
    assert.ok(form.includes('method="get"'));
    assert.ok(form.includes("htmlspecialchars($channelURL, ENT_QUOTES, 'UTF-8')"));
    assert.ok(form.includes('name="tab" value="channelVideos"'));
    assert.ok(form.includes('name="search"'));
    assert.ok(form.includes("htmlspecialchars($channelSearch, ENT_QUOTES, 'UTF-8')"));
    assert.ok(form.includes('for="channelVideosSort"'));
    assert.ok(form.includes('name="sort" id="channelVideosSort"'));
    assert.ok(form.includes("$channelSort === $channelSortKey ? ' selected' : ''"));
    assert.ok(form.includes('<noscript><button type="submit"'));
    assert.ok(!form.includes('name="current"') && !form.includes('name="page"'));
    const start = form.indexOf('onchange="');
    assert.ok(start >= 0);
    const offset = start + 'onchange="'.length;
    const handler = form.slice(offset, form.indexOf('"', offset));
    assert.equal(handler, 'this.form.submit()');
    let submissions = 0;
    vm.runInNewContext(handler, { form: { submit() { submissions++; } } });
    assert.equal(submissions, 1);
});

test('search, clear and pagination preserve the selected order', () => {
    const search = between('<form class="channel-video-search"', '</form>');
    assert.ok(search.includes('name="sort"'));
    assert.ok(search.includes("htmlspecialchars($channelSort, ENT_QUOTES, 'UTF-8')"));
    assert.ok(search.includes("'?tab=channelVideos&sort=' . urlencode($channelSort)"));
    const pagination = between('createGallerySection($uploadedVideos, false);', "'#channelVideos',");
    assert.ok(pagination.includes("$channelURL . '?current=_pageNum_&tab=channelVideos&sort=' . urlencode($channelSort)"));
    assert.ok(pagination.includes("'&search=' . urlencode($channelSearch)"));
});
