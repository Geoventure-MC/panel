@extends('layouts.admin')

@section('title', __('social.title'))
@section('page-title', __('social.title'))
@section('page-desc', __('social.desc'))

@section('content')
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="row g-3 mb-4">
    @foreach(['profiles' => 'bi-people', 'online' => 'bi-broadcast', 'parties' => 'bi-diagram-3', 'open' => 'bi-flag'] as $key => $icon)
        <div class="col-6 col-lg-3">
            <div class="card mb-0 h-100"><div class="card-body d-flex align-items-center gap-3">
                <i class="bi {{ $icon }} fs-3"></i>
                <div><div class="fs-4 fw-bold">{{ $counts[$key] }}</div><div class="small text-muted">{{ __('social.count_' . $key) }}</div></div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card mb-4">
    <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div>
            <strong>{{ __('social.state') }}</strong>
            <span class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">{{ __($enabled ? 'social.on' : 'social.off') }}</span>
            <div class="small text-muted">{{ __('social.state_help') }}</div>
        </div>
        @if(auth()->user()?->isSuperAdmin())
            <form action="{{ route('admin.social.toggle') }}" method="POST">
                @csrf @method('PATCH')
                <button type="submit" class="btn {{ $enabled ? 'btn-outline-danger' : 'btn-success' }}">{{ __($enabled ? 'social.turn_off' : 'social.turn_on') }}</button>
            </form>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-flag me-1"></i> {{ __('social.reports') }}</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr>
                <th>{{ __('social.date') }}</th><th>{{ __('social.author') }}</th><th>{{ __('social.message') }}</th><th>{{ __('social.reporter') }}</th><th></th>
            </tr></thead>
            <tbody>
            @forelse($reports as $report)
                <tr class="{{ $report->status === 'closed' ? 'opacity-50' : '' }}">
                    <td class="text-nowrap small">{{ $report->created_at->format('d/m/Y H:i') }}</td>
                    <td><strong>{{ $report->target_name }}</strong></td>
                    <td class="text-break">{{ $report->body }}</td>
                    <td>{{ $report->reporter_name }}</td>
                    <td class="text-end text-nowrap">
                        @if($report->status === 'open')
                            <form action="{{ route('admin.social.close', $report) }}" method="POST" class="d-inline">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('social.close') }}</button>
                                <button type="submit" name="erase" value="1" class="btn btn-sm btn-outline-danger">{{ __('social.erase') }}</button>
                            </form>
                        @else
                            <span class="badge bg-secondary">{{ __('social.closed') }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">{{ __('social.no_report') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($reports->hasPages())<div class="card-footer">{{ $reports->links() }}</div>@endif
</div>
@endsection
