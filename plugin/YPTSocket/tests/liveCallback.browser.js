// Loaded by a local browser fixture with the real jQuery and plugin/YPTSocket/script.js (GHSA-6hmv-7wwx-cgch).
// window.liveCardFixtures holds live cards built from plugin/Live/view/extraitems_templates/*.html the way
// Live::getLiveApplicationModelArray() fills them. Results are written to <pre id="test-results">.
$(async function () {
    const results = [];
    const check = (ok, name) => { if (!ok) throw Error(name); results.push(name); };
    const report = text => $('body').append($('<pre id="test-results">').text(text));
    try {
        const marker = 'window.__liveCardMarker=1';
        const untrusted = [
            '<div id="a"><img src="x" onerror="' + marker + '"></div>',
            '<div id="a"></div><script>' + marker + '<\/script>',
            '<script>' + marker + '<\/script><div id="a"></div>',
            '<div id="a"><svg onload="' + marker + '"></svg></div>',
            '<div id="a"><math><mi xlink:href="javascript:' + marker + '">x</mi></math></div>',
            '<div id="a"><iframe srcdoc="x"></iframe></div>',
            '<div id="a"><a href="javascript:' + marker + '">x</a></div>',
            '<div id="a"><a href=" JavaScript:' + marker + '">x</a></div>',
            '<div id="a"><a href="java&#9;script:' + marker + '">x</a></div>',
            '<div id="a"><img src="data:image/svg+xml,x"></div>',
            '<div id="a"><noscript><p title="</noscript><img src=x onerror=' + marker + '>"></p></noscript></div>',
            '<base href="https://other.invalid/"><div id="a"></div>',
            '<div id="a"><meta http-equiv="refresh" content="0"></div>',
            '<div id="a"><style>x{}</style></div>',
            '<div id="a"><form action="https://other.invalid/"><button>x</button></form></div>',
            '<div id="a"><template><img src=x onerror="' + marker + '"></template></div>',
            '<div id="a"><input autofocus onfocus="' + marker + '"></div>',
            '<div id="a" onclick="' + marker + '"></div>',
            'text<img src=x onerror="' + marker + '">'
        ];
        for (const html of untrusted) {
            check(!isSafeSocketLiveCardHTML(html), 'unexpected markup is refused: ' + html);
        }

        // $() interprets plain strings as selectors, not card markup. They must never move existing page nodes.
        $('body').append('<div id="live-selector-control"><span>Existing page node</span></div>');
        check($('#live-selector-control')[0] === document.getElementById('live-selector-control'), 'selector control resolves an existing page node');
        for (const html of ['#live-selector-control', 'body', '', '   ', 'ordinary text', '&lt;div&gt;',
            'body <span>text</span>', '#live-selector-control <span>text</span>']) {
            check(!isSafeSocketLiveCardHTML(html), 'text or a selector is not card markup: ' + html);
        }

        const cards = window.liveCardFixtures;
        check(Array.isArray(cards) && cards.length >= 3, 'fixtures loaded');
        for (const card of cards) {
            for (const field of socketLiveCardHTMLFields) {
                check(isSafeSocketLiveCardHTML(card[field]), 'server card markup is kept: ' + card.title + ' ' + field);
                check(parseSocketLiveCardHTML(card[field]).innerHTML === $('<div>').append($(card[field])).html(), 'inert and jQuery parsers agree for server card: ' + card.type + ' ' + field);
            }
            for (const callback of ['socketLiveONCallback', 'socketLiveOFFCallback']) {
                let received;
                const listener = event => { received = event.detail; };
                document.addEventListener(callback, listener);
                processSocketJson({ callback, msg: { key: 'fixture', stats: [ { applications: [card] } ] } });
                document.removeEventListener(callback, listener);
                const sanitized = received.stats[0].applications[0];
                for (const field of socketLiveCardHTMLFields) {
                    check(sanitized[field] === card[field], 'both live callbacks preserve server markup: ' + card.type + ' ' + field);
                }
                const rendered = $('<div>').append(getTemplateFromArray({ title: sanitized.title, href: sanitized.href, image: sanitized.poster,
                    element_class: sanitized.className + ' ' + sanitized.type + '_app', element_id: sanitized.className }));
                check(rendered.find('.media-heading').text().trim() === parseSocketLiveCardHTML(card.title).textContent, 'notification title preserves accents, quotes and ampersands: ' + card.type);
                check(rendered.find('a').attr('href') === webSiteRootURL + card.href, 'notification link preserves its query: ' + card.type);
                check(rendered.find('[data-src]').attr('data-src') === (/^https?:/.test(card.poster) ? card.poster : webSiteRootURL + card.poster), 'notification poster preserves CDN or relative URL: ' + card.type);
                check(rendered.find('.userNotifications').attr('id') === card.className, 'notification identifier is unchanged: ' + card.type);
            }
        }
        for (const html of ['<DIV id="case"><SPAN>Text &amp; Café</SPAN></DIV>', '<div id="self-closing"/><img src="/photo.png">',
            '<!-- comment --><p title="&quot;quote&quot;">one<br>two</p>', '<a href="/live?a=1&amp;b=2"><strong>Live</strong></a>']) {
            check(isSafeSocketLiveCardHTML(html), 'allowed parser edge case accepted');
            check(parseSocketLiveCardHTML(html).innerHTML === $('<div>').append($(html)).html(), 'inert and jQuery parsers agree for allowed edge case');
        }

        // jQuery wraps these tags in a table or select before parsing; the check must see the elements jQuery builds.
        for (const tag of ['td', 'th', 'tr', 'tbody', 'thead', 'tfoot', 'caption', 'colgroup', 'col', 'option', 'optgroup']) {
            const html = '<' + tag + ' data-unlisted="1"></' + tag + '>';
            check($('<div>').append($(html)).find('[data-unlisted]').length === 1, 'jQuery keeps the wrapped tag: ' + tag);
            check(!isSafeSocketLiveCardHTML(html), 'wrapped tag is refused as jQuery parses it: ' + tag);
        }

        // plugin/Live/view/socket.js parses a string detail again, so a message encoded more than once must be checked too.
        for (const callback of ['socketLiveONCallback', 'socketLiveOFFCallback']) {
            for (const [card, keepsMarkup] of [[{ key: 'poc', html: untrusted[0] }, false], [cards[0], true]]) {
                let message = { key: 'fixture', stats: { applications: [card] } };
                for (let times = 1; times <= 3; times++) {
                    message = JSON.stringify(message);
                    let received;
                    const listener = event => { received = event.detail; };
                    document.addEventListener(callback, listener);
                    processSocketJson({ callback, msg: message });
                    document.removeEventListener(callback, listener);
                    check(typeof received === 'object' && received !== null, 'encoded detail reaches the listener as an object: ' + callback + ' ' + times);
                    const app = received.stats.applications[0];
                    check(keepsMarkup ? app.html === card.html : !('html' in app), 'encoded detail is checked: ' + callback + ' ' + times + ' ' + keepsMarkup);
                }
            }
            let received;
            const listener = event => { received = event.detail; };
            document.addEventListener(callback, listener);
            processSocketJson({ callback, msg: JSON.stringify('not json') });
            document.removeEventListener(callback, listener);
            check(received && typeof received === 'object' && !Object.keys(received).length, 'undecodable string detail becomes an empty object: ' + callback);
        }

        // The same path a socket message takes: allowlist dispatch -> sanitizer -> document event.
        let detail;
        document.addEventListener('socketLiveONCallback', event => { detail = event.detail; });
        const legit = JSON.parse(JSON.stringify(cards[0]));
        processSocketJson({ callback: 'socketLiveONCallback', msg: { key: 'abc123', live_servers_id: 0, cleanKey: 'abc123',
            stats: { 0: { applications: [legit] }, applications: [legit], countLiveStream: 1 } } });
        const kept = detail.stats.applications[0];
        for (const field of socketLiveCardHTMLFields) {
            check(kept[field] === cards[0][field], 'server card reaches the listener unchanged: ' + field);
        }
        check(kept.title === cards[0].title, 'server title is not encoded twice');
        check(kept.href === cards[0].href.replace(/&/g, '&amp;') && kept.poster === cards[0].poster.replace(/&/g, '&amp;'), 'server URLs only get attribute encoding');

        // Use the real Live field mapping and UserNotifications template. Arrays must not reach
        // String.replace() unencoded, nor may an array URL evade the scheme check.
        const originalAddTemplate = window.addTemplateFromArray;
        let notificationMarkup;
        window.addTemplateFromArray = fields => { notificationMarkup = getTemplateFromArray(fields); };
        for (const callback of ['socketLiveONCallback', 'socketLiveOFFCallback']) {
            for (const field of ['title', 'href', 'poster', 'className', 'type']) {
                for (const value of [[['"><img src=x onerror="' + marker + '">']], ['javascript:' + marker]]) {
                    const card = Object.assign({}, cards[0], { [field]: value });
                    let received;
                    const listener = event => { received = event.detail; };
                    document.addEventListener(callback, listener);
                    processSocketJson({ callback, msg: { json: { key: 'fixture', stats: { 0: { applications: [card] } } } } });
                    document.removeEventListener(callback, listener);
                    const sanitized = received.json.stats[0].applications[0];
                    processUserNotificationFromApplication(sanitized);
                    const rendered = $('<div>').append(notificationMarkup);
                    check(!rendered.find('[onerror]').length && !/javascript:/i.test(notificationMarkup), 'non-string notification field is refused: ' + callback + ' ' + field);
                    for (const htmlField of socketLiveCardHTMLFields) {
                        check(sanitized[htmlField] === card[htmlField], 'valid card markup survives invalid metadata: ' + field + ' ' + htmlField);
                    }
                }
            }
        }
        window.addTemplateFromArray = originalAddTemplate;

        const forged = { key: 'poc', title: '<img src=x onerror="' + marker + '">', href: 'javascript:' + marker, poster: 'https://x.test/a.png" onload="' + marker,
            className: 'a" onclick="' + marker, type: 'Live', html: untrusted[0], htmlExtra: cards[0].htmlExtra };
        processSocketJson({ callback: 'socketLiveONCallback', msg: { key: 'poc', live_servers_id: '0, title', cleanKey: 'a=1\nx:empty(' + marker + ')',
            stats: { 0: { applications: [forged] }, applications: [forged], json: { stats: { applications: [forged] } } } } });
        for (const app of [detail.stats[0].applications[0], detail.stats.applications[0], detail.stats.json.stats.applications[0]]) {
            check(socketLiveCardHTMLFields.every(field => !(field in app)), 'card with unexpected markup loses all its markup');
            check(!/[<>"]/.test(app.title + app.poster + app.className), 'notification text fields are encoded');
            check(app.href === '', 'non-http link is removed');
        }

        // The consumer in plugin/Live/view/menuRight.php: $(html) then prepend. Nothing may run.
        $('body').append('<div id="availableLiveStream"></div>');
        for (const app of [detail.stats.applications[0], kept]) {
            if (typeof app.html !== 'undefined') {
                $('#availableLiveStream').prepend($(app.html));
            }
        }
        check($('#availableLiveStream').children().length === 1, 'only the server card was rendered');

        // Control: the harness sink really runs markup, so a passing result above is meaningful.
        $('body').append($('<div id="control">').append($('<img src="x" onerror="window.__liveCardControl=1">')));

        setTimeout(function () {
            try {
                check(window.__liveCardControl === 1, 'control markup ran in this harness');
                check(window.__liveCardMarker === undefined, 'no forged markup ran');
                report('PASS ' + results.length + '\n' + results.join('\n'));
            } catch (error) {
                report('FAIL ' + error.message);
            }
        }, 1500);
    } catch (error) {
        report('FAIL ' + error.message);
    }
});
