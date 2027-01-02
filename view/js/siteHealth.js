(function () {
    function init() {
        var button = document.getElementById('siteHealthCopy');
        var field = document.getElementById('siteHealthText');
        var status = document.getElementById('siteHealthCopied');
        if (!button || !field || !status) {
            return;
        }
        button.addEventListener('click', async function () {
            var copied = false;
            status.textContent = '';
            if (typeof navigator !== 'undefined' && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                try {
                    await navigator.clipboard.writeText(field.value);
                    copied = true;
                } catch (error) {
                    copied = false;
                }
            }
            if (!copied) {
                field.hidden = false;
                field.focus();
                field.select();
                try {
                    copied = document.execCommand('copy');
                } catch (error) {
                    copied = false;
                }
            }
            if (copied) {
                button.focus();
                field.hidden = true;
            }
            var message = copied ? status.dataset.success : status.dataset.failure;
            status.textContent = message;
            if (copied && typeof avideoToastSuccess === 'function') {
                avideoToastSuccess(message);
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
