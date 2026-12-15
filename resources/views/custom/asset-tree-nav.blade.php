{{-- Custom asset tree: replaces the flat status list inside the sidebar "Assets" menu.
     Included from layouts/default.blade.php. Falls back to the stock list on any error. --}}
@php
    try {
        $customNav = \App\Services\Custom\AssetTree::nav();
    } catch (\Throwable $e) {
        report($e);
        $customNav = null;
    }
    $customShowLegacy = ! $customNav || ($customNav['options']['show_legacy_statuses'] ?? false);
    $customCounts = $customNav['options']['show_counts'] ?? true;
@endphp


@if ($customNav)
    @foreach ($customNav['groups'] as $g)
        <li class="treeview custom-tree-group{{ $g['active'] ? ' active menu-open' : '' }}">
            <a href="#">
                <i class="{{ $g['icon'] }} fa-fw custom-tree-icon" aria-hidden="true"@if($g['color']) style="--custom-c: {{ $g['color'] }}"@endif></i>
                <span class="custom-tree-label">{{ $g['label'] }}</span>
                @if ($customCounts)<span class="badge">{{ number_format($g['count']) }}</span>@endif
                <x-icon type="angle-left" class="pull-right fa-fw"/>
            </a>
            <ul class="treeview-menu"@if($g['active']) style="display:block"@endif>
                @if ($g['show_all_link'])
                    <li{!! $g['all_active'] ? ' class="active" aria-current="page"' : '' !!}>
                        <a href="{{ $g['url'] }}">
                            <i class="fas fa-layer-group fa-fw" aria-hidden="true"></i>
                            All {{ $g['label'] }}
                            @if ($customCounts)<span class="badge">{{ number_format($g['count']) }}</span>@endif
                        </a>
                    </li>
                @endif
                @foreach ($g['children'] as $c)
                    <li{!! $c['active'] ? ' class="active" aria-current="page"' : '' !!}>
                        <a href="{{ $c['url'] }}">
                            <i class="fas fa-circle fa-fw custom-tree-dot" aria-hidden="true"@if($c['color']) style="color: {{ $c['color'] }}"@endif></i>
                            {{ $c['label'] }}
                            @if ($customCounts)<span class="badge">{{ number_format($c['count']) }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </li>
    @endforeach

    @if (auth()->user() && auth()->user()->isSuperUser())
        <li class="custom-tree-customise{{ request()->is('admin/asset-tree*') ? ' active' : '' }}">
            <a href="{{ route('custom.asset-tree.edit') }}">
                <i class="fas fa-sliders fa-fw" aria-hidden="true"></i>
                Customize tree
            </a>
        </li>
    @endif
@endif

@if ($customShowLegacy)
    <?php $status_navs = \App\Models\Statuslabel::where('show_in_nav', '=', 1)->withCount('assets as asset_count')->get(); ?>
    @if (count($status_navs) > 0)
        @foreach ($status_navs as $status_nav)
            <li{!! (request()->is('statuslabels/'.$status_nav->id) ? ' class="active" aria-current="page"' : '') !!}>
                <a href="{{ route('statuslabels.show', ['statuslabel' => $status_nav->id]) }}">
                    <i class="fas fa-circle text-grey fa-fw"
                       aria-hidden="true"{!!  ($status_nav->color!='' ? ' style="color: '.e($status_nav->color).'"' : '') !!}></i>
                    {{ $status_nav->name }}
                    <span class="badge badge-secondary">{{ $status_nav->asset_count }}</span></a></li>
        @endforeach
    @endif
@endif
