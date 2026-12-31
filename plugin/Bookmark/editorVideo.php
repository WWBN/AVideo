<?php
require_once '../../videos/configuration.php';

$videos_id = getVideos_id();

if (empty($videos_id)) {
    forbiddenPage('videos_id is required');
}

require_once $global['systemRootPath'] . 'objects/video.php';
require_once $global['systemRootPath'] . 'plugin/Bookmark/Bookmark.php';
$_video = new Video('', '', $videos_id);

if (!Video::canEdit($videos_id)) {
    forbiddenPage('You cannot edit this video');
}


$video = Video::getVideo($videos_id, "", true);
$bookmarkVideoId = intval($videos_id);
$chapterDuration = intval($video['duration_in_seconds'] ?? 0);
if ($chapterDuration <= 0 && !empty($video['duration'])) {
    $chapterDuration = max(0, intval(parseDurationToSeconds($video['duration'])));
}
$transcriptChapters = Bookmark::getSuggestedChapters($videos_id, $chapterDuration);
$poster = Video::getPathToFile("{$video['filename']}.jpg");
$isModeYouTube = true;
$_page = new Page(array('Edit Bookmark'));
$_page->setExtraStyles(
    array(
        'view/css/DataTables/datatables.min.css',
        'node_modules/video.js/dist/video-js.min.css'
    )
);
$_page->setExtraScripts(
    array(
        'node_modules/video.js/dist/video.min.js',
        'view/js/videojs-persistvolume/videojs.persistvolume.js',
        'view/js/BootstrapMenu.min.js',
        'view/css/DataTables/datatables.min.js',
    )
);
?>
<style>
    .chapter-editor-page { max-width: 100%; overflow-x: hidden; }
    .chapter-editor-page video, .chapter-editor-page img, .chapter-editor-page iframe { max-width: 100%; }
    #suggestedChapters { overflow-wrap: anywhere; max-width: 100%; }
    #suggestedChapters [hidden] { display: none; }
    .chapter-draft-row, .chapter-draft-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .75em;
        margin-top: .75em;
    }
    .chapter-draft-row input { flex: 1 1 12em; min-width: 0; }
    #chapterDuration { max-width: 12em; }
    #suggestedChapters .btn { white-space: normal; max-width: 100%; }
    @media (max-width: 599px) {
        .chapter-draft-row input, #suggestedChapters .btn { flex-basis: 100%; width: 100%; }
        #suggestedChapters .btn { min-height: 44px; }
        #chapterDuration { max-width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) {
        #suggestedChapters .btn, #suggestedChapters input { transition: none; }
    }
</style>
<div class="container chapter-editor-page">
    <?php
   include $global['systemRootPath'] . 'view/include/video.php';
    ?>
    <div class="panel panel-default">
        <div class="panel-body">
            <div class="row">
                <div class="col-sm-12">
                    <div class="row">
                        <div class="col-sm-2">
                            <label for="currentTime"><?php echo __("Current Time"); ?>:</label>
                            <input class="form-control" type="text" id="currentTime">
                        </div>
                        <div class="col-sm-10">
                            <label for="subtitle"><?php echo __("Text"); ?>:</label>
                            <div class="input-group">
                                <input type="text" class="form-control" placeholder="<?php echo __("Text"); ?>" id="subtitle">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" id="addBookmarkButton"><?php echo __("Add"); ?></button>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div id="suggestedChapters">
                        <div id="chapterSuggestionControls" class="chapter-draft-actions" hidden>
                            <?php if ($chapterDuration <= 0 && empty($transcriptChapters)) { ?>
                                <label for="chapterDuration"><?php echo htmlspecialchars(__('Duration'), ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars(__('Seconds'), ENT_QUOTES, 'UTF-8'); ?>)</label>
                                <input type="number" class="form-control" id="chapterDuration" min="1" max="2147483647" step="1" required disabled>
                            <?php } ?>
                            <button type="button" id="suggestChaptersButton" class="btn btn-default"><?php echo htmlspecialchars(__('Suggest chapters'), ENT_QUOTES, 'UTF-8'); ?></button>
                        </div>
                        <div id="chapterDraft" hidden>
                            <div id="chapterDraftRows"></div>
                            <div class="chapter-draft-actions">
                                <button type="button" id="acceptChapters" class="btn btn-primary"><?php echo htmlspecialchars(__('Accept'), ENT_QUOTES, 'UTF-8'); ?></button>
                                <button type="button" id="cancelChapters" class="btn btn-default"><?php echo htmlspecialchars(__('Cancel'), ENT_QUOTES, 'UTF-8'); ?></button>
                            </div>
                        </div>
                        <div id="chapterStatus" role="status" aria-live="polite" tabindex="-1"></div>
                    </div>
                    <hr>
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="list-group" id="bookmarksList">
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

</div>

<script>
    var bookmarksArray = [];
    var allBookmarksArray = [];
    var indexEditing = -1;
    // Suggested from the subtitles; empty when the video has none.
    var transcriptChapters = <?php echo json_encode($transcriptChapters, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;

    function getTimeIndex(time) {
        for (var i = 0; i < bookmarksArray.length; i++) {
            if (bookmarksArray[i].start <= time && bookmarksArray[i].end >= time) {
                return i;
            }
        }
    }

    function setTime(time) {
        $('#currentTime').val(secondsToTime(time));

    }

    function setPosition(time) {
        player.pause();
        player.currentTime(time);
        setTime(time);
    }

    function saveBookmark(time, name) {
        return $.ajax({
            url: webSiteRootURL+'plugin/Bookmark/page/bookmarkSave.json.php',
            data: {
                videos_id: <?php echo $bookmarkVideoId; ?>,
                timeInSeconds: time,
                name: name
            },
            dataType: 'json',
            type: 'post'
        });
    }

    function addBookmark() {
        if ($('#addBookmarkButton').prop('disabled')) {
            return;
        }
        $('#chapterSuggestionControls').prop('hidden', true);
        $('#chapterStatus').empty();
        modal.showPleaseWait();
        saveBookmark(timeToSeconds($('#currentTime').val()), $('#subtitle').val())
            .done(function(response) {
                if (response && response.error === false) {
                    loadBookmark();
                } else {
                    bookmarkRequestFailed(response);
                }
            }).fail(function(xhr) {
                bookmarkRequestFailed(xhr.responseJSON);
            });
    }

    function bookmarkRequestFailed(response) {
        modal.hidePleaseWait();
        $('#chapterStatus').text(response?.msg || __('Request failed'));
        updateChapterControls();
    }

    function suggestedChapterTimes(duration) {
        if (!Number.isSafeInteger(duration) || duration <= 0 || duration > 2147483647) {
            return [];
        }
        var step = [10, 15, 30, 60, 120, 300, 600].find(function(seconds) {
            return duration <= seconds * 10;
        }) || Math.ceil(duration / 10);
        var times = [];
        for (var time = 0; time < duration; time += step) {
            times.push(time);
        }
        return times;
    }

    function updateChapterControls() {
        var drafting = !$('#chapterDraft').prop('hidden');
        var available = <?php echo json_encode(AVideoPlugin::isEnabledByName('Bookmark') ? true : false); ?> &&
            Array.isArray(allBookmarksArray.rows) && !bookmarksArray.length && !drafting;
        $('#chapterSuggestionControls').prop('hidden', !available);
        $('#chapterDuration').prop('disabled', !available);
        $('#addBookmarkButton, #subtitle').prop('disabled', drafting);
    }

    function closeChapterDraft() {
        $('#chapterDraftRows').empty();
        $('#chapterDraft').prop('hidden', true);
        $('#chapterStatus').empty();
        updateChapterControls();
        if ($('#chapterSuggestionControls').prop('hidden')) {
            $('#addBookmarkButton').trigger('focus');
        } else {
            $('#suggestChaptersButton').trigger('focus');
        }
    }

    function suggestChapters() {
        if (!Array.isArray(allBookmarksArray.rows) || bookmarksArray.length || !$('#chapterDraft').prop('hidden')) {
            return;
        }
        var durationInput = document.getElementById('chapterDuration');
        if (durationInput && !durationInput.reportValidity()) {
            return;
        }
        var duration = durationInput ? durationInput.valueAsNumber : <?php echo intval($chapterDuration); ?>;
        var chapters = transcriptChapters.length ? transcriptChapters : suggestedChapterTimes(duration).map(function(time) {
            return {time: time, title: ''};
        });
        if (!chapters.length) {
            $('#chapterStatus').text(__('Invalid duration'));
            return;
        }
        var rows = $('#chapterDraftRows').empty();
        chapters.forEach(function(chapter, index) {
            var time = chapter.time;
            var stamp = Math.floor(time / 60) + ':' + String(time % 60).padStart(2, '0');
            var row = $('<div>').addClass('chapter-draft-row').data('time', time).appendTo(rows);
            $('<span>').addClass('chapter-draft-time').text(stamp).appendTo(row);
            $('<input type="text" required>').addClass('form-control')
                .attr('aria-label', __('Chapter') + ' ' + stamp)
                .val(chapter.title || __('Part') + ' ' + (index + 1)).appendTo(row);
            $('<button type="button">').addClass('btn btn-default').text(__('Remove'))
                .attr('aria-label', __('Remove') + ' ' + stamp).appendTo(row);
        });
        $('#chapterStatus').text(transcriptChapters.length ?
            __('Suggested from the subtitles. Review the names before accepting.') :
            __('No subtitles to use, so the video was divided into equal parts. Rename them before accepting.'));
        $('#chapterDraft').prop('hidden', false);
        updateChapterControls();
        rows.find('input').first().trigger('focus');
    }

    function removeChapterDraftRow() {
        var row = $(this).closest('.chapter-draft-row');
        var next = row.next().length ? row.next() : row.prev();
        row.remove();
        if (next.length) {
            next.find('input').trigger('focus');
        } else {
            closeChapterDraft();
        }
    }

    async function acceptChapters() {
        var rows = $('#chapterDraftRows .chapter-draft-row').toArray();
        if (!rows.length || $('#acceptChapters').prop('disabled')) {
            return;
        }
        for (var row of rows) {
            var input = row.querySelector('input');
            if (!input.value.trim()) {
                $('#chapterStatus').text(__('Enter a chapter name'));
                input.focus();
                return;
            }
        }
        $('#chapterDraft').find('button, input').prop('disabled', true);
        $('#chapterStatus').empty();
        modal.showPleaseWait();
        var saved = 0;
        try {
            for (var item of rows) {
                var response = await saveBookmark($(item).data('time'), item.querySelector('input').value.trim());
                if (!response || response.error !== false) {
                    throw new Error(response?.msg || __('Request failed'));
                }
                saved++;
            }
            $('#chapterDraftRows').empty();
            $('#chapterDraft').prop('hidden', true);
            $('#chapterStatus').text(__('Saved'));
            loadBookmark();
        } catch (error) {
            // Each successful POST is permanent. Keep only the unsaved rows editable for retry.
            rows.slice(0, saved).forEach(function(item) { item.remove(); });
            var message = error.responseJSON?.msg || error.message || __('Request failed');
            $('#chapterStatus').text((saved ? __('Saved') + ' ' + saved + '. ' : '') + message);
            if (saved) {
                loadBookmark();
            } else {
                modal.hidePleaseWait();
            }
        } finally {
            $('#chapterDraft').find('button, input').prop('disabled', false);
            $('#chapterStatus').trigger('focus');
        }
    }

    function createList() {
        $("#bookmarksList").empty();

        bookmarksArray.sort(function(a, b) {
            return b.timeInSeconds - a.timeInSeconds;
        });

        for (i = bookmarksArray.length; i > 0; i--) {
            var index = i - 1;
            $("#bookmarksList").append('<div class="list-group-item list-group-item-action subtitleItem" bookmarkId="' + bookmarksArray[index].id + '" index="' + index + '" id="subtitleItem' + index + '">' +
                '<small class=\'text-muted\'>' + secondsToTime(bookmarksArray[index].timeInSeconds) + "</small> - " + bookmarksArray[i - 1].name +
                '<button class=\'btn btn-danger pull-right deleteBookmark btn-sm btn-xs\'><i class=\'fa fa-trash\'></i></button>' +
                '<button class=\'btn btn-primary pull-right editBookmark btn-sm btn-xs\'><i class=\'fa fa-edit\'></i></button>' +
                '</div>');
        }

        $('.editBookmark').click(function() {
            var li = $(this).closest('div');
            var index = $(li).attr('index');
            $('.subtitleItem').removeClass('active');
            $('#subtitleItem' + index).addClass('active');
            setPosition(bookmarksArray[index].timeInSeconds);
            $('#subtitle').val(bookmarksArray[index].name);
            indexEditing = index;
            return false;
        });

        $('.deleteBookmark').click(function() {
            modal.showPleaseWait();
            var li = $(this).closest('div');
            var index = $(li).attr('index');
            var id = $(li).attr('bookmarkId');
            $.ajax({
                url: webSiteRootURL+'plugin/Bookmark/page/bookmarkDelete.json.php',
                data: {
                    "id": id
                },
                type: 'post',
                success: function(response) {
                    loadBookmark();
                    modal.hidePleaseWait();
                }
            });
        });

    }


    function loadBookmark() {
        allBookmarksArray = [];
        updateChapterControls();
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL+'plugin/Bookmark/getBookmarks.json.php?videos_id=<?php echo $bookmarkVideoId; ?>',
            dataType: 'json',
            success: function(response) {
                if (!response || response.error || !Array.isArray(response.rows)) {
                    bookmarkRequestFailed(response);
                    return;
                }
                allBookmarksArray = response;
                bookmarksArray = response.rows;
                createList();
                updateChapterControls();
                modal.hidePleaseWait();
            },
            error: function(xhr) {
                bookmarkRequestFailed(xhr.responseJSON);
            }
        });
    }


    $(document).ready(function() {

        loadBookmark();

        $('#suggestChaptersButton').on('click', suggestChapters);
        $('#cancelChapters').on('click', closeChapterDraft);
        $('#acceptChapters').on('click', acceptChapters);
        $('#chapterDraftRows').on('click', 'button', removeChapterDraftRow);
        $('#suggestedChapters').on('keydown', 'input', function(event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                event.stopPropagation();
                if (this.id === 'chapterDuration') {
                    suggestChapters();
                }
            }
        });

        $('#addBookmarkButton').click(function() {
            addBookmark();
        });

        $('#currentTime').change(function() {
            setPosition(timeToSeconds($('#currentTime').val()));
        });
        $('#subtitle').keydown(function(e) {
            if (e.keyCode == 13) {
                addBookmark();
            } else if ($('#subtitle').val() != '') {
                player.pause();
            } else {
                playerPlay(0);
            }
        });

        if (typeof player === 'undefined' && $('#mainVideo').length) {
            try {
                player = videojs('mainVideo'<?php echo PlayerSkins::getDataSetup(); ?>);
            } catch (error) {
                player = videojs('mainVideo');
            }
        }
        player.on('timeupdate', function() {
            setTime(this.currentTime());
        });

        setInterval(function() {
            if (!player.paused()) {
                var index = getTimeIndex(player.currentTime());
                $('.subtitleItem').removeClass('active');
                $('#subtitleItem' + index).addClass('active');
                if (typeof bookmarksArray[index] !== 'undefined') {
                    $('#subtitle').val(bookmarksArray[index].name);
                }
            }
        }, 500);
    });
</script>

<?php
$_page->print();
?>
