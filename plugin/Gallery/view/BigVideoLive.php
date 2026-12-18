<?php
if ($obj->BigVideoLiveForLoggedUsersOnly) {
    if (!User::isLogged()) {
        echo '<!-- BigVideoLive is disabled for non-logged users -->';
        return '';
    }
}

if ($obj->BigVideoLive->value == Gallery::BigVideoLiveDisabled) {
    echo '<!-- BigVideoLive is disabled -->';
    return '';
}

if ($obj->BigVideoLiveOnFirstPageOnly && (!isFirstPage() || !empty($_GET['catName']) || !empty($_GET['showOnly']) || !empty($_GET['tags_id']))) {
    echo '<!-- BigVideoLive is disabled on this page -->';
    return '';
}

if ($obj->BigVideoLive->value == Gallery::BigVideoLiveShowLiveOnly) {
    // Inside a category page, validate the live of that category, not a global live
    $bigVideoLiveCategories_id = 0;
    if (!empty($_REQUEST['catName'])) {
        $bigVideoLiveCat = Category::getCategoryByName($_REQUEST['catName']);
        $bigVideoLiveCategories_id = intval(@$bigVideoLiveCat['id']);
        if (empty($bigVideoLiveCategories_id)) {
            echo '<!-- BigVideoLive is disabled because the category does not exist -->';
            return '';
        }
    }
    $liveVideo = Live::getLatest(true, 0, $bigVideoLiveCategories_id);
    if (empty($liveVideo)) {
        echo '<!-- BigVideoLive is disabled because there is no live video -->';
        return '';
    }
}
// BigVideo.php starts the featured videos hidden when they share this space (discovery.js switches them).
$global['galleryBigVideoLiveShown'] = true;
$urlLiveNow = "{$global['webSiteRootURL']}liveNow?muted=1";
$urlLiveNow = addQueryStringParameter($urlLiveNow, 'muted', 1);
$urlLiveNow = addQueryStringParameter($urlLiveNow, 'isClosed', 1);
// When displayed inside a category page, show only lives and videos from that category
if (!empty($_REQUEST['catName'])) {
    $urlLiveNow = addQueryStringParameter($urlLiveNow, 'catName', $_REQUEST['catName']);
}
?>
<style>
    #BigVideoLive {
        position: relative;
    }

    #BigVideoLiveClose {
        position: absolute;
        top: 10px;
        right: 10px;
        z-index: 999999;
        padding: 10px;
        display: none;
    }

    #BigVideoLiveClose {
        opacity: 0.5;
    }

    #BigVideoLiveClose:hover {
        opacity: 1;
    }

    #BigVideoLive.fullscreen #BigVideoLiveClose {
        display: none;
    }

    #BigVideoLiveIFrame {
        min-height: 60vh;
        max-height: 90vh;
        width: 100%;
        background-color: rgba(100, 100, 100, 0.5);
    }

    #BigVideoLiveOverlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 10;
        cursor: pointer;
    }

    #BigVideoLive.fullscreen,
    #BigVideoLive.fullscreen #BigVideoLiveIFrame {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        z-index: 99999;
        max-height: 100vh;
    }

    #BigVideoLive.fullscreen #BigVideoLiveOverlay {
        display: none;
    }

    #BigVideoLive.fullscreen #BigVideoLiveClose {
        display: block;
    }
</style>
<div class="container-fluid" id="BigVideoLive">
    <button type="button" id="BigVideoLiveOverlay" aria-label="<?php echo __('Play'); ?>">
        <span class="galleryLiveCaption">
            <span class="galleryLiveTitle"></span>
            <span class="galleryLiveCreator"></span>
            <span class="galleryLivePlay"><i class="fas fa-play" aria-hidden="true"></i> <?php echo __('Play'); ?></span>
        </span>
    </button>
    <iframe id="BigVideoLiveIFrame" title="<?php echo __('Now playing'); ?>" class="embed-responsive-item" scrolling="no" loading="lazy" style="border: none;" <?php echo Video::$iframeAllowAttributes; ?> src="<?php echo $urlLiveNow; ?>"></iframe>
    <div id="BigVideoLiveClose">
        <button type="button" class="btn btn-default btn-circle" aria-label="<?php echo __('Close'); ?>" onclick="BigVideoLiveFullscreen(false);" style="padding: 3px 0;">
            <i class="fas fa-times fa-2x"></i>
        </button>
    </div>
</div>
<script>
    function sendPlayerMessage(msg) {
        var message = {
            type: msg
        };
        $('#BigVideoLiveIFrame').get(0).contentWindow.postMessage(message, '*');
    }

    function BigVideoLiveFullscreen(makeFull) {
        if (makeFull) {
            $('#BigVideoLive').addClass('fullscreen');
            sendPlayerMessage('playerUnmute');
            sendPlayerMessage('open');
            $('#BigVideoLiveClose button').trigger('focus');
        } else {
            $('#BigVideoLive').removeClass('fullscreen');
            sendPlayerMessage('userInactive');
            sendPlayerMessage('playerMute');
            sendPlayerMessage('close');
            $('#BigVideoLiveOverlay').trigger('focus');
        }
    }
    $(document).ready(function() {
        $(document).on('keydown.galleryLive', function (event) {
            if (event.key === 'Escape' && $('#BigVideoLive').hasClass('fullscreen')) {
                BigVideoLiveFullscreen(false);
            }
        });
        $('#BigVideoLiveOverlay').click(function() {
            BigVideoLiveFullscreen(true);
        });
    });

    window.addEventListener('message', event => {
        var frame = document.getElementById('BigVideoLiveIFrame');
        if (!frame || event.source !== frame.contentWindow || event.origin !== location.origin || !event.data) {
            return;
        }
        if (event.data.posterURL && typeof event.data.posterURL === 'string') {
            frame.parentElement.style.setProperty('--gallery-poster', 'url(' + JSON.stringify(event.data.posterURL) + ')');
        }
        if (event.data.title) {
            // title may carry HTML (live index, icons); titleText is the plain-text version.
            $('#BigVideoLive .galleryLiveTitle').text(typeof event.data.titleText === 'string' ? event.data.titleText : new DOMParser().parseFromString(String(event.data.title), 'text/html').body.textContent.trim());
            $('#BigVideoLive .galleryLiveCreator').text(event.data.creator || '');
        }
        switch (event.data.type) {
            case 'showBigVideo':
                $('#BigVideoLive').slideDown();
                break;
            case 'hideBigVideo':
                $('#BigVideoLive').slideUp();
                break;

            default:
                break;
        }
    });
</script>
