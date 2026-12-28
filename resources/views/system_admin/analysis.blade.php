@extends('layouts.app')

@section('title', 'Analysis')

@section('content')
<style>
    .analysis-card {
        background: #ffffff;
        border: 1px solid #e2eaf2;
        border-radius: 18px;
        box-shadow: 0 2px 10px rgba(11, 25, 44, 0.05);
    }

    .analysis-card-title {
        font-size: 0.98rem;
        font-weight: 700;
        color: #10233a;
        margin: 0;
    }

    .analysis-filter-select {
        width: auto;
        min-width: 135px;
        max-width: 220px;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.86rem;
        padding: 0.38rem 2rem 0.38rem 0.85rem;
        cursor: pointer;
        box-shadow: 0 2px 5px rgba(11, 25, 44, 0.12);
    }

    .analysis-select-floor {
        background-color: #dbeafe;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
    }

    .analysis-select-status {
        background-color: #dcfce7;
        border: 1px solid #bbf7d0;
        color: #15803d;
    }

    .analysis-select-tech {
        background-color: #ffedd5;
        border: 1px solid #fed7aa;
        color: #c2410c;
    }

    .analysis-pie-wrapper {
        position: relative;
        width: 245px;
        height: 245px;
        margin: 0.5rem auto 1rem auto;
    }

    .analysis-pie-legend {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 0.5rem 1.15rem;
        font-size: 0.78rem;
        font-weight: 600;
    }

    .analysis-pie-legend-item {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        white-space: nowrap;
        color: #334155;
    }

    .analysis-pie-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        display: inline-block;
        flex-shrink: 0;
    }

    .analysis-bar-wrapper {
        position: relative;
        width: 100%;
        height: 390px;
    }
</style>

{{-- =========================================================
     PAGE HEADER
========================================================= --}}
<div class="sysadmin-page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h4 class="sysadmin-page-title mb-0">Analysis</h4>

    <a
        href="{{ route('system-admin.analysis.export.pdf') }}"
        class="btn btn-danger fw-semibold px-3"
    >
        <i class="bi bi-file-earmark-pdf me-1"></i>
        Export All PDF
    </a>
</div>

{{-- =========================================================
     GENERATE FILTERED PDF REPORT
========================================================= --}}
<div class="analysis-card p-4 mb-4">
    <h6 class="analysis-card-title mb-3">Generate Filtered PDF Report</h6>

    <form
        method="GET"
        action="{{ route('system-admin.analysis') }}"
        id="analysisFilterForm"
    >
        <div class="row g-3 align-items-end">
            <div class="col-md-4 col-sm-6">
                <label for="dateFrom" class="form-label fw-medium small text-secondary mb-1">
                    From Date
                </label>
                <input
                    type="date"
                    name="date_from"
                    id="dateFrom"
                    class="form-control"
                    value="{{ $dateFrom }}"
                >
            </div>

            <div class="col-md-4 col-sm-6">
                <label for="dateTo" class="form-label fw-medium small text-secondary mb-1">
                    To Date
                </label>
                <input
                    type="date"
                    name="date_to"
                    id="dateTo"
                    class="form-control"
                    value="{{ $dateTo }}"
                >
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button
                type="submit"
                name="view_results"
                value="1"
                class="btn btn-primary fw-semibold px-3"
            >
                View Filtered Results
            </button>

            <button
                type="submit"
                class="btn btn-danger fw-semibold px-3"
                formaction="{{ route('system-admin.analysis.export.pdf') }}"
            >
                Download Filtered PDF
            </button>

            <a
                href="{{ route('system-admin.analysis') }}"
                class="btn btn-outline-secondary fw-semibold px-3"
            >
                Clear Filters
            </a>
        </div>
    </form>
</div>

{{-- =========================================================
     FILTERED REQUEST RESULTS (SHOWN WHEN REQUESTED)
========================================================= --}}
@if($showFilteredResults)
    <div class="analysis-card mb-4 overflow-hidden">
        <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center bg-white">
            <div>
                <h6 class="analysis-card-title">Filtered Requests</h6>
                <div class="small text-muted">
                    @if($dateFrom || $dateTo)
                        Showing requests
                        @if($dateFrom) from {{ $dateFrom }} @endif
                        @if($dateTo) to {{ $dateTo }} @endif
                    @else
                        Showing all requests
                    @endif
                </div>
            </div>
            <span class="badge bg-primary">
                {{ $filteredRequests->total() }}
                {{ $filteredRequests->total() === 1 ? 'Result' : 'Results' }}
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Request No.</th>
                        <th>Problem</th>
                        <th>Floor</th>
                        <th>Status</th>
                        <th>Technical Officer</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($filteredRequests as $req)
                        <tr>
                            <td class="fw-semibold">{{ $req->request_number }}</td>
                            <td>{{ $req->title }}</td>
                            <td>{{ $req->floor?->name ?? $req->department?->floor ?? '-' }}</td>
                            <td>
                                <span class="badge {{ $req->statusBadgeClass() }}">
                                    {{ $req->status }}
                                </span>
                            </td>
                            <td>
                                @php
                                    $latestOa = $req->assignments
                                        ->flatMap(fn ($a) => $a->officerAssignments)
                                        ->sortByDesc('id')
                                        ->first();
                                    $latestTech = $latestOa?->technicalOfficer ?? $req->assignedTo;
                                @endphp
                                {{ $latestTech?->name ?? 'Unassigned' }}
                            </td>
                            <td class="small text-muted">
                                {{ $req->created_at?->format('d/m/Y') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No breakdown requests found in the database for the selected date range.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($filteredRequests->hasPages())
            <div class="px-4 py-3 border-top bg-white">
                {{ $filteredRequests->links() }}
            </div>
        @endif
    </div>
@endif

{{-- =========================================================
     PIE CHARTS ROW: FLOOR DISTRIBUTION & STATUS DISTRIBUTION
========================================================= --}}
<div class="row g-4 mb-4">
    {{-- Floor Distribution --}}
    <div class="col-lg-6">
        <div class="analysis-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                <h6 class="analysis-card-title">Floor Distribution</h6>
                <select
                    id="floorFilterSelect"
                    class="form-select analysis-filter-select analysis-select-floor"
                    aria-label="Filter Floor Distribution"
                >
                    @foreach($chartData['floors'] as $floorOption)
                        <option value="{{ $floorOption['key'] }}">
                            {{ $floorOption['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="analysis-pie-wrapper">
                <canvas id="floorDistributionChart"></canvas>
            </div>

            <div id="floorDistributionLegend" class="analysis-pie-legend"></div>
        </div>
    </div>

    {{-- Status Distribution --}}
    <div class="col-lg-6">
        <div class="analysis-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                <h6 class="analysis-card-title">Status Distribution</h6>
                <select
                    id="statusFilterSelect"
                    class="form-select analysis-filter-select analysis-select-status"
                    aria-label="Filter Status Distribution"
                >
                    @foreach($chartData['status_options'] as $statusOption)
                        <option value="{{ $statusOption['key'] }}">
                            {{ $statusOption['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="analysis-pie-wrapper">
                <canvas id="statusDistributionChart"></canvas>
            </div>

            <div id="statusDistributionLegend" class="analysis-pie-legend"></div>
        </div>
    </div>
</div>

{{-- =========================================================
     CENTERED PIE CHART: TECHNICIAN DISTRIBUTION
========================================================= --}}
<div class="row g-4 mb-4">
    <div class="col-lg-6 mx-auto">
        <div class="analysis-card p-4">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                <h6 class="analysis-card-title">Technician Distribution</h6>
                <select
                    id="technicianFilterSelect"
                    class="form-select analysis-filter-select analysis-select-tech"
                    aria-label="Filter Technician Distribution"
                >
                    @foreach($chartData['technicians'] as $techOption)
                        <option value="{{ $techOption['key'] }}">
                            {{ $techOption['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="analysis-pie-wrapper">
                <canvas id="technicianDistributionChart"></canvas>
            </div>

            <div id="technicianDistributionLegend" class="analysis-pie-legend"></div>
        </div>
    </div>
</div>

{{-- =========================================================
     STACKED BAR CHART: TECHNICIAN STATUS DISTRIBUTION
========================================================= --}}
<div class="analysis-card p-4 mb-2">
    <h5 class="text-center fw-semibold mb-3" style="color: #10233a;">
        Technician Status Distribution ({{ $chartData['stacked']['count'] }}
        {{ $chartData['stacked']['count'] === 1 ? 'Technician' : 'Technicians' }})
    </h5>

    <div class="analysis-bar-wrapper">
        <canvas id="technicianStackedBarChart"></canvas>
    </div>
</div>

{{-- =========================================================
     CHART.JS + DATALABELS
========================================================= --}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    Chart.register(ChartDataLabels);

    const analysisData = @json($chartData);
    const statuses = analysisData.statuses || [];

    const STATUS_COLORS = {
        'New': '#2563eb',
        'Assigned': '#6366f1',
        'In Progress': '#facc15',
        'Pending Reassignment': '#f97316',
        'Resolved': '#06b6d4',
        'Outsource Required': '#475569',
        'Closed': '#16a34a',
        'Reopened': '#ef4444',
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderLegend(containerId, countsObj, contextTotal, singleStatusKey) {
        const container = document.getElementById(containerId);
        if (!container) return;

        if (singleStatusKey && singleStatusKey !== 'all') {
            const count = Number(countsObj[singleStatusKey] || 0);
            const pct = contextTotal > 0 ? Math.round((count / contextTotal) * 100) : 0;
            const color = STATUS_COLORS[singleStatusKey] || '#64748b';
            container.innerHTML = `
                <span class="analysis-pie-legend-item">
                    <span class="analysis-pie-dot" style="background: ${color};"></span>
                    ${escapeHtml(singleStatusKey)}: ${count} (${pct}% of ${contextTotal})
                </span>
            `;
            return;
        }

        const total = statuses.reduce((acc, s) => acc + Number(countsObj[s] || 0), 0);

        if (total === 0) {
            container.innerHTML = '<span class="text-muted small">No records in database for this selection.</span>';
            return;
        }

        // Show statuses that have counts > 0 so legend stays crisp and readable.
        const activeStatuses = statuses.filter(s => Number(countsObj[s] || 0) > 0);
        container.innerHTML = activeStatuses.map(status => {
            const count = Number(countsObj[status] || 0);
            const pct = Math.round((count / total) * 100);
            const color = STATUS_COLORS[status] || '#64748b';
            return `
                <span class="analysis-pie-legend-item">
                    <span class="analysis-pie-dot" style="background: ${color};"></span>
                    ${escapeHtml(status)}: ${count} (${pct}%)
                </span>
            `;
        }).join('');
    }

    function buildPieDataset(countsObj, contextTotal, singleStatusKey) {
        if (singleStatusKey && singleStatusKey !== 'all') {
            const selectedCount = Number(countsObj[singleStatusKey] || 0);
            const otherCount = Math.max(0, Number(contextTotal || 0) - selectedCount);

            if (contextTotal <= 0) {
                return {
                    labels: ['No Data'],
                    data: [1],
                    backgroundColor: ['#e5e7eb'],
                    borderColor: '#cbd5e1',
                    isEmpty: true,
                    total: 0,
                };
            }

            return {
                labels: [singleStatusKey, 'Other Statuses'],
                data: [selectedCount, otherCount],
                backgroundColor: [STATUS_COLORS[singleStatusKey] || '#64748b', '#e5e7eb'],
                borderColor: '#111827',
                isEmpty: false,
                total: Number(contextTotal),
            };
        }

        const values = statuses.map(s => Number(countsObj[s] || 0));
        const total = values.reduce((a, b) => a + b, 0);

        if (total === 0) {
            return {
                labels: ['No Data'],
                data: [1],
                backgroundColor: ['#e5e7eb'],
                borderColor: '#cbd5e1',
                isEmpty: true,
                total: 0,
            };
        }

        return {
            labels: statuses,
            data: values,
            backgroundColor: statuses.map(s => STATUS_COLORS[s] || '#94a3b8'),
            borderColor: '#111827',
            isEmpty: false,
            total,
        };
    }

    function createPieChart(canvasId, legendId, countsObj, contextTotal, singleStatusKey) {
        const canvas = document.getElementById(canvasId);
        if (!canvas) return null;

        const ds = buildPieDataset(countsObj, contextTotal, singleStatusKey);

        const chart = new Chart(canvas, {
            type: 'pie',
            data: {
                labels: ds.labels,
                datasets: [{
                    data: ds.data,
                    backgroundColor: ds.backgroundColor,
                    borderColor: ds.borderColor,
                    borderWidth: 1.25,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        enabled: !ds.isEmpty,
                        callbacks: {
                            label: function (ctx) {
                                const sum = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const pct = sum > 0 ? Math.round((ctx.parsed / sum) * 100) : 0;
                                return ` ${ctx.label}: ${ctx.parsed} (${pct}%)`;
                            },
                        },
                    },
                    datalabels: {
                        color: function (ctx) {
                            if (ds.isEmpty) return '#64748b';
                            const bg = ctx.dataset.backgroundColor[ctx.dataIndex] || '#ffffff';
                            return ['#2563eb', '#6366f1', '#475569', '#16a34a', '#ef4444', '#f97316'].includes(bg)
                                ? '#ffffff'
                                : '#111827';
                        },
                        font: { weight: '600', size: 12 },
                        formatter: function (value, ctx) {
                            if (ctx.dataset.backgroundColor.length === 1 && ctx.dataset.backgroundColor[0] === '#e5e7eb') {
                                return 'No Data';
                            }
                            const sum = ctx.dataset.data.reduce((a, b) => a + b, 0);
                            if (value === 0 || sum === 0) return '';
                            const pct = Math.round((value / sum) * 100);
                            return pct >= 5 ? pct + '%' : '';
                        },
                    },
                },
            },
        });

        renderLegend(legendId, countsObj, contextTotal, singleStatusKey);
        return chart;
    }

    function updatePieChart(chart, legendId, countsObj, contextTotal, singleStatusKey) {
        if (!chart) return;
        const ds = buildPieDataset(countsObj, contextTotal, singleStatusKey);

        chart.data.labels = ds.labels;
        chart.data.datasets[0].data = ds.data;
        chart.data.datasets[0].backgroundColor = ds.backgroundColor;
        chart.data.datasets[0].borderColor = ds.borderColor;
        chart.options.plugins.tooltip.enabled = !ds.isEmpty;
        chart.options.plugins.datalabels.color = function (ctx) {
            if (ds.isEmpty) return '#64748b';
            const bg = ctx.dataset.backgroundColor[ctx.dataIndex] || '#ffffff';
            return ['#2563eb', '#6366f1', '#475569', '#16a34a', '#ef4444', '#f97316'].includes(bg)
                ? '#ffffff'
                : '#111827';
        };
        chart.update();

        renderLegend(legendId, countsObj, contextTotal, singleStatusKey);
    }

    // 1. Floor Distribution Pie (default: All Floors)
    const initialFloor = analysisData.floors[0];
    const floorChart = createPieChart(
        'floorDistributionChart',
        'floorDistributionLegend',
        initialFloor?.counts || {},
        analysisData.total_requests,
        'all'
    );

    const floorSelect = document.getElementById('floorFilterSelect');
    if (floorSelect) {
        floorSelect.addEventListener('change', function () {
            const selected = analysisData.floors.find(f => f.key === this.value);
            if (selected) {
                updatePieChart(floorChart, 'floorDistributionLegend', selected.counts, analysisData.total_requests, 'all');
            }
        });
    }

    // 2. Status Distribution Pie (default: All Statuses)
    const initialStatus = analysisData.status_options[0];
    const statusChart = createPieChart(
        'statusDistributionChart',
        'statusDistributionLegend',
        initialStatus?.counts || {},
        initialStatus?.total_context || 0,
        'all'
    );

    const statusSelect = document.getElementById('statusFilterSelect');
    if (statusSelect) {
        statusSelect.addEventListener('change', function () {
            const selected = analysisData.status_options.find(s => s.key === this.value);
            if (selected) {
                updatePieChart(statusChart, 'statusDistributionLegend', selected.counts, selected.total_context || 0, selected.key);
            }
        });
    }

    // 3. Technician Distribution Pie (default: All Technicians)
    const initialTech = analysisData.technicians[0];
    const techChart = createPieChart(
        'technicianDistributionChart',
        'technicianDistributionLegend',
        initialTech?.counts || {},
        analysisData.total_requests,
        'all'
    );

    const techSelect = document.getElementById('technicianFilterSelect');
    if (techSelect) {
        techSelect.addEventListener('change', function () {
            const selected = analysisData.technicians.find(t => t.key === this.value);
            if (selected) {
                updatePieChart(techChart, 'technicianDistributionLegend', selected.counts, analysisData.total_requests, 'all');
            }
        });
    }

    // 4. Technician Status Distribution Stacked Bar Chart (every real technician)
    const stacked = analysisData.stacked;
    const stackedCanvas = document.getElementById('technicianStackedBarChart');
    if (stackedCanvas) {
        const totalsPerTech = stacked.labels.map((_, idx) =>
            statuses.reduce((sum, s) => sum + Number(stacked.series[s]?.[idx] || 0), 0)
        );
        const maxVal = Math.max(5, ...totalsPerTech);

        const datasets = statuses.map(status => ({
            label: status,
            data: stacked.series[status] || [],
            backgroundColor: STATUS_COLORS[status] || '#64748b',
            borderWidth: 0,
            maxBarThickness: 56,
        }));

        new Chart(stackedCanvas, {
            type: 'bar',
            data: {
                labels: stacked.labels,
                datasets,
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    datalabels: { display: false },
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            boxHeight: 12,
                            padding: 14,
                            font: { size: 11.5, weight: '600' },
                            color: '#334155',
                        },
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                    },
                },
                scales: {
                    x: {
                        stacked: true,
                        grid: { display: false },
                        ticks: {
                            color: '#111827',
                            font: { size: 11, weight: '500' },
                        },
                        border: { color: '#111827', width: 1.5 },
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        suggestedMax: maxVal,
                        ticks: {
                            stepSize: 1,
                            precision: 0,
                            color: '#111827',
                            font: { size: 11 },
                        },
                        title: {
                            display: true,
                            text: 'Status Count',
                            color: '#111827',
                            font: { size: 12, weight: '600' },
                        },
                        grid: { display: false },
                        border: { color: '#111827', width: 1.5 },
                    },
                },
            },
        });
    }
});
</script>
@endsection
