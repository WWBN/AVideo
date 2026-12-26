<?php
if (!empty($default_users_id)) {
    $u = new User($default_users_id);
    if (!empty($u->getUser())) {
        $name = $u->getUser();
        $user_image = $u->getPhotoDB();
    }
}

if (empty($name)) {
    $name = '';
    $user_image = ImagesPlaceHolders::getUserIcon(ImagesPlaceHolders::$RETURN_URL);
    $default_users_id = 0;
}
?>
<div class="clearfix"></div>
<div class="col-xs-2 text-center" style="padding: 0;">
    <img id="user-img<?php echo $id; ?>" src="<?php echo $user_image; ?>" class="img img-responsive "
        style="width: 35px; height: 35px;  object-fit: contain; margin-bottom: 5px; display: inline-flex;"
        alt="User Photo">
</div>
<div class="col-xs-10">
    <input id="user<?php echo $id; ?>" placeholder="<?php echo __("User"); ?>" class="form-control" name="user<?php echo $id; ?>" value="<?php echo $name; ?>">
    <input type="hidden" id="<?php echo $id; ?>" value="<?php echo $default_users_id; ?>" name="<?php echo $id; ?>">
</div>
<div class="clearfix"></div>
<script>
    var updateUserAutocompleteRequest<?php echo $id; ?> = 0;

    function updateUserAutocomplete<?php echo $id; ?>() {
        var data = <?php echo _json_encode((object) $parameters); ?>;
        data.users_id = $('#<?php echo $id; ?>').val();
        var users_id = data.users_id;
        // Only the newest lookup may fill the field: a form reset and an edit can both start
        // one, and a late answer for an older id must not replace the selected user.
        var request = ++updateUserAutocompleteRequest<?php echo $id; ?>;
        console.log('updateUserAutocomplete<?php echo $id; ?>', data.users_id);
        // Clear the visible name while loading, but keep the id: the form may be saved meanwhile.
        $("#user<?php echo $id; ?>").val('').data('selectedName', '');
        $("#user-img<?php echo $id; ?>").attr("src", webSiteRootURL + 'view/img/placeholders/user.png');
        if (users_id && users_id !== '0') {
            if (typeof modal === 'object') {
                modal.showPleaseWait();
            }
            $.ajax({
                url: webSiteRootURL + 'objects/users.json.php',
                type: "POST",
                data: data,
                success: function(data) {
                    if (request !== updateUserAutocompleteRequest<?php echo $id; ?> || $('#<?php echo $id; ?>').val() !== users_id) {
                        return;
                    }
                    if (data.rows && data.rows[0]) {
                        $("#user<?php echo $id; ?>").val(data.rows[0].identification).data('selectedName', data.rows[0].identification);
                        var photoURL = data.rows[0].photo
                        $("#user-img<?php echo $id; ?>").attr("src", photoURL);
                    }
                },
                complete: function() {
                    if (typeof modal === 'object') {
                        modal.hidePleaseWait();
                    }
                }
            });
        } else {
            $("#<?php echo $id; ?>").val(0);
        }
    }

    function resetUserAutocomplete<?php echo $id; ?>() {
        $("#user<?php echo $id; ?>").val('');
        $("#<?php echo $id; ?>").val(0);
        var photoURL = webSiteRootURL + 'view/img/placeholders/user.png'
        $("#user-img<?php echo $id; ?>").attr("src", photoURL);
    }

    $(document).ready(function() {

        $("#<?php echo $id; ?>").on("change", function() {
            updateUserAutocomplete<?php echo $id; ?>();
        });

        var input = $("#user<?php echo $id; ?>");
        input.data('selectedName', input.val()).on('blur', function() {
            // Leaving a search without selecting must show the user whose id will be saved.
            if (Number($("#<?php echo $id; ?>").val()) > 0) {
                input.val(input.data('selectedName'));
            }
        });
        input.autocomplete({
            minLength: 0,
            source: function(req, res) {
                var data = <?php echo _json_encode((object) $parameters); ?>;
                data.searchPhrase = req.term;
                $.ajax({
                    url: webSiteRootURL + 'objects/users.json.php',
                    type: "POST",
                    data: data,
                    success: function(data) {
                        res(data.rows);
                    },
                    error: function() {
                        res([]);
                    }
                });
            },
            focus: function() {
                return false;
            },
            select: function(event, ui) {
                input.val(ui.item.identification).data('selectedName', ui.item.identification);
                $("#<?php echo $id; ?>").val(ui.item.id);
                var photoURL = webSiteRootURL + 'view/img/placeholders/user.png'
                if (ui.item.photo) {
                    photoURL = ui.item.photo;
                }
                $("#user-img<?php echo $id; ?>").attr("src", photoURL);
                <?php
                if (!empty($jsFunctionForSelectCallback)) {
                    echo $jsFunctionForSelectCallback . ';';
                }
                ?>
                return false;
            }
        }).autocomplete("instance")._renderItem = function(ul, item) {
            console.log('userautocomplete', item.creator, ul);
            return $("<li>").append("<div> " + item.creator + "</div>").appendTo(ul);
        };
    });
</script>
