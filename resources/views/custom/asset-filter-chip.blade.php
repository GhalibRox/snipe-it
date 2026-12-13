{{-- Shown above the asset list when it is filtered from the asset tree. --}}
@php
    try { $customTitle = \App\Services\Custom\AssetTree::filterTitle(); } catch (\Throwable $e) { $customTitle = null; }
@endphp
@if ($customTitle)
    <div class="custom-filter-chip">
        <i class="fas fa-filter" aria-hidden="true"></i>
        @foreach ($customTitle as $i => $part)
            @if ($i > 0)<i class="fas fa-chevron-right custom-filter-sep" aria-hidden="true"></i>@endif
            <strong>{{ $part }}</strong>
        @endforeach
        <a href="{{ url('hardware') }}" class="custom-filter-clear" title="Clear filter" aria-label="Clear filter"><i class="fas fa-xmark" aria-hidden="true"></i></a>
    </div>
@endif
