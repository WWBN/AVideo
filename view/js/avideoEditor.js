/**
 * Behavior of the standard plugin editor printed by AVideoEditor::printEditor() (objects/AVideoEditor.php): one form and one table.
 *
 * avideoEditor.extend(name, {...}) adds what the PHP description cannot express. Call it before the page is ready:
 *   columns: {key: function (value, row) { return safeHtml; }}
 *   beforeSubmit(data): data is the serializeArray() list; return it, a Promise of it, or false to stop
 *   onEdit(row), onReset(), onSaved(response), onDeleted(row), onAction(name, row)
 *   canEditRow(row), canDeleteRow(row), canActionRow(name, row), ajaxData(d): filters sent to the list endpoint
 *   edit(row): replaces the form, for screens that open the record somewhere else
 *
 * Helpers for the screens: avideoEditor.plain(), esc(), label(text, bootstrapClass) and post(url, data, onSuccess).
 */
window.avideoEditor = (function ($) {
    'use strict';

    var AUTOCOMPLETE_RESET = {user: 'resetUserAutocomplete', video: 'resetvideoAutocomplete', playlist: 'resetPlaylistAutocomplete'};
    var AUTOCOMPLETE_INPUT = {user: 'user', video: 'video', playlist: 'Playlist'};
    var AUTOCOMPLETE_REQUIRED = {user: 'Please select a user', video: 'Please select a video', playlist: 'Please select a playlist'};
    var STATUS_CLASS = {a: 'success', i: 'default', c: 'warning', e: 'info', r: 'primary', success: 'success', pending: 'warning', canceled: 'danger'};
    var extensions = {};

    // Names saved by the setters are already HTML encoded; users and older rows can be plain.
    function plain(text) {
        return String(text === null || typeof text === 'undefined' ? '' : text)
            .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;|&apos;/g, "'").replace(/&amp;/g, '&');
    }

    function esc(text) {
        return plain(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function label(text, css) {
        return '<span class="label label-' + css + '">' + esc(text) + '</span>';
    }

    function button(css, icon, title) {
        return '<button type="button" class="btn btn-xs ' + css + '" title="' + esc(title) + '" aria-label="' + esc(title) + '"><i class="' + icon + '" aria-hidden="true"></i></button>';
    }

    function fill(template, row) {
        return plain(template).replace(/\{(\w+)\}/g, function (match, key) { return plain(row[key]); });
    }

    function optionText(column, value) {
        return column.options && Object.prototype.hasOwnProperty.call(column.options, value) ? plain(column.options[value]) : plain(value);
    }

    var renderers = {
        text: function (value, row, column) { return esc(optionText(column, value)); },
        html: function (value) { return value === null || typeof value === 'undefined' ? '' : value; },
        main: function (value, row, column) { return '<span class="content-editor-main">' + esc(optionText(column, value)) + '</span>'; },
        clamp: function (value) { return '<span class="content-editor-sub content-editor-clamp">' + esc(value) + '</span>'; },
        price: function (value) {
            return '<span class="content-editor-price">' + esc(value === null || value === '' || isNaN(value) ? value : Number(value).toFixed(2)) + '</span>';
        },
        timestamp: function (value) { return Number(value) ? esc(new Date(value * 1000).toLocaleString()) : ''; },
        bool: function (value) { return Number(value) ? label(__('Yes'), 'success') : label(__('No'), 'default'); },
        status: function (value, row, column) { return value === null || value === '' ? '' : label(optionText(column, value), STATUS_CLASS[value] || 'default'); }
    };

    function getColumn(column, custom) {
        var type = renderers[column.type] ? column.type : 'text';
        return {
            data: column.data,
            defaultContent: '',
            visible: column.visible !== false,
            orderable: column.orderable !== false,
            className: column.className || '',
            render: function (value, renderType, row) {
                if (renderType === 'filter') {
                    return [optionText(column, value), plain(row[column.text])].concat($.map(column.sub || [], function (key) { return plain(row[key]); })).join(' ');
                }
                if (renderType !== 'display') {
                    return value;
                }
                var text = column.text && row[column.text] ? row[column.text] : value;
                var html = (custom ? custom(value, row) : renderers[type](text, row, column)) + $.map(column.sub || [], function (key) {
                    return row[key] ? '<span class="content-editor-sub content-editor-clamp">' + esc(row[key]) + '</span>' : '';
                }).join('');
                var image = column.photo || column.poster;
                if (!image) {
                    return html;
                }
                return '<div class="content-editor-user">' + (row[image] ? '<img src="' + esc(row[image]) + '"' + (column.poster ? ' class="content-editor-poster"' : '') + ' alt="" loading="lazy">' : '') + '<div>' + html + '</div></div>';
            }
        };
    }

    function setValue(field, value) {
        var $field = $('#' + field.id);
        value = value === null || typeof value === 'undefined' ? '' : value;
        if (field.type === 'usergroups') {
            // ids, or the rows of the table that links the record with the groups
            var ids = $.map(value || [], function (group) { return String(group && group.users_groups_id || group); });
            $field.find('input').each(function () { this.checked = ids.indexOf(this.value) >= 0; });
            $field.prop('open', ids.length > 0);
            countGroups($field);
            return;
        }
        if (AUTOCOMPLETE_RESET[field.type]) {
            $field.val(Number(value) || 0);
            if (Number(value)) {
                $field.trigger('change'); // loads the name and the photo
            }
            return;
        }
        if (field.type === 'timestamp') {
            var date = new Date(value * 1000); // the input wants the local time without the time zone
            $field.val(Number(value) ? new Date(date - date.getTimezoneOffset() * 60000).toISOString().slice(0, 19) : '');
            return;
        }
        if (field.type === 'checkbox') {
            $field.prop('checked', !!Number(value));
            return;
        }
        if (field.type === 'number' && value !== '' && !isNaN(value)) {
            value = Number(value); // DECIMAL columns come with all the zeros: 5.0000000000
        }
        value = field.decode ? plain(value) : value;
        if ($field.is('select') && !$field.find('option').filter(function () { return this.value === String(value); }).length) {
            // the list can be limited: keep the saved value instead of silently changing it
            $field.append($('<option>', {value: value, text: value === '' ? '-' : optionText({options: field.texts}, value)}));
        }
        $field.val(value);
        if (field.type === 'html') {
            $field.trigger('change'); // select2 and similar show their own copy of the value
        }
    }

    function countGroups($field) {
        $field.find('.badge').text($field.find('input:checked').length || '');
    }

    function post(url, data, onSuccess) {
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + url,
            data: Array.isArray(data) ? data.concat({name: 'globalToken', value: getGlobalToken()}) : $.extend({globalToken: getGlobalToken()}, data),
            dataType: 'json',
            type: 'post',
            success: function (response) {
                if (!response || response.error) {
                    avideoAlertError(response && response.msg ? response.msg : __('Request failed'));
                    return;
                }
                onSuccess(response);
            },
            error: function (xhr) {
                avideoAlertError(xhr.responseJSON && xhr.responseJSON.msg ? xhr.responseJSON.msg : __('Request failed. Please check your connection.'));
            },
            complete: function () {
                modal.hidePleaseWait();
            }
        });
    }

    function editor(options) {
        options = $.extend({}, options, extensions[options.name]);
        var custom = options.columns && !Array.isArray(options.columns) ? options.columns : {};
        var columns = options.columnList || [];
        var endpoints = $.extend({list: 'list.json.php', save: 'add.json.php', remove: 'delete.json.php'}, options.endpoints);
        var $table = $('#' + options.name + 'Table');
        var $form = $('#panel' + options.name + 'Form');
        var $filters = $('#' + options.name + 'Filters');
        var form = $form[0];
        var $id = $('#' + options.name + 'id');
        var canEdit = options.canEdit || !!options.edit;
        if (!$table.length || ($.fn.DataTable.isDataTable && $.fn.DataTable.isDataTable($table[0]))) {
            return null;
        }

        function rowOf(element) {
            return table.row($(element).closest('tr')).data();
        }

        $.each(options.fields || [], function (index, field) {
            var column = columns.filter(function (item) { return item.data === field.row; })[0];
            field.texts = column && column.options; // the table can name values that the form does not offer
        });

        var tableColumns = columns.map(function (column) { return getColumn(column, custom[column.data]); });
        if ($table.find('thead th').length > columns.length) {
            tableColumns.push({
                data: null, orderable: false, searchable: false, render: function (value, type, row) {
                    var html = $.map(options.actions || {}, function (action, name) {
                        return options.canActionRow && !options.canActionRow(name, row) ? null : button((action[2] || 'btn-default') + ' content-editor-action content-editor-action-' + name, action[0], action[1]);
                    });
                    if (canEdit && (!options.canEditRow || options.canEditRow(row))) {
                        html.push(button('btn-default content-editor-edit', options.editIcon, options.edit ? options.editTitle : __('Edit')));
                    }
                    if (options.canDelete && (!options.canDeleteRow || options.canDeleteRow(row))) {
                        html.push(button('btn-danger content-editor-delete', options.deleteIcon, options.deleteTitle));
                    }
                    return '<div class="avideo-table-actions">' + html.join('') + '</div>';
                }
            });
        }
        var table = $table.DataTable({
            dom: window.avideoTableLayout || 'lfrtip',
            processing: true,
            serverSide: !!options.serverSide,
            searching: options.searching !== false,
            deferRender: true,
            order: options.order || [[0, 'desc']],
            columns: tableColumns,
            ajax: options.legacyResponse ? avideoDataTableAjax({url: webSiteRootURL + options.url + endpoints.list, extraParams: options.data}) : {
                url: webSiteRootURL + options.url + endpoints.list,
                data: function (d) {
                    $.extend(d, options.data);
                    $.each($filters.serializeArray(), function (index, item) { d[item.name] = item.value; });
                    return options.ajaxData ? options.ajaxData(d) || d : d;
                },
                dataSrc: function (json) {
                    if (json.error && json.msg) {
                        avideoToastError(json.msg);
                    }
                    return json.data || [];
                },
                // DataTables would show a native alert and keep "Loading" forever
                error: function (xhr, status) {
                    if (status === 'abort') {
                        return;
                    }
                    $table.trigger('processing.dt', [table.settings()[0], false]);
                    avideoToastError(__('Request failed. Please check your connection.'));
                }
            },
            createdRow: function (tr, row) {
                $(tr).toggleClass('content-editor-row-editing', !!form && String(row.id) === $id.val());
            }
        });

        $filters.on('submit', function (evt) {
            evt.preventDefault();
        }).on('change', function () {
            table.ajax.reload();
        }).on('reset', function () {
            setTimeout(function () { table.ajax.reload(); }); // after the browser cleared the fields
        });

        function markEditing(row) {
            var id = row ? row.id : '';
            $id.val(id);
            $form.toggleClass('content-editor-editing', !!row);
            $form.find('.content-editor-copy').toggleClass('hidden', !row);
            $form.find('[type="submit"]').prop('disabled', !row && !options.canCreate);
            $form.find('.content-editor-title-text').text(row ? plain(options.editTitle) + ': ' + fill(options.rowTitle, row) : plain(options.canCreate ? options.newTitle : options.editTitle));
            $table.find('tbody tr').each(function () {
                var data = table.row(this).data();
                $(this).toggleClass('content-editor-row-editing', !!data && !!row && String(data.id) === String(id));
            });
        }

        function change(endpoint, data, onSuccess) {
            post(options.url + endpoint, data, function (response) {
                onSuccess(response);
                table.ajax.reload(null, false);
            });
        }

        function setDefaults() {
            $.each(options.fields, function (index, field) {
                if (field.type === 'timestamp' && field.value && !$id.val()) {
                    setValue(field, field.value);
                }
            });
        }

        function resetAutocomplete(field) {
            var reset = window[AUTOCOMPLETE_RESET[field.type] + field.id];
            if (typeof reset === 'function') {
                reset();
            }
        }

        // The search boxes post the id under their own element id, and a visible text that no endpoint reads.
        function getData() {
            var data = $form.serializeArray();
            var valid = true;
            $.each(options.fields, function (index, field) {
                if (!AUTOCOMPLETE_RESET[field.type]) {
                    if (field.type === 'checkbox' && !$('#' + field.id).prop('checked')) {
                        data.push({name: field.name, value: 0}); // the browser does not send an unchecked box
                    } else if (field.type === 'timestamp') {
                        $.each(data, function (i, item) {
                            if (item.name === field.name) {
                                item.value = item.value ? Math.floor(new Date(item.value).getTime() / 1000) : '';
                            }
                        });
                    }
                    return;
                }
                var value = Number($('#' + field.id).val()) || 0;
                var textName = AUTOCOMPLETE_INPUT[field.type] + field.id;
                var $text = $form.find('[name="' + textName + '"]');
                data = data.filter(function (item) { return [field.id, textName].indexOf(item.name) < 0; });
                data.push({name: field.name, value: value || (field.required ? '' : 'null')}); // ObjectYPT::save() stores 'null' as NULL
                if (valid && !value && (field.required || String($text.val() || '').trim())) { // also a name typed but not chosen
                    valid = false;
                    avideoToastError(__(AUTOCOMPLETE_REQUIRED[field.type]));
                    $text.trigger('focus');
                }
            });
            return valid ? data : false;
        }

        if (form) {
            $.each(options.fields, function (index, field) {
                if (field.type === 'date') {
                    $('#' + field.id).datetimepicker({format: 'yyyy-mm-dd hh:ii', autoclose: true});
                } else if (field.type === 'usergroups') {
                    $('#' + field.id).on('change', 'input', function () { countGroups($('#' + field.id)); });
                }
                $('#' + field.id + 'Clear').on('click', function () { resetAutocomplete(field); });
            });

            setDefaults();

            // A form reset never touches hidden inputs: without this the next new record overwrites the edited one.
            $form.on('reset', function () {
                $.each(options.fields, function (index, field) {
                    resetAutocomplete(field);
                    if (AUTOCOMPLETE_RESET[field.type] && field.value) {
                        setValue(field, field.value); // now, not in onReset(): it runs after an edit filled the fields
                    }
                    if (field.type === 'usergroups' || field.type === 'hidden') {
                        setValue(field, null);
                    }
                });
                markEditing(null);
                setTimeout(function () { // after the browser restored the values
                    $form.find('select.select2-hidden-accessible').trigger('change');
                    setDefaults();
                });
                if (options.onReset) {
                    setTimeout(options.onReset);
                }
            });

            $form.on('submit', function (evt) {
                evt.preventDefault();
                var submitter = evt.originalEvent && evt.originalEvent.submitter;
                var data = getData();
                if (data && submitter && submitter.value === 'copy') {
                    data = data.filter(function (item) { return item.name !== 'id'; });
                }
                if (data && options.beforeSubmit) {
                    data = options.beforeSubmit(data);
                }
                $.when(data).then(function (data) {
                    if (!data) {
                        return;
                    }
                    change(endpoints.save, data, function (response) {
                        avideoToastSuccess(__('Your register has been saved!'));
                        form.reset();
                        if (options.onSaved) {
                            options.onSaved(response);
                        }
                    });
                });
            });
        }

        $table.on('click', '.content-editor-edit', function () {
            var row = rowOf(this);
            if (options.edit) {
                options.edit(row);
                return;
            }
            form.reset();
            $.each(options.fields, function (index, field) {
                setValue(field, row[field.row]);
            });
            markEditing(row);
            if (options.onEdit) {
                setTimeout(function () { options.onEdit(row); }); // after the pending onReset()
            }
            form.scrollIntoView({block: 'nearest'});
        });

        $table.on('click', '.content-editor-delete', async function () {
            var row = rowOf(this);
            if (!await avideoConfirm(fill(options.deleteMessage, row))) {
                return;
            }
            change(endpoints.remove, {id: row.id}, function () {
                avideoToastSuccess(plain(options.deletedMessage));
                if (form && $id.val() === String(row.id)) {
                    form.reset();
                }
                if (options.onDeleted) {
                    options.onDeleted(row);
                }
            });
        });

        $table.on('click', '.content-editor-action', function () {
            var match = this.className.match(/content-editor-action-(\S+)/);
            options.onAction(match[1], rowOf(this), table);
        });

        // DataTables cannot measure a hidden table
        $('a[data-toggle="tab"]').on('shown.bs.tab', function () {
            if ($table.is(':visible')) {
                table.columns.adjust();
            }
        });
        return table;
    }

    function init(options) {
        // "columns" is the list from PHP; the extension uses the same word for the custom renderers
        return editor($.extend({}, options, {columnList: options.columns, columns: null}));
    }

    init.extend = function (name, extension) {
        extensions[name] = $.extend(extensions[name] || {}, extension);
    };
    init.plain = plain;
    init.esc = esc;
    init.label = label;
    init.post = post;
    return init;
})(jQuery);
