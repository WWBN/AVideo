<script>
    var liveLinkAppsCalled = {};
    function liveLinkApps($liveLi, className, live_starts) {
        if (new Date(live_starts).getTime() < new Date().getTime()) {
            return false;
        }
        if (typeof liveLinkAppsCalled[className] !== 'undefined') { // do not call it twice
            //return false;
        }
        //console.log('liveLinkApps', $liveLi, className, live_starts, $liveLi.find('.liveNow'));
        liveLinkAppsCalled[className] = live_starts;
        $liveLi.find('.liveNow').html(__('Starts in')+" <span class='Timer_" + className + "'>" + live_starts + "<span>");
        $liveLi.find('.liveNow').attr("class", 'label label-primary liveFuture');
        //console.log('liveLinkApps', '.'+className+' '+live_starts);
        startTimerToDate(live_starts, '.Timer_' + className, false);
        return $liveLi;
    }
<?php
// The Live menu and Gallery both request the application list, even when the menu starts empty.
if (isset($GLOBALS['_getLiveApplicationArrayPlugin']) && !isEmbed()
    && AVideoPlugin::isEnabledByName('Live') && AVideoPlugin::isEnabledByName('YPTSocket')) {
    include_once $global['systemRootPath'] . 'plugin/LiveLinks/view/socket.js';
    echo PHP_EOL;
}
if (isLiveLink()) {
    echo PlayerSkins::getStartPlayerJS();
}
?>
</script>