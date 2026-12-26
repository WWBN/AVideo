<?php
global $global, $config;
require_once __DIR__ . '/../videos/configuration.php';
$videos_id = getVideos_id();
$_page = new Page(array('List Categories'));
?>
<link href="<?php echo getURL('view/mini-upload-form/assets/css/style.css'); ?>" rel="stylesheet" />
<link href="<?php echo getURL('view/mini-upload-form/assets/css/smaller.css'); ?>" rel="stylesheet" />
<style>
    .image-col {
        margin-bottom: 15px;
    }

    .image-col img {
        margin: 0 !important;
    }

    .image-grid .img-thumbnail {
        margin-bottom: 15px;
        cursor: pointer;
        transition: border-color 0.3s;
    }

    .image-grid .selected {
        border-color: #337ab7;
    }
</style>

<div class="container-fluid" style="padding: 10px 15px">
    <div class="row">
        <div class="col-lg-2 col-md-3">
            <form id="upload" method="post" action="<?php echo $global['webSiteRootURL']; ?>view/list-images.upload.json.php" enctype="multipart/form-data">
                <div id="drop">
                    <i class="fas fa-cloud-upload-alt" aria-hidden="true"></i>
                    <span class="uploadDropText"><?php echo __("Drop Here"); ?></span>
                    <span class="uploadBrowse btn btn-primary" aria-hidden="true"><?php echo __("Browse files"); ?></span>
                    <input type="file" name="upl" id="fileInput" multiple accept="image/*" aria-label="<?php echo htmlspecialchars(__("Browse files"), ENT_QUOTES, 'UTF-8'); ?>" />
                    <input type="hidden" name="videos_id" value="<?php echo $videos_id; ?>" />
                </div>
                <ul>
                    <!-- Upload progress shown here -->
                </ul>
            </form>
        </div>
        <div class="col-lg-10 col-md-9">
            <div class="row image-grid" id="imageGrid"></div>
        </div>
    </div>
</div>
<!-- jQuery File Upload Dependencies (se ainda não estão inclusos acima) -->
<script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.ui.widget.js'); ?>"></script>
<script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.iframe-transport.js'); ?>"></script>
<script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.fileupload.js'); ?>"></script>
<script src="<?php echo getURL('view/mini-upload-form/assets/js/upload-box.js'); ?>"></script>

<script>
    var videos_id = <?php echo json_encode($videos_id ?: null); ?>;

    function loadImages() {
        const url = webSiteRootURL + 'view/list-images.json.php';
        const query = videos_id ? {
            videos_id: videos_id
        } : {};

        $.getJSON(url, query, function(images) {
            $('#imageGrid').empty();
            images.forEach(function(img) {
                const col = $('<div class="col-xs-6 col-sm-4 col-md-3 text-center image-col"></div>');
                const image = $('<img class="img-thumbnail" src="' + img.url + '" data-src="' + img.url + '" data-filename="' + img.filename + '">');
                const delBtn = $('<button class="btn btn-xs btn-danger btn-block" style="margin-top: 5px;"><i class="fa fa-trash"></i> Delete</button>');

                delBtn.on('click', function(e) {
                    e.stopPropagation();
                    avideoConfirm(__('Are you sure you want to delete this image?')).then(function(response) {
                        if (response) {
                            $.post(webSiteRootURL + 'view/list-images.delete.json.php', {
                                filename: img.filename,
                                videos_id: videos_id
                            }, function(response) {
                                if (!response.error) {
                                    col.remove();
                                } else {
                                    avideoToastError(response.msg || 'Delete failed');
                                }
                            }, 'json');
                        }
                    });
                });

                image.on('click', function() {
                    $('#imageGrid img').removeClass('selected');
                    image.addClass('selected');

                    const uid = new URLSearchParams(window.location.search).get('uid');
                    window.parent.postMessage({
                        selectedImageURL: image.data('src'),
                        croppieUID: uid,
                        videos_id: videos_id
                    }, '*');
                });

                col.append(image).append(delBtn);
                $('#imageGrid').append(col);
            });
        });
    }


    $(document).ready(function() {
        $('#upload').fileupload({
            dropZone: $('#drop'),
            pasteZone: null,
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
                    // reload gallery
                    loadImages();
                }
            }
        });
        loadImages();
    });
</script>



<?php
$_page->print();
?>
