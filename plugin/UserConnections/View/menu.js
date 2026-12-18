var currentFontsize = 100;
var connectionMenuJustDrag = false;

$(function () {
    // Enable dragging of the toolbar toggle button
    $("#connectionMenu-toolbar-toggle").draggable({
        cancel: false, // jQuery UI excludes native buttons by default.
        axis: "y",
        containment: 'window',
        scroll: false,
        start: function () {
            connectionMenuJustDrag = true;
        },
        stop: function () {
            $("#connectionMenu-toolbar-toggle").css("left", "");
            setCookie('connectionMenu-toolbar-toggle-top', $("#connectionMenu-toolbar-toggle").position().top, 30);
            setTimeout(function () {
                connectionMenuJustDrag = false;
            }, 200);
        }
    });

    setConnectionMenuTop();

    $('.connectionMenu-search input').on('input', filterConnectionList);
    $('.connectionMenu-state button').on('click', loadConnectionsList);
    loadConnectionsList();

    adjustConnectionMenuPosition();
    setTimeout(function () {
        adjustConnectionMenuPosition();
    }, 1000);
    $(window).resize(function () {
        if (!connectionMenuJustDrag) {
            adjustConnectionMenuPosition();
        }
    });
    $(window).scroll(function () {
        if (!connectionMenuJustDrag) {
            adjustConnectionMenuPosition();
        }
    });

    var $toolbar = $('#connectionMenu-toolbar');
    $(document).on('click', function (event) {
        if ($toolbar.hasClass('active') && !$(event.target).closest($toolbar).length) {
            toggleConnectionMenu();
        }
    });
    $toolbar.on('keydown', function (event) {
        if (event.key === 'Escape' && $toolbar.hasClass('active')) {
            toggleConnectionMenu();
            $('#connectionMenu-toolbar-toggle').trigger('focus');
        }
    });
});

function toggleConnectionMenu() {
    if (connectionMenuJustDrag) {
        return false;
    }
    var expanded = $('#connectionMenu-toolbar').toggleClass('active').hasClass('active');
    $('#connectionMenu-toolbar-toggle').attr('aria-expanded', String(expanded));
}

function setConnectionMenuTop() {
    if (typeof getCookie !== 'function') {
        setTimeout(function () {
            setConnectionMenuTop();
        }, 500);
        return false;
    }

    var connectionMenuTop = getCookie('connectionMenu-toolbar-toggle-top');
    if (!empty(connectionMenuTop)) {
        $("#connectionMenu-toolbar-toggle").css("top", connectionMenuTop + 'px');
    }
    $("#connectionMenu-toolbar-toggle").show();

}

function adjustConnectionMenuPosition() {
    const divVideo = $('#mvideo');
    if (divVideo.length > 0) {
        const divConTop = $('#connectionMenu-toolbar-toggle').offset().top;
        const bottom = divVideo.offset().top + divVideo.outerHeight();

        if (divConTop < bottom && divConTop > bottom - 100) {
            $("#connectionMenu-toolbar-toggle").css("top", (bottom + 10) + 'px');
        }
    }
}

function showConnectionListState(state) {
    var $state = $('#connectionMenu-toolbar-overlay .connectionMenu-state');
    $state.toggleClass('hidden', !state);
    $state.children().addClass('hidden').filter('[data-state="' + state + '"]').removeClass('hidden');
}

function filterConnectionList() {
    var query = $('.connectionMenu-search input').val().trim().toLocaleLowerCase();
    var $rows = $('#connectionList > li');
    var matches = 0;
    $rows.each(function () {
        var match = !query || $(this).find('.connectionMenu-name').text().toLocaleLowerCase().includes(query);
        $(this).toggleClass('hidden', !match);
        if (match) {
            matches++;
        }
    });
    $('#connectionList').scrollTop(0);
    $('.connectionMenu-count').text(matches);
    showConnectionListState(!$rows.length ? 'empty' : (matches ? '' : 'no-match'));
}

function createConnectionListItem(connection, labels) {
    var name = String(connection.friend || '');
    var id = Number(connection.friend_users_id);
    var $row = $('<li class="connectionMenu-row">');
    var $profile = $(connection.channelLink ? '<a>' : '<span>').addClass('connectionMenu-profile')
        .attr('title', name).appendTo($row);
    if (connection.channelLink) {
        $profile.attr('href', connection.channelLink);
    }
    var $avatar = $('<span class="connectionMenu-avatar" aria-hidden="true">')
        .text(Array.from(name.trim())[0] || '').appendTo($profile);
    $('<img alt="" loading="lazy">').on('error', function () {
        $(this).remove();
    }).attr('src', webSiteRootURL + 'user/' + id + '/foto.png').appendTo($avatar);
    $('<span class="connectionMenu-name h5">').text(name).appendTo($profile);

    // Chat2 and YPTSocket supply their own handlers. Ignore text placeholders when disabled.
    var $chat = $($.parseHTML(connection.chatButton || '')).filter('button, a');
    $chat.addClass('connectionMenu-chat').attr({ 'aria-label': labels.chat, title: labels.chat })
        .css('margin', '').appendTo($row);
    var $presence = $($.parseHTML(connection.callButton || '')).filter('.users_id_online_label');
    if ($presence.length) {
        $row.addClass('connectionMenu-hasPresence');
        $presence.find('.callerButton').attr('aria-label', labels.call);
        $row.append($presence);
    }
    return $row[0];
}

function loadConnectionsList() {
    var $list = $('#connectionList').empty().attr('aria-busy', 'true');
    $('.connectionMenu-count').empty();
    $('.connectionMenu-search').addClass('hidden');
    showConnectionListState('loading');
    $.ajax({
        url: webSiteRootURL + 'plugin/UserConnections/myConnections.json.php',
        method: 'GET',
        dataType: 'json',
        success: function (response) {
            if (!response || !Array.isArray(response.data)) {
                showConnectionListState('error');
                return;
            }
            var labels = $list.data();
            $list.append(response.data.map(function (connection) {
                return createConnectionListItem(connection, labels);
            }));
            if (typeof setInitialOnlineStatus === 'function') {
                setInitialOnlineStatus();
            }
            $('.connectionMenu-search').toggleClass('hidden', !response.data.length);
            filterConnectionList();
        },
        error: function () {
            showConnectionListState('error');
        },
        complete: function () {
            $list.attr('aria-busy', 'false');
        }
    });
}
