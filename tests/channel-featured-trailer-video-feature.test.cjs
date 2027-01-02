const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = name => fs.readFileSync(path.join(__dirname, '..', 'view', name), 'utf8');
const channel = read('channel.php');
const body = read('channelBody.php');

function between(source, start, end) {
    const left = source.indexOf(start);
    const right = source.indexOf(end, left + start.length);
    assert.ok(left >= 0 && right > left, `Expected ${start} before ${end}`);
    return source.slice(left, right);
}

const action = between(channel, "($_POST['channelAction'] ?? '') === 'saveFeaturedVideo'", 'AVideoPlugin::getChannel(');
const home = between(body, 'id="channelHome">', 'id="channelVideos">');

test('submitted ID grammar accepts explicit clearing and positive decimal IDs', () => {
    const pattern = between(action, "preg_match('/", "/D', $choice)").slice("preg_match('/".length);
    const valid = new RegExp(pattern);
    for (const id of ['0', '1', '2', '100003']) assert.ok(valid.test(id));
    for (const id of ['', '-1', '+2', '02', '1.5', '2x', ' 2', '2 ', '1e2']) assert.equal(valid.test(id), false);
    assert.ok(action.includes('is_string($choice)'));
    assert.ok(action.includes('(string) (int) $choice === $choice'));
});

test('owner and choice checks precede the metadata write', () => {
    const write = action.indexOf("$user->addExternalOptions('channelFeaturedVideoId', $choiceId)");
    assert.ok(write > 0);
    for (const guard of ['forbidIfIsUntrustedRequest(', '!User::isLogged()', '(int) User::getId() !== (int) $user_id', 'isGlobalTokenValid()', '$choiceId === 0 || isset($channelFeaturedVideos($user_id, $choiceId)[$choiceId])']) {
        assert.ok(action.slice(0, write).includes(guard), guard);
    }
    assert.ok(action.slice(write).includes('true, 303)'));
    assert.equal(action.includes('setIsChannelSuggested'), false);
    assert.equal(action.includes("$_POST['users_id']"), false);
});

test('only the open owner editor requests all pages', () => {
    const lookup = between(channel, '$channelFeaturedVideos = static function', "if (($_SERVER['REQUEST_METHOD']");
    for (const condition of ["Video::getAllVideos('a', $ownerId, false, $ids, false, false, true, false)", '$pageNumber++', '$id !== $wantedId', "$row['users_id']", "$row['status']", "$row['type']", 'canWatchVideoIncludingPassword($id)', 'finally', '[$_GET, $_POST, $_REQUEST] = $request']) assert.ok(lookup.includes(condition), condition);
    assert.ok(body.includes("$user->getExternalOption('channelFeaturedVideoId')"));
    assert.ok(body.includes('$editChannelFeature = $channelFeatureEditor &&'));
    assert.ok(body.includes('if ($editChannelFeature) {\n        $channelFeatureChoices = $channelFeaturedVideos($user_id);'));
    assert.ok(body.includes('$channelFeaturedVideos($user_id, $channelFeatureId)'));
});

test('featured controls use full-width block flow until the desktop breakpoint', () => {
    const css = between(body, 'details#channelFeaturedSettings {', '#channelFeaturedHero {');
    const breakpoint = css.indexOf('@media (min-width: 768px)');
    assert.ok(breakpoint > 0);
    const mobile = css.slice(0, breakpoint);
    const desktop = css.slice(breakpoint);
    const form = between(mobile, '#channelFeaturedSettings form {', '}');
    const controls = between(mobile, '#channelFeaturedSettings select, #channelFeaturedSettings button {', '}');
    for (const rule of [form, controls]) {
        for (const declaration of ['display: block;', 'width: 100%;', 'min-width: 0;', 'box-sizing: border-box;']) {
            assert.ok(rule.includes(declaration), declaration);
        }
    }
    assert.ok(controls.includes('float: none;'));
    assert.ok(controls.includes('min-height: 44px;'));
    assert.ok(mobile.includes('#channelFeaturedSettings button { margin-top: 8px; }'));
    assert.ok(!mobile.includes('display: flex;'));
    assert.ok(desktop.includes('display: flex;'));
    assert.ok(desktop.includes('width: auto;'));
});

test('native owner form and Home player remain separate from the Videos gallery', () => {
    const settings = between(body, '<details id="channelFeaturedSettings"', '</details>');
    for (const part of ['method="post"', 'name="globalToken"', 'getToken()', 'for="channelFeaturedVideo"', '<select id="channelFeaturedVideo"', 'value="0"', 'type="submit"', "htmlspecialchars($featureChoice['title']"]) assert.ok(settings.includes(part), part);
    assert.equal(home.split('id="channelFeaturedPlayer"').length, 2);
    const embed = between(home, "$featuredEmbed = $global['webSiteRootURL']", ';');
    for (const part of ['view/videoEmbeded.php?v=', '(int) $channelFeatureId', 'autoplay=0', 'controls=1']) assert.ok(embed.includes(part), part);
    assert.ok(home.includes('htmlspecialchars($featuredEmbed, ENT_QUOTES | ENT_SUBSTITUTE'));
    assert.ok(home.includes('$obj->BigVideo                 = empty($featuredEmbed)'));
    assert.ok(home.indexOf('id="channelFeaturedHero"') < home.indexOf('modeFlixBody.php'));
    assert.ok(home.indexOf('modeFlixBody.php') < home.indexOf('channelHomePlaylistRow'));
    assert.ok(body.slice(body.indexOf('id="channelVideos">')).includes('plugin/Gallery/view/BigVideo.php'));
});

test('leaving Home pauses embedded media and tolerates an unloaded frame', () => {
    const hero = between(home, 'id="channelFeaturedHero"', '</section>');
    const script = between(hero, '<script>', '</script>').slice('<script>'.length);
    let handler;
    let pauses = 0;
    const frame = {contentDocument: null};
    const document = {getElementById(id) { assert.equal(id, 'channelFeaturedPlayer'); return frame; }};
    vm.runInNewContext(script, {document, $: target => ({on(event, selector, callback) {
        assert.equal(target, document);
        assert.equal(event, 'hidden.bs.tab');
        assert.ok(selector.includes('href="#channelHome"'));
        handler = callback;
    }})});
    handler();
    frame.contentDocument = {querySelectorAll(selector) {
        assert.ok(selector.includes('video'));
        return [{pause() { pauses++; }}];
    }};
    handler();
    assert.equal(pauses, 1);
});
