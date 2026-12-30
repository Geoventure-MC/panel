@extends('layouts.admin')

@section('title', __('messages.ignore.title'))

@section('content')
<div class="container-fluid px-4 py-3">

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
        </div>
    @endif

    <h2 class="mb-2">{{ __('messages.ignore.explorer_header') }}</h2>
    <p class="text-muted">{{ __('messages.ignore.explorer_help') }}</p>
    <div class="card shadow-sm border-0 mb-5">
        <div class="card-body">
            @if(count($explorer['roots']) > 1)
                <form method="GET" action="{{ route('admin.ignore') }}" class="mb-3" style="max-width: 24rem">
                    <label for="racine" class="form-label fw-semibold">{{ __('messages.ignore.explorer_root') }}</label>
                    <select name="racine" id="racine" class="form-select" onchange="this.form.submit()">
                        @foreach($explorer['roots'] as $root)
                            <option value="{{ $root }}" @selected($root === $explorer['root'])>data/{{ $root }}</option>
                        @endforeach
                    </select>
                </form>
            @endif

            @if($explorer['dir'] !== '')
                @php $parent = str_contains($explorer['dir'], '/') ? \Illuminate\Support\Str::beforeLast($explorer['dir'], '/') : ''; @endphp
                <p class="mb-2">
                    <a href="{{ route('admin.ignore', array_filter(['racine' => $explorer['root'], 'dossier' => $parent])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-up"></i></a>
                    <code class="ms-2">{{ $explorer['dir'] }}</code>
                </p>
            @endif

            @if(empty($explorer['paths']))
                <p class="text-muted mb-0">{{ __('messages.ignore.explorer_empty') }}</p>
            @else
                <form action="{{ route('admin.ignore.sync') }}" method="POST">
                    @csrf
                    <input type="hidden" name="racine" value="{{ $explorer['root'] }}">
                    <input type="hidden" name="dossier" value="{{ $explorer['dir'] }}">
                    <ul class="list-group mb-3" style="max-height: 24rem; overflow: auto">
                        @foreach($explorer['paths'] as $i => $path)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div class="form-check text-break">
                                    <input type="hidden" name="listed[]" value="{{ $path }}">
                                    <input class="form-check-input" type="checkbox" name="checked[]" value="{{ $path }}" id="dir-{{ $i }}" @checked(in_array($path, $explorer['checked'], true))>
                                    <label class="form-check-label" for="dir-{{ $i }}">{{ basename($path) }}</label>
                                </div>
                                <a href="{{ route('admin.ignore', array_filter(['racine' => $explorer['root'], 'dossier' => $path])) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.ignore.explorer_open') }}"><i class="bi bi-folder2-open"></i></a>
                            </li>
                        @endforeach
                    </ul>
                    @if($explorer['hidden'] > 0)
                        <p class="text-muted small">{{ __('messages.ignore.explorer_hidden', ['count' => $explorer['hidden']]) }}</p>
                    @endif
                    <button type="submit" class="btn btn-primary">{{ __('messages.common.save') }}</button>
                </form>
            @endif
        </div>
    </div>

    <h2 class="mb-4">{{ __('messages.ignore.add_header') }}</h2>
    <div class="card shadow-sm border-0 mb-5">
        <div class="card-body">
            <form action="{{ route('admin.ignore.store') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label for="ignored_folders" class="form-label fw-semibold">{{ __('messages.ignore.paths_label') }} <span class="text-muted">{{ __('messages.ignore.paths_hint') }}</span></label>
                    <input type="text" class="form-control" id="ignored_folders" name="ignored_folders" placeholder="{{ __('messages.ignore.paths_placeholder') }}">
                </div>
                <button type="submit" class="btn btn-primary">{{ __('messages.common.save') }}</button>
            </form>
        </div>
    </div>

    <h2 class="mb-3">{{ __('messages.ignore.current_header') }}</h2>
    <div class="card shadow-sm border-0">
        <div class="card-body">
            @if($folders->isEmpty())
                <p class="text-muted">{{ __('messages.ignore.none_ignored') }}</p>
            @else
                <ul class="list-group">
                    @foreach($folders as $folder)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span class="text-break">{{ $folder->folder_name }}</span>
                            <form action="{{ route('admin.ignore.destroyFolder', $folder->id) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('messages.common.delete') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

</div>
@endsection
