<li class="nav-item" style="margin-right: 0px; " id="searchNavItem">
    <div class="navbar-header">

        <div class="navbar-header">
            <button type="button" class="visible-xs navbar-toggle btn btn-default navbar-btn faa-parent animated-hover" data-toggle="collapse" data-target="#mysearch" aria-controls="mysearch" aria-expanded="false" aria-label="<?php echo __('Search'); ?>" style="padding: 6px 12px;">
                <span class="fa fa-search faa-shake" aria-hidden="true"></span>
            </button>
        </div>
        <div class="input-group" id="mysearch">
            <form class="navbar-form form-inline input-group" role="search" id="searchForm" method="get" action="<?php echo $global['webSiteRootURL']; ?>">
                <?php if (class_exists('Layout')) { ?>
                    <span class="input-group-prepend">
                        <button type="button" id="filterButton"
                                class="btn btn-default navbar-btn dropdown-toggle"
                                aria-controls="searchFilterPanel" aria-label="<?php echo htmlspecialchars(__('Filters'), ENT_QUOTES, 'UTF-8'); ?>" aria-expanded="false">
                            <i class="fas fa-sliders-h" aria-hidden="true"></i>
                        </button>
                    </span>
                <?php } ?>
                <input class="form-control globalsearchfield" type="text" name="search" placeholder="<?php echo __("Search"); ?>" aria-label="<?php echo __('Search'); ?>" enterkeyhint="search" id="searchFormInput"
                       autocapitalize="off" autocorrect="off" spellcheck="false" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="searchHistoryMenu">
                <span class="input-group-append">
                    <button class="btn btn-default btn-outline-secondary border-right-0 border py-2 faa-parent animated-hover" type="submit" id="buttonSearch" aria-label="<?php echo __('Search'); ?>">
                        <i class="fas fa-search faa-shake notLoadingIcon" aria-hidden="true"></i>
                        <i class="fa-solid fa-sync fa-spin loadingIcon" aria-hidden="true"></i>
                        <i class="fa-solid fa-circle-exclamation fa-beat-fade text-danger notFoundIcon" aria-hidden="true"></i>
                    </button>
                </span>
                <?php
                echo getIncludeFileContent("{$global['systemRootPath']}view/include/navbarSearchDropdown.php", [], 'navbarSearchDropdown');
                ?>
                <ul id="searchHistoryMenu" class="panel panel-default" role="listbox" hidden
                    aria-label="<?php echo htmlspecialchars(__('Recent searches'), ENT_QUOTES, 'UTF-8'); ?>"
                    data-clear-label="<?php echo htmlspecialchars(__('Clear'), ENT_QUOTES, 'UTF-8'); ?>"></ul>
            </form>

        </div>

    </div>
</li>
<script src="<?php echo htmlspecialchars(getURL('view/js/searchHistory.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
    var searchTotalSelectedSearchIn = 0;
    var searchSelectedCategoryVal = '';
    var searchSelectedTagVal = '';
    var searchSelectedCategory = '';
    var searchSelectedTag = '';

    function updateSearchSelectedValues() {
        searchTotalSelectedSearchIn = $('#search-tab .form-check-input:checked').length;
        searchSelectedCategoryVal = $('#filter-tab .form-check-input:checked').val();
        searchSelectedTagVal = $('#filter-tags-tab .form-check-input:checked').val();
        searchSelectedCategory = $('#filter-tab .form-check-input:checked').closest('.form-check-label').text().trim();
        searchSelectedTag = $('#filter-tags-tab .form-check-input:checked').closest('.form-check-label').text().trim();
    }

    function normalizeSearchType(value) {
        return value === 'video' || value === 'audio' ? value : 'all';
    }

    function applySearchType(formData) {
        var type = normalizeSearchType(formData.get('searchType'));
        if (type === 'all') {
            formData.delete('searchType');
        } else {
            formData.set('searchType', type);
        }
    }

    function searchFilterIsDirty() {
        return $('#searchFilterPanel input').filter(function () {
            return this.checked !== this.defaultChecked;
        }).length > 0;
    }

    $(document).ready(function () {
        var $types = $('.searchHTMLsearchType input[name="searchType"]');
        var requestedTypes = new URLSearchParams(window.location.search).getAll('searchType');
        var selectedType = normalizeSearchType(requestedTypes.pop());
        // A restored choice is active, while Reset always returns to All.
        $types.each(function () {
            this.defaultChecked = this.value === 'all';
            this.checked = this.value === selectedType;
        }).on('change', function () {
            var selected = normalizeSearchType(this.value);
            $types.each(function () {
                this.checked = this.value === selected;
            });
            setSearchFilterIcon();
        }).on('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                if ($(this).closest('#searchOptionsMenu').length) {
                    searchOptionsButton();
                } else {
                    $('#searchForm').trigger('submit');
                }
            }
        });
        // The navbar also calls form.submit() directly, which skips submit listeners.
        var form = document.getElementById('searchForm');
        if (form) {
            form.addEventListener('formdata', function (event) {
                applySearchType(event.formData);
            });
        }
        $('#searchFilterPanel').on('change', 'input', setSearchFilterIcon);
        $('#searchFilterReset').on('click', function (event) {
            event.stopPropagation();
            // Keep the optional filter bar and saved filter choices in sync.
            $('#searchFilterPanel input, #searchOptionsMenu .form-check-input').each(function () {
                this.checked = this.defaultChecked;
                if (this.name && $(this).is('.form-check-input') && typeof Cookies !== 'undefined') {
                    Cookies.remove(this.name, {path: '/'});
                }
            });
            setSearchFilterIcon();
            var $first = $('#searchFilterPanel .tab-pane.active .form-check-input:enabled:visible').first();
            ($first.length ? $first : $('#searchFilterPanel .filterTabs .active a')).trigger('focus');
        });
        setSearchFilterIcon();
        $("#searchFormInput").val(getSearchParam("search"));
    });
    function setSearchFilterIcon() {
        updateSearchSelectedValues();
        // Filter bar below the navbar (plugin/Layout/searchOptions.php)
        var barActive = false;
        $('#searchOptionsMenu .dropdown').each(function() {
            var $inputs = $(this).find('.form-check-input');
            var $checked = $inputs.filter(':checked');
            var $label = $(this).find('.searchOptionLabel');
            var isRadio = $inputs.is('[type="radio"]');
            var changed = $inputs.filter(function() {
                return this.checked !== this.defaultChecked;
            }).length > 0;
            barActive = barActive || changed;
            $label.text(changed && isRadio ? $checked.closest('.form-check-label').text().trim() : $label.attr('data-default-label'));
            var isType = $inputs.is('[name="searchType"]');
            $(this).find('.searchOptionsChip .badge').text($checked.length).prop('hidden', isType ? !changed : isRadio);
            $(this).children('.searchOptionsChip').toggleClass('btn-primary', changed).toggleClass('btn-default', !changed);
        });
        $('#searchOptionsClear').prop('hidden', !barActive);
        var active = false;
        $('#searchFilterPanel .tab-pane').each(function() {
            var $inputs = $(this).find('.form-check-input');
            var count = $inputs.filter(':checked').length;
            var changed = $inputs.filter(function() {
                return this.checked !== this.defaultChecked;
            }).length > 0;
            active = active || changed;
            $('.filterTabs a[href="#' + this.id + '"] .filterTabCount')
                .text(count).prop('hidden', !changed || !count);
        });
        $('#filterButton').toggleClass('active', active);
        $('#searchFilterReset').prop('hidden', !searchFilterIsDirty());
    }

</script>
