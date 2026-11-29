<?php
$registrationHasData = !empty($registrationTrend);
$registrationCounts = [];
foreach ($registrationTrend as $row) $registrationCounts[(string) $row['label']] = (int) $row['total'];
$reportHasData = !empty($reportTrend);
$reportCounts = [];
foreach ($reportTrend as $row) $reportCounts[(string) $row['label']] = (int) $row['total'];

$monthLabels = [];
$monthKeys = [];
$monthStart = new DateTimeImmutable('first day of this month');
for ($monthsAgo = 11; $monthsAgo >= 0; $monthsAgo--) {
    $month = $monthStart->modify('-' . $monthsAgo . ' months');
    $monthKeys[] = $month->format('Y-m');
    $monthLabels[] = $month->format('M Y');
}

$chartDefinitions = [
    [
        'id' => 'requestBloodTypeChart',
        'title' => 'Requests by blood type',
        'type' => 'bar',
        'labels' => array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $bloodBreakdown),
        'values' => array_map(static fn(array $row): int => (int) $row['total'], $bloodBreakdown),
        'empty' => empty($bloodBreakdown),
        'axis' => 'x'
    ],
    [
        'id' => 'requestLocationChart',
        'title' => 'Requests by location',
        'type' => 'bar',
        'labels' => array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $cityBreakdown),
        'values' => array_map(static fn(array $row): int => (int) $row['total'], $cityBreakdown),
        'empty' => empty($cityBreakdown),
        'axis' => 'y'
    ],
    [
        'id' => 'requestStatusChart',
        'title' => 'Request status',
        'type' => 'doughnut',
        'labels' => array_map(static fn(array $row): string => ucfirst((string) $row['label']), $statusBreakdown),
        'values' => array_map(static fn(array $row): int => (int) $row['total'], $statusBreakdown),
        'empty' => empty($statusBreakdown),
        'axis' => null
    ],
    [
        'id' => 'memberRegistrationChart',
        'title' => 'Member registrations by month',
        'type' => 'line',
        'labels' => $monthLabels,
        'values' => array_map(static fn(string $key): int => $registrationCounts[$key] ?? 0, $monthKeys),
        'empty' => !$registrationHasData,
        'axis' => 'x'
    ],
    [
        'id' => 'communityReportChart',
        'title' => 'Community reports by month',
        'note' => 'Reports still awaiting review. Reviewed post reports are not retained in the report table.',
        'type' => 'bar',
        'labels' => $monthLabels,
        'values' => array_map(static fn(string $key): int => $reportCounts[$key] ?? 0, $monthKeys),
        'empty' => !$reportHasData,
        'axis' => 'x'
    ]
];

$chartPayload = array_map(static function (array $chart): array {
    return [
        'id' => $chart['id'], 'type' => $chart['type'], 'labels' => $chart['labels'],
        'values' => $chart['values'], 'axis' => $chart['axis']
    ];
}, array_filter($chartDefinitions, static fn(array $chart): bool => !$chart['empty']));
?>
<div class="admin-chart-grid">
    <?php foreach ($chartDefinitions as $chart): ?>
        <section class="admin-panel admin-chart-panel" aria-labelledby="<?= admin_h($chart['id']) ?>Title">
            <div class="admin-chart-heading">
                <h2 id="<?= admin_h($chart['id']) ?>Title"><?= admin_h($chart['title']) ?></h2>
                <?php if (!empty($chart['note'])): ?><p><?= admin_h($chart['note']) ?></p><?php endif; ?>
            </div>
            <?php if ($chart['empty']): ?>
                <p class="admin-chart-empty">No records available yet.</p>
            <?php else: ?>
                <div class="admin-chart-canvas-wrap <?= $chart['type'] === 'doughnut' ? 'is-doughnut' : '' ?>">
                    <canvas id="<?= admin_h($chart['id']) ?>" role="img" aria-label="<?= admin_h($chart['title']) ?>"></canvas>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartData = <?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const palette = ['#d62839', '#263b59', '#ef7d87', '#71839d', '#f3b0b5', '#a61f2d', '#9aa8ba', '#f6d4d7', '#536b89', '#c9505b', '#d5dce5', '#8f1724'];
    const gridColor = 'rgba(145, 158, 171, 0.18)';

    chartData.forEach(function (item) {
        const canvas = document.getElementById(item.id);
        if (!canvas || !window.Chart) return;
        const horizontal = item.axis === 'y';
        const isDoughnut = item.type === 'doughnut';
        const dataset = {
            label: item.id === 'requestBloodTypeChart' ? 'Requests' : item.id === 'requestLocationChart' ? 'Requests' : item.id === 'memberRegistrationChart' ? 'New members' : item.id === 'communityReportChart' ? 'Open reports' : 'Requests',
            data: item.values,
            backgroundColor: isDoughnut ? palette : (item.type === 'line' ? 'rgba(214, 40, 57, 0.12)' : '#d62839'),
            borderColor: item.type === 'line' ? '#c52234' : (isDoughnut ? '#ffffff' : '#d62839'),
            borderWidth: isDoughnut ? 2 : 1,
            borderRadius: isDoughnut ? 0 : 6,
            maxBarThickness: 30,
            fill: item.type === 'line',
            tension: 0.32,
            pointRadius: item.type === 'line' ? 3 : 0,
            pointHoverRadius: item.type === 'line' ? 5 : 0
        };

        new Chart(canvas, {
            type: item.type,
            data: { labels: item.labels, datasets: [dataset] },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: true, position: isDoughnut ? 'bottom' : 'top', labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, color: '#596579', padding: 16 } },
                    tooltip: { enabled: true, backgroundColor: '#1e293b', padding: 10, titleFont: { weight: '600' }, bodyFont: { weight: '500' } }
                },
                scales: isDoughnut ? {} : {
                    x: { beginAtZero: true, ticks: { precision: 0, color: '#718096' }, grid: { color: gridColor }, border: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0, color: '#718096' }, grid: { color: horizontal ? gridColor : 'transparent' }, border: { display: false } }
                }
            }
        });
    });
});
</script>
