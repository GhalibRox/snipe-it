{{-- Low-stock dropdown items: the 12 most urgent (out of stock first) plus a link
     to the full list. Included from livewire/alert-menu.blade.php inside <ul class="menu">. --}}
@php
    $customIcons = ['accessories' => 'fas fa-keyboard', 'components' => 'fas fa-hdd', 'consumables' => 'fas fa-tint', 'licenses' => 'fas fa-save', 'models' => 'fas fa-boxes-stacked'];
    $customAll = collect($alert_items ?? []);
    $customTop = $customAll->sortBy([fn ($a, $b) => ($a['remaining'] <=> $b['remaining']) ?: ((float) $a['percent'] <=> (float) $b['percent'])])->take(12);
@endphp
@foreach ($customTop as $alert_item)
    @php
        $customOut = (int) $alert_item['remaining'] <= 0;
        $customUrl = \Illuminate\Support\Facades\Route::has($alert_item['type'].'.show') ? route($alert_item['type'].'.show', $alert_item['id']) : '#';
    @endphp
    <li class="custom-alert-item">
        <a href="{{ $customUrl }}">
            <span class="custom-alert-icon {{ $customOut ? 'is-out' : 'is-low' }}"><i class="{{ $customIcons[$alert_item['type']] ?? 'fas fa-box' }}" aria-hidden="true"></i></span>
            <span class="custom-alert-body">
                <span class="custom-alert-name">{{ $alert_item['name'] }}</span>
                <span class="custom-alert-sub">
                    {{ ucfirst(\Illuminate\Support\Str::singular($alert_item['type'])) }} &middot;
                    @if ($customOut)<strong class="custom-alert-out">Out of stock</strong>@else{{ $alert_item['remaining'] }} left @endif
                    &middot; min {{ $alert_item['min_amt'] ?? '-' }}
                </span>
                <span class="custom-alert-bar"><i class="{{ $customOut ? 'is-out' : 'is-low' }}" style="width: {{ max(3, min(100, (float) $alert_item['percent'])) }}%"></i></span>
            </span>
        </a>
    </li>
@endforeach
@if (\Illuminate\Support\Facades\Route::has('custom.low-stock'))
    <li class="custom-alert-footer">
        <a href="{{ route('custom.low-stock') }}">
            View all {{ number_format($customAll->count()) }} low-stock items <i class="fas fa-arrow-right" aria-hidden="true"></i>
        </a>
    </li>
@endif
