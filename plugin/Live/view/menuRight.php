<?php
$obj = AVideoPlugin::getDataObject("Live");
$o = AVideoPlugin::loadPlugin('Live');
$buttonTitle = $o->getButtonTitle();
$obj = $o->getDataObject();
$isLive = isLive();
if (empty($isLive)) {
    $liveInfo = array();
    $liveInfo['isLive'] = false;
} else {
    $liveInfo = Live::getInfo($isLive['key'], $isLive['live_servers_id']);
}

if (User::canStream()) {
    if (empty($obj->doNotShowGoLiveButton)) {
?>
        <li>
            <a id="GoLiveButton" href="<?php echo "{$global['webSiteRootURL']}plugin/Live"; ?>" class="faa-parent animated-hover btn btn-danger navbar-btn"
                data-toggle="tooltip" title="<?php echo __("Broadcast a Live Stream"); ?>"
                data-placement="bottom">
                <i class="fa fa-circle faa-flash"></i> <span class="hidden-md hidden-sm hidden-mdx"><?php echo __($buttonTitle); ?></span>
            </a>
        </li>
    <?php
    }
    if (empty($obj->hideTopCopyKeysButton)) {
    ?>
        <li>
            <button id="TopCopyKeysButton" onclick="copyToClipboard('<?php echo Live::getRTMPLink(User::getId()); ?>')" class="faa-parent animated-hover btn btn-primary navbar-btn" data-toggle="tooltip" title="<?php echo __($obj->topCopyKeysButtonTitle); ?>" data-placement="bottom">
                <i class="far fa-copy faa-ring"></i> <span class="hidden-md hidden-sm hidden-mdx"><?php echo __($obj->topCopyKeysButtonTitle); ?></span>
            </button>
        </li>
<?php
    }
}
?>
<style>
    .liveVideo {
        position: relative;
    }

    .liveVideo .liveNow,
    .liveVideo .liveFuture {
        position: absolute;
        bottom: 5px;
        right: 5px;
    }

    #availableLiveStream {
        width: 350px;
        overflow: hidden;
        max-height: 75vh;
        overflow-y: auto;
    }

    #availableLiveStream li a div {
        overflow: hidden;
    }

    <?php
    if (!empty($obj->hideTopButton)) {
    ?>#TopLiveNotificationButton {
        display: none !important;
    }

    <?php
    }
    ?>
</style>

<script>
    var IAmOnline = false;
    var my_current_live_key = 0;
    var my_current_live_servers_id = 0;
    async function amILive(stats) {
        IAmOnline = false;
        for (var i in stats) {
            if (typeof stats[i] !== 'object') {
                continue;
            }
            var stat = stats[i];
            //console.log('amILive', stat);
            if (stat.type == 'live' || stat.type == "LiveObject") {
                if (stat.users_id == my_users_id) {
                    my_current_live_key = stat.key;
                    my_current_live_servers_id = stat.live_servers_id;
                    IAmOnline = true;
                    break;
                }
            }
        }
        //console.log('amILive', IAmOnline, stats);
        $('body').each(function() {
            var classes = $(this).attr('class').split(' ').filter(function(c) {
                return !c.startsWith('body_live_');
            });
            $(this).attr('class', classes.join(' '));
        });

        if (IAmOnline) {
            $('body').addClass('IAmOnline');
            $('body').removeClass('IAmNOTOnline');
            $('body').addClass('body_live_' + my_current_live_servers_id + '_' + my_current_live_key);
        } else {
            $('body').removeClass('IAmOnline');
            $('body').addClass('IAmNOTOnline');
            live_transmitions_history_id = 0;
        }
    }

    var _processLiveStats_processingNow = 0;
    var lastProcessLiveStats = [];
    async function processLiveStats(response, viewerSnapshot = false) {
        lastProcessLiveStats = response;
        // A shared snapshot can only keep viewer cards that have already been rendered.
        if (_processLiveStats_processingNow && !viewerSnapshot) {
            return false;
        }
        if (!_processLiveStats_processingNow) {
            _processLiveStats_processingNow = 1;
            setTimeout(function() {
                _processLiveStats_processingNow = 0;
            }, 200);
        }
        if (typeof response !== 'undefined') {
            //console.trace('processApplication add notificationLiveItemRemoveThis');
            $('.stats_app').addClass('notificationLiveItemRemoveThis');
            if (isArray(response)) {
                for (var i in response) {
                    if (typeof response[i] !== 'object') {
                        continue;
                    }
                    //console.log('processLiveStats is array', response[i]);
                    processApplicationLive(response[i]);
                }
            } else {
                //console.log('processLiveStats not array', response);
                processApplicationLive(response);
            }
            // A poll can remove the last live notification without adding a card or receiving a socket event.
            var removed = $('.notificationLiveItemRemoveThis').remove();
            if (removed.length && typeof updateUserNotificationCount === 'function') {
                updateUserNotificationCount();
            }
            if (!response.countLiveStream) {
                availableLiveStreamNotFound();
            } else {
                $('#availableLiveStream').removeClass('notfound');
            }
            $('.onlineApplications').text($('#availableLiveStream > div').length);
        }


        setTimeout(function() {
            <?php
            if (!empty($obj->playLiveInFullScreenOnIframe)) {
                echo 'if (typeof linksToFullscreen === \'function\') {linksToFullscreen(\'.liveVideo a, #availableLiveStream a\');}';
            } elseif (!empty($obj->playLiveInFullScreen)) {
                echo 'if (typeof linksToEmbed === \'function\') {linksToEmbed(\'.liveVideo a, #availableLiveStream a\');}';
            }
            ?>
        }, 200);
    }

    // Shared snapshots omit group-restricted and unlisted streams and Live Links.
    // Keep the viewer's existing cards until they are removed or the page reloads.
    var socketLiveMenuRows = [];
    var socketLiveGroupKeys = new Set();
    var socketLiveGroupClasses = new Set();
    function processViewerLiveStats(response) {
        socketLiveMenuRows = Object.values(response.applications || {}).filter(function(app) {
            if (!app || !app.className) {
                return false;
            }
            // A menu poll knows the current group rule even if the stream was absent at page load.
            if (typeof app.groupRestricted === 'boolean') {
                return app.groupRestricted || app.isPrivate === true;
            }
            // Older polls omit socket_id and can also omit the key on a password-protected card.
            if (app.key && app.socket_id) {
                socketLiveGroupKeys.add(app.key);
                socketLiveGroupClasses.add(app.className);
            }
            if (!app.key) {
                return Boolean(app.liveLinks_id) || socketLiveGroupClasses.has(app.className);
            }
            return app.isPrivate === true || socketLiveGroupKeys.has(app.key);
        });
        processLiveStats(response, true);
    }

    async function getStatsMenu(recurrentCall) {
        if (avideoSocketIsActive()) {
            return false;
        }
        availableLiveStreamIsLoading();
        const removedLinks = new Set();
        pendingLiveStats.add(removedLinks);
        $.ajax({
            url: webSiteRootURL + 'plugin/Live/stats.json.php?Menu',
            complete: function() {
                pendingLiveStats.delete(removedLinks);
            },
            success: function(response) {
                response = filterPendingLiveStats(response, removedLinks);
                if (response) {
                    processViewerLiveStats(response);
                    updateLiveTitlesFromServerStats(response);
                }
                if (avideoSocketIsActive()) {
                    //console.log('getStatsMenu: Socket is enabled we will not process ajax result');
                    return false;
                }
                if (recurrentCall) {
                    setTimeout(function() {
                        getStatsMenu(true);
                    }, 60000);
                }
            }
        });
    }

    /*
     * The title of a live can change while it is on (Live panel, Individual Stream Titles).
     * processApplication() never touches a card that is already on the page, so the title is
     * refreshed here, and only from this server response: socket peers can send live callbacks too.
     */
    function updateLiveTitlesFromServerStats(response) {
        var applications = [];
        if (response && Array.isArray(response.applications)) {
            applications = applications.concat(response.applications);
        }
        var count = 0;
        while (response && typeof response[count] !== 'undefined') {
            if (Array.isArray(response[count].applications)) {
                applications = applications.concat(response[count].applications);
            }
            count++;
        }
        applications.forEach(function(application) {
            if (!application || typeof application.className !== 'string' || typeof application.htmlExtra !== 'string') {
                return;
            }
            // inert document: nothing in the card loads or runs
            var inertDocument = document.implementation.createHTMLDocument('');
            var newTitle = $(inertDocument.body).append($.parseHTML(application.htmlExtra, inertDocument)).find('.title').first();
            if (!newTitle.length) {
                return;
            }
            var newTitleHTML = newTitle.html();
            $(document.getElementsByClassName(application.className)).find('.title').each(function() {
                if ($(this).html() !== newTitleHTML) {
                    $(this).html(newTitleHTML);
                }
            });
            if (typeof application.href === 'string') {
                var href = application.href.split('#')[0].replace(/\/+$/, '');
                var text = $('<div></div>').html(newTitleHTML).text().replace(/\u200C/g, '').replace(/\s+/g, ' ').trim();
                $('[data-live-title-link]').each(function() {
                    var link = String($(this).attr('data-live-title-link') || '').split('#')[0].replace(/\/+$/, '');
                    if (link && link === href && text && $(this).text() !== text) {
                        $(this).text(text);
                    }
                });
            }
        });
    }

    async function processApplicationLive(response) {
        if (typeof response.applications !== 'undefined') {
            var applications = response.applications;
            response.applications = [];
            for (let key in applications) {
                if (applications[key].hasOwnProperty('html')) {
                    response.applications.push(applications[key]);
                }
            }

            amILive(response.applications);
            if (typeof onlineLabelOnline == 'function' && response.applications.length) {
                //console.log('processApplicationLive 1', response.applications, response.applications.length);
                for (i = 0; i < response.applications.length; i++) {
                    //console.log('processApplicationLive 1 title', response.applications[i].title);
                    if (!empty(response.applications[i].expires) && response.applications[i].expires < _serverTime) {
                        // Later cards still need to be unmarked before the stale entries are removed.
                        continue;
                    }
                    processApplication(response.applications[i]);
                    var notificationID = response.applications[i].className;
                    if (typeof decodeNotificationElementId === 'function') {
                        notificationID = decodeNotificationElementId(notificationID);
                    }
                    $('#' + $.escapeSelector(notificationID)).removeClass('notificationLiveItemRemoveThis');
                    if (!response.applications[i].comingsoon) {
                        //console.log('processApplicationLive', response.applications[i]);
                        if (typeof response.applications[i].live_cleanKey !== 'undefined') {
                            selector = getLiveClassSelector('liveViewStatusClass_' + response.applications[i].live_cleanKey);
                            onlineLabelOnline(selector);
                        }
                        if (typeof response.applications[i].key !== 'undefined') {
                            selector = getLiveClassSelector('liveViewStatusClass_' + response.applications[i].key);
                            onlineLabelOnline(selector);
                        }
                    }
                }
                mouseEffect();
            } else {
                //console.log('processApplicationLive ERROR', response);
            }
        }
        // check for live servers
        var count = 0;
        while (typeof response[count] !== 'undefined') {
            //console.log('processApplicationLive 2',count, response[count].applications, response[count].applications.length);
            for (i = 0; i < response[count].applications.length; i++) {
                processApplication(response[count].applications[i]);
            }
            count++;
        }
    }

    function availableLiveStreamIsLoading() {
        if ($('#availableLiveStream').hasClass('notfound')) {
            availableLiveStreamEmpty();
        }
    }

    function availableLiveStreamNotFound() {
        $('#availableLiveStream').addClass('notfound');
        availableLiveStreamEmpty();
    }

    async function availableLiveStreamEmpty() {
        $('#availableLiveStream').empty();
    }
    var hideWhenExpireClasses = [];

    function hideWhenExpire(application) {
        var className = application.className;
        // 604.800 = 1 WEEK
        if (!empty(application.expires) && application.expires < 604800 && !in_array(className, hideWhenExpireClasses)) {
            var expires_in_seconds = application.expires - _serverTime;
            console.log('hideWhenExpire', expires_in_seconds, className);
            hideWhenExpireClasses.push(className);
            setTimeout(function() {
                console.log('hideWhenExpire now', className);
                $('.' + className).slideUp();
                $('.onlineApplications').text($('.onlineApplications').text() - 1);
            }, expires_in_seconds * 1000);
        }
    }

    var linksToEmbedTimeout;
    async function processApplication(application) {
        href = application.href;
        title = application.title;
        name = application.name;
        user = application.user;
        photo = application.photo;

        if (/Restream test/.test(title)) {
            return false;
        }

        if (!empty(application.expires) && application.expires < _serverTime) {
            return false;
        }

        hideWhenExpire(application);
        if (application && typeof application.key == 'string') {
            key = application.key.replace(/[&=]/g, '');
        } else {
            key = '';
        }

        callback = '';
        if (typeof application.callback === 'string') {
            callback = application.callback;
        }

        isPrivate = application.isPrivate;
        if (application.type === 'Live') {
            online = application.users.online;
            views = application.users.views;
        } else {
            online = 0;
            views = 0;
        }

        if (typeof application.html != 'undefined') {
            var notificationHTML = $(application.html);
            var notificatioID = (notificationHTML.attr('id') + '_notification').replace(/[&=]/g, '');
            if (typeof key !== 'undefined') {
                $(getLiveClassSelector('live_' + key)).remove();
            }
            var selector = '#' + $.escapeSelector(notificatioID);
            $(selector).removeClass('notificationLiveItemRemoveThis');

            if (!$(selector).length) {
                notificationHTML.attr('id', notificatioID);
                if (application.comingsoon) {
                    $('#availableLiveStream').append(notificationHTML);
                } else {
                    $('#availableLiveStream').prepend(notificationHTML);
                }
                animateChilds('#availableLiveStream', 'animate__bounceInRight', 0.05);
            }

            var html;
            <?php
            if (isVideo()) {
            ?>
                html = application.htmlExtraVideoListItem;
            <?php
            } elseif (isLive()) {
            ?>
                html = application.htmlExtraVideoPage;
            <?php
            } else {
            ?>
                html = application.htmlExtra;
            <?php } ?>

            var id = $(html).attr('id').replace(/[&=]/g, '');
            var selector = '#' + $.escapeSelector(id);
            $(selector).removeClass('notificationLiveItemRemoveThis');

            if ($(selector).length) {
                return false;
            }

            if (application.comingsoon && application.comingsoon > _serverTime) {
                $('#liveScheduleVideos .extraVideos').append(html);
                $('#liveScheduleVideos').slideDown();
                insertClearfix('#liveScheduleVideos .extraVideos');
            } else {
                if (typeof application.isRebroadcast !== 'undefined' && !empty(application.isRebroadcast) && $('#rebroadcastVideos').length) {
                    $('#rebroadcastVideos .extraVideos').prepend(html);
                    $('#rebroadcastVideos').slideDown();
                    insertClearfix('#rebroadcastVideos .extraVideos');
                } else {
                    $('#liveVideos .extraVideos').prepend(html);
                    $('#liveVideos').slideDown();
                    insertClearfix('#liveVideos .extraVideos');
                }
            }

            processUserNotificationFromApplication(application);

            setTimeout(function() {
                lazyImage();
            }, 1000);

            if (callback) {
                eval("try {" + callback + ";} catch (e) {console.log('processApplication application.callback error',e.message);}");
            }
        }

        clearTimeout(linksToEmbedTimeout);
        linksToEmbedTimeout = setTimeout(function() {
            <?php
            if (!empty($obj->playLiveInFullScreenOnIframe)) {
                echo 'if (typeof linksToFullscreen === \'function\') {linksToFullscreen(\'.liveVideo a, #availableLiveStream a\');}';
            } elseif (!empty($obj->playLiveInFullScreen)) {
                echo 'if (typeof linksToEmbed === \'function\') {linksToEmbed(\'.liveVideo a, #availableLiveStream a\');}';
            }
            ?>
            avideoSocket();
        }, 500);

        if (application.users && typeof application.users.views !== 'undefined') {
            $(getLiveClassSelector('views_on_total_on_live_' + application.users.transmition_key + '_' + application.users.live_servers_id)).text(application.users.views);
        }
    }

    function insertClearfix(containerSelector) {
        const $container = $(containerSelector);
        $container.find('.clearfix').remove(); // remove antigos
        const $items = $container.find('.liveVideo');

        $items.each(function(index) {
            const i = index + 1;
            if (i % 6 === 0) {
                $(this).after('<div class="clearfix visible-lg-block"></div>');
            }
            if (i % 3 === 0) {
                $(this).after('<div class="clearfix visible-md-block"></div>');
            }
            if (i % 2 === 0) {
                $(this).after('<div class="clearfix visible-sm-block"></div>');
            }
        });
    }


    function processUserNotificationFromApplication(application) {
        if (typeof addTemplateFromArray !== 'function') {
            return false;
        }
        var itemsArray = {};
        itemsArray.priority = 3;
        itemsArray.image = application.poster;
        itemsArray.title = application.title;
        itemsArray.href = application.href;
        // The template puts these in quoted attributes. "&" is not encoded: stream names never have it, and the class of a
        // socket message is already encoded (sanitizeSocketLiveCards()).
        var className = String(application.className).replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        itemsArray.element_class = className + ' ' + application.type + '_app' + ' stats_app';
        itemsArray.element_id = className;
        itemsArray.icon = 'fas fa-video';
        itemsArray.type = 'info';
        itemsArray.html = '<span class="label label-danger liveNow faa-flash faa-slow animated" style="display:inline-block; float:right;">LIVE NOW</span>';
        addTemplateFromArray(itemsArray, false);
    }

    <?php
    include_once("{$global['systemRootPath']}plugin/Live/view/socket.js");
    ?>

    async function hideExtraVideosIfEmpty() {
        $('#liveScheduleVideos .extraVideos').each(function(index, currentElement) {
            var somethingIsVisible = false;
            $(this).children('div:not(.clearfix)').each(function(index2, currentElement2) {
                if ($(this).is(":visible")) {
                    somethingIsVisible = true;
                    return false;
                }
            });
            if (!somethingIsVisible) {
                $('#liveScheduleVideos').slideUp();
            }
        });
        $('#liveVideos .extraVideos').each(function(index, currentElement) {
            var somethingIsVisible = false;
            $(this).children('div:not(.clearfix)').each(function(index2, currentElement2) {
                if ($(this).is(":visible")) {
                    somethingIsVisible = true;
                    return false;
                }
            });
            if (!somethingIsVisible) {
                $('#liveVideos').slideUp();
            }
        });
        $('#rebroadcastVideos .extraVideos').each(function(index, currentElement) {
            var somethingIsVisible = false;
            $(this).children('div:not(.clearfix)').each(function(index2, currentElement2) {
                if ($(this).is(":visible")) {
                    somethingIsVisible = true;
                    return false;
                }
            });
            if (!somethingIsVisible) {
                $('#rebroadcastVideos').slideUp();
            }
        });

    }

    $(document).ready(function() {
        if (typeof avideoSocketIsActive == 'function' && !avideoSocketIsActive()) {
            availableLiveStreamIsLoading();
            getStatsMenu(true);
        }
        <?php
        //var_dump(isLive(),$times,$liveInfo['users_id'], $liveInfo['live_servers_id'], $liveInfo['live_schedule_id']);exit;
        if (AVideoPlugin::isEnabledByName('YPTSocket')) {
            //echo 'console.log(\'YPTSocket processLiveStats\');';
            $_menuRightStats = getStatsNotifications();
            // this is embedded verbatim into the page HTML for the current viewer, never expose streams they can't see
            unset($_menuRightStats['hidden_applications']);
            if (User::isLogged()) {
                $_menuRightStats['applications'] = Live::getSocketLiveMenuRows($_menuRightStats['applications']);
            }
            // className and key keep the published name as sent, so a tag inside it must not reach this script block
            echo 'processViewerLiveStats(' . json_encode($_menuRightStats, JSON_HEX_TAG | JSON_HEX_AMP) . ');';
        }
        if (isLive()) {
            if ($liveInfo['isLive']) {
                $times = Live::getPrerollPosterImageTimes($liveInfo['users_id'], $liveInfo['live_servers_id'], $liveInfo['live_schedule_id'], 0);
                if ($liveInfo['startedSecondsAgo'] < $times->liveImgTimeInSeconds) {
                    echo "setTimeout(function(){showImage('prerollPoster', '{$liveInfo['key']}');},1500);";
                } else {
                    echo "/* prerollPoster will notplay */";
                }
            } else {
                $times = Live::getPostrollPosterImageTimes($liveInfo['users_id'], $liveInfo['live_servers_id'], $liveInfo['live_schedule_id'], 0);
                //var_dump(isLive(),$times,$liveInfo['users_id'], $liveInfo['live_servers_id'], $liveInfo['live_schedule_id']);exit;
                if (!empty($liveInfo['finishedSecondsAgo']) && $liveInfo['finishedSecondsAgo'] < $times->liveImgTimeInSeconds) {
                    echo "setTimeout(function(){showImage('postrollPoster', '{$liveInfo['key']}');},1500);";
                } else {
                    echo "/* postrollPoster will notplay */";
                }
            }
        }
        ?>
    });
</script>
<script src="<?php echo getURL('plugin/Live/view/live.js'); ?>" type="text/javascript"></script>
