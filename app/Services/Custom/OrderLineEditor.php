<?php

namespace App\Services\Custom;

use App\Helpers\Helper;
use App\Models\Actionlog;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Custom: edit supplier / unit price / purchase date / order number of an
 * item's existing purchase records (Order + OrderItem) from its edit form.
 *
 * Snipe-IT v8 makes these create-only; this lets admins correct them.
 * Input: custom_lines[<order_item_id>][supplier_id|price|purchase_date|order_number]
 */
class OrderLineEditor
{
    public const FIELD = 'custom_lines';

    public static function lines(Model $item)
    {
        if (! method_exists($item, 'orderItems') || ! $item->exists) {
            return collect();
        }

        return $item->orderItems()->with('order.supplier')->orderBy('id')->get();
    }

    public static function suppliers(): array
    {
        return Supplier::orderBy('name')->pluck('name', 'id')
            ->map(fn ($n) => html_entity_decode((string) $n, ENT_QUOTES))->all();
    }

    /** "1,234.5" -> 1234.5 using the site's number format; null for blank. */
    public static function parsePrice(mixed $raw): ?float
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }

        return Helper::ParseCurrency(trim((string) $raw));
    }

    /** @return array<string,string> field => message (empty when valid) */
    public static function validate(Request $request, Model $item): array
    {
        $input = $request->input(self::FIELD);
        if (! is_array($input) || $input === []) {
            return [];
        }
        $ids = self::lines($item)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $errors = [];
        foreach ($input as $id => $row) {
            $key = self::FIELD.'.'.$id;
            if (! in_array((int) $id, $ids, true) || ! is_array($row)) {
                $errors[$key] = 'That purchase record does not belong to this item.';
                continue;
            }
            $raw = $row['price'] ?? null;
            if ($raw !== null && trim((string) $raw) !== '') {
                if (! preg_match('/^[^\d\-]*[\d.,\s]+$/u', trim((string) $raw))) {
                    $errors[$key.'.price'] = 'Unit price must be a number, e.g. 1,234.50';
                } else {
                    $p = self::parsePrice($raw);
                    if ($p < 0 || $p > 9999999999999999) {
                        $errors[$key.'.price'] = 'Unit price must be between 0 and 9,999,999,999,999,999';
                    }
                }
            }
            $sup = $row['supplier_id'] ?? null;
            if ($sup !== null && $sup !== '' && ! Supplier::whereKey((int) $sup)->exists()) {
                $errors[$key.'.supplier_id'] = 'Pick a supplier from the list.';
            }
            $date = $row['purchase_date'] ?? null;
            if ($date !== null && $date !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                $errors[$key.'.purchase_date'] = 'Purchase date must look like 2026-11-30.';
            }
            if (mb_strlen((string) ($row['order_number'] ?? '')) > 191) {
                $errors[$key.'.order_number'] = 'Order number is too long (max 191).';
            }
        }

        return $errors;
    }

    /** Apply edits and write one history entry per changed line. Returns changed-line count. */
    public static function apply(Request $request, Model $item): int
    {
        $input = $request->input(self::FIELD);
        if (! is_array($input) || $input === []) {
            return 0;
        }
        $lines = self::lines($item)->keyBy('id');
        $changedLines = 0;

        DB::transaction(function () use ($input, $lines, $item, &$changedLines) {
            foreach ($input as $id => $row) {
                $line = $lines->get((int) $id);
                if (! $line || ! is_array($row)) {
                    continue;
                }
                $order = $line->order;
                $meta = [];

                if (array_key_exists('price', $row)) {
                    $new = self::parsePrice($row['price']);
                    $old = $line->price === null ? null : (float) $line->price;
                    if ($new !== $old) {
                        $meta['purchase_cost'] = ['old' => $old, 'new' => $new];
                        $line->price = $new;
                        $line->save();
                    }
                }

                if ($order) {
                    $updates = [];
                    if (array_key_exists('supplier_id', $row)) {
                        $new = ($row['supplier_id'] === '' || $row['supplier_id'] === null) ? null : (int) $row['supplier_id'];
                        if ($new !== ($order->supplier_id === null ? null : (int) $order->supplier_id)) {
                            $meta['supplier_id'] = ['old' => $order->supplier_id, 'new' => $new];
                            $updates['supplier_id'] = $new;
                        }
                    }
                    if (array_key_exists('purchase_date', $row)) {
                        $new = ($row['purchase_date'] === '' || $row['purchase_date'] === null) ? null : (string) $row['purchase_date'];
                        $old = $order->purchase_date ? substr((string) $order->getRawOriginal('purchase_date'), 0, 10) : null;
                        if ($new !== $old) {
                            $meta['purchase_date'] = ['old' => $old, 'new' => $new];
                            $updates['purchase_date'] = $new;
                        }
                    }
                    if (array_key_exists('order_number', $row)) {
                        $new = trim((string) $row['order_number']);
                        $new = $new === '' ? null : $new;
                        if ($new !== $order->order_number) {
                            $meta['order_number'] = ['old' => $order->order_number, 'new' => $new];
                            $updates['order_number'] = $new;
                        }
                    }
                    if ($updates) {
                        $order->update($updates);
                    }
                }

                if ($meta) {
                    $changedLines++;
                    $log = new Actionlog;
                    $log->item_type = get_class($item);
                    $log->item_id = $item->getKey();
                    $log->created_by = auth()->id();
                    $log->log_meta = json_encode($meta);
                    $log->note = 'Purchase record #'.$line->id.' edited (qty '.$line->qty.')';
                    $log->logaction('update');
                }
            }
        });

        return $changedLines;
    }
}
