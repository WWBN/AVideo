function isInLive(json) {
    // getLiveClassSelector() is in socket.js, the only caller
    selector1 = '#' + $.escapeSelector('liveViewStatusID_' + json.key + '_' + json.live_servers_id);
    selector2 = getLiveClassSelector('liveViewStatusClass_' + json.key + '_' + json.live_servers_id);
    selector3 = '#' + $.escapeSelector('liveViewStatusID_' + json.cleanKey + '_' + json.live_servers_id);
    selector4 = getLiveClassSelector('liveViewStatusClass_' + json.cleanKey + '_' + json.live_servers_id);
    //console.log('isInLive 1', json);
    //console.log('isInLive 2', selector1, selector2, selector3, selector4);
    var _isInLive = $(selector1).length || $(selector2).length || $(selector3).length || $(selector4).length;
    //console.log('isInLive 3', $(selector1).length, $(selector2).length, $(selector3).length, $(selector4).length, _isInLive);
    return _isInLive;
}

var prerollPosterAlreadyPlayed = false;
async function showImage(type, key) {
    if (typeof player === 'undefined') {
        return false;
    }
    // key can come from a socket message sent by any peer (GHSA-6hmv-7wwx-cgch): read the variables
    // Live::getHeadCode() declares for each live instead of evaluating code built from it.
    if (typeof key !== 'string' || !/^[A-Za-z0-9_$]+$/.test(key)) {
        return false;
    }
    var liveImageVariables = ['prerollPoster', 'postrollPoster', 'liveImgCloseTimeInSecondsPreroll', 'liveImgTimeInSecondsPreroll', 'liveImgCloseTimeInSecondsPostroll', 'liveImgTimeInSecondsPostroll'];
    for (var i = 0; i < liveImageVariables.length; i++) {
        if (!((liveImageVariables[i] + '_' + key) in window)) {
            return false;
        }
    }
    for (var i = 0; i < liveImageVariables.length; i++) {
        window[liveImageVariables[i]] = window[liveImageVariables[i] + '_' + key];
    }
    if (typeof closeLiveImageRoll == 'function') {
        closeLiveImageRoll();
    }
    $('.' + type).remove();
    var img = false;
    console.log('showImage', type, key, player.paused());
    var liveImgTimeInSeconds = 30;
    var liveImgCloseTimeInSeconds = 30;
    if (type == 'prerollPoster' && prerollPoster) {
        if (prerollPosterAlreadyPlayed) {
            console.log('showImage prerollPosterAlreadyPlayed');
            return false;
        }
        if (player.paused()) {
            setTimeout(function () {
                showImage(type, key);
            }, 1000);
            return false;
        }
        prerollPosterAlreadyPlayed = true;
        liveImgTimeInSeconds = liveImgTimeInSecondsPreroll;
        liveImgCloseTimeInSeconds = liveImgCloseTimeInSecondsPreroll;
        img = prerollPoster;
    } else if (type == 'postrollPoster' && postrollPoster) {
        liveImgTimeInSeconds = liveImgTimeInSecondsPostroll;
        liveImgCloseTimeInSeconds = liveImgCloseTimeInSecondsPostroll;
        img = postrollPoster;
    }
    console.log('showImage Poster', type, img, key);
    if (img) {

        var _liveImageBGTemplate = liveImageBGTemplate.replace('{liveImgCloseTimeInSeconds}', liveImgCloseTimeInSeconds);
        var _liveImageBGTemplate = _liveImageBGTemplate.replace('{liveImgTimeInSeconds}', liveImgTimeInSeconds);
        var _liveImageBGTemplate = _liveImageBGTemplate.replace('{src}', img);
        _liveImageBGTemplate = _liveImageBGTemplate.replace(/\{class\}/g, type);

        $(_liveImageBGTemplate).appendTo("#mainVideo");
    }

    //console.log('prerollPoster', prerollPoster);
    //console.log('postrollPoster', postrollPoster);
    //console.log('liveImgTimeInSeconds', liveImgTimeInSeconds);
    //console.log('liveImgCloseTimeInSeconds', liveImgCloseTimeInSeconds);
}
