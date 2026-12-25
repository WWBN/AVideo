// A Live Link was removed or deactivated (LiveLinks::notifySocketToRemoveLiveLinks()): remove its cards from the page.
// Every card of a link (live menu, gallery, video lists, notification) has the class liveLink_<id>, the uid set in
// LiveLinks::getLiveApplicationArray(). Any socket peer can send this event, so only a positive integer id is used.
document.addEventListener('socketRemoveLiveLinks', function (event) {
    const liveLinks_id = event.detail ? event.detail.liveLinks_id : 0;
    if (!Number.isSafeInteger(liveLinks_id) || liveLinks_id <= 0) {
        return;
    }
    const className = 'liveLink_' + liveLinks_id;
    if (typeof pendingLiveStats !== 'undefined') {
        pendingLiveStats.forEach(removedLinks => removedLinks.add(className));
    }
    const cards = $('.' + className);
    if (!cards.length) {
        return;
    }
    // A fresh snapshot must be able to insert the same id immediately.
    cards.remove();

    // The menu counter, its empty state and the empty sections, as after socketLiveOFFCallback (plugin/Live/view)
    const total = $('#availableLiveStream > div').length;
    $('.onlineApplications').text(total);
    if (!total && typeof availableLiveStreamNotFound === 'function') {
        availableLiveStreamNotFound();
    }
    clearTimeout(window.hideExtraVideosTimeout);
    window.hideExtraVideosTimeout = setTimeout(function () {
        if (typeof hideExtraVideosIfEmpty === 'function') {
            hideExtraVideosIfEmpty();
        }
    }, 2000);
    if (typeof updateUserNotificationCount === 'function') {
        updateUserNotificationCount();
    }
});
