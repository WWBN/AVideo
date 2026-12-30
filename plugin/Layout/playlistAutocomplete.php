<?php
if (!empty($default_Playlists_id)) {
    $u = new PlayList($default_Playlists_id);
    if (!empty($u->getName())) {
        $name = $u->getName();
    }
}

if (empty($name)) {
    $name = '';
    $default_Playlists_id = 0;
}
?>
<div class="clearfix"></div>
<div class="col-xs-12" style="padding-left: 2px;">
    <input id="Playlist<?php echo $id; ?>" placeholder="<?php echo __("Type to search a playlist"); ?>" class="form-control" name="Playlist<?php echo $id; ?>" value="<?php echo $name; ?>">
    <input type="hidden" id="<?php echo $id; ?>" value="<?php echo $default_Playlists_id; ?>" name="<?php echo $id; ?>">
</div>
<div class="clearfix"></div>
<script>
    function updatePlaylistAutocomplete<?php echo $id; ?>() {
        var data = <?php echo _json_encode((object) $parameters); ?>;
        data.Playlists_id = $('#<?php echo $id; ?>').val();
        var Playlists_id = data.Playlists_id;
        resetPlaylistAutocomplete<?php echo $id; ?>();
        $('#<?php echo $id; ?>').val(Playlists_id || 0); // keep the id: the request below only loads the name
        if (data.Playlists_id && data.Playlists_id !== '0') {
            if (typeof modal === 'object') {
                modal.showPleaseWait();
            }
            $.ajax({
                url: webSiteRootURL + 'objects/playlistsPublic.json.php',
                type: "POST",
                data: data,
                success: function (data) {
                    var row = data && data[0];
                    if (row && String(row.id) === Playlists_id && $('#<?php echo $id; ?>').val() === Playlists_id) {
                        $("#Playlist<?php echo $id; ?>").val(row.name).data('selectedName', row.name);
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

    function resetPlaylistAutocomplete<?php echo $id; ?>() {
        $("#Playlist<?php echo $id; ?>").val('').data('selectedName', '');
        $("#<?php echo $id; ?>").val(0);
    }

    $(document).ready(function () {

        $("#<?php echo $id; ?>").change(function () {
            updatePlaylistAutocomplete<?php echo $id; ?>();
        });

        var input = $("#Playlist<?php echo $id; ?>");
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
                $.ajax({
                    url: webSiteRootURL + 'objects/playlistsPublic.json.php',
                    type: "POST",
                    data: data,
                    success: function (data) {
                        res(data || []);
                    },
                    error: function () { res([]); }
                });
            },
            focus: function () {
                return false;
            },
            select: function (event, ui) {
                input.val(ui.item.name).data('selectedName', ui.item.name);
                $("#<?php echo $id; ?>").val(ui.item.id);
                <?php
                if(!empty($jsFunctionForSelectCallback)){
                    echo $jsFunctionForSelectCallback.';';
                }
                ?>
                return false;
            }
        }).autocomplete("instance")._renderItem = function (ul, item) {
            return $("<li>").append("<div> " + item.name + "</div>").appendTo(ul);
        };
    });
</script>
