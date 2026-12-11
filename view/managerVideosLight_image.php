
<?php
$images = Video::getImageFromID($videos_id);

if (isMobile()) {
    $viewportWidth = 250;
} else {
    $viewportWidth = 800;
}

if (defaultIsPortrait()) {
    $width = 540;
    $height = 800;
    // Get path directly for internal server-side use
    $pathSource = Video::getSourceFile($videoFilename, '_portrait.jpg', false, true);
    $path = !empty($pathSource['path']) ? $pathSource['path'] : ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_PATH);
    $portrait = 1;
} else {
    $width = 1280;
    $height = 720;
    // Get path directly for internal server-side use
    $pathSource = Video::getSourceFile($videoFilename, '.jpg', false, true);
    $path = !empty($pathSource['path']) ? $pathSource['path'] : ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_PATH);
    $portrait = 0;
}

$image = str_replace([$global['systemRootPath'], DIRECTORY_SEPARATOR], [$global['webSiteRootURL'], '/'], $path);

$image = addQueryStringParameter($image, 'cache', filectime($path));
//var_dump($image, $images);exit;
$croppie1 = getCroppie(__("Upload Poster"), "saveVideo", $width, $height, $viewportWidth);
echo $croppie1['html'];
?>
<div class="video-editor-actions">
    <button type="button" class="btn btn-primary" onclick="closeWindowAfterImageSave=true;<?php echo $croppie1['getCroppieFunction']; ?>"><i class="fas fa-save" aria-hidden="true"></i> <?php echo __('Save thumbnail'); ?></button>
</div>

<script>
    var closeWindowAfterImageSave = false;
    function saveVideo(image) {
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'objects/videoEditLight.php',
            data: {
                videos_id: <?php echo $videos_id; ?>,
                image: image,
                portrait: <?php echo $portrait; ?>,
            },
            type: 'post',
            success: function (response) {
                modal.hidePleaseWait();
                avideoResponse(response);
                if (response && !response.error) {
                    if(closeWindowAfterImageSave){
                        avideoModalIframeClose();
                    }
                }
            }
        });

    }

    $(document).ready(function () {

    <?php
    echo $croppie1['createCroppie']."('{$image}');";
    ?>
    });
</script>
