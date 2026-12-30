<?php
if (!empty($default_videos_id)) {
    $u = new Video('', '', $default_videos_id);
    if (!empty($u->getTitle())) {
        $name = $u->getTitle();
        $video_image = Video::getPoster($default_videos_id);
    }
}

if (empty($name)) {
    $name = '';
    $video_image = ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL);
    $default_videos_id = 0;
}
?>
<div class="clearfix"></div>
<div class="col-xs-2 text-center"  style="padding: 0;">
    <img id="videoAutocomplete-img<?php echo $id; ?>" src="<?php echo $video_image; ?>" class="img img-responsive"
        style="min-height: 35px; min-width: 50px; max-height: 50px; width: 100%; object-fit: contain; margin-bottom: 5px; display: inline-flex;"
        alt="video Photo">
</div>
<div class="col-xs-10">
    <input id="videoAutocomplete<?php echo $id; ?>" placeholder="<?php echo __("video"); ?>" class="form-control" name="video<?php echo $id; ?>" value="<?php echo $name; ?>">
    <input type="hidden" id="<?php echo $id; ?>" value="<?php echo $default_videos_id; ?>" name="<?php echo $id; ?>">
</div>


<div class="clearfix"></div>
<script>
    function updateVideoAutocomplete<?php echo $id; ?>() {
        var data = <?php echo _json_encode((object) $parameters); ?>;
        var videos_id = $('#<?php echo $id; ?>').val();
        data.managerFilter = data.managerFilter || {};
        data.managerFilter.videoId = videos_id;
        data.rowCount = 1;
        resetvideoAutocomplete<?php echo $id; ?>();
        $('#<?php echo $id; ?>').val(videos_id || 0); // keep the id: the request below only loads the name
        if (videos_id && videos_id !== '0') {
            if (typeof modal === 'object') {
                modal.showPleaseWait();
            }
            data.showAll=1;
            $.ajax({
                url: webSiteRootURL + 'objects/videos.json.php',
                type: "POST",
                data: data,
                success: function (data) {
                    var row = data && data.rows && data.rows[0];
                    if (row && String(row.id) === videos_id && $('#<?php echo $id; ?>').val() === videos_id) {
                        $("#videoAutocomplete<?php echo $id; ?>").val(row.title).data('selectedName', row.title);
                        if (row.videosURL && row.videosURL.jpg && row.videosURL.jpg.url) {
                            $("#videoAutocomplete-img<?php echo $id; ?>").attr("src", row.videosURL.jpg.url);
                        }
                    }
                },
                complete: function () {
                    if (typeof modal === 'object') {
                        modal.hidePleaseWait();
                    }
                }
            });
        }
    }

    function resetvideoAutocomplete<?php echo $id; ?>() {
        $("#videoAutocomplete<?php echo $id; ?>").val('').data('selectedName', '');
        $("#<?php echo $id; ?>").val(0);
        var photoURL = '<?php echo ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL); ?>'
        $("#videoAutocomplete-img<?php echo $id; ?>").attr("src", photoURL);
    }

    $(document).ready(function () {

        $("#<?php echo $id; ?>").change(function () {
            updateVideoAutocomplete<?php echo $id; ?>();
        });

        var input = $("#videoAutocomplete<?php echo $id; ?>");
        input.data('selectedName', input.val()).on('blur', function () {
            if (Number($("#<?php echo $id; ?>").val())) {
                input.val(input.data('selectedName'));
            }
        });
        input.autocomplete({
            minLength: 0,
            source: function (req, res) {
                var data = <?php echo _json_encode((object) $parameters); ?>;
                data.searchPhrase = req.term;
                data.rowCount = 12;
                data.showAll=1;
                $.ajax({
                    url: webSiteRootURL + 'objects/videos.json.php',
                    type: "POST",
                    data: data,
                    success: function (data) {
                        res((data && data.rows) || []);
                    },
                    error: function () { res([]); }
                });
            },
            focus: function () {
                return false;
            },
            select: function (event, ui) {
                input.val(ui.item.title).data('selectedName', ui.item.title);
                $("#<?php echo $id; ?>").val(ui.item.id);
                var photoURL = '<?php echo ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL); ?>'
                if (ui.item.videosURL && ui.item.videosURL.jpg && ui.item.videosURL.jpg.url) {
                    photoURL = ui.item.videosURL.jpg.url;
                }
                $("#videoAutocomplete-img<?php echo $id; ?>").attr("src", photoURL);
                <?php
                if(!empty($jsFunctionForSelectCallback)){
                    echo $jsFunctionForSelectCallback.';';
                }
                ?>
                return false;
            }
        }).autocomplete("instance")._renderItem = function (ul, item) {
            return $("<li>").append("<div> " + item.title + "</div>").appendTo(ul);
        };
    });
</script>
