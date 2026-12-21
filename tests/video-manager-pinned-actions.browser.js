// Loaded by tests/video-manager-pinned-actions.test.cjs in headless Chrome, with the real jQuery,
// view/js/videoManagerPinnedActions.js and view/css/content-manager.css. Rows mirror the markup of
// videoManagerFormatters.commands in view/managerVideos_body.php. Results go to <pre id="test-results">.
(async function () {
    const results = [];
    const check = (ok, name) => { if (!ok) throw Error(name); results.push(name); };
    const report = text => { const pre = document.createElement('pre'); pre.id = 'test-results'; pre.textContent = text; document.body.append(pre); };
    const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
    const $ = window.jQuery;

    window.calls = [];
    window.toasts = [];
    window.avideoToastError = msg => toasts.push(['error', msg]);
    window.avideoToastWarning = msg => toasts.push(['warning', msg]);
    window.globalToken = 'token-1';

    // Fake objects/videosManagerPinnedActions.json.php: applies each operation to its own list, like the server.
    const server = { pins: [], mode: 'ok', delay: 30, requests: [] };
    $.ajax = function (options) {
        const deferred = $.Deferred();
        server.requests.push(options.data);
        setTimeout(() => {
            const data = options.data;
            if (server.mode === 'fail') {
                deferred.reject({ status: 500 });
                return;
            }
            if (server.mode === 'session') {
                deferred.resolve({ error: true, msg: 'Your session changed. Reload the page.', sessionChanged: true, actions: [] });
                return;
            }
            let next = server.pins.slice();
            if (data.operation === 'restore') {
                next = [];
            } else if (data.operation === 'unpin') {
                next = next.filter(key => key !== data.pinKey);
            } else if (!next.includes(data.pinKey)) {
                if (next.length >= 3) {
                    deferred.resolve({ error: true, msg: 'limit', limitReached: true, actions: next });
                    return;
                }
                next.push(data.pinKey);
            }
            server.pins = next;
            deferred.resolve({ error: false, msg: '', actions: next, limitReached: next.length >= 3 });
        }, server.delay);
        return deferred.promise();
    };

    function commands(id, o) {
        const edit = '<button type="button" class="btn btn-xs btn-primary command-edit content-action-primary" data-row-id="' + id + '" title="Edit"><i class="fa-solid fa-pen-to-square"></i> Edit</button>';
        const del = '<button type="button" class="btn btn-default btn-xs command-delete" data-row-id="' + id + '" title="Delete"><i class="fa fa-trash"></i></button>';
        if (o.reduced) {
            return '<div class="content-actions">' + edit + del + '</div>';
        }
        const play = '<button type="button" class="btn btn-default btn-xs" title="Play" onclick="calls.push([\'play\',' + id + '])"><span class="fas fa-play"></span></button>';
        const quick = o.noQuickEdit ? '' : '<button type="button" class="btn btn-default btn-sm btn-xs btn-block edit-simple" data-manager-action="core.titleDescription" onclick="calls.push([\'quick\',' + id + '])"><i class="fas fa-heading"></i> ' + (o.longLabels ? 'Título e descrição detalhada do vídeo com uma tradução bem longa' : 'Title and Description') + '</button>';
        const thumb = '<button type="button" class="btn btn-default btn-block btn-sm btn-xs edit-thumbs" data-manager-action="core.thumbnail" onclick="calls.push([\'thumb\',' + id + '])" data-toggle="tooltip" title="Custom Thumbnail"><i class="far fa-image"></i> Custom Thumbnail</button>';
        const download = o.download ? '<a href="https://cdn.invalid/v' + id + '.mp4?download=1" class="btn btn-default btn-sm btn-xs  btn-block downloadhigest" data-manager-action="core.download" data-toggle="tooltip" title="Download" onclick="calls.push([\'download\',' + id + ']); return false;"><i class="fas fa-download"></i> Download</a>' : '';
        let plugins = '';
        if (o.sourceFiles) {
            plugins += '<button type="button" class="btn btn-default btn-light btn-sm btn-xs btn-block " data-manager-action="CustomizeUser.sourceFiles" onclick="calls.push([\'source\',' + id + '])" data-row-id="right" data-toggle="tooltip" data-placement="left" title="Source files"><i class="fas fa-file"></i> Source files</button>';
        }
        if (o.subtitles) {
            plugins += '<button type="button" class="btn btn-primary btn-light btn-sm btn-xs btn-block" data-manager-action="SubtitleSwitcher.upload" onclick="calls.push([\'upload\',' + id + '])" data-toggle="tooltip" title="Subtitles"><i class="fas fa-comment-dots"></i> Upload Subtitle</button>';
            plugins += '<button type="button" class="btn btn-primary btn-light btn-sm btn-xs btn-block" data-manager-action="SubtitleSwitcher.create" onclick="calls.push([\'create\',' + id + '])" data-toggle="tooltip" title="Subtitles"><i class="fas fa-comment-dots"></i> Create Subtitle</button>';
        }
        // An older plugin without the attribute, a button inside a plugin wrapper, and a key used twice in one row.
        plugins += '<button type="button" class="btn btn-default btn-light btn-sm btn-xs btn-block old-plugin" onclick="calls.push([\'bookmark\',' + id + '])"><i class="fas fa-bookmark"></i> Add Bookmarks</button>';
        plugins += '<span class="isFan isFan0"><button type="button" class="btn btn-success btn-xs btn-block wrapped" data-manager-action="FansSubscriptions.toggle"><i class="far fa-star"></i> For public</button></span>';
        // VideoDocuments starts its button with a line break.
        plugins += '<br><button type="button" class="btn btn-primary btn-light btn-sm btn-xs documents" onclick="calls.push([\'document\',' + id + '])" title="Upload Document"><i class="fas fa-upload"></i> Upload Document</button>';
        plugins += '<button type="button" class="btn btn-default btn-xs btn-block dup" data-manager-action="Dup.action"><i class="fas fa-a"></i> Dup A</button>';
        plugins += '<button type="button" class="btn btn-default btn-xs btn-block dup" data-manager-action="Dup.action"><i class="fas fa-b"></i> Dup B</button>';
        const files = '<button type="button" class="btn btn-default btn-xs btn-block download-file" onclick="$(\'#DownloadFiles' + id + '\').slideToggle();"><span class="fa fa-download"></span> Download File</button><div id="DownloadFiles' + id + '" style="display: none;"><a href="#" class="btn btn-default btn-xs btn-block">480p</a><button type="button" class="btn btn-default btn-xs btn-block" onclick="calls.push([\'check\',' + id + '])">Check downloads</button></div>';
        const html = '<div class="content-actions">' + edit + play + del +
            '<details class="content-disclosure"><summary class="content-chip content-action-menu" aria-label="More Options" title="More Options"><i class="fas fa-ellipsis-h text-primary" aria-hidden="true"></i></summary>' +
            '<div class="content-disclosure-panel">' + quick + thumb + download + plugins + files + '<span class="label label-success">Next video: x</span><!-- debug --></div></details></div>';
        // Another language: only the visible texts change, the keys stay the same.
        return o.lang === 'pt' ? html.split('Custom Thumbnail').join('Miniatura personalizada').split('Title and Description').join('Título e descrição') : html;
    }
    const rowOptions = {
        1: { download: true, sourceFiles: true, subtitles: true },
        2: { download: true, sourceFiles: true, subtitles: true },
        3: { download: false, sourceFiles: true },
        4: { reduced: true },
        5: { download: true, noQuickEdit: true, longLabels: true }
    };
    function draw(options = rowOptions) {
        // DataTables builds new rows from the formatter strings on every draw.
        $('#grid tbody').html(Object.entries(options).map(([id, o]) => '<tr data-id="' + id + '"><td class="controls">' + commands(id, o) + '</td></tr>').join(''));
        videoManagerPinnedActions.apply();
    }
    const row = id => document.querySelector('#grid tr[data-id="' + id + '"] .content-actions');
    const panel = id => row(id).querySelector(':scope > details > .content-disclosure-panel');
    const toggle = (id, key) => panel(id).querySelector(':scope > .manager-action-pin[data-manager-pin-for="' + key + '"]');
    const action = (id, key) => row(id).querySelector('[data-manager-action="' + key + '"]');
    const shortcuts = id => Array.from(row(id).children).filter(el => el.classList.contains('manager-action-shortcut')).map(el => el.getAttribute('data-manager-action'));
    const panelOrder = id => Array.from(panel(id).children).map(el => el.getAttribute('data-manager-action') || el.getAttribute('data-manager-pin-for') && ('pin:' + el.getAttribute('data-manager-pin-for')) || el.className);
    const settle = async () => { for (let i = 0; i < 100 && videoManagerPinnedActions.isSaving(); i++) { await wait(10); } await wait(5); };
    function centeredIcon(button) {
        const box = button.getBoundingClientRect();
        const icon = button.querySelector('i').getBoundingClientRect();
        return box.width > 0 && Math.abs(icon.left + icon.right - box.left - box.right) < 1 &&
            Math.abs(icon.top + icon.bottom - box.top - box.bottom) < 1;
    }

    try {
        document.body.insertAdjacentHTML('beforeend', '<div class="content-list"><table id="grid" class="table videosManager"><tbody></tbody></table></div>');
        videoManagerPinnedActions.init({
            root: '#grid', max: 3, pinned: [], usersId: 7, saveURL: 'https://site.invalid/objects/videosManagerPinnedActions.json.php',
            labels: { pin: 'Pin %s on all videos', unpin: 'Unpin %s from all videos', unpinShort: 'Unpin', hint: 'Pin up to 3 actions to show them on every video where they are available.',
                limit: 'You can pin up to 3 actions. Unpin one in this menu or use Restore default to free a space.', restore: 'Restore default',
                restoreTitle: 'Remove all pinned actions', saveError: 'Your pinned actions could not be saved. Please try again.' }
        });
        draw();
        const initialPanel = panelOrder(1);
        const initialRow = Array.from(row(1).children).map(el => el.className);

        // Default: nothing moves; eligible actions get an independent pin button right after them.
        check(shortcuts(1).length === 0 && initialRow.join('|').indexOf('manager-action-shortcut') === -1, 'without preferences the row actions keep their order');
        for (const key of ['core.titleDescription', 'core.thumbnail', 'core.download', 'CustomizeUser.sourceFiles', 'SubtitleSwitcher.upload', 'SubtitleSwitcher.create']) {
            const pin = toggle(1, key);
            check(pin && pin.previousElementSibling === action(1, key), 'pin button follows its action: ' + key);
            check(pin.getAttribute('aria-label') === 'Pin ' + action(1, key).textContent.trim() + ' on all videos', 'accessible name says it applies to all videos: ' + key);
            check(!action(1, key).contains(pin) && !pin.contains(action(1, key)), 'controls are not nested: ' + key);
            check(pin.tagName === 'BUTTON' && pin.type === 'button' && !pin.querySelector('.fa-star'), 'pin is a plain button with a thumbtack, not the Suggested star: ' + key);
        }
        check(!panel(1).querySelector('[data-manager-pin-for="FansSubscriptions.toggle"]') && !panel(1).querySelector('[data-manager-pin-for="Dup.action"]'), 'wrapped and ambiguous actions get no pin button');
        check(panel(1).querySelectorAll('.old-plugin').length === 1 && !panel(1).querySelector('.old-plugin + .manager-action-pin'), 'an older plugin button without a key stays as it is');
        check(panel(1).querySelector('.download-file').nextElementSibling.id === 'DownloadFiles1' && !panel(1).querySelector('#DownloadFiles1 .manager-action-pin'), 'the Download File submenu is untouched');
        check(row(4).children.length === 2 && !row(4).querySelector('.manager-action-pin, .manager-pins-note'), 'reduced menu rows are untouched');
        check(!toggle(3, 'core.download') && toggle(3, 'core.thumbnail'), 'a row without the direct download has no download pin');
        check(!toggle(5, 'core.titleDescription'), 'no quick edit pin when the quick editor is the main Edit');
        const note = panel(1).querySelector('.manager-pins-note');
        check(note && !note.hidden && note.textContent.includes('every video') && note.querySelector('.manager-pins-restore').hidden, 'the menu says the pin applies to every video; restore hidden without pins');

        // Pin Custom Thumbnail from video 1: nothing opens, every row that has it gets the same element as a shortcut.
        const thumb2 = action(2, 'core.thumbnail');
        row(1).querySelector('details').open = true; // the person opened More options of video 1
        check(Array.from(panel(1).querySelectorAll('.manager-action-pin')).every(centeredIcon), 'pin icons are centered in their buttons');
        const gapBefore = el => {
            let previous = el.previousElementSibling;
            while (previous && previous.tagName === 'BR') {
                previous = previous.previousElementSibling;
            }
            return Math.round(el.getBoundingClientRect().top - previous.getBoundingClientRect().bottom);
        };
        const documents = panel(1).querySelector('.documents');
        check(gapBefore(documents) === gapBefore(panel(1).querySelector('.wrapped').parentNode), 'a plugin line break leaves no empty row in the menu');
        check(Math.abs(documents.getBoundingClientRect().width - panel(1).querySelector('.old-plugin').getBoundingClientRect().width) < 1, 'a plugin button after a line break takes the menu width like the others');
        check(server.requests.length === 0, 'opening the menu and rendering pins never save a preference');
        toggle(1, 'core.thumbnail').focus();
        toggle(1, 'core.thumbnail').click();
        check(calls.length === 0, 'pinning does not open the thumbnail editor');
        check(shortcuts(1).join() === 'core.thumbnail' && shortcuts(2).join() === 'core.thumbnail' && shortcuts(3).join() === 'core.thumbnail', 'the shortcut appears at once in every compatible row');
        check(document.activeElement === toggle(1, 'core.thumbnail'), 'focus stays on the pin button');
        await settle();
        check(server.requests.length === 1 && server.requests[0].operation === 'pin' && server.requests[0].pinKey === 'core.thumbnail' && server.requests[0].users_id === 7 && server.requests[0].globalToken === 'token-1', 'one POST with the key, the page account and the token');
        check(action(2, 'core.thumbnail') === thumb2 && thumb2.parentNode === row(2), 'the shortcut is the original element, not a copy');
        check(thumb2.nextElementSibling.classList.contains('command-delete'), 'shortcuts sit right before Delete');
        check(row(2).lastElementChild.tagName === 'DETAILS' && row(2).firstElementChild.classList.contains('content-action-primary'), 'Edit stays first and More options last');
        check(document.querySelectorAll('#grid [data-manager-action="core.thumbnail"]').length === 5 - 1, 'no element was cloned (one per non-reduced row)');
        thumb2.click();
        check(JSON.stringify(calls) === '[["thumb","2"]]' || JSON.stringify(calls) === '[["thumb",2]]', 'the shortcut of video 2 opens the editor of video 2 once');
        calls.length = 0;
        check(toggle(2, 'core.thumbnail').classList.contains('is-pinned') && toggle(2, 'core.thumbnail').getAttribute('aria-label') === 'Unpin Custom Thumbnail from all videos', 'the menu shows what is pinned and how to unpin it');
        check(toggle(2, 'core.thumbnail').textContent.includes('Custom Thumbnail') && toggle(2, 'core.thumbnail').textContent.includes('Unpin'), 'the pinned state is visible as text');
        check(getComputedStyle(thumb2).fontSize === '0px' && getComputedStyle(thumb2.querySelector('i')).fontSize === '12px', 'shortcut shows its icon only; its text stays as the accessible name');
        check(thumb2.getAttribute('title') === 'Custom Thumbnail', 'shortcut keeps its tooltip');
        check(centeredIcon(thumb2), 'the icon-only shortcut is centered');
        toggle(1, 'core.thumbnail').click();
        toggle(1, 'core.download').focus();
        await settle();
        check(document.activeElement === toggle(1, 'core.download'), 'a completed save does not steal focus after Tab');
        toggle(1, 'core.thumbnail').click();
        await settle();
        const beforeRedraw = server.requests.length;

        // Idempotent: more applies and a new draw never duplicate anything.
        videoManagerPinnedActions.apply();
        videoManagerPinnedActions.apply();
        check(panel(1).querySelectorAll('.manager-action-pin').length === 6 && panel(1).querySelectorAll('.manager-pins-note').length === 1 && shortcuts(1).length === 1, 'apply() is idempotent');
        draw();
        draw();
        check(shortcuts(1).join() === 'core.thumbnail' && panel(1).querySelectorAll('.manager-action-pin').length === 6, 'redraws apply the saved choice to new rows');
        toggle(3, 'core.thumbnail').click();
        await settle();
        check(server.requests.length === beforeRedraw + 1 && server.requests[beforeRedraw].operation === 'unpin', 'after several redraws one click sends one request');
        check(JSON.stringify(panelOrder(1)) === JSON.stringify(initialPanel), 'unpinned actions go back to their place in the menu');
        check(!action(1, 'core.titleDescription').hasAttribute('title'), 'a tooltip added for the shortcut is removed again');

        // Up to three; the fourth is explained, nothing is replaced.
        for (const key of ['core.titleDescription', 'SubtitleSwitcher.upload', 'SubtitleSwitcher.create']) {
            toggle(1, key).click();
            await settle();
        }
        check(shortcuts(1).join() === 'core.titleDescription,SubtitleSwitcher.upload,SubtitleSwitcher.create', 'shortcuts keep the order they were pinned in');
        check(!action(1, 'SubtitleSwitcher.upload').classList.contains('manager-action-icon-only') && !action(1, 'SubtitleSwitcher.create').classList.contains('manager-action-icon-only'), 'two shortcuts with the same icon keep their text');
        check(action(1, 'core.titleDescription').classList.contains('manager-action-icon-only'), 'a shortcut with its own icon is icon only');
        check(shortcuts(3).join() === 'core.titleDescription', 'a row only shows the pinned actions it has');
        const requests = server.requests.length;
        check(toggle(1, 'core.thumbnail').getAttribute('aria-disabled') === 'true', 'at the limit the other pins are marked unavailable');
        toggle(1, 'core.thumbnail').click();
        await settle();
        check(server.requests.length === requests && shortcuts(1).length === 3 && toasts.pop()[1].includes('Restore default'), 'the fourth pin explains how to free a space, without a request');
        check(panel(1).querySelector('.manager-pins-note').classList.contains('is-limit') && !panel(1).querySelector('.manager-pins-restore').hidden, 'the menu explains the limit and offers Restore default');

        // Restore default: everything goes back, focus lands on a pin button of the same menu.
        row(2).querySelector('details').open = true;
        panel(2).querySelector('.manager-pins-restore').focus();
        panel(2).querySelector('.manager-pins-restore').click();
        await settle();
        check(server.requests.pop().operation === 'restore' && shortcuts(1).length === 0 && shortcuts(2).length === 0, 'Restore default removes every shortcut');
        check(JSON.stringify(panelOrder(1)) === JSON.stringify(initialPanel), 'menus are back to the default');
        check(document.activeElement && document.activeElement.classList.contains('manager-action-pin') && panel(2).contains(document.activeElement), 'focus moves to a pin button of the same menu');
        toggle(2, 'core.thumbnail').click();
        await settle();
        panel(2).querySelector('.manager-pins-restore').focus();
        panel(2).querySelector('.manager-pins-restore').click();
        toggle(2, 'core.download').focus();
        await settle();
        check(document.activeElement === toggle(2, 'core.download'), 'restore does not steal focus after Tab');

        // Failure: the change is undone and the standard error toast is shown.
        server.mode = 'fail';
        toggle(1, 'core.download').click();
        check(shortcuts(1).join() === 'core.download', 'the change shows at once');
        await settle();
        check(shortcuts(1).length === 0 && toasts.pop()[0] === 'error', 'a failed save is undone with an error toast');
        server.mode = 'session';
        toggle(1, 'core.download').click();
        await settle();
        check(shortcuts(1).length === 0 && toasts.pop()[1].includes('session changed'), 'a page of another account is undone too');
        server.mode = 'ok';

        // Fast repeated clicks: one change at a time.
        server.delay = 80;
        const before = server.requests.length;
        toggle(1, 'core.download').click();
        toggle(1, 'core.download').click();
        toggle(2, 'core.thumbnail').click();
        await settle();
        check(server.requests.length === before + 1 && shortcuts(1).join() === 'core.download', 'clicks during a save are ignored');
        server.delay = 30;

        // Stale preference (plugin removed): no button appears, it still counts and Restore default clears it.
        server.pins = ['OldPlugin.removed', 'core.download'];
        videoManagerPinnedActions.init({ root: '#grid', max: 3, pinned: ['OldPlugin.removed', 'core.download', '<bad>'], usersId: 7, saveURL: 'x', labels: { pin: 'Pin %s on all videos', unpin: 'Unpin %s from all videos', unpinShort: 'Unpin', hint: 'hint', limit: 'limit Restore default', restore: 'Restore default', restoreTitle: 'r', saveError: 'e' } });
        draw();
        check(videoManagerPinnedActions.getPinned().join() === 'OldPlugin.removed,core.download', 'invalid saved keys are ignored');
        check(!document.querySelector('[data-manager-action="OldPlugin.removed"]') && shortcuts(1).join() === 'core.download' && shortcuts(3).length === 0, 'an obsolete key produces no button');
        check(!panel(3).querySelector('.manager-pins-restore').hidden, 'Restore default is offered even where no pinned action is shown');
        const clicks = server.requests.length;
        toggle(1, 'core.thumbnail').click();
        await settle();
        check(server.requests.length === clicks + 1 && shortcuts(1).join() === 'core.download,core.thumbnail', 'one click after re-init sends one request');
        check($._data(document.querySelector('#grid'), 'events').click.length === 2, 're-init binds the delegated events once');

        // Language change: the saved keys still match, the names follow the new texts.
        draw({ 1: { download: true, lang: 'pt' }, 3: { lang: 'pt' } });
        check(shortcuts(1).join() === 'core.download,core.thumbnail' && action(1, 'core.thumbnail').textContent.includes('Miniatura personalizada'), 'pinned keys match rows in another language');
        check(toggle(1, 'core.thumbnail').getAttribute('aria-label') === 'Unpin Miniatura personalizada from all videos', 'the pin name uses the translated action text');
        draw();

        // Long translations: the text pin wraps inside the menu and the row does not grow sideways.
        const width = document.querySelector('#grid').getBoundingClientRect().width;
        toggle(5, 'core.download').click();
        await settle();
        check(Math.abs(document.querySelector('#grid').getBoundingClientRect().width - width) < 1, 'pinning does not change the table width');
        check(document.documentElement.scrollWidth <= window.innerWidth, 'no horizontal scroll');

        // Compact mode (one flex line on wide screens): shortcuts keep the size of the other buttons, rows only wrap if needed.
        document.body.classList.add('compact');
        const compactShortcut = action(1, 'core.thumbnail');
        check(centeredIcon(compactShortcut), 'the compact shortcut icon is centered');
        check(compactShortcut.getBoundingClientRect().width < row(1).getBoundingClientRect().width / 2, 'compact shortcuts are not full width');
        check(getComputedStyle(row(1)).flexWrap === 'wrap' && getComputedStyle(row(4)).flexWrap === 'nowrap', 'compact rows wrap only where there are shortcuts');
        check(Array.from(row(1).children).every(el => el.getBoundingClientRect().right <= row(1).getBoundingClientRect().right + 1), 'nothing is cut in compact mode');
        document.body.classList.remove('compact');

        report('PASS ' + results.length + ' checks\n' + results.join('\n'));
    } catch (error) {
        report('FAIL ' + error.message + '\npassed before: ' + results.length + '\n' + results.join('\n'));
    }
})();
