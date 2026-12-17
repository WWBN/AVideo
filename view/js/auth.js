/*
 * Sign in / Sign up screens (view/css/auth.css). No jQuery: it may load before jQuery.
 * - copies the active theme's primary button and input colors into CSS variables of .authPage;
 * - numbers the .authAnimate elements for the staggered entrance;
 * - pointer light, click ripple, error shake (authShake()) and the password strength meter.
 */
(function () {
    'use strict';

    function isVisibleColor(color) {
        return !!color && color !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(color);
    }

    function prefersReducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function themeColorContrast(foreground, background) {
        function luminance(color) {
            var channels = /^rgba?\(([^)]+)\)$/.exec(color || '');
            if (!channels) {
                return null;
            }
            channels = channels[1].split(',').slice(0, 3).map(function (value) {
                value = parseFloat(value) / 255;
                return value <= .04045 ? value / 12.92 : Math.pow((value + .055) / 1.055, 2.4);
            });
            return channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722;
        }
        var first = luminance(foreground);
        var second = luminance(background);
        return first === null || second === null ? 0 : (Math.max(first, second) + .05) / (Math.min(first, second) + .05);
    }

    function legibleThemeColor(color, background, alternatives) {
        var contrast = themeColorContrast(color, background);
        if (contrast >= 4.5) {
            return color;
        }
        for (var i = 0; i < alternatives.length; i++) {
            var candidate = themeColorContrast(alternatives[i], background);
            if (candidate > contrast) {
                color = alternatives[i];
                contrast = candidate;
            }
        }
        return color;
    }

    function probeStyle(root, tag, className) {
        var probe = document.createElement(tag);
        probe.className = className;
        probe.setAttribute('aria-hidden', 'true');
        probe.tabIndex = -1;
        probe.style.position = 'absolute';
        probe.style.visibility = 'hidden';
        probe.style.pointerEvents = 'none';
        probe.style.left = '-9999px';
        root.appendChild(probe);
        var style = window.getComputedStyle(probe);
        var result = {background: style.backgroundColor, color: style.color};
        root.removeChild(probe);
        return result;
    }

    function applyThemeColors(root) {
        var primary = probeStyle(root, 'span', 'btn btn-primary');
        if (isVisibleColor(primary.background)) {
            root.style.setProperty('--auth-accent', primary.background);
            root.style.setProperty('--auth-accent-contrast', primary.color);
        }
        var input = probeStyle(root, 'span', 'form-control');
        var heading = root.querySelector('.authCard > .panel-heading');
        var headingColor = heading ? window.getComputedStyle(heading).color : window.getComputedStyle(root).color;
        if (isVisibleColor(input.background)) {
            root.style.setProperty('--auth-input-bg', input.background);
            root.style.setProperty('--auth-input-color', legibleThemeColor(input.color, input.background, [headingColor, primary.color]));
        }
        var surface = probeStyle(root, 'div', 'panel panel-default').background;
        if (isVisibleColor(surface)) {
            root.style.setProperty('--auth-surface', surface);
            root.style.setProperty('--auth-text', legibleThemeColor(window.getComputedStyle(root).color, surface, [headingColor, primary.color]));
            var cards = root.querySelectorAll('.authCard');
            for (var i = 0; i < cards.length; i++) {
                cards[i].classList.add('authGlass');
            }
        }
    }

    function numberAnimatedItems(root) {
        var cards = root.querySelectorAll('.authCard');
        for (var i = 0; i < cards.length; i++) {
            var items = cards[i].querySelectorAll('.authAnimate');
            for (var j = 0; j < items.length; j++) {
                items[j].style.setProperty('--auth-i', j);
            }
        }
    }

    function bindPointerLight(card) {
        card.addEventListener('pointermove', function (e) {
            var rect = card.getBoundingClientRect();
            card.style.setProperty('--auth-mx', (e.clientX - rect.left) + 'px');
            card.style.setProperty('--auth-my', (e.clientY - rect.top) + 'px');
            card.classList.add('authHover');
        });
        card.addEventListener('pointerleave', function () {
            card.classList.remove('authHover');
        });
    }

    function bindRipple(card) {
        card.addEventListener('pointerdown', function (e) {
            var button = e.target.closest ? e.target.closest('.btn') : null;
            if (!button || !card.contains(button) || button.closest('.input-group-addon')) {
                return;
            }
            var rect = button.getBoundingClientRect();
            var size = Math.max(rect.width, rect.height);
            var ripple = document.createElement('span');
            ripple.className = 'authRipple';
            ripple.style.width = size + 'px';
            ripple.style.height = size + 'px';
            ripple.style.left = (e.clientX - rect.left - size / 2) + 'px';
            ripple.style.top = (e.clientY - rect.top - size / 2) + 'px';
            if (window.getComputedStyle(button).position === 'static') {
                button.style.position = 'relative';
            }
            button.style.overflow = 'hidden';
            button.appendChild(ripple);
            setTimeout(function () {
                if (ripple.parentNode) {
                    ripple.parentNode.removeChild(ripple);
                }
            }, 700);
        });
    }

    // The agreement labels of SignUpAgreement have no "for": let them toggle their checkbox.
    function bindAgreementLabels(root) {
        root.addEventListener('click', function (e) {
            var label = e.target.closest ? e.target.closest('.authAgreement label.control-label') : null;
            if (!label || e.target.closest('a')) {
                return;
            }
            var group = label.closest('.form-group');
            var checkbox = group ? group.querySelector('input[type="checkbox"]') : null;
            if (checkbox && !label.getAttribute('for')) {
                checkbox.click();
            }
        });
    }

    function bindStrengthMeters(root) {
        var meters = root.querySelectorAll('[data-auth-strength-for]');
        for (var i = 0; i < meters.length; i++) {
            (function (meter) {
                var input = document.getElementById(meter.getAttribute('data-auth-strength-for'));
                if (!input) {
                    return;
                }
                var update = function () {
                    var level = 0;
                    if (input.value && typeof window.passStrengthCheck === 'function') {
                        level = window.passStrengthCheck('#' + input.id).strength || 0;
                        level = Math.max(1, Math.min(5, level));
                    }
                    meter.setAttribute('data-level', String(level));
                };
                input.addEventListener('input', update);
                update();
            })(meters[i]);
        }
    }

    // Keep the shared password helper's click behavior and add keyboard access only on auth pages.
    function bindPasswordToggles(root) {
        var toggles = root.querySelectorAll('.authField .input-group-addon[id^="toggle_"]');
        for (var i = 0; i < toggles.length; i++) {
            var toggle = toggles[i];
            var input = toggle.parentNode.querySelector('input');
            if (!input) {
                continue;
            }
            toggle.setAttribute('role', 'button');
            toggle.tabIndex = 0;
            toggle.setAttribute('aria-label', toggle.getAttribute('title'));
            toggle.setAttribute('aria-controls', input.id);
            toggle.setAttribute('aria-pressed', 'false');
            toggle.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this.click();
                }
            });
        }
        root.addEventListener('click', function (e) {
            var toggle = e.target.closest ? e.target.closest('.input-group-addon[aria-controls]') : null;
            if (toggle) {
                var input = document.getElementById(toggle.getAttribute('aria-controls'));
                toggle.setAttribute('aria-pressed', String(input.type === 'text'));
            }
        });
    }

    window.authShake = function (target) {
        var card = typeof target === 'string' ? document.querySelector(target) : target;
        if (!card || prefersReducedMotion()) {
            return;
        }
        card.classList.remove('authShake');
        void card.offsetWidth;
        card.classList.add('authShake');
        setTimeout(function () {
            card.classList.remove('authShake');
        }, 500);
    };

    function init() {
        var roots = document.querySelectorAll('.authPage');
        for (var i = 0; i < roots.length; i++) {
            var root = roots[i];
            if (root.getAttribute('data-auth-ready')) {
                continue;
            }
            root.setAttribute('data-auth-ready', '1');
            applyThemeColors(root);
            numberAnimatedItems(root);
            bindAgreementLabels(root);
            bindStrengthMeters(root);
            bindPasswordToggles(root);
            if (!prefersReducedMotion() && !root.classList.contains('authStatic')) {
                var cards = root.querySelectorAll('.authCard');
                for (var j = 0; j < cards.length; j++) {
                    bindPointerLight(cards[j]);
                    bindRipple(cards[j]);
                }
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    // Theme CSS loaded late would change the copied colors: copy them again once everything loaded.
    window.addEventListener('load', function () {
        var roots = document.querySelectorAll('.authPage');
        for (var i = 0; i < roots.length; i++) {
            applyThemeColors(roots[i]);
        }
    });
})();
