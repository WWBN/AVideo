
<div class="row">
    <div class="form-group col-sm-7">
        <label for="title"><?php echo __('Title'); ?></label>
        <input type="text" class="form-control" id="title" placeholder="<?php echo __('Title'); ?>" value="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>">
        <small class="video-editor-hint"><?php echo __('A short title that tells viewers what the video is about.'); ?></small>
    </div>
    <div class="form-group col-sm-5">
        <label for="categories_id"><?php echo __('Category'); ?></label>
        <?php echo Layout::getCategorySelect('categories_id', $categories_id, 'categories_id'); ?>
        <small class="video-editor-hint"><?php echo __('Helps viewers find similar videos.'); ?></small>
    </div>
    <div class="form-group col-sm-12">
        <label for="description"><?php echo __('Description'); ?></label>
        <small class="video-editor-hint video-editor-hint-before"><?php echo __('Tell viewers what your video is about.'); ?></small>
        <textarea class="form-control" id="description" rows="10" ><?php echo htmlspecialchars($description, ENT_QUOTES, 'UTF-8'); ?></textarea>
        <?php
        echo("<script>window.videos_id={$videos_id}</script>");
        if (empty($advancedCustom->disableHTMLDescription)) {
            $articleObj = AVideoPlugin::getObjectDataIfEnabled('Articles');
            echo getTinyMCE("description", false, !empty($articleObj && $articleObj->allowAttributes), !empty($articleObj && $articleObj->allowCSS), !empty($articleObj && $articleObj->allowAllTags));
        }
        ?>
    </div>
</div>
<div class="video-editor-actions">
    <button type="button" class="btn btn-primary" onclick="saveVideo(true);"><i class="fas fa-save" aria-hidden="true"></i> <?php echo __('Save changes'); ?></button>
</div>
<script>
    function saveVideo(close) {
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'objects/videoEditLight.php',
            data: {
                videos_id: <?php echo $videos_id; ?>,
                title: $('#title').val(),
                categories_id: $('#categories_id').val(),
                description: <?php
if (empty($advancedCustom->disableHTMLDescription)) {
    echo 'tinymce.get(\'description\').getContent()';
} else {
    echo '$(\'#description\').val()';
}
?>
            },
            type: 'post',
            success: function (response) {
                modal.hidePleaseWait();
                avideoResponse(response);
                if (response && !response.error) {
                    if (close) {
                        avideoModalIframeClose();
                    }
                }
            }
        });
    }

    $(document).ready(function () {
        setupFormElement('#title', 35, 65, false, true);
    });
</script>
