@extends('layouts.admin')

@section('title', __('messages.general.title'))
@section('page-title', __('messages.general.title'))
@section('page-desc', __('messages.pages.desc.general'))

@section('content')
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>{{ __('messages.common.errors_occurred') }}</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form action="{{ route('admin.general.update') }}" method="POST" style="max-width: 60rem">
        @csrf

        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-toggles"></i>
                <span>{{ __('messages.general.features') }}<span class="nexus-section-hint">{{ __('messages.pages.section.features_hint') }}</span></span>
            </summary>
            <div class="nexus-section-body">
                <div class="row row-cols-1 row-cols-md-2 g-3">
                    @php
                        $switches = [
                            // legacy : lus seulement par l'ancien launcher (Electron). Le launcher Rust vérifie toujours
                            // les fichiers, installe toujours son Java et n'a pas d'interrupteur des mods.
                            ['id' => 'mods_enabled', 'label' => __('messages.general.mods_enabled'), 'legacy' => true],
                            ['id' => 'file_verification', 'label' => __('messages.general.file_verification'), 'legacy' => true],
                            ['id' => 'embedded_java', 'label' => __('messages.general.embedded_java'), 'legacy' => true],
                            ['id' => 'email_verified', 'label' => __('messages.general.email_verified')],
                            ['id' => 'role_display', 'label' => __('messages.general.role_display')],
                            ['id' => 'money_display', 'label' => __('messages.general.money_display')],
                        ];
                    @endphp

                    @foreach ($switches as $switch)
                        <div class="col">
                            <div class="form-check form-switch">
                                <input type="hidden" name="{{ $switch['id'] }}" value="0">
                                <input type="checkbox"
                                       class="form-check-input"
                                       id="{{ $switch['id'] }}"
                                       name="{{ $switch['id'] }}"
                                       value="1"
                                       {{ old($switch['id'], $options->{$switch['id']}) ? 'checked' : '' }}>
                                <label class="form-check-label" for="{{ $switch['id'] }}">{{ $switch['label'] }}</label>
                                @if (!empty($switch['legacy']))
                                    <span class="nexus-badge ms-1" title="{{ __('messages.general.legacy_help') }}">{{ __('messages.general.legacy') }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </details>

        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-cpu"></i>
                <span>{{ __('messages.general.technical_settings') }}<span class="nexus-section-hint">{{ __('messages.pages.section.technical_hint') }}</span></span>
            </summary>
            <div class="nexus-section-body">
                <div class="mb-3">
                    <label for="game_folder_name" class="form-label">{{ __('messages.general.game_folder_name') }}</label>
                    <input type="text"
                           class="form-control"
                           id="game_folder_name"
                           name="game_folder_name"
                           placeholder="lenomdevotredossier"
                           value="{{ old('game_folder_name', $options->game_folder_name) }}">
                </div>

                <div class="row g-3">
                    <div class="col-6">
                        <label for="default_min_ram" class="form-label">{{ __('messages.general.min_ram') }}</label>
                        <input type="number"
                               class="form-control"
                               id="default_min_ram"
                               name="min_ram"
                               placeholder="2048"
                               min="512"
                               max="65536"
                               value="{{ old('min_ram', $options['min_ram'] ?? 2048) }}">
                    </div>

                    <div class="col-6">
                        <label for="default_max_ram" class="form-label">{{ __('messages.general.max_ram') }}</label>
                        <input type="number"
                               class="form-control"
                               id="default_max_ram"
                               name="max_ram"
                               placeholder="4096"
                               min="512"
                               max="65536"
                               value="{{ old('max_ram', $options['max_ram'] ?? 4096) }}">
                    </div>
                </div>
                <div class="form-text mt-2">{{ __('messages.general.ram_help') }}</div>
            </div>
        </details>

        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-plug"></i>
                <span>{{ __('messages.pages.section.integrations') }}<span class="nexus-section-hint">{{ __('messages.pages.section.integrations_hint') }}</span></span>
            </summary>
            <div class="nexus-section-body">
                <div class="mb-3">
                    <label for="map_url" class="form-label">{{ __('messages.general.map_url') }}</label>
                    <input type="url"
                           class="form-control"
                           id="map_url"
                           name="map_url"
                           placeholder="https://map.geoventure.fr"
                           value="{{ old('map_url', $options->map_url ?? '') }}">
                    <div class="form-text">{{ __('messages.general.map_url_help') }}</div>
                </div>

                <div>
                    <label for="discord_webhook_url" class="form-label">{{ __('messages.general.discord_webhook') }}</label>
                    <input type="url"
                           class="form-control"
                           id="discord_webhook_url"
                           name="discord_webhook_url"
                           placeholder="https://discord.com/api/webhooks/..."
                           value="{{ old('discord_webhook_url', $options->discord_webhook_url ?? '') }}">
                    <div class="form-text">{{ __('messages.general.discord_webhook_help') }}</div>
                </div>
            </div>
        </details>

        <div class="nexus-form-actions is-sticky">
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>{{ __('messages.common.update') }}</button>
        </div>
    </form>
@endsection
