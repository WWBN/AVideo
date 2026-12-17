(function ($) {
    'use strict';
    $(function () {
        var selected = 0;
        var searching = 0;
        function request(data, done, target) {
            var controls = $('#didit-account-admin :input, .didit-webhook-button');
            data.globalToken = adminSaveToken;
            controls.prop('disabled', true);
            modal.showPleaseWait();
            $.ajax({url: webSiteRootURL + 'plugin/CustomizeAdvanced/diditAdmin.json.php', type: 'POST', dataType: 'json', data: data})
                .done(function (response) {
                    $(target).text(response.msg || '').toggleClass('text-danger', !!response.error);
                    if (!response.error && done) { done(response); }
                }).fail(function (xhr) {
                    $(target).addClass('text-danger').text((xhr.responseJSON && xhr.responseJSON.msg) || adminSettingsMessages.error);
                }).always(function () {
                    controls.prop('disabled', false);
                    $('#didit-admin-apply').prop('disabled', !selected);
                    modal.hidePleaseWait();
                });
        }
        function account(response) {
            var info = response.account;
            var state = {verified: __('Verified'), denied: __('Blocked'), required: __('New verification required'), pending: __('Pending'), review: __('In review'), purging: __('Finishing privacy checks')};
            $('#didit-admin-account-state').text(info.user.name + ' (@' + info.user.user + ') #' + info.user.id + ' — ' +
                (info.sandbox ? 'Sandbox' : 'Live') + ': ' + (state[info.status] || info.status) + (info.manual ? ' (' + __('administrator override') + ')' : ''));
            var list = $('#didit-admin-history').empty();
            var actions = {approve: __('Approved manually'), block: __('Blocked manually'), require_new: __('Required a new Didit check')};
            info.history.forEach(function (item) {
                $('<li>').addClass('list-group-item').text(item.created + ' UTC — Admin #' + item.admin_users_id + ': ' + (actions[item.action] || item.action) + ' — ' + item.reason).appendTo(list);
            });
        }
        $('#didit-admin-user').autocomplete({
            minLength: 1,
            source: function (query, reply) {
                var generation = ++searching;
                $.ajax({url: webSiteRootURL + 'plugin/CustomizeAdvanced/diditAdmin.json.php', type: 'POST', dataType: 'json',
                    data: {action: 'search', term: query.term, globalToken: adminSaveToken}})
                    .done(function (data) { reply(generation === searching && !data.error ? data.users : []); })
                    .fail(function () { reply([]); });
            },
            select: function (event, ui) {
                selected = Number(ui.item.id);
                $('#didit-admin-user-id').val(selected);
                request({action: 'info', users_id: selected}, account, '#didit-admin-result');
            }
        }).on('input', function () {
            selected = 0;
            $('#didit-admin-user-id').val('');
            $('#didit-admin-apply').prop('disabled', true);
        });
        $('#didit-admin-action-form').on('submit', async function (event) {
            event.preventDefault();
            if (!selected || !$('#didit-admin-reason').val().trim()) { return; }
            var action = $('#didit-admin-action').val();
            var target = selected;
            var reason = $('#didit-admin-reason').val();
            var label = $('#didit-admin-user').val();
            // avideoConfirm() shows plain text (textContent): take the raw translation, or quotes appear as entities.
            // One pass with a replacer function: an account name is inserted as is ("$&", "$'" or "%s" stay literal).
            var values = [$('#didit-admin-action option:selected').text(), label];
            var question = __('Apply "%s" to %s?', true).replace(/%s/g, function () { return values.length ? values.shift() : ''; });
            if (!(await avideoConfirm(question))) { return; }
            request({action: action, users_id: target, reason: reason}, function (response) {
                account(response);
                $('#didit-admin-reason').val('');
            }, '#didit-admin-result');
        });
        $('.didit-webhook-button').on('click', async function () {
            var environment = $(this).attr('data-environment');
            if (!(await avideoConfirm(__('Create or connect the %s webhook using the saved settings?').replace('%s', environment)))) { return; }
            request({action: 'configure_webhook', environment: environment}, function () {
                // Reload the saved encrypted field; otherwise a later Save could submit its old value.
                window.location.reload();
            }, '#didit-webhook-result');
        });
    });
})(jQuery);
