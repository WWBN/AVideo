<?php
$commentListsOnly = !empty($commentListsOnly);
if (!$commentListsOnly) {
    $videos_id = getVideos_id();
    $include = AVideoPlugin::getCommentsIncludeFile($videos_id);
    if (!empty($include)) {
        include $include;
        return;
    }
}

if ($commentListsOnly || User::canSeeCommentTextarea()) {
    if (!empty($advancedCustom->commentsNoIndex)) {
        echo "<!-- advancedCustom->commentsNoIndex-->";
    }
    echo '<link rel="stylesheet" href="' . getURL('view/css/comments.css') . '">';
    $commentTemplate = file_get_contents($global['systemRootPath'] . 'view/videoComments_template.php');
    $commentTemplate = json_encode(str_replace('{copyLinkText}', htmlspecialchars(__('Copy link'), ENT_QUOTES, 'UTF-8'), $commentTemplate));
    if ($commentListsOnly) {
        // My Comments has multiple lists and a popup composer, without a new top-level comment.
        ?>
        <div hidden><textarea class="form-control" rows="3" id="comment" aria-label="<?php echo __('Comment'); ?>"></textarea></div>
        <script>
            var commentsmaxlen = <?php echo intval($advancedCustom->commentsMaxLength ?? 0) ?: 200; ?>;
            var commentVideos_id = 0;
            var uploadCommentImageURL = webSiteRootURL + 'view/mini-upload-form/imageUpload.json.php';
        </script>
        <?php
    } else {
        include $global['systemRootPath'] . 'view/videoComments_textarea.php';
        $class = '';
        if (!empty($advancedCustom->removeThumbsUpAndDown)) {
            $class = 'removeThumbsUpAndDown';
        }
        if (!User::canComment()) {
            $class .= ' canNotComment';
        } else {
            $class .= ' canComment';
        }
        if (!User::isLogged()) {
            $class .= ' userNotLogged';
        } else {
            $class .= ' userLogged';
        }
        if (empty(getVideos_id())) {
            $class .= ' noVideosId';
        } else {
            $class .= ' withVideosId';
        }
    ?>

        <h3 id="commentsHeading" class="commentsHeading">
            <i class="far fa-comments" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars(__('Comments'), ENT_QUOTES, 'UTF-8'); ?></span>
            <span id="commentsCount" class="badge" aria-hidden="false" style="display:none"></span>
        </h3>
        <div id="commentSortToggle" class="btn-group" role="group" aria-label="<?php echo htmlspecialchars(__('Sort by'), ENT_QUOTES, 'UTF-8'); ?>">
            <button type="button" class="btn btn-default" data-sort="likes" aria-pressed="false" aria-controls="commentsArea"><?php echo htmlspecialchars(__('Most popular'), ENT_QUOTES, 'UTF-8'); ?></button>
            <button type="button" class="btn btn-default active" data-sort="created" aria-pressed="true" aria-controls="commentsArea"><?php echo htmlspecialchars(__('Newest'), ENT_QUOTES, 'UTF-8'); ?></button>
        </div>
        <div id="commentsArea" class="commentsList <?php echo $class; ?>"></div>
        <div class="text-center">
            <div id="commentStatus" class="commentStatus text-muted" role="status" aria-live="polite"></div>
            <button type="button" class="btn btn-default commentLoadMore" onclick="getComments(0, lastLoadedPage+1);" id="commentLoadMoreBtn"> <?php echo __('Load More'); ?></button>
        </div>
    <?php } ?>
    <script>
        var commentTemplate = <?php echo $commentTemplate; ?>;

        function updateTextareaMaxLength(textareaSelector) {
            var textarea = $(textareaSelector);
            var currentText = textarea.val();
            var result = countMarkdownImagesAndCharacters(currentText);

            // Set the new max length for the textarea
            var newMaxLength = commentsmaxlen + result.totalCharacters;
            textarea.attr('maxlength', newMaxLength);

            console.log('Updated max length:', newMaxLength);
        }

        function countMarkdownImagesAndCharacters(inputString) {
            // Regular expression to match Markdown image syntax
            var markdownImageRegex = /!\[.*?\]\(.*?\)/g;

            // Find all matches in the input string
            var matches = inputString.match(markdownImageRegex);

            // Number of images found
            var numberOfImages = matches ? matches.length : 0;

            // Total number of characters for all Markdown images
            var totalCharacters = 0;

            if (matches) {
                matches.forEach(function(match) {
                    totalCharacters += match.length;
                });
            }

            return {
                numberOfImages: numberOfImages,
                totalCharacters: totalCharacters
            };
        }

        function commentSelector(id) {
            return typeof refreshMyComments === 'function' ? '.myCommentsTabArea [data-comment-id="' + id + '"]' : '#comment_' + id;
        }

        function popupCommentTextarea(comments_id, html) {
            if (typeof refreshMyComments === 'function') {
                commentVideos_id = Number($(commentSelector(comments_id)).first().attr('data-video-id')) || 0;
            }
            var span = document.createElement("span");
            var commentTextArea = $('#comment').clone();
            $(commentTextArea).attr('id', 'popupCommentTextarea');
            $(commentTextArea).val(html || '');

            // Add image upload button and input
            var uploadButton = $('<button class="btn btn-primary" id="uploadImageBtnPopup" style="margin-top: 10px;"><i class="fas fa-image"></i> ' + __('Upload Image') + '</button>');
            var fileInput = $('<input type="file" id="commentImageInputPopup" accept="image/jpeg, image/png, image/gif" style="display: none;">');

            $(span).append(commentTextArea);
            $(span).append(fileInput);
            $(span).append(uploadButton);

            swal({
                title: <?php printJSString('Comment'); ?>,
                content: span,
                dangerMode: true,
                buttons: {
                    cancel: "Cancel",
                    comment: {
                        text: <?php printJSString('Comment'); ?>,
                        value: "comment",
                        className: "btn-success",
                    },
                }
            }).then(function(value) {
                console.log(value);
                switch (value) {
                    case "comment":
                        if (!empty(html)) {
                            saveEditedComment(comments_id);
                        } else {
                            replyComment(comments_id);
                        }
                        break;
                }
            });

            // Initial update of max length based on content
            updateTextareaMaxLength('#popupCommentTextarea');

            // Monitor changes to the textarea content to update max length
            $('#popupCommentTextarea').on('input', function() {
                updateTextareaMaxLength('#popupCommentTextarea');
            });

            // Image Upload Logic
            $('#uploadImageBtnPopup').on('click', function() {
                $('#commentImageInputPopup').click();
            });

            $('#commentImageInputPopup').on('change', function() {
                var fileInput = this.files[0];
                if (fileInput) {
                    var formData = new FormData();
                    formData.append('comment_image', fileInput);
                    formData.append('videos_id', commentVideos_id); // Send the video ID
                    commentUploadImagePopup(formData);
                }
            });

            $('#popupCommentTextarea').on('dragover', function(e) {
                e.preventDefault();
            }).on('drop', function(e) {
                e.preventDefault();
                var files = e.originalEvent.dataTransfer.files;
                if (files.length) {
                    var fileInput = files[0];
                    var formData = new FormData();
                    formData.append('comment_image', fileInput);
                    formData.append('videos_id', commentVideos_id); // Send the video ID
                    commentUploadImagePopup(formData);
                }
            });
        }

        function commentUploadImagePopup(formData) {
            modal.showPleaseWait();
            $.ajax({
                url: uploadCommentImageURL,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    modal.hidePleaseWait();
                    var result = JSON.parse(response);
                    if (!result.error) {
                        $('#popupCommentTextarea').val($('#popupCommentTextarea').val() + result.commentText);
                        updateTextareaMaxLength('#popupCommentTextarea'); // Update max length after adding image
                    } else {
                        avideoAlertError(result.msg);
                    }
                },
                error: function(xhr) {
                    modal.hidePleaseWait();
                    avideoAlertError((xhr && xhr.responseJSON && xhr.responseJSON.msg) || 'An error occurred while uploading the image');
                }
            });
        }


        function getCommentTemplate(itemsArray) {
            var template = commentTemplate;
            for (var search in itemsArray) {
                var replace = itemsArray[search];

                if (typeof replace == 'boolean') {
                    if (search == 'userCanAdminComment') {
                        if (replace) {
                            replace = 'userCanAdminComment';
                        } else {
                            replace = 'userCanNotAdminComment';
                        }
                    } else if (search == 'userCanEditComment') {
                        if (replace) {
                            replace = 'userCanEditComment';
                        } else {
                            replace = 'userCanNotEditComment';
                        }
                    }
                } else if (search == 'myVote') {
                    if (replace == '1') {
                        replace = 'myVote1';
                    } else if (replace == '-1') {
                        replace = 'myVote-1';
                    } else {
                        replace = 'myVote0';
                    }
                }

                if (typeof replace !== 'string' && typeof replace !== 'number') {
                    continue;
                }
                if (search == 'pin') {
                    if (!empty(replace)) {
                        replace = 'isPinned';
                    } else {
                        replace = 'isNotPinned';
                    }
                }
                template = template.replace(new RegExp('{' + search + '}', 'g'), replace);
            }
            template = template.replace(new RegExp('{replyText}', 'g'), <?php printJSString('Reply') ?>);
            template = template.replace(new RegExp('{viewAllRepliesText}', 'g'), <?php printJSString('View all replies') ?>);
            template = template.replace(new RegExp('{hideRepliesText}', 'g'), <?php printJSString('Hide Replies') ?>);
            template = template.replace(new RegExp('{likes}', 'g'), 0);
            template = template.replace(new RegExp('{dislikes}', 'g'), 0);
            template = template.replace(new RegExp('{myVote}', 'g'), 'myVote0');

            if (!empty(itemsArray.comments_id_pai)) {
                template = template.replace(new RegExp('{isResponse}', 'g'), 'isResponse');
            } else {
                template = template.replace(new RegExp('{isResponse}', 'g'), 'isNotResponse');
            }

            return template;
        }

        function processCommentRow(itemsArray) {
            if (typeof itemsArray === 'function') {
                return false;
            }
            if (!empty(itemsArray.comments_id_pai)) {
                itemsArray.isAResponse = 'isAResponse';
            } else {
                itemsArray.isAResponse = 'isNotAResponse';
            }
            itemsArray.videoLink = '#';
            itemsArray.videoTitle = '';
            if (typeof itemsArray.video != 'undefined' && !empty(itemsArray.video)) {
                itemsArray.videoLink = itemsArray.video.link;
                itemsArray.videoTitle = itemsArray.video.title;
            }
            var template = getCommentTemplate(itemsArray);
            template = $(template);
            if (typeof refreshMyComments === 'function') {
                // A comment can appear in multiple tabs. Keep its ID local to each list.
                template.removeAttr('id').attr('data-comment-id', itemsArray.id).attr('data-video-id', itemsArray.videos_id);
            }
            var repliesAreaSelector = '> div.media-body > div.repliesArea';
            if (typeof itemsArray.responses != 'undefined' && itemsArray.responses.length > 0) {
                template.find('> .media-body > .commentsButtonsGroup > .allReplies').removeClass('isNotOpen').addClass('isOpen');
                for (var i in itemsArray.responses) {
                    var row = itemsArray.responses[i];
                    if (typeof row === 'function') {
                        continue;
                    }
                    //console.log('getComments', comments_id, page, typeof row);
                    var templateRow = processCommentRow(row);
                    template.find(repliesAreaSelector).removeClass('isNotOpen').addClass('isOpen').append(templateRow);
                }
            } else {
                if (typeof refreshMyComments === 'function') {
                    template.find('> .media-body > .commentsButtonsGroup > .allReplies').remove();
                } else {
                    $('#comment_' + itemsArray.id + ' > div.media-body > .commentText').html(itemsArray.commentHTML);
                }
            }

            return template;
        }

        function addComment(itemsArray, comments_id, append) {

            var template = processCommentRow(itemsArray);
            if (template) {
                linkifyCommentTimestamps(template);
            }
            var selector = '#commentsArea ';

            if (!empty(comments_id)) {
                selector = '#comment_' + comments_id + ' > div.media-body > div.repliesArea ';
            }

            var element = '#comment_' + itemsArray.id;
            if ($(element).length) {
                $(element).replaceWith(template);
            } else {
                if (append) {
                    $(selector).append(template);
                } else {
                    $(selector).prepend(template);
                }

            }
            return true;
        }

        function toogleReplies(comments_id, t) {
            var selector = $(t).closest('.commentsButtonsGroup').siblings('.repliesArea');
            if ($(selector).is(':empty')) {
                getComments(comments_id, 1);
            }

            if ($(t).hasClass('isOpen')) {
                $(t).removeClass('isOpen');
                $(t).addClass('isNotOpen');
                $(selector).slideUp();
            } else {
                $(t).removeClass('isNotOpen');
                $(t).addClass('isOpen');
                $(selector).slideDown();
            }
        }

        var lastLoadedPage = 0;
        var commentSort = 'created';
        var commentsWereFiltered = false;
        var commentRequests = {};
        var targetCommentId = 0;
        var targetHandled = false;
        var commentTargetAttempts = 0;
        var commentTargetParents = new Set();
        var commentTargetWaiting = 0;
        var commentHighlightTimer;
        var commentsHaveMore = false;
        var commentTargetMissing = false;
        var commentsTotal = null;

        function updateCommentsCount(total) {
            var count = typeof total === 'string' && /^\d+$/.test(total) ? Number(total) : total;
            commentsTotal = Number.isSafeInteger(count) ? Math.max(0, count) : null;
            $('#commentsCount').text(commentsTotal || 0).toggle(commentsTotal > 0);
        }

        function setCommentPageCount(response, page, hasMore) {
            var size = Number(response.rowCount);
            var expected = Math.min(size, Number(response.total) - (page - 1) * size);
            var incomplete = commentsWereFiltered || response.rows.length < expected || (page > 1 && commentsTotal === null);
            if (incomplete) {
                updateCommentsCount(hasMore ? null : $('#commentsArea > .commentCard').length);
            } else {
                updateCommentsCount(response.total);
            }
        }

        function copyCommentLink(event) {
            event.stopPropagation();
            var id = this.dataset.copyCommentId;
            var videoId = this.dataset.videosId;
            if (!/^[1-9]\d*$/.test(id) || !/^[1-9]\d*$/.test(videoId) ||
                !Number.isSafeInteger(Number(id)) || !Number.isSafeInteger(Number(videoId))) return;

            var url = webSiteRootURL + 'video/' + videoId + '#comment_' + id;
            if (window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                return navigator.clipboard.writeText(url).then(function() {
                    avideoToastSuccess(<?php echo json_encode(__('Copied!')); ?>);
                }, function() {
                    copyToClipboard(url);
                });
            }
            copyToClipboard(url);
        }

        function parseCommentHash() {
            if (typeof refreshMyComments === 'function') return 0;
            var match = /^#comment_(\d+)$/.exec(location.hash);
            var id = match ? Number(match[1]) : 0;
            return Number.isSafeInteger(id) ? id : 0;
        }

        function resetCommentTarget() {
            clearTimeout(commentHighlightTimer);
            $('#commentsArea .commentHighlight').removeClass('commentHighlight');
            if (commentTargetMissing) $('#commentStatus').text('');
            commentTargetMissing = false;
            targetCommentId = parseCommentHash();
            targetHandled = false;
            commentTargetAttempts = 0;
            commentTargetParents.clear();
            commentTargetWaiting = 0;
            resolveCommentTarget();
        }

        function openCommentThread(area) {
            area.stop(true, true).removeClass('isNotOpen').addClass('isOpen').show();
            area.siblings('.commentsButtonsGroup').children('.allReplies').removeClass('isNotOpen').addClass('isOpen');
        }

        function resolveCommentTarget() {
            if (!targetCommentId || targetHandled || !lastLoadedPage || commentRequests[0] || commentTargetWaiting) return;
            var card = $('#commentsArea .commentCard#comment_' + targetCommentId);
            if (card.length) {
                targetHandled = true;
                openCommentThread(card.parents('.repliesArea'));
                card.attr('tabindex', '-1').addClass('commentHighlight');
                var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                // A parent card includes its expanded replies. Keep the comment itself in view.
                var block = card[0].offsetHeight > window.innerHeight - 80 ? 'start' : 'center';
                card[0].scrollIntoView({block: block, behavior: reduced ? 'auto' : 'smooth'});
                card[0].focus({preventScroll: true});
                commentHighlightTimer = setTimeout(function() {
                    card.removeClass('commentHighlight');
                }, 3000);
                return;
            }

            if (commentTargetAttempts < 50) {
                if (commentsHaveMore) {
                    commentTargetAttempts++;
                    getComments(0, lastLoadedPage + 1);
                    return;
                }
                // A list page can already contain some or all of a thread's replies.
                var buttons = $('#commentsArea .commentCard > .media-body > .commentsButtonsGroup > .allReplies:not(.totalReplies0)');
                for (var i = 0; i < buttons.length; i++) {
                    var button = $(buttons[i]);
                    var parentId = Number(button.closest('.commentCard').attr('id').slice(8));
                    if (!Number.isSafeInteger(parentId) || parentId <= 0 || commentTargetParents.has(parentId)) continue;
                    var area = button.closest('.commentsButtonsGroup').siblings('.repliesArea');
                    var total = Number(button.find('.total_replies').text());
                    if (!Number.isSafeInteger(total) || total <= area.children('.commentCard').length) continue;
                    commentTargetParents.add(parentId);
                    commentTargetWaiting = parentId;
                    commentTargetAttempts++;
                    openCommentThread(area);
                    getComments(parentId, 1, true);
                    return;
                }
            }
            targetHandled = true;
            if ($('#commentsArea .commentCard').length || commentsHaveMore) {
                commentTargetMissing = true;
                $('#commentStatus').text(<?php printJSString('Comment not found'); ?>);
            } else {
                $('#commentStatus').text(<?php printJSString('No comments yet'); ?>);
            }
        }

        function movePinnedCommentsFirst() {
            // A posted sort ignores pin on the server, so keep pinned cards first in every order.
            if (typeof document === 'undefined') return;
            var area = document.getElementById('commentsArea');
            if (!area || !area.querySelectorAll) return;
            var pins = area.querySelectorAll(':scope > .commentCard.isPinned');
            var next = area.firstElementChild;
            for (var i = 0; i < pins.length; i++) {
                if (pins[i] !== next) {
                    area.insertBefore(pins[i], next);
                } else {
                    next = next.nextElementSibling;
                }
            }
        }

        function changeCommentSort(sort) {
            if ((sort !== 'likes' && sort !== 'created') || sort === commentSort || commentRequests[0]) return;
            commentSort = sort;
            $('#commentSortToggle button').each(function() {
                var selected = this.dataset.sort === sort;
                $(this).toggleClass('active', selected).attr('aria-pressed', String(selected));
            });
            lastLoadedPage = 0;
            commentsHaveMore = false;
            commentsWereFiltered = false;
            $('#commentsArea').empty();
            $('#commentLoadMoreBtn').hide();
            getComments(0, 1);
        }

        function restoreCommentReplyOrder(row) {
            if (!Array.isArray(row.responses)) return;
            // The endpoint applies the posted sort recursively. An incomplete subset
            // must be loaded through the ordinary reply request when opened.
            if (Number(row.total_replies) > row.responses.length) {
                row.responses = [];
                return;
            }
            row.responses.sort(function(a, b) { return Number(b.id) - Number(a.id); });
            row.responses.forEach(restoreCommentReplyOrder);
        }

        function getComments(comments_id, page, forTarget) {
            var key = comments_id || 0;
            if (commentRequests[key]) return;
            commentRequests[key] = true;
            var loaded = false;
            var hasMore = false;
            var selector = comments_id ? '#comment_' + comments_id + ' > .media-body > .repliesArea' : '#commentsArea';
            var url = webSiteRootURL + 'objects/comments.json.php';
            url = addQueryStringParameter(url, 'video_id', typeof commentVideos_id === 'undefined' ? 0 : commentVideos_id);
            url = addQueryStringParameter(url, 'comments_id', comments_id);
            url = addQueryStringParameter(url, 'current', page);
            if (!comments_id) {
                commentTargetMissing = false;
                $('#commentLoadMoreBtn').prop('disabled', true);
                $('#commentStatus').text(<?php printJSString('Loading'); ?>);
                if (page <= 1 && typeof avideoSetContainerLoading === 'function') {
                    avideoSetContainerLoading('commentsArea', true, {clear: true, items: 3});
                }
            }
            function failed() {
                if (!comments_id) {
                    $('#commentStatus').text(<?php printJSString('An error occurred'); ?>);
                    $('#commentLoadMoreBtn').show();
                } else {
                    $('#comment_' + comments_id + ' > .media-body > .commentsButtonsGroup > .allReplies').removeClass('isOpen').addClass('isNotOpen');
                    if (forTarget) {
                        $(selector).removeClass('isOpen').addClass('isNotOpen');
                    } else {
                        avideoToastError(<?php printJSString('An error occurred'); ?>);
                    }
                }
            }
            var popular = !comments_id && commentSort === 'likes';
            $.ajax({
                url: url,
                method: popular ? 'POST' : 'GET',
                data: popular ? {sort: {likes: 'DESC', created: 'DESC', id: 'DESC'}} : undefined,
                dataType: 'json',
                success: function(response) {
                    if (!comments_id && typeof avideoSetContainerLoading === 'function') {
                        avideoSetContainerLoading('commentsArea', false);
                    }
                    if (!response || response.error || !Array.isArray(response.rows)) { failed(); return; }
                    if (page <= 1 && !forTarget) $(selector).empty();
                    // A filtered page can have more rows only if SQL returned a full page.
                    // The total also counts inactive authors, who are absent from the list.
                    var canContinue = response.hiddenRows > 0
                        ? response.rows.length + response.hiddenRows === response.rowCount
                        : response.rows.length > 0;
                    hasMore = canContinue && page * response.rowCount < response.total;
                    response.rows.forEach(function(row) {
                        if (popular) restoreCommentReplyOrder(row);
                        addComment(row, comments_id, true);
                    });
                    loaded = true;
                    if (!comments_id) {
                        movePinnedCommentsFirst();
                        lastLoadedPage = page;
                        commentsHaveMore = hasMore;
                        $('#commentLoadMoreBtn').toggle(hasMore);
                        commentsWereFiltered = response.hiddenRows > 0 || (page > 1 && commentsWereFiltered);
                        if (!forTarget && typeof setCommentPageCount === 'function') {
                            setCommentPageCount(response, page, hasMore);
                        }
                        var filteredEmpty = commentsWereFiltered && !hasMore && !$(selector).find('.commentCard').length;
                        $('#commentStatus').text(response.total == 0 || filteredEmpty ? <?php printJSString('No comments yet'); ?> : '');
                    }
                },
                error: failed,
                complete: function() {
                    delete commentRequests[key];
                    if (!comments_id) {
                        $('#commentLoadMoreBtn').prop('disabled', false);
                        if (typeof avideoSetContainerLoading === 'function') avideoSetContainerLoading('commentsArea', false);
                        // Release the request guard before asking for the next page.
                        if (loaded) resolveCommentTarget();
                    } else if (commentTargetWaiting === key) {
                        commentTargetWaiting = 0;
                        if (loaded && hasMore && commentTargetAttempts < 50 && !$('#commentsArea .commentCard#comment_' + targetCommentId).length) {
                            commentTargetAttempts++;
                            commentTargetWaiting = key;
                            getComments(key, page + 1, true);
                        } else {
                            resolveCommentTarget();
                        }
                    }
                }
            });
        }

        function saveComment() {
            return _saveComment($('#comment').val(), commentVideos_id, 0, 0);
        }

        function deleteComment(comments_id) {
            swal({
                title: "<?php echo __("Are you sure?"); ?>",
                text: "<?php echo __("You will not be able to recover this action!"); ?>",
                icon: "warning",
                buttons: true,
                dangerMode: true,
            }).then(function(willDelete) {
                if (willDelete) {

                    modal.showPleaseWait();
                    $.ajax({
                        url: webSiteRootURL + 'objects/commentDelete.json.php',
                        method: 'POST',
                        data: {
                            'id': comments_id
                        },
                        success: function(response) {
                            if (!response.error) {
                                if (typeof refreshMyComments === 'function') {
                                    refreshMyComments();
                                } else {
                                    var card = $('#comment_' + comments_id);
                                    if (typeof commentsTotal === 'number' && card.parent().is('#commentsArea')) {
                                        updateCommentsCount(commentsTotal - 1);
                                    }
                                    card.slideUp('fast', function() {
                                        $(this).remove();
                                    });
                                }
                            }
                            avideoResponse(response);
                            modal.hidePleaseWait();
                        },
                        error: function() {
                            modal.hidePleaseWait();
                            avideoToastError(<?php printJSString('An error occurred'); ?>);
                        }
                    });
                }
            });
        }

        function editComment(id) {
            modal.showPleaseWait();
            var url = webSiteRootURL + 'objects/comments.json.php';
            url = addQueryStringParameter(url, 'id', id);
            $.ajax({
                url: url,
                success: function(response) {
                    modal.hidePleaseWait();
                    if (response.error) {
                        avideoAlertError(response.msg);
                    } else {
                        console.log(response);
                        if (empty(response.rows)) {
                            avideoAlertError('No response from comments');
                        } else {
                            popupCommentTextarea(id, response.rows[0].commentPlain);
                        }
                    }
                },
                error: function() {
                    modal.hidePleaseWait();
                    avideoToastError(<?php printJSString('An error occurred'); ?>);
                }
            });

        }

        function saveEditedComment(id) {
            return _saveComment($('#popupCommentTextarea').val(), commentVideos_id, 0, id);
        }

        function replyComment(comments_id) {
            return _saveComment($('#popupCommentTextarea').val(), commentVideos_id, comments_id, 0);
        }

        var commentSavePending = false;
        function _saveComment(comment, video, comments_id, id) {
            if (commentSavePending) return;
            if (comment.trim().length > 5) {
                commentSavePending = true;
                $('#saveCommentBtn').prop('disabled', true);
                modal.showPleaseWait();
                $.ajax({
                    url: webSiteRootURL + 'objects/commentAddNew.json.php',
                    method: 'POST',
                    data: {
                        'comment': comment,
                        'video': video,
                        'comments_id': comments_id,
                        'id': id,
                        'comment_users_id': $('#comment_users_id').val()
                    },
                    success: function(response) {
                        avideoResponse(response);
                        if (!response.error) {
                            if (typeof refreshMyComments === 'function') {
                                refreshMyComments();
                            } else if (!empty(response.comment)) {
                                addComment(response.comment, response.replyed_to, false);
                                if (!comments_id && !id) {
                                    if (commentsWereFiltered || (typeof commentsTotal === 'number' && commentsTotal === 0)) {
                                        $('#commentStatus').text('');
                                    }
                                    if (typeof commentsTotal === 'number') {
                                        updateCommentsCount(commentsTotal + 1);
                                    }
                                }
                            }
                            $(comments_id || id ? '#popupCommentTextarea' : '#comment').val('');
                        }
                    },
                    error: function() { avideoToastError(<?php printJSString('An error occurred'); ?>); },
                    complete: function() {
                        commentSavePending = false;
                        $('#saveCommentBtn').prop('disabled', false);
                        modal.hidePleaseWait();
                    }
                });
            } else {
                avideoAlertError(<?php echo printJSString("Your comment must be bigger then 5 characters!"); ?>);
            }
        }

        function pinComment(comments_id) {
            modal.showPleaseWait();
            var url = webSiteRootURL + 'objects/commentPinToogle.json.php';
            url = addQueryStringParameter(url, 'comments_id', comments_id);
            $.ajax({
                url: url,
                success: function(response) {
                    avideoResponse(response);
                    if (!response.error) {
                        if (typeof refreshMyComments === 'function') {
                            refreshMyComments();
                        } else {
                            getComments(0, 1);
                        }
                    }
                    modal.hidePleaseWait();
                },
                error: function() {
                    modal.hidePleaseWait();
                    avideoToastError(<?php printJSString('An error occurred'); ?>);
                }
            });
        }

        function saveCommentLikeDislike(comments_id, like) {
            $.ajax({
                url: webSiteRootURL + 'objects/comments_like.json.php?like=' + like,
                method: 'POST',
                data: {
                    'comments_id': comments_id
                },
                success: function(response) {
                    var selector = commentSelector(comments_id);
                    $(selector).removeClass("myVote0 myVote1 myVote-1");
                    $(selector).addClass('myVote' + response.myVote);
                    $(selector + " > .media-body > .commentsButtonsGroup > .commentLikeBtn > small").attr('class', '');
                    $(selector + " > .media-body > .commentsButtonsGroup > .commentDislikeBtn > small").attr('class', '');

                    $(selector + " > .media-body > .commentsButtonsGroup > .commentLikeBtn > small").addClass('totalLikes' + response.likes);
                    $(selector + " > .media-body > .commentsButtonsGroup > .commentDislikeBtn > small").addClass('totalDislikes' + response.dislikes);

                    $(selector + " > .media-body > .commentsButtonsGroup > .commentLikeBtn > small").text(response.likes);
                    $(selector + " > .media-body > .commentsButtonsGroup > .commentDislikeBtn > small").text(response.dislikes);
                }
            });
        }

        function splitCommentTimestamps(text) {
            var parts = [], last = 0, m;
            // No lookbehind: older Safari treats it as a syntax error for the whole script.
            var re = /(^|[^\d:.])(?:(\d{1,2}):)?([0-5]?\d):([0-5]\d)(?![\d:])/g;
            while ((m = re.exec(text)) !== null) {
                var begin = m.index + m[1].length, end = m.index + m[0].length;
                if (begin > last) parts.push({text: text.slice(last, begin)});
                parts.push({text: text.slice(begin, end), seek: (m[2] ? Number(m[2]) * 3600 : 0) + Number(m[3]) * 60 + Number(m[4])});
                last = end;
            }
            if (last < text.length) parts.push({text: text.slice(last)});
            return parts;
        }

        function makeCommentTimestampLink(text, seek) {
            var a = document.createElement('a');
            a.className = 'commentTimestamp';
            a.setAttribute('href', '#');
            a.setAttribute('data-seek', String(seek));
            a.textContent = text;
            return a;
        }

        // Runs once on a detached comment card, before it is inserted in the page.
        function linkifyCommentTimestamps(root) {
            try {
                var hasPlayer = !!(document.getElementById('mainVideo') || window.player);
                root.find('.commentText').each(function() {
                    var box = this;
                    // Server-made links call player.currentTime() directly: swap them for ours or plain text.
                    Array.prototype.forEach.call(box.querySelectorAll('a[onclick*="player.currentTime"]'), function(a) {
                        var parts = splitCommentTimestamps(a.textContent.trim());
                        if (hasPlayer && parts.length === 1 && parts[0].seek !== undefined) {
                            a.replaceWith(makeCommentTimestampLink(a.textContent, parts[0].seek));
                        } else {
                            a.replaceWith(document.createTextNode(a.textContent));
                        }
                    });
                    if (!hasPlayer) return;
                    var walker = document.createTreeWalker(box, NodeFilter.SHOW_TEXT, null);
                    var nodes = [], node;
                    while ((node = walker.nextNode())) {
                        if (!node.parentNode.closest('a, code, pre, button')) nodes.push(node);
                    }
                    nodes.forEach(function(textNode) {
                        var parts = splitCommentTimestamps(textNode.nodeValue);
                        if (!parts.some(function(p) { return p.seek !== undefined; })) return;
                        var frag = document.createDocumentFragment();
                        parts.forEach(function(p) {
                            frag.appendChild(p.seek === undefined ? document.createTextNode(p.text) : makeCommentTimestampLink(p.text, p.seek));
                        });
                        textNode.parentNode.replaceChild(frag, textNode);
                    });
                });
            } catch (e) {
                console.log('linkifyCommentTimestamps', e);
            }
        }

        function initCommentTimestamps() {
            var pending = null;
            $('#commentsArea').on('click', 'a.commentTimestamp', function(e) {
                e.preventDefault();
                var p = window.player || (window.videojs && videojs.getPlayer && videojs.getPlayer('mainVideo'));
                var seek = Number(this.getAttribute('data-seek'));
                if (!p || typeof p.currentTime !== 'function' || !Number.isFinite(seek)) return;
                if (pending) {
                    pending();
                }
                function applySeek() {
                    var d = p.duration();
                    var target = Number.isFinite(d) && d > 0 ? Math.min(seek, d) : seek;
                    if (Math.abs(p.currentTime() - target) > 1) p.currentTime(target);
                }
                if (p.readyState() >= 1) {
                    applySeek();
                } else {
                    // Nothing is loaded before playback starts: seek once the media is known,
                    // and again when playing starts in case loading reset the position.
                    var onPlaying = function() {
                        if (pending) pending();
                        applySeek();
                    };
                    pending = function() {
                        pending = null;
                        p.off('loadedmetadata', applySeek);
                        p.off('playing', onPlaying);
                    };
                    p.on('loadedmetadata', applySeek);
                    p.one('playing', onPlaying);
                }
                var played = p.play();
                if (played && played.catch) played.catch(function() {});
                var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                if (p.el && p.el() && p.el().scrollIntoView) p.el().scrollIntoView({behavior: reduced ? 'auto' : 'smooth', block: 'nearest'});
            });
        }

        function addCommentCount(comments_id, total) {
            var selector = '#comment_' + comments_id + ' > .media-body > .commentsButtonsGroup .total_replies';
            $(selector).text(parseInt($(selector).text()) + total);
        }

        $(document).on('click', '.commentCopyLinkBtn', copyCommentLink);

        <?php if (!$commentListsOnly) { ?>
        $(document).ready(function() {
            $('#commentSortToggle button').on('click', function() {
                changeCommentSort(this.dataset.sort);
            });
            targetCommentId = parseCommentHash();
            $(window).off('hashchange.commentTarget').on('hashchange.commentTarget', resetCommentTarget);
            initCommentTimestamps();
            getComments(0, 1);
        });
        <?php } ?>
    </script>
<?php
    if (!empty($advancedCustom->commentsNoIndex)) {
        echo "<!--googleon: all-->";
    }
}
?>
