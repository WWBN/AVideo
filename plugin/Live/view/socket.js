// A user-group restricted live is broadcast without the key, with getSocketLivePublicId() of key/cleanKey instead
// (Live::notifySocketStats()). A page that shows that live registered its own key under that id (onlineLabel.php), so
// the selectors below are the same as for a public live; other pages only match elements carrying the public id.
function getSocketLiveKeyFreeMessage(json) {
    var isPublicId = function (id) {
        return typeof id === 'string' && /^[a-f0-9]{64}$/.test(id);
    };
    if (!json || !isPublicId(json.socket_id)) {
        return null;
    }
    var keys = window.socketLivePublicKeys || {};
    var resolve = function (id) {
        return Object.prototype.hasOwnProperty.call(keys, id) ? keys[id] : id;
    };
    const key = resolve(json.socket_id);
    const cleanKey = isPublicId(json.clean_socket_id) ? resolve(json.clean_socket_id) : undefined;
    // A copy: other listeners (MobileYPT, MobileManager) read the same event detail.
    return Object.assign({}, json, {
        key: key,
        cleanKey: cleanKey
    });
}

// The streamer chooses part of the stream name: its punctuation must stay literal in a selector. In a class attribute a
// name with spaces is several classes. Only ASCII spaces separate classes: \s and trim() would also split a name at others.
function getLiveClassSelector(className) {
    return '.' + String(className).split(/[ \t\n\f\r]+/).filter(Boolean).map(name => $.escapeSelector(name)).join('.');
}

// The shared snapshot omits user-group restricted lives. For the right menu, add back the restricted rows this viewer
// got at page load (socketLiveMenuRows, menuRight.php) whose card is still on the page, so those cards are neither
// removed nor changed: restricted lives are updated in the menu only on page reload. A card removed by the OFF of the
// live this page shows is not added back. A copy: never add local keys to the shared event detail.
function getSocketLiveStats(stats) {
    if (typeof socketLiveMenuRows === 'undefined' || !socketLiveMenuRows.length || !stats || typeof stats !== 'object') {
        return stats;
    }
    const applications = Object.values(stats.applications || {});
    const missing = socketLiveMenuRows.filter(row => document.getElementsByClassName(row.className).length
        && !applications.some(app => app && app.className === row.className));
    if (!missing.length) {
        return stats;
    }
    const merged = applications.concat(missing);
    return Object.assign({}, stats, {applications: merged, countLiveStream: merged.length});
}

document.addEventListener('socketLiveONCallback', function(event) {
    let json = event.detail;
    if(json === null){
        console.error('[Live] socketLiveONCallback: null event detail');
        return false;
    }
    // Debug only when needed
    // console.log('[Live] ON callback:', json.key);
    if (typeof json === 'string') {
        try {
            json = JSON.parse(json);
        } catch (error) {
            console.error("Invalid JSON string:", error);
            return; // Exit the listener if JSON parsing fails
        }
    }

    if(typeof json.key == 'undefined'){
        if(typeof json.json !== 'undefined' && typeof json.json.key !== 'undefined' ){
            json = json.json;
        }else if(!(json = getSocketLiveKeyFreeMessage(json))){
            console.error('[Live] socketLiveONCallback: missing key in JSON');
            return;
        }
    }

    // console.log('[Live] Processing ON event for:', json.key);

    if (typeof processLiveStats == 'function') {
        processLiveStats(getSocketLiveStats(json.stats));
    }

    let selector = getLiveClassSelector('live_' + json.live_servers_id + "_" + json.key);
    // A reconnect can send ON again while the notification filter is still off.
    $(selector).not('.userNotificationsFilteredOut').slideDown();

    if (typeof onlineLabelOnline == 'function') {
        selector = '#' + $.escapeSelector('liveViewStatusID_' + json.key + '_' + json.live_servers_id);
        selector += ', ' + getLiveClassSelector('liveViewStatusClass_' + json.key + '_' + json.live_servers_id);
        selector += ', ' + getLiveClassSelector('liveViewStatusClass_' + json.key);
        selector += ', ' + getLiveClassSelector('liveViewStatusClass_' + json.cleanKey);
        // console.log('[Live] Updating online status for:', json.key);
        onlineLabelOnline(selector);
    }

    let IframeClass = getLiveClassSelector("yptchat2IframeClass_" + json.key + "_" + json.live_servers_id);
    if ($(IframeClass).length) {
        let src = $(IframeClass).attr('src');
        if (src) {
            avideoToast('Loading new chat');
            let newSRC = addGetParam(src, 'live_transmitions_history_id', json.live_transmitions_history_id);
            $(IframeClass).attr('src', newSRC);
        }
    }

    if (isInLive(json)) {
        playerPlay();
        showImage('prerollPoster', json.cleanKey);
    }
});

// A removal can overtake an OFF animation or an AJAX poll started before the socket connected.
// Remember it only for snapshots already in flight, so a later reactivation still works.
var pendingLiveStats = new Set();

function filterPendingLiveStats(stats, removedLinks) {
    if (!removedLinks.size || !stats || !stats.applications) {
        return stats;
    }
    // Removal is synchronous. If the card is back, a newer snapshot has already
    // rendered it. Applying this older list without the link would clear it again.
    for (const className of removedLinks) {
        if (document.getElementsByClassName(className).length) {
            return null;
        }
    }
    const rows = Object.values(stats.applications);
    const applications = rows.filter(row => !row || !removedLinks.has(row.className));
    return applications.length === rows.length ? stats :
        Object.assign({}, stats, {applications, countLiveStream: applications.length});
}

document.addEventListener('socketLiveOFFCallback', function(event) {
    let json = event.detail;
    if(json === null){
        console.error('[Live] socketLiveOFFCallback: null event detail');
        return false;
    }
    // Debug only when needed
    // console.log('[Live] OFF callback:', json.key);

    if (typeof json === 'string') {
        try {
            json = JSON.parse(json);
        } catch (error) {
            console.error("Invalid JSON string:", error);
            return; // Exit the listener if JSON parsing fails
        }
    }

    if(typeof json.key == 'undefined'){
        if(typeof json.json !== 'undefined' && typeof json.json.key !== 'undefined' ){
            json = json.json;
        }else if(!(json = getSocketLiveKeyFreeMessage(json))){
            console.error('[Live] socketLiveOFFCallback: missing key in JSON');
            return;
        }
    }

    // console.log('[Live] Processing OFF event for:', json.key);

    // the end of stream 2 must not turn a channel page (labelled with the key without index) offline while
    // another stream of the same channel is still live: then only the selectors of this stream are used
    const posterKey = json.cleanKey;
    const applications = json.stats && json.stats.applications;
    // Restricted rows are absent from the shared snapshot. The server sends only the two status flags.
    const sameKeyElsewhere = json.sameKeyElsewhere === true || (applications && typeof applications === 'object' && Object.values(applications).some(function (app) {
        return app && app.key === json.key && app.live_servers_id != null && json.live_servers_id != null
            && String(app.live_servers_id) !== String(json.live_servers_id);
    }));
    if (json.hasOtherStream === true || liveCleanKeyHasOtherStream(json) || sameKeyElsewhere) {
        json = Object.assign({}, json, { cleanKey: json.key });
    }

    let selector = getLiveClassSelector('live_' + json.live_servers_id + "_" + json.key);
    selector += ', ' + getLiveClassSelector('liveVideo_live_' + json.live_servers_id + "_" + json.key);
    if (!sameKeyElsewhere) {
        selector += ', ' + getLiveClassSelector('live_' + json.key);
    }
    $(selector).slideUp("fast", function () {
        $(this).remove();
    });

    if (typeof onlineLabelOffline == 'function') {
        selector = '#' + $.escapeSelector('liveViewStatusID_' + json.key + '_' + json.live_servers_id);
        selector += ', ' + getLiveClassSelector('liveViewStatusClass_' + json.key + '_' + json.live_servers_id);
        if (!sameKeyElsewhere) {
            selector += ', ' + getLiveClassSelector('liveViewStatusClass_' + json.key);
            selector += ', ' + getLiveClassSelector('liveViewStatusClass_' + json.cleanKey);
        }
        onlineLabelOffline(selector);
    }

    const removedLinks = new Set();
    pendingLiveStats.add(removedLinks);
    setTimeout(function () {
        pendingLiveStats.delete(removedLinks);
        if (typeof processLiveStats == 'function') {
            const stats = filterPendingLiveStats(json.stats, removedLinks);
            if (stats) {
                processLiveStats(getSocketLiveStats(stats));
            }
        }
    }, 500);


    if (typeof window.hideExtraVideosTimeout !== 'undefined') {
        clearTimeout(window.hideExtraVideosTimeout);
    }

    window.hideExtraVideosTimeout = setTimeout(function () {
        if (typeof hideExtraVideosIfEmpty == 'function') {
            hideExtraVideosIfEmpty();
        }
    }, 2000);

    if (isInLive(json)) {
        showImage('postrollPoster', posterKey);
    }

    if (typeof updateUserNotificationCount == 'function') {
        updateUserNotificationCount();
    }
});


/*
 * True when the stats sent with a live event still list another stream of the same key (<key>-1 when <key>-2 ended).
 * Only decides which status labels change, so a spoofed message can at most keep a label online.
 */
function liveCleanKeyHasOtherStream(json) {
    if (!json || typeof json.key !== 'string' || typeof json.cleanKey !== 'string' || !json.cleanKey || json.cleanKey === json.key) {
        return false;
    }
    var applications = json.stats && json.stats.applications;
    if (!applications || typeof applications !== 'object') {
        return false;
    }
    var list = Array.isArray(applications) ? applications : Object.keys(applications).map(function (index) {
        return applications[index];
    });
    return list.some(function (application) {
        return application && typeof application.key === 'string' && application.key !== json.key
            && application.key.indexOf(json.cleanKey + '-') === 0;
    });
}

function redirectLive(json, countdown = 15) {
    if (typeof json === 'string') {
        try {
            json = JSON.parse(json);
        } catch (error) {
            console.error("Invalid JSON string:", error);
            return null;
        }
    }

    var viewerUrl = json.redirectLive && json.redirectLive.viewerUrl;
    var customMessage = json.redirectLive && json.redirectLive.customMessage;
    if (!viewerUrl) {
        console.error("Viewer URL not found.");
        return;
    }

    var countdownInterval;
    var initialCountdown = countdown;

    // Function to handle the redirection
    function redirectToUrl(url) {
        window.location.href = url;
    }

    // Function to update the progress bar and auto-redirect
    function startCountdown() {
        countdownInterval = setInterval(function () {
            countdown--;

            // Calculate the progress percentage
            var progressPercent = ((initialCountdown - countdown) / initialCountdown) * 100;

            // Update the progress bar in the avideoConfirm modal with smooth transition
            $('#countdownProgressBar').css({
                'width': progressPercent + '%',
                'transition': 'width 1s linear'
            });

            if (countdown <= 0) {
                clearInterval(countdownInterval);
                redirectToUrl(viewerUrl);
            }
        }, 1000);
    }

    // customMessage is streamer-supplied text, not markup; escape it before it is rendered as HTML below
    var safeCustomMessage = $('<div>').text(customMessage).html();

    // Use avideoConfirm to ask for user confirmation and include a progress bar
    avideoConfirmHTML(safeCustomMessage + '<hr>' + __("You will be redirected to the following URL:") + "<br><strong>" + viewerUrl + "</strong><br><div class='progress' style='height: 10px;'><div id='countdownProgressBar' class='progress-bar progress-bar-striped progress-bar-animated' role='progressbar' style='width: 0%;' aria-valuenow='0' aria-valuemin='0' aria-valuemax='100'></div></div>").then(function (confirmed) {
        if (confirmed) {
            clearInterval(countdownInterval); // Stop countdown if user confirms
            redirectToUrl(viewerUrl);
        } else {
            clearInterval(countdownInterval); // Stop countdown if user cancels
        }
    });

    // Socket callbacks can be spoofed by another connected peer, so they require an explicit
    // confirmation. Locally trusted callers keep the existing automatic countdown behavior.
    if (!json.redirectLive.requireConfirmation) {
        startCountdown();
    }
}
