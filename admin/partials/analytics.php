<?php
$monthLabels = [];
$monthKeys = [];
$monthStart = new DateTimeImmutable('first day of this month');
for ($monthsAgo = 11; $monthsAgo >= 0; $monthsAgo--) {
    $month = $monthStart->modify('-' . $monthsAgo . ' months');
    $monthKeys[] = $month->format('Y-m');
    $monthLabels[] = $month->format('M Y');
}
$rowsToMap = static function (array $rows): array {
    $result = [];
    foreach ($rows as $row) $result[(string) $row['label']] = (int) $row['total'];
    return $result;
};
$requestMonthCounts = $rowsToMap($requestTrend);
$offerMonthCounts = $rowsToMap($offerTrend);
$memberMonthCounts = $rowsToMap($registrationTrend);
$memberGrowthCounts = $rowsToMap($memberGrowthTrend);
$accountMonthCounts = [];
foreach ($accountRegistrationTrend as $row) $accountMonthCounts[(string) $row['label']] = ['Members' => (int) $row['members'], 'Clinics' => (int) $row['clinics']];

$memberBaseline = 0;
foreach ($memberGrowthCounts as $month => $count) if ($month < $monthKeys[0]) $memberBaseline += $count;
$cumulativeMembers = [];
foreach ($monthKeys as $month) {
    $memberBaseline += $memberGrowthCounts[$month] ?? 0;
    $cumulativeMembers[] = $memberBaseline;
}

$bloodTypes = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$requestBloodCounts = [];
foreach ($activeBloodBreakdown as $row) $requestBloodCounts[(string) ($row['label'] ?: 'Unspecified')] = (int) $row['total'];
$offerBloodCounts = [];
foreach ($availableOfferBloodBreakdown as $row) $offerBloodCounts[(string) ($row['label'] ?: 'Unspecified')] = (int) $row['total'];
$bloodLabels = $bloodTypes;
if (isset($requestBloodCounts['Unspecified']) || isset($offerBloodCounts['Unspecified'])) $bloodLabels[] = 'Unspecified';

$chart = static function (string $id, string $title, string $type, array $labels, array $datasets, string $axis = 'x', bool $empty = false): array {
    return compact('id', 'title', 'type', 'labels', 'datasets', 'axis', 'empty');
};
$singleDataset = static function (string $name, array $rows): array {
    return [['label' => $name, 'data' => array_map(static fn(array $row): int => (int) $row['total'], $rows)]];
};
$overviewCharts = [
    $chart('overviewBloodTypeChart', 'Active requests vs. available offers by blood type', 'bar', $bloodLabels, [
        ['label' => 'Active blood requests', 'data' => array_map(static fn(string $type): int => $requestBloodCounts[$type] ?? 0, $bloodLabels)],
        ['label' => 'Available donation offers', 'data' => array_map(static fn(string $type): int => $offerBloodCounts[$type] ?? 0, $bloodLabels)]
    ], 'x', empty($activeBloodBreakdown) && empty($availableOfferBloodBreakdown)),
    $chart('overviewRequestLocationChart', 'Active blood requests by location', 'bar', array_map(static fn(array $row): string => (string) $row['label'], $activeRequestLocationBreakdown), $singleDataset('Active requests', $activeRequestLocationBreakdown), 'y', empty($activeRequestLocationBreakdown)),
    $chart('overviewOfferLocationChart', 'Available donation offers by location', 'bar', array_map(static fn(array $row): string => (string) $row['label'], $availableOfferLocationBreakdown), $singleDataset('Available offers', $availableOfferLocationBreakdown), 'y', empty($availableOfferLocationBreakdown)),
    $chart('overviewRequestStatusChart', 'Blood request status', 'doughnut', array_map(static fn(array $row): string => ucfirst((string) $row['label']), $statusBreakdown), $singleDataset('Requests', $statusBreakdown), '', empty($statusBreakdown)),
    $chart('overviewMonthlyActivityChart', 'Monthly requests vs. donation offers', 'line', $monthLabels, [
        ['label' => 'Blood requests', 'data' => array_map(static fn(string $key): int => $requestMonthCounts[$key] ?? 0, $monthKeys)],
        ['label' => 'Donation offers', 'data' => array_map(static fn(string $key): int => $offerMonthCounts[$key] ?? 0, $monthKeys)]
    ], 'x', empty($requestTrend) && empty($offerTrend)),
    $chart('overviewMemberRegistrationsChart', 'Member registrations by month', 'line', $monthLabels, [
        ['label' => 'New members', 'data' => array_map(static fn(string $key): int => $memberMonthCounts[$key] ?? 0, $monthKeys)]
    ], 'x', empty($registrationTrend))
];

$requestCharts = [
    $chart('analyticsRequestBloodTypeChart', 'Requests by blood type', 'bar', array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $bloodBreakdown), $singleDataset('Requests', $bloodBreakdown), 'x', empty($bloodBreakdown)),
    $chart('analyticsRequestLocationChart', 'Requests by location', 'bar', array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $cityBreakdown), $singleDataset('Requests', $cityBreakdown), 'y', empty($cityBreakdown)),
    $chart('analyticsRequestStatusChart', 'Requests by status', 'bar', array_map(static fn(array $row): string => ucfirst((string) $row['label']), $statusBreakdown), $singleDataset('Requests', $statusBreakdown), 'y', empty($statusBreakdown)),
    $chart('analyticsRequestTrendChart', 'Requests by month', 'line', $monthLabels, [['label' => 'Blood requests', 'data' => array_map(static fn(string $key): int => $requestMonthCounts[$key] ?? 0, $monthKeys)]], 'x', empty($requestTrend))
];
$offerCharts = [
    $chart('analyticsOfferBloodTypeChart', 'Offers by blood type', 'bar', array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $offerBloodBreakdown), $singleDataset('Offers', $offerBloodBreakdown), 'x', empty($offerBloodBreakdown)),
    $chart('analyticsOfferLocationChart', 'Offers by location', 'bar', array_map(static fn(array $row): string => (string) ($row['label'] ?: 'Unspecified'), $offerLocationBreakdown), $singleDataset('Offers', $offerLocationBreakdown), 'y', empty($offerLocationBreakdown)),
    $chart('analyticsOfferStatusChart', 'Offers by status', 'doughnut', array_map(static fn(array $row): string => ucfirst((string) $row['label']), $offerStatusBreakdown), $singleDataset('Offers', $offerStatusBreakdown), '', empty($offerStatusBreakdown)),
    $chart('analyticsOfferAccountChart', 'Offers by account type', 'doughnut', array_map(static fn(array $row): string => (string) $row['label'], $offerAccountBreakdown), $singleDataset('Offers', $offerAccountBreakdown), '', empty($offerAccountBreakdown))
];
$memberCharts = [
    $chart('analyticsAccountRegistrationsChart', 'Registrations by account type', 'bar', $monthLabels, [
        ['label' => 'Members', 'data' => array_map(static fn(string $key): int => $accountMonthCounts[$key]['Members'] ?? 0, $monthKeys)],
        ['label' => 'Clinics & blood banks', 'data' => array_map(static fn(string $key): int => $accountMonthCounts[$key]['Clinics'] ?? 0, $monthKeys)]
    ], 'x', empty($accountRegistrationTrend)),
    $chart('analyticsMemberGrowthChart', 'Cumulative member growth', 'line', $monthLabels, [['label' => 'Registered members', 'data' => $cumulativeMembers]], 'x', empty($memberGrowthTrend))
];
$chartGroups = $currentPage === 'overview'
    ? [['title' => '', 'charts' => $overviewCharts]]
    : [
        ['title' => 'Blood Requests Analytics', 'charts' => $requestCharts],
        ['title' => 'Donation Offers Analytics', 'charts' => $offerCharts],
        ['title' => 'Member Analytics', 'charts' => $memberCharts]
    ];
$allCharts = [];
foreach ($chartGroups as $group) $allCharts = array_merge($allCharts, $group['charts']);
$chartPayload = array_values(array_map(static function (array $item): array {
    return ['id' => $item['id'], 'type' => $item['type'], 'labels' => $item['labels'], 'datasets' => $item['datasets'], 'axis' => $item['axis']];
}, array_filter($allCharts, static fn(array $item): bool => !$item['empty'])));
?>
<?php foreach ($chartGroups as $group): ?>
    <section class="admin-analytics-section" <?= $group['title'] !== '' ? 'aria-labelledby="' . admin_h(strtolower(str_replace(' ', '-', $group['title']))) . 'Title"' : '' ?>>
        <?php if ($group['title'] !== ''): ?><h2 class="admin-overview-section-title" id="<?= admin_h(strtolower(str_replace(' ', '-', $group['title']))) ?>Title"><?= admin_h($group['title']) ?></h2>
        <?php else: ?><h2 class="admin-overview-section-title">Quick Analytics</h2><?php endif; ?>
        <div class="admin-chart-grid">
            <?php foreach ($group['charts'] as $item): ?>
                <section class="admin-panel admin-chart-panel<?= $item['type'] === 'doughnut' ? ' admin-chart-panel-doughnut' : '' ?>" aria-labelledby="<?= admin_h($item['id']) ?>Title">
                    <div class="admin-chart-heading"><h3 id="<?= admin_h($item['id']) ?>Title"><?= admin_h($item['title']) ?></h3></div>
                    <?php if ($item['empty']): ?><p class="admin-chart-empty">No records available yet.</p>
                    <?php else: $chartHeight = $item['axis'] === 'y' ? max(275, count($item['labels']) * 34 + 70) : ($item['type'] === 'doughnut' ? 225 : 275); ?><div class="admin-chart-canvas-wrap<?= $item['type'] === 'doughnut' ? ' is-doughnut' : '' ?>" style="height: <?= (int) $chartHeight ?>px"><canvas id="<?= admin_h($item['id']) ?>" role="img" aria-label="<?= admin_h($item['title']) ?>"></canvas></div><?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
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
            if (!canvas) return;
            const horizontal = item.axis === 'y';
            const isDoughnut = item.type === 'doughnut';
            const datasets = item.datasets.map(function (series, index) {
                const line = item.type === 'line';
                return {
                    label: series.label, data: series.data,
                    backgroundColor: isDoughnut ? palette : (line ? (index ? 'rgba(38, 59, 89, .10)' : 'rgba(214, 40, 57, .12)') : (index ? '#263b59' : '#d62839')),
                    borderColor: isDoughnut ? '#fff' : (index ? '#263b59' : '#d62839'),
                    borderWidth: isDoughnut ? 2 : 1, borderRadius: isDoughnut ? 0 : 6,
                    maxBarThickness: 30, fill: line, tension: .32,
                    pointRadius: line ? 3 : 0, pointHoverRadius: line ? 5 : 0
                };
            });
            new Chart(canvas, {
                type: item.type,
                data: { labels: item.labels, datasets: datasets },
                options: {
                    indexAxis: horizontal ? 'y' : 'x', responsive: true, maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: true, position: isDoughnut ? 'bottom' : 'top', labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, color: '#596579', padding: 12 } },
                        tooltip: { enabled: true, backgroundColor: '#1e293b', padding: 9 }
                    },
                    scales: isDoughnut ? {} : {
                        x: { beginAtZero: true, stacked: item.id === 'analyticsAccountRegistrationsChart', ticks: { precision: 0, color: '#718096' }, grid: { color: horizontal ? 'transparent' : gridColor }, border: { display: false } },
                        y: { beginAtZero: true, stacked: item.id === 'analyticsAccountRegistrationsChart', ticks: { precision: 0, color: '#718096' }, grid: { color: horizontal ? gridColor : 'transparent' }, border: { display: false } }
                    }
                }
            });
        });
    }
    if (window.Chart) renderCharts();
    else window.addEventListener('load', renderCharts, { once: true });
});
</script>
