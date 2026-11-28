@extends('layouts.admin')

@section('title', __('messages.stats.title'))

@section('page-title', __('messages.stats.header'))
@section('page-desc', __('messages.pages.desc.stats'))
@section('page-actions')
    <div class="btn-group btn-group-sm">
        @foreach ($ranges as $range)
            <a href="{{ route('admin.stats', ['days' => $range]) }}"
               class="btn btn-{{ $days === $range ? 'primary' : 'outline-secondary' }}">
                {{ __('messages.stats.days', ['days' => $range]) }}
            </a>
        @endforeach
    </div>
    <a href="{{ route('admin.stats.export', ['days' => $days]) }}" class="btn btn-sm btn-outline-success">
        <i class="bi bi-download me-1"></i> {{ __('messages.stats.export_csv') }}
    </a>
@endsection

@section('content')
{{-- Palette Geoventure : mêmes couleurs que le launcher, le site et le mod. --}}
<style>
    .geo-trend-up { color: var(--geo-geoventure); }
    .geo-trend-down { color: var(--geo-danger-soft); }
    .geo-heat { display: grid; grid-template-columns: 2.5rem repeat(24, 1fr); gap: 2px; }
    .geo-heat-cell { aspect-ratio: 1; border-radius: 2px; background: rgba(74, 222, 128, .08); }
    .geo-heat-label { font-size: .7rem; opacity: .6; display: flex; align-items: center; }
    .geo-heat-hours { font-size: .6rem; opacity: .5; text-align: center; }
</style>

@php
    $trend = function (?int $value) {
        if ($value === null) return '';
        $cls = $value >= 0 ? 'geo-trend-up' : 'geo-trend-down';
        $arrow = $value >= 0 ? '▲' : '▼';
        return '<span class="'.$cls.' small ms-2">'.$arrow.' '.abs($value).' %</span>';
    };
@endphp

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card nexus-kpi h-100 mb-0">
            <div class="card-body">
                <div class="nexus-kpi-icon"><i class="bi bi-rocket-takeoff"></i></div>
                <div class="min-w-0">
                    <p class="nexus-kpi-label">{{ __('messages.stats.total_launches') }}</p>
                    <p class="nexus-kpi-value">{{ number_format($totalLaunches, 0, ',', ' ') }}{!! $trend($launchesTrend) !!}</p>
                    <div class="nexus-kpi-sub">{{ __('messages.stats.vs_previous') }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card nexus-kpi h-100 mb-0">
            <div class="card-body">
                <div class="nexus-kpi-icon"><i class="bi bi-people"></i></div>
                <div class="min-w-0">
                    <p class="nexus-kpi-label">{{ __('messages.stats.unique_players') }}</p>
                    <p class="nexus-kpi-value">{{ number_format($uniquePlayers, 0, ',', ' ') }}{!! $trend($playersTrend) !!}</p>
                    <div class="nexus-kpi-sub">{{ __('messages.stats.launches_per_user', ['n' => $launchesPerUser]) }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card nexus-kpi h-100 mb-0">
            <div class="card-body">
                <div class="nexus-kpi-icon is-success"><i class="bi bi-arrow-repeat"></i></div>
                <div class="min-w-0">
                    <p class="nexus-kpi-label">{{ __('messages.stats.retention') }}</p>
                    <p class="nexus-kpi-value">{{ $retentionRate }} %</p>
                    <div class="nexus-kpi-sub">{{ __('messages.stats.new_vs_returning', ['new' => $newPlayers, 'back' => $returningPlayers]) }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card nexus-kpi h-100 mb-0">
            <div class="card-body">
                <div class="nexus-kpi-icon is-success"><i class="bi bi-shield-check"></i></div>
                <div class="min-w-0">
                    <p class="nexus-kpi-label">{{ __('messages.stats.reliability') }}</p>
                    <p class="nexus-kpi-value">{{ $uptime === null ? '—' : $uptime.' %' }}</p>
                    <div class="nexus-kpi-sub">
                        {{ __('messages.stats.error_rate', ['rate' => $errorRate, 'count' => $errorCount]) }}
                        @if ($latency !== null) · {{ $latency }} ms @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if($totalLaunches === 0 && empty($versionData))
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i> {{ __('messages.stats.no_data') }}
    </div>
@endif

<div class="row">
    <div class="col-12 mb-4">
        <div class="card mb-0">
            <div class="card-header">
                <i class="bi bi-graph-up me-1"></i> {{ __('messages.stats.launches_per_day') }}
            </div>
            <div class="card-body">
                <div class="nexus-chart"><canvas id="dailyChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

@if (!empty($playerLabels))
<div class="row">
    <div class="col-12 mb-4">
        <div class="card mb-0">
            <div class="card-header d-flex justify-content-between flex-wrap gap-1">
                <span><i class="bi bi-people me-1"></i> {{ __('messages.stats.players_online') }}</span>
                <span class="text-muted small">{{ __('messages.stats.peak', ['n' => $peakPlayers]) }}</span>
            </div>
            <div class="card-body">
                <div class="nexus-chart"><canvas id="playersChart"></canvas></div>
            </div>
        </div>
    </div>
</div>
@endif

@if ($heatmapMax > 0)
<div class="row">
    <div class="col-12 mb-4">
        <div class="card mb-0">
            <div class="card-header">
                <i class="bi bi-calendar3 me-1"></i> {{ __('messages.stats.heatmap') }}
            </div>
            <div class="card-body">
                <p class="text-muted small">{{ __('messages.stats.heatmap_hint') }}</p>
                <div class="geo-heat mb-1">
                    <span></span>
                    @for ($h = 0; $h < 24; $h++)
                        <span class="geo-heat-hours">{{ $h % 3 === 0 ? $h : '' }}</span>
                    @endfor
                </div>
                @php $dayNames = [__('messages.stats.mon'), __('messages.stats.tue'), __('messages.stats.wed'), __('messages.stats.thu'), __('messages.stats.fri'), __('messages.stats.sat'), __('messages.stats.sun')]; @endphp
                @foreach ($heatmap as $dayIndex => $hours)
                    <div class="geo-heat mb-1">
                        <span class="geo-heat-label">{{ $dayNames[$dayIndex] }}</span>
                        @foreach ($hours as $hour => $count)
                            @php $intensity = $heatmapMax > 0 ? $count / $heatmapMax : 0; @endphp
                            <span class="geo-heat-cell"
                                  style="background: rgba(74, 222, 128, {{ max(0.06, $intensity) }})"
                                  title="{{ $dayNames[$dayIndex] }} {{ $hour }}h — {{ $count }}"></span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endif

<div class="row">
    <div class="col-lg-4 mb-4">
        <div class="card mb-0 h-100">
            <div class="card-header">
                <i class="bi bi-hdd-network me-1"></i> {{ __('messages.stats.by_server') }}
            </div>
            <div class="card-body"><div class="nexus-chart is-small"><canvas id="serverChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-lg-4 mb-4">
        <div class="card mb-0 h-100">
            <div class="card-header d-flex justify-content-between flex-wrap gap-1">
                <span><i class="bi bi-tag me-1"></i> {{ __('messages.stats.by_version') }}</span>
                @if ($topVersion)
                    <span class="text-muted small">{{ $topVersion }} · {{ $topVersionShare }} %</span>
                @endif
            </div>
            <div class="card-body"><div class="nexus-chart is-small"><canvas id="versionChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-lg-4 mb-4">
        <div class="card mb-0 h-100">
            <div class="card-header">
                <i class="bi bi-display me-1"></i> {{ __('messages.stats.by_os') }}
            </div>
            <div class="card-body"><div class="nexus-chart is-small"><canvas id="osChart"></canvas></div></div>
        </div>
    </div>
</div>

@if (!empty($crashCauses))
<div class="row">
    <div class="col-12 mb-4">
        <div class="card mb-0">
            <div class="card-header">
                <i class="bi bi-bug me-1"></i> {{ __('messages.stats.crash_causes') }}
            </div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    @foreach ($crashCauses as $cause => $total)
                        <tr><td>{{ __('messages.stats.crash.' . $cause) !== 'messages.stats.crash.' . $cause ? __('messages.stats.crash.' . $cause) : $cause }}</td><td class="text-end fw-semibold">{{ $total }}</td></tr>
                    @endforeach
                </table>
                <p class="text-muted small mt-2 mb-0">{{ __('messages.stats.crash_causes_help') }}</p>
            </div>
        </div>
    </div>
</div>
@endif

@if (!empty($eventLabels))
<div class="row">
    <div class="col-12 mb-4">
        <div class="card mb-0">
            <div class="card-header">
                <i class="bi bi-activity me-1"></i> {{ __('messages.stats.by_event') }}
            </div>
            <div class="card-body"><div class="nexus-chart is-small"><canvas id="eventChart"></canvas></div></div>
        </div>
    </div>
</div>
@endif
@endsection

@section('scripts')
<script src="{{ asset('assets/vendor/chart.umd.js') }}"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') return;
    var accent = '#4ade80';
    var palette = ['#4ade80', '#a78bfa', '#fb923c', '#60a5fa', '#f472b6', '#facc15', '#34d399', '#f87171'];

    new Chart(document.getElementById('dailyChart'), {
        type: 'line',
        data: {
            labels: @json($dailyLabels),
            datasets: [{
                label: @json(__('messages.stats.launches')),
                data: @json($dailyData),
                borderColor: accent,
                backgroundColor: 'rgba(74,222,128,0.12)',
                fill: true,
                tension: 0.3,
                pointRadius: 2,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
        },
    });

    var playersEl = document.getElementById('playersChart');
    if (playersEl) {
        new Chart(playersEl, {
            type: 'line',
            data: {
                labels: @json($playerLabels),
                datasets: [
                    {
                        label: @json(__('messages.stats.average')),
                        data: @json($playerAvg),
                        borderColor: '#60a5fa',
                        backgroundColor: 'rgba(96,165,250,0.12)',
                        fill: true, tension: 0.3, pointRadius: 0,
                    },
                    {
                        label: @json(__('messages.stats.peak_label')),
                        data: @json($playerPeak),
                        borderColor: '#a78bfa',
                        backgroundColor: 'transparent',
                        fill: false, tension: 0.3, pointRadius: 0, borderDash: [4, 3],
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            },
        });
    }

    var eventEl = document.getElementById('eventChart');
    if (eventEl) {
        new Chart(eventEl, {
            type: 'bar',
            data: {
                labels: @json($eventLabels),
                datasets: [{ data: @json($eventData), backgroundColor: palette }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            },
        });
    }

    function doughnut(id, labels, data) {
        var el = document.getElementById(id);
        if (!el || !data.length) return;
        new Chart(el, {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: data, backgroundColor: palette }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
        });
    }

    doughnut('serverChart', @json($serverLabels), @json($serverData));
    doughnut('versionChart', @json($versionLabels), @json($versionData));
    doughnut('osChart', @json($osLabels), @json($osData));
})();
</script>
@endsection
