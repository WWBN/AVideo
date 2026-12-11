<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

if (!Permissions::canAdminVideos()) {
    forbiddenPage('You Must be admin');
}

// statuses that viewers see in the video lists; unlisted ones are listed only while they are on this page's list
$organizeListedStatus = array(Video::STATUS_ACTIVE, Video::STATUS_ACTIVE_AND_ENCODING, Video::STATUS_FANS_ONLY);
$organizeUnlistedStatus = array(Video::STATUS_UNLISTED, Video::STATUS_UNLISTED_BUT_SEARCHABLE);
$organizeStatusNames = array();
foreach (Video::$statusDesc as $key => $value) {
    $organizeStatusNames[$key] = __($value);
}

$videos = array();
foreach (Video::getVideosWithOrder() as $value) {
    $videos[] = array(
        'videos_id' => intval($value['id']),
        'title' => $value['title'],
        'status' => $value['status'],
        'image' => Video::getPoster($value['id']),
    );
}

$page = new Page('Videos shown first');
?>
<style>
    .videoOrganize {
        max-width: 960px;
        margin: 0 auto;
        padding-bottom: 90px;
    }

    .videoOrganize h1 {
        font-size: 22px;
        margin: 0 0 4px;
    }

    .videoOrganize-intro {
        margin: 0;
    }

    .videoOrganize-how {
        margin-bottom: 0;
    }

    .videoOrganize-how ul {
        margin: 8px 0 0;
        padding-left: 20px;
    }

    .videoOrganize-how li {
        margin-bottom: 4px;
    }

    .videoOrganize-search {
        position: relative;
    }

    .videoOrganize-search .form-control {
        height: 42px;
        padding-left: 36px;
        font-size: 15px;
    }

    .videoOrganize-search > .fa-search {
        position: absolute;
        left: 13px;
        top: 14px;
        opacity: .55;
        pointer-events: none;
    }

    .videoOrganize-searchMenu.ui-autocomplete {
        max-height: 360px;
        overflow-y: auto;
        overflow-x: hidden;
        z-index: 1060;
    }

    .videoOrganize-result {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 4px 2px;
    }

    .videoOrganize-thumb {
        flex: 0 0 auto;
        width: 80px;
        height: 45px;
        object-fit: cover;
        border-radius: 4px;
        background: rgba(128, 128, 128, .25);
    }

    .videoOrganize-result .videoOrganize-thumb {
        width: 64px;
        height: 36px;
    }

    .videoOrganize-listHeader {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
    }

    .videoOrganize-listHeader .panel-title {
        font-size: 16px;
    }

    #sortable {
        list-style: none;
        margin: 0;
        padding: 0;
        background-color: inherit;
    }

    #sortable > li {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        padding: 8px 10px;
        border-bottom: 1px solid rgba(128, 128, 128, .2);
        cursor: grab;
        background-color: inherit;
        transition: background-color .6s;
    }

    #sortable > li:last-child {
        border-bottom: 0;
    }

    #sortable > li.ui-sortable-helper {
        cursor: grabbing;
        box-shadow: 0 6px 18px rgba(0, 0, 0, .25);
        border-radius: 4px;
    }

    #sortable > li.videoOrganize-flash {
        background-color: rgba(51, 122, 183, .25);
    }

    #sortable > li.videoOrganize-placeholder {
        height: 63px;
        border: 2px dashed rgba(51, 122, 183, .6);
        border-radius: 4px;
        background: rgba(51, 122, 183, .08);
    }

    .videoOrganize-handle {
        flex: 0 0 auto;
        opacity: .45;
    }

    .videoOrganize-position {
        flex: 0 0 auto;
        min-width: 30px;
        font-size: 15px;
        font-weight: bold;
        text-align: center;
    }

    .videoOrganize-info {
        flex: 1 1 auto;
        min-width: 0;
    }

    .videoOrganize-title {
        display: block;
        font-weight: 600;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .videoOrganize-meta {
        font-size: 12px;
    }

    .videoOrganize-meta .label {
        display: inline-block;
        margin-right: 4px;
    }

    .videoOrganize-actions {
        flex: 0 0 auto;
        white-space: nowrap;
    }

    .videoOrganize-empty {
        padding: 30px 15px;
        text-align: center;
    }

    .videoOrganize-empty .fa-list-ol {
        font-size: 32px;
        opacity: .35;
        margin-bottom: 10px;
    }

    .videoOrganize-saveBar {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 1030;
        padding: 10px 15px;
        border-top: 1px solid rgba(128, 128, 128, .3);
        box-shadow: 0 -4px 12px rgba(0, 0, 0, .12);
    }

    .videoOrganize-saveBarInner {
        max-width: 960px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
    }

    .videoOrganize-saveBar .btn {
        margin-left: 4px;
    }

    @media (max-width: 600px) {
        .videoOrganize-handle,
        #sortable .videoOrganize-thumb {
            display: none;
        }

        #sortable > li {
            gap: 6px;
            padding: 8px 6px;
        }

        .videoOrganize-actions .btn {
            padding: 5px 8px;
        }

        .videoOrganize-actions .videoOrganize-top {
            display: none;
        }

        .videoOrganize-saveBarInner {
            justify-content: center;
            text-align: center;
        }
    }
</style>
<div class="container-fluid videoOrganize">
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1><i class="fas fa-list-ol"></i> <?php echo __('Videos shown first'); ?></h1>
            <p class="text-muted videoOrganize-intro">
                <?php echo __('Choose which videos your visitors see first, and in what order.'); ?>
            </p>
        </div>
        <div class="panel-body">
            <div class="alert alert-info videoOrganize-how">
                <strong><i class="fas fa-info-circle"></i> <?php echo __('How it works'); ?></strong>
                <ul>
                    <li><?php echo __('Video lists sorted by newest first (such as the home page, channels and categories) show the videos below first, in this exact order. Number 1 comes first.'); ?></li>
                    <li><?php echo __('All other videos keep their normal place after them, newest first.'); ?></li>
                    <li><?php echo __('A video moves up only in the lists where it already appears, for example its own channel and category.'); ?></li>
                    <li><?php echo __('Unlisted videos added here are also shown in those lists. Inactive, draft or still processing videos stay hidden from viewers.'); ?></li>
                    <li><?php echo __('Lists sorted another way (most popular, most watched, by title) are not affected.'); ?></li>
                </ul>
            </div>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading">
            <h2 class="panel-title"><i class="fas fa-plus-circle"></i> <?php echo __('Add a video'); ?></h2>
        </div>
        <div class="panel-body">
            <label for="videoOrganizeSearch" class="sr-only"><?php echo __('Search for a video to show first'); ?></label>
            <div class="videoOrganize-search">
                <i class="fas fa-search" aria-hidden="true"></i>
                <input type="search" id="videoOrganizeSearch" class="form-control" autocomplete="off"
                    placeholder="<?php echo __('Search videos by title'); ?>">
            </div>
            <p class="help-block" style="margin-bottom: 0;">
                <?php echo __('The video is added at the top of the list. Then drag it, or use the arrows, to put it where you want.'); ?>
            </p>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading videoOrganize-listHeader">
            <h2 class="panel-title">
                <i class="fas fa-list-ol"></i> <?php echo __('Shown first, in this order'); ?>
                <span class="badge" id="videoOrganizeCount">0</span>
            </h2>
            <button type="button" class="btn btn-default btn-xs" id="videoOrganizeRemoveAll">
                <i class="fas fa-times"></i> <?php echo __('Remove all'); ?>
            </button>
        </div>
        <ul id="sortable" aria-describedby="videoOrganizeDragHelp"></ul>
        <div class="videoOrganize-empty text-muted" id="videoOrganizeEmpty">
            <div><i class="fas fa-list-ol"></i></div>
            <strong><?php echo __('No videos chosen yet'); ?></strong><br>
            <?php echo __('Your video lists show the newest videos first. Search above to choose a video to show first.'); ?>
        </div>
        <div class="panel-footer text-muted small" id="videoOrganizeDragHelp">
            <i class="fas fa-arrows-alt-v"></i>
            <?php echo __('Drag a video up or down to change its position. Removing a video only takes it off this list, the video itself is not deleted.'); ?>
        </div>
    </div>
</div>

<div class="videoOrganize-saveBar panel-footer">
    <div class="videoOrganize-saveBarInner">
        <span id="videoOrganizeStatus" role="status" aria-live="polite"></span>
        <span>
            <button type="button" class="btn btn-default" id="videoOrganizeDiscard">
                <i class="fas fa-undo"></i> <?php echo __('Discard changes'); ?>
            </button>
            <button type="button" class="btn btn-success saveOrder" id="videoOrganizeSave">
                <i class="fas fa-save"></i> <?php echo __('Save order'); ?>
            </button>
        </span>
    </div>
</div>

<script>
    var videoOrganizeSaved = <?php echo json_encode($videos); ?>;
    var videoOrganizeListedStatus = <?php echo json_encode($organizeListedStatus); ?>;
    var videoOrganizeUnlistedStatus = <?php echo json_encode($organizeUnlistedStatus); ?>;
    var videoOrganizeStatusNames = <?php echo json_encode($organizeStatusNames); ?>;
    var videoOrganizePlaceholder = <?php echo json_encode(ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL)); ?>;
    var videoOrganizeText = <?php echo json_encode(array(
        'saved' => __('All changes saved'),
        'unsaved' => __('You have unsaved changes'),
        'already' => __('This video is already in the list'),
        'removeAll' => __('Remove all videos from this list? Your video lists will go back to newest first after you save.'),
        'leave' => __('You have unsaved changes'),
        'unlisted' => __('Unlisted, but shown in lists while it is here'),
        'hidden' => __('Hidden from viewers'),
        'noResults' => __('No videos found'),
        'up' => __('Move up'),
        'down' => __('Move down'),
        'top' => __('Move to the top'),
        'remove' => __('Remove from this list'),
        'position' => __('Position'),
    )); ?>;
    var videoOrganizeSavedIds = '';
    var videoOrganizeSaving = false;

    function videoOrganizeIds() {
        return $('#sortable > li').map(function () {
            return $(this).attr('data-videos-id');
        }).get();
    }

    function videoOrganizeIsDirty() {
        return videoOrganizeIds().join(',') !== videoOrganizeSavedIds;
    }

    function videoOrganizeStatusLabel(status) {
        var name = videoOrganizeStatusNames[status] || status || '';
        var $meta = $('<span>');
        if (videoOrganizeListedStatus.indexOf(status) !== -1) {
            $meta.append($('<span>', {class: 'label label-success'}).text(name));
        } else if (videoOrganizeUnlistedStatus.indexOf(status) !== -1) {
            $meta.append($('<span>', {class: 'label label-info'}).text(name));
            $meta.append($('<span>', {class: 'text-muted'}).text(videoOrganizeText.unlisted));
        } else {
            $meta.append($('<span>', {class: 'label label-warning'}).text(name));
            $meta.append($('<span>', {class: 'text-muted'}).text(videoOrganizeText.hidden));
        }
        return $meta;
    }

    function videoOrganizeThumb(src) {
        return $('<img>', {
            class: 'videoOrganize-thumb',
            src: src || videoOrganizePlaceholder,
            alt: '',
            loading: 'lazy'
        }).on('error', function () {
            $(this).off('error').attr('src', videoOrganizePlaceholder);
        });
    }

    function videoOrganizeIconButton(cssClass, icon, title) {
        return $('<button>', {
            type: 'button',
            class: 'btn btn-default btn-sm ' + cssClass,
            title: title,
            'aria-label': title
        }).append($('<i>', {class: icon, 'aria-hidden': 'true'}));
    }

    function videoOrganizeBuildItem(video) {
        return $('<li>', {'data-videos-id': video.videos_id}).append(
            $('<i>', {class: 'fas fa-grip-vertical videoOrganize-handle', 'aria-hidden': 'true'}),
            $('<span>', {class: 'videoOrganize-position', title: videoOrganizeText.position}),
            videoOrganizeThumb(video.image),
            $('<div>', {class: 'videoOrganize-info'}).append(
                $('<span>', {class: 'videoOrganize-title'}).text(video.title).attr('title', video.title),
                $('<div>', {class: 'videoOrganize-meta'}).append(videoOrganizeStatusLabel(video.status))
            ),
            $('<div>', {class: 'videoOrganize-actions btn-group'}).append(
                videoOrganizeIconButton('videoOrganize-top', 'fas fa-angle-double-up', videoOrganizeText.top),
                videoOrganizeIconButton('videoOrganize-up', 'fas fa-arrow-up', videoOrganizeText.up),
                videoOrganizeIconButton('videoOrganize-down', 'fas fa-arrow-down', videoOrganizeText.down),
                videoOrganizeIconButton('videoOrganize-remove btn-danger', 'fas fa-times', videoOrganizeText.remove)
            )
        );
    }

    function videoOrganizeFlash($li) {
        $li.addClass('videoOrganize-flash');
        setTimeout(function () {
            $li.removeClass('videoOrganize-flash');
        }, 900);
        if ($li[0] && $li[0].scrollIntoView) {
            $li[0].scrollIntoView({block: 'nearest', behavior: 'smooth'});
        }
    }

    function videoOrganizeRefresh() {
        var $items = $('#sortable > li');
        $items.each(function (index) {
            $(this).find('.videoOrganize-position').text(index + 1);
            $(this).find('.videoOrganize-top, .videoOrganize-up').prop('disabled', index === 0);
            $(this).find('.videoOrganize-down').prop('disabled', index === $items.length - 1);
        });
        $('#videoOrganizeCount').text($items.length);
        $('#videoOrganizeEmpty').toggle($items.length === 0);
        $('#videoOrganizeRemoveAll').toggle($items.length > 0);

        var dirty = videoOrganizeIsDirty();
        var $status = $('#videoOrganizeStatus').empty();
        if (dirty) {
            $status.append($('<i>', {class: 'fas fa-exclamation-circle text-warning', 'aria-hidden': 'true'}), ' ', $('<strong>').text(videoOrganizeText.unsaved));
        } else {
            $status.append($('<i>', {class: 'fas fa-check-circle text-success', 'aria-hidden': 'true'}), ' ', $('<span>', {class: 'text-muted'}).text(videoOrganizeText.saved));
        }
        $('#videoOrganizeSave, #videoOrganizeDiscard').prop('disabled', !dirty || videoOrganizeSaving);
    }

    function videoOrganizeRender(list) {
        var $list = $('#sortable').empty();
        for (var i = 0; i < list.length; i++) {
            $list.append(videoOrganizeBuildItem(list[i]));
        }
        videoOrganizeRefresh();
    }

    function videoOrganizeAdd(video) {
        var videos_id = parseInt(video.videos_id, 10);
        if (!videos_id) {
            return;
        }
        var $existing = $('#sortable > li[data-videos-id="' + videos_id + '"]');
        if ($existing.length) {
            avideoToastInfo(videoOrganizeText.already);
            videoOrganizeFlash($existing);
            return;
        }
        video.videos_id = videos_id;
        var $li = videoOrganizeBuildItem(video);
        $('#sortable').prepend($li);
        videoOrganizeRefresh();
        videoOrganizeFlash($li);
    }

    function saveVideoOrder() {
        if (videoOrganizeSaving) {
            return;
        }
        var videosList = [];
        $.each(videoOrganizeIds(), function (index, videos_id) {
            videosList.push({videos_id: videos_id, order: index + 1});
        });
        var savingIds = videoOrganizeIds().join(',');
        videoOrganizeSaving = true;
        videoOrganizeRefresh();
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'objects/videoSaveOrder.json.php',
            type: 'POST',
            data: {videos: videosList},
            success: function (response) {
                avideoResponse(response);
                if (response && !response.error) {
                    videoOrganizeSavedIds = savingIds;
                    try {
                        // the video manager behind this window lists these videos first too
                        if (window.parent && window.parent !== window && window.parent.$ && window.parent.$('#grid').length) {
                            window.parent.$('#grid').bootgrid('reload');
                        }
                    } catch (e) {
                        console.log('videoOrganize parent reload', e);
                    }
                }
            },
            error: function (jqXHR) {
                if (jqXHR.responseJSON) {
                    avideoResponse(jqXHR.responseJSON);
                } else {
                    avideoAlertError(__('Error'));
                }
            },
            complete: function () {
                modal.hidePleaseWait();
                videoOrganizeSaving = false;
                videoOrganizeRefresh();
            }
        });
    }

    $(function () {
        videoOrganizeRender(videoOrganizeSaved);
        videoOrganizeSavedIds = videoOrganizeIds().join(',');
        videoOrganizeRefresh();

        $('#sortable').sortable({
            axis: 'y',
            cancel: 'button, a, input',
            placeholder: 'videoOrganize-placeholder',
            tolerance: 'pointer',
            update: function () {
                videoOrganizeRefresh();
            }
        });

        $('#sortable').on('click', '.videoOrganize-up', function () {
            var $li = $(this).closest('li');
            $li.insertBefore($li.prev());
            videoOrganizeRefresh();
            videoOrganizeFlash($li);
            $li.find('.videoOrganize-up:enabled').trigger('focus');
        }).on('click', '.videoOrganize-down', function () {
            var $li = $(this).closest('li');
            $li.insertAfter($li.next());
            videoOrganizeRefresh();
            videoOrganizeFlash($li);
            $li.find('.videoOrganize-down:enabled').trigger('focus');
        }).on('click', '.videoOrganize-top', function () {
            var $li = $(this).closest('li');
            $('#sortable').prepend($li);
            videoOrganizeRefresh();
            videoOrganizeFlash($li);
        }).on('click', '.videoOrganize-remove', function () {
            $(this).closest('li').remove();
            videoOrganizeRefresh();
        });

        $('#videoOrganizeRemoveAll').on('click', async function () {
            if (await avideoConfirm(videoOrganizeText.removeAll)) {
                $('#sortable').empty();
                videoOrganizeRefresh();
            }
        });

        $('#videoOrganizeDiscard').on('click', function () {
            location.reload();
        });

        $('#videoOrganizeSave').on('click', saveVideoOrder);

        $(window).on('beforeunload', function () {
            if (videoOrganizeIsDirty() && !videoOrganizeSaving) {
                return videoOrganizeText.leave;
            }
        });

        $('#videoOrganizeSearch').autocomplete({
            minLength: 0,
            delay: 300,
            source: function (req, res) {
                $.ajax({
                    url: webSiteRootURL + 'objects/videos.json.php',
                    type: 'POST',
                    data: {searchPhrase: req.term, rowCount: 12, showAll: 1},
                    success: function (data) {
                        var rows = (data && data.rows) ? data.rows : [];
                        if (!rows.length) {
                            rows = [{noResults: true}];
                        }
                        res(rows);
                    },
                    error: function () {
                        res([]);
                    }
                });
            },
            focus: function () {
                return false;
            },
            select: function (event, ui) {
                if (ui.item && !ui.item.noResults) {
                    var image = '';
                    try {
                        image = ui.item.videosURL.jpg.url;
                    } catch (e) {
                        image = '';
                    }
                    videoOrganizeAdd({videos_id: ui.item.id, title: ui.item.title, status: ui.item.status, image: image});
                }
                $(this).val('');
                return false;
            }
        }).on('focus', function () {
            $(this).autocomplete('search', $(this).val());
        });
        var searchInstance = $('#videoOrganizeSearch').autocomplete('instance');
        searchInstance.menu.element.addClass('videoOrganize-searchMenu');
        searchInstance._renderItem = function (ul, item) {
            if (item.noResults) {
                return $('<li>', {class: 'ui-state-disabled'}).append($('<div>').text(videoOrganizeText.noResults)).appendTo(ul);
            }
            var image = '';
            try {
                image = item.videosURL.jpg.url;
            } catch (e) {
                image = '';
            }
            var inList = $('#sortable > li[data-videos-id="' + parseInt(item.id, 10) + '"]').length > 0;
            var $text = $('<div>', {class: 'videoOrganize-info'}).append(
                $('<span>', {class: 'videoOrganize-title'}).text(item.title),
                $('<div>', {class: 'videoOrganize-meta'}).append(videoOrganizeStatusLabel(item.status))
            );
            if (inList) {
                $text.find('.videoOrganize-meta').prepend($('<span>', {class: 'label label-default'}).text(videoOrganizeText.already));
            }
            return $('<li>').append(
                $('<div>', {class: 'videoOrganize-result'}).append(videoOrganizeThumb(image), $text)
            ).appendTo(ul);
        };
    });
</script>
<?php
$page->print();
?>
