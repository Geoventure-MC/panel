@extends('layouts.admin')

@section('title', __('messages.ui.title'))
@section('page-title', __('messages.ui.header'))
@section('page-desc', __('messages.pages.desc.ui'))

@section('content')
<div class="container-fluid p-0">

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
        </div>
    @endif

    <form action="{{ route('admin.ui.update') }}" method="POST" style="max-width: 60rem">
        @csrf

        {{-- Alerte --}}
        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-exclamation-diamond"></i>
                <span>{{ __('messages.ui.alert_section') }}</span>
                <span class="nexus-badge has-dot {{ $uiOptions->alert_activation ? 'is-success' : '' }} ms-auto me-2">{{ $uiOptions->alert_activation ? __('messages.common.enabled') : __('messages.common.disabled') }}</span>
            </summary>
            <div class="nexus-section-body">
                <div class="d-flex flex-wrap gap-4 mb-3">
                    <div class="form-check form-switch">
                        <input type="hidden" name="alert_activation" value="0">
                        <input type="checkbox" id="alert_activation" name="alert_activation" class="form-check-input" value="1" {{ $uiOptions->alert_activation ? 'checked' : '' }}>
                        <label for="alert_activation" class="form-check-label">{{ __('messages.ui.alert_enable') }}</label>
                    </div>

                    <div class="form-check form-switch">
                        <input type="hidden" name="alert_scroll" value="0">
                        <input type="checkbox" id="alert_scroll" name="alert_scroll" class="form-check-input" value="1" {{ $uiOptions->alert_scroll ? 'checked' : '' }}>
                        <label for="alert_scroll" class="form-check-label">{{ __('messages.ui.alert_scroll') }}</label>
                    </div>
                </div>

                <div>
                    <label for="alert_msg" class="form-label">{{ __('messages.ui.alert_content') }}</label>
                    <input type="text" class="form-control" id="alert_msg" name="alert_msg" value="{{ $uiOptions->alert_msg }}" required>
                </div>
            </div>
        </details>

        {{-- Vidéo --}}
        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-play-btn"></i>
                <span>{{ __('messages.ui.video_section') }}</span>
                <span class="nexus-badge has-dot {{ $uiOptions->video_activation ? 'is-success' : '' }} ms-auto me-2">{{ $uiOptions->video_activation ? __('messages.common.enabled') : __('messages.common.disabled') }}</span>
            </summary>
            <div class="nexus-section-body">
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="video_activation" value="0">
                    <input type="checkbox" id="video_activation" name="video_activation" class="form-check-input" value="1" {{ $uiOptions->video_activation ? 'checked' : '' }}>
                    <label for="video_activation" class="form-check-label">{{ __('messages.ui.video_enable') }}</label>
                </div>

                <div>
                    <label for="video_url" class="form-label">{{ __('messages.ui.video_url') }}</label>
                    <input type="url" class="form-control" id="video_url" name="video_url" value="{{ $uiOptions->video_url }}" required>
                </div>
            </div>
        </details>

        {{-- Splash --}}
        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-chat-quote"></i>
                <span>{{ __('messages.ui.splash_section') }}</span>
            </summary>
            <div class="nexus-section-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="splash" class="form-label">{{ __('messages.ui.splash_msg') }}</label>
                        <input type="text" class="form-control" id="splash" name="splash" value="{{ $uiOptions->splash }}" required>
                    </div>

                    <div class="col-md-4">
                        <label for="splash_author" class="form-label">{{ __('messages.ui.splash_author') }}</label>
                        <input type="text" class="form-control" id="splash_author" name="splash_author" value="{{ $uiOptions->splash_author }}" required>
                    </div>
                </div>
            </div>
        </details>

        {{-- Couleur --}}
        <details class="nexus-section" open>
            <summary>
                <i class="bi bi-palette"></i>
                <span>{{ ucfirst(__('messages.ui.color')) }}</span>
            </summary>
            <div class="nexus-section-body">
                <label for="accent_color" class="form-label">{{ ucfirst(__('messages.ui.accent_color')) }}</label>
                <input type="color" class="form-control form-control-color" id="accent_color" name="accent_color" value="{{ $uiOptions->accent_color ?? '#FFA500' }}" required>
            </div>
        </details>

        <div class="nexus-form-actions is-sticky">
            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>{{ __('messages.common.update') }}</button>
        </div>
    </form>

</div>
@endsection
