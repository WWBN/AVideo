/*
 * Shared by the video editors (view/css/video-editor.css). No jQuery: this file can load in <head>.
 * Copies the active theme's primary button color into --ve-accent, so accents follow every theme.
 */
(function () {
    'use strict';

    function isVisibleColor(color) {
        return !!color && color !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(color);
    }

    function videoEditorApplyAccent() {
        var roots = document.querySelectorAll('.video-editor, .video-editor-page');
        for (var i = 0; i < roots.length; i++) {
            var source = roots[i].querySelector('.btn-primary');
            if (!source) {
                continue;
            }
            var color = window.getComputedStyle(source).backgroundColor;
            if (isVisibleColor(color)) {
                roots[i].style.setProperty('--ve-accent', color);
            }
        }
    }

    window.videoEditorApplyAccent = videoEditorApplyAccent;

    // Wait for the draft reservation before sending its file, including on slow connections.
    window.videoEditorQueueUpload = function (data, reservation, getVideoId, onError) {
        var cancelled = false;
        var request;
        function start(response) {
            if (cancelled) {
                return;
            }
            var id = Number(response ? response.videos_id : getVideoId());
            if (!Number.isInteger(id) || id < 1 || (response && response.status !== true && response.status !== '1')) {
                onError();
                return;
            }
            data.formData.videos_id = id;
            request = data.submit();
        }
        if (reservation && typeof reservation.done === 'function') {
            reservation.done(start).fail(function () {
                if (!cancelled) {
                    onError();
                }
            });
        } else {
            start();
        }
        return {
            abort: function () {
                cancelled = true;
                if (request) {
                    request.abort();
                }
            }
        };
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', videoEditorApplyAccent);
    } else {
        videoEditorApplyAccent();
    }
    window.addEventListener('load', videoEditorApplyAccent);
})();
