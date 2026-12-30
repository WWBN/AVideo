function getTemplateFromArray(itemsArray) {
    if(typeof user_notification_template == 'undefined'){
        return false;
    }
    var template = user_notification_template;
    var replacements = Object.create(null);
    //console.log('getTemplateFromArray', itemsArray);
    for (var search in itemsArray) {
        var replace = itemsArray[search];
        if (typeof replace == 'function') {
            continue;
        }
        if (search == 'icon') {
            replace = '<i class="' + replace + '"></i>';
        } else if (search == 'image' && !empty(replace) && !isValidURL(replace)) {
            replace = webSiteRootURL + replace;
        } else if (search == 'element_class' && !empty(itemsArray.id)) {
            replace += " UserNotificationsJS_" + itemsArray.id;
        } else if (search == 'created' && typeof _serverSystemTimezone !== 'undefined' && typeof moment != 'undefined') {
            try {
                // The page and the AJAX request may have different timezone cookies.
                var m = itemsArray.created_unix ? moment.unix(itemsArray.created_unix) : moment.tz(itemsArray.created, _serverSystemTimezone).local();
                replace = m.fromNow();
            } catch (error) {
                console.warn('m = moment.tz(created, "'+_serverSystemTimezone+'").local()', itemsArray.created, _serverSystemTimezone, error);
            }
        } else if (search == 'href' && !empty(replace) && !isValidURL(replace)) {
            replace = webSiteRootURL + replace;
        }
        replacements[search] = replace;
    }
    replacements.placeholder = user_notification_template_placeholder_image;
    // Match exact field names once: neither keys nor inserted values are template code.
    template = template.replace(/\{([^{}]+)\}/g, function (match, field) {
        if (Object.prototype.hasOwnProperty.call(replacements, field)) {
            return replacements[field];
        }
        return requiredUserNotificationTemplateFields.indexOf(field) !== -1 ? '' : match;
    });
    return template.replace(/<img src="" class="media-object">/g, '');
}

// element_id goes into the template as attribute markup, so it can be encoded; the id in the DOM is the decoded value.
function decodeNotificationElementId(element_id) {
    return String(element_id).replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&');
}

function addTemplateFromArray(itemsArray, prepend) {
    if (typeof itemsArray === 'function') {
        return false;
    }
    //console.log('addTemplateFromArray', itemsArray);
    //console.trace('processApplication addTemplateFromArray ', itemsArray);
    if (!empty(itemsArray.element_id)) {
        var existing = $(document.getElementById(decodeNotificationElementId(itemsArray.element_id)));
        if (existing.length) {
            existing.removeClass('notificationLiveItemRemoveThis');
            return false;
        }
    }
    var template = getTemplateFromArray(itemsArray);

    var priority = 6;
    if (!isNaN(itemsArray.priority)) {
        priority = itemsArray.priority;
    }
    if (empty(priority)) {
        priority = 6;
    }
    var selector = '#topMenuUserNotifications ul .list-group .priority' + priority;
    //console.log('addTemplateFromArray prepend', selector);
    try {
        if(prepend){
            $(selector).prepend(template);
        }else{
            $(selector).append(template);
        }
        updateUserNotificationCount();
    } catch (e) {
        //console.log('addTemplateFromArray prepend error', selector, e);
    }
    return true;
}

function cleanUpTemplate(template) {
    for (var index in requiredUserNotificationTemplateFields) {
        var search = requiredUserNotificationTemplateFields[index];
        if (typeof search !== 'string') {
            continue;
        }
        //console.log('cleanUpTemplate', search);
        template = template.replace(new RegExp('\{' + search + '\}', 'g'), '');
    }
    template = template.replace(/<img src="" class="media-object">/g, "");
    return template;
}

function userNotification(itemsArray, toast, customTitle) {
    console.log('UserNotification::userNotification', itemsArray, toast, customTitle);
    addTemplateFromArray(itemsArray, true);

    var title = itemsArray.title;
    if (!empty(customTitle)) {
        title = customTitle;
    }
    if (empty(title)) {
        title = itemsArray.msg;
    }

    if (!empty(toast) && !empty(title)) {
        switch (itemsArray.type) {
            case 'success':
                avideoToastSuccess(title);
                break;
            case 'warning':
                avideoToastWarning(title);
                break;
            case 'danger':
                avideoToastError(title);
                break;
            case 'info':
                avideoToastInfo(title);
                break;
            default:
                avideoToast(title);
                break;
        }
    }
}

function socketUserNotificationCallback(json) {
    console.log('socketUserNotificationCallback 1', json);
    var toast = false;
    var customTitle = false;
    if (!empty(json.toast)) {
        toast = json.toast;
    }
    if (!empty(json.customTitle)) {
        customTitle = json.customTitle;
    }

    console.log('socketUserNotificationCallback 2', toast, customTitle);
    userNotification(json, toast, customTitle);
}

var _updateUserNotificationCountTimeout;
function updateUserNotificationCount() {
    clearTimeout(_updateUserNotificationCountTimeout);
    _updateUserNotificationCountTimeout = setTimeout(function () {
        // The current text may be a step toward an obsolete total, even when it matches.
        clearTimeout($('#topMenuUserNotifications > a > span.badge').data('countToTimeout'));
        var valueNow = parseInt($('#topMenuUserNotifications  a > span.badge-notify').text());
        var total = $('#topMenuUserNotifications > ul .list-group a').length;
        // Live cards can replace saved notifications without changing the badge total.
        checkIfCanDeleteNotifications();
        createFilterButtons();
        if (total <= 0) {
            $('#topMenuUserNotifications').addClass('hasNothingToShow');
            $('#topMenuUserNotifications').removeClass('hasSomethingToShow');
            $('#topMenuUserNotifications > a > span.badge').removeClass('badge-notify');
            $('#topMenuUserNotifications > a > span.badge').text(0);
        } else {
            // Always show the list state when there are notifications: the badge may already hold
            // this total (set by another update), and then the menu kept "There are no notifications".
            $('#topMenuUserNotifications').removeClass('hasNothingToShow');
            $('#topMenuUserNotifications').addClass('hasSomethingToShow');
            if (total == valueNow) {
                return;
            }
            $('#topMenuUserNotifications > a > span.badge').addClass('badge-notify');
            animateChilds('#topMenuUserNotifications .dropdown-menu .list-group .priority', 'animate__bounceInRight', 0.05);
            $('#topMenuUserNotifications > a > span.badge').hide();
            setTimeout(function () {
                var selector = '#topMenuUserNotifications > a > span.badge';
                countToOrRevesrse(selector, total);
                $(selector).show();
            }, 1);
        }
    }, 500);
}

async function getUserNotification() {
    var url = webSiteRootURL + 'plugin/UserNotifications/getNotifications.json.php';
    $.ajax({
        url: url,
        success: function (response) {
            if (typeof modal !== 'undefined' && modal && typeof modal.hidePleaseWait === 'function') {
                modal.hidePleaseWait();
            }
            if (response.error) {
                avideoToastError(response.msg);
            } else {
                for (var item in response.notifications) {
                    var itemsArray = response.notifications[item];
                    if (typeof itemsArray === 'function') {
                        continue;
                    }
                    addTemplateFromArray(itemsArray, true);
                }
                updateUserNotificationCount();
            }
        }
    });
}

function deleteUserNotification(id, t) {
    //modal.showPleaseWait();
    $(t).parent().removeClass('animate__bounceInRight');
    $(t).parent().addClass('animate__flipOutX');
    var url = webSiteRootURL + 'plugin/UserNotifications/View/User_notifications/delete.json.php';
    $.ajax({
        url: url,
        data: {id: id},
        type: 'post',
        success: function (response) {
            //modal.hidePleaseWait();
            if (response.error) {
                avideoAlertError(response.msg);
            } else {
                //avideoToastSuccess(response.msg);
                setTimeout(function () {
                    $(t).parent().remove();
                    updateUserNotificationCount();
                }, 500);
            }
        }
    });
}

// Each filter button stands for one icon and type: two types can share the same icon.
function getNotificationFilterKey(icon) {
    return $(icon).attr('class') + $(icon).parent().attr('class').replace("icon bg-", "");
}

function getCountNotificationIcons() {
    var selector = '#topMenuUserNotifications > ul .list-group .icon i';
    var iconsCountList = [];
    $(selector).each(function (index) {
        var className = $(this).attr('class');
        var classNameType = $(this).parent().attr('class');

        classNameType = classNameType.replace("icon bg-", "");

        var id = $(this).closest('div.userNotifications').attr('id');
        var listIndex = getNotificationFilterKey(this);
        //console.log('getCountNotificationIcons class', listIndex);
        if (empty(iconsCountList[listIndex])) {
            iconsCountList[listIndex] = [];
        }
        iconsCountList[listIndex].push([id, classNameType, className]);
    });
    //console.log('getCountNotificationIcons finish', iconsCountList);
    return iconsCountList;
}

var lastNotificationIcons;
var hiddenNotificationFilters = Object.create(null);
function createFilterButtons() {
    var icons = getCountNotificationIcons();
    // Leave the user's checked filters alone when the same list is counted again.
    var signature = JSON.stringify(Object.entries(icons));
    if (signature === lastNotificationIcons) {
        // A live card can be removed and added back with the same id: the new element must follow the filters too.
        filterNotificationsByCheckedButtons();
        return;
    }
    lastNotificationIcons = signature;
    var buttons = $('<div class="btn-group btn-group-justified">');

    var count = 0;
    for (var i in icons) {
        var icon = icons[i];
        if (typeof icon == 'function') {
            continue;
        }
        count++;
        var id = 'uNotfFilter_' + count;
        // A filter the user turned off stays off when the list is rebuilt.
        var checked = hiddenNotificationFilters[i] ? '' : ' checked';
        // DOM attributes have already decoded character references; do not parse them as HTML again.
        buttons.append($('<input type="checkbox" class="hidden check-with-label"' + checked + '>')
            .attr('value', icon[0][2]).attr('data-filter', i).attr('id', id));
        buttons.append($('<label>')
            .attr('for', id).attr('class', 'btn btn-' + icon[0][1] + ' btn-xs label-for-check')
            .append($('<i>').attr('class', icon[0][2]))
            .append(' <span class="badge">' + icon.length + '</span>'));
    }

    $('#userNotificationsFilterButtons').empty();
    if (count > 1) {
        $('#userNotificationsFilterButtons').append(buttons);
        setCheckboxOnChange();
    } else {
        // Show all cards without buttons, but remember the choices for returning types.
        filterNotificationsByCheckedButtons();
    }
}

function getCheckedFilterButtons() {
    var iconsList = {};
    var selector = '#userNotificationsFilterButtons .check-with-label:checked';
    $(selector).each(function (index) {
        var key = $(this).attr('data-filter');
        iconsList[key] = key;
    });
    return iconsList;
}

function checkIfCanDeleteNotifications() {
    var selector = '#topMenuUserNotifications .userNotifications.canDelete';
    if ($(selector).length) {
        $('#topMenuUserNotifications').removeClass('hasNothingToDelete');
        $('#topMenuUserNotifications').addClass('hasSomethingToDelete');
    } else {
        $('#topMenuUserNotifications').removeClass('hasSomethingToDelete');
        $('#topMenuUserNotifications').addClass('hasNothingToDelete');
    }
}

function setCheckboxOnChange() {
    $('.check-with-label').on('change', function () {
        if ($(this).is(':checked')) {
            delete hiddenNotificationFilters[$(this).attr('data-filter')];
        } else {
            hiddenNotificationFilters[$(this).attr('data-filter')] = true;
        }
        filterNotificationsByCheckedButtons();
    });
    // Rebuilt buttons keep the turned-off filters, so new cards must follow them too.
    filterNotificationsByCheckedButtons();
}

function filterNotificationsByCheckedButtons() {
    var hasFilters = $('#userNotificationsFilterButtons .check-with-label').length > 0;
    var iconsList = getCheckedFilterButtons();
    var selector = '#topMenuUserNotifications > ul .list-group .icon i';
    $(selector).each(function (index) {
        var parent = $(this).closest('div.userNotifications');
        if (hasFilters && empty(iconsList[getNotificationFilterKey(this)])) {
            $(parent).addClass('userNotificationsFilteredOut');
            $(parent).slideUp();
        } else if ($(parent).hasClass('userNotificationsFilteredOut')) {
            // Only show what a filter hid: other cards (e.g. a live that ended) may be hiding on purpose.
            $(parent).removeClass('userNotificationsFilteredOut');
            $(parent).slideDown();
        }
    });
}

function deleteAllNotifications() {
    animateChilds('#topMenuUserNotifications .dropdown-menu .list-group .canDelete', 'animate__flipOutX', 0.05);
    var url = webSiteRootURL + 'plugin/UserNotifications/View/User_notifications/delete.json.php';
    $.ajax({
        url: url,
        success: function (response) {
            //modal.hidePleaseWait();
            if (response.error) {
                avideoAlertError(response.msg);
            } else {
                //avideoToastSuccess(response.msg);
                setTimeout(function () {
                    $('#topMenuUserNotifications .dropdown-menu .list-group .canDelete').remove();
                    updateUserNotificationCount();
                }, 500);
            }
        }
    });
}

$(document).ready(function () {
    //Avoid dropdown menu close on click inside
    $(document).on('click', '#topMenuUserNotifications .dropdown-menu', function (e) {
        e.stopPropagation();
    });
    $('#topMenuUserNotifications').on('click', function (e) {
        $(this).find('.lazyload').lazy({
            effect: 'fadeIn',
            afterLoad: function (element) {
                element.removeClass('lazyload');
                element.addClass('lazyloadLoaded');
            }
        });
    });
    getUserNotification();
});
