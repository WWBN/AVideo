var socketConnectRequested = 0;
var totalDevicesOnline = 0;
var yptSocketResponse;
var tokenRefreshTimeout;

var socketResourceId;
var socketConnectTimeout;
var users_id_online = undefined;

var socketConnectRetryTimeout = 2000;

var connWS;
var socket;
var socketReady = false;
var socketReadyTimeout;
var socketTokenFetching = false;
var socketTokenCallbacks = [];
var socketSendQueue = [];
var socketSendTimer;
var socketSendQueueLimit = 1000;
var socketSendLifetime = 30000;

// Debug flag for socket logging - set to true to enable verbose logging
var AVIDEO_SOCKET_DEBUG = false;

function socketLog() {
    if (AVIDEO_SOCKET_DEBUG && console && console.log) {
        var args = Array.prototype.slice.call(arguments);
        args.unshift('[YPTSocket]');
        console.log.apply(console, args);
    }
}

// client.browser/os come from get_browser_name()/getOS() (PHP), whose fallback embeds the raw User-Agent header, so they must be escaped before reaching innerHTML
function socketEscapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function socketWarn() {
    if (console && console.log) {
        var args = Array.prototype.slice.call(arguments);
        args.unshift('[YPTSocket]');
        console.log.apply(console, args);
    }
}

function socketError() {
    if (console && console.error) {
        var args = Array.prototype.slice.call(arguments);
        args.unshift('[YPTSocket]');
        console.error.apply(console, args);
    }
}

// Allowlist of socket callback names a peer is permitted to trigger. A denylist of
// native functions is not enough - any function AVideo itself defines on window (e.g.
// one that touches innerHTML/eval) would still be a usable gadget. Plugins that need to
// react to a socket callback must opt in here instead of relying on window[name] lookup.
var socketCallbackAllowlist = {};

function registerSocketCallback(name, fn, sanitizeDetails) {
    if (typeof name === 'string' && typeof fn === 'function') {
        socketCallbackAllowlist[name] = {
            callback: fn,
            sanitizeDetails: typeof sanitizeDetails === 'function' ? sanitizeDetails : null
        };
    }
}

// Shared by plugin/WebRTC/call/caller.js and plugin/YPTSocket/caller.js, which only differ
// in the link-opening callback (openWebRTCLink vs openMeetLink) - avoids repeating the rest.
function registerCallSocketCallbacks(linkCallbackName, linkCallbackFn) {
    registerSocketCallback('incomeCall', incomeCall, sanitizeSocketCallDetails);
    registerSocketCallback('hangUpCall', hangUpCall, sanitizeSocketCallDetails);
    registerSocketCallback('hideCall', hideCall, sanitizeSocketCallDetails);
    registerSocketCallback('callAccepted', callAccepted, sanitizeSocketCallDetails);
    registerSocketCallback(linkCallbackName, linkCallbackFn, sanitizeSocketCallbackURL);
    registerSocketCallback('callModalIFrameClosed', callModalIFrameClosed);
    registerSocketCallback('hideCallPleaseWait', hideCallPleaseWait);
}

function cloneSocketCallbackDetails(value, depth) {
    depth = depth || 0;
    if (depth > 10) {
        return null;
    }
    if (value === null || typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
        return value;
    }
    if (Array.isArray(value)) {
        return value.map(function (item) {
            return cloneSocketCallbackDetails(item, depth + 1);
        });
    }
    if (typeof value !== 'object') {
        return null;
    }

    var clone = {};
    Object.keys(value).forEach(function (key) {
        var normalizedKey = key.toLowerCase();
        if (
            normalizedKey === '__proto__' ||
            normalizedKey === 'prototype' ||
            normalizedKey === 'constructor' ||
            normalizedKey === 'eval' ||
            normalizedKey === 'actions' ||
            normalizedKey === 'autoevalcodeonhtml' ||
            normalizedKey === 'callback'
        ) {
            return;
        }
        clone[key] = cloneSocketCallbackDetails(value[key], depth + 1);
    });
    return clone;
}

// Quotes must be escaped too: callers put these values inside quoted attributes (GHSA-xmc9-vj2h-rhhm).
function escapeSocketCallbackHTML(value) {
    return socketEscapeHtml(value);
}

// Escapes every string at any depth: sinks turn arrays into text ('' + array, String.replace(re, array)).
function escapeSocketCallbackStringsDeep(value) {
    if (typeof value === 'string') {
        return escapeSocketCallbackHTML(value);
    }
    if (Array.isArray(value)) {
        return value.map(escapeSocketCallbackStringsDeep);
    }
    if (value && typeof value === 'object') {
        Object.keys(value).forEach(function (key) {
            value[key] = escapeSocketCallbackStringsDeep(value[key]);
        });
    }
    return value;
}

function sanitizeSocketCallbackObject(details) {
    return cloneSocketCallbackDetails(details);
}

function sanitizeSocketCallbackText(details) {
    return escapeSocketCallbackHTML(details);
}

function sanitizeSocketCallbackStrings(details) {
    var sanitized = cloneSocketCallbackDetails(details);
    if (!sanitized || typeof sanitized !== 'object') {
        return {};
    }
    return escapeSocketCallbackStringsDeep(sanitized);
}

function sanitizeSocketUserNotification(details) {
    var sanitized = sanitizeSocketCallbackStrings(details);
    // These fields are inserted directly into the notification template as markup/attributes.
    sanitized.onclick = '';
    sanitized.html = '';
    sanitized.id = parseInt(sanitized.id) || 0;
    sanitized.priority = parseInt(sanitized.priority) || 0;
    sanitized.toast = Boolean(sanitized.toast);
    return sanitized;
}

// Any socket peer, anonymous visitors included, can send the live on/off callbacks, and plugin/Live/view/menuRight.php
// inserts each card's markup with $() (GHSA-6hmv-7wwx-cgch). The server builds these cards only from
// plugin/Live/view/extraitems_templates/*.html and the LiveUsers labels, so a card whose markup uses any other element,
// attribute or URL scheme is dropped. The page shows it again on its next stats update or reload.
var socketLiveCardHTMLFields = ['html', 'htmlExtra', 'htmlExtraVideoPage', 'htmlExtraVideoListItem'];
var socketLiveCardTags = ['DIV', 'SPAN', 'A', 'IMG', 'STRONG', 'B', 'I', 'EM', 'SMALL', 'P', 'BR'];
var socketLiveCardAttributes = ['class', 'id', 'style', 'title', 'alt', 'height', 'width', 'itemprop', 'data-toggle', 'data-placement', 'data-live-views', 'target', 'href', 'src', 'data-src'];
var socketLiveCardURLAttributes = ['href', 'src', 'data-src'];

function parseSocketLiveCardHTML(html) {
    // The container belongs to an inert document: nothing in it loads or runs while it is checked.
    var inertDocument = document.implementation.createHTMLDocument('');
    var container = inertDocument.createElement('div');
    if (typeof jQuery === 'function' && typeof jQuery.parseHTML === 'function') {
        // Parse as $() and .prepend() do: jQuery wraps table tags (td, tr, caption, col...) in a table first,
        // while a plain innerHTML drops them, so it would not check the elements the page really gets.
        jQuery.parseHTML(String(html), inertDocument, true).forEach(function (node) {
            container.appendChild(node);
        });
        return container;
    }
    container.innerHTML = html;
    return container;
}

function isSocketLiveCardURL(value) {
    var url = String(value).trim();
    if (/[\u0000-\u001f\u007f]/.test(url)) {
        return false;
    }
    var scheme = url.match(/^([a-z][a-z0-9+.-]*):/i);
    return !scheme || /^https?$/i.test(scheme[1]);
}

function isSafeSocketLiveCardHTML(html) {
    // Match the HTML path in $(): a prefix containing selector text must not be parsed as card markup.
    if (typeof html !== 'string' || !/^\s*</.test(html)) {
        return false;
    }
    var elements = parseSocketLiveCardHTML(html).querySelectorAll('*');
    // $() treats text-only strings as selectors; they must not resolve existing page elements as a live card.
    if (!elements.length) {
        return false;
    }
    for (var i = 0; i < elements.length; i++) {
        if (socketLiveCardTags.indexOf(elements[i].tagName) === -1) {
            return false;
        }
        var attributes = elements[i].attributes;
        for (var j = 0; j < attributes.length; j++) {
            var name = attributes[j].name.toLowerCase();
            if (socketLiveCardAttributes.indexOf(name) === -1) {
                return false;
            }
            if (socketLiveCardURLAttributes.indexOf(name) !== -1 && !isSocketLiveCardURL(attributes[j].value)) {
                return false;
            }
        }
    }
    return true;
}

function sanitizeSocketLiveCards(value) {
    if (!value || typeof value !== 'object') {
        return;
    }
    var hasCard = socketLiveCardHTMLFields.some(function (field) {
        return Object.prototype.hasOwnProperty.call(value, field);
    });
    if (hasCard) {
        var isSafe = socketLiveCardHTMLFields.every(function (field) {
            return !Object.prototype.hasOwnProperty.call(value, field) || isSafeSocketLiveCardHTML(value[field]);
        });
        if (!isSafe) {
            socketWarn('Dropped a live card with unexpected markup');
            socketLiveCardHTMLFields.forEach(function (field) {
                delete value[field];
            });
        }
        // processUserNotificationFromApplication() puts these in the notification template markup.
        value.title = typeof value.title === 'string' ? escapeSocketCallbackHTML(parseSocketLiveCardHTML(value.title).textContent) : '';
        ['href', 'poster'].forEach(function (field) {
            value[field] = typeof value[field] === 'string' && isSocketLiveCardURL(value[field]) ? escapeSocketCallbackHTML(value[field]) : '';
        });
        ['className', 'type'].forEach(function (field) {
            value[field] = typeof value[field] === 'string' ? escapeSocketCallbackHTML(value[field]) : '';
        });
    }
    Object.keys(value).forEach(function (key) {
        sanitizeSocketLiveCards(value[key]);
    });
}

function sanitizeSocketLiveCallback(details) {
    // plugin/Live/view/socket.js JSON-parses a string detail again, so a message encoded more than once must be
    // decoded and checked here; the server always sends an object.
    for (var depth = 0; typeof details === 'string' && depth < 5; depth++) {
        try {
            details = JSON.parse(details);
        } catch (error) {
            return {};
        }
    }
    if (typeof details === 'string') {
        return {};
    }
    var sanitized = cloneSocketCallbackDetails(details);
    sanitizeSocketLiveCards(sanitized);
    return sanitized;
}

function sanitizeSocketCallDetails(details) {
    var sanitized = cloneSocketCallbackDetails(details);
    if (!sanitized || typeof sanitized !== 'object') {
        return {};
    }
    ['from_users_id', 'to_users_id', 'users_id'].forEach(function (key) {
        if (Object.prototype.hasOwnProperty.call(sanitized, key)) {
            sanitized[key] = parseInt(sanitized[key]) || 0;
        }
    });
    sanitized.playCallBusySound = sanitized.playCallBusySound ? 1 : 0;
    return sanitized;
}

function sanitizeSocketCallbackURL(details) {
    try {
        var url = new URL(String(details || ''), window.location.href);
        if (url.protocol === 'http:' || url.protocol === 'https:') {
            return url.href;
        }
    } catch (error) {
        // Return an empty URL below.
    }
    return '';
}

function sanitizeSocketRedirect(details) {
    var sanitized = cloneSocketCallbackDetails(details);
    if (!sanitized || typeof sanitized !== 'object' || !sanitized.redirectLive) {
        return {};
    }

    var redirect = sanitized.redirectLive;
    try {
        var url = new URL(String(redirect.viewerUrl || ''), window.location.href);
        if (url.protocol !== 'http:' && url.protocol !== 'https:') {
            redirect.viewerUrl = '';
        } else {
            redirect.viewerUrl = url.href;
        }
    } catch (error) {
        redirect.viewerUrl = '';
    }
    redirect.users_id = parseInt(redirect.users_id) || 0;
    // Socket peers are not authoritative redirect sources. Require an explicit click instead
    // of allowing the callback to start the automatic redirect countdown.
    redirect.requireConfirmation = true;
    return sanitized;
}

function safeSocketAvideoResponse(response) {
    if (!response || typeof response !== 'object') {
        return;
    }
    if (response.responseJSON && typeof response.responseJSON === 'object') {
        response = response.responseJSON;
    }
    var msg = response.msg || (typeof response.error === 'string' ? response.error : '');
    if (response.error) {
        if (typeof avideoAlertError === 'function') {
            avideoAlertError(String(msg || __('Error')));
        }
        return;
    }

    var safeMsg = escapeSocketCallbackHTML(msg || __('Success'));
    if (response.warning && typeof avideoToastWarning === 'function') {
        avideoToastWarning(safeMsg);
    } else if (response.info && typeof avideoToastInfo === 'function') {
        avideoToastInfo(safeMsg);
    } else if (typeof avideoToastSuccess === 'function') {
        avideoToastSuccess(safeMsg);
    }
}

function safeSocketRedirect(details) {
    if (
        !details ||
        !details.redirectLive ||
        typeof isLive !== 'function' ||
        typeof window.redirectLive !== 'function'
    ) {
        return;
    }
    var currentLive = isLive();
    if (!currentLive || parseInt(currentLive.users_id) !== details.redirectLive.users_id) {
        return;
    }
    window.redirectLive(details);
}

// Resolve functions when a message arrives because some plugin scripts load before YPTSocket
// and others load after it. The callback name itself is still fixed by this allowlist.
function registerWindowSocketCallback(name, sanitizeDetails) {
    registerSocketCallback(name, function (details) {
        var callback = window[name];
        if (typeof callback === 'function') {
            callback(details);
        }
    }, sanitizeDetails);
}

function registerSocketEvent(name, sanitizeDetails) {
    registerSocketCallback(name, defaultCallback, sanitizeDetails);
}

registerSocketCallback('avideoResponse', safeSocketAvideoResponse, sanitizeSocketCallbackObject);
registerSocketCallback('avideoToastSuccess', function (details) {
    if (typeof avideoToastSuccess === 'function') {
        avideoToastSuccess(details);
    }
}, sanitizeSocketCallbackText);
registerWindowSocketCallback('socketClearSessionCache', sanitizeSocketCallbackObject);
registerWindowSocketCallback('aiSocketMessage', sanitizeSocketCallbackStrings);
registerWindowSocketCallback('socketWalletAddBalance', sanitizeSocketCallbackObject);
registerWindowSocketCallback('socketCDNStorageMoved', sanitizeSocketCallbackText);
registerSocketEvent('BTCPayments', sanitizeSocketCallbackStrings);
registerWindowSocketCallback('socketUserNotificationCallback', sanitizeSocketUserNotification);
registerSocketCallback('socketLiveUsersBeat', function (details) {
    if (!details || typeof details.socket_id !== 'string' || !/^[a-f0-9]{64}$/.test(details.socket_id) ||
        !Number.isSafeInteger(details.live_servers_id) || details.live_servers_id < 0 ||
        !Number.isSafeInteger(details.total) || details.total < 0) {
        return;
    }
    $('[data-live-views="' + details.socket_id + '_' + details.live_servers_id + '"]').text(details.total);
}, sanitizeSocketCallbackObject);
registerWindowSocketCallback('socketLiveONCallback', sanitizeSocketLiveCallback);
registerWindowSocketCallback('socketLiveOFFCallback', sanitizeSocketLiveCallback);
registerSocketCallback('redirectLive', safeSocketRedirect, sanitizeSocketRedirect);
registerSocketEvent('socketRemoveLiveLinks', sanitizeSocketCallbackObject);
registerSocketEvent('loadCallerPanel', sanitizeSocketCallbackObject);

function processSocketJson(json, isRelayedClientMessage) {
    if (json && typeof json.autoUpdateOnHTML !== 'undefined') {
        socketAutoUpdateOnHTML(json.autoUpdateOnHTML);
    }
    if (json.type == webSocketTypes.UNDEFINED) {
        socketLog('UNDEFINED message received', json);
        if (typeof json.msg === 'object' && typeof json.msg.callback === 'string') {
            socketLog('Processing subobject from UNDEFINED message', json.msg);
            return processSocketJson(json.msg, true)
        }
    }
    // Only the socket server builds presence and viewer-count messages, and it never adds a webSocketToken.
    // A message relayed from another client keeps that client's type and webSocketToken, and no server ever puts a
    // presence or count message inside an UNDEFINED wrapper, so neither can trigger the presence hooks (e.g.
    // LoginControl's single-device logoff) or the counters; they go through the callback allowlist like any client message.
    // Same rule as the Socket.IO MSG_BATCH check in socketConnectIO() (GHSA-79j5-8373-p8pp).
    const isServerMessage = !isRelayedClientMessage && !json.webSocketToken;
    if (isServerMessage && json.type == webSocketTypes.ON_VIDEO_MSG) {
        socketLog('ON_VIDEO_MSG', json.videos_id, 'total:', json.total);
        $('.videoUsersOnline, .videoUsersOnline_' + json.videos_id).text(json.total);
    }
    if (isServerMessage && json.type == webSocketTypes.ON_LIVE_MSG && typeof json.is_live !== 'undefined') {
        socketLog('ON_LIVE_MSG', json.live_key ? json.live_key.key : 'unknown', 'is_live:', json.is_live);
        var selector = '#liveViewStatusID_' + json.live_key.key + '_' + json.live_key.live_servers_id;
        if (json.is_live) {
            onlineLabelOnline(selector);
        } else {
            onlineLabelOffline(selector);
        }
    }
    if (isServerMessage && json.type == webSocketTypes.NEW_CONNECTION) {
        //console.log("processSocketJson NEW_CONNECTION", json);
        if (typeof onUserSocketConnect === 'function') {
            onUserSocketConnect(json);
        }
    } else if (isServerMessage && json.type == webSocketTypes.NEW_DISCONNECTION) {
        //console.log("processSocketJson NEW_DISCONNECTION", json);
        if (typeof onUserSocketDisconnect === 'function') {
            onUserSocketDisconnect(json);
        }
    } else {
        var myfunc;
        var _details = json;
        if (typeof json.msg != 'undefined') {
            _details = json.msg;
        }
        if (typeof _details === 'string') {
            try {
                const parsed = JSON.parse(_details);
                _details = parsed;
                socketLog('Parsed JSON details');
            } catch (e) {
                // If parsing fails, keep the original string
            }
        }

        if (json.callback && Object.prototype.hasOwnProperty.call(socketCallbackAllowlist, json.callback)) {
            // Allowlist-only dispatch: a peer can only trigger a handler a plugin explicitly
            // registered via registerSocketCallback(), never an arbitrary window function.
            socketLog('Executing callback:', json.callback);
            var callbackRegistration = socketCallbackAllowlist[json.callback];
            if (callbackRegistration.sanitizeDetails) {
                _details = callbackRegistration.sanitizeDetails(_details);
            }
            myfunc = callbackRegistration.callback;

            // Trigger the event with the same name as json.callback and pass the JSON object
            const event = new CustomEvent(json.callback, { detail: _details });
            document.dispatchEvent(event);
        } else {
            socketLog('No valid callback defined, using default');
            myfunc = defaultCallback;
        }

        // Call the function and pass the JSON object
        myfunc(_details);

    }
}

function socketConnect() {
    if (useSocketIO) {
        return socketConnectIO();
    } else {
        return socketConnectOld();
    }
}

function socketDisposeTransport() {
    clearTimeout(socketReadyTimeout);
    socketReady = false;
    const previousSocket = typeof socket !== 'undefined' ? socket : null;
    const previousWS = connWS;
    socket = null;
    connWS = null;
    if (previousSocket) previousSocket.disconnect();
    if (previousWS && previousWS.readyState < 2) previousWS.close();
}

function socketScheduleReconnect() {
    clearTimeout(socketConnectTimeout);
    socketConnectRequested = false;
    socketDisposeTransport();
    onSocketClose();
    const delay = socketConnectRetryTimeout;
    socketConnectRetryTimeout = Math.min(delay * 2, 60000);
    socketConnectTimeout = setTimeout(function () {
        socketConnectTimeout = null;
        startSocket();
    }, delay);
}

function socketConnectOld() {
    if (socketConnectRequested || isSocketActive()) return false;
    clearTimeout(socketConnectTimeout);
    if (!isOnline()) {
        socketScheduleReconnect();
        return false;
    }
    socketConnectRequested = true;
    setSocketIconStatus('loading');
    const url = addGetParam(webSocketURL, 'page_title', document.title);
    let connection;
    try {
        if (!isValidURL(url)) throw new Error('Invalid WebSocket URL');
        connection = new WebSocket(url);
        connWS = connection;
    } catch (error) {
        socketError('WebSocket creation failed:', error.message);
        socketScheduleReconnect();
        return false;
    }
    socketReadyTimeout = setTimeout(function () {
        if (connWS === connection && !socketReady) socketScheduleReconnect();
    }, 35000);
    connection.onopen = function () {
        // Wait for the authenticated PHP server's first message before enabling sends.
        if (connWS !== connection) return;
        setSocketIconStatus('loading');
        // Request an existing, non-mutating echo even when presence broadcasts are disabled.
        try {
            connection.send(JSON.stringify({ type: webSocketTypes.TESTING, msg: webSocketTypes.TESTING, webSocketToken: webSocketToken }));
        } catch (error) {
            socketScheduleReconnect();
        }
    };
    connection.onmessage = function (event) {
        if (connWS !== connection) return;
        let json;
        try {
            json = JSON.parse(event.data);
        } catch (error) {
            socketError('Invalid WebSocket response');
            return;
        }
        if (!json || typeof json !== 'object') return;
        if (json.resourceId) socketResourceId = json.resourceId;
        yptSocketResponse = json;
        parseSocketResponse();
        onSocketOpen();
        const messages = json.type === webSocketTypes.MSG_TO_ALL && Array.isArray(json.msg) ? json.msg : [json];
        messages.forEach(socketProcessMessage);
    };
    connection.onclose = function () {
        if (connWS === connection) socketScheduleReconnect();
    };
    connection.onerror = function () {
        if (connWS === connection) socketScheduleReconnect();
    };
}

function socketProcessMessage(message) {
    if (!message || typeof message !== 'object') return;
    try {
        processSocketJson(message);
        if (message.users_id) setUserOnlineStatus(message.users_id);
    } catch (error) {
        // One plugin callback must not prevent delivery of the rest of a batch.
        socketError('Socket message callback failed:', error.message);
    }
}

function socketConnectIO() {
    if (socketConnectRequested || isSocketActive()) return false;
    clearTimeout(socketConnectTimeout);
    if (!isOnline()) {
        socketScheduleReconnect();
        return false;
    }
    socketConnectRequested = true;
    setSocketIconStatus('loading');
    const url = addGetParam(webSocketURL, 'page_title', encodeURIComponent(document.title));
    let connection;
    try {
        if (!isValidURL(url)) throw new Error('Invalid Socket.IO URL');
        connection = io(url, { transports: ['websocket'], timeout: 10000, reconnection: false });
        socket = connection;
    } catch (error) {
        socketError('Socket.IO initialization failed:', error.message);
        socketScheduleReconnect();
        return false;
    }
    socketReadyTimeout = setTimeout(function () {
        if (socket === connection && !socketReady) socketScheduleReconnect();
    }, 35000);
    connection.on('connect', function () {
        if (socket !== connection) return;
        socketResourceId = connection.id;
        // Socket.IO transport connected; PHP authentication is still pending.
        setSocketIconStatus('loading');
    });
    connection.on('yptReady', function () {
        if (socket === connection) onSocketOpen();
    });
    connection.on('message', function (data) {
        if (socket !== connection || !data || typeof data !== 'object') return;
        // Older Node servers confirm authentication by their first delivered message.
        onSocketOpen();
        // Only the server builds a batch, and it never adds a webSocketToken. A message relayed from
        // another client keeps that client's webSocketToken, so setting type MSG_BATCH must not make it
        // the server's batch (users_uri cards). The Node server does not filter autoEvalCodeOnHTML and its
        // batches never carry it, so it is not evaluated on this path.
        if (data.type === webSocketTypes.MSG_BATCH && !data.webSocketToken) {
            yptSocketResponse = data;
            parseSocketResponse(false);
            if (Array.isArray(data.messages)) data.messages.forEach(socketProcessMessage);
        } else {
            if (data.users_id_online !== undefined) socketApplyOnlineUsers(data.users_id_online);
            socketProcessMessage(data);
        }
    });
    connection.on('broadcast', function (data) {
        if (socket !== connection) return;
        onSocketOpen();
        socketProcessMessage(data);
    });
    connection.on('disconnect', function (reason) {
        if (socket !== connection) return;
        socketError('Disconnected:', reason);
        if (reason === 'io client disconnect') {
            socketConnectRequested = false;
            onSocketClose();
        } else {
            socketScheduleReconnect();
        }
    });
    connection.on('connect_error', function (error) {
        if (socket !== connection) return;
        socketError('Connection error:', error.message);
        socketScheduleReconnect();
    });
    connection.on('error', function () {
        if (socket === connection) socketError('Socket server reported a message or validation error');
    });
}

/** Share one bounded token request between reconnect and proactive refresh. */
function fetchWebSocketToken(onSuccess, onFail) {
    socketTokenCallbacks.push({ onSuccess: onSuccess, onFail: onFail });
    if (socketTokenFetching) return;
    socketTokenFetching = true;
    let url = webSiteRootURL + 'plugin/YPTSocket/getWebSocket.json.php';
    url = addGetParam(url, 'webSocketSelfURI', webSocketSelfURI);
    url = addGetParam(url, 'webSocketVideos_id', webSocketVideos_id);
    url = addGetParam(url, 'webSocketLiveKey', webSocketLiveKey);
    function finish(response, error) {
        socketTokenFetching = false;
        const callbacks = socketTokenCallbacks.splice(0);
        callbacks.forEach(function (pending) {
            const callback = error ? pending.onFail : pending.onSuccess;
            if (typeof callback === 'function') callback(error || response);
        });
    }
    $.ajax({
        url: url,
        dataType: 'json',
        timeout: 10000,
        success: function (response) {
            if (!response || response.error || typeof response.webSocketToken !== 'string' || !response.webSocketToken || typeof response.webSocketURL !== 'string' || !response.webSocketURL) {
                finish(null, 'Socket configuration unavailable');
                return;
            }
            webSocketToken = response.webSocketToken;
            webSocketURL = response.webSocketURL;
            finish(response);
        },
        error: function () { finish(null, 'Socket configuration request failed'); }
    });
}

function attemptTokenRefresh() {
    fetchWebSocketToken(
        function () {
            // Renew the server-side deadline using the existing non-mutating echo message.
            if (socketReady) {
                sendSocketMessage({ type: webSocketTypes.TESTING, msg: webSocketTypes.TESTING });
                scheduleTokenRefresh();
            }
        },
        function () {
            if (socketReady) tokenRefreshTimeout = setTimeout(attemptTokenRefresh, 30 * 60 * 1000);
        }
    );
}

function scheduleTokenRefresh() {
    clearTimeout(tokenRefreshTimeout);
    tokenRefreshTimeout = setTimeout(attemptTokenRefresh, 11 * 60 * 60 * 1000);
}

function onSocketOpen() {
    if (socketReady) return;
    socketReady = true;
    socketConnectRequested = false;
    socketConnectRetryTimeout = 2000;
    clearTimeout(socketConnectTimeout);
    clearTimeout(socketReadyTimeout);
    setSocketIconStatus('connected');
    scheduleTokenRefresh();
    socketFlushSendQueue();
    document.dispatchEvent(new CustomEvent('YPTSocketReady'));
}

function onSocketClose() {
    socketReady = false;
    socketResourceId = undefined;
    clearTimeout(socketReadyTimeout);
    clearTimeout(tokenRefreshTimeout);
    setSocketIconStatus('disconnected');
    socketApplyOnlineUsers([]);
}


function setSocketIconStatus(status) {
    if (typeof socketInfoSetStatus === 'function') socketInfoSetStatus(status);
    var selector = '.socket_info';
    if (status == 'connected') {
        $(selector).removeClass('socket_loading');
        $(selector).removeClass('socket_disconnected');
        $(selector).addClass('socket_connected');
    } else if (status == 'disconnected') {
        $(selector).removeClass('socket_loading');
        $(selector).addClass('socket_disconnected');
        $(selector).removeClass('socket_connected');
    } else {
        $(selector).addClass('socket_loading');
        $(selector).removeClass('socket_disconnected');
        $(selector).removeClass('socket_connected');
    }
}

function sendSocketMessageToAll(msg, callback) {
    return sendSocketMessageToUser(msg, callback, "");
}

function sendSocketMessageToNone(msg, callback) {
    return sendSocketMessageToUser(msg, callback, -1);
}

function sendSocketMessage(payload) {
    if (!payload || typeof payload !== 'object') return false;
    socketPruneSendQueue();
    if (socketSendQueue.length >= socketSendQueueLimit) {
        socketReportSendFailure('queue_full', 1);
        return false;
    }
    let snapshot;
    try {
        // Snapshot now, as the old immediate send did. Callers may reuse/mutate msg.
        snapshot = JSON.parse(JSON.stringify({ ...payload, webSocketToken: undefined }));
    } catch (error) {
        socketReportSendFailure('invalid_payload', 1);
        return false;
    }
    // The token is filled when sending, after any refresh/reconnection.
    socketSendQueue.push({ payload: snapshot, expires: Date.now() + socketSendLifetime });
    if (!socketSendTimer) socketSendTimer = setTimeout(socketFlushSendQueue, 0);
    return true;
}

function socketReportSendFailure(reason, count) {
    socketError('Outgoing socket messages not sent:', reason, count);
    document.dispatchEvent(new CustomEvent('YPTSocketSendError', { detail: { reason: reason, count: count } }));
}

function socketPruneSendQueue() {
    let expired = 0;
    while (socketSendQueue.length && socketSendQueue[0].expires <= Date.now()) {
        socketSendQueue.shift();
        expired++;
    }
    if (expired) socketReportSendFailure('expired', expired);
}

function socketFlushSendQueue() {
    clearTimeout(socketSendTimer);
    socketSendTimer = null;
    socketPruneSendQueue();
    let sent = 0;
    while (socketSendQueue.length && isSocketActive() && sent < 32) {
        const item = socketSendQueue.shift();
        const payload = { ...item.payload, webSocketToken: webSocketToken };
        try {
            if (useSocketIO) socket.emit('message', payload);
            else connWS.send(JSON.stringify(payload));
        } catch (error) {
            // A send may already have reached the peer: never replay it automatically.
            socketReportSendFailure('send_failed', 1);
            socketScheduleReconnect();
            break;
        }
        sent++;
    }
    if (socketSendQueue.length) {
        const delay = isSocketActive() ? 25 : Math.max(1, socketSendQueue[0].expires - Date.now());
        socketSendTimer = setTimeout(socketFlushSendQueue, delay);
    }
}

function sendSocketMessageToUser(msg, callback, to_users_id) {
    return sendSocketMessage({ msg, webSocketToken, callback, to_users_id });
}

function sendSocketMessageToResourceId(msg, callback, resourceId) {
    return sendSocketMessage({ msg, webSocketToken, callback, resourceId });
}

function isSocketActive() {
    return isOnline() && socketReady && (useSocketIO ? !!(socket && socket.connected) : !!(connWS && connWS.readyState === 1));
}

function defaultCallback(json) {
    ////console.log('defaultCallback', json);
}

var socketAutoUpdateOnHTMLTimout;
var globalAutoUpdateOnHTML = [];
function socketSetTextIfChanged(elements, value) {
    const text = String(value);
    elements.each(function () {
        if (this.textContent !== text) $(this).text(text);
    });
}

function socketAutoUpdateOnHTML(autoUpdateOnHTML) {
    if (typeof socketInfoRecordUpdate === 'function') socketInfoRecordUpdate(autoUpdateOnHTML);
    for (var prop in autoUpdateOnHTML) {
        if (autoUpdateOnHTML[prop] === false) {
            continue;
        }
        if (typeof autoUpdateOnHTML[prop] !== 'string' && typeof autoUpdateOnHTML[prop] !== 'number') {
            continue;
        }
        //console.log('socketAutoUpdateOnHTML 1', prop, globalAutoUpdateOnHTML[prop], autoUpdateOnHTML[prop]);
        globalAutoUpdateOnHTML[prop] = autoUpdateOnHTML[prop];
    }

    //console.log('socketAutoUpdateOnHTML 2', autoUpdateOnHTML);
    //console.log('socketAutoUpdateOnHTML 3', globalAutoUpdateOnHTML);
}


async function AutoUpdateOnHTMLTimer() {
    var localAutoUpdateOnHTML = [];
    clearTimeout(socketAutoUpdateOnHTMLTimout);
    //console.log('socket AutoUpdateOnHTMLTimer 1', empty(globalAutoUpdateOnHTML), globalAutoUpdateOnHTML);
    if (!empty(globalAutoUpdateOnHTML)) {
        const totalElements = $('.total_on');
        totalElements.parent('.text-success').removeClass('text-success');
        //console.log("socket AutoUpdateOnHTMLTimer 2", $('.total_on'), globalAutoUpdateOnHTML);

        localAutoUpdateOnHTML = globalAutoUpdateOnHTML;
        globalAutoUpdateOnHTML = [];
        // Reset only counters absent from this snapshot. Present counters go
        // directly to their final value, avoiding a write to zero and back.
        totalElements.each(function () {
            const present = Array.from(this.classList).some(name =>
                Object.prototype.hasOwnProperty.call(localAutoUpdateOnHTML, name));
            if (!present && this.textContent !== '0') $(this).text('0');
        });
        //console.log('socket AutoUpdateOnHTMLTimer localAutoUpdateOnHTML 1', globalAutoUpdateOnHTML, localAutoUpdateOnHTML);
        for (var prop in localAutoUpdateOnHTML) {
            if (localAutoUpdateOnHTML[prop] === false) {
                continue;
            }
            var val = localAutoUpdateOnHTML[prop];
            if (typeof val == 'string' || typeof val == 'number') {
                //console.log('socket AutoUpdateOnHTMLTimer 3', prop, val, $('.' + prop).text());
                socketSetTextIfChanged($('.' + prop), val);
                //console.log('socket AutoUpdateOnHTMLTimer 4', prop, val, $('.' + prop).text());
                if (parseInt(val) > 0) {
                    //$('.' + prop).parent().addClass('text-success');
                }
            }
        }
    } else {
        globalAutoUpdateOnHTML = [];
    }
    localAutoUpdateOnHTML = [];

    socketAutoUpdateOnHTMLTimout = setTimeout(function () {
        AutoUpdateOnHTMLTimer();
    }, 2000);
}

var canShowSocketToast = true;
var socketUserCardsSnapshot = null;
var socketUserCardsDirty = false;
async function parseSocketResponse(allowAutoEvalCode = true) {
    const json = yptSocketResponse;
    yptSocketResponse = false;

    if (!json) return false;

    if (json.isAdmin && webSocketServerVersion > json.webSocketServerVersion) {
        if (canShowSocketToast && typeof avideoToastWarning === 'function') {
            avideoToastWarning(`Please restart your socket server. You are running (v${json.webSocketServerVersion}) and your client is expecting (v${webSocketServerVersion})`);
            canShowSocketToast = false;
            setTimeout(() => { canShowSocketToast = true; }, 300000);
        }
    }

    if (typeof json.users_id_online !== 'undefined') {
        socketApplyOnlineUsers(json.users_id_online);
    }

    if (typeof json.autoUpdateOnHTML !== 'undefined') {
        socketAutoUpdateOnHTML(json.autoUpdateOnHTML);
    }

    // Only for the PHP WebSocket servers (Message.php/MessageSQLite*.php), which remove
    // autoEvalCodeOnHTML from every browser/guest message before relaying it (LiveLinks, Live/getImage.php).
    // The Node (Socket.IO) server relays client messages unfiltered, so its path passes false
    // (GHSA-vw5g-hfpm-2m4g).
    if (allowAutoEvalCode && json.msg?.autoEvalCodeOnHTML !== undefined) {
        eval(json.msg.autoEvalCodeOnHTML);
    }

    if (json && (json.users_uri || json.users_id_online)) {
        socketUserCardsSnapshot = { users_uri: json.users_uri, users_id_online: json.users_id_online };
        socketUserCardsDirty = true;
        socketRenderUserCards();
    }
}

function socketRenderUserCards() {
    const panel = document.getElementById('socketInfoPanel');
    // Older layouts do not have socketInfoPanel; keep their eager rendering.
    if (!socketUserCardsDirty || (panel && (document.hidden || panel.hidden))) return;
    const json = socketUserCardsSnapshot;
    const ignoreURI = ['latestOrLive.php', 'plugin/Chat2'];
    const validAnchorHrefs = new Set();

    if (json && (json.users_uri || json.users_id_online) && $('#socket_info_container').length) {
        if (typeof json.users_uri !== 'undefined') {
            for (const group in json.users_uri) {
                const groupData = json.users_uri[group];
                if (!groupData) continue;

                for (const subGroup in groupData) {
                    const subGroupData = groupData[subGroup];
                    if (!subGroupData || typeof subGroupData !== 'object') continue;

                    for (const index in subGroupData) {
                        const userData = subGroupData[index];
                        if (!userData || typeof userData !== 'object') continue;

                        const selfURI = userData.selfURI;
                        const resourceId = userData.resourceId;
                        if (!selfURI || !resourceId || ignoreURI.some(uri => selfURI.includes(uri))) continue;
                        //console.log('updateSocketUserCard', userData, json);
                        updateSocketUserCard(userData, socketResourceId, validAnchorHrefs, 'a1');
                    }
                }
            }
        }

        if (typeof json.users_id_online !== 'undefined') {
            for (const key in json.users_id_online) {
                if (!Object.hasOwnProperty.call(json.users_id_online, key)) continue;

                const element = json.users_id_online[key];
                const selfURI = element.selfURI;
                const resourceId = element.resourceId;
                if (!selfURI || !resourceId || ignoreURI.some(uri => selfURI.includes(uri))) continue;

                updateSocketUserCard(element, socketResourceId, validAnchorHrefs, 'a2');
            }
        }

        // 🔴 Remover <a> que não estão mais na resposta do socket
        $('.socketUserPages a').each(function () {
            const resourceId = $(this).data('resource-id');
            const selfURI = $(this).attr('href');
            if (!validAnchorHrefs.has(`${resourceId}-${selfURI}`)) {
                $(this).remove();
            }
        });

        $('#socketUsersURI .socketUserDiv').each(function () {
            // Check if .socketUserPages is empty, remove if true
            if ($(this).find(`.socketUserPages`).text().trim() === '') {
                $(this).remove();
            }
        });


        $('#socketUsersURI').tooltip({ html: true });
        socketUserCardsDirty = false;
    }
}

// selfURI comes from the socket token, which getWebSocket.json.php builds from the unauthenticated webSocketSelfURI
// request value, and the Node server relays selfURI/page_title unfiltered: only http(s) or site-relative links are kept
// (GHSA-87w3-h5xx-x49x).
function socketSafeHref(selfURI) {
    const value = String(selfURI == null ? '' : selfURI).trim();
    if (/[\u0000-\u001f\u007f]/.test(value)) return '#';
    return /^(https?:\/\/|\/(?![\/\\]))/i.test(value) ? value : '#';
}

async function updateSocketUserCard(userData, currentResourceID, validAnchorHrefs, className) {
    const selfURI = socketSafeHref(userData.selfURI);
    const resourceId = userData.resourceId;
    const socketUserDivID = 'socketUser' + parseInt(userData.users_id);

    if (!$(`#${socketUserDivID}`).length) {
        const userName = socketEscapeHtml(userData.user_name || userData.identification || 'Unknown');
        const html = `
            <div class="socketUserDiv" id="${socketUserDivID}">
                <div class="socketUserName" onclick="socketUserNameToggle('#${socketUserDivID}');">
                    <i class="fas fa-caret-down"></i><i class="fas fa-caret-up"></i>
                    ${userName}
                </div>
                <div class="socketUserPages"></div>
            </div>`;
        $('#socketUsersURI').append(html);
    }

    let textParts = [];

    if (currentResourceID == userData.resourceId) {
        textParts.push('<strong>(YOU)</strong>');
    }

    if (userData.page_title) {
        let pageTitle = socketEscapeHtml(userData.page_title);
        // PHP/SQLite already encodes titles. Remove that extra layer while keeping HTML escaped.
        if (!useSocketIO) {
            pageTitle = pageTitle.replace(/&amp;(amp|lt|gt|quot|apos|#0*39);/g, '&$1;');
        }
        textParts.push(pageTitle);
    }

    const client = userData.client;
    var tooltip = '';
    if (client?.browser && client?.os && userData.ip) {
        tooltip = `(${socketEscapeHtml(client.browser)} - ${socketEscapeHtml(client.os)}) ${socketEscapeHtml(userData.ip)}`;
    }

    const location = userData.location;
    if (location?.country_code && location.country_code !== '-' && location.country_name) {
        textParts.push(`<br><i class="flagstrap-icon flagstrap-${socketEscapeHtml(location.country_code)}" style="margin-right: 10px;"></i> ${socketEscapeHtml(location.country_name)}`);
    }

    const finalText = textParts.join(' ');
    // Compared as values, not inside a selector string, so a quote in selfURI cannot break the lookup.
    const existingLink = $(`#${socketUserDivID} .socketUserPages a`).filter(function () {
        return $(this).attr('data-resource-id') === String(resourceId) && $(this).attr('href') === selfURI;
    });

    // Atualiza ou adiciona o botão
    if (!existingLink.length) {
        const html = `
            <a href="${socketEscapeHtml(selfURI)}" target="_blank"
            class="${className} btn btn-primary btn-sm btn-block mb-1"
            data-resource-id="${socketEscapeHtml(resourceId)}"
            data-toggle="tooltip"
            title="${tooltip}"
            >
                <i class="far fa-compass"></i> ${finalText}
            </a>`;
        $(`#${socketUserDivID} .socketUserPages`).append(html);
    }

    validAnchorHrefs.add(`${resourceId}-${selfURI}`);

    // Gerencia visibilidade
    const isVisible = Cookies.get(`#${socketUserDivID}`);
    if (isVisible && isVisible !== 'false') {
        $(`#${socketUserDivID}`).addClass('visible');
    }

}

function socketNewConnection(json) {
    if (json?.msg?.users_id) {
        setUserOnlineStatus(json.msg.users_id);
    }
}

function socketDisconnection(json) {
    if (json?.msg?.users_id) {
        setUserOnlineStatus(json.msg.users_id);
    }
}

function setInitialOnlineStatus() {
    if (typeof users_id_online === 'undefined') return false;
    const online = socketOnlineUsersSet(users_id_online);
    socketOnlineUserIds(users_id_online).forEach(id => setUserOnlineStatus(id, online.has(id)));
    return true;
}

function socketOnlineUserIds(users) {
    if (!users || typeof users !== 'object') return [];
    const ids = Array.isArray(users) ? users.map(user => user && typeof user === 'object' ? user.users_id : user) : Object.keys(users);
    return [...new Set(ids.map(Number).filter(id => Number.isSafeInteger(id) && id >= 0))];
}

function socketApplyOnlineUsers(users) {
    if (!users || typeof users !== 'object') return;
    const previous = socketOnlineUserIds(users_id_online);
    users_id_online = users;
    const online = socketOnlineUsersSet(users);
    new Set([...previous, ...socketOnlineUserIds(users)]).forEach(id => setUserOnlineStatus(id, online.has(id)));
}

function socketOnlineUsersSet(users) {
    const ids = socketOnlineUserIds(users);
    return new Set(Array.isArray(users) ? ids : ids.filter(id => !!users[id]));
}

function setUserOnlineStatus(users_id, online) {
    if (typeof online !== 'boolean') online = !!isUserOnline(users_id);
    $('.users_id_' + users_id).toggleClass('offline', !online).toggleClass('online', online);
}
var getWebSocket;
$(async function () {
    await startSocket();
    AutoUpdateOnHTMLTimer();
});
async function startSocket() {
    if(typeof webSocketURL === 'undefined') {
        console.debug('startSocket: webSocketURL is empty or undefined');
        return false;
    }
    if (socketConnectRequested || isSocketActive()) return false;
    clearTimeout(socketConnectTimeout);
    if (!isOnline() || typeof webSiteRootURL == 'undefined') {
        //console.log('startSocket: Not Online');
        socketScheduleReconnect();
        return false;
    }
    socketConnectRequested = true;
    setSocketIconStatus('loading');
    ////console.log('Getting webSocketToken ...');
    fetchWebSocketToken(
        function () {
            socketConnectRequested = false;
            socketConnect();
        },
        function (reason) {
            socketError(reason);
            socketScheduleReconnect();
        }
    );
    if (inIframe()) {
        $('#socket_info_container').hide();
    }
    setInitialOnlineStatus();
}
