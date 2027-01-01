<?php
if (!class_exists('TagsHasVideos')) {
    return;
}
$timeLogName = TimeLogStart("SearchOptions");
$global['doNotSearch'] = 1;
$tags = TagsHasVideos::getAllWithVideo();
$global['doNotSearch'] = 0;

// The label is replaced by the selected value while the filter is in use, see setSearchFilterIcon()
$searchOptionsFilters = array(
    array('id' => 'searchFieldsNamesBelowNavbar-dropdown', 'icon' => 'fas fa-sliders-h', 'label' => __('Search in'), 'method' => 'getSearchOptionHTML'),
    array('id' => 'catNameBelowNavbar-dropdown', 'icon' => 'fas fa-list', 'label' => __('All Categories'), 'method' => 'getSearchCategoriesHTML'),
    array('id' => 'typeBelowNavbar-dropdown', 'icon' => 'fas fa-film', 'label' => __('Type'), 'method' => 'getSearchTypeHTML'),
);
if (!empty($tags)) {
    $searchOptionsFilters[] = array('id' => 'tagNameBelowNavbar-dropdown', 'icon' => 'fas fa-tags', 'label' => __('Tags'), 'method' => 'getSearchTagsHTML');
}
$searchOptionsFilters[] = array('id' => 'dateBelowNavbar-dropdown', 'icon' => 'far fa-calendar-alt', 'label' => __('Date within'), 'method' => 'getSearchDateHTML', 'right' => true);
$searchOptionsFilters[] = array('id' => 'viewsBelowNavbar-dropdown', 'icon' => 'fas fa-eye', 'label' => __('Views'), 'method' => 'getSearchViewsHTML', 'right' => true);
?>
<link href="<?php echo getURL('plugin/Layout/searchOptions.css'); ?>" rel="stylesheet" type="text/css" />
<div class="container searchOptionsBar" id="searchOptionsMenu" role="group" aria-label="<?php echo __('Filters'); ?>">
    <div class="searchOptionsChips">
        <?php
        foreach ($searchOptionsFilters as $searchOptionsFilter) {
        ?>
            <div class="dropdown">
                <button class="btn btn-default searchOptionsChip" type="button" data-toggle="dropdown" aria-expanded="false" id="<?php echo $searchOptionsFilter['id']; ?>">
                    <i class="<?php echo $searchOptionsFilter['icon']; ?>" aria-hidden="true"></i>
                    <span class="searchOptionLabel" data-default-label="<?php echo htmlspecialchars($searchOptionsFilter['label'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($searchOptionsFilter['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="badge" hidden></span>
                    <i class="fas fa-chevron-down searchOptionsChevron" aria-hidden="true"></i>
                </button>
                <div class="dropdown-menu searchFilterPanel searchOptionsPanel <?php echo empty($searchOptionsFilter['right']) ? '' : 'dropdown-menu-right'; ?>" role="group" aria-labelledby="<?php echo $searchOptionsFilter['id']; ?>">
                    <?php
                    call_user_func(array('Layout', $searchOptionsFilter['method']));
                    TimeLogEnd($timeLogName, __LINE__);
                    ?>
                </div>
            </div>
        <?php
        }
        ?>
    </div>
    <button class="btn btn-default searchOptionsChip searchOptionsAction" type="button" id="searchOptionsClear" onclick="searchOptionsClear();" title="<?php echo __('Clear filters'); ?>" aria-label="<?php echo __('Clear filters'); ?>" hidden>
        <i class="fas fa-times" aria-hidden="true"></i>
    </button>
    <button class="btn btn-primary searchOptionsChip searchOptionsAction" type="button" id="searchOptionsButton" onclick="searchOptionsButton();" title="<?php echo __('Search'); ?>" aria-label="<?php echo __('Search'); ?>">
        <i class="fas fa-search" aria-hidden="true"></i>
    </button>
</div>
<script>
    function searchOptionsButton() {
        var keyword = $('#searchFormInput').val();
        if (searchTotalSelectedSearchIn != 0 && empty(keyword)) {
            swal({
                title: <?php echo json_encode(__('Search')); ?>,
                content: {
                    element: 'input',
                    attributes: {
                        type: 'search',
                        'aria-label': <?php echo json_encode(__('Search')); ?>
                    }
                },
                buttons: [<?php echo json_encode(__('Cancel')); ?>, <?php echo json_encode(__('Search')); ?>]
            }).then(function(userInput) {
                if (userInput === null) {
                    return;
                }
                userInput = String(userInput).trim();
                if (!userInput) {
                    avideoToastInfo(<?php echo json_encode(__('Keyword required')); ?>);
                    return;
                }
                $('#searchFormInput').val(userInput);
                $('#searchForm').trigger('submit');
            });
            return;
        }

        $('#searchForm').trigger('submit');
    }

    // Resets this bar and the navbar filter panel, which mirror each other
    function searchOptionsClear() {
        $('.searchHTML .form-check-input').each(function() {
            this.checked = this.defaultChecked;
            Cookies.remove(this.name, {path: '/'});
        });
        setSearchFilterIcon();
        $('#searchOptionsButton').trigger('focus');
    }

    $(document).ready(function() {
        $(document).on('click', '#searchOptionsMenu .dropdown-menu', function(e) {
            e.stopPropagation();
            // A mouse/touch choice of a single-option filter closes its panel; arrow keys keep it open.
            var isPointer = e.originalEvent && e.originalEvent.detail > 0;
            if (isPointer && $(e.target).closest('.form-check-label').find('input[type="radio"]').length) {
                var $dropdown = $(this).parent();
                setTimeout(function() {
                    if ($dropdown.hasClass('open')) {
                        $dropdown.children('[data-toggle="dropdown"]').dropdown('toggle');
                    }
                }, 120);
            }
        });
        // Bootstrap ignores Esc typed inside inputs
        $('#searchOptionsMenu').on('keydown', '.dropdown-menu', function(e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                $(this).parent().children('[data-toggle="dropdown"]').dropdown('toggle').trigger('focus');
            }
        });
    });
</script>
