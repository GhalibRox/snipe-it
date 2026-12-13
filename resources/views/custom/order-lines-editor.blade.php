{{-- Custom: editable purchase records (supplier / unit price / date / order #) on an item's edit form.
     Included from accessories/edit.blade.php for existing items only. --}}
@php
    try {
        $customLines = \App\Services\Custom\OrderLineEditor::lines($item);
        $customSuppliers = \App\Services\Custom\OrderLineEditor::suppliers();
    } catch (\Throwable $e) {
        report($e);
        $customLines = collect();
        $customSuppliers = [];
    }
    $customOld = old(\App\Services\Custom\OrderLineEditor::FIELD, []);
@endphp

<div class="form-group custom-ol">
    <label class="col-md-3 control-label">Purchase records</label>
    <div class="col-md-8">
        @if ($customLines->isEmpty())
            <p class="help-block" style="margin-top:7px">No purchase records yet. Use <strong>Adjust quantity</strong> to add stock with a supplier and price.</p>
        @else
            <div class="custom-ol-list">
                @foreach ($customLines as $line)
                    @php
                        $o = $line->order;
                        $f = \App\Services\Custom\OrderLineEditor::FIELD.'['.$line->id.']';
                        $ek = \App\Services\Custom\OrderLineEditor::FIELD.'.'.$line->id;
                        $vSup = $customOld[$line->id]['supplier_id'] ?? ($o->supplier_id ?? '');
                        $vPrice = $customOld[$line->id]['price'] ?? ($line->price !== null ? rtrim(rtrim(number_format((float) $line->price, 4, '.', ''), '0'), '.') : '');
                        $vDate = $customOld[$line->id]['purchase_date'] ?? ($o && $o->getRawOriginal('purchase_date') ? substr((string) $o->getRawOriginal('purchase_date'), 0, 10) : '');
                        $vNum = $customOld[$line->id]['order_number'] ?? ($o->order_number ?? '');
                        $cur = $o->currency ?? ($snipeSettings->default_currency ?? '');
                    @endphp
                    <div class="custom-ol-card" data-qty="{{ (int) $line->qty }}">
                        <div class="custom-ol-head">
                            <span class="custom-ol-tag"><i class="fas fa-receipt" aria-hidden="true"></i> {{ $loop->first ? 'Initial purchase' : 'Restock' }}</span>
                            <span class="custom-ol-meta">{{ (int) $line->qty }} unit{{ (int) $line->qty === 1 ? '' : 's' }} &middot; added {{ $line->created_at?->format('d M Y') }}</span>
                            <span class="custom-ol-total" title="Quantity × unit price">Total <strong data-total>{{ $line->price !== null ? number_format($line->qty * (float) $line->price, 2) : '-' }}</strong> {{ $cur }}</span>
                        </div>
                        <div class="custom-ol-grid">
                            <div class="{{ $errors->has($ek.'.supplier_id') ? 'has-error' : '' }}">
                                <label for="custom-sup-{{ $line->id }}">Supplier</label>
                                <select id="custom-sup-{{ $line->id }}" name="{{ $f }}[supplier_id]" class="form-control custom-ol-select" style="width:100%">
                                    <option value="">-- none --</option>
                                    @foreach ($customSuppliers as $sid => $sname)
                                        <option value="{{ $sid }}" @selected((string) $vSup === (string) $sid)>{{ $sname }}</option>
                                    @endforeach
                                </select>
                                {!! $errors->first($ek.'.supplier_id', '<span class="help-block">:message</span>') !!}
                            </div>
                            <div class="{{ $errors->has($ek.'.price') ? 'has-error' : '' }}">
                                <label for="custom-price-{{ $line->id }}">Unit price</label>
                                <div class="input-group">
                                    <input id="custom-price-{{ $line->id }}" type="text" inputmode="decimal" class="form-control" name="{{ $f }}[price]" value="{{ $vPrice }}" placeholder="e.g. 1,234.50" data-price>
                                    <span class="input-group-addon">{{ $cur }}</span>
                                </div>
                                {!! $errors->first($ek.'.price', '<span class="help-block">:message</span>') !!}
                            </div>
                            <div class="{{ $errors->has($ek.'.purchase_date') ? 'has-error' : '' }}">
                                <label for="custom-date-{{ $line->id }}">Purchase date</label>
                                <input id="custom-date-{{ $line->id }}" type="date" class="form-control" name="{{ $f }}[purchase_date]" value="{{ $vDate }}">
                                {!! $errors->first($ek.'.purchase_date', '<span class="help-block">:message</span>') !!}
                            </div>
                            <div class="{{ $errors->has($ek.'.order_number') ? 'has-error' : '' }}">
                                <label for="custom-num-{{ $line->id }}">Order number</label>
                                <input id="custom-num-{{ $line->id }}" type="text" class="form-control" name="{{ $f }}[order_number]" value="{{ $vNum }}" maxlength="191">
                                {!! $errors->first($ek.'.order_number', '<span class="help-block">:message</span>') !!}
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="help-block">Changes here correct the recorded purchase; quantities change through <strong>Adjust quantity</strong>. Every edit is kept in the item's history.</p>
        @endif
    </div>
</div>

@once
<style>
.custom-ol-list{display:flex;flex-direction:column;gap:10px}
.custom-ol-card{border:1px solid var(--x-border,#e3e8f0);border-radius:12px;padding:12px 14px;background:var(--x-surface-2,#f7f9fc);animation:x-rise .35s var(--x-ease,ease) both}
.custom-ol-head{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin-bottom:10px;font-size:12.5px}
.custom-ol-tag{font-weight:700;color:var(--x-text,#1b2333)}
.custom-ol-tag i{color:var(--x-accent,#2563eb);margin-right:4px}
.custom-ol-meta{color:var(--x-muted,#66728a)}
.custom-ol-total{margin-left:auto;color:var(--x-muted,#66728a)}
.custom-ol-total strong{color:var(--x-text,#1b2333);font-variant-numeric:tabular-nums;transition:color .3s}
.custom-ol-total strong.flash{color:var(--x-accent,#2563eb)}
.custom-ol-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 14px}
.custom-ol-grid label{font-size:12px;color:var(--x-muted,#66728a);margin-bottom:4px;display:block}
@media (max-width:700px){.custom-ol-grid{grid-template-columns:1fr}}
</style>
<script nonce="{{ csrf_token() }}">
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && jQuery.fn.select2) { jQuery('.custom-ol-select').select2({ width: '100%' }); }
    var sep = @json(($snipeSettings->digit_separator ?? '1,234.56') === '1.234,56' ? 'eu' : 'us');
    var parse = function (v) {
        v = String(v || '').replace(/[^\d.,]/g, '');
        if (sep === 'eu') { v = v.replace(/\./g, '').replace(',', '.'); } else { v = v.replace(/,/g, ''); }
        var n = parseFloat(v); return isNaN(n) ? null : n;
    };
    document.querySelectorAll('.custom-ol-card').forEach(function (card) {
        var qty = Number(card.getAttribute('data-qty')) || 0;
        var input = card.querySelector('[data-price]'), out = card.querySelector('[data-total]');
        input.addEventListener('input', function () {
            var p = parse(input.value);
            out.textContent = p === null ? '-' : (qty * p).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            out.classList.remove('flash'); void out.offsetWidth; out.classList.add('flash');
        });
    });
});
</script>
@endonce
