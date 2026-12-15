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
        if ($card.closest('.avideoAgeGate-overlay').length) {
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
            if (response && response.status === 'verified') {
                verified($card);
            } else if (response && response.status === 'denied') {
                showDenied($card);
            } else {
                showError($card, (response && response.msg) ? response.msg : $card.data('msg-error'));
            }
        }).fail(function () {
            showError($card, $card.data('msg-error'));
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
        $('.avideoAgeGate-page .avideoAgeGate-card').each(function () {
            focusCard($(this));
        });
    });
})(window.jQuery);
