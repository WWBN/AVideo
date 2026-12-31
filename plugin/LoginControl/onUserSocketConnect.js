// LoginControl::onUserSocketConnect() prints this inside onUserSocketConnect(response), after loginControlUsersId.
// The Node socket server sends users_id at the top level; older servers sent it in response.msg. The message only
// tells when to ask: checkDevice.json.php answers for this browser's own session, so presence needs no device id.
if (Number(response?.users_id || response?.msg?.users_id) === loginControlUsersId && !window.loginControlCheckTimeout) {
    // One batch can carry several connections of the same user (one per tab): ask once for all of them.
    window.loginControlCheckTimeout = setTimeout(function () {
        window.loginControlCheckTimeout = null;
        if (window.loginControlSigningOut) {
            return;
        }
        // A reconnect can start another check before this request finishes. Only the latest may sign out.
        const checkNumber = (window.loginControlCheckNumber || 0) + 1;
        window.loginControlCheckNumber = checkNumber;
        function checkDevice(afterNotice) {
            $.ajax({
                url: webSiteRootURL + 'plugin/LoginControl/checkDevice.json.php',
                dataType: 'json',
                cache: false,
                success: function (result) {
                    if (checkNumber !== window.loginControlCheckNumber) {
                        return;
                    }
                    if (!result || result.error !== false || result.isAllowedDevice !== false) {
                        window.loginControlSigningOut = false;
                        return;
                    }
                    if (afterNotice) {
                        $('video, iframe, audio').remove();
                        avideoLogoff(true);
                        if (typeof $.fn.modal === 'function') {
                            modal.showPleaseWait();
                        }
                        return;
                    }
                    window.loginControlSigningOut = true;
                    // A suspended tab can resume after another tab signed back in with a new session cookie.
                    // Recheck before navigating to /logoff, which acts on the browser's current session.
                    let notice;
                    setTimeout(function () {
                        checkDevice(true);
                        notice?.remove();
                    }, 5000);
                    // The Live embed has Bootstrap CSS, but no SweetAlert or Bootstrap JS.
                    if (typeof swal === 'function') {
                        avideoAlertError(result.msg);
                    } else {
                        notice = $('<div class="alert alert-danger" role="alert">').text(result.msg).prependTo('body');
                    }
                },
                error: function (xhr) {
                    if (checkNumber !== window.loginControlCheckNumber) {
                        return;
                    }
                    window.loginControlSigningOut = false;
                    // A background tab may make even its first check after another tab signed out.
                    // Only the endpoint's login-required response means the session ended.
                    const result = xhr?.responseJSON;
                    if (xhr?.status === 403 && result?.forbiddenPage === true && result.error === true && result.msg === 'Login required') {
                        $('video, iframe, audio').remove();
                        location.reload();
                    }
                }
            });
        }
        checkDevice(false);
    }, 1000);
}
