@extends('layouts.admin')

@section('title', __('messages.mods.title'))
@section('page-title', __('messages.mods.title'))
@section('page-desc', 'Consultez les mods présents dans chaque instance et définissez ceux qui sont optionnels dans le launcher.')

@section('content')
@php
    $optionalFiles = $optionalMods
        ->filter(fn ($m) => empty($activeTarget['slug']) || empty($m->instance) || $m->instance === $activeTarget['slug'])
        ->pluck('file')
        ->toArray();
    $availableMods = collect($modsData)->reject(fn ($m) => in_array($m['file'], $optionalFiles, true));
@endphp
<div class="container-fluid p-0">
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
        </div>
    @endif

    {{-- Sélecteur multi-instance / canal --}}
    <div class="card mb-4">
        <div class="card-body py-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <div class="small text-body-secondary">
                    <i class="bi bi-folder2-open me-1"></i> Dossier modpack affiché : <code>{{ $activeTarget['folder'] }}</code>
                </div>
                <a href="{{ route('admin.file-manager') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-folder-plus me-1"></i>Gestionnaire de fichiers
                </a>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @foreach ($targets as $target)
                    @php $isActive = $target['key'] === $activeTarget['key']; @endphp
                    <a href="{{ route('admin.mods', ['instance' => $target['key']]) }}"
                       class="btn btn-sm {{ $isActive ? 'btn-primary' : 'btn-outline-secondary' }} d-inline-flex align-items-center gap-2">
                        <span class="rounded-circle d-inline-block" style="width:8px;height:8px;background:{{ $target['color'] }};"></span>
                        <span>{{ $target['label'] }}</span>
                        <span class="badge {{ $isActive ? 'bg-white text-primary' : 'bg-secondary-subtle text-body' }}">
                            {{ $target['count'] }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-6 mb-4">
            <div class="card mb-0">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <span><i class="bi bi-pencil-square me-1"></i> {{ __('messages.pages.section.edit_optional') }}</span>
                    <span class="nexus-badge is-primary">{{ __('messages.pages.section.optional_count', ['n' => $optionalMods->count()]) }}</span>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="optionalMods" class="form-label">{{ __('messages.mods.select_mod') }}</label>
                        <select id="optionalMods" name="selectedMod" class="form-select" onchange="handleSelectChange()">
                            <option value="">{{ __('messages.mods.select_placeholder') }}</option>
                            @foreach ($optionalMods as $mod)
                                <option value="{{ $mod->id }}" {{ old('selectedMod', $selectedModId) == $mod->id ? 'selected' : '' }}>
                                    {{ $mod->name }} [{{ $mod->instance ?: 'Toutes les instances' }}]
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div id="modDetails" class="{{ $selectedModId ? '' : 'd-none' }}">
                        <h3 class="nexus-section-title mt-4">{{ __('messages.mods.mod_details') }}</h3>

                        <form method="POST" action="{{ route('admin.mods.updateOptional') }}" enctype="multipart/form-data" id="modForm" onsubmit="return validateForm()">
                            @csrf
                            <input type="hidden" name="mod_id" id="mod_id" value="{{ $selectedModId ?? '' }}">

                            <div class="d-flex align-items-start gap-3 mb-3">
                                <img id="current_image" src="" alt="{{ __('messages.mods.current_image') }}" class="rounded d-none flex-shrink-0" style="height: 64px; width: 64px; object-fit: cover;">
                                <div class="flex-grow-1 min-w-0">
                                    <label class="form-label">{{ __('messages.mods.mod_file') }}</label>
                                    <input type="text" id="mod_file" class="form-control" readonly>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="optional_name">{{ __('messages.mods.mod_name') }}</label>
                                <input type="text" name="optional_name" id="optional_name" class="form-control">
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="optional_description">{{ __('messages.mods.description') }}</label>
                                <textarea name="optional_description" id="optional_description" class="form-control" rows="3"></textarea>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">{{ __('messages.mods.new_image') }}</label>
                                    <input type="file" name="optional_image" accept="image/jpeg,image/png,image/webp" class="form-control">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="optional_instance">{{ __('messages.mods.instance') }}</label>
                                    <select name="optional_instance" id="optional_instance" class="form-select">
                                        <option value="">{{ __('messages.mods.instance_all') }}</option>
                                        @foreach ($instances as $inst)
                                            <option value="{{ $inst['slug'] }}">{{ $inst['name'] }} ({{ $inst['slug'] }})</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">{{ __('messages.mods.instance_hint') }}</div>
                                </div>
                            </div>

                            <div class="form-check form-switch mb-4">
                                <input type="checkbox" name="optional_recommended" value="1" id="optional_recommended" class="form-check-input">
                                <label class="form-check-label" for="optional_recommended">{{ __('messages.mods.recommended') }}</label>
                            </div>

                            <div class="nexus-form-actions">
                                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>{{ __('messages.mods.modify') }}</button>
                                <button type="button" id="deleteBtn" class="btn btn-outline-danger ms-auto" onclick="deleteMod()"><i class="bi bi-trash me-1"></i>{{ __('messages.common.delete') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-6 mb-4">
            <div class="card mb-0">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <span><i class="bi bi-box me-1"></i> {{ $activeTarget['label'] }}</span>
                    <span class="nexus-badge">{{ $availableMods->count() }}</span>
                </div>
                <div class="card-body p-0">
                    @if (!$activeTarget['exists'])
                        <div class="p-3">
                            <div class="alert alert-warning small mb-0">
                                <i class="bi bi-folder-x me-1"></i>
                                Le dossier <code>{{ $activeTarget['folder'] }}</code> n'existe pas encore.
                                <a href="{{ route('admin.server') }}" class="alert-link">Initialisez-le depuis la page Serveurs</a>
                                ou créez-le dans le Gestionnaire de fichiers.
                            </div>
                        </div>
                    @elseif ($availableMods->isEmpty())
                        <p class="text-body-secondary p-3 mb-0">{{ __('messages.pages.section.no_available') }}</p>
                    @else
                        <p class="small text-body-secondary px-3 pt-3 mb-2">{{ __('messages.pages.section.available_hint') }}</p>
                        <ul class="list-group list-group-flush">
                            @foreach ($availableMods as $mod)
                                <li class="list-group-item bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2 px-3">
                                    <div class="me-auto min-w-0 text-break">
                                        <div class="fw-semibold">{{ $mod['name'] }}</div>
                                        @if (!empty($mod['size']))
                                            <small class="text-body-secondary">{{ number_format($mod['size'] / 1048576, 2, ',', ' ') }} Mo</small>
                                        @endif
                                    </div>
                                    <form method="POST" action="{{ route('admin.mods.addOptional') }}" enctype="multipart/form-data" class="d-flex align-items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="file" value="{{ $mod['file'] }}">
                                        <input type="hidden" name="name" value="{{ $mod['name'] }}">
                                        <input type="hidden" name="description" value="{{ $mod['description'] }}">
                                        <input type="hidden" name="icon" value="{{ $mod['icon'] }}">
                                        @if($instances->isNotEmpty())
                                            <select name="instance" class="form-select form-select-sm" style="width:auto;" title="{{ __('messages.mods.instance') }}">
                                                <option value="">{{ __('messages.mods.instance_all') }}</option>
                                                @foreach ($instances as $inst)
                                                    <option value="{{ $inst['slug'] }}" {{ $activeTarget['slug'] === $inst['slug'] ? 'selected' : '' }}>
                                                        {{ $inst['slug'] }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <button type="submit" class="btn btn-outline-primary btn-sm" title="{{ __('messages.mods.add_optional') }}">
                                            <i class="bi bi-plus-lg me-1"></i>{{ __('messages.common.add') }}
                                        </button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const optionalModsSelect = document.getElementById('optionalMods');
    const modDetails = document.getElementById('modDetails');
    const modIdInput = document.getElementById('mod_id');
    const fileInput = document.getElementById('mod_file');
    const nameInput = document.getElementById('optional_name');
    const descriptionInput = document.getElementById('optional_description');
    const currentImage = document.getElementById('current_image');
    const recommendedCheckbox = document.getElementById('optional_recommended');
    const instanceSelect = document.getElementById('optional_instance');

    function handleSelectChange() {
        const selectedModId = optionalModsSelect.value;

        if (selectedModId) {
            fetch(`/admin/mods/${selectedModId}`)
                .then(response => response.json())
                .then(data => {
                    modIdInput.value = data.id;
                    fileInput.value = data.file;
                    nameInput.value = data.name;
                    descriptionInput.value = data.description || '';
                    if (data.icon) {
                        currentImage.src = '/storage/' + data.icon;
                        currentImage.classList.remove('d-none');
                    } else {
                        currentImage.src = '';
                        currentImage.classList.add('d-none');
                    }
                    recommendedCheckbox.checked = !!data.recommended;
                    if (instanceSelect) instanceSelect.value = data.instance || '';

                    modDetails.classList.remove('d-none');
                })
                .catch(error => console.error('{{ __('messages.common.error') }}:', error));
        } else {
            modIdInput.value = '';
            fileInput.value = '';
            nameInput.value = '';
            descriptionInput.value = '';
            currentImage.src = '';
            currentImage.classList.add('d-none');
            recommendedCheckbox.checked = false;
            if (instanceSelect) instanceSelect.value = '';
            modDetails.classList.add('d-none');
        }
    }

    function validateForm() {
        if (!optionalModsSelect.value) {
            Swal.fire('{{ __('messages.common.error') }}', '{{ __('messages.mods.error_select_edit') }}', 'error');
            return false;
        }
        return true;
    }

    function deleteMod() {
        const selectedModId = optionalModsSelect.value;
        if (!selectedModId) {
            Swal.fire('{{ __('messages.common.error') }}', '{{ __('messages.mods.error_select_delete') }}', 'error');
            return;
        }

        Swal.fire({
            title: '{{ __('messages.mods.confirm_delete') }}',
            text: "{{ __('messages.mods.delete_warning') }}",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: '{{ __('messages.mods.yes_delete') }}',
            cancelButtonText: '{{ __('messages.common.cancel') }}'
        }).then((result) => {
            if (result.isConfirmed) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = `/admin/mods/delete/${selectedModId}`;

                const csrfInput = document.createElement('input');
                csrfInput.type = 'hidden';
                csrfInput.name = '_token';
                csrfInput.value = '{{ csrf_token() }}';

                form.appendChild(csrfInput);
                document.body.appendChild(form);
                form.submit();
            }
        });
    }
</script>
@endsection
