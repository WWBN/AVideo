(function () {
    'use strict';

    const players = new WeakMap();
    const storageKey = 'avideoSubtitleLang';
    const menu = ':is(.vjs-subs-caps-button, .vjs-subtitles-button, .vjs-captions-button)';

    function language(value) {
        if (typeof value !== 'string' || value.length > 63) {
            return '';
        }
        const tag = value.trim().toLowerCase().replace(/_/g, '-');
        return /^[a-z]{2,8}(-[a-z0-9]{1,8})*$/.test(tag) ? tag : '';
    }

    function subtitles(tracks) {
        return Array.from(tracks).filter(track => track &&
            (track.kind === 'subtitles' || track.kind === 'captions'));
    }

    function savedLanguage() {
        try {
            return language(window.localStorage.getItem(storageKey));
        } catch (error) {
            return '';
        }
    }

    function select(tracks, state) {
        if (state.manual || state.pending) {
            return;
        }
        const wanted = savedLanguage() || state.lang;
        if (!wanted || wanted === 'off') {
            return;
        }
        const choices = subtitles(tracks);
        const primary = wanted.split('-')[0];
        const match = choices.find(track => language(track.language) === wanted)
            || choices.find(track => language(track.language) === primary)
            || choices.find(track => language(track.language).split('-')[0] === primary);
        if (!match) {
            return;
        }
        choices.forEach(track => {
            const mode = track === match ? 'showing' : 'disabled';
            if (track.mode !== mode) {
                track.mode = mode;
            }
        });
    }

    function bindMenu(root, tracks, state) {
        if (!root) {
            return;
        }
        if (window.avideoSubtitlesLabel) {
            root.querySelectorAll(menu + ' > button, button' + menu).forEach(button => {
                button.setAttribute('aria-label', window.avideoSubtitlesLabel);
                button.setAttribute('title', window.avideoSubtitlesLabel);
            });
        }

        // Video.js may emit several changes while switching between two tracks.
        // Only remember the final mode after a subtitle menu activation.
        function currentTrack() {
            return subtitles(tracks).find(track => track.mode === 'showing');
        }

        function activate(event) {
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') {
                return;
            }
            const item = event.target.closest(menu + ' .vjs-menu-item');
            if (!item || item.classList.contains('vjs-texttrack-settings') || state.pending) {
                return;
            }
            const before = currentTrack();
            state.pending = true;
            state.changed = false;
            window.setTimeout(function () {
                state.pending = false;
                const selected = currentTrack();
                // A scroll also ends with touchend on the item where it started.
                if (selected === before && (event.type === 'touchend' ||
                    (!state.changed && item.getAttribute('aria-checked') !== 'true'))) {
                    return;
                }
                state.manual = true;
                const choice = selected ? language(selected.language) : 'off';
                if (choice) {
                    try {
                        window.localStorage.setItem(storageKey, choice);
                    } catch (error) {
                        // The current player still honors the choice when storage is blocked.
                    }
                }
            }, 0);
        }

        tracks.addEventListener('change', function () {
            if (state.pending) {
                state.changed = true;
            }
        });
        ['click', 'keydown', 'touchend'].forEach(type => root.addEventListener(type, activate, true));
    }

    window.avideoInitSubtitles = function (player) {
        window.avideoSiteLang = language(window.avideoSiteLang)
            || language(document.documentElement.lang) || 'en-us';
        window.avideoSelectSubtitleByLang(player, window.avideoSiteLang);
    };

    window.avideoSelectSubtitleByLang = function (player, lang) {
        if (!player || typeof player.textTracks !== 'function') {
            return;
        }
        const tracks = player.textTracks();
        if (!tracks) {
            return;
        }
        let state = players.get(player);
        if (!state) {
            state = {manual: false, pending: false};
            players.set(player, state);
            const refresh = () => select(tracks, state);
            if (typeof player.one === 'function') {
                player.one('loadedmetadata', refresh);
            }
            if (typeof tracks.addEventListener === 'function') {
                tracks.addEventListener('addtrack', refresh);
                if (typeof player.el === 'function') {
                    bindMenu(player.el(), tracks, state);
                }
            }
        }
        state.lang = language(lang);
        select(tracks, state);
    };
})();
