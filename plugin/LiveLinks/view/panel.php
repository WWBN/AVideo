<?php
$obj = AVideoPlugin::getDataObject('LiveLinks');
$croppie = getCroppie(__('Upload Poster'), 'liveLinksPosterReady', 1280, 720, 600, 25, 0, true, array('responsive' => true));
$types = array(
    LiveLinksTable::TYPE_PUBLIC => __('Public'),
    LiveLinksTable::TYPE_UNLISTED => __('Unlisted'),
    LiveLinksTable::TYPE_LOGGED_ONLY => __('Logged Users Only'),
);
$fields = array(
    'id' => array('name' => 'linkId', 'type' => AVideoEditor::TYPE_HIDDEN, 'id' => 'linkId'),
    'title' => array('label' => __('Title'), 'required' => true, 'decode' => true),
    'link' => array('label' => __('Link') . ' (m3u8)', 'required' => true, 'attributes' => array('placeholder' => 'https://.../live.m3u8')),
    'description' => array('label' => __('Description'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true, 'decode' => true),
    'start_date_local' => array('name' => 'start_date', 'label' => __('Starts on'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
    'end_date_local' => array('name' => 'end_date', 'label' => __('End on'), 'type' => AVideoEditor::TYPE_DATE, 'required' => true),
    'categories_id' => array('type' => AVideoEditor::TYPE_HTML, 'id' => 'liveLinkCategory', 'html' => '<div class="form-group"><label for="liveLinkCategory">' . __('Category') . '</label>' . Layout::getCategorySelect('categories_id', '', 'liveLinkCategory') . '</div>'),
);
if (User::isAdmin()) {
    $fields['users_id'] = array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'value' => User::getId());
}
$fields['type'] = array('label' => __('Type'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => $types);
$fields['status'] = array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS);
if (empty($obj->hideIsRebroadcastOption)) {
    $fields['isRebroadcast'] = array('label' => __('Mark this stream as a Rebroadcast'), 'type' => AVideoEditor::TYPE_CHECKBOX);
} else {
    $fields['isRebroadcast'] = array('type' => AVideoEditor::TYPE_HIDDEN, 'value' => 0);
}
$fields['users_groups_ids'] = array('name' => 'userGroups', 'label' => __('Groups That Can See This Stream'), 'type' => AVideoEditor::TYPE_USER_GROUPS, 'help' => __('Uncheck all to make it public'));

AVideoEditor::printEditor(array(
    'name' => 'liveLinks',
    'url' => 'plugin/LiveLinks/view/',
    'endpoints' => array('list' => 'liveLinks.json.php', 'save' => 'addLiveLink.php', 'remove' => 'delete_liveLink.json.php'),
    'icon' => 'fas fa-link',
    'newTitle' => __('Add an external Live Link'),
    'rowTitle' => '{title}',
    'order' => array(array(1, 'desc')),
    'fields' => $fields,
    'formHtml' => '<div class="form-group clearfix">' . $croppie['html'] . '</div>',
    'columns' => array(
        'title' => array('title' => __('Title'), 'type' => 'main', 'sub' => array('identification')),
        'start_date_local' => __('Starts on'),
        'end_date_local' => __('End on'),
        'type' => __('Type'),
        'status' => __('Status'),
    ),
));
?>
<script type="text/javascript">
    (function () {
        var defaultPoster = webSiteRootURL + 'plugin/Live/view/OnAir.jpg';
        var posterReady;

        function showPoster(url) {
            <?php echo $croppie['restartCroppie']; ?>(url);
        }

        // getCroppie() returns the image through a global function
        window.liveLinksPosterReady = function (image) {
            posterReady(image);
        };
        $(function () {
            <?php echo $croppie['createCroppie']; ?>(defaultPoster);
        });
        avideoEditor.extend('liveLinks', {
            onReset: function () {
                showPoster(defaultPoster);
            },
            onEdit: function (row) {
                showPoster(row.image.showURL);
            },
            beforeSubmit: function (data) {
                return new Promise(function (resolve) {
                    posterReady = function (image) {
                        resolve(data.concat({name: 'image', value: image}));
                    };
                    <?php echo $croppie['getCroppieFunction']; ?>
                });
            }
        });
    })();
</script>
