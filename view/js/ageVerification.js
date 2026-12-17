/*
 * Age gate (objects/AgeVerification.php, view/ageVerification/gateCard.php).
 * Cards with data-client-only="1" (For Kids switch) only check the age in the browser and fire events;
 * the others post to objects/ageVerification.json.php, which saves the result in a cookie.
 * Events fired on the card: avideoAgeGate:verified, avideoAgeGate:denied, avideoAgeGate:cancel.
 */
(function ($) {
    'use strict';
    if (typeof $ === 'undefined' || window.avideoAgeGate) {
        return;
    }

    function daysInMonth(month, year) {
        return new Date(year || 2000, month, 0).getDate();
    }

    function calculateAge(year, month, day) {
        var today = new Date();
        var age = today.getFullYear() - year;
        var monthDiff = (today.getMonth() + 1) - month;
        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < day)) {
            age--;
        }
        return age;
    }

    function readDate($card) {
        var day = parseInt($card.find('[name="birth_date_day"]').val(), 10);
        var month = parseInt($card.find('[name="birth_date_month"]').val(), 10);
        var year = parseInt($card.find('[name="birth_date_year"]').val(), 10);
        if (!day || !month || !year || day > daysInMonth(month, year)) {
            return null;
        }
        var date = new Date(year, month - 1, day);
        if (date > new Date()) {
            return null;
        }
        return {day: day, month: month, year: year};
    }

    function showError($card, message) {
        var $error = $card.find('.avideoAgeGate-error').first();
        $error.text(message || '');
        if (message) {
            $error.removeAttr('hidden');
        } else {
            $error.attr('hidden', 'hidden');
        }
    }

    function focusCard($card) {
        // Styles may arrive after DOM ready: choose the active state before checking visibility.
        var state = $card.hasClass('avideoAgeGate-is-denied') ? 'denied' : 'ask';
        $card.find('.avideoAgeGate-state-' + state)
            .find('select, button, a[href]').filter(':visible').first().trigger('focus');
    }

    function showDenied($card) {
        $card.addClass('avideoAgeGate-is-denied');
        $card.find('.avideoAgeGate-state-denied .avideoAgeGate-btn').first().trigger('focus');
        $card.trigger('avideoAgeGate:denied');
    }

    function closeOverlay($card) {
        var $overlay = $card.closest('.avideoAgeGate-overlay');
        $overlay.addClass('avideoAgeGate-closing');
        $('html').removeClass('avideoAgeGate-locked');
        setTimeout(function () {
            $overlay.remove();
        }, 260);
    }

    function verified($card) {
        $card.trigger('avideoAgeGate:verified');
        if ($card.data('client-only') == 1) {
            return;
        }
        // The gate opened from a blurred thumbnail reloads, so the page comes back with the normal images
        if ($card.closest('.avideoAgeGate-overlay').length && !$card.closest('.avideoAgeGate-overlay-thumbnails').length) {
            closeOverlay($card);
        } else {
            if (typeof modal !== 'undefined' && modal.showPleaseWait) {
                modal.showPleaseWait();
            }
            location.reload();
        }
    }

    function setBusy($card, busy) {
        $card.find('.avideoAgeGate-btn-primary').prop('disabled', !!busy);
        $card.find('[data-age-gate-didit]').prop('disabled', !!busy);
        if (typeof modal === 'undefined') {
            return;
        }
        if (busy) {
            modal.showPleaseWait();
        } else {
            modal.hidePleaseWait();
        }
    }

    function send($card, data) {
        setBusy($card, true);
        $.ajax({
            url: $card.data('endpoint'),
            type: 'POST',
            data: data,
            dataType: 'json'
        }).done(function (response) {
            if (response && response.error) {
                showError($card, response.msg || $card.data('msg-error'));
            } else if (response && response.status === 'verified') {
                verified($card);
                if ($card.data('method') === 'didit') {
                    location.reload();
                }
            } else if ($card.data('method') === 'didit' && response && response.status === 'denied') {
                // The ID showed an age below the minimum: the notice says when a new check is possible.
                $card.find('.avideoAgeGate-denied-notice').text(response.msg || '');
                showDenied($card);
            } else if ($card.data('method') === 'didit') {
                $card.find('.avideoAgeGate-progress').text((response && response.msg) || '');
                if (data.action === 'start' && response && response.url) {
                    // The server returns only the hosted Didit origin. Keep the same tab to avoid popup blockers.
                    var target = new URL(response.url);
                    if (target.origin === 'https://verify.didit.me' && !target.username && !target.password) {
                        window.location.assign(target.href);
                    }
                }
            } else if (response && response.status === 'denied') {
                showDenied($card);
            } else {
                showError($card, (response && response.msg) ? response.msg : $card.data('msg-error'));
            }
        }).fail(function (xhr) {
            showError($card, (xhr.responseJSON && xhr.responseJSON.msg) || $card.data('msg-error'));
        }).always(function () {
            setBusy($card, false);
        });
    }

    function syncDays($card) {
        var month = parseInt($card.find('[name="birth_date_month"]').val(), 10);
        var year = parseInt($card.find('[name="birth_date_year"]').val(), 10);
        var $day = $card.find('[name="birth_date_day"]');
        var max = month ? daysInMonth(month, year) : 31;
        $day.find('option').each(function () {
            var value = parseInt(this.value, 10);
            this.disabled = !!value && value > max;
        });
        if (parseInt($day.val(), 10) > max) {
            $day.val('');
        }
    }

    $(document).on('change', '.avideoAgeGate-card select', function () {
        var $card = $(this).closest('.avideoAgeGate-card');
        $(this).removeClass('avideoAgeGate-select-invalid');
        syncDays($card);
        showError($card, '');
    });

    $(document).on('submit', '.avideoAgeGate-form', function (event) {
        event.preventDefault();
        var $card = $(this).closest('.avideoAgeGate-card');
        var date = readDate($card);
        if (!date) {
            $card.find('.avideoAgeGate-select').each(function () {
                $(this).toggleClass('avideoAgeGate-select-invalid', !$(this).val());
            });
            showError($card, $card.data('msg-invalid'));
            return false;
        }
        showError($card, '');
        if ($card.data('client-only') == 1) {
            if (calculateAge(date.year, date.month, date.day) >= parseInt($card.data('minimum-age'), 10)) {
                $card.data('birth-date', date);
                verified($card);
            } else {
                showDenied($card);
            }
            return false;
        }
        send($card, {
            birth_date_day: date.day,
            birth_date_month: date.month,
            birth_date_year: date.year
        });
        return false;
    });

    $(document).on('click', '[data-age-gate-confirm]', function (event) {
        event.preventDefault();
        send($(this).closest('.avideoAgeGate-card'), {confirm: 1});
    });

    $(document).on('click', '[data-age-gate-didit]', function (event) {
        event.preventDefault();
        var $card = $(this).closest('.avideoAgeGate-card');
        showError($card, '');
        send($card, {action: $(this).attr('data-age-gate-didit'), globalToken: $card.attr('data-token'), returnTo: window.location.pathname + window.location.search});
    });

    $(document).on('click', '[data-age-gate-cancel]', function (event) {
        event.preventDefault();
        $(this).closest('.avideoAgeGate-card').trigger('avideoAgeGate:cancel');
    });

    // Keep the keyboard inside an open overlay
    $(document).on('keydown', '.avideoAgeGate-overlay', function (event) {
        if (event.key !== 'Tab') {
            return;
        }
        var $focusable = $(this).find('a[href], button:not([disabled]), select:not([disabled])').filter(':visible');
        if (!$focusable.length) {
            return;
        }
        var first = $focusable.get(0);
        var last = $focusable.get($focusable.length - 1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    function pauseMedia() {
        $('video, audio').each(function () {
            try {
                this.pause();
            } catch (e) {
            }
        });
    }

    function initOverlay() {
        var $overlay = $('.avideoAgeGate-overlay');
        if (!$overlay.length) {
            return;
        }
        // The footer code is printed late: keep the gate on top of the page content
        $overlay.appendTo('body');
        $('html').addClass('avideoAgeGate-locked');
        pauseMedia();
        // "play" does not bubble: listen in the capture phase to stop players that autoplay behind the gate
        document.addEventListener('play', function (event) {
            if ($('.avideoAgeGate-overlay').length && event.target && event.target.pause) {
                event.target.pause();
            }
        }, true);
        focusCard($overlay.find('.avideoAgeGate-card'));
    }

    // Blurred thumbnails (AgeVerification::blurRestrictedImages() adds ageGate=1 to their URLs): an "18+" badge on each
    // one opens the gate of AgeVerification::getThumbnailGateHTML() over the page.
    var thumbnailSelector = 'img[src*="ageGate=1"], img[data-src*="ageGate=1"], img[data-flickity-lazyload*="ageGate=1"],'
        + ' [style*="ageGate=1"]:not(img), [data-flickity-bg-lazyload*="ageGate=1"], div.poster[poster*="ageGate=1"]';
    var thumbnailOpener = null;

    function addThumbnailBadges() {
        var template = document.getElementById('avideoAgeGateThumbnails');
        if (!template) {
            return;
        }
        $(thumbnailSelector).each(function () {
            var isImage = this.tagName === 'IMG';
            // Flix tiles: the image area (.tile__media), not the whole tile with its title
            var host = isImage ? ($(this).closest('.tile__media, .thumbsImage').get(0) || this.parentNode) : this;
            if (!host || $(host).children('.avideoAgeGate-thumbBadge').length) {
                return;
            }
            if (window.getComputedStyle(host).position === 'static') {
                host.style.position = 'relative';
            }
            var $badge = $('<button type="button" class="avideoAgeGate-thumbBadge" data-age-gate-open></button>')
                .toggleClass('avideoAgeGate-thumbBadge-corner', !isImage)
                .attr('aria-label', template.getAttribute('data-badge-label'))
                .attr('title', template.getAttribute('data-badge-label'));
            $badge.append('<i class="fas fa-lock" aria-hidden="true"></i>');
            $badge.append($('<span class="avideoAgeGate-thumbBadge-age"></span>').text(template.getAttribute('data-badge-age')));
            $badge.append($('<span class="avideoAgeGate-thumbBadge-text"></span>').text(template.getAttribute('data-badge-text')));
            $(host).append($badge);
        });
    }

    function openThumbnailGate(opener) {
        var template = document.getElementById('avideoAgeGateThumbnails');
        if (!template || $('.avideoAgeGate-overlay').length) {
            return;
        }
        thumbnailOpener = opener;
        var $overlay = $($.parseHTML(template.innerHTML.trim())).filter('.avideoAgeGate-overlay');
        $overlay.appendTo('body');
        $('html').addClass('avideoAgeGate-locked');
        var $card = $overlay.find('.avideoAgeGate-card');
        syncDays($card);
        focusCard($card);
    }

    function closeThumbnailGate($card) {
        closeOverlay($card);
        if (thumbnailOpener && document.body.contains(thumbnailOpener)) {
            thumbnailOpener.focus();
        }
        thumbnailOpener = null;
    }

    // Capture phase: the badge sits inside the thumbnail link and cards that open their own panel on click
    document.addEventListener('click', function (event) {
        var badge = event.target && event.target.closest ? event.target.closest('[data-age-gate-open]') : null;
        if (!badge) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        openThumbnailGate(badge);
    }, true);

    $(document).on('avideoAgeGate:cancel', '.avideoAgeGate-overlay-thumbnails .avideoAgeGate-card', function () {
        closeThumbnailGate($(this));
    });

    $(document).on('keydown', '.avideoAgeGate-overlay-thumbnails', function (event) {
        if (event.key === 'Escape') {
            closeThumbnailGate($(this).find('.avideoAgeGate-card'));
        }
    });

    function watchThumbnails() {
        if (!document.getElementById('avideoAgeGateThumbnails')) {
            return;
        }
        addThumbnailBadges();
        if (!window.MutationObserver) {
            return;
        }
        // Rows loaded later (infinite scroll, Flix rows, Shorts) get their badges too
        var timer = null;
        new MutationObserver(function () {
            clearTimeout(timer);
            timer = setTimeout(addThumbnailBadges, 200);
        }).observe(document.body, {childList: true, subtree: true});
    }

    window.avideoAgeGate = {
        calculateAge: calculateAge,
        reset: function (card) {
            var $card = $(card);
            $card.removeClass('avideoAgeGate-is-denied');
            $card.find('select').val('').removeClass('avideoAgeGate-select-invalid');
            syncDays($card);
            showError($card, '');
        }
    };

    $(function () {
        $('.avideoAgeGate-card').each(function () {
            syncDays($(this));
        });
        initOverlay();
        watchThumbnails();
        $('.avideoAgeGate-page .avideoAgeGate-card').each(function () {
            focusCard($(this));
        });
    });
})(window.jQuery);
