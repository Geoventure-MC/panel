@extends('layouts.admin')

@section('title', __('messages.users.edit_user'))
@section('page-title', __('messages.users.edit_user'))
@section('page-desc', __('messages.pages.desc.user_form'))
@section('page-actions')
    <a href="{{ route('admin.users') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ __('messages.common.back') }}</a>
@endsection

@section('content')
    <div class="container-fluid p-0">
        @if(session('success'))
            <div class="alert alert-success">
                {{ session('success') }}
            </div>
        @endif

        <form action="{{ route('admin.users.update', $user->id) }}" method="POST" style="max-width: 44rem">
            @csrf
            @method('PUT')

            <div class="card">
                <div class="card-header"><i class="bi bi-person me-1"></i> {{ __('messages.pages.section.account') }}</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="name" class="form-label">{{ __('messages.users.name') }}</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name"
                            name="name" value="{{ old('name', $user->name) }}" required>
                        @error('name')
                            <span class="invalid-feedback">{{ $message }}</span>
                        @enderror
                    </div>

                    <div>
                        <label for="email" class="form-label">{{ __('messages.users.email') }}</label>
                        <input type="email" class="form-control @error('email') is-invalid @enderror" id="email"
                            name="email" value="{{ old('email', $user->email) }}" required>
                        @error('email')
                            <span class="invalid-feedback">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-key me-1"></i> {{ __('messages.pages.section.password') }}</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="password" class="form-label">{{ __('messages.users.new_password') }}</label>
                            <input type="password" class="form-control @error('password') is-invalid @enderror"
                                id="password" name="password" autocomplete="new-password">
                            @error('password')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="col-md-6">
                            <label for="password_confirmation" class="form-label">{{ __('messages.users.password_confirm') }}</label>
                            <input type="password" class="form-control" id="password_confirmation"
                                name="password_confirmation" autocomplete="new-password">
                        </div>
                    </div>
                </div>
            </div>

            <div class="nexus-form-actions">
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>{{ __('messages.common.update') }}</button>
                <a href="{{ route('admin.users') }}" class="btn btn-outline-secondary">{{ __('messages.common.back') }}</a>
            </div>
        </form>
    </div>
@endsection
