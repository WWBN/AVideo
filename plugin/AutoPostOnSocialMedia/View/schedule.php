<?php
if (!class_exists('AVideoEditor') || !User::isAdmin()) {
    exit;
}
$savedHours = array();
$commands = Scheduler_commands::getAllFromType(AutoPostOnSocialMedia::$scheduleType);
foreach (is_array($commands) ? $commands : array() as $command) {
    $savedHours[$command['repeat_day_of_week']][] = $command['repeat_hour'];
}
// the position is the day of week of the cron
$weekdays = array(__('Sunday'), __('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday'));
AVideoEditor::printAssets();
?>
<p class="help-block"><?php echo __('Choose when the site posts one of its videos on the social media.'); ?></p>
<form id="autoPostForm" class="content-editor-days">
    <?php foreach ($weekdays as $weekday => $name) { ?>
        <fieldset class="content-editor-section">
            <legend>
                <input type="checkbox" class="autoPostDay" id="autoPostDay<?php echo $weekday; ?>">
                <label for="autoPostDay<?php echo $weekday; ?>"><?php echo $name; ?></label>
            </legend>
            <div>
                <?php for ($hour = 0; $hour < 24; $hour++) { ?>
                    <label><input type="checkbox" name="checkedItems[]" value="<?php echo "{$weekday}_{$hour}"; ?>" <?php echo in_array($hour, $savedHours[$weekday] ?? array()) ? 'checked' : ''; ?>> <?php printf('%02d:00', $hour); ?></label>
                <?php } ?>
            </div>
        </fieldset>
    <?php } ?>
</form>
<script type="text/javascript">
    $(function () {
        var $form = $('#autoPostForm');

        function getHours(day) {
            return $(day).closest('fieldset').find('[name="checkedItems[]"]');
        }

        function updateDays() {
            $form.find('.autoPostDay').each(function () {
                var $hours = getHours(this);
                var checked = $hours.filter(':checked').length;
                this.checked = checked === $hours.length;
                this.indeterminate = checked > 0 && !this.checked;
            });
        }

        $form.on('change', '.autoPostDay', function () {
            getHours(this).prop('checked', this.checked);
        }).on('change', updateDays);
        $('#autoPostAll').on('click', function () {
            var $hours = $form.find('[name="checkedItems[]"]');
            $hours.prop('checked', $hours.not(':checked').length > 0);
            updateDays();
        });
        $('#autoPostSave').on('click', function () {
            avideoEditor.post('plugin/AutoPostOnSocialMedia/saveSchedule.json.php', $form.serializeArray().concat({name: 'globalToken', value: <?php echo json_encode(getToken(7200), AVideoEditor::JSON_FLAGS); ?>}), function () {
                avideoToastSuccess(__('Your register has been saved!'));
            });
        });
        updateDays();
    });
</script>
