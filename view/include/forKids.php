<link href="<?php echo getURL('view/css/colorfulText.css'); ?>" rel="stylesheet" type="text/css" />
<style>
.row-label {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
</style>
<?php
$checked = '';
if (!empty($_COOKIE['forKids'])) {
    $checked = 'checked';
}
?>
<!-- For Kids Toggle -->
<label for="forKids" class="row-label singleLineMenu hideIfCompressed" style="padding: 5px;">
    <?php
    echo createColorfulTextSpans(__('For Kids'));
    ?>
    <div class="material-switch" style="margin-right: 5px;">
        <input type="checkbox" value="1" id="forKids" <?php echo $checked; ?> onchange="toggleForKids();">
        <label for="forKids" class="label-success"></label>
    </div>
</label>

<div class="modal fade avideoAgeGate-modal" id="forKidsAgeGateModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <?php
            echo AgeVerification::getCardHTML(AgeVerification::CONTEXT_KIDS);
            ?>
        </div>
    </div>
</div>
<?php
echo AgeVerification::getAssetsHTML();
?>
<script>
    var forKidsMinimumAge = <?php echo intval(AgeVerification::KIDS_MODE_MINIMUM_AGE); ?>;

    function isValidYearOfBirth(yearOfBirth) {
        var currentYear = new Date().getFullYear();
        var enteredYear = parseInt(yearOfBirth, 10);
        // A valid number, within the last 120 years, not in the future, and old enough
        if (!isNaN(enteredYear) && enteredYear >= (currentYear - 120) && enteredYear <= currentYear) {
            return (currentYear - enteredYear) >= forKidsMinimumAge;
        }
        return false;
    }

    function setForKids(value) {
        modal.showPleaseWait();
        Cookies.set('forKids', value, {
            path: '/',
            expires: 365
        });
        location.reload();
    }

    function promptForYearOfBirth() {
        var $modal = $('#forKidsAgeGateModal');
        $modal.data('verified', false);
        if (window.avideoAgeGate) {
            window.avideoAgeGate.reset($modal.find('.avideoAgeGate-card'));
        }
        $modal.attr('aria-hidden', 'false').modal('show');
    }

    function toggleForKids() {
        var forKids = Cookies.get('forKids');
        if (forKids == 1) { // Only ask for the age when leaving "For Kids" mode
            if (!isValidYearOfBirth(Cookies.get('yearOfBirth'))) {
                promptForYearOfBirth();
            } else {
                setForKids(0);
            }
        } else {
            setForKids(1);
        }
    }

    $(document).ready(function() {
        var forKids = Cookies.get('forKids');
        $('#forKids').prop('checked', forKids == 1);

        var $modal = $('#forKidsAgeGateModal');
        $modal.appendTo('body');
        $modal.on('shown.bs.modal', function() {
            $modal.find('select, button').filter(':visible').first().trigger('focus');
        });
        $modal.on('hidden.bs.modal', function() {
            $modal.attr('aria-hidden', 'true');
            if (!$modal.data('verified')) {
                $('#forKids').prop('checked', Cookies.get('forKids') == 1); // canceled, revert the switch
            }
        });
        $modal.on('avideoAgeGate:cancel', '.avideoAgeGate-card', function() {
            $modal.modal('hide');
        });
        $modal.on('avideoAgeGate:verified', '.avideoAgeGate-card', function() {
            var date = $(this).data('birth-date');
            $modal.data('verified', true);
            // Session cookie (ends when the browser closes), as before
            Cookies.set('yearOfBirth', parseInt(date.year, 10), {
                path: '/'
            });
            $modal.modal('hide');
            setForKids(0);
        });
    });
</script>
