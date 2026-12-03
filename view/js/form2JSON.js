/*
 * Plugin parameters form: the "Edit parameters" modal of the plugin manager (view/managerPlugins_body.php).
 *
 * jsonToForm(json, helper, info) renders a plugin data object (PluginAbstract::getDataObject()), using the
 * names/descriptions of getDataObjectHelper() and the advanced/experimental/deprecated flags of
 * getDataObjectInfo(). formToJson() returns that same object with the edited values: it starts from a copy of
 * the object, so values the form cannot edit (arrays, objects without type/value) are kept unchanged and the
 * original value types are preserved. avideoPluginHTML_* text blocks are display-only and are left out, as
 * before, so the plugin's current text is always used. Styles: view/css/pluginParametersForm.css.
 */
var PLUGIN_PARAM_CATEGORIES = ['advanced', 'experimental', 'deprecated'];
var PLUGIN_PARAM_HTML_PREFIX = 'avideoPluginHTML_';
// HTML input types a plugin may declare in {type, value}; anything else (e.g. "encrypted") is shown as text.
var PLUGIN_PARAM_INPUT_TYPES = ['text', 'password', 'email', 'url', 'number', 'color', 'date', 'time', 'datetime-local', 'tel'];

var pluginParametersForm = {
    source: {},
    saved: {},
    helper: {},
    info: {},
    fields: Object.create(null),
    order: [],
    baseline: '',
    codeSynced: '',
    idCounter: 0,
    eventsBound: false,
    filters: { advanced: false, experimental: false, deprecated: false }
};

function pluginParamText(key, fallback) {
    if (typeof pluginParametersFormText === 'object' && pluginParametersFormText && typeof pluginParametersFormText[key] === 'string') {
        return pluginParametersFormText[key];
    }
    return fallback;
}

function pluginParamClone(value) {
    if (typeof value === 'undefined') {
        return value;
    }
    return JSON.parse(JSON.stringify(value));
}

function pluginParamIsPlainObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function pluginParamHas(obj, key) {
    return pluginParamIsPlainObject(obj) && Object.prototype.hasOwnProperty.call(obj, key);
}

// What kind of control a value gets; 'readonly' values are only editable in the Code tab.
function pluginParamKind(key, value) {
    if (key.indexOf(PLUGIN_PARAM_HTML_PREFIX) === 0 && typeof value === 'string') {
        return 'html';
    }
    if (typeof value === 'boolean') {
        return 'boolean';
    }
    if (typeof value === 'number') {
        return 'number';
    }
    if (typeof value === 'string' || value === null) {
        return 'text';
    }
    if (pluginParamHas(value, 'type') && pluginParamHas(value, 'value')) {
        var isScalarValue = value.value === null || typeof value.value !== 'object';
        if (value.type === 'textarea' && isScalarValue) {
            return 'textarea';
        }
        if (value.type !== null && typeof value.type === 'object' && isScalarValue) {
            return 'select';
        }
        if (typeof value.type === 'string' && isScalarValue) {
            return 'input';
        }
    }
    return 'readonly';
}

function pluginParamValueToString(value) {
    if (value === null || typeof value === 'undefined') {
        return '';
    }
    return String(value);
}

function pluginParamNormalizeText(value) {
    return pluginParamValueToString(value).replace(/\r\n?/g, '\n');
}

// Browsers drop or rewrite values an input type cannot hold (type=number with "abc", type=color with "red"):
// fall back to a text input so an untouched field never changes the saved value.
function pluginParamSetInputValue($input, value) {
    var text = pluginParamValueToString(value);
    $input.val(text);
    if ($input.val() !== text) {
        $input.attr('type', 'text').removeAttr('step');
        $input.val(text);
    }
}

function pluginParamTextareaRows(text) {
    var lines = pluginParamNormalizeText(text).split('\n').length;
    return Math.max(3, Math.min(12, lines + 1));
}

function pluginParamCategories(key, info) {
    var categories = [];
    if (isPluginParameterAdvanced(key, info)) {
        categories.push('advanced');
    }
    if (isPluginParameterExperimental(key, info)) {
        categories.push('experimental');
    }
    if (isPluginParameterDeprecated(key, info)) {
        categories.push('deprecated');
    }
    return categories;
}

function pluginParamCategoryBadge(category) {
    var map = {
        advanced: { cls: 'label-info', icon: 'fas fa-sliders-h', text: pluginParamText('advanced', 'Advanced'), title: pluginParamText('advancedHelp', '') },
        experimental: { cls: 'label-warning', icon: 'fas fa-flask', text: pluginParamText('experimental', 'Experimental'), title: pluginParamText('experimentalHelp', '') },
        deprecated: { cls: 'label-danger', icon: 'fas fa-ban', text: pluginParamText('deprecated', 'Deprecated'), title: pluginParamText('deprecatedHelp', '') }
    };
    var item = map[category];
    var $badge = $('<span/>', { 'class': 'label ' + item.cls });
    if (item.title) {
        $badge.attr('title', item.title);
    }
    $badge.append($('<i/>', { 'class': item.icon, 'aria-hidden': 'true' })).append(document.createTextNode(' ' + item.text));
    return $badge;
}

function pluginParamHelpElement(description, name) {
    var $help = $('<div/>', { 'class': 'help-block plugin-param-help' });
    if (!description || description === name) {
        return $help;
    }
    if (typeof validURL === 'function' && validURL(description)) {
        $help.append(
            $('<a/>', { href: description, target: '_blank', rel: 'noopener noreferrer' })
                .append($('<i/>', { 'class': 'fas fa-question-circle', 'aria-hidden': 'true' }))
                .append(document.createTextNode(' ' + pluginParamText('help', 'Help')))
        );
    } else {
        // Descriptions are written by the plugin (getDataObjectHelper()) and may contain markup such as <br>.
        $help.html(description);
    }
    return $help;
}

function pluginParamBuildControl(field, inputId) {
    var value = field.original;
    var $input;
    switch (field.kind) {
        case 'boolean':
            $input = $('<input/>', { type: 'checkbox', id: inputId, 'class': 'jsonElement sr-only', value: 1 });
            $input.prop('checked', value);
            return $input;
        case 'number':
            $input = $('<input/>', { type: 'number', step: 'any', id: inputId, 'class': 'form-control jsonElement' });
            pluginParamSetInputValue($input, value);
            return $input;
        case 'text':
            if (typeof value === 'string' && (/[\r\n]/.test(value) || value.length > 120)) {
                $input = $('<textarea/>', { id: inputId, 'class': 'form-control jsonElement', rows: pluginParamTextareaRows(value) });
                $input.val(value);
                return $input;
            }
            $input = $('<input/>', { type: 'text', id: inputId, 'class': 'form-control jsonElement' });
            if (value === null) {
                $input.attr('placeholder', 'null');
            }
            $input.val(pluginParamValueToString(value));
            return $input;
        case 'textarea':
            $input = $('<textarea/>', { id: inputId, 'class': 'form-control jsonElement', rows: pluginParamTextareaRows(value.value) });
            $input.val(pluginParamValueToString(value.value));
            return $input;
        case 'input':
            var type = String(value.type).toLowerCase();
            if (PLUGIN_PARAM_INPUT_TYPES.indexOf(type) === -1) {
                type = 'text';
            }
            // Attributes whose name is also a jQuery method (autocomplete is jQuery UI's) must go through attr().
            $input = $('<input/>', { type: type, id: inputId, 'class': 'form-control jsonElement' }).attr('autocomplete', 'off');
            if (type === 'number') {
                $input.attr('step', 'any');
            }
            pluginParamSetInputValue($input, value.value);
            return $input;
        case 'select':
            $input = $('<select/>', { id: inputId, 'class': 'form-control jsonElement' });
            var current = pluginParamValueToString(value.value);
            var found = false;
            $.each(value.type, function (optionValue, optionLabel) {
                var $option = $('<option/>').val(String(optionValue)).text(pluginParamValueToString(optionLabel));
                if (!found && String(optionValue) === current) {
                    $option.prop('selected', true);
                    found = true;
                }
                $input.append($option);
            });
            if (!found) {
                // The saved value is not one of the options (e.g. an option the plugin removed): keep it selectable
                // so opening and saving the form never replaces it with the first option.
                var label = (current === '' ? '—' : current) + ' (' + pluginParamText('currentValue', 'current value') + ')';
                $input.prepend($('<option/>').val(current).text(label).prop('selected', true));
            }
            return $input;
    }
    return null;
}

function pluginParamBuildRow(field) {
    var inputId = 'pluginParam' + (++pluginParametersForm.idCounter);
    var helper = pluginParamHas(pluginParametersForm.helper, field.key) && pluginParamIsPlainObject(pluginParametersForm.helper[field.key]) ? pluginParametersForm.helper[field.key] : null;
    var name = helper && helper.name ? String(helper.name) : field.key;
    var description = helper && helper.description ? String(helper.description) : '';
    var $row = $('<div/>', { 'class': 'plugin-param plugin-param-' + field.kind }).attr('data-key', field.key);
    field.categories.forEach(function (category) {
        $row.addClass('is_' + category);
    });

    if (field.kind === 'html') {
        // Plugin-made section text (e.g. GoogleAds_IMA "Tag N" headings), shown as written.
        $row.append($('<div/>', { 'class': 'plugin-param-html' }).html(field.original));
        field.$row = $row;
        field.search = '';
        return $row;
    }

    var $label = $('<label/>', { 'class': 'plugin-param-label' }).html(name);
    if (field.kind !== 'readonly') {
        $label.attr('for', inputId);
    }
    var $headText = $('<div/>', { 'class': 'plugin-param-head-text' }).append($label);
    if (helper && helper.name && name !== field.key) {
        $headText.append($('<code/>', { 'class': 'plugin-param-key' }).text(field.key));
    }
    field.categories.forEach(function (category) {
        $headText.append(pluginParamCategoryBadge(category));
    });
    $headText.append($('<span/>', { 'class': 'label label-primary plugin-param-changed-badge' }).text(pluginParamText('changed', 'Changed')));

    var $head = $('<div/>', { 'class': 'plugin-param-head' });
    var $help = pluginParamHelpElement(description, name);
    var $control = pluginParamBuildControl(field, inputId);
    field.$input = $control;

    if (field.kind === 'boolean') {
        var $switch = $('<div/>', { 'class': 'material-switch' })
            .append($control)
            .append($('<label/>', { 'for': inputId, 'class': 'label-success' }));
        $head.append($switch).append($headText);
        $row.append($head).append($help);
    } else {
        $head.append($headText);
        $row.append($head);
        if (field.kind === 'readonly') {
            $row.append($('<pre/>').text(JSON.stringify(field.original, null, 2)));
            $help.append($('<div/>', { 'class': 'text-muted' }).text(pluginParamText('codeOnly', 'This value can only be edited in the Code tab.')));
        } else if (field.kind === 'input' && $control.attr('type') === 'password') {
            var $reveal = $('<button/>', { type: 'button', 'class': 'btn btn-default plugin-param-reveal', title: pluginParamText('showPassword', 'Show password'), 'aria-label': pluginParamText('showPassword', 'Show password') })
                .append($('<i/>', { 'class': 'fas fa-eye', 'aria-hidden': 'true' }));
            $row.append($('<div/>', { 'class': 'input-group' }).append($control).append($('<span/>', { 'class': 'input-group-btn' }).append($reveal)));
        } else {
            $row.append($control);
        }
        $row.append($('<div/>', { 'class': 'help-block plugin-param-error hidden' }));
        $row.append($help);
    }

    field.$row = $row;
    field.search = (field.key + ' ' + $('<div/>').html(name).text() + ' ' + $('<div/>').html(description).text()).toLowerCase();
    return $row;
}

// The value a field holds now, in the same shape (and, where possible, type) as the original.
function pluginParamRead(field) {
    var original = field.original;
    var raw;
    switch (field.kind) {
        case 'boolean':
            return field.$input.prop('checked');
        case 'number':
            raw = String(field.$input.val()).trim();
            if (raw !== '' && isFinite(Number(raw))) {
                return Number(raw);
            }
            return raw;
        case 'text':
            raw = field.$input.val();
            if (pluginParamNormalizeText(original) === pluginParamNormalizeText(raw) && (original !== null || raw === '')) {
                return original;
            }
            return raw;
        case 'textarea':
        case 'input':
        case 'select':
            var copy = pluginParamClone(original);
            raw = field.$input.val();
            if (raw === null || typeof raw === 'undefined') {
                raw = '';
            }
            if (pluginParamNormalizeText(original.value) === pluginParamNormalizeText(raw) && (original.value !== null || raw === '')) {
                return copy;
            }
            if (typeof original.value === 'number' && String(raw).trim() !== '' && isFinite(Number(raw))) {
                copy.value = Number(raw);
            } else if (typeof original.value === 'boolean' && (raw === 'true' || raw === 'false')) {
                copy.value = raw === 'true';
            } else {
                copy.value = raw;
            }
            return copy;
    }
    return pluginParamClone(original);
}

function pluginParamValidationError(field) {
    if (field.kind === 'number' && typeof pluginParamRead(field) !== 'number') {
        return pluginParamText('mustBeNumber', 'Please enter a number.');
    }
    if (field.kind === 'input' && field.$input.attr('type') === 'number') {
        var raw = String(field.$input.val()).trim();
        var input = field.$input[0];
        if (raw === '' && field.original.value === null && !(input && input.validity && input.validity.badInput)) {
            return '';
        }
        if (raw === '' || !isFinite(Number(raw))) {
            return pluginParamText('mustBeNumber', 'Please enter a number.');
        }
    }
    return '';
}

function pluginParamIsChanged(field) {
    if (field.kind === 'html' || field.kind === 'readonly') {
        return false;
    }
    var saved = pluginParamHas(pluginParametersForm.saved, field.key) ? pluginParametersForm.saved[field.key] : undefined;
    return JSON.stringify(pluginParamRead(field)) !== JSON.stringify(saved);
}

function pluginParamRefreshField(field) {
    field.$row.toggleClass('plugin-param-is-changed', pluginParamIsChanged(field));
    var error = pluginParamValidationError(field);
    field.$row.toggleClass('has-error', !!error);
    field.$row.find('.plugin-param-error').text(error).toggleClass('hidden', !error);
}

function pluginParamChangedCount() {
    var total = 0;
    pluginParametersForm.order.forEach(function (key) {
        if (pluginParamIsChanged(pluginParametersForm.fields[key])) {
            total++;
        }
    });
    return total;
}

function pluginParametersFormRefreshStatus() {
    var $status = $('#pluginParamsStatus');
    if (!$status.length) {
        return;
    }
    var codeActive = $('#code').hasClass('active');
    if (codeActive) {
        var codeChanged = $('#inputData').val() !== pluginParametersForm.codeSynced || pluginParametersFormIsDirty();
        $status.toggleClass('text-warning', codeChanged).text(codeChanged ? pluginParamText('unsavedChanges', 'Unsaved changes') : '');
        return;
    }
    var changed = pluginParamChangedCount();
    var text = '';
    if (changed > 0) {
        text = changed + ' ' + pluginParamText('changedSettings', 'changed setting(s)');
    } else if (pluginParametersFormIsDirty()) {
        // e.g. settings removed in the Code tab: no field shows a mark, but saving changes something
        text = pluginParamText('unsavedChanges', 'Unsaved changes');
    }
    $status.toggleClass('text-warning', text !== '').text(text);
}

function pluginParametersFormApplyFilters() {
    var state = pluginParametersForm;
    var query = String($('#pluginParamsSearch').val() || '').trim().toLowerCase();
    var shown = 0;
    var total = 0;
    state.order.forEach(function (key) {
        var field = state.fields[key];
        var categoriesVisible = field.categories.every(function (category) {
            return state.filters[category];
        });
        var visible;
        if (field.kind === 'html') {
            visible = !query && categoriesVisible;
        } else {
            total++;
            // A search looks in every setting, including the categories that are switched off (their badges
            // still tell which category each result belongs to).
            visible = query ? field.search.indexOf(query) !== -1 : categoriesVisible;
            if (visible) {
                shown++;
            }
        }
        field.$row.toggleClass('hidden', !visible);
    });
    $('#jsonElements .plugin-params-intro').toggleClass('hidden', !!query);
    $('#pluginParamsEmpty').toggleClass('hidden', shown > 0);
    $('#pluginParamsCount').text(pluginParamText('showing', 'Showing') + ' ' + shown + ' / ' + total);
    $('.plugin-param-filter').each(function () {
        var category = $(this).attr('data-category');
        var active = !!state.filters[category];
        $(this).toggleClass('active', active).attr('aria-pressed', active ? 'true' : 'false');
        $(this).find('.plugin-param-filter-state').attr('class', 'plugin-param-filter-state ' + (active ? 'fas fa-check-square' : 'far fa-square'));
    });
}

function pluginParametersFormBindEvents() {
    if (pluginParametersForm.eventsBound) {
        return;
    }
    pluginParametersForm.eventsBound = true;
    $(document).on('input change', '#jsonElements .jsonElement', function () {
        var key = $(this).closest('.plugin-param').attr('data-key');
        var field = pluginParametersForm.fields[key];
        if (field && field.$input && field.$input[0] === this) {
            pluginParamRefreshField(field);
            pluginParametersFormRefreshStatus();
        }
    });
    $(document).on('input', '#inputData', pluginParametersFormRefreshStatus);
    $(document).on('input', '#pluginParamsSearch', pluginParametersFormApplyFilters);
    $(document).on('click', '.plugin-param-filter', function () {
        var category = $(this).attr('data-category');
        pluginParametersForm.filters[category] = !pluginParametersForm.filters[category];
        pluginParametersFormApplyFilters();
    });
    $(document).on('click', '#jsonElements .plugin-param-reveal', function () {
        var $input = $(this).closest('.input-group').find('input');
        var reveal = $input.attr('type') === 'password';
        $input.attr('type', reveal ? 'text' : 'password');
        $(this).find('i').attr('class', reveal ? 'fas fa-eye-slash' : 'fas fa-eye');
    });
    // The mouse wheel would silently change a focused number while the list scrolls.
    $(document).on('wheel', '#jsonElements input[type="number"]', function () {
        if (document.activeElement === this) {
            this.blur();
        }
    });
}

// Category borders use the colors the active theme gives its label-info/warning/danger/primary badges, so the
// border always matches the badge (view/css/custom/ themes differ: cyborg's label-info is purple).
function pluginParamSyncThemeColors($scope) {
    var map = { advanced: 'label-info', experimental: 'label-warning', deprecated: 'label-danger', changed: 'label-primary' };
    var element = $scope.closest('.modal').get(0) || $scope.get(0);
    if (!element || !window.getComputedStyle) {
        return;
    }
    Object.keys(map).forEach(function (name) {
        var $probe = $('<span/>', { 'class': 'label ' + map[name] }).css({ position: 'absolute', visibility: 'hidden' }).appendTo($scope);
        var color = window.getComputedStyle($probe.get(0)).backgroundColor;
        $probe.remove();
        if (color && color !== 'transparent' && color !== 'rgba(0, 0, 0, 0)') {
            element.style.setProperty('--plugin-param-' + name + '-color', color);
        }
    });
}

// Builds the form from json; keeps the saved snapshot (for "Changed" marks and unsaved-changes checks) unless
// keepSaved is true, which is used when the Code tab is applied back to the form.
function pluginParametersFormRender(json, keepSaved) {
    var state = pluginParametersForm;
    pluginParametersFormBindEvents();
    state.source = pluginParamIsPlainObject(json) ? pluginParamClone(json) : {};
    state.fields = Object.create(null);
    state.order = [];

    var $container = $('#jsonElements');
    $container.empty();
    pluginParamSyncThemeColors($container);

    var intro = pluginParamHas(state.helper, 'avideoPluginDescription') ? state.helper.avideoPluginDescription : null;
    if (pluginParamIsPlainObject(intro)) {
        $container.append(
            $('<div/>', { 'class': 'alert alert-info plugin-params-intro' })
                .append($('<strong/>').html(pluginParamValueToString(intro.name)))
                .append($('<div/>').html(pluginParamValueToString(intro.description)))
        );
    }

    Object.keys(state.source).forEach(function (key) {
        var value = state.source[key];
        var field = {
            key: key,
            kind: pluginParamKind(key, value),
            original: value,
            categories: pluginParamCategories(key, state.info)
        };
        state.fields[key] = field;
        state.order.push(key);
        $container.append(pluginParamBuildRow(field));
    });
    $container.append($('<div/>', { id: 'pluginParamsEmpty', 'class': 'plugin-params-empty text-muted hidden' }).text(pluginParamText('noMatch', 'No settings match your search.')));

    if (!keepSaved) {
        state.saved = pluginParamClone(state.source);
        state.baseline = JSON.stringify(formToJson());
    }
    state.order.forEach(function (key) {
        pluginParamRefreshField(state.fields[key]);
    });
    pluginParametersFormSyncCode();
    countPluginParametersType();
    pluginParametersFormApplyFilters();
    pluginParametersFormRefreshStatus();
    $container.find('[data-toggle="tooltip"]').tooltip({ container: 'body', html: true });
}

// Writes the form into the Code tab (#inputData, which is also what the old code read).
function pluginParametersFormSyncCode() {
    var text = JSON.stringify(formToJson(), null, 2);
    $('#inputData').val(text);
    pluginParametersForm.codeSynced = text;
}

// Applies the Code tab to the form. Returns an error message, or '' when the JSON was applied (or unchanged).
function pluginParametersFormApplyCode() {
    var text = $('#inputData').val();
    if (text === pluginParametersForm.codeSynced) {
        return '';
    }
    var parsed;
    if (String(text).trim() === '') {
        // An empty Code tab is the documented way to reset a plugin: show it as a form with no saved values.
        pluginParametersFormRender({}, true);
        return '';
    }
    try {
        parsed = JSON.parse(text);
    } catch (e) {
        return pluginParamText('invalidJSON', 'The Code tab does not contain valid JSON.') + ' ' + e.message;
    }
    if (!pluginParamIsPlainObject(parsed)) {
        return pluginParamText('invalidJSON', 'The Code tab does not contain valid JSON.');
    }
    pluginParametersFormRender(parsed, true);
    return '';
}

function pluginParametersFormIsDirty() {
    return JSON.stringify(formToJson()) !== pluginParametersForm.baseline;
}

// The first field that cannot be saved, made visible and focused; null when the form is valid.
function pluginParametersFormFirstInvalid() {
    var state = pluginParametersForm;
    for (var i = 0; i < state.order.length; i++) {
        var field = state.fields[state.order[i]];
        if (pluginParamValidationError(field)) {
            pluginParamRefreshField(field);
            if (field.$row.hasClass('hidden')) {
                $('#pluginParamsSearch').val('');
                field.categories.forEach(function (category) {
                    state.filters[category] = true;
                });
                pluginParametersFormApplyFilters();
            }
            field.$row[0].scrollIntoView({ block: 'center' });
            field.$input.trigger('focus');
            return field;
        }
    }
    return null;
}

function jsonToForm(json, helper, info) {
    pluginParametersForm.helper = pluginParamIsPlainObject(helper) ? helper : {};
    pluginParametersForm.info = pluginParamIsPlainObject(info) ? info : {};
    pluginParametersFormRender(json, false);
}

function formToJson() {
    var state = pluginParametersForm;
    var json = {};
    Object.keys(state.source).forEach(function (key) {
        var field = state.fields[key];
        if (field && field.kind === 'html') {
            return;
        }
        // defineProperty: a plain assignment would drop a key named "__proto__".
        Object.defineProperty(json, key, {
            value: field ? pluginParamRead(field) : pluginParamClone(state.source[key]),
            enumerable: true,
            writable: true,
            configurable: true
        });
    });
    return json;
}

function isPluginParameterDeprecated(parameter_name, info) {
    if (!pluginParamHas(info, parameter_name) || !pluginParamIsPlainObject(info[parameter_name])) {
        return false;
    }
    return !!info[parameter_name].is_deprecated;
}

function isPluginParameterExperimental(parameter_name, info) {
    if (!pluginParamHas(info, parameter_name) || !pluginParamIsPlainObject(info[parameter_name])) {
        return false;
    }
    return !!info[parameter_name].is_experimental;
}

function isPluginParameterAdvanced(parameter_name, info) {
    if (!pluginParamHas(info, parameter_name) || !pluginParamIsPlainObject(info[parameter_name])) {
        return false;
    }
    return !!info[parameter_name].is_advanced;
}

// Shows each category filter button with the number of settings in it (hidden when there are none).
function countPluginParametersType() {
    var state = pluginParametersForm;
    PLUGIN_PARAM_CATEGORIES.forEach(function (category) {
        var total = 0;
        state.order.forEach(function (key) {
            var field = state.fields[key];
            if (field.kind !== 'html' && field.categories.indexOf(category) !== -1) {
                total++;
            }
        });
        var $button = $('.plugin-param-filter[data-category="' + category + '"]');
        $button.find('.badge').text(total);
        $button.toggleClass('hidden', total === 0);
    });
}
