@extends('layouts.admin')

@section('title', __('messages.loader.title'))
@section('page-title', __('messages.loader.title'))
@section('page-desc', 'Configurez la version de Minecraft et le système de lancement (Forge, NeoForge, Fabric ou Vanilla) pour chaque instance du launcher.')

@section('content')
    @php
        $effectiveType = ($row->loader_activation ?? true)
            ? ($row->loader_type ?: 'forge')
            : 'vanilla';
        $currentBuild = old('loader_build_version', $row->loader_build_version ?: ($row->loader_forge_version ?? ''));
    @endphp
    <div class="container-fluid p-0">
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Sélecteur multi-instance --}}
        <div class="card mb-4">
            <div class="card-body py-3">
                <div class="small text-body-secondary mb-2">
                    <i class="bi bi-hdd-stack me-1"></i> Choisissez l'instance à configurer :
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($servers as $srv)
                        @php
                            $sKey = $srv->instance_slug ?: (string) $srv->server_id;
                            $isSelected = $selectedKey === $sKey;
                            $sMc = $srv->minecraft_version ?: ($globalRow->minecraft_version ?? '?');
                            $sLoader = $srv->loader_activation === false
                                ? 'Vanilla'
                                : ($srv->loader_type === 'neoForge' ? 'NeoForge' : ucfirst($srv->loader_type ?: 'forge'));
                        @endphp
                        <a href="{{ route('admin.loader', ['instance' => $sKey]) }}"
                           class="btn btn-sm {{ $isSelected ? 'btn-primary' : 'btn-outline-secondary' }} d-inline-flex align-items-center gap-2">
                            <span class="rounded-circle d-inline-block" style="width:8px;height:8px;background:{{ $srv->theme_color ?: '#64748b' }};"></span>
                            <span>{{ $srv->server_name }}</span>
                            <span class="badge {{ $isSelected ? 'bg-white text-primary' : 'bg-secondary-subtle text-body' }}">
                                {{ $sMc }} · {{ $sLoader }}
                            </span>
                            @if ($srv->is_default)
                                <i class="bi bi-star-fill text-warning" title="Instance par défaut"></i>
                            @endif
                        </a>
                    @endforeach

                    <a href="{{ route('admin.loader', ['instance' => 'global']) }}"
                       class="btn btn-sm {{ $selectedKey === 'global' ? 'btn-dark' : 'btn-outline-secondary' }} d-inline-flex align-items-center gap-2 ms-auto">
                        <i class="bi bi-globe2"></i>
                        <span>Repli global</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="card" style="max-width: 52rem">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <i class="bi bi-cloud-arrow-down me-1"></i>
                    @if ($selectedServer)
                        Loader de <strong>{{ $selectedServer->server_name }}</strong>
                        <code class="ms-1 small">{{ $selectedServer->instance_slug ?: $selectedServer->server_id }}</code>
                        <div class="small fw-normal text-body-secondary">
                            Utilisé par le launcher lorsque le joueur sélectionne cette instance.
                            @if ($selectedServer->is_default)
                                (Synchronisé automatiquement avec le repli global.)
                            @endif
                        </div>
                    @else
                        Configuration globale par défaut (repli)
                        <div class="small fw-normal text-body-secondary">
                            Utilisée uniquement si une instance n'a pas de version Minecraft ou de loader propre.
                        </div>
                    @endif
                </div>
                @if ($selectedServer)
                    <div class="d-flex gap-2">
                        <a href="{{ route('admin.mods', ['instance' => $selectedKey]) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-box me-1"></i>Mods
                        </a>
                        <a href="{{ route('admin.server') }}#inst-{{ $selectedKey }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-hdd-network me-1"></i>Fiche serveur
                        </a>
                    </div>
                @endif
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.loader.update') }}" id="loaderForm">
                    @csrf
                    <input type="hidden" name="target" value="{{ $selectedKey }}">
                    <input type="hidden" name="loader_activation" id="loader-activation" value="{{ $effectiveType === 'vanilla' ? '0' : '1' }}">

                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label for="minecraft_version" class="form-label">{{ __('messages.loader.minecraft_version') }}</label>
                            <input type="text" class="form-control" id="minecraft_version" name="minecraft_version"
                                   placeholder="ex: 1.20.1, 1.21.1, 26.3"
                                   value="{{ old('minecraft_version', $row->minecraft_version ?? '') }}" required>
                            <div class="form-text">Version exacte de Minecraft (ex. <code>1.20.1</code>, <code>1.21.1</code>).</div>
                        </div>
                        <div class="col-md-7">
                            <label for="loader-type" class="form-label">{{ __('messages.loader.loader_type') }}</label>
                            <select class="form-select" id="loader-type" name="loader_type">
                                <option value="forge" {{ $effectiveType === 'forge' ? 'selected' : '' }}>Forge (ex. Geoventure 1.20.1)</option>
                                <option value="neoForge" {{ $effectiveType === 'neoForge' ? 'selected' : '' }}>NeoForge (ex. Pokéland / Cobblemon 1.21.1)</option>
                                <option value="fabric" {{ $effectiveType === 'fabric' ? 'selected' : '' }}>Fabric</option>
                                <option value="vanilla" {{ $effectiveType === 'vanilla' ? 'selected' : '' }}>Vanilla (aucun loader)</option>
                            </select>
                            <div class="form-text">Tous ces systèmes sont pris en charge nativement par le launcher Rust.</div>
                        </div>
                    </div>

                    <div class="mb-4" id="build-version-block">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="loader-build-version" class="form-label mb-0">{{ __('messages.loader.build_version') }}</label>
                            <div class="d-flex align-items-center gap-2">
                                <span id="build-status" class="small text-body-secondary"></span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="toggle-manual-build">
                                    Saisie manuelle
                                </button>
                            </div>
                        </div>
                        <select class="form-select" id="loader-build-version" name="loader_forge_version"></select>
                        <input type="text" class="form-control d-none" id="loader-build-version-input"
                               name="loader_build_version"
                               placeholder="ex: 1.20.1-47.4.23 ou 21.1.268"
                               value="{{ $currentBuild }}">
                        <div class="form-text" id="build-hint">
                            Liste chargée automatiquement depuis les dépôts officiels selon la version de Minecraft.
                        </div>
                    </div>

                    <div class="alert alert-light border small d-none mb-4" id="vanilla-notice">
                        <i class="bi bi-check2-circle text-success me-1"></i>
                        Mode <strong>Vanilla</strong> : le launcher téléchargera uniquement Minecraft et le Java adapté, sans loader ni patch.
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i>{{ __('messages.common.save') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const loaderType = document.getElementById('loader-type');
            const loaderAct = document.getElementById('loader-activation');
            const mcVersion = document.getElementById('minecraft_version');
            const buildBlock = document.getElementById('build-version-block');
            const vanillaNotice = document.getElementById('vanilla-notice');
            const buildSelect = document.getElementById('loader-build-version');
            const buildInput = document.getElementById('loader-build-version-input');
            const buildStatus = document.getElementById('build-status');
            const toggleManualBtn = document.getElementById('toggle-manual-build');
            let savedBuild = @json($currentBuild);
            let manualMode = false;
            let debounceTimer = null;

            function setMode(isManual) {
                manualMode = isManual;
                buildSelect.classList.toggle('d-none', isManual);
                buildInput.classList.toggle('d-none', !isManual);
                toggleManualBtn.textContent = isManual ? 'Choisir dans la liste' : 'Saisie manuelle';
            }

            function populateBuilds(items, emptyMessage) {
                buildSelect.innerHTML = '';
                const list = Array.isArray(items) ? items : [];
                if (list.length === 0) {
                    buildStatus.textContent = emptyMessage || 'Aucun build trouvé — saisie manuelle activée';
                    setMode(true);
                    return;
                }
                const targetVal = buildInput.value || savedBuild;
                let matched = false;
                list.forEach(item => {
                    const val = typeof item === 'string' ? item : item.value;
                    const label = typeof item === 'string' ? item : item.label;
                    const opt = document.createElement('option');
                    opt.value = val;
                    opt.text = label;
                    if (val === targetVal) {
                        opt.selected = true;
                        matched = true;
                    }
                    buildSelect.appendChild(opt);
                });
                if (targetVal && !matched) {
                    const currentOpt = document.createElement('option');
                    currentOpt.value = targetVal;
                    currentOpt.text = `${targetVal} (actuel)`;
                    currentOpt.selected = true;
                    buildSelect.insertBefore(currentOpt, buildSelect.firstChild);
                }
                buildStatus.textContent = `${list.length} builds disponibles`;
                setMode(false);
                syncBuild();
            }

            function syncBuild() {
                if (!manualMode && !buildSelect.classList.contains('d-none')) {
                    buildInput.value = buildSelect.value;
                    savedBuild = buildSelect.value;
                }
            }

            async function refreshBuilds() {
                const type = loaderType.value;
                const mc = mcVersion.value.trim();

                if (type === 'vanilla') {
                    loaderAct.value = '0';
                    buildBlock.classList.add('d-none');
                    vanillaNotice.classList.remove('d-none');
                    return;
                }

                loaderAct.value = '1';
                buildBlock.classList.remove('d-none');
                vanillaNotice.classList.add('d-none');
                buildStatus.textContent = 'Chargement des builds…';

                try {
                    if (type === 'forge') {
                        if (!/^\d+\.\d+(\.\d+)?$/.test(mc)) {
                            buildStatus.textContent = 'Saisissez une version MC valide (ex. 1.20.1)';
                            setMode(true);
                            return;
                        }
                        const res = await fetch(`{{ route('admin.loader.builds') }}?mc_version=${encodeURIComponent(mc)}`);
                        const data = await res.json();
                        populateBuilds(data.builds || [], `Aucun build Forge trouvé pour ${mc}`);
                    } else if (type === 'neoForge') {
                        const url = /^\d+\.\d+(\.\d+)?$/.test(mc)
                            ? `{{ route('admin.loader.neoforge-builds') }}?mc_version=${encodeURIComponent(mc)}`
                            : `{{ route('admin.loader.neoforge-builds') }}`;
                        const res = await fetch(url);
                        const data = await res.json();
                        populateBuilds(data.builds || [], `Aucun build NeoForge trouvé pour ${mc}`);
                    } else if (type === 'fabric') {
                        const res = await fetch(`{{ route('admin.loader.fabric-versions') }}`);
                        const data = await res.json();
                        const items = (data.versions || []).map(v => ({
                            value: v.version,
                            label: v.stable ? `${v.version} (stable)` : v.version,
                        }));
                        populateBuilds(items, 'Aucune version Fabric trouvée');
                    }
                } catch (err) {
                    buildStatus.textContent = 'Impossible de charger les builds — saisie manuelle activée';
                    setMode(true);
                }
            }

            toggleManualBtn.addEventListener('click', () => setMode(!manualMode));
            buildSelect.addEventListener('change', syncBuild);
            buildInput.addEventListener('input', () => { savedBuild = buildInput.value; });
            loaderType.addEventListener('change', refreshBuilds);
            mcVersion.addEventListener('input', () => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    if (loaderType.value === 'forge' || loaderType.value === 'neoForge') {
                        refreshBuilds();
                    }
                }, 350);
            });

            document.getElementById('loaderForm').addEventListener('submit', () => {
                if (loaderType.value === 'vanilla') {
                    loaderAct.value = '0';
                    buildInput.value = '';
                } else {
                    loaderAct.value = '1';
                    syncBuild();
                }
            });

            refreshBuilds();
        });
    </script>
@endsection
