(function () {
    'use strict';

    function estimate(config, action, units) {
        if (!Number.isSafeInteger(units) || units < 1) {
            return null;
        }
        var seconds = config.durationSeconds;
        var local = config.localPrices && config.localPrices[action];
        var rate = config.prices && config.prices[action];
        var total;
        if (Number.isFinite(local) && local > 0) {
            var multiplier = action === 'dubbing' ? (Number.isFinite(seconds) && seconds > 0 ? seconds : 600) : 1;
            total = local * multiplier * units;
        } else if (Number.isFinite(rate) && rate >= 0 && Number.isFinite(seconds) && seconds > 0) {
            total = rate * seconds / 60 * units;
        }
        return Number.isFinite(total) ? Number(total.toFixed(8)) : null;
    }

    function duration(seconds, unavailable) {
        if (!Number.isFinite(seconds) || seconds <= 0) {
            return unavailable;
        }
        seconds = Math.floor(seconds);
        return String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
    }

    function amount(value) {
        return value.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 8});
    }

    var dialog;
    var pending = null;
    var replay = null;

    function buildDialog(labels) {
        var box = $('<div class="modal ai-cost-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ai-cost-title"></div>');
        var content = $('<div class="modal-content"></div>').appendTo($('<div class="modal-dialog"></div>').appendTo(box));
        var title = $('<h4 class="modal-title" id="ai-cost-title"></h4>').appendTo($('<div class="modal-header"></div>').appendTo(content));
        var body = $('<div class="modal-body"></div>').appendTo(content);
        var list = $('<dl class="ai-cost-list"></dl>').appendTo(body);
        var rows = {};
        ['duration', 'languages', 'estimate', 'balance', 'after'].forEach(function (key) {
            var row = $('<div class="ai-cost-row"></div>').appendTo(list);
            $('<dt class="ai-price-caption"></dt>').text(labels[key]).appendTo(row);
            rows[key] = $('<dd></dd>').addClass('ai-cost-' + key).appendTo(row);
        });
        var warning = $('<div class="alert alert-warning ai-cost-warning"></div>').appendTo(body);
        var reason = $('<p></p>').appendTo(warning);
        var wallet = $('<a class="alert-link ai-cost-wallet" target="_blank" rel="noopener noreferrer"></a>').text(labels.funds).appendTo(warning);
        var footer = $('<div class="modal-footer ai-cost-actions"></div>').appendTo(content);
        var cancel = $('<button type="button" class="btn btn-default ai-cost-cancel"></button>').text(labels.cancel).appendTo(footer);
        var confirm = $('<button type="button" class="btn btn-primary ai-cost-confirm"></button>').text(labels.confirm).appendTo(footer);
        box.appendTo(document.body);

        cancel.on('click', function () {
            box.modal('hide');
        });
        confirm.on('click', function () {
            if (!pending || this.disabled) {
                return;
            }
            pending.confirmed = true;
            box.modal('hide');
        });
        box.on('shown.bs.modal', function () {
            (confirm.prop('disabled') ? cancel : confirm)[0].focus();
        });
        box.on('hidden.bs.modal', function () {
            var current = pending;
            pending = null;
            if (!current || !current.button.isConnected) {
                return;
            }
            current.button.focus();
            if (current.confirmed && !current.button.disabled) {
                if (current.units !== getUnits(current.button)) {
                    current.button.click();
                    return;
                }
                replay = current.button;
                try {
                    current.button.click();
                } finally {
                    replay = null;
                }
            }
        });
        box.on('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopImmediatePropagation();
                box.modal('hide');
            } else if (event.key === 'Tab') {
                var controls = box.find('a[href]:visible, button:visible:enabled').get();
                var index = controls.indexOf(document.activeElement);
                event.preventDefault();
                controls[(index + (event.shiftKey ? -1 : 1) + controls.length) % controls.length].focus();
            }
        });
        return {box: box, title: title, rows: rows, warning: warning, reason: reason, wallet: wallet, confirm: confirm};
    }

    function getUnits(button) {
        return button.dataset.aiUnits === 'languages'
            ? document.querySelectorAll('#languagesForm input[type="checkbox"]:checked').length : 1;
    }

    function showPreview(button, config) {
        var action = button.dataset.aiAction;
        var labels = config.labels;
        var units = getUnits(button);
        var cost = estimate(config, action, units);
        var balance = Number.isFinite(config.balance) ? config.balance : null;
        var after = cost === null || balance === null ? null : Number((balance - cost).toFixed(8));
        var noLanguages = action === 'translation' && units === 0;
        var blocked = noLanguages || (cost !== null && (balance === null || after < 0));
        var formatted = config.amounts && config.amounts[action] && config.amounts[action][units];
        dialog = dialog || buildDialog(labels);
        pending = {button: button, units: units, confirmed: false};
        dialog.title.text(labels[action]);
        dialog.rows.duration.text(duration(config.durationSeconds, labels.unavailable));
        dialog.rows.languages.text(units).parent().toggle(action === 'translation');
        dialog.rows.estimate.text(cost === null ? labels.unknown : (formatted && formatted.cost || amount(cost)));
        dialog.rows.balance.text(balance === null ? labels.unavailable : (config.balanceText || amount(balance)));
        dialog.rows.after.text(after === null ? labels.unavailable : (formatted && formatted.after || amount(after)));
        dialog.rows.after.parent().toggle(cost !== null);
        dialog.warning.toggle(blocked);
        dialog.reason.text(noLanguages ? labels.selectLanguage : (balance === null ? labels.missing : labels.low));
        dialog.wallet.removeAttr('href').toggle(false);
        if (blocked && !noLanguages && config.walletUrl) {
            var url = new URL(config.walletUrl, window.location.href);
            if (url.origin === window.location.origin && ['http:', 'https:'].includes(url.protocol)) {
                dialog.wallet.attr('href', url.href).toggle(true);
            }
        }
        dialog.confirm.prop('disabled', blocked).attr('aria-disabled', String(blocked));
        dialog.box.modal('show');
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('button[data-ai-action]');
        if (!button || button.disabled) {
            return;
        }
        if (replay === button) {
            replay = null;
            return;
        }
        var config = window.aiCostConfirm;
        if (!config || !config.labels || !Object.prototype.hasOwnProperty.call(config.labels, button.dataset.aiAction)) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        if (!pending) {
            showPreview(button, config);
        }
    }, true);
}());
