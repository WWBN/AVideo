<?php
global $advancedCustom;
?>
<div class="galleryToolbar" data-home="<?php echo (int) $galleryHome; ?>"
     data-combine="<?php echo (int) !empty($obj->combineHighlights); ?>"
     data-view-all="<?php echo xss_esc(__('View all')); ?>"
     data-less="<?php echo xss_esc(__('Show Less')); ?>"
     data-collapse="<?php echo xss_esc(__('Collapse')); ?>"
     data-expand="<?php echo xss_esc(__('Expand')); ?>"
     data-featured="<?php echo xss_esc(__('Featured')); ?>"
     data-options="<?php echo xss_esc(__('Options')); ?>"
     data-live="<?php echo xss_esc(__('Now playing')); ?>"
     data-all="<?php echo xss_esc(__('All')); ?>"
     data-home-url="<?php echo xss_esc(getHomePageURL()); ?>">
    <?php if (empty($_REQUEST['catName']) && empty($_GET['showOnly']) && empty($global['galleryCategoryHeadingShown'])) { ?>
        <h1 class="galleryPageTitle"><?php echo htmlspecialchars(getSearchVar() !== '' ? __('Search') . ' · ' . getSearchVar() : __('Explore'), ENT_QUOTES, 'UTF-8'); ?></h1>
    <?php } ?>
    <div class="gallerySources"></div>
    <div class="dropdown galleryOptions">
        <button class="btn btn-default dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="<?php echo __('Display options'); ?>">
            <i class="fas fa-sliders" aria-hidden="true"></i> <span><?php echo __('Display options'); ?></span>
        </button>
        <div class="dropdown-menu dropdown-menu-right">
            <fieldset>
                <legend><?php echo __('Grid'); ?></legend>
                <label><input type="radio" name="galleryDensity" value="comfortable" checked> <?php echo __('Comfortable'); ?></label>
                <label><input type="radio" name="galleryDensity" value="compact"> <?php echo __('Compact'); ?></label>
            </fieldset>
            <?php if (!empty($advancedCustom->showCreationTimeOnVideoItem)) { ?>
                <fieldset>
                    <legend><?php echo __('Date format'); ?></legend>
                    <label><input type="radio" name="galleryDates" value="relative" checked> <?php echo __('Relative time'); ?></label>
                    <label><input type="radio" name="galleryDates" value="date"> <?php echo __('Date'); ?></label>
                    <label><input type="radio" name="galleryDates" value="exact"> <?php echo __('Date and time'); ?></label>
                    <label><input type="radio" name="galleryDates" value="site"> <?php echo __('Site default'); ?></label>
                </fieldset>
            <?php } ?>
            <?php if ($galleryHome) { ?>
                <label><input type="checkbox" name="galleryRepeats" checked autocomplete="off"> <?php echo __('Show repeated videos'); ?></label>
                <template class="galleryRepeatTemplate">
                    <div class="galleryRepeatNotice">
                        <span><i class="fas fa-info-circle" aria-hidden="true"></i> <?php echo xss_esc(__('All videos in this section are already displayed above.')); ?></span>
                        <button type="button" class="btn btn-link" aria-expanded="false">
                            <span><?php echo xss_esc(__('Show repeated videos')); ?></span>
                            <span><?php echo xss_esc(__('Hide repeated videos')); ?></span>
                        </button>
                    </div>
                </template>
            <?php } ?>
        </div>
    </div>
</div>
<script class="doNotSepareteTag">
    // Runs before the rows are drawn, so saved choices do not move the page when discovery.js starts.
    (function (script) {
        var root = script.closest('.galleryDiscovery'), bar = script.previousElementSibling, home = bar.dataset.home === '1', rules = [];
        if (!root) return;
        function quote(value) {
            return '"' + value.replace(/["\\]/g, '\\$&') + '"';
        }
        try {
            if (localStorage.getItem('avideo.gallery.galleryDensity') === 'compact') root.classList.add('galleryCompact');
            for (var i = 0; home && i < localStorage.length; i++) {
                var name = localStorage.key(i), key = name.slice(20);
                if (name.indexOf('avideo.gallery.fold.') !== 0 || localStorage.getItem(name) !== '1') continue;
                if (key === 'highlights') rules.push('.galleryDiscovery #BigVideoLive', '.galleryDiscovery .gallery-featured-wrap');
                else if (key === 'shorts') rules.push('.galleryDiscovery #Shorts');
                else if (key.charAt(0) === '/') rules.push('.galleryDiscovery .clear:has(>h3.galleryTitle a[href$=' + quote(key) + '])>:not(.galleryTitle)');
                else rules.push('.galleryDiscovery [data-gallery-row=' + quote(key) + ']>:not(.galleryTitle)');
            }
        } catch (e) {
            // Private browsing can block storage; discovery.js keeps the defaults.
        }
        if (rules.length) {
            // Removed by discovery.js once its own classes hold the same state.
            var style = document.createElement('style');
            style.id = 'galleryEarlyPrefs';
            style.textContent = rules.map(function (rule) { return rule + '{display:none!important}'; }).join('');
            document.head.append(style);
        }
        if (!home) return;
        var repeats = bar.querySelector('[name=galleryRepeats]');
        var template = bar.querySelector('.galleryRepeatTemplate');
        try {
            repeats.checked = localStorage.getItem('avideo.gallery.galleryRepeats') !== '0';
        } catch (e) {
            // Keep the checked HTML default when storage is unavailable.
        }

        // Restore local choices only when returning to this history entry, never on a fresh visit.
        var position = window.history?.state?.galleryPosition;
        var restored = !repeats.checked && Array.isArray(position?.repeatRows) &&
            performance.getEntriesByType('navigation')[0]?.type === 'back_forward' ? position.repeatRows : [];

        // Both passes use the same checkbox. Only cards displayed above claim an ID.
        var wasFiltering = false, fullyRepeated = new WeakSet();
        window.galleryFilterRows = function (root, showRepeats, isFolded, repeatRow) {
            // After a resize the row may also contain unique cards. A full pass then
            // accounts for any changes to the personal row limit and the sections below.
            if (!fullyRepeated.has(repeatRow)) repeatRow = null;
            var seen = new Set(), revealed = false;
            var phone = matchMedia('(max-width: 767px)').matches, tablet = matchMedia('(max-width: 991px)').matches;
            var featured = !showRepeats && !repeatRow && root.querySelector('.gallery-featured-wrap');
            // The saved fold already applies via galleryEarlyPrefs before the showcase gets [hidden].
            if (featured && !featured.hidden && !isFolded(featured)) {
                var current = featured.querySelector('.active .galleryLink') || featured.querySelector('.galleryLink');
                if (current) seen.add(current.getAttribute('videos_id'));
            }
            // A local toggle only affects an entirely repeated row. Do not rescan the catalog
            // or pick up a new automatic carousel slide when the viewer uses it.
            var rows = repeatRow ? [repeatRow] : root.querySelectorAll('[data-gallery-row]');
            rows.forEach(function (row) {
                var personal = row.querySelector(':scope > .galleryPersonal');
                if (showRepeats && !wasFiltering && !personal) return;
                var initial = personal ? Math.min(Number(personal.dataset.limit), phone ? 2 : tablet ? 4 : Infinity) : Infinity;
                var limit = personal && personal.classList.contains('galleryAll') ? Infinity : initial;
                var cards = row.querySelectorAll('.galleryGrid > .galleryVideo');
                var folded = isFolded(row), visible = 0, eligible = 0;
                var ids = showRepeats || repeatRow ? [] : Array.from(cards, function (card) {
                    var link = card.querySelector('.aspectRatio16_9 a[videos_id]');
                    return link && link.getAttribute('videos_id');
                });
                var duplicates = row.dataset.galleryRow === 'ContinueWatching' ? [] : ids.map(function (id) {
                    return !!id && seen.has(id);
                });
                var exhausted = !!repeatRow || (duplicates.length > 0 && duplicates.every(Boolean));
                var notice = row.querySelector(':scope > .galleryRepeatNotice');
                var restore = !notice && cards.length && restored.includes(row.dataset.galleryRow);
                if (restore || (!notice && exhausted && !folded)) {
                    notice = template.content.firstElementChild.cloneNode(true);
                    if (restore) notice.querySelector('button').setAttribute('aria-expanded', 'true');
                    row.insertBefore(notice, row.querySelector(':scope > :not(.galleryTitle)'));
                }
                // The button belongs to this row for the lifetime of the page, including folds and resizes.
                var local = notice && notice.querySelector('button').getAttribute('aria-expanded') === 'true' &&
                    (exhausted || duplicates.some(Boolean));
                if (notice) {
                    if (exhausted) fullyRepeated.add(row);
                    else fullyRepeated.delete(row);
                    var hideNotice = folded || (!exhausted && !local);
                    if (notice.hidden !== hideNotice) notice.hidden = hideNotice;
                }
                row.classList.toggle('galleryExhausted', exhausted && !folded && !local);
                cards.forEach(function (card, index) {
                    var skip = !local && (exhausted || duplicates[index]);
                    if (!skip) eligible++;
                    var hidden = !!skip || visible >= limit;
                    if (card.hidden !== hidden) {
                        card.hidden = hidden;
                        if (!hidden && !folded) revealed = true;
                    }
                    if (!hidden) {
                        visible++;
                        if (!folded && ids[index]) seen.add(ids[index]);
                    }
                });
                var more = personal && row.querySelector('.galleryAllToggle');
                if (more) {
                    more.hidden = (exhausted ? cards.length : eligible) <= initial;
                    if (exhausted && !local && personal.classList.contains('galleryAll')) {
                        personal.classList.remove('galleryAll');
                        more.textContent = bar.dataset.viewAll;
                        more.setAttribute('aria-expanded', 'false');
                    }
                }
            });
            if (showRepeats && wasFiltering) restored = [];
            wasFiltering = !showRepeats;
            return revealed;
        };
        function savedFold(row) {
            var key = row.classList.contains('gallery-featured-wrap') ? 'highlights' : row.dataset.galleryRow;
            try {
                return localStorage.getItem('avideo.gallery.fold.' + key) === '1';
            } catch (e) {
                return false;
            }
        }
        var parsing = new MutationObserver(function () {
            window.galleryFilterRows(root, repeats.checked, savedFold);
            // Discard only the notices inserted synchronously by this pass.
            parsing.takeRecords();
        });
        parsing.observe(root, {childList: true, subtree: true});
        document.addEventListener('DOMContentLoaded', function () {
            parsing.disconnect();
        });
    })(document.currentScript);
</script>
