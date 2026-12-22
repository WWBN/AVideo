/*
 * Live panel, "Individual Stream Titles" (plugin/Live/tabs/tabStreamTitles.php).
 * One row per simultaneous stream; the title is edited in the row. Rows follow streams that start or
 * stop (socket live events or a slow poll) without touching a row that is being edited.
 * Every text goes through .text()/.val()/.attr(): titles are user text.
 */
(function () {
    'use strict';

    var config = null;
    var $list = null;
    var refreshTimer = null;
    var isSaving = false;
    var refreshVersion = 0;
    var activeReads = 0;
    var refreshPending = false;

    function t(name) {
        return (config && config.i18n && config.i18n[name]) ? config.i18n[name] : name;
    }

    function isSafeURL(url) {
        return typeof url === 'string' && (/^https?:\/\//i.test(url) || /^\/(?!\/)/.test(url));
    }

    function statusLabel(status) {
        var $label = $('<span class="label liveStreamTitles-status"></span>');
        if (status === 'live' || status === 'main') {
            $label.addClass('label-danger').text(t('live'));
        } else if (status === 'next') {
            $label.addClass('label-info').text(t('next'));
        } else {
            $label.addClass('label-default').text(t('offline'));
        }
        return $label;
    }

    function defaultTitleText() {
        return config.defaultTitle ? config.defaultTitle : t('noDefaultTitle');
    }

    function renderView($item, stream) {
        var $view = $item.find('.liveStreamTitles-view');
        var $text = $view.find('.liveStreamTitles-text');
        var $state = $view.find('.liveStreamTitles-state');
        var $restore = $view.find('.liveStreamTitles-restore');
        var usesDefault = !stream.title;

        $item.toggleClass('is-custom', !usesDefault);
        if (stream.status === 'main') {
            $text.text(defaultTitleText());
            $state.text(t('mainHint'));
            return;
        }
        if (usesDefault) {
            $text.text(defaultTitleText()).addClass('text-muted');
            $state.empty().append($('<i class="fas fa-link" aria-hidden="true"></i>'), ' ', document.createTextNode(t('usingDefault')));
        } else {
            $text.text(stream.title).removeClass('text-muted');
            $state.empty().append($('<i class="fas fa-pen-nib" aria-hidden="true"></i>'), ' ', document.createTextNode(t('customTitle')));
        }
        $restore.toggleClass('hidden', usesDefault);
    }

    function updateMeta($item, stream) {
        $item.attr('data-status', stream.status);
        $item.find('.liveStreamTitles-status').replaceWith(statusLabel(stream.status));
        $item.toggleClass('is-live', !!stream.isLive);
        var $img = $item.find('.liveStreamTitles-thumb img');
        if (stream.thumbnail && isSafeURL(stream.thumbnail) && $img.attr('src') !== stream.thumbnail) {
            $img.attr('src', stream.thumbnail);
        }
        var $link = $item.find('.liveStreamTitles-thumb');
        if (stream.link && isSafeURL(stream.link)) {
            $link.attr('href', stream.link);
        }
        $item.find('.liveStreamTitles-hint').toggleClass('hidden', stream.status !== 'next');
    }

    function buildItem(stream) {
        var label = String(stream.label || '');
        var $item = $('<li class="liveStreamTitles-item"></li>').attr('data-live-index', stream.live_index);
        var $thumb = $('<a class="liveStreamTitles-thumb" target="_blank" rel="noopener"></a>').attr('title', t('watch') + ' ' + label);
        // a live snapshot can take long or fail: show the neutral placeholder instead of a broken image
        $thumb.append($('<img alt="" loading="lazy">')
            .on('error', function () { $(this).addClass('is-broken'); })
            .on('load', function () { $(this).removeClass('is-broken'); }));
        var $body = $('<div class="liveStreamTitles-body"></div>');
        var $head = $('<div class="liveStreamTitles-head"></div>');
        $head.append($('<strong class="liveStreamTitles-label"></strong>').text(label), ' ', statusLabel(stream.status));
        $head.append($('<small class="text-muted liveStreamTitles-hint hidden"></small>').text(t('nextHint')));

        var $view = $('<div class="liveStreamTitles-view"></div>');
        var $textWrap = $('<div class="liveStreamTitles-textWrap"></div>');
        $textWrap.append($('<span class="liveStreamTitles-text"></span>'));
        $textWrap.append($('<small class="liveStreamTitles-state text-muted"></small>'));
        $view.append($textWrap);

        if (stream.editable) {
            var $actions = $('<div class="btn-group btn-group-xs liveStreamTitles-actions"></div>');
            $actions.append($('<button type="button" class="btn btn-default liveStreamTitles-edit"></button>')
                .append($('<i class="fas fa-pen" aria-hidden="true"></i>'), ' ', $('<span></span>').text(t('edit')))
                .attr('aria-label', t('edit') + ' ' + label));
            $actions.append($('<button type="button" class="btn btn-default liveStreamTitles-restore hidden"></button>')
                .append($('<i class="fas fa-undo" aria-hidden="true"></i>'), ' ', $('<span class="hidden-xs"></span>').text(t('useDefault')))
                .attr('aria-label', t('useDefault') + ' (' + label + ')')
                .attr('title', t('useDefault')));
            $view.append($actions);

            var inputId = 'liveStreamTitleInput_' + String(stream.live_index).replace(/[^0-9a-z-]/gi, '');
            var $form = $('<form class="liveStreamTitles-form hidden" novalidate></form>');
            var $group = $('<div class="input-group input-group-sm"></div>');
            var $input = $('<input type="text" class="form-control liveStreamTitles-input">')
                .attr('id', inputId)
                .attr('maxlength', config.maxLength)
                .attr('placeholder', config.defaultTitle || '')
                .attr('aria-label', t('titleOf') + ' ' + label);
            $input.attr('autocomplete', 'off');
            var $buttons = $('<span class="input-group-btn"></span>');
            $buttons.append($('<button type="submit" class="btn btn-success liveStreamTitles-save"></button>')
                .append($('<i class="fas fa-check" aria-hidden="true"></i>'), ' ', $('<span class="hidden-xs"></span>').text(t('save')))
                .attr('aria-label', t('save')));
            $buttons.append($('<button type="button" class="btn btn-default liveStreamTitles-cancel"></button>')
                .append($('<i class="fas fa-times" aria-hidden="true"></i>'))
                .attr('aria-label', t('cancel'))
                .attr('title', t('cancel')));
            $group.append($input, $buttons);
            $form.append($group);
            $body.append($head, $view, $form);
        } else {
            $body.append($head, $view);
        }

        $item.append($thumb, $body);
        $item.data('stream', stream);
        updateMeta($item, stream);
        renderView($item, stream);
        return $item;
    }

    function findItem(live_index) {
        return $list.children('.liveStreamTitles-item').filter(function () {
            return String($(this).attr('data-live-index')) === String(live_index);
        }).first();
    }

    function updateCount() {
        $('#liveStreamTitles .liveStreamTitles-count').text($list.children('.liveStreamTitles-item').length);
    }

    function render(streams) {
        var seen = Object.create(null);
        var editing = $list.children('.is-editing').length > 0;
        streams.forEach(function (stream, position) {
            if (!stream || typeof stream.live_index === 'undefined') {
                return;
            }
            seen[String(stream.live_index)] = true;
            var $item = findItem(stream.live_index);
            if (!$item.length) {
                $item = buildItem(stream);
                var $children = $list.children('.liveStreamTitles-item');
                if (!editing && position < $children.length) {
                    $children.eq(position).before($item);
                } else {
                    $list.append($item);
                }
                return;
            }
            updateMeta($item, stream);
            // Esc should show the latest server value, while the draft stays in the input.
            $item.data('stream', stream);
            if (!$item.hasClass('is-editing')) {
                renderView($item, stream);
            }
        });
        // a stream that stopped stays in the list (no jump), marked offline
        $list.children('.liveStreamTitles-item').each(function () {
            var $item = $(this);
            var stream = $item.data('stream') || {};
            if (!seen[String($item.attr('data-live-index'))] && (stream.isLive || stream.title)) {
                stream.isLive = false;
                stream.status = 'offline';
                stream.title = '';
                $item.data('stream', stream);
                updateMeta($item, stream);
                if (!$item.hasClass('is-editing')) {
                    renderView($item, stream);
                }
            }
        });
        updateCount();
    }

    function openEditor($item) {
        var stream = $item.data('stream') || {};
        $item.addClass('is-editing');
        $item.find('.liveStreamTitles-view').addClass('hidden');
        var $form = $item.find('.liveStreamTitles-form').removeClass('hidden');
        var $input = $form.find('.liveStreamTitles-input');
        $input.val(stream.title || '');
        $input.trigger('focus');
        var length = $input.val().length;
        if ($input[0] && $input[0].setSelectionRange) {
            $input[0].setSelectionRange(length, length);
        }
    }

    function closeEditor($item) {
        $item.removeClass('is-editing');
        $item.find('.liveStreamTitles-form').addClass('hidden');
        $item.find('.liveStreamTitles-view').removeClass('hidden');
        renderView($item, $item.data('stream') || {});
    }

    function flash($item) {
        $item.removeClass('is-saved');
        // restart the animation
        void $item[0].offsetWidth;
        $item.addClass('is-saved');
        setTimeout(function () { $item.removeClass('is-saved'); }, 1600);
    }

    function save($item, title) {
        if (isSaving) {
            return;
        }
        var stream = $item.data('stream') || {};
        isSaving = true;
        refreshVersion++;
        modal.showPleaseWait();
        $.ajax({
            url: config.saveURL,
            type: 'POST',
            dataType: 'json',
            data: {
                live_index: stream.live_index,
                title: title,
                users_id: config.usersId,
                globalToken: config.token
            },
            success: function (response) {
                if (!response || response.error) {
                    avideoToastError(response && response.msg ? response.msg : t('saveError'));
                    return;
                }
                stream.title = response.title || '';
                $item.data('stream', stream);
                closeEditor($item);
                flash($item);
                avideoToastSuccess(response.msg);
            },
            error: function () {
                avideoToastError(t('saveError'));
            },
            complete: function () {
                isSaving = false;
                modal.hidePleaseWait();
            }
        });
    }

    function refresh() {
        if (!config.listURL) {
            return;
        }
        if (isSaving) {
            scheduleRefresh(1000);
            return;
        }
        var version = ++refreshVersion;
        activeReads++;
        $.ajax({
            url: config.listURL,
            timeout: 15000,
            complete: function () {
                activeReads--;
                if (!activeReads && refreshPending) {
                    refreshPending = false;
                    scheduleRefresh(1000);
                }
            },
            dataType: 'json',
            success: function (response) {
                if (version !== refreshVersion || !response || response.error || !Array.isArray(response.streams)) {
                    return;
                }
                if (typeof response.defaultTitle === 'string') {
                    config.defaultTitle = response.defaultTitle;
                    $list.find('.liveStreamTitles-input').attr('placeholder', config.defaultTitle);
                }
                render(response.streams);
            }
        });
    }

    function scheduleRefresh(delay) {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(function () {
            if (activeReads) {
                refreshPending = true;
                return;
            }
            refresh();
        }, delay);
    }

    function bindEvents() {
        $list.on('click', '.liveStreamTitles-edit', function () {
            openEditor($(this).closest('.liveStreamTitles-item'));
        });
        $list.on('click', '.liveStreamTitles-cancel', function () {
            closeEditor($(this).closest('.liveStreamTitles-item'));
        });
        $list.on('click', '.liveStreamTitles-restore', function () {
            save($(this).closest('.liveStreamTitles-item'), '');
        });
        $list.on('submit', '.liveStreamTitles-form', function (event) {
            event.preventDefault();
            var $item = $(this).closest('.liveStreamTitles-item');
            save($item, String($(this).find('.liveStreamTitles-input').val() || '').trim());
        });
        $list.on('keydown', '.liveStreamTitles-input', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeEditor($(this).closest('.liveStreamTitles-item'));
            }
        });
        // A socket live event only asks the server for the list again: its content is never used here.
        document.addEventListener('socketLiveONCallback', function () { scheduleRefresh(4000); });
        document.addEventListener('socketLiveOFFCallback', function () { scheduleRefresh(4000); });
        // live events sent before the socket connected, or while it was down, are lost: read the list again
        document.addEventListener('YPTSocketReady', function () { scheduleRefresh(1000); });
        // the default title is saved by the "Save Stream Settings" button of the same tab
        $(document).on('ajaxSuccess', function (event, xhr, settings, response) {
            if (settings && typeof settings.url === 'string' && settings.url.indexOf('plugin/Live/saveLive.php') !== -1 && response && !response.error) {
                refreshVersion++;
                scheduleRefresh(0);
            }
        });
        setInterval(function () {
            if (document.hidden) {
                return;
            }
            if (typeof avideoSocketIsActive === 'function' && avideoSocketIsActive()) {
                return;
            }
            refresh();
        }, 60000);
    }

    $(function () {
        var $panel = $('#liveStreamTitles');
        if (!$panel.length) {
            return;
        }
        try {
            config = JSON.parse($panel.attr('data-config'));
        } catch (e) {
            console.error('liveStreamTitles: invalid configuration', e);
            return;
        }
        $list = $panel.find('.liveStreamTitles-list');
        render(Array.isArray(config.streams) ? config.streams : []);
        bindEvents();
    });
})();
