(function () {
    if (typeof Chart === 'undefined') return;
    document.querySelectorAll('#socialUsageCharts canvas').forEach(function (canvas) {
        const daily = canvas.dataset.group === 'day';
        const data = JSON.parse(canvas.dataset.series);
        const color = getComputedStyle(canvas.parentElement).color;
        data.datasets.forEach(function (series, index) {
            series.backgroundColor = index ? '#159d80' : '#4886e8';
            series.borderRadius = 4;
            series.maxBarThickness = 30;
        });
        new Chart(canvas, {
            type: 'bar',
            data: data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: daily ? 'x' : 'y',
                plugins: { legend: { display: daily, labels: { color: color } } },
                scales: {
                    [daily ? 'y' : 'x']: { beginAtZero: true, ticks: { precision: 0, color: color } },
                    [daily ? 'x' : 'y']: { grid: { display: false }, ticks: { color: color, autoSkip: daily } }
                }
            }
        });
    });
})();
