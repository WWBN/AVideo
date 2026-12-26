$(function () {
    $('#upload').fileupload({
        dropZone: $('#drop'),
        add: function (e, data) {
            avideoUploadBox.add(data, function () {
                return data.submit();
            });
        },
        progress: function (e, data) {
            avideoUploadBox.progress(data);
        },
        fail: function (e, data) {
            avideoUploadBox.fail(data);
        },
        done: function (e, data) {
            if (data.result.error || data.result.status === 'error') {
                avideoUploadBox.error(data, data.result.msg);
                return;
            }
            avideoUploadBox.done(data);
            data.context.find('.uploadItemStatus').append(' &middot; ', $('<a/>', {
                href: webSiteRootURL + 'mvideos',
                text: __('My videos')
            }));
        }
    });
});
