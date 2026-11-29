<?php
$registrationCounts = [];
foreach ($registrationTrend as $row) $registrationCounts[(string) $row['label']] = (int) $row['total'];
$reportCounts = [];
foreach ($reportTrend as $row) $reportCounts[(string) $row['label']] = (int) $row['total'];
$offerMonthCounts = [];
foreach ($offerTrend as $row) $offerMonthCounts[(string) $row['label']] = (int) $row['total'];

$monthLabels = [];
$monthKeys = [];
$monthStart = new DateTimeImmutable('first day of this month');
for ($monthsAgo = 11; $monthsAgo >= 0; $monthsAgo--) {
    $month = $monthStart->modify('-' . $monthsAgo . ' months');
    $monthKeys[] = $month->format('Y-m');
    $monthLabels[] = $month->format('M Y');
}
$makeChart = static function (string $id, string $title, string $type, array $rows, string $axis, string $series): array {
    return [
        'id' => $id,
        'title' => $title,
        'type' => $type,
        'labels' => array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $rows),
        'values' => array_map(static fn(array $row): int => (int) $row['total'], $rows),
        'axis' => $axis,
        'series' => $series,
        'empty' => empty($rows)
    ];
};
$requestCharts = [
    $makeChart('requestBloodTypeChart', 'Requests by blood type', 'bar', $bloodBreakdown, 'x', 'Requests'),
    $makeChart('requestLocationChart', 'Requests by location', 'bar', $cityBreakdown, 'y', 'Requests'),
    $makeChart('requestStatusChart', 'Request status', 'doughnut', $statusBreakdown, '', 'Requests'),
    [
        'id' => 'memberRegistrationChart', 'title' => 'Member registrations by month', 'type' => 'line',
        'labels' => $monthLabels, 'values' => array_map(static fn(string $key): int => $registrationCounts[$key] ?? 0, $monthKeys),
        'axis' => 'x', 'series' => 'New members', 'empty' => empty($registrationTrend)
    ],
    [
        'id' => 'communityReportChart', 'title' => 'Community reports by month', 'type' => 'bar',
        'note' => 'Reviewed post reports are not retained in the report table.',
        'labels' => $monthLabels, 'values' => array_map(static fn(string $key): int => $reportCounts[$key] ?? 0, $monthKeys),
        'axis' => 'x', 'series' => 'Reports', 'empty' => empty($reportTrend)
    ]
];
$offerCharts = [
    $makeChart('offerBloodTypeChart', 'Offers by blood type', 'bar', $offerBloodBreakdown, 'x', 'Offers'),
    $makeChart('offerLocationChart', 'Offers by location', 'bar', $offerLocationBreakdown, 'y', 'Offers'),
    $makeChart('offerStatusChart', 'Donation offer status', 'doughnut', $offerStatusBreakdown, '', 'Offers'),
    [
        'id' => 'offerMonthChart', 'title' => 'Donation offers by month', 'type' => 'line',
        'labels' => $monthLabels, 'values' => array_map(static fn(string $key): int => $offerMonthCounts[$key] ?? 0, $monthKeys),
        'axis' => 'x', 'series' => 'Offers', 'empty' => empty($offerTrend)
    ],
    $makeChart('offerAccountTypeChart', 'Offers by account type', 'doughnut', $offerAccountBreakdown, '', 'Offers')
];
$allCharts = array_merge($requestCharts, $offerCharts);
$chartPayload = array_values(array_map(static function (array $chart): array {
    return [
        'id' => $chart['id'], 'type' => $chart['type'], 'labels' => $chart['labels'],
        'values' => $chart['values'], 'axis' => $chart['axis'], 'series' => $chart['series']
    ];
}, array_filter($allCharts, static fn(array $chart): bool => !$chart['empty'])));
?>
<section class="admin-analytics-section" aria-labelledby="requestAnalyticsTitle">
    <h2 class="admin-overview-section-title" id="requestAnalyticsTitle">Blood Requests Analytics</h2>
    <div class="admin-chart-grid">
        <?php foreach ($requestCharts as $chart): ?>
            <section class="admin-panel admin-chart-panel" aria-labelledby="<?= admin_h($chart['id']) ?>Title">
                <div class="admin-chart-heading"><h3 id="<?= admin_h($chart['id']) ?>Title"><?= admin_h($chart['title']) ?></h3>
                    <?php if (!empty($chart['note'])): ?><p><?= admin_h($chart['note']) ?></p><?php endif; ?>
                </div>
                <?php if ($chart['empty']): ?><p class="admin-chart-empty">No records available yet.</p>
                <?php else: ?><div class="admin-chart-canvas-wrap <?= $chart['type'] === 'doughnut' ? 'is-doughnut' : '' ?>"><canvas id="<?= admin_h($chart['id']) ?>" role="img" aria-label="<?= admin_h($chart['title']) ?>"></canvas></div><?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</section>
<section class="admin-analytics-section" aria-labelledby="offerAnalyticsTitle">
    <h2 class="admin-overview-section-title" id="offerAnalyticsTitle">Donation Offers Analytics</h2>
    <div class="admin-chart-grid">
        <?php foreach ($offerCharts as $chart): ?>
            <section class="admin-panel admin-chart-panel" aria-labelledby="<?= admin_h($chart['id']) ?>Title">
                <div class="admin-chart-heading"><h3 id="<?= admin_h($chart['id']) ?>Title"><?= admin_h($chart['title']) ?></h3></div>
                <?php if ($chart['empty']): ?><p class="admin-chart-empty">No records available yet.</p>
                <?php else: ?><div class="admin-chart-canvas-wrap <?= $chart['type'] === 'doughnut' ? 'is-doughnut' : '' ?>"><canvas id="<?= admin_h($chart['id']) ?>" role="img" aria-label="<?= admin_h($chart['title']) ?>"></canvas></div><?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</section>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartData = <?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const palette = ['#d62839', '#263b59', '#ef7d87', '#71839d', '#f3b0b5', '#a61f2d', '#9aa8ba', '#f6d4d7', '#536b89', '#c9505b', '#d5dce5', '#8f1724'];
    const gridColor = 'rgba(145, 158, 171, 0.18)';
    function renderCharts() {
        if (!window.Chart) return;
        chartData.forEach(function (item) {
            const canvas = document.getElementById(item.id);
            if (!canvas || canvas.dataset.chartReady) return;
            canvas.dataset.chartReady = 'true';
            const horizontal = item.axis === 'y';
            const isDoughnut = item.type === 'doughnut';
            new Chart(canvas, {
                type: item.type,
                data: { labels: item.labels, datasets: [{
                    label: item.series, data: item.values,
                    backgroundColor: isDoughnut ? palette : (item.type === 'line' ? 'rgba(214, 40, 57, 0.12)' : '#d62839'),
                    borderColor: item.type === 'line' ? '#c52234' : (isDoughnut ? '#ffffff' : '#d62839'),
                    borderWidth: isDoughnut ? 2 : 1, borderRadius: isDoughnut ? 0 : 6,
                    maxBarThickness: 30, fill: item.type === 'line', tension: 0.32,
                    pointRadius: item.type === 'line' ? 3 : 0, pointHoverRadius: item.type === 'line' ? 5 : 0
                }] },
                options: {
                    indexAxis: horizontal ? 'y' : 'x', responsive: true, maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: true, position: isDoughnut ? 'bottom' : 'top', labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, color: '#596579', padding: 16 } },
                        tooltip: { enabled: true, backgroundColor: '#1e293b', padding: 10, titleFont: { weight: '600' }, bodyFont: { weight: '500' } }
                    },
                    scales: isDoughnut ? {} : {
                        x: { beginAtZero: true, ticks: { precision: 0, color: '#718096' }, grid: { color: horizontal ? 'transparent' : gridColor }, border: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0, color: '#718096' }, grid: { color: horizontal ? gridColor : 'transparent' }, border: { display: false } }
                    }
                }
            });
        });
    }
    if (window.Chart) renderCharts();
    else window.addEventListener('load', renderCharts, { once: true });
});
</script>
