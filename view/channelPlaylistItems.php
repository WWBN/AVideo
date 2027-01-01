<?php
global $global, $config, $isChannel;
$isChannel = 1; // still workaround, for gallery-functions, please let it there.
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

if(isBot()){
    return '';
}

require_once $global['systemRootPath'] . 'objects/user.php';
require_once $global['systemRootPath'] . 'objects/video.php';
require_once $global['systemRootPath'] . 'objects/playlist.php';
require_once $global['systemRootPath'] . 'objects/functionInfiniteScroll.php';

_session_write_close();

if (empty($_GET['channelName'])) {
    if (User::isLogged()) {
        $_GET['user_id'] = User::getId();
    } else {
        return false;
    }
} else {
    $user = User::getChannelOwner($_GET['channelName']);
    if (!empty($user)) {
        $_GET['user_id'] = $user['id'];
    } else {
        $_GET['user_id'] = $_GET['channelName'];
    }
}
$user_id = $_GET['user_id'];

$timeLog2 = __FILE__ . " - channelPlayList: {$_GET['channelName']}";
TimeLogStart($timeLog2);

$publicOnly = true;
$isMyChannel = false;
if (User::isLogged() && $user_id == User::getId()) {
    $publicOnly = false;
    $isMyChannel = true;
}
$_REQUEST['rowCount'] = 4;
$playlistTotalPages = ceil(PlayList::getTotalFromUser($user_id, $publicOnly, false, 0, 0, true) / $_REQUEST['rowCount']);
$sort = @$_POST['sort'];
$_POST['sort'] = [];
$_POST['sort']['created'] = 'DESC';
$playlists = PlayList::getAllFromUser($user_id, $publicOnly, false, 0, 0, true);
$_POST['sort'] = $sort;
$current = getCurrentPage();
unset($_POST['current']);
?>
<div class="programsContainerItem">
    <style>
        .programsContainerItem .plHeadingInfo { max-width: 100%; overflow-wrap: anywhere; }
        .programsContainerItem .plSummary { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 4px 0; }
        .programsContainerItem .plSummary > * { max-width: 100%; white-space: normal; }
        .programsContainerItem .plPlayAll { display: inline-flex; align-items: center; gap: 4px; min-height: 30px; padding: 5px 10px; }
        .programsContainerItem .plPlayAll:focus { outline: 2px solid currentColor; outline-offset: -4px; }
        .programsContainerItem .panel-heading .plHeadingInfo ~ a.playAll { display: none; }
        .programsContainerItem .panel-heading .pull-right.btn-group { max-width: 100%; flex-wrap: wrap; }
        @media (max-width: 767px) {
            .programsContainerItem .panel[playListId] { min-width: 0; overflow-wrap: anywhere; }
            .programsContainerItem .panel[playListId] > .panel-heading { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
            .programsContainerItem .panel-heading > *,
            .programsContainerItem .panel-heading .btn-group > *,
            .programsContainerItem .galleryVideo { box-sizing: border-box; min-width: 0; max-width: 100%; }
            .programsContainerItem .plHeadingInfo { flex-basis: 100%; }
            .programsContainerItem .panel-heading .btn { white-space: normal; }
            .programsContainerItem .panel[playListId] :is(img, video, iframe, input, textarea, pre) { box-sizing: border-box; max-width: 100%; }
            .programsContainerItem .panel[playListId] pre { white-space: pre-wrap; }
            .programsContainerItem .galleryVideo { position: relative; }
        }
    </style>
    <?php
    if (empty($playlists)) {
        if ($current == 1) {
            echo "<div class='alert alert-warning'><i class=\"fas fa-exclamation-triangle\"></i> " . __('Sorry you do not have anything available') . "</div>";
        }
        die("</div>");
    }
    $playListsObj = AVideoPlugin::getObjectData("PlayLists");
    TimeLogEnd($timeLog2, __LINE__);
    $channelName = @$_GET['channelName'];
    unset($_GET['channelName']);
    $startC = microtime(true);
    TimeLogEnd($timeLog2, __LINE__);

    $countSuccess = 0;
    $get = [];
    if (!empty($_GET['channelName'])) {
        $get = ['channelName' => $_GET['channelName']];
    }
    $program = AVideoPlugin::loadPluginIfEnabled('PlayLists');
    $plVideosLabel = htmlspecialchars(__('Videos'), ENT_QUOTES, 'UTF-8');
    foreach ($playlists as $key => $playlist) {
        @$timesC[__LINE__] += microtime(true) - $startC;
        $startC = microtime(true);
        unsetCurrentPage();
        $_REQUEST['rowCount'] = 6;
        $videosArrayId = PlayList::getVideosIdFromPlaylist($playlist['id']);
        $videosArrayId = is_array($videosArrayId) ? array_values($videosArrayId) : [];
        unsetCurrentPage();
        $_REQUEST['rowCount'] = 6;
        @$timesC[__LINE__] += microtime(true) - $startC;
        $startC = microtime(true);
        $rowCount = $_POST['rowCount'];
        $_REQUEST['rowCount'] = 6;

        //getAllVideos($status = Video::SORT_TYPE_VIEWABLE, $showOnlyLoggedUserVideos = false, $ignoreGroup = false, $videosArrayId = array(), $getStatistcs = false, $showUnlisted = false, $activeUsersOnly = true)
        if (empty($videosArrayId)) {
            $videosP = [];
        } else {
            // only the owner's own channel view may bypass group/unlisted restrictions here
            // fetch every member so the count and the first episode are exact; only six tiles are shown below
            $_REQUEST['rowCount'] = count($videosArrayId);
            $videosP = Video::getAllVideos(Video::SORT_TYPE_VIEWABLE, false, $isMyChannel, $videosArrayId, false, $isMyChannel);
        }
        $plPlayAllLink = '';
        $plEpisodeLinks = [];
        $plVideoCount = 0;
        $videosById = is_array($videosP) ? array_column($videosP, null, 'id') : [];
        $videosP = [];
        $_REQUEST['site'] = get_domain($global['webSiteRootURL']);
        // Preserve saved positions when the visibility filter omits an episode.
        foreach ($videosArrayId as $plIndex => $plVideoId) {
            $plVideo = $videosById[$plVideoId] ?? null;
            if (empty($plVideo['created'])) {
                continue;
            }
            $plVideoCount++;
            if ($plVideoCount > 6) {
                continue;
            }
            $videosP[$plIndex] = $plVideo;
            if (!empty($program)) {
                $cleanTitle = $plVideo['clean_title'] ?? '';
                $episodeURL = PlayLists::getURL($playlist['id'], $plIndex, $channelName, $playlist['name'], $cleanTitle);
                if (!empty($episodeURL) && $cleanTitle !== '' && !str_contains(rawurldecode($episodeURL), $cleanTitle)) {
                    $episodeURL = addQueryStringParameter($episodeURL, 'clean_title', $cleanTitle);
                }
                $plEpisodeLinks[$plIndex] = $episodeURL;
                if (count($videosP) === 1) {
                    $plPlayAllLink = $plEpisodeLinks[$plIndex];
                }
            }
        }
        unset($videosById, $plVideo);

        $_REQUEST['rowCount'] = $rowCount;
        @$timesC[__LINE__] += microtime(true) - $startC;
        $startC = microtime(true);
        //_error_log("channelPlaylist videosP: ".json_encode($videosP));
        //$videosP = PlayList::sortVideos($videosP, $videosArrayId);
        @$timesC[__LINE__] += microtime(true) - $startC;
        $startC = microtime(true);
        //_error_log("channelPlaylist videosP2: ".json_encode($videosP));
        //_error_log("channelPlaylist videosArrayId: ".json_encode($videosArrayId));
        @$timesC[__LINE__] += microtime(true) - $startC;
        $startC = microtime(true);
        $countSuccess++;
    ?>
        <!-- channelPlaylistItems -->
        <div class="panel panel-default" playListId="<?php echo (int) $playlist['id']; ?>">
            <div class="panel-heading clearfix">
                <div class="pull-left plHeadingInfo">
                    <strong style="font-size: 1.1em;" class="playlistName">
                        <!-- <?php echo basename(__FILE__); ?> -->
                        <a href="<?php echo "{$global['webSiteRootURL']}viewProgram/{$playlist['id']}/" . urlencode($playlist['name']); ?>"><?php echo __($playlist['name']); ?></a>
                    </strong>
                    <div class="plSummary">
                        <small class="text-muted">
                            <?php echo seconds2human(PlayList::getTotalDurationFromPlaylistInSeconds($playlist['id'])); ?>
                        </small>
                        <span class="badge plVideoCount" title="<?php echo $plVideosLabel; ?>">
                            <i class="fas fa-film" aria-hidden="true"></i> <span class="plCountValue"><?php echo $plVideoCount; ?></span> <?php echo $plVideosLabel; ?>
                        </span>
                        <?php if (!empty($plPlayAllLink)) { ?>
                            <a class="btn btn-xs btn-primary plPlayAll hrefLink" href="<?php echo htmlspecialchars($plPlayAllLink, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-play" aria-hidden="true"></i> <?php echo htmlspecialchars(__('Play All'), ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        <?php } ?>
                    </div>
                </div>
                <?php
                if (!empty($program)) {
                    PlayLists::getPLButtons($playlist['id']);
                }
                ?>
            </div>

            <?php
            if (!empty($videosArrayId)) {
            ?>
                <div class="panel-body">
                    <?php
                    $serie = !empty($program) ? PlayLists::isPlayListASerie($playlist['id']) : false;
                    if (!empty($serie)) {
                        $category = new Category($serie['categories_id']);
                    ?>
                        <div style="overflow: hidden;">
                            <div class="row">
                                <div class="col-md-4">
                                    <?php
                                    echo Video::getVideoImagewithHoverAnimationFromVideosId($serie['id'], true, true, true);
                                    ?>
                                </div>
                                <div class="col-md-8">
                                    <a class="h6 galleryLink hrefLink" href="<?php echo Video::getLink($serie['id'], $serie['clean_title']); ?>" title="<?php echo getSEOTitle($serie['title']); ?>">
                                        <strong class="title"><?php echo getSEOTitle($serie['title']); ?></strong>
                                    </a>
                                    <small class="galeryDetails">
                                        <div class="galleryTags">
                                            <a class="label label-default" href="<?php echo Video::getLink($serie['id'], $category->getClean_name(), false, $get); ?>">
                                                <?php
                                                if (!empty($category->getIconClass())) {
                                                ?>
                                                    <i class="<?php echo $category->getIconClass(); ?>"></i>
                                                <?php }
                                                ?>
                                                <?php echo xss_esc_once($category->getName()); ?>
                                            </a>
                                            <?php
                                            $serie['tags'] = Video::getTags($serie['id']);
                                            foreach ($serie['tags'] as $value2) {
                                                if ($value2->label === __("Group")) {
                                            ?>
                                                    <span class="label label-<?php echo $value2->type; ?>"><?php echo $value2->text; ?></span>
                                            <?php
                                                }
                                            }
                                            ?>
                                        </div>
                                        <i class="far fa-clock"></i>
                                        <?php echo humanTiming(strtotime($serie['created']), 0, true, true); ?>

                                        <?php
                                        if (isValidURL($serie['trailer1'])) {
                                        ?>
                                            <button class="btn btn-xs btn-warning" onclick="avideoModalIframe('<?php echo htmlspecialchars(parseVideos($serie['trailer1'], 1, 0, 0, 0, 1, 0, 'fill'), ENT_QUOTES, 'UTF-8'); ?>');">
                                                <span class="fa fa-film"></span>
                                                <span class="hidden-xs"><?php echo __("Trailer"); ?></span>
                                            </button>
                                        <?php }
                                        ?>
                                    </small>
                                    <div class="descriptionArea">
                                        <div class="descriptionAreaPreContent">
                                            <div class="descriptionAreaContent">
                                                <?php echo strip_specific_tags($serie['description']); ?>
                                            </div>
                                        </div>
                                        <button onclick="$(this).closest('.descriptionArea').toggleClass('expanded');" class="btn btn-xs btn-default descriptionAreaShowMoreBtn" style="display: none; ">
                                            <span class="showMore"><i class="fas fa-caret-down"></i> <?php echo __("Show More"); ?></span>
                                            <span class="showLess"><i class="fas fa-caret-up"></i> <?php echo __("Show Less"); ?></span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php }
                    ?>
                    <div class="clearfix"></div>
                    <?php
                    foreach ($videosP as $plIndex => $value) {
                        $episodeLink = $plEpisodeLinks[$plIndex] ?? Video::getLink($value['id'], $value['clean_title'] ?? '');
                        $name = User::getNameIdentificationById($value['users_id']);
                        $class = '';
                    ?>
                        <div class="col-lg-2 col-md-4 col-sm-4 col-xs-6 galleryVideo <?php echo $class; ?> " id="<?php echo $value['id']; ?>" style="padding: 1px;">
                            <?php
                            echo Video::getVideoImagewithHoverAnimationFromVideosId($value);
                            ?>
                            <a class="h6 galleryLink hrefLink" href="<?php echo htmlspecialchars($episodeLink, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo getSEOTitle($value['title']); ?>">
                                <strong class="title"><?php echo getSEOTitle($value['title']); ?></strong>
                            </a>
                            <div class="galeryDetails" style="min-height: 60px;">
                                <div>
                                    <?php
                                    $value['tags'] = Video::getTags($value['id']);
                                    foreach ($value['tags'] as $value2) {
                                        if ($value2->label === __("Group")) {
                                    ?>
                                            <span class="label label-<?php echo $value2->type; ?>"><?php echo $value2->text; ?></span>
                                    <?php
                                        }
                                    }
                                    ?>
                                </div>
                                <?php
                                if (empty($advancedCustom->doNotDisplayViews)) {
                                ?>
                                    <div>
                                        <i class="fa fa-eye"></i>
                                        <span itemprop="interactionCount">
                                            <?php echo number_format($value['views_count'], 0); ?> <?php echo __("Views"); ?>
                                        </span>
                                    </div>
                                <?php
                                }

                                if (!empty($advancedCustom->showCreationTimeOnVideoItem)) {
                                ?>
                                    <div>
                                        <i class="far fa-clock"></i>
                                        <?php echo humanTiming(strtotime($value['videoCreation']), 0, true, true); ?>
                                    </div>
                                <?php
                                }else{
                                    echo '<!-- empty showCreationTimeOnVideoItem '.basename(__FILE__).' line='.__LINE__.'-->';
                                }
                                if (!empty($advancedCustom->showChannelNameOnVideoItem)) {
                                ?>
                                    <div>
                                        <i class="fa fa-user"></i>
                                        <?php echo $name; ?>
                                    </div>
                                <?php
                                }
                                ?>
                                <?php
                                if (Video::canEdit($value['id'])) {
                                ?>
                                    <div>
                                        <a href="<?php echo $global['webSiteRootURL']; ?>mvideos?video_id=<?php echo $value['id']; ?>"><i class="fa fa-edit"></i> <?php echo __("Edit Video"); ?></a>
                                    </div>
                                <?php }
                                ?>
                                <?php
                                if ($isMyChannel) {
                                ?>
                                    <div>
                                        <button type="button" style="min-height: 44px; padding: 0; border: 0; cursor: pointer;" class="btn-link text-primary removeVideo" playlist_id="<?php echo $playlist['id']; ?>" video_id="<?php echo $value['id']; ?>">
                                            <i class="fa fa-trash" aria-hidden="true"></i> <?php echo __("Remove"); ?>
                                        </button>
                                    </div>
                                <?php }
                                ?>
                            </div>
                        </div>
                    <?php }
                    ?>
                </div>

            <?php
            }
            if (!empty($program) && PlayLists::showTVFeatures()) {
            ?>
                <div class="panel-footer">
                    <?php
                    $_REQUEST['user_id'] = $user_id;
                    $_REQUEST['playlists_id'] = $playlist['id'];
                    include $global['systemRootPath'] . 'plugin/PlayLists/epg.html.php';
                    ?>
                </div>
            <?php }
            ?>
        </div>
    <?php
    }
    if (!empty($videosP) && empty($countSuccess)) {
        header("Location: {$global['webSiteRootURL']}view/channelPlaylistItems.php?current=" . (count($playlists) ? $_POST['current'] + 1 : $_POST['current']) . "&channelName={$_GET['channelName']}");
        exit;
    }
    TimeLogEnd($timeLog2, __LINE__);
    $_GET['channelName'] = $channelName;
    ?>
    <script>
        function updateChannelPlaylistAfterRemoval(tile) {
            var panel = tile.closest('.panel[playListId]');
            var links = Array.from(panel.querySelectorAll('.panel-body > .galleryVideo > a.galleryLink'));
            var removed = links.indexOf(tile.querySelector(':scope > a.galleryLink'));
            if (removed < 0) {
                return;
            }
            var programPath = '/program/' + panel.getAttribute('playListId') + '/';
            links.slice(removed + 1).forEach(function(link) {
                var url = new URL(link.href);
                var start = url.pathname.indexOf(programPath);
                if (start < 0) {
                    return;
                }
                start += programPath.length;
                var position = url.pathname.slice(start).split('/')[0];
                if (/^\d+$/.test(position) && Number(position) > 0) {
                    url.pathname = url.pathname.slice(0, start) + (Number(position) - 1) + url.pathname.slice(start + position.length);
                    link.href = url.href;
                }
            });
            links.splice(removed, 1);
            tile.remove();
            var count = panel.querySelector('.plCountValue');
            var remaining = Math.max(0, Number(count.textContent) - 1);
            count.textContent = remaining;
            var play = panel.querySelector('.plPlayAll');
            if (play && links.length) {
                play.href = links[0].href;
            } else if (play) {
                play.remove();
            }
            if (!links.length && remaining > 0) {
                $('#channelPlaylists').load(webSiteRootURL + 'view/channelPlaylist.php?channelName=' + encodeURIComponent(channelName));
            }
        }

        $(function() {
            $('.removeVideo').click(function() {
                var currentObject = this;
                swal({
                        title: "<?php echo __("Are you sure?"); ?>",
                        text: "<?php echo __("You will not be able to recover this action!"); ?>",
                        icon: "warning",
                        buttons: true,
                        dangerMode: true,
                    })
                    .then(function(willDelete) {
                        if (willDelete) {

                            modal.showPleaseWait();
                            var playlist_id = $(currentObject).attr('playlist_id');
                            var video_id = $(currentObject).attr('video_id');
                            $.ajax({
                                url: webSiteRootURL+'objects/playlistRemoveVideo.php',
                                data: {
                                    "playlist_id": playlist_id,
                                    "video_id": video_id
                                },
                                type: 'post',
                                success: function(response) {
                                    if (!response || !response.status || Number(response.status) <= 0) {
                                        avideoToastError(__('An error occurred'));
                                        return;
                                    }
                                    updateChannelPlaylistAfterRemoval(currentObject.closest('.galleryVideo'));
                                    reloadPlayLists();
                                    $(".playListsIds" + video_id).prop("checked", false);
                                },
                                error: function() {
                                    avideoToastError(__('An error occurred'));
                                },
                                complete: function() {
                                    modal.hidePleaseWait();
                                }
                            });
                        }
                    });
            });
            $('.deletePlaylist').click(function() {
                currentObject = this;
                swal({
                        title: "<?php echo __("Are you sure?"); ?>",
                        text: "<?php echo __("You will not be able to recover this action!"); ?>",
                        icon: "warning",
                        buttons: true,
                        dangerMode: true,
                    })
                    .then(function(willDelete) {
                        if (willDelete) {

                            modal.showPleaseWait();
                            var playlist_id = $(currentObject).attr('playlist_id');
                            console.log(playlist_id);
                            $.ajax({
                                url: webSiteRootURL+'objects/playlistRemove.php',
                                data: {
                                    "playlist_id": playlist_id,
                                    "globalToken": '<?php echo getToken(300); ?>'
                                },
                                type: 'post',
                                success: function(response) {
                                    $(currentObject).closest('.panel').slideUp();
                                    modal.hidePleaseWait();
                                }
                            });
                        }
                    });
            });
            $('.statusPlaylist').click(function() {
                var playlist_id = $(this).attr('playlist_id');
                var status = "public";
                if ($('#statusPrivate' + playlist_id).is(":visible")) {
                    status = "public";
                    $('.statusPlaylist' + playlist_id + ' span').hide();
                    $('#statusPublic' + playlist_id).fadeIn();
                } else if ($('#statusPublic' + playlist_id).is(":visible")) {
                    status = "unlisted";
                    $('.statusPlaylist' + playlist_id + ' span').hide();
                    $('#statusUnlisted' + playlist_id).fadeIn();
                } else if ($('#statusUnlisted' + playlist_id).is(":visible")) {
                    status = "private";
                    $('.statusPlaylist' + playlist_id + ' span').hide();
                    $('#statusPrivate' + playlist_id).fadeIn();
                }
                modal.showPleaseWait();
                console.log(playlist_id);
                $.ajax({
                    url: webSiteRootURL+'objects/playlistStatus.php',
                    data: {
                        "playlist_id": playlist_id,
                        "status": status
                    },
                    type: 'post',
                    success: function(response) {

                        modal.hidePleaseWait();
                    }
                });
            });
            $('.renamePlaylist').click(function() {
                currentObject = this;
                swal({
                    text: "<?php echo __("Change Playlist Name"); ?>!",
                    content: "input",
                    button: {
                        text: "<?php echo __("Confirm Playlist name"); ?>",
                        closeModal: false,
                    },
                }).then(function(name) {
                    if (!name)
                        throw null;
                    modal.showPleaseWait();
                    var playlist_id = $(currentObject).attr('playlist_id');
                    console.log(playlist_id);
                    return fetch('<?php echo $global['webSiteRootURL']; ?>objects/playlistRename.php?playlist_id=' + playlist_id + '&name=' + encodeURI(name));
                }).then(function(results) {
                    return results.json();
                }).then(function(response) {
                    if (response.error) {
                        avideoAlert("<?php echo __("Sorry!"); ?>", response.msg, "error");
                        modal.hidePleaseWait();
                    } else {
                        $(currentObject).closest('.panel').find('.playlistName').text(response.name);
                        swal.stopLoading();
                        swal.close();
                        modal.hidePleaseWait();
                    }
                }).catch(function(err) {
                    if (err) {
                        swal("Oh noes!", "The AJAX request failed!", "error");
                    } else {
                        swal.stopLoading();
                        swal.close();
                    }
                    modal.hidePleaseWait();
                });
            });
            $('.sortNow').click(function() {
                var $val = $(this).siblings("input").val();
                sortNow(this, $val);
            });
            $('.video_order').keypress(function(e) {
                if (e.which == 13) {
                    sortNow(this, $(this).val());
                }
            });
        });
    </script>
    <!--
    channelPlaylist
    <?php
    $timesC[__LINE__] = microtime(true) - $startC;
    $startC = microtime(true);
    foreach ($timesC as $key => $value) {
        echo "Line: {$key} -> {$value}\n";
    }
    $_POST['current'] = $current;
    resetCurrentPage();
    ?>
    -->
</div>
<?php
$url = "{$global['webSiteRootURL']}view/channelPlaylistItems.php";
$url = addQueryStringParameter($url, 'channelName', $_GET['channelName']);
echo getPagination($playlistTotalPages, $url, 10, ".programsContainerItem", ".programsContainerItem");
?>
<script>
    var timoutembed;

    function setTextEmbedCopied() {
        clearTimeout(timoutembed);
        $("#btnEmbedText").html("<?php echo __("Copied!"); ?>");
        timoutembed = setTimeout(function() {
            $("#btnEmbedText").html("<?php echo __("Copy embed code"); ?>");
        }, 3000);
    }

    function setTextGalleryCopied() {
        clearTimeout(timoutembed);
        $("#btnEmbedGalleryText").html("<?php echo __("Copied!"); ?>");
        timoutembed = setTimeout(function() {
            $("#btnEmbedGalleryText").html("<?php echo __("Copy embed Gallery"); ?>");
        }, 3000);
    }

    function saveSortable($sortableObject, playlist_id) {
        var list = $($sortableObject).sortable("toArray");
        $.ajax({
            url: webSiteRootURL+'objects/playlistSort.php',
            data: {
                "list": list,
                "playlist_id": playlist_id
            },
            type: 'post',
            success: function(response) {
                $("#channelPlaylists").load(webSiteRootURL + "view/channelPlaylist.php?channelName=" + channelName);
                modal.hidePleaseWait();
            }
        });
    }

    function sortNow($t, position) {
        var $this = $($t).closest('.galleryVideo');
        var $uiDiv = $($t).closest('.ui-sortable');
        var $playListId = $($t).closest('.panel').attr('playListId');
        var $list = $($t).closest('.ui-sortable').find('li');
        if (position < 0) {
            return false;
        }
        if (position === 0) {
            $this.slideUp(500, function() {
                $this.insertBefore($this.siblings(':eq(0)'));
                saveSortable($uiDiv, $playListId);
            }).slideDown(500);
        } else if ($list.length - 1 > position) {
            $this.slideUp(500, function() {
                $this.insertBefore($this.siblings(':eq(' + position + ')'));
                saveSortable($uiDiv, $playListId);
            }).slideDown(500);
        } else {
            $this.slideUp(500, function() {
                $this.insertAfter($this.siblings(':eq(' + ($list.length - 2) + ')'));
                saveSortable($uiDiv, $playListId);
            }).slideDown(500);
        }
    }
</script>
