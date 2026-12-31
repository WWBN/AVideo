(function () {
    'use strict';
    if (window.avideoKeyboardShortcuts) {
        return;
    }
    var cfg = {};
    var items = [];
    var fallbackItems = [
        {keys: ['Space'], label: 'Play / Pause'},
        {keys: ['\u2190', '\u2192'], label: 'Seek'},
        {keys: ['\u2191', '\u2193'], label: 'Volume'},
        {keys: ['M'], label: 'Mute'},
        {keys: ['F'], label: 'Fullscreen'}
    ];
    var backdrop = null;
    var panel = null;
    var closeBtn = null;
    var opener = null;

    function isTyping(t) {
        if (!t || !t.tagName) {
            return false;
        }
        var n = String(t.tagName).toLowerCase();
        return n === 'input' || n === 'textarea' || n === 'select' || !!t.isContentEditable;
    }

    function isHelpKey(e) {
        return e.key === '?' && !e.ctrlKey && !e.altKey && !e.metaKey && !e.isComposing && !isTyping(e.target);
    }

    function isOpen() {
        return !!backdrop && !backdrop.hidden;
    }

    function build() {
        // Read late: the inline labels script can run after this file
        cfg = window.avideoShortcutsLabels || {};
        items = Array.isArray(cfg.items) && cfg.items.length ? cfg.items : fallbackItems;
        backdrop = document.createElement('div');
        backdrop.className = 'avideoShortcutsHelp';
        backdrop.hidden = true;
        panel = document.createElement('div');
        panel.className = 'avideoShortcutsHelp-panel';
        panel.id = 'avideoShortcutsHelpDialog';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-labelledby', 'avideoShortcutsHelpTitle');
        panel.tabIndex = -1;
        var h = document.createElement('h2');
        h.id = 'avideoShortcutsHelpTitle';
        h.className = 'avideoShortcutsHelp-title';
        h.textContent = cfg.title || 'Keyboard shortcuts';
        var ul = document.createElement('ul');
        ul.className = 'avideoShortcutsHelp-list';
        items.forEach(function (item) {
            var li = document.createElement('li');
            var keys = document.createElement('span');
            keys.className = 'avideoShortcutsHelp-keys';
            (item.keys || []).forEach(function (k) {
                var kbd = document.createElement('kbd');
                kbd.textContent = k;
                keys.appendChild(kbd);
            });
            var label = document.createElement('span');
            label.className = 'avideoShortcutsHelp-label';
            label.textContent = item.label || '';
            li.appendChild(keys);
            li.appendChild(label);
            ul.appendChild(li);
        });
        closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'avideoShortcutsHelp-close';
        closeBtn.textContent = cfg.close || 'Close';
        closeBtn.addEventListener('click', close);
        panel.appendChild(h);
        panel.appendChild(ul);
        panel.appendChild(closeBtn);
        backdrop.appendChild(panel);
        backdrop.addEventListener('click', function (e) {
            if (e.target === backdrop) {
                close();
            }
        });
    }

    function open() {
        if (isOpen()) {
            return;
        }
        if (!backdrop) {
            build();
        }
        opener = document.activeElement;
        // Only the fullscreen element is rendered in fullscreen: attach the dialog there
        var host = document.fullscreenElement || document.body;
        if (backdrop.parentNode !== host) {
            host.appendChild(backdrop);
        }
        backdrop.hidden = false;
        closeBtn.focus();
    }

    function close() {
        if (!isOpen()) {
            return;
        }
        backdrop.hidden = true;
        if (opener && opener.focus && document.contains(opener)) {
            opener.focus();
        }
        opener = null;
    }

    function trap(e) {
        var list = panel.querySelectorAll('button');
        var first = list[0];
        var last = list[list.length - 1];
        var active = document.activeElement;
        if (!panel.contains(active)) {
            e.preventDefault();
            first.focus();
        } else if (e.shiftKey && active === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && active === last) {
            e.preventDefault();
            first.focus();
        }
    }

    document.addEventListener('keydown', function (e) {
        if (isOpen()) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                close();
            } else if (e.key === 'Tab') {
                trap(e);
            }
            return;
        }
        if (isHelpKey(e)) {
            e.preventDefault();
            open();
        }
    }, true);

    document.addEventListener('click', function (e) {
        var t = e.target && e.target.closest ? e.target.closest('[data-keyboard-shortcuts-open]') : null;
        if (t) {
            e.preventDefault();
            open();
        }
    }, true);

    function reveal() {
        var els = document.querySelectorAll('[data-keyboard-shortcuts-open]');
        for (var i = 0; i < els.length; i++) {
            els[i].removeAttribute('hidden');
        }
    }
    reveal();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', reveal);
    }

    window.avideoKeyboardShortcuts = {open: open, close: close, isHelpKey: isHelpKey};
})();
