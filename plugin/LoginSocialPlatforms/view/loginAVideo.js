/* YPT Login buttons: inside an iframe the login runs in a popup named 'loginYPT' (callback.php closes it), as the
   other social logins of view/userLogin.php do. */
(function () {
    function start(event) {
        var link = event.currentTarget;
        if (typeof modal !== 'undefined' && modal.showPleaseWait) {
            modal.showPleaseWait();
        }
        link.classList.add('loginAVideoBusy');
        if (typeof inIframe !== 'undefined' && inIframe()) {
            event.preventDefault();
            var popup = window.open(link.href, 'loginYPT');
            var popupTick = setInterval(function () {
                if (!popup || popup.closed) {
                    clearInterval(popupTick);
                    location.reload();
                }
            }, 500);
        }
    }
    var links = document.querySelectorAll('.loginAVideoButton');
    for (var i = 0; i < links.length; i++) {
        links[i].addEventListener('click', start);
    }
    window.addEventListener('pageshow', function (event) {
        // Back from the provider: the page may come from the bfcache with the buttons still busy.
        if (event.persisted) {
            for (var j = 0; j < links.length; j++) {
                links[j].classList.remove('loginAVideoBusy');
            }
            if (typeof modal !== 'undefined' && modal.hidePleaseWait) {
                modal.hidePleaseWait();
            }
        }
    });
})();
