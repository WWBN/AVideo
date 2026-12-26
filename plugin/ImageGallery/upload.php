<?php

require_once __DIR__ . '/../../videos/configuration.php';


if (!AVideoPlugin::isEnabledByName('ImageGallery')) {
    forbiddenPage('ImageGallery plugin is disabled');
}

$videos_id = getVideos_id();
ImageGallery::dieIfIsInvalid($videos_id);

if (!Video::canEdit($videos_id)) {
    forbiddenPage('You cannot edit this video');
}

$video = new Video('', '', $videos_id);

$list = ImageGallery::listFiles($videos_id);

$_page = new Page(array('Edit Gallery'));

?>
<link href="<?php echo getURL('view/mini-upload-form/assets/css/style.css'); ?>" rel="stylesheet" />
<style>
    .galleryListImg {
        max-height: 200px;
    }
</style>
<div class="container-fluid">
    <div class="panel panel-default contest-panel">
        <div class="panel-heading clearfix">
            <h1><?php
                echo $video->getTitle();
                ?></h1>
        </div>
        <div class="panel-body">

            <form id="upload" method="post" action="<?php echo $global['webSiteRootURL']; ?>plugin/ImageGallery/upload.json.php?videos_id=<?php echo $videos_id; ?>" enctype="multipart/form-data">
                <div id="drop">
                    <i class="fas fa-cloud-upload-alt" aria-hidden="true"></i>
                    <span class="uploadDropText"><?php echo __("Drop Here"); ?></span>
                    <span class="uploadBrowse btn btn-primary" aria-hidden="true"><?php echo __("Browse files"); ?></span>
                    <input type="file" name="upl" aria-label="<?php echo htmlspecialchars(__("Browse files"), ENT_QUOTES, 'UTF-8'); ?>" />
                </div>

                <ul>
                    <!-- The file uploads will be shown here -->
                </ul>
            </form>
        </div>
    </div>
</div>
<div class="container">
    <div id="imageGallery" class="row">
        <!-- Images will be loaded here -->
    </div>
</div>
<!-- jQuery File Upload Dependencies -->
<script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.ui.widget.js'); ?>"></script>
<script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.iframe-transport.js'); ?>"></script>
<script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.fileupload.js'); ?>"></script>
<script src="<?php echo getURL('view/mini-upload-form/assets/js/upload-box.js'); ?>"></script>
<script>
    var galleryList = <?php echo json_encode($list); ?>;

    function deleteImageGallery(filename) {

        modal.showPleaseWait();
        var url = webSiteRootURL + 'plugin/ImageGallery/delete.json.php';
        data = {
            filename: filename,
            videos_id: <?php echo $videos_id; ?>,
            globalToken: '<?php echo getToken(300); ?>'
        }
        $.ajax({
            url: url,
            data: data,
            type: 'post',
            success: function(response) {
                if (response.error) {
                    avideoAlertError(response.msg);
                } else {
                    avideoToastSuccess(response.msg);
                    galleryList = response.list;
                    displayImages();
                }
            },
            error: function(response) {
                //console.error('avideoAjax2', url, data, pleaseWait, response.responseJSON);
                if (response.responseJSON.error) {
                    avideoAlertError(response.responseJSON.msg);
                } else {
                    avideoToastError(response.responseJSON.msg);
                }
            },
            complete: function(response) {
                modal.hidePleaseWait();
            }
        });
    }

    function displayImages() {
        $('#imageGallery').empty(); // Clear the gallery first
        $.each(galleryList, function(i, image) {
            // Determine if the item is an image or a video
            var contentHtml;
            if (image.type === 'video/mp4') {
                contentHtml = '<video controls class="img-responsive center-block galleryListImg">' +
                    '<source src="' + image.url + '" type="' + image.type + '">Your browser does not support the video tag.</video>';
            } else { // Assuming everything else is an image
                contentHtml = '<img src="' + image.url + '" class="img-responsive center-block galleryListImg" alt="Image">';
            }

            var html = '<div class="col-xs-12 col-sm-6 col-md-3">' +
                '<div class="panel panel-default gallery-item">' +
                '<div class="panel-body">' + contentHtml + '</div>' +
                '<div class="panel-footer">' +
                '<button class="btn btn-danger btn-block delete-btn" onclick="deleteImageGallery(\'' + image.base + '\')"><i class="fa fa-trash"></i> Delete</button>' +
                '</div>' +
                '</div>' +
                '</div>';

            $('#imageGallery').append(html);

            // Add clearfix div after every 2nd item for sm and every 4th item for md
            if ((i + 1) % 2 === 0) { // For sm screens
                $('#imageGallery').append('<div class="clearfix visible-sm-block"></div>');
            }
            if ((i + 1) % 4 === 0) { // For md screens and up
                $('#imageGallery').append('<div class="clearfix visible-md-block visible-lg-block"></div>');
            }
        });
    }


    $(document).ready(function() {
        $('#upload').fileupload({
            dropZone: $('#drop'),
            pasteZone: null,
            // One file at a time, also when several are dropped
            drop: function(e, data) {
                data.files = data.files.slice(0, 1);
            },
            add: function(e, data) {
                avideoUploadBox.add(data, function() {
                    return data.submit();
                });
            },
            progress: function(e, data) {
                avideoUploadBox.progress(data);
            },
            fail: function(e, data) {
                avideoUploadBox.fail(data);
            },
            done: function(e, data) {
                avideoResponse(data.result);
                if (data.result.error) {
                    avideoUploadBox.error(data, data.result.msg);
                } else {
                    avideoUploadBox.done(data);
                    galleryList = data.result.list;
                    displayImages();
                }
            }
        });
        // Initially display images
        displayImages();
    });
</script>
<?php
$_page->print();
?>
