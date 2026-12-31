@extends('layouts.admin')

@section('title', __('messages.studio.name'))
@section('page-title', __('messages.studio.name'))
@section('page-desc', __('messages.studio.desc'))

@section('page-actions')
    <span id="studio-dirty" class="nexus-badge has-dot" role="status"></span>
    <button type="button" id="studio-save" class="btn btn-outline-primary studio-server"><i class="bi bi-save me-1"></i>{{ __('messages.studio.save') }}</button>
    <button type="button" id="studio-test" class="btn btn-outline-primary studio-server"><i class="bi bi-send me-1"></i>{{ __('messages.studio.try') }}</button>
    <button type="button" id="studio-publish" class="btn btn-primary studio-server"><i class="bi bi-broadcast me-1"></i>{{ __('messages.studio.publish') }}</button>
@endsection

@php
    $version = @filemtime(public_path('launcher-preview/ui-layout.js')) ?: config('app.version');
    $palette = fn ($name, $accent, $gold, $bg, $panel, $text, $muted) => ['name' => $name, 'colors' => compact('accent', 'gold', 'bg', 'panel', 'text', 'muted')];
    $studio = [
        'layout' => $layout,
        'versions' => $versions,
        'csrf' => csrf_token(),
        't' => __('messages.studio.js') + ['problems' => __('messages.studio.problems')],
        'icons' => ['arrow-path', 'banknotes', 'beaker', 'bell', 'bolt', 'book-open', 'building-library', 'calendar-days', 'camera', 'chat-bubble-left-right', 'check-badge', 'clock', 'cube', 'document-text', 'fire', 'flag', 'gift', 'globe-alt', 'globe-europe-africa', 'heart', 'information-circle', 'light-bulb', 'link', 'map', 'map-pin', 'megaphone', 'newspaper', 'photo', 'play-circle', 'puzzle-piece', 'question-mark-circle', 'rocket-launch', 'scale', 'shield-check', 'shopping-cart', 'sparkles', 'star', 'ticket', 'trophy', 'user-group', 'wrench-screwdriver'],
        'presets' => [
            ['name' => __('messages.studio.original'), 'colors' => null],
            $palette(__('messages.studio.palettes.ocean'), '#38bdf8', '#d9c58b', '#07141f', '#0e2233', '#eef6fb', '#93aec2'),
            $palette(__('messages.studio.palettes.foret'), '#86d36b', '#d6b26e', '#0d1710', '#16241a', '#f0f4ea', '#9fb3a0'),
            $palette(__('messages.studio.palettes.volcan'), '#ff8a4c', '#e8b45f', '#180f0d', '#271815', '#f8eee8', '#c0a398'),
            $palette(__('messages.studio.palettes.glace'), '#8bd3ff', '#cfd8e6', '#0d1420', '#182234', '#f2f6fc', '#a3b1c6'),
            $palette(__('messages.studio.palettes.nuit'), '#b794f6', '#d9b8ff', '#110d1c', '#1c162d', '#f3effb', '#aca2c4'),
        ],
        'urls' => [
            'save' => route('admin.ui-studio.save', [], false),
            'publish' => route('admin.ui-studio.publish', [], false),
            'reset' => route('admin.ui-studio.reset', [], false),
            'image' => route('admin.ui-studio.image', [], false),
            'version' => route('admin.ui-studio.version', ['id' => 0], false),
            'preview' => "/launcher-preview/index.html?v=$version",
        ],
    ];
@endphp

@section('content')
<style>
    .studio { display: grid; grid-template-columns: minmax(330px, 400px) minmax(0, 1fr); gap: 1.25rem; align-items: start; }
    .studio-panel { background: var(--bs-secondary-bg); border-radius: var(--nx-radius); box-shadow: var(--nx-shadow); display: flex; flex-direction: column; max-height: calc(100vh - 190px); min-height: 420px; }
    #studio-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: .6rem; border-bottom: 1px solid var(--nx-hairline); }
    #studio-tabs button { border: 0; background: none; color: var(--bs-body-color); padding: .35rem .6rem; border-radius: .5rem; font-size: .88rem; font-weight: 500; }
    #studio-tabs button.active { background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); }
    #studio-controls { padding: 1rem; overflow-y: auto; }
    .studio-title { font-size: .92rem; font-weight: 600; margin: 0 0 .5rem; }
    .studio-list { list-style: none; margin: 0; padding: 0; min-height: 36px; border: 1px dashed var(--bs-border-color); border-radius: .5rem; }
    .studio-row { border-bottom: 1px solid var(--nx-hairline); padding: .3rem .4rem; }
    .studio-row:last-child { border-bottom: 0; }
    .studio-row.is-on { background: var(--bs-primary-bg-subtle); }
    .studio-row.is-hidden .studio-row-name { opacity: .5; text-decoration: line-through; }
    .studio-row-head { display: flex; align-items: center; gap: .25rem; cursor: grab; }
    .studio-row-name { flex: 1; min-width: 0; text-align: left; border: 0; background: none; color: inherit; padding: .25rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .studio-row .btn-sm { padding: .15rem .4rem; }
    .studio-form { padding: .75rem .4rem .25rem; }
    .studio-color { display: flex; align-items: center; gap: .5rem; margin-bottom: .4rem; }
    .studio-color label { flex: 1; }
    .studio-presets { display: grid; grid-template-columns: repeat(2, 1fr); gap: .4rem; }
    .studio-presets button { display: flex; align-items: center; gap: .5rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; background: none; color: inherit; padding: .4rem .5rem; font-size: .85rem; }
    .studio-swatches { display: inline-flex; border-radius: 4px; overflow: hidden; }
    .studio-swatches span { width: 11px; height: 18px; }
    .studio-icons { display: flex; flex-wrap: wrap; gap: .2rem; }
    .studio-icons button { width: 32px; height: 32px; display: grid; place-items: center; border: 1px solid transparent; border-radius: .4rem; background: none; color: inherit; }
    .studio-icons button.is-on { border-color: var(--bs-primary); background: var(--bs-primary-bg-subtle); }
    .studio-icons svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
    .studio-add { display: flex; flex-wrap: wrap; gap: .35rem; margin-bottom: 1rem; }
    .studio-page, .studio-version { border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .7rem; margin-bottom: .75rem; }
    .studio-version { display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
    .studio-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .6rem; }
    #studio-pages { display: flex; flex-wrap: wrap; gap: .35rem; margin-right: auto; }
    #studio-size { width: auto; }
    #studio-stage { position: relative; overflow: hidden; border-radius: var(--nx-radius); background: #0c1320; box-shadow: var(--nx-shadow); }
    #studio-frame { border: 0; transform-origin: 0 0; display: block; }
    #studio-wait { position: absolute; inset: 0; display: grid; place-items: center; color: #f3efe6; }
    #studio-wait[hidden] { display: none; }
    @media (max-width: 1100px) { .studio { grid-template-columns: minmax(0, 1fr); } .studio-view { order: -1; } .studio-panel { max-height: none; } }
</style>

<div id="studio-note" role="alert" hidden></div>
<div id="studio-problems" class="alert alert-warning py-2" role="alert" hidden></div>

<div class="studio">
    <div class="studio-panel">
        <div id="studio-tabs" role="tablist">
            @foreach(['theme', 'home', 'nav', 'texts', 'pages', 'versions'] as $name)
                <button type="button" role="tab" data-tab="{{ $name }}">{{ __("messages.studio.tabs.$name") }}</button>
            @endforeach
        </div>
        <div id="studio-controls"></div>
    </div>
    <div class="studio-view">
        <div class="studio-bar">
            <div id="studio-pages"></div>
            <button type="button" id="studio-undo" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.studio.undo') }}" aria-label="{{ __('messages.studio.undo') }}"><i class="bi bi-arrow-90deg-left"></i></button>
            <button type="button" id="studio-redo" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.studio.redo') }}" aria-label="{{ __('messages.studio.redo') }}"><i class="bi bi-arrow-90deg-right"></i></button>
            <select id="studio-size" class="form-select form-select-sm" aria-label="{{ __('messages.studio.size') }}">
                <option value="1280x760">1280 × 760</option>
                <option value="1600x900">1600 × 900</option>
                <option value="1000x640">1000 × 640</option>
            </select>
        </div>
        <div id="studio-stage">
            <iframe id="studio-frame" title="{{ __('messages.studio.preview') }}"></iframe>
            <div id="studio-wait">{{ __('messages.studio.wait') }}</div>
        </div>
        <p class="form-text">{{ __('messages.studio.preview_hint') }}</p>
    </div>
</div>
@endsection

@push('scripts')
<script>window.STUDIO = @json($studio, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);</script>
<script src="/launcher-preview/icons.js?v={{ $version }}"></script>
<script src="/launcher-preview/ui-layout.js?v={{ $version }}"></script>
<script src="{{ asset('assets/js/ui-studio.js') }}?v={{ @filemtime(public_path('assets/js/ui-studio.js')) ?: config('app.version') }}"></script>
@endpush
