player.ready(function () {
    // Chrome now plays HLS natively. The live page's <source> tag starts loading natively before
    // Video.js starts, so the Html5 tech keeps that native playback and VHS is never attached.
    // Chrome's native HLS reports an empty seekable range for a live stream, so the LiveTracker
    // estimates the live edge from wall-clock time: after any pause (the Picture-in-Picture window
    // closed, a background tab) the player stays "behind live" and the LIVE button does nothing.
    // Load the same source again through Video.js so VHS plays it, as on browsers without native
    // HLS. Safari/iOS keep native playback (VHS default), and ads are not restarted.
    try {
        var tech = player.tech({IWillNotUseThisInPlugins: true});
        // contrib-ads/IMA replace their plugin function with an object once initialized
        var adsInitialized = (player.ads && typeof player.ads === 'object') || (player.ima && typeof player.ima === 'object');
        if (!tech || tech.vhs || videojs.browser.IS_ANY_SAFARI || videojs.browser.IS_IOS || adsInitialized) {
            return;
        }
        var sources = getPlayerCurrentSources();
        // LiveLinks also emits extensionless or uppercase .M3U8 playlists as application/x-mpegURL
        var isHls = sources.some(function (source) {
            return source && (/mpegurl/i.test(source.type || '') || /\.m3u8/i.test(source.src || ''));
        });
        if (!isHls) {
            return;
        }
        console.log('playerReadyLiveVhs: reloading the native HLS live source through VHS');
        player.src(sources);
    } catch (e) {
        console.error('playerReadyLiveVhs', e);
    }
});
