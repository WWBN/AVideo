<?php
$className = '';
if (empty($video['id'])) {
    $video['id'] = 0;
    $className = 'hidden';
}
$maxLen = empty($advancedCustom->commentsMaxLength) ? 200 : $advancedCustom->commentsMaxLength;

$disabled = '';
$content = '';
$commentButtonText = '<i class="fas fa-comment"></i><span class="hidden-md hidden-sm hidden-xs " > ' . __("Comment") . '</span>';
$button  = '<button class="btn btn-success " id="saveCommentBtn" type="button" onclick="saveComment();">' . $commentButtonText . '</button>';
$button .= '<input type="file" id="commentImageInput" accept="image/jpeg, image/png, image/gif" style="display: none;">';
$button .= '<button class="btn btn-primary" id="uploadImageBtn" type="button"><i class="fas fa-image"></i></button>';
$js = "setupFormElement('#comment', 5, commentsmaxlen, true, true);";
if (!User::canComment()) {
    $js = "";
    $disabled = "disabled='disabled'";
    if (User::isLogged()) {
        $commentButtonText = '<i class="fas fa-comment-slash"></i> <span class="hidden-md hidden-sm hidden-xs">' . __("Verify") . '</span>';
        $content = __("Verify your email to be able to comment");
        $button = '<button class="btn btn-warning " type="button" onclick="document.location=\'' . $global['webSiteRootURL'] . 'user\';" data-toggle="tooltip" title="' . __("Verify your email to be able to comment") . '">' . $commentButtonText . '</button>';
    } else {
        $commentButtonText = '<i class="fas fa-sign-in-alt"></i> <span class="hidden-md hidden-sm hidden-xs">' . __("Login") . '</span>';
        $content = __("You must login to be able to comment on videos");
        $button = '<button class="btn btn-warning " type="button" onclick="document.location=\'' . $global['webSiteRootURL'] . 'user\';" data-toggle="tooltip" title="' . __("Login") . '">' . $commentButtonText . '</button>';
    }
}
?>
<div class="row commentComposer <?php echo $className; ?>">
    <?php
    if (User::isAdmin()) {
    ?>
        <div class="col-xs-12">
            <label for="comment_users_id"><?php echo __('Select a user to comment as if you were him'); ?></label>
        </div>
    <?php
        $users_autocomplete = Layout::getUserAutocomplete(0, 'comment_users_id');
    }
    ?>
    <div class="col-xs-12">
        <textarea class="form-control custom-control" rows="3" id="comment" aria-label="<?php echo __('Comment'); ?>"
            <?php echo $disabled; ?>><?php
                                        echo $content;
                                        ?></textarea>
    </div>
    <div class="col-xs-12">
        <div class="commentComposerActions" role="group">
            <?php echo $button; ?>
        </div>
    </div>
</div>

<script>
    var commentsmaxlen = <?php echo $maxLen; ?>;
    var commentVideos_id = <?php echo intval($video['id']); ?>;
    $(document).ready(function() {
        <?php
        echo $js;
        ?>
    });

    var uploadCommentImageURL = webSiteRootURL + 'view/mini-upload-form/imageUpload.json.php';
    $(document).ready(function() {

        $('#uploadImageBtn').on('click', function() {
            $('#commentImageInput').click();
        });

        $('#commentImageInput').on('change', function() {
            var fileInput = this.files[0];
            if (fileInput) {
                var formData = new FormData();
                formData.append('comment_image', fileInput);
                formData.append('videos_id', commentVideos_id); // Send the video ID

                commentUploadImage(formData)
            }
        });

        $('#comment').on('dragover', function(e) {
            e.preventDefault();
        }).on('drop', function(e) {
            e.preventDefault();
            var files = e.originalEvent.dataTransfer.files;
            if (files.length) {
                var fileInput = files[0];
                var formData = new FormData();
                formData.append('comment_image', fileInput);
                formData.append('videos_id', commentVideos_id); // Send the video ID
                commentUploadImage(formData);

            }
        });
    });

    function commentUploadImage(formData) {
        modal.showPleaseWait();
        $.ajax({
            url: uploadCommentImageURL,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                modal.hidePleaseWait();
                var result = JSON.parse(response);
                if (!result.error) {
                    $('#comment').val($('#comment').val() + result.commentText);
                } else {
                    avideoAlertError(result.msg);
                }
            },
            error: function(xhr) {
                modal.hidePleaseWait();
                avideoAlertError((xhr && xhr.responseJSON && xhr.responseJSON.msg) || 'An error occurred while uploading the image');
            }
        });
    }
</script>