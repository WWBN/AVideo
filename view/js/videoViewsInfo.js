/* Filters, numbers and charts of view/videoViewsInfo.php. The table is an AVideoEditor list that reads the same filters. */
function videoViewsInfo(options) {
    'use strict';
    var ENDPOINT = webSiteRootURL + 'view/videoViewsInfo.json.php';
    var texts = options.texts, metric = 'views', summary = null, request = 0;

    function duration(seconds) {
        seconds = Math.round(Number(seconds) || 0);
        var parts = [[Math.floor(seconds / 3600), 'h'], [Math.floor(seconds % 3600 / 60), 'min'], [seconds % 60, 's']];
        return parts.filter(function (part) { return part[0]; }).slice(0, 2).map(function (part) { return part.join(' '); }).join(' ') || '0 s';
    }

    function iso(date) {
        return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
    }

    avideoEditor.extend('VideoViewsInfo', {
        columns: {
            users_id: function (value, row) {
                return '<span class="content-editor-main">' + (Number(value) ? avideoEditor.esc(row.users) : '<i class="fas fa-user-secret" aria-hidden="true"></i> ' + avideoEditor.esc(texts.guest)) + '</span>';
            },
            when: function (value, row) {
                var time = Number(row.created_php_time);
                return avideoEditor.esc(time ? new Date(time * 1000).toLocaleString() : value) + '<span class="content-editor-sub">' + avideoEditor.esc(row.when_human) + '</span>';
            },
            seconds_watching_video: function (value) {
                var percent = options.duration ? Math.min(100, Math.round((Number(value) || 0) * 100 / options.duration)) : 0;
                return avideoEditor.esc(duration(value)) + (options.duration ? '<progress class="report-progress" max="100" value="' + percent + '" title="' + percent + '%">' + percent + '%</progress>' : '');
            }
        }
    });

    $(function () {
        var $root = $('#videoViewsInfo'), $form = $('#VideoViewsInfoFilters'), $period = $('#viewsInfoPeriod');
        var $from = $('#viewsInfoFrom'), $to = $('#viewsInfoTo');

        function parameters() {
            var data = $.extend({}, options.params);
            $form.serializeArray().forEach(function (field) { data[field.name] = field.value; });
            return data;
        }

        function validDates() {
            if ($from.val() && $to.val() && $from.val() > $to.val()) {
                avideoToastError(texts.invalidDates);
                return false;
            }
            return true;
        }

        function roundMinutes(minutes) {
            return Math.round(minutes * 100) / 100; // one second must still be visible
        }

        // AVideoReports.chart() draws one color for each dataset; an empty chart says so instead of showing bare axes
        function draw(id, labels, values, settings) {
            var $box = $('#viewsInfoChart' + id).parent();
            var isEmpty = !values.some(Number);
            $box.find('.report-chart-status').remove();
            $box.find('canvas').toggleClass('invisible', isEmpty);
            if (isEmpty) {
                $('<div class="report-chart-status text-muted">').text(texts.empty).appendTo($box);
                return;
            }
            AVideoReports.chart($box.find('canvas')[0], labels, [{label: settings.label || texts.views, data: values, fill: false}], settings);
        }

        function drawDaily() {
            var isTime = metric === 'seconds', days = {};
            summary.daily.forEach(function (day) { days[day.date] = isTime ? day.seconds / 60 : day.views; });
            var dates = Object.keys(days).sort();
            var first = $from.val() || dates[0], last = $to.val() || iso(new Date());
            var span = first ? Math.round((Date.parse(last) - Date.parse(first)) / 86400000) + 1 : 0;
            var series = AVideoReports.registrationSeries(days, span, false, last);
            draw('Daily', series.labels, isTime ? series.values.map(roundMinutes) : series.values, {
                label: isTime ? texts.minutes : texts.views,
                fullLabels: series.ranges.map(function (range) { return range[0] === range[1] ? range[0] : range.join(' — '); })
            });
        }

        function short(text) {
            return text.length > 22 ? text.slice(0, 21) + '…' : text;
        }

        function render() {
            var totals = summary.totals;
            var values = {
                views: totals.views.toLocaleString(), viewers: totals.viewers.toLocaleString(), seconds: duration(totals.seconds),
                average: duration(totals.views ? totals.seconds / totals.views : 0),
                usersPercent: (totals.views ? Math.round(totals.usersViews * 100 / totals.views) : 0) + '%'
            };
            $root.find('[data-total]').each(function () { $(this).text(values[$(this).data('total')]); });
            drawDaily();
            draw('Watched', texts.watched, summary.watched, {});
            draw('Hours', summary.hours.map(function (value, hour) { return String(hour).padStart(2, '0') + 'h'; }), summary.hours, {});
            var apps = summary.apps.map(function (row) { return row.app || texts.unknown; });
            draw('Apps', apps.map(short), summary.apps.map(function (row) { return row.views; }), {horizontal: true, fullLabels: apps});
            var names = summary.viewers.map(function (row) { return avideoEditor.plain(row.name); });
            draw('Viewers', names.map(short), summary.viewers.map(function (row) { return roundMinutes(row.seconds / 60); }), {horizontal: true, fullLabels: names, label: texts.minutes});
        }

        function load() {
            var current = ++request;
            $root.attr('aria-busy', 'true');
            $.ajax({
                url: ENDPOINT, dataType: 'json', data: $.extend({summary: 1}, parameters()),
                success: function (response) {
                    if (current !== request) {
                        return; // a newer filter is loading
                    }
                    if (!response || response.error || !response.totals) {
                        avideoToastError(response && response.msg ? response.msg : texts.failed);
                        return;
                    }
                    summary = response;
                    render();
                },
                error: function () {
                    if (current === request) {
                        avideoToastError(texts.failed);
                    }
                },
                complete: function () {
                    if (current === request) {
                        $root.removeAttr('aria-busy');
                    }
                }
            });
        }

        $form.find('[name="utcOffset"]').val(-new Date().getTimezoneOffset() * 60);
        // these handlers run before the ones of the form, which reload the table and the numbers
        $period.on('change', function () {
            var days = Number(this.value), start = new Date();
            if (this.value === 'custom') {
                $from.trigger('focus');
                return;
            }
            start.setDate(start.getDate() - days + 1);
            $from.val(days ? iso(start) : '');
            $to.val(days ? iso(new Date()) : '');
        });
        $from.add($to).on('change', function () {
            $period.val($from.val() || $to.val() ? 'custom' : '0');
        });
        $form.find('input, select').on('change', function (event) {
            if (!validDates()) {
                event.stopPropagation();
            }
        });
        $form.on('change', load).on('reset', function () { setTimeout(load); });
        $('#viewsInfoMetric').on('click', 'button', function () {
            if (!validDates()) {
                return;
            }
            metric = $(this).data('metric');
            $(this).addClass('active').attr('aria-pressed', 'true').siblings().removeClass('active').attr('aria-pressed', 'false');
            if (summary) {
                drawDaily();
            }
        });
        $('#videoViewsInfoCSV').on('click', function () {
            if (validDates()) {
                window.location.href = webSiteRootURL + 'view/videoViewsInfo.csv.php?' + $.param(parameters());
            }
        });
        load();
    });
}
