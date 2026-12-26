<form id="bookmarkForm">
    <input type="hidden" id="inputId" name="id" >
    <label for="videoAutocompletevideos_id"><?php echo __("Video"); ?></label>
    <div class="row">
        <?php
        Layout::getVideoAutocomplete(0, 'videos_id');
        ?>
    </div>
    <div class="form-group">
        <label for="inputBookmark"><?php echo __("Bookmark"); ?></label>
        <input id="inputBookmark" placeholder="<?php echo __("Bookmark"); ?>" class="form-control" name='name'>
    </div>
    <div class="form-group">
        <label for="inputTime"><?php echo __("Time"); ?> (<?php echo __("Seconds"); ?>)</label>
        <input type="number" step="1" class="form-control" id="inputTime" name="timeInSeconds" placeholder="0" >
    </div>
    <div class="content-toolbar">
        <button type="reset" class="btn btn-default"><i class="fas fa-eraser" aria-hidden="true"></i> <?php echo __("Clear"); ?></button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save" aria-hidden="true"></i> <?php echo __("Save"); ?></button>
        <button type="submit" class="btn btn-default" value="copy"><i class="fas fa-copy" aria-hidden="true"></i> <?php echo __("Save as"); ?></button>
    </div>
</form>
<script>
    var bookmarkTable;
    $(document).ready(function () {
        var placeholder = $('#videoAutocomplete-imgvideos_id').attr('src');
        $('#videoAutocompletevideos_id').autocomplete('option', 'focus', function () {
            return false;
        }).on('input', function () {
            $('#videos_id').val(0);
            $('#videoAutocomplete-imgvideos_id').attr('src', placeholder);
        });
        $('#bookmarkForm').on('reset', function () {
            $('#inputId').val('');
            resetvideoAutocompletevideos_id();
        }).on('submit', function (evt) {
            evt.preventDefault();
            if (!(Number($('#videos_id').val()) > 0)) {
                avideoToastError(__('Select a video'));
                $('#videoAutocompletevideos_id').trigger('focus');
                return;
            }
            var data = $(this).serializeArray();
            if (evt.originalEvent?.submitter?.value === 'copy') {
                data = data.filter(function (field) { return field.name !== 'id'; });
            }
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'plugin/Bookmark/page/bookmarkSave.json.php',
                data: data,
                dataType: 'json',
                type: 'post',
                success: function (response) {
                    if (response.error) {
                        avideoAlertError(response.msg || __('Request failed'));
                        return;
                    }
                    avideoToastSuccess(__('Saved'));
                    bookmarkTable.ajax.reload(null, false);
                    clearBookmarkForm();
                },
                error: function () { avideoToastError(__('Request failed. Please check your connection.')); },
                complete: function () { modal.hidePleaseWait(); }
            });
        });
    });

    function clearBookmarkForm() {
        $('#bookmarkForm')[0].reset();
    }
</script>
