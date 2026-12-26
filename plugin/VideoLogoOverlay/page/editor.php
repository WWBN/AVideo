<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isAdmin()) {
    header("Location: {$global['webSiteRootURL']}?error=" . __("You can not manager plugin add logo"));
    exit;
}
require_once $global['systemRootPath'] . 'plugin/VideoLogoOverlay/VideoLogoOverlay.php';
$o = AVideoPlugin::getObjectData("VideoLogoOverlay");
$_page = new Page(array("Video Logo Overlay"));
?>
<div class="container-fluid">
    <div class="panel panel-default content-reading">
        <?php echo Page::getPanelHeader(__('Video Logo Overlay'), 'fas fa-image', getTourHelpButton('plugin/VideoLogoOverlay/page/editor.help.json')); ?>
        <div class="panel-body">
            <?php if (!empty($o->useUserChannelImageAsLogo)) { ?>
                <p class="alert alert-info"><?php echo __('The player currently uses the channel image. To display this logo, turn off useUserChannelImageAsLogo in Edit parameters.'); ?></p>
            <?php } ?>
            <div id="logoCrop" class="clearfix form-group">
                <?php
                $croppie = getCroppie(__('Upload a logo'), 'saveVideoLogo', 250, 70, 0, 20);
                echo $croppie['html'];
                ?>
            </div>
            <div class="row">
                <div class="form-group col-sm-7">
                    <label for="position"><?php echo __('Position'); ?></label>
                    <select class="form-control" id="position">
                        <?php
                        // Submit the key (e.g. "top right"), which is what VideoLogoOverlay::getClass() expects
                        $currentPosition = VideoLogoOverlay::normalizePosition($o->position->value);
                        foreach ($o->position->type as $key => $value) {
                            echo "<option value='" . htmlspecialchars($key, ENT_QUOTES) . "' " . ($key === $currentPosition ? "selected='selected'" : "") . ">" . htmlspecialchars($value, ENT_QUOTES) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group col-sm-5">
                    <label for="opacity"><?php echo __('Opacity'); ?> (%)</label>
                    <input type="number" id="opacity" min="0" max="100" class="form-control" value="<?php echo intval($o->opacity); ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="url"><?php echo __('URL'); ?></label>
                <input type="url" id="url" class="form-control" value="<?php echo htmlspecialchars((string) $o->url, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="content-toolbar content-form-actions">
                <button type="button" class="btn btn-primary" id="save" onclick="<?php echo $croppie['getCroppieFunction']; ?>"><i class="fa fa-save" aria-hidden="true"></i> <?php echo __('Save'); ?></button>
            </div>
        </div>
    </div>
</div>
<script>
    function saveVideoLogo(image) {
        if (!image || !document.getElementById('opacity').reportValidity()) {
            if (!image) {
                avideoToastError(__('Upload a logo'));
            }
            return;
        }
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'plugin/VideoLogoOverlay/page/editorSave.php',
            data: {
                "image": image,
                "position": $('#position').val(),
                "opacity": $('#opacity').val(),
                "url": $('#url').val()
            },
            type: 'post',
            success: function(response) {
                if (!response || !response.saved || !response.bytes) {
                    avideoToastError(__('Request failed'));
                    return;
                }
                avideoToastSuccess(__('Saved'));
            },
            error: function () { avideoToastError(__('Request failed. Please check your connection.')); },
            complete: function () { modal.hidePleaseWait(); }
        });
    }
    $(document).ready(function() {
        <?php echo $croppie['createCroppie']; ?>(<?php echo json_encode(VideoLogoOverlay::getSiteLogoURL() ?: getImageTransparent1pxURL()); ?>);
    });
</script>
<?php
$_page->print();
?>