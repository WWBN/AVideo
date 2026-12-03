// Local file fixtures only; no running AVideo, database or socket server is needed.
// Usage: node plugin/YPTSocket/tests/run-live-callback.cjs [--negative-control] [--verbose]
// CHROME_BIN overrides the browser; JQUERY_FILE (absolute path) tests another jQuery build, e.g. the version in package-lock.json.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { execFileSync } = require('node:child_process');
const root = path.resolve(__dirname, '../../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'avideo-live-callback-'));
const encode = text => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
const script = text => '<script>' + text.replace(/<\/script/gi, '<\\/script') + '</script>';
const fileScript = file => '<script src="' + pathToFileURL(path.join(root, file)).href + '"></script>';
const fixtures = ['live', 'scheduleLive', 'LiveLink', 'rebroadcast', 'PPVLive'].map((type, index) => {
    const title = encode('Café & Music "Live"');
    const href = '/live/' + index + '?a=1&b=2';
    const poster = index % 2 ? 'videos/poster.png?a=1&b=2' : 'https://cdn.invalid/poster.png?a=1&b=2';
    const replacements = {
        _unique_id_: 'live_fixture_' + index, _title_: title, _link_: href,
        _user_identification_: encode('João & Friends'), _user_photo_: '/videos/userPhoto/photo1.png',
        _imgJPG_: '<img src="/placeholder.png" data-src="' + poster + '" class="thumbsJPG img-responsive" height="130">',
        _imgGIF_: '<img src="/placeholder.png" data-src="/poster.webp" style="position: absolute; display: none;" class="thumbsGIF img-responsive" height="130">',
        _total_on_live_links_id_: '<div class="label label-primary videoViews" data-toggle="tooltip" title="Watching Now" style=""><i class="fa fa-eye"></i> <b class="total_on live_fixture_' + index + ' liveUsersOnline"><i class="fas fa-circle-notch fa-spin"></i></b></div><div class="label label-default" data-toggle="tooltip" title="Total Views"><i class="fa fa-user"></i> <b class="views_on_live_fixture_' + index + ' liveUsersViews">12</b></div>',
        _class_: 'live_fixture_' + index
    };
    const fill = file => read('plugin/Live/view/extraitems_templates/' + file).replace(/_unique_id_|_title_|_link_|_user_identification_|_user_photo_|_imgJPG_|_imgGIF_|_total_on_live_links_id_|_class_/g, key => replacements[key]);
    return { type, title, href, poster, className: replacements._unique_id_, key: 'fixture_' + index,
        html: fill('videoListItem.html'), htmlExtra: fill('extraItem.html'),
        htmlExtraVideoPage: fill('extraItemVideoPage.html'), htmlExtraVideoListItem: fill('videoListItem.html') };
});
// Extract the actual notification consumer, rather than duplicating its field mapping.
const menu = read('plugin/Live/view/menuRight.php');
const notificationConsumer = menu.slice(menu.indexOf('    function processUserNotificationFromApplication('), menu.indexOf('\n    <?php\n    include_once', menu.indexOf('    function processUserNotificationFromApplication(')));
if (!notificationConsumer.includes('addTemplateFromArray(itemsArray, false);')) throw Error('Notification consumer not found');
let socketSource = read('plugin/YPTSocket/script.js');
if (process.argv.includes('--negative-control')) {
    socketSource = socketSource.replace(/(registerWindowSocketCallback\('socketLive(?:ON|OFF)Callback', )sanitizeSocketLiveCallback/g, '$1sanitizeSocketCallbackObject');
}
const setup = `window.liveCardFixtures=${JSON.stringify(fixtures)};
window.user_notification_template=${JSON.stringify(read('plugin/UserNotifications/template.html'))};
window.user_notification_template_placeholder_image=''; window.requiredUserNotificationTemplateFields=[];
window.webSiteRootURL='https://fixture.invalid/'; window.isValidURL=v=>/^https?:/i.test(String(v));
window.webSocketTypes=Object.fromEntries(['UNDEFINED','ON_VIDEO_MSG','ON_LIVE_MSG','NEW_CONNECTION','NEW_DISCONNECTION','MSG_BATCH'].map(name=>[name,name])); window.empty=v=>v==null||v===false||v===''||(Array.isArray(v)&&!v.length);
window.Cookies={get(){},set(){}}; window.avideoCookieOptions=()=>({});
window.addEventListener('error',event=>{const pre=document.createElement('pre');pre.id='test-results';pre.textContent='FAIL '+event.message;document.body.append(pre);});`;
fs.writeFileSync(path.join(temp, 'fixture.html'), '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\' file:; img-src \'none\'; style-src \'unsafe-inline\'"><body>' +
    (process.env.JQUERY_FILE ? '<script src="' + pathToFileURL(path.resolve(process.env.JQUERY_FILE)).href + '"></script>' : fileScript('node_modules/jquery/dist/jquery.min.js')) + script(setup) + script(socketSource) +
    fileScript('plugin/UserNotifications/script.js') + script(notificationConsumer) + fileScript('plugin/Live/view/live.js') +
    fileScript('plugin/YPTSocket/tests/liveCallback.browser.js') + '</body>');
const chrome = process.env.CHROME_BIN || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
try {
    const output = execFileSync(chrome, ['--headless', '--disable-gpu', '--no-first-run', '--disable-background-networking',
        '--allow-file-access-from-files', '--user-data-dir=' + path.join(temp, 'profile'), '--virtual-time-budget=5000',
        '--dump-dom', pathToFileURL(path.join(temp, 'fixture.html')).href], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], timeout: 30000 });
    const result = output.match(/<pre id="test-results">([\s\S]*?)<\/pre>/);
    console.log(result ? (process.argv.includes('--verbose') ? result[1] : result[1].split('\n')[0]) : 'FAIL missing browser results');
    if (!result || !result[1].startsWith('PASS')) process.exitCode = 1;
} finally {
    if (path.dirname(path.resolve(temp)) !== path.resolve(os.tmpdir()) || !path.basename(temp).startsWith('avideo-live-callback-')) {
        throw Error('Unexpected fixture cleanup path');
    }
    fs.rmSync(temp, { recursive: true, force: true });
}
