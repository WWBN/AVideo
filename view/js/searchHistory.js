$(function () {
    var form = document.getElementById('searchForm');
    var input = document.getElementById('searchFormInput');
    var menu = document.getElementById('searchHistoryMenu');
    var filterButton = document.getElementById('filterButton');
    if (!form || !input || !menu) return;

    var storageKey = 'avideo.searchHistory';
    var limit = 8;
    var active = -1;
    var viewport = document.defaultView && document.defaultView.visualViewport;

    function fitMenu() {
        var available = viewport.offsetTop + viewport.height - menu.getBoundingClientRect().top - 8;
        menu.style.setProperty('--search-history-space', Math.max(0, available) + 'px');
    }

    function searchTerm(value) {
        if (typeof value !== 'string') return '';
        var term = value.trim();
        if (!term || /[\r\n]/.test(term) || /^(?:[a-z][a-z\d+.-]*:\/\/|\/\/|www\.|https?:|mailto:|data:|javascript:)/i.test(term)) return '';
        if (typeof isMediaSiteURL === 'function' && isMediaSiteURL(term)) return '';
        return term;
    }

    function readHistory() {
        var terms = [];
        try {
            var saved = JSON.parse(localStorage.getItem(storageKey));
            if (!Array.isArray(saved)) return terms;
            var seen = new Set();
            for (var i = 0; i < saved.length && terms.length < limit; i++) {
                var term = searchTerm(saved[i]);
                if (!term || seen.has(term.toLowerCase())) continue;
                seen.add(term.toLowerCase());
                terms.push(term);
            }
        } catch (error) {
            // Storage can be disabled or contain invalid JSON.
            return [];
        }
        return terms;
    }

    function save(value) {
        var term = searchTerm(value);
        if (!term) return;
        var terms = readHistory().filter(function (item) {
            return item.toLowerCase() !== term.toLowerCase();
        });
        terms.unshift(term);
        try {
            localStorage.setItem(storageKey, JSON.stringify(terms.slice(0, limit)));
        } catch (error) {
            // Search must still work when storage is unavailable or full.
            return;
        }
    }

    function close() {
        if (menu.hidden) return;
        if (viewport) {
            viewport.removeEventListener('resize', fitMenu);
            viewport.removeEventListener('scroll', fitMenu);
        }
        active = -1;
        menu.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function clearHistory() {
        close();
        menu.replaceChildren();
        try {
            localStorage.removeItem(storageKey);
        } catch (error) {
            return;
        }
    }

    function addOption(label, action) {
        var row = document.createElement('li');
        row.setAttribute('role', 'presentation');
        var button = document.createElement('button');
        button.id = 'searchHistoryOption' + menu.children.length;
        button.setAttribute('role', 'option');
        button.setAttribute('aria-selected', 'false');
        button.type = 'button';
        button.tabIndex = -1;
        button.textContent = label;
        button.addEventListener('click', action);
        row.appendChild(button);
        menu.appendChild(row);
    }

    function show() {
        if (input.value || document.activeElement !== input ||
            (filterButton && filterButton.getAttribute('aria-expanded') === 'true')) {
            close();
            return;
        }
        if (!menu.hidden) return;
        var terms = readHistory();
        if (!terms.length) return;
        menu.replaceChildren();
        terms.forEach(function (term) {
            addOption(term, function () {
                close();
                input.value = term;
                $(form).trigger('submit');
            });
        });
        addOption(menu.dataset.clearLabel, clearHistory);
        menu.hidden = false;
        if (viewport) {
            fitMenu();
            viewport.addEventListener('resize', fitMenu);
            viewport.addEventListener('scroll', fitMenu);
        }
        menu.scrollTop = 0;
        input.setAttribute('aria-expanded', 'true');
    }

    function move(direction) {
        var rows = menu.children;
        if (active >= 0) rows[active].firstElementChild.setAttribute('aria-selected', 'false');
        if (active < 0) active = direction > 0 ? 0 : rows.length - 1;
        else active = (active + direction + rows.length) % rows.length;
        var option = rows[active].firstElementChild;
        option.setAttribute('aria-selected', 'true');
        input.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }

    input.addEventListener('focus', show);
    input.addEventListener('click', show);
    input.addEventListener('input', show);
    input.addEventListener('blur', close);
    menu.addEventListener('pointerdown', function (event) {
        // Keep the input focused until the button receives its click.
        if (event.target.closest('button')) event.preventDefault();
    });
    document.addEventListener('click', function (event) {
        if (event.target !== input && !menu.contains(event.target)) close();
    }, true);
    input.addEventListener('keydown', function (event) {
        if (event.isComposing) return;
        if (event.key === 'Tab') {
            close();
            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            show();
            if (menu.hidden) return;
            event.preventDefault();
            move(event.key === 'ArrowDown' ? 1 : -1);
        } else if (!menu.hidden && event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close();
        } else if (!menu.hidden && event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            menu.children[active].firstElementChild.click();
        }
    });

    function submitted() {
        close();
        save(input.value);
    }
    form.addEventListener('submit', submitted, true);
    // The filter dialog and history choices also submit through jQuery.
    $(form).on('submit.searchHistory', function (event) {
        if (!event.originalEvent) submitted();
    });
    $('#mysearch').on('hide.bs.collapse', close);
    if (typeof getSearchParam === 'function') save(getSearchParam('search'));
});
