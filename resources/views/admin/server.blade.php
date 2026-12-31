@extends('layouts.admin')

@php
    use App\Models\OptionsServer;
@endphp

@section('title', __('messages.server.title'))

@section('page-title', __('messages.server.list_title'))
@section('page-desc', __('messages.server.instances_hint'))
@section('page-actions')
    <form method="POST" action="{{ route('admin.server.sync') }}" class="d-inline">
        @csrf
        <button type="submit" class="btn btn-outline-primary">
            <i class="bi bi-arrow-repeat me-1"></i> {{ __('messages.server.sync_btn') }}
        </button>
    </form>
@endsection

@section('content')
    <div class="container-fluid p-0">

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i>
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
            </div>
        @endif

        @if($error)
            <div class="alert alert-danger d-flex align-items-center">
                <i class="bi bi-exclamation-triangle me-2"></i> {{ $error }}
            </div>
        @endif

        @if(!$options)
            <div class="alert alert-light border small d-flex align-items-center">
                <i class="bi bi-info-circle me-2"></i> {{ __('messages.server.config_error') }}
            </div>
        @endif

        <h2 class="nexus-section-title">{{ __('messages.server.instances_title') }}</h2>
        @if(empty($servers))
            <div class="alert alert-info d-flex align-items-center">
                <i class="bi bi-info-circle me-2"></i> {{ __('messages.server.no_servers') }}
            </div>
        @else
            <div class="row g-3 mb-4">
                @foreach($servers as $server)
                    @php
                        $slug = $server['instance_slug'] ?: '';
                        $anchor = $slug ?: (string) $server['id'];
                        $color = $server['theme_color'] ?: '#64748b';
                        $bundled = in_array($slug, ['geoventure', 'elandor', 'pokeland'], true) ? asset('assets/img/instance_' . $slug . '.png') : null;
                        $logo = $server['icon_url'] ?: $bundled;
                        $channel = $server['channel'] ?? 'stable';
                        $isLoaderOn = (bool) $server['loader_activation'];
                        $effectiveLoaderType = $isLoaderOn ? ($server['loader_type'] ?: 'forge') : 'vanilla';
                        $loaderLabel = $isLoaderOn
                            ? (($effectiveLoaderType === 'neoForge' ? 'NeoForge' : ucfirst($effectiveLoaderType)) . ' ' . ($server['loader_build_version'] ?: ''))
                            : __('messages.server.vanilla');
                        $isDefault = $defaultServers[$server['id']] ?? false;
                        $stableFolder = $server['stable_folder_resolved'] ?? '';
                        $testFolder = $server['test_folder_resolved'] ?? '';
                    @endphp
                    <div class="col-12 col-xl-4 col-lg-6" id="inst-{{ $anchor }}">
                        <div class="card nexus-inst-card h-100 shadow-sm" style="--inst: {{ $color }}">
                            <div class="card-body">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    @if($logo)
                                        <img src="{{ $logo }}" alt="" class="nexus-inst-logo" width="52" height="52">
                                    @else
                                        <div class="nexus-inst-logo d-flex align-items-center justify-content-center"><i class="bi bi-hdd fs-4"></i></div>
                                    @endif
                                    <div class="flex-grow-1 min-w-0">
                                        <h5 class="mb-0 text-truncate">{{ $server['name'] }}</h5>
                                        <code class="small">{{ $slug ?: ('#' . $server['id']) }}</code>
                                    </div>
                                    @if($isDefault)
                                        <span class="badge bg-success-subtle text-success-emphasis" title="{{ __('messages.server.is_default') }}"><i class="bi bi-star-fill"></i></span>
                                    @endif
                                </div>

                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    <span class="badge rounded-pill text-bg-secondary">MC {{ $server['minecraft_version'] ?: '?' }}</span>
                                    <span class="badge rounded-pill text-bg-info">{{ trim($loaderLabel) }}</span>
                                    @if(in_array($channel, ['stable', 'both'], true))<span class="badge rounded-pill text-bg-primary">Stable</span>@endif
                                    @if(in_array($channel, ['test', 'both'], true))<span class="badge rounded-pill text-bg-warning">Test</span>@endif
                                    @if(!empty($server['allowed_roles']))<span class="badge rounded-pill text-bg-danger" title="{{ $server['allowed_roles'] }}"><i class="bi bi-lock-fill"></i> {{ __('messages.server.restricted') }}</span>@endif
                                </div>

                                <dl class="row small mb-0 nexus-inst-facts">
                                    <dt class="col-5 text-muted">{{ __('messages.server.address') }}</dt>
                                    <dd class="col-7"><code>{{ $server['address'] }}:{{ $server['port'] }}</code></dd>

                                    @if(!empty($server['site_url']))
                                        <dt class="col-5 text-muted">{{ __('messages.server.site_url') }}</dt>
                                        <dd class="col-7 text-truncate"><a href="{{ $server['site_url'] }}" target="_blank" rel="noopener">{{ $server['site_url'] }}</a></dd>
                                    @endif

                                    <dt class="col-5 text-muted">Modpack Stable</dt>
                                    <dd class="col-7">
                                        @if(!$isLoaderOn && !($server['stable_mods_count'] ?? 0))
                                            <span class="text-body-secondary">Vanilla (0 mod)</span>
                                        @elseif(!empty($server['stable_uses_root']))
                                            <code>data/mods</code>
                                            <span class="badge bg-success-subtle text-success-emphasis ms-1">{{ $server['stable_mods_count'] }} mods</span>
                                        @elseif(!empty($server['stable_folder_exists']))
                                            <code>data/{{ $stableFolder }}</code>
                                            <span class="badge bg-success-subtle text-success-emphasis ms-1">{{ $server['stable_mods_count'] }} mods</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning-emphasis me-1">Non initialisé</span>
                                            <form method="POST" action="{{ route('admin.server.init-folder', $server['id']) }}" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="channel" value="stable">
                                                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline text-decoration-none">Initialiser</button>
                                            </form>
                                        @endif
                                    </dd>

                                    @if(in_array($channel, ['test', 'both'], true))
                                        <dt class="col-5 text-muted">{{ __('messages.server.test_target') }}</dt>
                                        <dd class="col-7"><code>{{ ($server['test_ip'] ?: $server['address']) }}:{{ $server['test_port'] ?: $server['port'] }}</code></dd>

                                        <dt class="col-5 text-muted">Modpack Test</dt>
                                        <dd class="col-7">
                                            @if(!empty($server['test_folder_exists']))
                                                <code>data/{{ $testFolder }}</code>
                                                <span class="badge bg-warning-subtle text-warning-emphasis ms-1">{{ $server['test_mods_count'] }} mods</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-body me-1">Non initialisé</span>
                                                <form method="POST" action="{{ route('admin.server.init-folder', $server['id']) }}" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="channel" value="test">
                                                    <button type="submit" class="btn btn-link btn-sm p-0 align-baseline text-decoration-none">Initialiser</button>
                                                </form>
                                            @endif
                                        </dd>

                                        <dt class="col-5 text-muted">{{ __('messages.server.test_roles_short') }}</dt>
                                        <dd class="col-7 text-truncate" title="{{ $server['test_roles'] }}">{{ $server['test_roles'] }}</dd>
                                    @endif
                                </dl>
                            </div>

                            <div class="card-footer bg-transparent d-flex flex-wrap gap-2 align-items-center">
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#edit-{{ $server['id'] }}">
                                    <i class="bi bi-pencil me-1"></i>{{ __('messages.server.edit') }}
                                </button>
                                <a href="{{ route('admin.loader', ['instance' => $anchor]) }}" class="btn btn-sm btn-outline-secondary" title="Configurer le loader">
                                    <i class="bi bi-cloud-arrow-down"></i>
                                </a>
                                <a href="{{ route('admin.mods', ['instance' => $anchor]) }}" class="btn btn-sm btn-outline-secondary" title="Voir les mods de cette instance">
                                    <i class="bi bi-box"></i>
                                </a>
                                <form action="{{ route('admin.server.updateIcon', $server['id']) }}" method="POST" enctype="multipart/form-data" class="d-inline">
                                    @csrf
                                    <label class="btn btn-sm btn-outline-secondary mb-0" title="{{ __('messages.server.upload_icon') }}">
                                        <i class="bi bi-image"></i>
                                        <input type="file" name="icon" class="d-none" accept="image/*" onchange="this.form.submit()">
                                    </label>
                                </form>
                                @if($server['icon_local'])
                                    <form action="{{ route('admin.server.deleteIcon', $server['id']) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.server.delete_icon') }}" onclick="return confirm('{{ __('messages.server.confirm_delete_icon') }}')"><i class="bi bi-image-alt"></i></button>
                                    </form>
                                @endif
                                @if(!$isDefault)
                                    <form method="POST" action="{{ route('admin.server.set-default') }}" class="d-inline set-default-form">
                                        @csrf
                                        <input type="hidden" name="server_id" value="{{ $server['id'] }}">
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="{{ __('messages.server.set_default') }}"><i class="bi bi-star"></i></button>
                                    </form>
                                @endif
                                <form action="{{ route('admin.server.delete', $server['id']) }}" method="POST" class="d-inline ms-auto" onsubmit="return confirm('{{ __('messages.server.confirm_delete') }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('messages.server.delete') }}"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>

                            <div class="collapse" id="edit-{{ $server['id'] }}">
                                <form action="{{ route('admin.server.edit', $server['id']) }}" method="POST" class="border-top p-3 nexus-inst-form" data-loader-form>
                                    @csrf
                                    <div class="row g-2">
                                        <div class="col-8">
                                            <label class="form-label mb-1 small">{{ __('messages.server.name') }}</label>
                                            <input type="text" name="server_name" class="form-control form-control-sm" value="{{ $server['name'] }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.instance_slug') }}</label>
                                            <input type="text" name="instance_slug" class="form-control form-control-sm" value="{{ $server['instance_slug'] }}" placeholder="geoventure">
                                        </div>
                                        <div class="col-8">
                                            <label class="form-label mb-1 small">{{ __('messages.server.address') }}</label>
                                            <input type="text" name="server_ip" class="form-control form-control-sm" value="{{ $server['address'] }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.port') }}</label>
                                            <input type="text" name="server_port" class="form-control form-control-sm" value="{{ $server['port'] }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.mc_version') }}</label>
                                            <input type="text" name="minecraft_version" class="form-control form-control-sm js-mc-version" value="{{ $server['minecraft_version'] }}" placeholder="1.20.1">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.loader_type') }}</label>
                                            <select name="loader_type" class="form-select form-select-sm js-loader-type">
                                                @foreach(['forge' => 'Forge', 'neoForge' => 'NeoForge', 'fabric' => 'Fabric', 'vanilla' => 'Vanilla'] as $lv => $ll)
                                                    <option value="{{ $lv }}" {{ $effectiveLoaderType === $lv ? 'selected' : '' }}>{{ $ll }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.loader_build') }}</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" name="loader_build_version" class="form-control form-control-sm js-loader-build"
                                                       list="builds-{{ $server['id'] }}"
                                                       value="{{ $isLoaderOn ? $server['loader_build_version'] : '' }}"
                                                       placeholder="ex: 21.1.268"
                                                       {{ $isLoaderOn ? '' : 'disabled' }}>
                                                <button type="button" class="btn btn-outline-secondary js-fetch-builds" title="Charger les builds officiels" {{ $isLoaderOn ? '' : 'disabled' }}>
                                                    <i class="bi bi-cloud-download"></i>
                                                </button>
                                            </div>
                                            <datalist id="builds-{{ $server['id'] }}"></datalist>
                                        </div>
                                        <input type="hidden" name="loader_activation" class="js-loader-act" value="{{ $isLoaderOn ? '1' : '0' }}">
                                        <div class="col-6">
                                            <label class="form-label mb-1 small">{{ __('messages.server.data_folder') }}</label>
                                            <input type="text" name="data_folder" class="form-control form-control-sm" value="{{ $server['data_folder'] }}" placeholder="{{ $server['instance_slug'] }}">
                                        </div>
                                        <div class="col-3">
                                            <label class="form-label mb-1 small">{{ __('messages.server.theme_color') }}</label>
                                            <input type="color" name="theme_color" class="form-control form-control-sm form-control-color w-100" value="{{ $server['theme_color'] ?: '#64748b' }}">
                                        </div>
                                        <div class="col-3">
                                            <label class="form-label mb-1 small">{{ __('messages.server.type') }}</label>
                                            <input type="text" name="type" class="form-control form-control-sm" value="{{ $server['type'] }}">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label mb-1 small">{{ __('messages.server.channel') }}</label>
                                            <select name="channel" class="form-select form-select-sm">
                                                <option value="both" {{ $channel === 'both' ? 'selected' : '' }}>{{ __('messages.server.channel_both') }}</option>
                                                <option value="stable" {{ $channel === 'stable' ? 'selected' : '' }}>{{ __('messages.server.channel_stable') }}</option>
                                                <option value="test" {{ $channel === 'test' ? 'selected' : '' }}>{{ __('messages.server.channel_test') }}</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label mb-1 small">{{ __('messages.server.allowed_roles') }}</label>
                                            <input type="text" name="allowed_roles" class="form-control form-control-sm" value="{{ $server['allowed_roles'] ?? '' }}" placeholder="{{ __('messages.server.allowed_roles_ph') }}">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label mb-1 small">{{ __('messages.server.test_roles') }}</label>
                                            <input type="text" name="test_roles" class="form-control form-control-sm" value="{{ $server['test_roles'] ?? '' }}" placeholder="Admin, Fondateur, Staff, Testeur">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label mb-1 small">{{ __('messages.server.test_ip') }}</label>
                                            <input type="text" name="test_ip" class="form-control form-control-sm" value="{{ $server['test_ip'] ?? '' }}" placeholder="{{ $server['address'] }}">
                                        </div>
                                        <div class="col-2">
                                            <label class="form-label mb-1 small">{{ __('messages.server.port') }}</label>
                                            <input type="text" name="test_port" class="form-control form-control-sm" value="{{ $server['test_port'] ?? '' }}" placeholder="{{ $server['port'] }}">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.test_folder') }}</label>
                                            <input type="text" name="test_data_folder" class="form-control form-control-sm" value="{{ $server['test_data_folder'] ?? '' }}" placeholder="{{ ($server['instance_slug'] ?: 'test') . '-test' }}">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.test_minecraft') }}</label>
                                            <input type="text" name="test_minecraft_version" class="form-control form-control-sm" value="{{ $server['test_minecraft_version'] ?? '' }}" placeholder="{{ __('messages.server.test_same') }}">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.test_loader') }}</label>
                                            <select name="test_loader_type" class="form-select form-select-sm">
                                                <option value="">{{ __('messages.server.test_same') }}</option>
                                                <option value="forge" {{ ($server['test_loader_type'] ?? '') === 'forge' ? 'selected' : '' }}>Forge</option>
                                                <option value="neoForge" {{ ($server['test_loader_type'] ?? '') === 'neoForge' ? 'selected' : '' }}>NeoForge</option>
                                                <option value="fabric" {{ ($server['test_loader_type'] ?? '') === 'fabric' ? 'selected' : '' }}>Fabric</option>
                                            </select>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label mb-1 small">{{ __('messages.server.test_build') }}</label>
                                            <input type="text" name="test_loader_build_version" class="form-control form-control-sm" value="{{ $server['test_loader_build_version'] ?? '' }}" placeholder="{{ __('messages.server.test_same') }}">
                                        </div>
                                        <div class="col-12"><hr class="my-1"><small class="text-primary fw-semibold">{{ __('messages.server.site_section') }}</small></div>
                                        <div class="col-12">
                                            <label class="form-label mb-1 small">{{ __('messages.server.description') }}</label>
                                            <input type="text" name="description" class="form-control form-control-sm" value="{{ $server['description'] ?? '' }}" placeholder="ex: Cobblemon · NeoForge 1.21.1">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label mb-1 small">{{ __('messages.server.site_url') }}</label>
                                            <input type="url" name="site_url" class="form-control form-control-sm" value="{{ $server['site_url'] ?? '' }}" placeholder="https://pokeland.fr">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label mb-1 small">{{ __('messages.server.azauth_url') }}</label>
                                            <input type="url" name="azauth_url" class="form-control form-control-sm" value="{{ $server['azauth_url'] ?? '' }}" placeholder="= Site web si vide">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label mb-1 small">{{ __('messages.server.news_url') }}</label>
                                            <input type="url" name="news_url" class="form-control form-control-sm" value="{{ $server['news_url'] ?? '' }}" placeholder="= Site web si vide">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label mb-1 small">{{ __('messages.server.map_url') }}</label>
                                            <input type="url" name="map_url" class="form-control form-control-sm" value="{{ $server['map_url'] ?? '' }}" placeholder="https://map.exemple.fr">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label mb-1 small">{{ __('messages.server.discord_url') }}</label>
                                            <input type="url" name="discord_url" class="form-control form-control-sm" value="{{ $server['discord_url'] ?? '' }}" placeholder="https://discord.gg/...">
                                        </div>
                                        <div class="col-6">
                                            <input type="hidden" name="allow_fallback_account" value="0">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="allow_fallback_account" value="1" id="fb-{{ $server['id'] }}" {{ !empty($server['allow_fallback_account']) ? 'checked' : '' }}>
                                                <label class="form-check-label small" for="fb-{{ $server['id'] }}">{{ __('messages.server.allow_fallback_account') }}</label>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <input type="hidden" name="geoventure_features" value="0">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="geoventure_features" value="1" id="gf-{{ $server['id'] }}" {{ !empty($server['geoventure_features']) ? 'checked' : '' }}>
                                                <label class="form-check-label small" for="gf-{{ $server['id'] }}">{{ __('messages.server.geoventure_features') }}</label>
                                            </div>
                                        </div>
                                        <div class="col-12 text-end">
                                            <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i>{{ __('messages.common.save') }}</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="alert alert-info small"><i class="bi bi-info-circle me-2"></i>{{ __('messages.server.default_info') }}</div>
        @endif

        {{-- Formulaire d'ajout manuel d'un serveur / nouvelle instance --}}
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="bi bi-plus-circle me-2"></i>{{ __('messages.server.add_title') }}</h5>
                <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#addServerForm">
                    <i class="bi bi-plus-lg"></i> {{ __('messages.server.add_btn') }}
                </button>
            </div>
            <div class="collapse" id="addServerForm">
                <div class="card-body">
                    <form action="{{ route('admin.server.add') }}" method="POST" enctype="multipart/form-data" data-loader-form>
                        @csrf
                        <input type="hidden" name="loader_activation" class="js-loader-act" value="1">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.name') }}</label>
                                <input type="text" name="server_name" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.address') }}</label>
                                <input type="text" name="server_ip" class="form-control" placeholder="play.exemple.fr" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ __('messages.server.port') }}</label>
                                <input type="text" name="server_port" class="form-control" value="25565" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ __('messages.server.type') }}</label>
                                <input type="text" name="type" class="form-control" value="minecraft">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ __('messages.server.icon') }}</label>
                                <input type="file" name="icon" class="form-control" accept="image/*">
                            </div>

                            {{-- Section multi-instance & loader --}}
                            <div class="col-12">
                                <hr class="my-2">
                                <h6 class="text-primary mb-1"><i class="bi bi-box-seam me-1"></i>{{ __('messages.server.instance_section') }}</h6>
                                <p class="text-muted small mb-2">{{ __('messages.server.instance_hint') }}</p>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">{{ __('messages.server.instance_slug') }}</label>
                                <input type="text" name="instance_slug" class="form-control" placeholder="pokeland">
                                <small class="text-muted">{{ __('messages.server.instance_slug_hint') }}</small>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">{{ __('messages.server.data_folder') }}</label>
                                <input type="text" name="data_folder" class="form-control" placeholder="{{ __('messages.server.data_folder_ph') }}">
                                <small class="text-muted">{{ __('messages.server.data_folder_hint') }}</small>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ __('messages.server.mc_version') }}</label>
                                <input type="text" name="minecraft_version" class="form-control js-mc-version" placeholder="1.21.1">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ __('messages.server.loader_type') }}</label>
                                <select name="loader_type" class="form-select js-loader-type">
                                    <option value="forge">Forge</option>
                                    <option value="neoForge">NeoForge</option>
                                    <option value="fabric">Fabric</option>
                                    <option value="vanilla">Vanilla</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ __('messages.server.loader_build') }}</label>
                                <div class="input-group">
                                    <input type="text" name="loader_build_version" class="form-control js-loader-build" list="builds-add" placeholder="21.1.268">
                                    <button type="button" class="btn btn-outline-secondary js-fetch-builds" title="Charger les builds officiels">
                                        <i class="bi bi-cloud-download"></i>
                                    </button>
                                </div>
                                <datalist id="builds-add"></datalist>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ __('messages.server.theme_color') }}</label>
                                <input type="color" name="theme_color" class="form-control form-control-color w-100" value="#4ade80">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Canal disponible</label>
                                <select name="channel" class="form-select">
                                    <option value="stable" selected>{{ __('messages.server.channel_stable') }}</option>
                                    <option value="both">{{ __('messages.server.channel_both') }}</option>
                                    <option value="test">{{ __('messages.server.channel_test') }}</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Grades Azuriom autorisés (Stable)</label>
                                <input type="text" name="allowed_roles" class="form-control" placeholder="Vide = tous les grades">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Grades Azuriom autorisés (Test)</label>
                                <input type="text" name="test_roles" class="form-control" placeholder="Admin, Fondateur, Staff, Chasseur de bugs">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">IP Serveur Test (optionnel)</label>
                                <input type="text" name="test_ip" class="form-control" placeholder="82.64.91.24">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Port Test</label>
                                <input type="text" name="test_port" class="form-control" placeholder="25566">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Dossier Modpack Test</label>
                                <input type="text" name="test_data_folder" class="form-control" placeholder="monserveur-test">
                            </div>
                            <div class="col-4">
                                <label class="form-label">{{ __('messages.server.test_minecraft') }}</label>
                                <input type="text" name="test_minecraft_version" class="form-control" placeholder="{{ __('messages.server.test_same') }}">
                            </div>
                            <div class="col-4">
                                <label class="form-label">{{ __('messages.server.test_loader') }}</label>
                                <select name="test_loader_type" class="form-select">
                                    <option value="">{{ __('messages.server.test_same') }}</option>
                                    <option value="forge">Forge</option>
                                    <option value="neoForge">NeoForge</option>
                                    <option value="fabric">Fabric</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label">{{ __('messages.server.test_build') }}</label>
                                <input type="text" name="test_loader_build_version" class="form-control" placeholder="{{ __('messages.server.test_same') }}">
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="init_folder" value="1" id="add-init-folder" checked>
                                    <label class="form-check-label small" for="add-init-folder">
                                        Créer automatiquement <code>data/&lt;dossier&gt;/mods</code> et l'isoler de la racine
                                    </label>
                                </div>
                            </div>

                            <div class="col-12">
                                <hr class="my-2">
                                <h6 class="text-primary mb-1"><i class="bi bi-globe me-1"></i>{{ __('messages.server.site_section') }}</h6>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.site_url') }}</label>
                                <input type="url" name="site_url" class="form-control" placeholder="https://pokeland.fr">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.azauth_url') }}</label>
                                <input type="url" name="azauth_url" class="form-control" placeholder="= Site web si vide">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.discord_url') }}</label>
                                <input type="url" name="discord_url" class="form-control" placeholder="https://discord.gg/...">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.news_url') }}</label>
                                <input type="url" name="news_url" class="form-control" placeholder="= Site web si vide">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.map_url') }}</label>
                                <input type="url" name="map_url" class="form-control" placeholder="https://map.exemple.fr">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('messages.server.description') }}</label>
                                <input type="text" name="description" class="form-control" placeholder="ex: Cobblemon · NeoForge 1.21.1">
                            </div>
                            <div class="col-md-6">
                                <input type="hidden" name="allow_fallback_account" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="allow_fallback_account" value="1" id="add-allow-fallback" checked>
                                    <label class="form-check-label small" for="add-allow-fallback">{{ __('messages.server.allow_fallback_account') }}</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <input type="hidden" name="geoventure_features" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="geoventure_features" value="1" id="add-geo-features">
                                    <label class="form-check-label small" for="add-geo-features">{{ __('messages.server.geoventure_features') }}</label>
                                </div>
                            </div>

                            <div class="col-12">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-check-lg"></i> {{ __('messages.server.add_save') }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.set-default-form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    if (!confirm(`{{ __('messages.server.confirm_default') }}`)) {
                        e.preventDefault();
                        return false;
                    }
                    const button = this.querySelector('button');
                    button.disabled = true;
                    button.innerHTML = '<i class="bi bi-hourglass-split"></i> {{ __('messages.server.processing') }}';
                });
            });

            // Synchronisation loader_type <-> loader_activation + chargement des builds officiels par instance
            document.querySelectorAll('form[data-loader-form]').forEach(form => {
                const typeSel = form.querySelector('.js-loader-type');
                const actInput = form.querySelector('.js-loader-act');
                const mcInput = form.querySelector('.js-mc-version');
                const buildInput = form.querySelector('.js-loader-build');
                const fetchBtn = form.querySelector('.js-fetch-builds');
                const datalist = buildInput ? document.getElementById(buildInput.getAttribute('list')) : null;
                if (!typeSel || !actInput || !buildInput) return;

                const syncType = () => {
                    const isVanilla = typeSel.value === 'vanilla';
                    actInput.value = isVanilla ? '0' : '1';
                    buildInput.disabled = isVanilla;
                    if (fetchBtn) fetchBtn.disabled = isVanilla;
                    if (isVanilla) buildInput.value = '';
                };
                typeSel.addEventListener('change', syncType);
                syncType();

                if (fetchBtn && datalist) {
                    fetchBtn.addEventListener('click', async () => {
                        const type = typeSel.value;
                        const mc = (mcInput?.value || '').trim();
                        if (type === 'vanilla') return;
                        fetchBtn.disabled = true;
                        const prevHtml = fetchBtn.innerHTML;
                        fetchBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                        try {
                            let url = '';
                            if (type === 'forge') {
                                url = `{{ route('admin.loader.builds') }}?mc_version=${encodeURIComponent(mc)}`;
                            } else if (type === 'neoForge') {
                                url = `{{ route('admin.loader.neoforge-builds') }}?mc_version=${encodeURIComponent(mc)}`;
                            } else if (type === 'fabric') {
                                url = `{{ route('admin.loader.fabric-versions') }}`;
                            }
                            const res = await fetch(url);
                            const data = await res.json();
                            const items = type === 'fabric'
                                ? (data.versions || []).map(v => v.version)
                                : (data.builds || []);
                            datalist.innerHTML = '';
                            items.forEach(v => {
                                const opt = document.createElement('option');
                                opt.value = v;
                                datalist.appendChild(opt);
                            });
                            if (items.length > 0 && !buildInput.value) {
                                buildInput.value = items[0];
                            }
                            buildInput.focus();
                        } catch (_) {
                            // Silencieux : l'admin peut toujours saisir le build manuellement.
                        } finally {
                            fetchBtn.innerHTML = prevHtml;
                            fetchBtn.disabled = typeSel.value === 'vanilla';
                        }
                    });
                }
            });
        });
    </script>
    @endpush
@endsection
