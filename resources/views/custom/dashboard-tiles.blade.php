{{-- Custom dashboard tiles (configured in storage/app/custom-dashboard-tiles.json, see App\Services\Custom\DashboardTiles) --}}
<div class="custom-tiles">
    @foreach (\App\Services\Custom\DashboardTiles::tiles($counts ?? []) as $tile)
        <a href="{{ $tile['url'] }}">
            <div class="dashboard small-box bg-{{ $tile['color'] }}">
                <div class="inner">
                    <h3>{{ number_format($tile['count']) }}</h3>
                    <p>{{ $tile['label'] }}</p>
                </div>
                <div class="icon" aria-hidden="true">
                    @if ($tile['xicon'])
                        <x-icon :type="$tile['xicon']" />
                    @else
                        <i class="{{ $tile['icon'] }}"></i>
                    @endif
                </div>
                <span class="small-box-footer">
                    {{ trans('general.view_all') }}
                    <x-icon type="arrow-circle-right" />
                </span>
            </div>
        </a>
    @endforeach
</div>
