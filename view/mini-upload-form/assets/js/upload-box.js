/*
 * Upload box shared by the pages that use #upload + #drop with jquery.fileupload.js (styles: ../css/style.css).
 * Each page keeps its own fileupload() options and calls these functions from its callbacks.
 */
(function () {
    'use strict';

    var ICONS = {video: 'fa-film', audio: 'fa-music', image: 'fa-image'};

    function setStatus(item, state, text) {
        item.removeClass('working done error').addClass(state);
        item.find('.uploadItemStatus').text(text);
        if (state !== 'working') {
            var label = __('Remove');
            item.find('.uploadItemRemove').attr({title: label, 'aria-label': label});
            item.find('.uploadItemIcon i').attr('class', 'fas ' + (state === 'done' ? 'fa-check' : 'fa-exclamation-triangle'));
        }
    }

    window.avideoUploadBox = {
        // Adds the row of data.files[0] and starts the upload. start() must return an object with abort().
        add: function (data, start) {
            var file = data.files[0];
            var icon = ICONS[String(file.type || '').split('/')[0]] || 'fa-file';
            var cancelLabel = __('Cancel upload');
            var item = $('<li class="uploadItem working">' +
                '<span class="uploadItemIcon" aria-hidden="true"><i class="fas ' + icon + '"></i></span>' +
                '<div><div class="uploadItemName"></div>' +
                '<div class="uploadItemMeta"><span class="uploadItemStatus" role="status"></span>' +
                '<span class="uploadItemSize"></span><span class="uploadItemPercent">0%</span></div>' +
                '<div class="progress"><div class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div></div></div>' +
                '<button type="button" class="uploadItemRemove"><i class="fas fa-times" aria-hidden="true"></i></button></li>');
            var request;
            item.find('.uploadItemName').text(file.name).attr('title', file.name);
            item.find('.uploadItemSize').text(humanFileSize(file.size));
            item.find('.progress-bar').attr('aria-label', file.name);
            item.find('.uploadItemRemove').attr({title: cancelLabel, 'aria-label': cancelLabel}).on('click', function () {
                if (item.hasClass('working') && request) {
                    request.abort();
                }
                item.fadeOut(200, function () {
                    item.remove();
                });
            });
            data.context = item.appendTo('#upload ul');
            setStatus(item, 'working', __('Uploading...'));
            request = start();
        },

        progress: function (data) {
            var percent = data.total ? Math.floor(data.loaded / data.total * 100) : 0;
            data.context.find('.progress-bar').css('width', percent + '%').attr('aria-valuenow', percent)
                // The file is sent, but the server is still saving it
                .toggleClass('progress-bar-striped active', percent === 100);
            data.context.find('.uploadItemPercent').text(percent + '%');
            if (percent === 100) {
                data.context.find('.uploadItemStatus').text(__('Processing...'));
            }
        },

        // The message is always written as text: it can contain the file name.
        error: function (data, msg) {
            if (Array.isArray(msg)) {
                msg = msg[msg.length - 1];
            }
            setStatus(data.context, 'error', typeof msg === 'string' && msg ? msg : __('Error on Upload'));
        },

        // fileupload "fail" callback: HTTP error, connection lost or upload canceled by the user
        fail: function (data) {
            if (data.errorThrown === 'abort') {
                return;
            }
            var response = data.jqXHR && data.jqXHR.responseJSON;
            window.avideoUploadBox.error(data, response && response.msg);
        },

        done: function (data) {
            setStatus(data.context, 'done', __('Upload done'));
        }
    };

    $(function () {
        var form = $('#upload');
        var drop = $('#drop');
        var button = drop.find('.btn-primary')[0];
        var accent = button ? window.getComputedStyle(button).backgroundColor : '';
        if (accent && accent !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(accent)) {
            form[0].style.setProperty('--upload-accent', accent);
        }
        drop.on('dragenter dragover', function () {
            drop.addClass('uploadDragOver');
        }).on('dragleave drop', function () {
            drop.removeClass('uploadDragOver');
        });
        // A file dropped outside the box must not replace the page
        $(document).on('drop dragover', function (e) {
            e.preventDefault();
        });
    });
})();
