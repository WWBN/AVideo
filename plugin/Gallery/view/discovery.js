// Share card behavior across catalog views. Only Gallery has a discovery toolbar.
$(function () {
    const root = document.querySelector('.galleryCards');
    const bar = root?.querySelector('.galleryToolbar');
    if (!root || root.dataset.cardsReady) return;
    root.dataset.cardsReady = '1';
    const labels = bar?.dataset || {};
    if (bar) document.querySelector('button#buttonMyNavbar')?.setAttribute('aria-label', labels.options);
    const home = labels.home === '1';
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const storage = 'avideo.gallery.';
    function preference(name, fallback) {
        try {
            return localStorage.getItem(storage + name) ?? fallback;
        } catch {
            return fallback;
        }
    }
    function save(name, value) {
        try {
            localStorage.setItem(storage + name, value);
        } catch {
            // Private browsing can disable persistence. Controls still work for this page.
        }
    }
    const options = bar?.querySelector('.galleryOptions');
    // Dark Bootswatch themes can mute all body text, including card titles.
    function themeColors() {
        function ink(background) {
            const rgb = background.match(/[\d.]+/g).map(Number);
            return rgb[0] * .299 + rgb[1] * .587 + rgb[2] * .114 < 133 ? '#f3f5fa' : '#181c25';
        }
        const menu = getComputedStyle(options?.querySelector('.dropdown-menu') || root.querySelector('.videoButtonOptions') || document.body);
        const backdrop = getComputedStyle(document.body).backgroundColor;
        const foreground = ink(backdrop);
        root.style.setProperty('--gallery-fg', foreground);
        if (bar) {
            document.body.style.setProperty('--gallery-active-bg', foreground);
            document.body.style.setProperty('--gallery-active-fg', backdrop);
        }
        root.style.setProperty('--gallery-menu', ink(menu.backgroundColor));
    }
    themeColors();
    document.addEventListener('load', event => {
        if (['customCSS', 'darkThemeCSS'].includes(event.target.id)) themeColors();
    }, true);
    window.addEventListener('load', themeColors);
    // The card menu comes before its button and holds links, buttons and summaries instead of Bootstrap's
    // li > a, so Bootstrap's arrow keys do nothing and Tab skips it. Move the focus into it from the keyboard.
    let pointerOpen = false;
    root.addEventListener('pointerdown', () => { pointerOpen = true; }, true);
    root.addEventListener('keydown', () => { pointerOpen = false; }, true);
    function menuItems(menu) {
        return Array.from(menu?.querySelectorAll('a[href], button:not([disabled]), summary') || [])
            .filter(item => item.getClientRects().length &&
                !(item.matches('summary') ? item.parentElement.parentElement : item.parentElement).closest('details:not([open])'));
    }
    $(root).on('keydown', '.galeryDetailsContent > .dropdown.open', function (event) {
        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
        const items = menuItems(this.querySelector('.videoButtonOptions'));
        if (!items.length) return;
        event.preventDefault();
        event.stopPropagation();
        const index = items.indexOf(document.activeElement);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : index + (event.key === 'ArrowDown' ? 1 : -1);
        items[(next + items.length) % items.length].focus();
    });
    $(root).on('focusout', '.galeryDetailsContent > .dropdown.open', function (event) {
        if (event.relatedTarget && !this.contains(event.relatedTarget)) $(this).children('.dropdown-toggle').dropdown('toggle');
    });
    $(root).on('shown.bs.dropdown', '.galeryDetailsContent > .dropdown', function () {
        const menu = this.querySelector('.videoButtonOptions');
        if (!menu) return;
        if (!pointerOpen) requestAnimationFrame(() => menuItems(menu)[0]?.focus());
        const rect = this.getBoundingClientRect();
        const above = rect.top - (document.querySelector('#mainNavBar')?.offsetHeight || 0) - 14;
        const below = innerHeight - rect.bottom - 14;
        const upward = below < 300 && above > below;
        this.classList.toggle('galleryUp', upward);
        menu.style.maxHeight = Math.max(96, upward ? above : below) + 'px';
        menu.style.right = Math.min(0, rect.right - menu.offsetWidth - 10) + 'px';
    });
    const dates = options?.querySelectorAll('[name=galleryDates]') || [];
    function formatDates(container) {
        const format = Array.from(dates).find(input => input.checked)?.value || preference('galleryDates', 'relative');
        container.querySelectorAll('time.galleryDate').forEach(date => {
            if (['relative', 'date', 'exact', 'site'].includes(format) && date.textContent !== date.dataset[format]) date.textContent = date.dataset[format];
        });
    }
    function enhanceCard(card) {
        if (card.dataset.enhanced) return;
        card.dataset.enhanced = '1';
        const details = card.querySelector('.galeryDetailsContent');
        const thumb = card.querySelector('.aspectRatio16_9 a[videos_id]');
        const title = card.querySelector('.thumbsImageContainer > .title');
        if (thumb && title && details) {
            const link = thumb.cloneNode(false);
            link.removeAttribute('id');
            link.classList.add('galleryCardTitle');
            link.append(title);
            details.prepend(link);
        }
        const img = card.querySelector('img.thumbsJPG');
        if (img) {
            const ready = () => {
                if (img.complete && img.naturalWidth > 1 && !img.classList.contains('lazy')) card.classList.add('galleryLoaded');
            };
            img.addEventListener('load', ready);
            ready();
        }
        const download = details?.querySelector('.galleryDownload');
        const menu = details?.querySelector('.videoButtonOptions');
        if (download && menu) {
            // Bootstrap closes nested dropdowns. Keep the original links, titles and format labels.
            const group = document.createElement('details');
            group.className = 'galleryFormats';
            const summary = document.createElement('summary');
            summary.append(...download.querySelector('button').childNodes);
            const links = download.querySelector('ul');
            links.className = 'list-unstyled';
            group.append(summary, links);
            menu.append(group);
            download.remove();
            summary.addEventListener('click', event => event.stopPropagation());
        }
    }
    function initCards(container) {
        container.querySelectorAll('.galleryVideo').forEach(enhanceCard);
        formatDates(container);
    }
    let refresh;
    new MutationObserver(records => {
        const additions = records.flatMap(record => Array.from(record.addedNodes))
            .filter(node => node.nodeType === 1 && (node.matches('.galleryGrid,.galleryVideo,.galleryTitle') ||
                node.querySelector('.galleryGrid,.galleryVideo,.galleryTitle')));
        if (!additions.length) return;
        cancelAnimationFrame(refresh);
        refresh = requestAnimationFrame(() => {
            initCards(root);
            if (!bar) return;
            root.querySelectorAll('.galleryTitle').forEach(section);
            filterRows();
        });
    }).observe(root, {childList: true, subtree: true});
    if (!bar) {
        initCards(root);
        return;
    }
    function button(label, icon, compact = false) {
        const control = document.createElement('button');
        control.type = 'button';
        control.className = 'galleryControl';
        control.setAttribute('aria-label', label);
        const glyph = document.createElement('i');
        glyph.className = 'fas fa-' + icon;
        glyph.setAttribute('aria-hidden', 'true');
        control.append(glyph);
        if (!compact) control.append(document.createTextNode(label));
        return control;
    }
    function fold(parent, key, onChange) {
        const toggle = button(labels.collapse, 'chevron-up', true);
        toggle.classList.add('galleryFold');
        parent.append(toggle);
        function update(open, userAction = false) {
            toggle.setAttribute('aria-label', open ? labels.collapse : labels.expand);
            toggle.setAttribute('aria-expanded', String(open));
            onChange(open, userAction);
        }
        toggle.onclick = () => {
            const open = toggle.getAttribute('aria-expanded') === 'false';
            save('fold.' + key, open ? '0' : '1');
            update(open, true);
            if (open && typeof lazyImage === 'function') lazyImage();
        };
        update(preference('fold.' + key, '0') !== '1');
    }

    const live = root.querySelector('#BigVideoLive');
    const featured = root.querySelector('.gallery-featured-wrap');
    const sources = bar.querySelector('.gallerySources');
    const carousel = $(featured).find('#bigVideoCarousel.carousel');
    const merged = live && featured && labels.combine === '1';
    let showingLive = !!live;
    let expanded = true;
    function updateShowcase() {
        const available = live && live.style.display !== 'none';
        const showLive = expanded && available && (!merged || showingLive);
        const showVideos = expanded && (!merged || !showLive);
        if (live) {
            const wasVisible = !live.hidden;
            live.hidden = !showLive;
            const frame = live.querySelector('iframe');
            if (wasVisible !== Boolean(showLive) && frame.contentDocument && frame.contentWindow.player) {
                frame.contentWindow.postMessage({type: showLive ? 'playPlayer' : 'pausePlayer'}, location.origin);
            }
            sources.querySelector('.gallerySourceLive')?.setAttribute('aria-pressed', String(!!showLive));
        }
        if (featured) {
            featured.hidden = !showVideos;
            sources.querySelector('.gallerySourceFeatured')?.setAttribute('aria-pressed', String(showVideos));
            if (carousel.length && $.fn.carousel) {
                carousel.carousel(showVideos && !motion.matches ? 'cycle' : 'pause');
            }
        }
    }
    if (live || featured) {
        function source(label, icon, isLive) {
            const tab = button(label, icon);
            tab.classList.add(isLive ? 'gallerySourceLive' : 'gallerySourceFeatured');
            tab.onclick = () => {
                showingLive = isLive;
                if (!expanded) sources.querySelector('.galleryFold').click();
                else updateShowcase();
                if (typeof lazyImage === 'function') lazyImage();
            };
            if (!merged && live && featured) {
                tab.onclick = () => {
                    if (!expanded) sources.querySelector('.galleryFold').click();
                    (isLive ? live : featured).scrollIntoView({behavior: motion.matches ? 'instant' : 'smooth', block: 'center'});
                };
            }
            sources.append(tab);
        }
        if (live) {
            source(labels.live, 'circle-play', true);
            const frame = live.querySelector('iframe');
            const syncFrame = () => {
                const doc = frame.contentDocument;
                if (!doc || doc.URL === 'about:blank') return;
                const video = doc.querySelector('video');
                if (doc.title && !live.querySelector('.galleryLiveTitle').textContent) {
                    live.querySelector('.galleryLiveTitle').textContent = doc.title;
                }
                if (video?.poster) live.style.setProperty('--gallery-poster', 'url(' + JSON.stringify(video.poster) + ')');
                doc.addEventListener('keydown', event => {
                    if (event.key === 'Escape' && live.classList.contains('fullscreen')) BigVideoLiveFullscreen(false);
                });
                if (video) {
                    const ready = () => live.classList.add('galleryLiveReady');
                    if (video.readyState >= 2) ready();
                    else video.addEventListener('loadeddata', ready, {once: true});
                }
                if (live.hidden && frame.contentWindow.player) {
                    frame.contentWindow.postMessage({type: 'pausePlayer'}, location.origin);
                }
            };
            frame.addEventListener('load', syncFrame);
            syncFrame();
            new MutationObserver(() => {
                const wasHidden = featured?.hidden;
                updateShowcase();
                // When the live ends the featured videos take its place, so their active video stops counting as new in the rows.
                if (featured && featured.hidden !== wasHidden) filterRows();
            }).observe(live, {attributes: true, attributeFilter: ['style']});
        }
        if (featured) source(labels.featured, 'star', false);
        fold(sources, 'highlights', open => {
            expanded = open;
            updateShowcase();
        });
        motion.addEventListener('change', updateShowcase);
    }

    const repeats = options.querySelector('[name=galleryRepeats]');
    options.querySelector('.dropdown-menu').addEventListener('click', event => event.stopPropagation());
    // displayOptions.php has already applied the repeat preference before the first paint.
    options.querySelectorAll('input[type=radio]').forEach(input => {
        if (input.value === preference(input.name, '')) input.checked = true;
    });
    function density() {
        root.classList.toggle('galleryCompact', options.querySelector('[name=galleryDensity]:checked').value === 'compact');
    }
    density();
    options.onchange = event => {
        const input = event.target;
        save(input.name, input.type === 'checkbox' ? Number(input.checked) : input.value);
        if (input === repeats) {
            // An explicit global choice supersedes any temporary, per-section reveals.
            root.querySelectorAll('.galleryRepeatNotice button[aria-expanded=true]').forEach(button => button.setAttribute('aria-expanded', 'false'));
            filterRows();
        } else {
            density();
            formatDates(root);
        }
    };

    initCards(root);
    const phone = matchMedia('(max-width: 767px)');
    const tablet = matchMedia('(max-width: 991px)');
    function filterRows(repeatRow) {
        // Defined by displayOptions.php, which already ran it while the rows were parsed.
        if (!home || typeof window.galleryFilterRows !== 'function') return;
        const revealed = window.galleryFilterRows(root, repeats.checked, row => row.classList.contains('galleryFolded'), repeatRow);
        if (revealed && typeof lazyImage === 'function') lazyImage();
    }
    if (home) root.addEventListener('click', event => {
        const toggle = event.target.closest('.galleryRepeatNotice button');
        if (!toggle) return;
        toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') !== 'true'));
        filterRows(toggle.closest('[data-gallery-row]'));
    });

    function section(heading) {
        if (heading.dataset.enhanced) return;
        const row = heading.parentElement;
        const shorts = heading.nextElementSibling?.id === 'Shorts';
        const link = heading.querySelector('a[href]');
        const personal = row.querySelector(':scope > .galleryPersonal');
        const key = shorts ? 'shorts' : row.dataset.galleryRow || link?.pathname;
        if (row.classList.contains('mainArea') && !shorts) return;
        if (!key || (!shorts && !row.querySelector('.galleryGrid'))) return;
        heading.dataset.enhanced = '1';
        const actions = document.createElement('span');
        actions.className = 'gallerySectionActions';
        heading.append(actions);
        if (home && link && link.getAttribute('href') !== '#') {
            const more = document.createElement('a');
            more.href = link.href;
            more.className = 'galleryMore';
            more.textContent = labels.viewAll;
            actions.append(more);
        } else if (personal || shorts) {
            const more = button(labels.viewAll, 'chevron-right');
            more.classList.add('galleryAllToggle');
            more.onclick = () => {
                if (shorts) {
                    document.querySelector('#Shorts .carousel-cell-content')?.click();
                    return;
                }
                // View all on an exhausted personal row also reveals its repeats, locally.
                const exhausted = row.classList.contains('galleryExhausted');
                if (exhausted) row.querySelector('.galleryRepeatNotice button').setAttribute('aria-expanded', 'true');
                const all = personal.classList.toggle('galleryAll');
                more.textContent = all ? labels.less : labels.viewAll;
                more.setAttribute('aria-expanded', String(all));
                filterRows(exhausted ? row : null);
            };
            actions.append(more);
        }
        if (home) fold(actions, key, (open, userAction) => {
            (shorts ? heading : row).classList.toggle('galleryFolded', !open);
            const more = actions.querySelector('.galleryAllToggle');
            if (more) more.disabled = !open;
            if (shorts && open && $('#Shorts').hasClass('flickity-enabled')) $('#Shorts').flickity('resize');
            // Initial and dynamically appended headings share one filter pass after all folds are set.
            if (userAction) filterRows();
        });
    }
    root.querySelectorAll('.galleryTitle').forEach(section);
    filterRows();
    // On a narrow screen the current listing can start outside the chip strip; scroll the strip, not the page.
    const chips = root.querySelector('.galleryChips');
    const currentChip = chips?.querySelector('[aria-current=page]');
    if (currentChip && chips.scrollWidth > chips.clientWidth) {
        const offset = currentChip.getBoundingClientRect().left - chips.getBoundingClientRect().left;
        chips.scrollLeft += offset - (chips.clientWidth - currentChip.offsetWidth) / 2;
    }
    // displayOptions.php applied the saved folds early; the classes above now hold them.
    document.getElementById('galleryEarlyPrefs')?.remove();
    sources.addEventListener('click', () => filterRows());
    // Re-filter only after a slide the viewer chose: the automatic cycle would move the cards below every few seconds.
    let slideInput = 0, chosenSlide = false;
    ['pointerdown', 'keydown'].forEach(type => featured?.addEventListener(type, () => { slideInput = performance.now(); }, true));
    carousel.on('slide.bs.carousel', () => { chosenSlide = performance.now() - slideInput < 1000; });
    carousel.on('slid.bs.carousel', () => {
        if (chosenSlide) filterRows();
    });
    phone.addEventListener('change', () => filterRows());
    tablet.addEventListener('change', () => filterRows());



    // The Layout plugin owns this carousel. Use its existing Flickity instance and category URLs.
    const strip = document.querySelector('body > .HorizontalFlickity');
    if (strip && strip.querySelector('a[href*="/cat/"]') && $.fn.flickity) {
        const $strip = $(strip);
        strip.classList.add('galleryCategories');
        const all = document.createElement('div');
        all.className = 'carousel-cell';
        const link = document.createElement('a');
        link.className = 'btn ' + (home ? 'btn-primary' : 'btn-default');
        link.href = labels.homeUrl;
        link.textContent = labels.all;
        all.append(link);
        // The Layout script selects its active cell by index right after it starts Flickity.
        const select = () => $strip.flickity('selectCell', strip.querySelector('.carousel-cell:has(.btn-primary)') || all, false, true);
        if ($strip.hasClass('flickity-enabled')) {
            $strip.flickity('prepend', [all]);
            select();
        } else {
            // Before Flickity starts, a plain DOM cell avoids a second layout pass.
            strip.prepend(all);
            $strip.one('ready.flickity', () => setTimeout(select));
        }
    }

    // Remember this visit only. A late player or Shorts resize can move the original row.
    function rememberPosition(event) {
        if (!event.target.closest('a[href]') || (history.state && typeof history.state !== 'object')) return;
        const section = event.target.closest('[data-gallery-row]');
        const position = {y: scrollY, row: section?.dataset.galleryRow, top: section?.getBoundingClientRect().top};
        if (home && !repeats.checked) {
            position.repeatRows = Array.from(root.querySelectorAll('.galleryRepeatNotice button[aria-expanded=true]'),
                button => button.closest('[data-gallery-row]').dataset.galleryRow);
        }
        history.replaceState({...history.state, galleryPosition: position}, '');
    }
    root.addEventListener('click', rememberPosition, true);
    function restorePosition(event) {
        const position = history.state?.galleryPosition;
        if (!position || (!event.persisted && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward')) return;
        const section = Array.from(root.querySelectorAll('[data-gallery-row]')).find(node => node.dataset.galleryRow === position.row);
        let cancelled = false;
        const stop = () => { cancelled = true; };
        const inputs = ['wheel', 'touchstart', 'pointerdown', 'keydown'];
        inputs.forEach(type => window.addEventListener(type, stop, {once: true}));
        function restore() {
            if (cancelled) return;
            const y = section ? scrollY + section.getBoundingClientRect().top - position.top : position.y;
            if (Math.abs(scrollY - y) > 1) window.scrollTo(0, y);
        }
        requestAnimationFrame(restore);
        const observer = new ResizeObserver(restore);
        observer.observe(root);
        setTimeout(() => {
            observer.disconnect();
            inputs.forEach(type => window.removeEventListener(type, stop));
        }, 2400);
    }
    window.addEventListener('pageshow', restorePosition);
    if (document.readyState === 'complete') restorePosition({persisted: false});
});
