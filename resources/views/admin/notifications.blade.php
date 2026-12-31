@extends('layouts.admin')

@section('title', __('messages.notifications.title'))

@section('page-title', __('messages.notifications.header'))
@section('page-desc', __('messages.pages.desc.notifications'))

@section('content')
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="row">
    {{-- Formulaire d'ajout --}}
    <div class="col-lg-5 mb-4">
        <div class="card mb-0">
            <div class="card-header">
                <i class="bi bi-plus-circle me-1"></i> {{ __('messages.notifications.add') }}
            </div>
            <div class="card-body">
                <form action="{{ route('admin.notifications.store') }}" method="POST">
                    @csrf
                    @if($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach($errors->all() as $e)
                                    <li>{{ $e }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('messages.notifications.type') }}</label>
                        <select name="type" class="form-select" required>
                            <option value="info">ℹ️ info</option>
                            <option value="warning">⚠️ warning</option>
                            <option value="maintenance">🔧 maintenance</option>
                            <option value="event">🎉 event</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('messages.launcher_content.instance') }}</label>
                        <select name="instance_slug" class="form-select">
                            <option value="">{{ __('messages.launcher_content.all_instances') }}</option>
                            @foreach($servers ?? [] as $srv)
                                @php $sSlug = $srv->instance_slug ?: (string) $srv->server_id; @endphp
                                <option value="{{ $sSlug }}">{{ $srv->server_name }} ({{ $sSlug }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('messages.notifications.message') }}</label>
                        <textarea name="message" class="form-control" rows="3" maxlength="500" required
                            placeholder="{{ __('messages.notifications.message_placeholder') }}"></textarea>
                        <div class="form-text">500 {{ __('messages.notifications.chars_max') }}</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            {{ __('messages.notifications.url') }}
                            <span class="text-muted fw-normal">({{ __('messages.common.none') }})</span>
                        </label>
                        <input type="url" name="url" class="form-control" placeholder="https://...">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            {{ __('messages.notifications.expires_at') }}
                            <span class="text-muted fw-normal">({{ __('messages.common.none') }})</span>
                        </label>
                        <input type="datetime-local" name="expires_at" class="form-control">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-send me-1"></i> {{ __('messages.common.add') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- Liste des annonces --}}
    <div class="col-lg-7 mb-4">
        <div class="card mb-0">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-megaphone me-1"></i> {{ __('messages.notifications.list') }}</span>
                <span class="nexus-badge">{{ $notifications->count() }}</span>
            </div>
            <div class="card-body p-0">
                @if($notifications->isEmpty())
                    <p class="text-body-secondary p-4 mb-0 text-center"><i class="bi bi-megaphone d-block fs-3 mb-1 opacity-50"></i>{{ __('messages.notifications.none') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('messages.common.status') }}</th>
                                    <th>{{ __('messages.notifications.message') }}</th>
                                    <th class="text-end">{{ __('messages.common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($notifications as $notif)
                                <tr>
                                    <td>
                                        <div class="d-flex flex-column align-items-start gap-1">
                                        @if($notif->active)
                                            <span class="nexus-badge has-dot is-success">{{ __('messages.common.enabled') }}</span>
                                        @else
                                            <span class="nexus-badge has-dot">{{ __('messages.common.disabled') }}</span>
                                        @endif
                                        @switch($notif->type)
                                            @case('warning')
                                                <span class="nexus-badge is-warning">⚠️ warning</span>
                                                @break
                                            @case('maintenance')
                                                <span class="nexus-badge is-dark">🔧 maintenance</span>
                                                @break
                                            @case('event')
                                                <span class="nexus-badge is-event">🎉 event</span>
                                                @break
                                            @default
                                                <span class="nexus-badge is-info">ℹ️ info</span>
                                        @endswitch
                                        </div>
                                    </td>
                                    <td style="min-width: 8rem">
                                        <div class="text-break" title="{{ $notif->message }}">{{ $notif->message }}</div>
                                        <div class="small text-body-secondary mt-1">
                                            @if($notif->instance_slug)
                                                <span class="badge bg-info-subtle text-info-emphasis me-1">{{ $notif->instance_slug }}</span>
                                            @endif
                                            <i class="bi bi-hourglass-split me-1"></i>{{ __('messages.notifications.expires_at') }} : {{ $notif->expires_at ? $notif->expires_at->format('d/m/Y H:i') : '—' }}
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="nexus-actions">
                                        <form action="{{ route('admin.notifications.toggle', $notif) }}" method="POST" class="d-inline">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-sm {{ $notif->active ? 'btn-outline-secondary' : 'btn-outline-success' }}"
                                                title="{{ $notif->active ? __('messages.common.disable') : __('messages.common.enable') }}">
                                                <i class="bi bi-{{ $notif->active ? 'pause-fill' : 'play-fill' }}"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('admin.notifications.destroy', $notif) }}" method="POST" class="d-inline"
                                            onsubmit="return confirm('{{ __('messages.common.confirm_delete') }}')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('messages.common.delete') }}">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
