<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isLogged()) {
    forbiddenPage('Permission denied');
}
require_once $global['systemRootPath'] . 'objects/comment.php';
$userCanUpload = User::canUpload();
$userIsAdmin = User::isAdmin();
$_page = new Page(array('My Comments'));
echo getIncludeFileContent($global['systemRootPath'] . 'view/videoComments.php', ['commentListsOnly' => true]);
$listClasses = 'commentsList myCommentsTabArea userLogged';
$listClasses .= User::canComment() && User::canSeeCommentTextarea() ? ' canComment' : ' canNotComment';
if (!empty($advancedCustom->removeThumbsUpAndDown)) {
    $listClasses .= ' removeThumbsUpAndDown';
}
?>
<div class="container-fluid">
    <div class="panel panel-default" id="myCommentsPanel">
        <?php echo Page::getPanelHeader(__('My Comments'), 'fas fa-comments',
            getTourHelpButton('view/myComments.help.json') .
            '<button type="button" class="btn btn-primary" id="downloadCommentsBtn"><i class="fas fa-download" aria-hidden="true"></i> ' . __('Download') . '</button>'); ?>
        <div class="panel-body">
            <?php if ($userCanUpload || $userIsAdmin) { ?>
            <ul class="nav nav-tabs content-tabs" role="tablist">
                <li role="presentation" class="active">
                    <a href="#postedTab" aria-controls="postedTab" role="tab" data-toggle="tab">
                        <i class="fas fa-comment"></i>
                        <?php echo __('Comments I Wrote'); ?>
                        <span class="badge" id="postedBadge" style="display:none;"></span>
                    </a>
                </li>
                <?php if ($userCanUpload) { ?>
                <li role="presentation">
                    <a href="#receivedTab" aria-controls="receivedTab" role="tab" data-toggle="tab">
                        <i class="fas fa-inbox"></i>
                        <?php echo __('Comments on My Videos'); ?>
                        <span class="badge" id="receivedBadge" style="display:none;"></span>
                    </a>
                </li>
                <?php } ?>
                <?php if ($userIsAdmin) { ?>
                <li role="presentation">
                    <a href="#allTab" aria-controls="allTab" role="tab" data-toggle="tab">
                        <i class="fas fa-list"></i>
                        <?php echo __('All Comments'); ?>
                        <span class="badge" id="allBadge" style="display:none;"></span>
                    </a>
                </li>
                <?php } ?>
            </ul>
            <?php } ?>
            <div class="tab-content">
                <div role="tabpanel" class="tab-pane active" id="postedTab">
                    <div id="postedCommentsArea" class="<?php echo $listClasses; ?>"></div>
                    <div class="text-center" style="margin-top: 10px;">
                        <button type="button" class="btn btn-default commentLoadMore" data-comments="posted" id="postedLoadMoreBtn" style="display:none;">
                            <i class="fas fa-chevron-down" aria-hidden="true"></i> <span><?php echo __('Load More'); ?></span>
                        </button>
                    </div>
                </div>
                <?php if ($userCanUpload) { ?>
                <div role="tabpanel" class="tab-pane" id="receivedTab">
                    <div id="receivedCommentsArea" class="<?php echo $listClasses; ?>"></div>
                    <div class="text-center" style="margin-top: 10px;">
                        <button type="button" class="btn btn-default commentLoadMore" data-comments="received" id="receivedLoadMoreBtn" style="display:none;">
                            <i class="fas fa-chevron-down" aria-hidden="true"></i> <span><?php echo __('Load More'); ?></span>
                        </button>
                    </div>
                </div>
                <?php } ?>
                <?php if ($userIsAdmin) { ?>
                <div role="tabpanel" class="tab-pane" id="allTab">
                    <div id="allCommentsArea" class="<?php echo $listClasses; ?>"></div>
                    <div class="text-center" style="margin-top: 10px;">
                        <button type="button" class="btn btn-default commentLoadMore" data-comments="all" id="allLoadMoreBtn" style="display:none;">
                            <i class="fas fa-chevron-down" aria-hidden="true"></i> <span><?php echo __('Load More'); ?></span>
                        </button>
                    </div>
                </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
<script>
    var commentTabs = {
        posted: {page: 0, emptyMessage: <?php printJSString('You have not posted any comments yet.') ?>},
        received: {page: 0, emptyMessage: <?php printJSString('No comments on your videos yet.') ?>},
        all: {page: 0, emptyMessage: <?php printJSString('No comments found.') ?>}
    };

    function refreshMyComments() {
        var active = $('#myCommentsPanel .tab-pane.active').attr('id').replace(/Tab$/, '');
        Object.keys(commentTabs).forEach(function(type) {
            commentTabs[type].page = 0;
            $('#' + type + 'Badge').hide();
        });
        loadMyComments(active);
    }

    // A tab advances only after its page has been received. Failed pages stay retryable.
    function loadMyComments(type) {
        var state = commentTabs[type];
        if (!state || state.loading) {
            return;
        }
        var page = state.page + 1;
        var area = '#' + type + 'CommentsArea';
        var button = $('#' + type + 'LoadMoreBtn');
        state.loading = true;
        button.prop('disabled', true);
        if (page === 1) {
            avideoSetContainerLoading(area, true, {clear: true, items: 4});
        }
        function retry(message) {
            button.find('span').text(<?php printJSString('Retry') ?>);
            button.show();
            avideoToastError(message || <?php printJSString('Error loading comments') ?>);
        }
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'objects/myComments.json.php',
            data: {type: type, comments_id: 0, current: page},
            dataType: 'json',
            success: function(response) {
                if (!response || response.error || !Array.isArray(response.rows)) {
                    retry(response && response.msg);
                    return;
                }
                if (page === 1) {
                    $(area).empty();
                    $('#' + type + 'Badge').text(response.total).show();
                    if (!response.rows.length) {
                        $('<div class="my-comments-empty text-muted">')
                            .append('<i class="fas fa-comment-slash fa-2x" aria-hidden="true"></i>')
                            .append(document.createTextNode(state.emptyMessage)).appendTo(area);
                    }
                }
                response.rows.forEach(function(row) {
                    var card = processCommentRow(row);
                    var existing = $(area).children('[data-comment-id="' + row.id + '"]');
                    if (existing.length) {
                        existing.replaceWith(card);
                    } else {
                        $(area).append(card);
                    }
                });
                state.page = page;
                button.find('span').text(<?php printJSString('Load More') ?>);
                button.toggle(response.rows.length > 0 && response.total > response.rowCount * page);
            },
            error: function() { retry(); },
            complete: function() {
                if (page === 1) {
                    avideoSetContainerLoading(area, false);
                }
                state.loading = false;
                button.prop('disabled', false);
                modal.hidePleaseWait();
            }
        });
    }

    function openDownloadCommentsModal() {
        // detect active tab
        var activeTab = $('#myCommentsPanel .nav-tabs li.active a').attr('href');
        var type = 'posted';
        if (activeTab === '#receivedTab') {
            type = 'received';
        } else if (activeTab === '#allTab') {
            type = 'all';
        }
        $('#downloadCommentsType').val(type);
        $('#downloadCommentsModal').modal('show');
    }

    function doDownloadComments() {
        var type = $('#downloadCommentsType').val();
        var format = $('#downloadCommentsFormat').val();
        var includeImages = ($('#downloadIncludeImages').is(':checked') && format === 'html') ? '1' : '0';
        var url = webSiteRootURL + 'objects/myComments.download.php'
            + '?type=' + encodeURIComponent(type)
            + '&format=' + encodeURIComponent(format)
            + '&includeImages=' + includeImages;
        $('#downloadCommentsModal').modal('hide');
        modal.showPleaseWait();
        setTimeout(function() { modal.hidePleaseWait(); }, 4000);
        window.location.href = url;
    }

    $(document).ready(function() {
        $('#downloadCommentsBtn').on('click', openDownloadCommentsModal);
        $('#myCommentsPanel [data-comments]').on('click', function() {
            loadMyComments(this.dataset.comments);
        });
        $('#myCommentsPanel a[data-toggle="tab"]').on('shown.bs.tab', function() {
            var type = this.getAttribute('aria-controls').replace(/Tab$/, '');
            if (commentTabs[type] && !commentTabs[type].page) {
                loadMyComments(type);
            }
        });
        loadMyComments('posted');
    });
</script>

<!-- Download Comments Modal -->
<div class="modal fade" id="downloadCommentsModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
        <h4 class="modal-title"><i class="fas fa-download"></i> <?php echo __('Download Comments'); ?></h4>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="downloadCommentsType"><?php echo __('Comments to download'); ?></label>
          <select class="form-control" id="downloadCommentsType">
            <option value="posted"><?php echo __('Comments I Wrote'); ?></option>
            <?php if ($userCanUpload): ?>
            <option value="received"><?php echo __('Comments on My Videos'); ?></option>
            <?php endif; ?>
            <?php if ($userIsAdmin): ?>
            <option value="all"><?php echo __('All Comments'); ?></option>
            <?php endif; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="downloadCommentsFormat"><?php echo __('Format'); ?></label>
          <select class="form-control" id="downloadCommentsFormat" onchange="$('#imagesOption').toggle(this.value === 'html');">
            <option value="html"><?php echo __('HTML (web page)'); ?></option>
            <option value="csv"><?php echo __('CSV (spreadsheet)'); ?></option>
          </select>
        </div>
        <div class="checkbox" id="imagesOption">
          <label>
            <input type="checkbox" id="downloadIncludeImages" checked>
            <?php echo __('Include user photos in file'); ?>
          </label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal"><?php echo __('Cancel'); ?></button>
        <button type="button" class="btn btn-primary" onclick="doDownloadComments();">
          <i class="fas fa-download"></i> <?php echo __('Download'); ?>
        </button>
      </div>
    </div>
  </div>
</div>
<?php
$_page->print();
?>
