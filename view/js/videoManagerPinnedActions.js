/*
 * Videos manager (view/managerVideos_body.php): "More options" actions pinned to the row actions, per account.
 *
 * An action is pinnable when its element in the row's "More options" panel carries data-manager-action="<key>"
 * (core actions, or a plugin that declares it on its own button), is a direct child of the panel, is a button or
 * link without a control inside it, and its key appears only once in the row. Anything else stays in the menu as it
 * is. A pinned action is the same element moved next to the row actions (before Delete), so it keeps its video,
 * events, links, tooltip and confirmation; its pin button stays in the menu as the way back. The saved list holds
 * keys only (objects/VideoManagerPinnedActions.php): a row without a key simply shows nothing for it.
 *
 * apply() is idempotent: the table calls it on every draw and this file after every change of the list.
 */
(function (window) {
    'use strict';

    var KEY_PATTERN = /^[A-Za-z][A-Za-z0-9_]{0,39}\.[A-Za-z0-9][A-Za-z0-9_.-]{0,39}$/;
    var MAX_KEY_LENGTH = 64;
    var ICON_SELECTOR = 'i, .fa, .fas, .far, .fab, .fa-solid, .fa-regular, .fa-brands, .glyphicon';
    var NESTED_CONTROL_SELECTOR = 'a, button, input, select, textarea, details, summary, [tabindex], [contenteditable]';
    var EVENT_NAMESPACE = '.managerPinnedActions';
    var state = null;

    function isValidKey(key) {
        return typeof key === 'string' && key.length <= MAX_KEY_LENGTH && KEY_PATTERN.test(key);
    }

    function normalize(list, max) {
        var result = [];
        if (!Array.isArray(list)) {
            return result;
        }
        for (var i = 0; i < list.length && result.length < max; i++) {
            if (isValidKey(list[i]) && result.indexOf(list[i]) === -1) {
                result.push(list[i]);
            }
        }
        return result;
    }

    function format(template, value) {
        return String(template).split('%s').join(value).split('%d').join(value);
    }

    function directChildren(parent, test) {
        var result = [];
        for (var i = 0; i < parent.children.length; i++) {
            if (test(parent.children[i])) {
                result.push(parent.children[i]);
            }
        }
        return result;
    }

    function firstChild(parent, className) {
        return directChildren(parent, function (el) {
            return el.classList.contains(className);
        })[0] || null;
    }

    function getLabel(el) {
        var text = String(el.textContent || '').replace(/\s+/g, ' ').trim();
        return text || el.getAttribute('aria-label') || el.getAttribute('data-original-title') ||
            el.getAttribute('title') || el.getAttribute('data-manager-action');
    }

    function getIconSignature(el) {
        var icon = directChildren(el, function (child) {
            return child.matches(ICON_SELECTOR);
        })[0];
        return icon ? String(icon.className).split(/\s+/).filter(Boolean).sort().join(' ') : '';
    }

    function isPinnable(el, panel, actions, keyCount) {
        var key = el.getAttribute('data-manager-action');
        if (!isValidKey(key) || keyCount[key] !== 1) {
            return false;
        }
        if (el.parentNode !== panel && !(el.parentNode === actions && el.classList.contains('manager-action-shortcut'))) {
            return false;
        }
        if (el.tagName !== 'BUTTON' && el.tagName !== 'A') {
            return false;
        }
        return !el.querySelector(NESTED_CONTROL_SELECTOR);
    }

    function setTooltipText(el, text) {
        // Bootstrap 3 moves an initialized tooltip's title to data-original-title.
        if (el.hasAttribute('data-original-title')) {
            el.setAttribute('data-original-title', text);
        } else {
            el.setAttribute('title', text);
        }
    }

    function createPinToggle(key) {
        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'btn btn-default btn-xs manager-action-pin';
        toggle.setAttribute('data-manager-pin-for', key);
        var icon = document.createElement('i');
        icon.className = 'fas fa-thumbtack';
        icon.setAttribute('aria-hidden', 'true');
        var label = document.createElement('span');
        label.className = 'manager-action-pin-label';
        var action = document.createElement('span');
        action.className = 'manager-action-pin-state';
        action.setAttribute('aria-hidden', 'true');
        toggle.appendChild(icon);
        toggle.appendChild(label);
        toggle.appendChild(action);
        return toggle;
    }

    function findToggle(panel, key) {
        return directChildren(panel, function (el) {
            return el.classList.contains('manager-action-pin') && el.getAttribute('data-manager-pin-for') === key;
        })[0] || null;
    }

    function updateToggle(toggle, label, pinned, atLimit) {
        var name = format(pinned ? state.labels.unpin : state.labels.pin, label);
        toggle.classList.toggle('is-pinned', pinned);
        toggle.setAttribute('aria-label', name);
        setTooltipText(toggle, name);
        toggle.querySelector('.manager-action-pin-label').textContent = pinned ? label : '';
        toggle.querySelector('.manager-action-pin-state').textContent = pinned ? state.labels.unpinShort : '';
        if (!pinned && atLimit) {
            toggle.setAttribute('aria-disabled', 'true');
        } else {
            toggle.removeAttribute('aria-disabled');
        }
        if (state.saving) {
            toggle.setAttribute('aria-busy', 'true');
        } else {
            toggle.removeAttribute('aria-busy');
        }
    }

    function updateNote(panel, show, atLimit) {
        var note = firstChild(panel, 'manager-pins-note');
        if (!show) {
            if (note) {
                note.hidden = true;
            }
            return;
        }
        if (!note) {
            note = document.createElement('div');
            note.className = 'manager-pins-note';
            var text = document.createElement('span');
            text.className = 'manager-pins-note-text';
            var restore = document.createElement('button');
            restore.type = 'button';
            restore.className = 'btn btn-link btn-xs manager-pins-restore';
            note.appendChild(text);
            note.appendChild(restore);
            panel.insertBefore(note, panel.firstChild);
        }
        note.hidden = false;
        note.classList.toggle('is-limit', atLimit);
        note.querySelector('.manager-pins-note-text').textContent = atLimit ? state.labels.limit : state.labels.hint;
        var restoreButton = note.querySelector('.manager-pins-restore');
        restoreButton.textContent = state.labels.restore;
        restoreButton.setAttribute('title', state.labels.restoreTitle);
        restoreButton.hidden = state.pinned.length === 0;
        if (state.saving) {
            restoreButton.setAttribute('aria-busy', 'true');
        } else {
            restoreButton.removeAttribute('aria-busy');
        }
    }

    function returnToMenu(el, panel, toggle) {
        el.classList.remove('manager-action-shortcut', 'manager-action-icon-only');
        if (el.getAttribute('data-manager-added-title') === '1') {
            el.removeAttribute('title');
            el.removeAttribute('data-manager-added-title');
        }
        if (el.parentNode !== panel || el.nextElementSibling !== toggle) {
            panel.insertBefore(el, toggle);
        }
    }

    function applyRow(actions) {
        var disclosure = firstChild(actions, 'content-disclosure');
        var panel = disclosure ? firstChild(disclosure, 'content-disclosure-panel') : null;
        if (!panel) {
            return; // reduced menu (Edit and Delete only): nothing to pin
        }
        var keyCount = {};
        var all = actions.querySelectorAll('[data-manager-action]');
        for (var i = 0; i < all.length; i++) {
            var key = all[i].getAttribute('data-manager-action');
            keyCount[key] = (keyCount[key] || 0) + 1;
        }
        var atLimit = state.pinned.length >= state.max;
        var pinnedHere = [];
        var eligible = 0;
        for (var j = 0; j < all.length; j++) {
            var el = all[j];
            if (!isPinnable(el, panel, actions, keyCount)) {
                continue;
            }
            eligible++;
            var elKey = el.getAttribute('data-manager-action');
            var toggle = findToggle(panel, elKey);
            if (!toggle) {
                toggle = createPinToggle(elKey);
                if (el.parentNode === panel) {
                    panel.insertBefore(toggle, el.nextSibling);
                } else {
                    panel.appendChild(toggle);
                }
            }
            el.classList.add('manager-action-pinnable');
            var pinned = state.pinned.indexOf(elKey) !== -1;
            updateToggle(toggle, getLabel(el), pinned, atLimit);
            if (pinned) {
                pinnedHere.push(el);
            } else {
                returnToMenu(el, panel, toggle);
            }
        }
        pinnedHere.sort(function (a, b) {
            return state.pinned.indexOf(a.getAttribute('data-manager-action')) - state.pinned.indexOf(b.getAttribute('data-manager-action'));
        });
        var icons = {};
        pinnedHere.forEach(function (el) {
            var signature = getIconSignature(el);
            icons[signature] = (icons[signature] || 0) + 1;
        });
        var anchor = firstChild(actions, 'command-delete') || disclosure;
        for (var k = pinnedHere.length - 1; k >= 0; k--) {
            var shortcut = pinnedHere[k];
            var signature = getIconSignature(shortcut);
            shortcut.classList.add('manager-action-shortcut');
            // Icon only, unless it has no icon or shares it with another shortcut of this row (it keeps its text).
            shortcut.classList.toggle('manager-action-icon-only', signature !== '' && icons[signature] === 1);
            if (!shortcut.hasAttribute('title') && !shortcut.hasAttribute('data-original-title')) {
                shortcut.setAttribute('title', getLabel(shortcut));
                shortcut.setAttribute('data-manager-added-title', '1');
            }
            if (shortcut.parentNode !== actions || shortcut.nextElementSibling !== anchor) {
                actions.insertBefore(shortcut, anchor);
            }
            anchor = shortcut;
        }
        actions.classList.toggle('manager-has-shortcuts', pinnedHere.length > 0);
        panel.classList.toggle('manager-pins-ready', eligible > 0);
        updateNote(panel, eligible > 0 || state.pinned.length > 0, atLimit);
    }

    function apply() {
        if (!state) {
            return;
        }
        var rows = document.querySelectorAll(state.root + ' .content-actions');
        for (var i = 0; i < rows.length; i++) {
            try {
                applyRow(rows[i]);
            } catch (e) {
                // Never break the list: the original action is still in the menu.
                if (window.console) {
                    console.log('videoManagerPinnedActions', e);
                }
            }
        }
    }

    function notify(type, msg) {
        var fn = window[type === 'error' ? 'avideoToastError' : 'avideoToastWarning'];
        if (typeof fn === 'function') {
            fn(msg);
        }
    }

    function getToken() {
        return typeof window.getGlobalToken === 'function' ? window.getGlobalToken() : (window.globalToken || '');
    }

    function send(operation, key) {
        if (state.saving) {
            return false; // one change at a time: fast repeated clicks never race each other
        }
        var previous = state.pinned.slice();
        var next = previous.slice();
        if (operation === 'restore') {
            next = [];
        } else if (operation === 'unpin') {
            next = previous.filter(function (item) {
                return item !== key;
            });
        } else if (previous.indexOf(key) === -1) {
            if (previous.length >= state.max) {
                notify('warning', state.labels.limit);
                return false;
            }
            next.push(key);
        }
        state.pinned = next;
        state.saving = true;
        apply();
        var $ = window.jQuery;
        var finish = function (pinned, message) {
            state.pinned = pinned;
            state.saving = false;
            apply();
            if (message) {
                notify('error', message);
            }
        };
        $.ajax({
            url: state.saveURL,
            type: 'POST',
            dataType: 'json',
            data: {operation: operation, pinKey: key || '', users_id: state.usersId, globalToken: getToken()}
        }).done(function (response) {
            if (response && response.error === false && Array.isArray(response.actions)) {
                finish(normalize(response.actions, state.max), '');
            } else if (response && response.limitReached && Array.isArray(response.actions)) {
                finish(normalize(response.actions, state.max), response.msg || state.labels.limit);
            } else {
                finish(previous, (response && response.msg) || state.labels.saveError);
            }
        }).fail(function (xhr) {
            var response = xhr && xhr.responseJSON;
            finish(previous, (response && response.msg) || state.labels.saveError);
        });
        return true;
    }

    function onToggleClick(event) {
        event.preventDefault();
        var toggle = event.currentTarget;
        var key = toggle.getAttribute('data-manager-pin-for');
        if (!isValidKey(key) || state.saving) {
            return;
        }
        if (toggle.getAttribute('aria-disabled') === 'true') {
            notify('warning', state.labels.limit);
            return;
        }
        send(state.pinned.indexOf(key) === -1 ? 'pin' : 'unpin', key);
    }

    function onRestoreClick(event) {
        event.preventDefault();
        var panel = event.currentTarget.closest('.content-disclosure-panel');
        var summary = panel && panel.parentNode ? panel.parentNode.querySelector(':scope > summary') : null;
        // Restore disappears immediately. Move focus now, before the user can tab elsewhere.
        if (panel && send('restore', '')) {
            var target = panel.querySelector('.manager-action-pin') || summary;
            if (target) {
                target.focus();
            }
        }
    }

    function init(config) {
        var $ = window.jQuery;
        config = config || {};
        var max = parseInt(config.max, 10) > 0 ? parseInt(config.max, 10) : 3;
        state = {
            root: config.root || '#grid',
            max: max,
            pinned: normalize(config.pinned, max),
            saveURL: config.saveURL,
            usersId: config.usersId,
            labels: config.labels || {},
            saving: false
        };
        $(state.root).off(EVENT_NAMESPACE)
            .on('click' + EVENT_NAMESPACE, '.manager-action-pin', onToggleClick)
            .on('click' + EVENT_NAMESPACE, '.manager-pins-restore', onRestoreClick);
        return state;
    }

    window.videoManagerPinnedActions = {
        init: init,
        apply: apply,
        isValidKey: isValidKey,
        normalize: normalize,
        getPinned: function () {
            return state ? state.pinned.slice() : [];
        },
        isSaving: function () {
            return !!(state && state.saving);
        }
    };
})(window);
