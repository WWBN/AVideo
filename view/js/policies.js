/*
 * Public policies page (view/policies.php): builds the "On this page" list from the
 * "Heading 2" titles of the published text, highlights the section being read and
 * copies the theme's .btn-primary color into --policies-accent (see view/css/policies.css).
 */
(function () {
    'use strict';

    function isVisibleColor(color) {
        return !!color && color !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(color);
    }

    function applyThemeAccent(root) {
        var probe = document.createElement('span');
        probe.className = 'btn btn-primary';
        probe.setAttribute('aria-hidden', 'true');
        probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;left:-9999px';
        root.appendChild(probe);
        var background = window.getComputedStyle(probe).backgroundColor;
        root.removeChild(probe);
        if (isVisibleColor(background)) {
            root.style.setProperty('--policies-accent', background);
        }
    }

    function getNavbarBottom() {
        var navbar = document.querySelector('.navbar-fixed-top, #mainNavBar');
        if (!navbar) {
            return 0;
        }
        var position = window.getComputedStyle(navbar).position;
        if (position !== 'fixed' && position !== 'sticky') {
            return 0;
        }
        return Math.max(0, Math.round(navbar.getBoundingClientRect().bottom));
    }

    function slugify(text) {
        var slug = String(text).toLowerCase();
        if (slug.normalize) {
            slug = slug.normalize('NFD').replace(/[̀-ͯ]/g, '');
        }
        return slug.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').substring(0, 60);
    }

    function ensureId(heading, index) {
        if (heading.id) {
            return heading.id;
        }
        var base = slugify(heading.textContent) || 'section-' + (index + 1);
        var id = base;
        var n = 2;
        while (document.getElementById(id)) {
            id = base + '-' + n;
            n++;
        }
        heading.id = id;
        return id;
    }

    function init() {
        var root = document.querySelector('.policiesPage');
        if (!root) {
            return;
        }
        applyThemeAccent(root);

        var top = getNavbarBottom();
        if (top > 0) {
            root.style.setProperty('--policies-top', (top + 16) + 'px');
        }

        var toc = root.querySelector('.policiesToc');
        var list = toc ? toc.querySelector('ol') : null;
        var details = toc ? toc.querySelector('details') : null;
        var headings = Array.prototype.filter.call(root.querySelectorAll('.policiesBody h2'), function (heading) {
            return heading.textContent.trim() !== '';
        });
        if (!list || headings.length < 2) {
            return;
        }

        var links = headings.map(function (heading, index) {
            var id = ensureId(heading, index);
            var item = document.createElement('li');
            var link = document.createElement('a');
            link.href = '#' + encodeURIComponent(id);
            link.textContent = heading.textContent.trim();
            item.appendChild(link);
            list.appendChild(item);
            return link;
        });
        toc.hidden = false;

        var wide = window.matchMedia('(min-width: 992px)');
        function syncOpen() {
            details.open = wide.matches;
        }
        syncOpen();
        if (wide.addEventListener) {
            wide.addEventListener('change', syncOpen);
        }
        list.addEventListener('click', function (event) {
            if (event.target.closest('a') && !wide.matches) {
                details.open = false;
            }
        });

        var current = -1;
        var ticking = false;
        function updateCurrent() {
            ticking = false;
            var limit = getNavbarBottom() + 40;
            var active = 0;
            for (var i = 0; i < headings.length; i++) {
                if (headings[i].getBoundingClientRect().top <= limit) {
                    active = i;
                } else {
                    break;
                }
            }
            // At the end of the page the last sections may never reach the top
            if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
                active = headings.length - 1;
            }
            if (active === current) {
                return;
            }
            if (current >= 0) {
                links[current].removeAttribute('aria-current');
            }
            links[active].setAttribute('aria-current', 'true');
            current = active;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(updateCurrent);
            }
        }, {passive: true});
        window.addEventListener('resize', updateCurrent);
        updateCurrent();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
