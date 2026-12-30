@extends('layouts.admin')

@section('title', __('messages.users.title'))
@section('page-title', __('messages.users.header'))
@section('page-desc', __('messages.pages.desc.users'))
@section('page-actions')
    <a class="btn btn-primary" href="{{ route('admin.users.create') }}">
        <i class="bi bi-person-plus me-1"></i>{{ __('messages.users.add_user') }}
    </a>
@endsection
@section('content')
<div class="container-fluid p-0">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('messages.common.close') }}"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-people me-1"></i> {{ __('messages.users.list') }}</span>
            <span class="nexus-badge">{{ count($users) }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="d-none d-md-table-cell">{{ __('messages.users.id') }}</th>
                            <th>{{ __('messages.users.name') }}</th>
                            <th>{{ __('messages.roles.label') }}</th>
                            <th class="text-end">{{ __('messages.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                        <tr>
                            <td class="d-none d-md-table-cell text-body-secondary">#{{ $user->id }}</td>
                            <td class="min-w-0">
                                <div class="fw-semibold">{{ $user->name }}</div>
                                <div class="small text-body-secondary text-break">{{ $user->email }}</div>
                            </td>
                            <td>
                                @php $role = $user->isSuperAdmin() ? 'superadmin' : ($user->isModerator() ? 'moderator' : ($user->role ?? 'admin')); @endphp
                                @if(auth()->user()->isSuperAdmin())
                                    <form action="{{ route('admin.users.role', $user->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('PUT')
                                        <select name="role" class="form-select form-select-sm d-inline-block w-auto" onchange="this.form.submit()" aria-label="{{ __('messages.roles.label') }}">
                                            <option value="superadmin" {{ $role === 'superadmin' ? 'selected' : '' }}>{{ __('messages.roles.superadmin') }}</option>
                                            <option value="moderator" {{ $role === 'moderator' ? 'selected' : '' }}>{{ __('messages.roles.moderator') }}</option>
                                        </select>
                                    </form>
                                @else
                                    <span class="nexus-badge {{ $role === 'superadmin' ? 'is-danger' : '' }}">
                                        {{ $role === 'superadmin' ? __('messages.roles.superadmin') : __('messages.roles.moderator') }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="nexus-actions">
                                    <a href="{{ route('admin.users.edit', $user->id) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.common.edit') }}">
                                        <i class="bi bi-pencil"></i><span class="d-none d-lg-inline ms-1">{{ __('messages.common.edit') }}</span>
                                    </a>
                                    @if($user->hasTwoFactor() && $user->id !== auth()->id())
                                        <form action="{{ route('admin.users.two-factor.reset', $user->id) }}" method="POST" onsubmit="return confirm(@js(__('messages.users.confirm_reset_2fa', ['name' => $user->name])))">
                                            @csrf
                                            <input type="hidden" name="confirm" value="1">
                                            <button type="submit" class="btn btn-sm btn-outline-warning" title="{{ __('messages.users.reset_2fa') }}">
                                                <i class="bi bi-shield-x"></i><span class="d-none d-lg-inline ms-1">{{ __('messages.users.reset_2fa') }}</span>
                                            </button>
                                        </form>
                                    @endif
                                    <form action="{{ route('admin.users.delete', $user->id) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('messages.common.delete') }}" onclick="return confirm('{{ __('messages.users.confirm_delete_user') }}')">
                                            <i class="bi bi-trash"></i><span class="d-none d-lg-inline ms-1">{{ __('messages.common.delete') }}</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
