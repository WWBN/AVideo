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
                <label><input type="checkbox" name="galleryRepeats"> <?php echo __('Show repeated videos'); ?></label>
            <?php } ?>
        </div>
    </div>
</div>
<script class="doNotSepareteTag">
    // Runs before the rows are drawn, so saved choices do not move the page when discovery.js starts.
    (function (script) {
        var root = script.closest('.galleryDiscovery'), home = script.previousElementSibling.dataset.home === '1', rules = [];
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
        // Hides repeated videos and the extra cards of personal rows. discovery.js calls it again on every change;
        // here it runs while the rows are parsed (observer callbacks run before the next paint), so the rows never shrink in view.
        window.galleryFilterRows = function (root, showRepeats, isFolded) {
            var seen = {}, phone = matchMedia('(max-width: 767px)').matches, tablet = matchMedia('(max-width: 991px)').matches;
            var featured = root.querySelector('.gallery-featured-wrap');
            // Deduplicate the first page only. Keep complete lists, playlists and category pages intact.
            // A folded showcase shows nothing: while parsing it is hidden only by galleryEarlyPrefs, not yet by [hidden].
            if (featured && !featured.hidden && !isFolded(featured)) {
                var current = featured.querySelector('.active .galleryLink') || featured.querySelector('.galleryLink');
                if (current) seen[current.getAttribute('videos_id')] = true;
            }
            root.querySelectorAll('[data-gallery-row]').forEach(function (row) {
                var personal = row.querySelector('.galleryPersonal');
                var initial = personal ? Math.min(Number(personal.dataset.limit), phone ? 2 : tablet ? 4 : Infinity) : Infinity;
                var limit = personal && personal.classList.contains('galleryAll') ? Infinity : initial;
                var folded = isFolded(row), visible = 0, unique = 0;
                var cards = row.querySelectorAll('.galleryGrid > .galleryVideo');
                cards.forEach(function (card) {
                    var link = card.querySelector('.aspectRatio16_9 a[videos_id]'), id = link && link.getAttribute('videos_id');
                    var repeated = id && !showRepeats && seen[id] && row.dataset.galleryRow !== 'ContinueWatching';
                    if (!repeated) unique++;
                    card.hidden = Boolean(repeated || visible >= limit);
                    if (!card.hidden) {
                        visible++;
                        if (id && !folded) seen[id] = true;
                    }
                });
                row.classList.toggle('galleryExhausted', !!cards.length && !visible && !folded);
                var more = row.querySelector('.galleryAllToggle');
                if (more) more.hidden = unique <= initial;
            });
        };
        if (!home) return;
        var showRepeats = false;
        try {
            showRepeats = localStorage.getItem('avideo.gallery.galleryRepeats') === '1';
        } catch (e) {
            // Same default as the options menu.
        }
        function savedFold(row) {
            var key = row.classList.contains('gallery-featured-wrap') ? 'highlights' : row.dataset.galleryRow;
            try {
                return localStorage.getItem('avideo.gallery.fold.' + key) === '1';
            } catch (e) {
                return false;
            }
        }
        var parsing = new MutationObserver(function () {
            window.galleryFilterRows(root, showRepeats, savedFold);
        });
        parsing.observe(root, {childList: true, subtree: true});
        document.addEventListener('DOMContentLoaded', function () {
            parsing.disconnect();
        });
    })(document.currentScript);
</script>
