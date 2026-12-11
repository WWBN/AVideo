/* APIs still used by the bundled Bootstrap 3 and jquery-lazy. Keep jQuery's real version. */
(function ($) {
    'use strict';
    if (!$.isFunction) {
        $.isFunction = function (value) { return typeof value === 'function'; };
    }
    if (!$.isArray) {
        $.isArray = Array.isArray;
    }
    if (!$.type) {
        $.type = function (value) {
            return value == null ? String(value) : Object.prototype.toString.call(value).slice(8, -1).toLowerCase();
        };
    }
    if (!$.isWindow) {
        $.isWindow = function (value) { return value != null && value === value.window; };
    }
    if (!$.camelCase) {
        $.camelCase = function (value) {
            return value.replace(/^-ms-/, 'ms-').replace(/-([a-z])/g, function (match, letter) { return letter.toUpperCase(); });
        };
    }
})(jQuery);
