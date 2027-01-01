
var avideoTheaterKey = 'avideo.theater.compressed';
var avideoTheaterPreference;

function isCompressedVar() {
    return typeof isCompressed !== 'undefined' && !!isCompressed;
}

function updateTheaterButton() {
    var button = document.getElementById('avideoTheaterButton');
    if (!button) {
        return;
    }
    var on = isCompressedVar();
    var labels = window.avideoTheaterLabels || {};
    var label = on ? (labels.compress || 'Compress') : (labels.expand || 'Expand');
    $(button).toggleClass('ypt-expand', on).toggleClass('ypt-compress', !on)
        .attr('title', label).attr('aria-pressed', String(on))
        .find('.vjs-control-text').text(label);
}

function applyTheater(on) {
    var top = document.getElementById('modeYoutubeTop');
    var target = document.getElementById(on ? 'modeYoutubeBottomContent' : 'modeYoutubePrincipal');
    if (!top || !target) {
        return;
    }
    var button = document.getElementById('avideoTheaterButton');
    var focused = button && button.contains(document.activeElement);
    isCompressed = on;
    $('body').toggleClass('ypt-is-compressed', on).toggleClass('ypt-is-expanded', !on);
    if (top.parentNode !== target) {
        $(top).prependTo(target);
        if (focused) {
            button.focus({preventScroll: true});
        }
    }
    updateTheaterButton();
}

function chooseTheater(on) {
    if (window.innerWidth < 992 || !document.getElementById('modeYoutubeTop')) {
        return;
    }
    applyTheater(on);
    if (isCompressedVar() !== on) {
        return;
    }
    avideoTheaterPreference = on;
    try {
        localStorage.setItem(avideoTheaterKey, on ? '1' : '0');
    } catch (error) {
        // Keep the choice in memory and use the existing cookie when storage is blocked.
    }
    if (typeof Cookies !== 'undefined') {
        Cookies.set('compress', on, {path: '/', expires: 365});
    }
}

function compress() {
    chooseTheater(true);
}

function expand() {
    chooseTheater(false);
}

function toogleEC() {
    chooseTheater(!isCompressedVar());
}

$(function () {
    if (!document.getElementById('modeYoutubeTop')) {
        return;
    }
    avideoTheaterPreference = isCompressedVar();
    try {
        var saved = localStorage.getItem(avideoTheaterKey);
        if (saved === '1' || saved === '0') {
            avideoTheaterPreference = saved === '1';
        }
    } catch (error) {
        // The PHP cookie state remains the fallback.
    }

    function restoreTheater() {
        applyTheater(window.innerWidth >= 992 && avideoTheaterPreference);
    }

    restoreTheater();
    var resizeTimer;
    $(window).on('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(restoreTheater, 120);
    });
});
