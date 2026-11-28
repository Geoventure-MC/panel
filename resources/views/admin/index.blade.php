@extends('layouts.admin')

@section('title', __('messages.admin_home.title'))

@section('page-title', __('messages.admin_home.welcome'))
@section('page-desc', __('messages.pages.desc.home'))

@section('content')
<div class="container-fluid p-0">
    {{-- Ligne de stats --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card nexus-kpi h-100 mb-0">
                <div class="card-body">
                    <div class="nexus-kpi-icon"><i class="bi bi-people"></i></div>
                    <div class="min-w-0">
                        <p class="nexus-kpi-label">{{ __('messages.admin_home.account_count') }}</p>
                        <p class="nexus-kpi-value">{{ $userCount ?? 0 }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="card nexus-kpi h-100 mb-0">
                <div class="card-body">
                    <div class="nexus-kpi-icon {{ $maintenanceActive ? 'is-warning' : 'is-success' }}"><i class="bi bi-{{ $maintenanceActive ? 'tools' : 'check-circle' }}"></i></div>
                    <div class="min-w-0 flex-grow-1">
                        <p class="nexus-kpi-label">{{ __('messages.admin_home.maintenance_status') }}</p>
                        <span id="maintenanceBadge" class="nexus-badge has-dot {{ $maintenanceActive ? 'is-warning' : 'is-success' }} my-1">
                            {{ $maintenanceActive ? __('messages.admin_home.maintenance_on') : __('messages.admin_home.maintenance_off') }}
                        </span>
                        <div class="nexus-kpi-sub">{{ __('messages.admin_home.maintenance_hint') }}</div>
                    </div>
                    @if(auth()->user()->isSuperAdmin())
                    <form action="{{ route('admin.maintenance.toggle') }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit"
                            class="btn btn-{{ $maintenanceActive ? 'warning' : 'outline-success' }}"
                            title="{{ __('messages.admin_home.maintenance_toggle') }}">
                            <i class="bi bi-{{ $maintenanceActive ? 'tools' : 'check-circle' }}"></i>
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>

        @if(auth()->user()->isSuperAdmin())
        <div class="col-12 col-xl-4">
            <div class="card h-100 mb-0">
                <div class="card-body">
                    <p class="nexus-kpi-label mb-2">{{ __('messages.admin_home.export_import') }}</p>
                    <div class="d-flex flex-column gap-2">
                        <a href="{{ route('admin.settings.export') }}" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-download me-1"></i>{{ __('messages.admin_home.export_btn') }}
                        </a>
                        <form action="{{ route('admin.settings.import') }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <div class="input-group input-group-sm">
                                <input type="file" class="form-control" name="settings_file" accept=".centralcorp" required>
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-upload me-1"></i>{{ __('messages.admin_home.import_btn') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>

    {{-- Serveurs en ligne --}}
    @if(!empty($serverStatuses))
    <div class="row g-3 mb-4">
        @foreach($serverStatuses as $server)
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card nexus-inst-card h-100 mb-0" style="--inst: {{ $server['online'] ? '#4ade80' : '#f87171' }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="min-w-0">
                            <h6 class="mb-1 fw-semibold text-truncate">{{ $server['name'] }}</h6>
                            <span class="nexus-badge has-dot {{ $server['online'] ? 'is-success' : 'is-danger' }}">
                                {{ $server['online'] ? __('messages.admin_home.server_online') : __('messages.admin_home.server_offline') }}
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
        @endforeach
    </div>
    @endif

    {{-- Notes de version --}}
    <div class="card">
        <div class="card-header"><i class="bi bi-journal-text me-1"></i> {{ __('messages.admin_home.release_notes') }}</div>
        <div class="card-body py-2">
            <div class="list-group list-group-flush">
                @if(isset($releases) && count($releases) > 0)
                    @foreach($releases as $release)
                        <div class="list-group-item px-0 bg-transparent">
                            <div class="d-flex w-100 justify-content-between gap-2 flex-wrap">
                                <h6 class="mb-1">
                                    <a href="{{ $release->link }}" target="_blank" rel="noopener" class="text-decoration-none">
                                        {{ __('messages.admin_home.version') }} {{ $release->title }}
                                    </a>
                                </h6>
                                <small class="text-body-secondary">{{ $release->date }}</small>
                            </div>
                            <p class="mb-1 text-body-secondary small">{{ $release->description }}</p>
                        </div>
                    @endforeach
                @else
                    <p class="text-body-secondary my-2">{{ __('messages.admin_home.no_notes') }}</p>
                @endif
            </div>
        </div>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show position-fixed bottom-0 end-0 m-3" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show position-fixed bottom-0 end-0 m-3" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
@endsection
