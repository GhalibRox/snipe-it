@extends('layouts/default')

@section('title')
    Low stock
    @parent
@stop

@section('content')
@php
    $icons = ['accessories' => 'fas fa-keyboard', 'components' => 'fas fa-hdd', 'consumables' => 'fas fa-tint', 'licenses' => 'fas fa-save', 'models' => 'fas fa-boxes-stacked'];
    $outCount = $items->where('remaining', '<=', 0)->count();
@endphp
<div class="row">
    <div class="col-md-12">
        <div class="custom-ls-stats">
            <div class="custom-ls-stat"><span>{{ number_format($items->count()) }}</span>items below or near minimum</div>
            <div class="custom-ls-stat is-out"><span>{{ number_format($outCount) }}</span>out of stock</div>
            <div class="custom-ls-stat is-low"><span>{{ number_format($items->count() - $outCount) }}</span>running low</div>
        </div>

        <div class="box">
            <div class="box-header with-border custom-ls-tools">
                <div class="custom-ls-chips" role="tablist">
                    <button type="button" class="active" data-type="">All <b>{{ $items->count() }}</b></button>
                    @foreach ($byType as $type => $n)
                        <button type="button" data-type="{{ $type }}"><i class="{{ $icons[$type] ?? 'fas fa-box' }}"></i> {{ ucfirst($type) }} <b>{{ $n }}</b></button>
                    @endforeach
                    <button type="button" data-type="__out"><i class="fas fa-circle-exclamation"></i> Out of stock <b>{{ $outCount }}</b></button>
                </div>
                <div class="custom-ls-search"><i class="fas fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Search items…" data-search></div>
            </div>
            <div class="box-body" style="padding:0!important">
                <table class="table table-hover custom-ls-table" style="margin:0">
                    <thead>
                        <tr><th>Item</th><th>Type</th><th class="text-right">Remaining</th><th class="text-right">Minimum</th><th style="width:28%">Stock level</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $i)
                            @php $out = $i['remaining'] <= 0; @endphp
                            <tr data-type="{{ $i['type'] }}" data-out="{{ $out ? 1 : 0 }}" data-name="{{ mb_strtolower($i['name']) }}">
                                <td>
                                    @if ($i['url'])<a href="{{ $i['url'] }}">{{ $i['name'] }}</a>@else{{ $i['name'] }}@endif
                                </td>
                                <td><span class="custom-ls-type"><i class="{{ $icons[$i['type']] ?? 'fas fa-box' }}"></i> {{ ucfirst(\Illuminate\Support\Str::singular($i['type'])) }}</span></td>
                                <td class="text-right"><strong class="{{ $out ? 'custom-ls-out' : '' }}">{{ $out ? 'Out of stock' : $i['remaining'] }}</strong></td>
                                <td class="text-right">{{ $i['min_amt'] ?? '-' }}</td>
                                <td><span class="custom-ls-bar"><i class="{{ $out ? 'is-out' : 'is-low' }}" style="width: {{ max(3, min(100, $i['percent'])) }}%"></i></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="custom-ls-empty" hidden>No items match.</p>
            </div>
        </div>
    </div>
</div>
@stop

@push('css')
<style>
.custom-ls-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:16px}
.custom-ls-stat{background:var(--x-surface,#fff);border:1px solid var(--x-border,#e3e8f0);border-radius:8px;padding:14px 18px;color:var(--x-muted,#66728a);font-size:12.5px;animation:x-rise .4s var(--x-ease,ease) both}
.custom-ls-stat span{display:block;font-size:26px;font-weight:750;color:var(--x-text,#1b2333);letter-spacing:-.02em}
.custom-ls-stat.is-out span{color:#ef4444}.custom-ls-stat.is-low span{color:#f59e0b}
.custom-ls-tools{display:flex!important;flex-wrap:wrap;justify-content:space-between;gap:10px;align-items:center}
.custom-ls-chips{display:flex;flex-wrap:wrap;gap:6px}
.custom-ls-chips button{border:1px solid var(--x-border-strong,#d3dae6);background:var(--x-surface,#fff);color:var(--x-muted,#66728a);border-radius:999px;padding:5px 12px;font-size:12.5px;font-weight:600;transition:background-color .2s,border-color .2s,color .2s}
.custom-ls-chips button b{margin-left:4px;color:var(--x-text,#1b2333)}
.custom-ls-chips button.active,.custom-ls-chips button:hover{background:var(--x-accent-soft,rgba(37,99,235,.09));border-color:var(--x-accent,#2563eb);color:var(--x-accent,#2563eb)}
.custom-ls-search{position:relative}.custom-ls-search i{position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--x-muted,#66728a);font-size:12px}
.custom-ls-search input{padding-left:30px;width:240px}
.custom-ls-type{font-size:12px;color:var(--x-muted,#66728a)}
.custom-ls-out{color:#ef4444}
.custom-ls-bar{display:block;height:6px;border-radius:3px;background:var(--x-surface-3,#eef2f8);overflow:hidden}
.custom-ls-bar i{display:block;height:100%;border-radius:3px;animation:custom-ls-grow .8s var(--x-ease,ease) both}
.custom-ls-bar i.is-out{background:#ef4444}.custom-ls-bar i.is-low{background:#f59e0b}
.custom-ls-empty{padding:30px;text-align:center;color:var(--x-muted,#66728a)}
@keyframes custom-ls-grow{from{width:0}}
@media (max-width:767px){.custom-ls-stats{grid-template-columns:1fr}.custom-ls-search input{width:100%}}
</style>
@endpush

@push('js')
<script nonce="{{ csrf_token() }}">
(function () {
    var type = '', q = '';
    var rows = document.querySelectorAll('.custom-ls-table tbody tr');
    var empty = document.querySelector('.custom-ls-empty');
    function apply() {
        var shown = 0;
        rows.forEach(function (r) {
            var ok = (!type || (type === '__out' ? r.dataset.out === '1' : r.dataset.type === type)) && (!q || r.dataset.name.indexOf(q) > -1);
            r.hidden = !ok; if (ok) { shown++; }
        });
        empty.hidden = shown > 0;
    }
    document.querySelectorAll('.custom-ls-chips button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('.custom-ls-chips button').forEach(function (x) { x.classList.toggle('active', x === b); });
            type = b.dataset.type; apply();
        });
    });
    document.querySelector('[data-search]').addEventListener('input', function (e) { q = e.target.value.trim().toLowerCase(); apply(); });
})();
</script>
@endpush
