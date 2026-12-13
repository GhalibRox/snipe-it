@extends('layouts/default')

@section('title')
    Asset tree
    @parent
@stop

@section('header_right')
    <a href="{{ url('hardware') }}" class="btn btn-default pull-right">Back to assets</a>
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <div id="custom-tree-editor" class="custom-te" data-customised="{{ $customised ? '1' : '0' }}">
            <div class="custom-te-toolbar box">
                <div class="custom-te-toolbar-left">
                    <button type="button" class="btn btn-primary" data-act="save"><i class="fas fa-floppy-disk"></i> Save</button>
                    <button type="button" class="btn btn-default" data-act="discard" title="Throw away unsaved edits"><i class="fas fa-rotate-left"></i> Discard changes</button>
                    <span class="custom-te-dirty" hidden><i class="fas fa-circle"></i> Unsaved changes</span>
                </div>
                <div class="custom-te-toolbar-right">
                    <div class="custom-te-search"><i class="fas fa-magnifying-glass"></i><input type="search" class="form-control" placeholder="Find a group..." data-act="search"></div>
                    <button type="button" class="btn btn-default" data-act="expand" title="Expand all"><i class="fas fa-angles-down"></i></button>
                    <button type="button" class="btn btn-default" data-act="collapse" title="Collapse all"><i class="fas fa-angles-up"></i></button>
                    <button type="button" class="btn btn-default" data-act="add-group"><i class="fas fa-plus"></i> Add group</button>
                    <button type="button" class="btn btn-default" data-act="regenerate" title="Rebuild the tree from current categories and statuses"><i class="fas fa-wand-magic-sparkles"></i> Rebuild from data</button>
                </div>
            </div>

            <div class="custom-te-grid">
                <div class="custom-te-main">
                    <div class="box custom-te-options">
                        <div class="box-body">
                            <label class="custom-te-check"><input type="checkbox" data-opt="hide_empty"> Hide branches with no assets</label>
                            <label class="custom-te-check"><input type="checkbox" data-opt="show_counts"> Show counts</label>
                            <label class="custom-te-check"><input type="checkbox" data-opt="show_legacy_statuses"> Also show the old flat status list</label>
                            <span class="custom-te-hint"><i class="fas fa-circle-info"></i> Drag <i class="fas fa-grip-vertical"></i> to reorder. Each group is one or more categories; each branch is a status or a state inside them.</span>
                        </div>
                    </div>
                    <div class="custom-te-groups" aria-live="polite"></div>
                </div>
                <aside class="custom-te-side">
                    <div class="box custom-te-preview">
                        <div class="box-header with-border"><h2 class="box-title">Live preview</h2></div>
                        <div class="box-body"><ul class="custom-te-pv"></ul></div>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</div>
@stop

@push('css')
<style>
.custom-te{--te-surface:var(--x-surface,#fff);--te-soft:var(--x-surface-2,#f7f9fc);--te-soft2:var(--x-surface-3,#eef2f8);--te-border:var(--x-border,#e3e8f0);--te-strong:var(--x-border-strong,#d3dae6);--te-text:var(--x-text,#1b2333);--te-muted:var(--x-muted,#66728a);--te-accent:var(--x-accent,#2563eb);--te-soft-accent:var(--x-accent-soft,rgba(37,99,235,.09))}
.custom-te-toolbar{display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px;padding:12px 14px;position:sticky;top:58px;z-index:20}
.custom-te-toolbar-left,.custom-te-toolbar-right{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.custom-te-dirty{color:#d97706;font-weight:600;font-size:12.5px;animation:custom-te-fade .3s}
.custom-te-dirty i{font-size:8px;vertical-align:middle;margin-right:4px}
.custom-te-search{position:relative}
.custom-te-search i{position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--te-muted);font-size:12px}
.custom-te-search input{padding-left:30px;width:200px}
.custom-te-grid{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:18px;align-items:start}
@media (max-width:1100px){.custom-te-grid{grid-template-columns:1fr}.custom-te-side{order:-1}}
.custom-te-side{position:sticky;top:130px}
.custom-te-options .box-body{display:flex;flex-wrap:wrap;gap:8px 22px;align-items:center}
.custom-te-check{font-weight:550!important;margin:0;display:inline-flex;align-items:center;gap:7px;cursor:pointer}
.custom-te-check input{margin:0;accent-color:var(--te-accent)}
.custom-te-hint{color:var(--te-muted);font-size:12px;flex-basis:100%}
.custom-te-groups{display:flex;flex-direction:column;gap:10px}
.custom-te-group{background:var(--te-surface);border:1px solid var(--te-border);border-radius:14px;box-shadow:0 1px 2px rgba(16,24,40,.05);transition:box-shadow .2s,transform .2s,opacity .2s;animation:custom-te-in .35s cubic-bezier(.2,.8,.2,1) both}
.custom-te-group:hover{box-shadow:0 6px 18px -8px rgba(16,24,40,.18)}
.custom-te-group.is-hidden{opacity:.55}
.custom-te-group.dragging,.custom-te-child.dragging{opacity:.4}
.custom-te-group.drop-before{box-shadow:0 -3px 0 0 var(--te-accent)}
.custom-te-group.drop-after{box-shadow:0 3px 0 0 var(--te-accent)}
.custom-te-ghead{display:flex;align-items:center;gap:8px;padding:10px 12px}
.custom-te-handle{cursor:grab;color:var(--te-muted);padding:4px 2px;opacity:.7}
.custom-te-handle:active{cursor:grabbing}
.custom-te-chev{border:0;background:transparent;color:var(--te-muted);width:24px;height:24px;border-radius:6px;transition:transform .25s,background-color .2s}
.custom-te-chev:hover{background:var(--te-soft2)}
.custom-te-group.collapsed .custom-te-chev{transform:rotate(-90deg)}
.custom-te-iconbtn{width:34px;height:34px;border-radius:10px;border:1px solid var(--te-border);display:inline-flex;align-items:center;justify-content:center;color:var(--te-c,#60a5fa);background:color-mix(in srgb,var(--te-c,#60a5fa) 14%,transparent);cursor:pointer;flex-shrink:0;transition:transform .2s}
.custom-te-iconbtn:hover{transform:scale(1.06) rotate(-4deg)}
.custom-te-color{width:28px;height:28px;padding:0;border:1px solid var(--te-border);border-radius:8px;background:none;cursor:pointer;flex-shrink:0}
.custom-te-color::-webkit-color-swatch-wrapper{padding:3px}.custom-te-color::-webkit-color-swatch{border:0;border-radius:5px}
.custom-te-label{flex:1;min-width:120px;font-weight:650}
.custom-te-count{font-variant-numeric:tabular-nums;font-size:12px;font-weight:700;color:var(--te-muted);background:var(--te-soft2);border-radius:999px;padding:3px 9px;white-space:nowrap}
.custom-te-ibtn{border:0;background:transparent;color:var(--te-muted);width:30px;height:30px;border-radius:8px;transition:background-color .2s,color .2s}
.custom-te-ibtn:hover{background:var(--te-soft2);color:var(--te-text)}
.custom-te-ibtn.danger:hover{background:rgba(239,68,68,.12);color:#ef4444}
.custom-te-ibtn.off{color:#d97706}
.custom-te-gbody{padding:0 14px 14px 44px;display:grid;gap:10px}
.custom-te-group.collapsed .custom-te-gbody{display:none}
.custom-te-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.custom-te-row > label{margin:0;font-size:12px;color:var(--te-muted);font-weight:600;min-width:80px}
.custom-te-cats{flex:1;min-width:220px}
.custom-te-children{display:flex;flex-direction:column;gap:6px;border-left:2px solid var(--te-border);padding-left:12px}
.custom-te-child{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:10px;background:var(--te-soft);border:1px solid transparent;transition:background-color .2s,border-color .2s,opacity .2s;animation:custom-te-in .3s cubic-bezier(.2,.8,.2,1) both}
.custom-te-child:hover{border-color:var(--te-border)}
.custom-te-child.is-hidden{opacity:.5}
.custom-te-child.drop-before{box-shadow:0 -2px 0 0 var(--te-accent)}
.custom-te-child.drop-after{box-shadow:0 2px 0 0 var(--te-accent)}
.custom-te-child .custom-te-color{width:22px;height:22px;border-radius:6px}
.custom-te-child .form-control{height:30px;padding:4px 8px;font-size:12.5px}
.custom-te-child .custom-te-clabel{flex:1;min-width:110px}
.custom-te-child select{flex:0 0 260px;width:260px}
.custom-te-count{min-width:54px;text-align:center}
@media (max-width:700px){.custom-te-child{flex-wrap:wrap}.custom-te-child select{flex:1 1 100%;width:auto}}
.custom-te-empty{color:var(--te-muted);font-size:12.5px;padding:6px 2px}
.custom-te-addrow{display:flex;gap:8px;flex-wrap:wrap}
.custom-te-addrow .btn{font-size:12px;padding:5px 10px}
.custom-te-icons{position:absolute;z-index:1060;width:330px;background:var(--te-surface);border:1px solid var(--te-border);border-radius:12px;box-shadow:0 18px 40px -12px rgba(16,24,40,.3);padding:10px;animation:custom-te-pop .16s cubic-bezier(.2,.8,.2,1)}
.custom-te-icons-grid{display:grid;grid-template-columns:repeat(8,1fr);gap:4px;max-height:220px;overflow:auto;margin-top:8px}
.custom-te-icons-grid button{height:34px;border:0;border-radius:8px;background:transparent;color:var(--te-text);transition:background-color .15s,transform .15s}
.custom-te-icons-grid button:hover{background:var(--te-soft-accent);color:var(--te-accent);transform:scale(1.1)}
.custom-te-pv{list-style:none;margin:0;padding:8px;background:var(--x-side-bg,#0f1d30);border-radius:12px;max-height:calc(100vh - 230px);overflow:auto;font-size:13px}
.custom-te-pv li{color:#a9b7cc}
.custom-te-pv .pv-g{display:flex;align-items:center;gap:9px;padding:6px 8px;border-radius:9px;cursor:pointer;transition:background-color .2s}
.custom-te-pv .pv-g:hover{background:rgba(255,255,255,.06);color:#fff}
.custom-te-pv .pv-i{width:26px;height:26px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;color:var(--pv-c);background:color-mix(in srgb,var(--pv-c) 16%,transparent);font-size:12px}
.custom-te-pv .pv-n{margin-left:auto;font-size:10.5px;background:rgba(255,255,255,.08);border-radius:999px;padding:1px 7px}
.custom-te-pv ul{list-style:none;margin:2px 0 6px 20px;padding:0 0 0 8px;border-left:1px solid rgba(255,255,255,.08)}
.custom-te-pv ul li{display:flex;align-items:center;gap:7px;padding:4px 8px;font-size:12px}
.custom-te-pv ul li i{font-size:7px}
.custom-te-toast{position:fixed;right:22px;bottom:22px;z-index:2000;padding:11px 16px;border-radius:12px;color:#fff;font-weight:600;box-shadow:0 18px 40px -12px rgba(0,0,0,.45);animation:custom-te-pop .25s cubic-bezier(.2,.8,.2,1)}
.custom-te-toast.ok{background:#10b981}.custom-te-toast.err{background:#ef4444}
@keyframes custom-te-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
@keyframes custom-te-pop{from{opacity:0;transform:translateY(-4px) scale(.97)}to{opacity:1;transform:none}}
@keyframes custom-te-fade{from{opacity:0}to{opacity:1}}
</style>
@endpush

@push('js')
<script nonce="{{ csrf_token() }}">
    window.customTreeData = {
        tree: @json($tree),
        defaultTree: @json($defaultTree),
        categories: @json($categories),
        statuses: @json($statuses),
        states: @json($states),
        counts: @json((object) $counts),
        saveUrl: @json(route('custom.asset-tree.save')),
        resetUrl: @json(route('custom.asset-tree.reset'))
    };
</script>
<script src="{{ url('js/custom-asset-tree-editor.js') }}?v={{ @filemtime(public_path('js/custom-asset-tree-editor.js')) }}" nonce="{{ csrf_token() }}"></script>
@endpush
