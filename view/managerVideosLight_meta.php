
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
        <?php if (AVideoPlugin::isEnabledByName('AI') && class_exists('AI') && AI::canUseAI()) {
            $draftLabel = htmlspecialchars(__('Suggest draft'), ENT_QUOTES, 'UTF-8');
        ?>
            <div class="row margin-top-10">
                <div class="col-xs-12 col-sm-4">
                    <button type="button" id="suggestDraft" class="btn btn-default btn-lg btn-block" aria-label="<?php echo $draftLabel; ?>" aria-describedby="draftStatus"
                            data-video-id="<?php echo (int) $videos_id; ?>"
                            data-rich-text="<?php echo empty($advancedCustom->disableHTMLDescription) ? '1' : '0'; ?>"
                            data-loading="<?php echo htmlspecialchars(__('Looking for a stored draft…'), ENT_QUOTES, 'UTF-8'); ?>"
                            data-replace="<?php echo htmlspecialchars(__('Replace your unsaved description with this draft?'), ENT_QUOTES, 'UTF-8'); ?>"
                            data-kept="<?php echo htmlspecialchars(__('Your unsaved description was kept.'), ENT_QUOTES, 'UTF-8'); ?>"
                            data-failure="<?php echo htmlspecialchars(__('Could not load a draft. Please try again.'), ENT_QUOTES, 'UTF-8'); ?>"
                            data-ai="<?php echo htmlspecialchars(__('Draft filled from stored AI suggestions. Edit it, then press Save changes.'), ENT_QUOTES, 'UTF-8'); ?>"
                            data-transcript="<?php echo htmlspecialchars(__('Draft filled from the transcript. Edit it, then press Save changes.'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $draftLabel; ?></button>
                </div>
                <div class="col-xs-12 col-sm-8">
                    <small class="video-editor-hint" id="draftStatus" role="status" aria-live="polite" aria-atomic="true"></small>
                </div>
            </div>
            <script>
                document.getElementById('suggestDraft').addEventListener('click', async function suggestDraft() {
                    const button = this;
                    const status = document.getElementById('draftStatus');
                    const labels = button.dataset;
                    if (button.disabled) {
                        return;
                    }
                    button.disabled = true;
                    status.textContent = labels.loading;
                    try {
                        const response = await fetch(webSiteRootURL + 'plugin/AI/suggestDraft.json.php?videos_id=' + encodeURIComponent(labels.videoId), {
                            mode: 'same-origin',
                            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
                        });
                        const draft = await response.json();
                        if (!response.ok || draft.error !== false) {
                            status.textContent = typeof draft.msg === 'string' && draft.msg ? draft.msg : labels.failure;
                            return;
                        }
                        if (!['ai', 'transcript'].includes(draft.source) || typeof draft.description !== 'string' || !draft.description.trim()) {
                            status.textContent = labels.failure;
                            return;
                        }
                        const field = document.getElementById('description');
                        const rich = labels.richText === '1';
                        const editor = rich && window.tinymce && window.tinymce.get('description');
                        if (rich && !editor?.initialized) {
                            status.textContent = labels.failure;
                            return;
                        }
                        const changed = rich ? editor.isDirty() : field.value !== field.defaultValue && field.value !== draft.description;
                        if (changed && !window.confirm(labels.replace)) {
                            status.textContent = labels.kept;
                            return;
                        }
                        if (rich) {
                            editor.undoManager.transact(function () {
                                editor.setContent(editor.dom.encode(draft.description));
                            });
                            editor.save();
                        } else {
                            field.value = draft.description;
                        }
                        const title = document.getElementById('title');
                        if (!title.value.trim() && typeof draft.title === 'string' && draft.title.trim()) {
                            title.value = draft.title;
                            title.dispatchEvent(new Event('input', {bubbles: true}));
                        }
                        status.textContent = labels[draft.source];
                    } catch (error) {
                        status.textContent = labels.failure;
                    } finally {
                        button.disabled = false;
                        if (document.activeElement === document.body) {
                            button.focus({preventScroll: true});
                        }
                    }
                });
            </script>
        <?php } ?>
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
