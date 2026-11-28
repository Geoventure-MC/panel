@extends('layouts.admin')

@section('title', __('messages.live.title'))

@section('page-title', __('messages.live.header'))
@section('page-desc', __('messages.pages.desc.live'))
@section('page-actions')
    <span class="nexus-badge is-dark" title="{{ __('messages.live.auto_refresh') }}">
        <i class="bi bi-arrow-repeat"></i>{{ __('messages.pages.section.updated') }} <span id="live-updated">—</span>
    </span>
@endsection

@section('content')
<div class="container-fluid p-0">
    {{-- Total joueurs connectés --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card nexus-kpi h-100 mb-0">
                <div class="card-body">
                    <div class="nexus-kpi-icon is-success"><i class="bi bi-people-fill"></i></div>
                    <div>
                        <p class="nexus-kpi-label">{{ __('messages.live.total_players') }}</p>
                        <p class="nexus-kpi-value" id="live-total-players">{{ $totalPlayers }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Statut serveurs --}}
    <h2 class="nexus-section-title"><i class="bi bi-hdd-network me-1"></i>{{ __('messages.live.servers') }}</h2>
    <div class="row g-3 mb-4" id="live-servers">
        @forelse($serverStatuses as $server)
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card nexus-inst-card h-100 mb-0" style="--inst: {{ $server['online'] ? '#4ade80' : '#f87171' }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="min-w-0">
                            <h6 class="mb-1 fw-semibold text-truncate">{{ $server['name'] }}</h6>
                            <span class="nexus-badge has-dot {{ $server['online'] ? 'is-success' : 'is-danger' }}">
                                {{ $server['online'] ? __('messages.live.online') : __('messages.live.offline') }}
                            </span>
                        </div>
                        <i class="bi bi-{{ $server['online'] ? 'wifi' : 'wifi-off' }} fs-4 text-{{ $server['online'] ? 'success' : 'danger' }} opacity-75"></i>
                    </div>
                    @if($server['online'])
                    <div class="mt-2 small text-body-secondary">
                        <i class="bi bi-people-fill me-1"></i>{{ $server['players'] ?? 0 }} / {{ $server['max_players'] ?? '?' }}
                        @if($server['latency'])
                            <span class="ms-2"><i class="bi bi-speedometer2 me-1"></i>{{ $server['latency'] }}ms</span>
                        @endif
                    </div>
                    @endif
                    <div class="mt-1 small text-body-secondary"><code>{{ $server['ip'] }}:{{ $server['port'] }}</code></div>
                </div>
            </div>
        </div>
        @empty
        <div class="col-12"><p class="text-body-secondary">{{ __('messages.live.no_servers') }}</p></div>
        @endforelse
    </div>

    {{-- Derniers succès débloqués --}}
    <div class="card">
        <div class="card-header"><i class="bi bi-trophy me-1"></i> {{ __('messages.live.recent_unlocks') }}</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('messages.live.player') }}</th>
                            <th>{{ __('messages.live.code') }}</th>
                            <th>{{ __('messages.live.when') }}</th>
                        </tr>
                    </thead>
                    <tbody id="live-unlocks">
                        @forelse($recentUnlocks as $u)
                        <tr>
                            <td class="fw-semibold">{{ $u->player }}</td>
                            <td><code>{{ $u->code }}</code></td>
                            <td class="text-body-secondary small">{{ optional($u->unlocked_at ?? $u->created_at)->diffForHumans() }}</td>
                        </tr>
                        @empty
                        <tr id="live-unlocks-empty"><td colspan="3" class="text-body-secondary">{{ __('messages.live.no_unlocks') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(function () {
    const FEED_URL = '{{ route('admin.dashboard.feed') }}';
    const T = {
        online: @json(__('messages.live.online')),
        offline: @json(__('messages.live.offline')),
        no_servers: @json(__('messages.live.no_servers')),
        no_unlocks: @json(__('messages.live.no_unlocks')),
    };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function renderServers(servers) {
        const wrap = document.getElementById('live-servers');
        if (!wrap) return;
        if (!servers || !servers.length) {
            wrap.innerHTML = '<div class="col-12"><p class="text-body-secondary">' + esc(T.no_servers) + '</p></div>';
            return;
        }
        wrap.innerHTML = servers.map(function (s) {
            const ok = !!s.online;
            const players = (s.players == null ? 0 : s.players) + ' / ' + (s.max_players == null ? '?' : s.max_players);
            const latency = s.latency ? '<span class="ms-2"><i class="bi bi-speedometer2 me-1"></i>' + esc(s.latency) + 'ms</span>' : '';
            const info = ok ? '<div class="mt-2 small text-body-secondary"><i class="bi bi-people-fill me-1"></i>' + esc(players) + latency + '</div>' : '';
            return '<div class="col-12 col-md-6 col-xl-4"><div class="card nexus-inst-card h-100 mb-0" style="--inst: ' + (ok ? '#4ade80' : '#f87171') + '">' +
                '<div class="card-body"><div class="d-flex justify-content-between align-items-start gap-2"><div class="min-w-0">' +
                '<h6 class="mb-1 fw-semibold text-truncate">' + esc(s.name) + '</h6>' +
                '<span class="nexus-badge has-dot ' + (ok ? 'is-success' : 'is-danger') + '">' + esc(ok ? T.online : T.offline) + '</span></div>' +
                '<i class="bi bi-' + (ok ? 'wifi' : 'wifi-off') + ' fs-4 text-' + (ok ? 'success' : 'danger') + ' opacity-75"></i></div>' +
                info +
                '<div class="mt-1 small text-body-secondary"><code>' + esc(s.ip) + ':' + esc(s.port) + '</code></div>' +
                '</div></div></div>';
        }).join('');
    }

    function renderUnlocks(unlocks) {
        const tbody = document.getElementById('live-unlocks');
        if (!tbody) return;
        if (!unlocks || !unlocks.length) {
            tbody.innerHTML = '<tr><td colspan="3" class="text-body-secondary">' + esc(T.no_unlocks) + '</td></tr>';
            return;
        }
        tbody.innerHTML = unlocks.map(function (u) {
            return '<tr><td class="fw-semibold">' + esc(u.player) + '</td><td><code>' + esc(u.code) + '</code></td>' +
                '<td class="text-body-secondary small">' + esc(u.ago) + '</td></tr>';
        }).join('');
    }

    async function poll() {
        try {
            const res = await fetch(FEED_URL, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            renderServers(data.servers);
            renderUnlocks(data.unlocks);
            const tp = document.getElementById('live-total-players');
            if (tp) tp.textContent = (data.totalPlayers == null ? 0 : data.totalPlayers);
            const upd = document.getElementById('live-updated');
            if (upd) upd.textContent = new Date().toLocaleTimeString();
        } catch (e) { /* non-fatal */ }
    }

    poll();
    setInterval(poll, 20000);
})();
</script>
@endsection
