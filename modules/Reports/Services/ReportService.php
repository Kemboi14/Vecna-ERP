<?php

namespace Modules\Reports\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Support\Money;

/**
 * Management reports built from document lines (POS sales and sales invoices).
 *
 * Returns and credit notes are netted out line by line in proportion to the quantity
 * returned, so revenue, cost and margin match what was actually kept. Ledger-based
 * statements (P&L, balance sheet) live in the Finance module.
 */
class ReportService
{
    /**
     * Unified sold lines: one row per document line with net, vat, gross and cost after returns.
     */
    protected function soldLines(string $from, string $to, ?int $branchId = null): Builder
    {
        $parts = [];

        if (Schema::hasTable('sale_items')) {
            $parts[] = DB::table('sale_items as i')
                ->join('sales as d', 'd.id', '=', 'i.sale_id')
                ->whereNotIn('d.status', ['voided'])
                ->whereBetween('d.sold_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
                ->when($branchId, fn ($q) => $q->where('d.branch_id', $branchId))
                ->selectRaw("'pos' as channel, d.id as document_id, d.number as document_number, date(d.sold_at) as day,
                    d.customer_id, d.branch_id, i.product_id, i.description,
                    (i.quantity - i.qty_refunded) as quantity,
                    case when i.quantity = 0 then 0 else i.net * (i.quantity - i.qty_refunded) / i.quantity end as net,
                    case when i.quantity = 0 then 0 else i.vat * (i.quantity - i.qty_refunded) / i.quantity end as vat,
                    case when i.quantity = 0 then 0 else i.cost_total * (i.quantity - i.qty_refunded) / i.quantity end as cost");
        }

        if (Schema::hasTable('invoice_items')) {
            $parts[] = DB::table('invoice_items as i')
                ->join('invoices as d', 'd.id', '=', 'i.invoice_id')
                ->whereNotIn('d.status', ['draft', 'void'])
                ->whereBetween('d.issue_date', [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()])
                ->when($branchId, fn ($q) => $q->where('d.branch_id', $branchId))
                ->selectRaw("'invoice' as channel, d.id as document_id, d.number as document_number, d.issue_date as day,
                    d.customer_id, d.branch_id, i.product_id, i.description,
                    (i.quantity - i.quantity_credited) as quantity,
                    case when i.quantity = 0 then 0 else i.net_amount * (i.quantity - i.quantity_credited) / i.quantity end as net,
                    case when i.quantity = 0 then 0 else i.vat_amount * (i.quantity - i.quantity_credited) / i.quantity end as vat,
                    case when i.quantity = 0 then 0 else coalesce(i.cost_total, 0) * (i.quantity - i.quantity_credited) / i.quantity end as cost");
        }

        if ($parts === []) {
            return DB::query()->fromRaw('(select 1) as x')->whereRaw('1 = 0');
        }

        $union = array_shift($parts);

        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return DB::query()->fromSub($union, 'l');
    }

    /**
     * @return array{totals: array<string, float>, by_channel: Collection, by_day: Collection, by_payment: Collection}
     */
    public function salesSummary(string $from, string $to, ?int $branchId = null): array
    {
        $byChannel = $this->soldLines($from, $to, $branchId)
            ->groupBy('channel')
            ->selectRaw('channel, count(distinct document_id) as documents, sum(net) as net, sum(vat) as vat, sum(cost) as cost')
            ->get()
            ->map(fn ($r) => $this->withProfit($r));

        $byDay = $this->soldLines($from, $to, $branchId)
            ->groupBy('day')->orderBy('day')
            ->selectRaw('day, count(distinct document_number) as documents, sum(net) as net, sum(vat) as vat, sum(cost) as cost')
            ->get()
            ->map(fn ($r) => $this->withProfit($r));

        $totals = [
            'documents' => (int) $byChannel->sum('documents'),
            'net' => Money::round($byChannel->sum('net')),
            'vat' => Money::round($byChannel->sum('vat')),
            'gross' => Money::round($byChannel->sum('gross')),
            'cost' => Money::round($byChannel->sum('cost')),
            'profit' => Money::round($byChannel->sum('profit')),
        ];
        $totals['margin'] = $totals['net'] > 0 ? round($totals['profit'] / $totals['net'] * 100, 1) : 0.0;
        $totals['average_sale'] = $totals['documents'] > 0 ? Money::round($totals['gross'] / $totals['documents']) : 0.0;

        return [
            'totals' => $totals,
            'by_channel' => $byChannel,
            'by_day' => $byDay,
            'by_payment' => $this->posPayments($from, $to, $branchId),
        ];
    }

    /** POS takings by payment method (gross received, net of change). */
    public function posPayments(string $from, string $to, ?int $branchId = null): Collection
    {
        if (! Schema::hasTable('sale_payments')) {
            return collect();
        }

        return DB::table('sale_payments as p')
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->where('s.status', '!=', 'voided')
            ->whereBetween('s.sold_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
            ->when($branchId, fn ($q) => $q->where('s.branch_id', $branchId))
            ->groupBy('p.method')
            ->selectRaw('p.method, count(*) as count, sum(p.amount) as amount')
            ->orderByDesc('amount')
            ->get();
    }

    /** Quantity, revenue, cost and margin per product, best sellers first. */
    public function productPerformance(string $from, string $to, ?int $branchId = null, int $limit = 500): Collection
    {
        return DB::query()
            ->fromSub($this->soldLines($from, $to, $branchId)->whereNotNull('product_id'), 'l')
            ->leftJoin('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->groupBy('l.product_id', 'p.sku', 'p.name', 'c.name')
            ->selectRaw('l.product_id, p.sku, p.name, c.name as category, sum(l.quantity) as quantity, sum(l.net) as net, sum(l.vat) as vat, sum(l.cost) as cost')
            ->orderByDesc('net')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => $this->withProfit($r));
    }

    public function topCustomers(string $from, string $to, ?int $branchId = null, int $limit = 20): Collection
    {
        return DB::query()
            ->fromSub($this->soldLines($from, $to, $branchId)->whereNotNull('customer_id'), 'l')
            ->leftJoin('customers as c', 'c.id', '=', 'l.customer_id')
            ->groupBy('l.customer_id', 'c.code', 'c.name')
            ->selectRaw('l.customer_id, c.code, c.name, count(distinct l.document_number) as documents, sum(l.net) as net, sum(l.vat) as vat, sum(l.cost) as cost')
            ->orderByDesc('net')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => $this->withProfit($r));
    }

    /**
     * Stock on hand at average cost and at selling price, per product.
     */
    public function stockValuation(?int $locationId = null): Collection
    {
        return DB::table('products as p')
            ->leftJoin('stocks as s', function ($join) use ($locationId) {
                $join->on('s.product_id', '=', 'p.id');
                $locationId && $join->where('s.location_id', $locationId);
            })
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.type', 'stock')
            ->whereNull('p.deleted_at')
            ->groupBy('p.id', 'p.sku', 'p.name', 'c.name', 'p.cost_price', 'p.selling_price', 'p.reorder_level')
            ->selectRaw('p.id, p.sku, p.name, c.name as category, p.cost_price, p.selling_price, p.reorder_level, coalesce(sum(s.quantity), 0) as on_hand')
            ->orderBy('p.name')
            ->get()
            ->map(function ($r) {
                $r->on_hand = (float) $r->on_hand;
                $r->cost_value = Money::round($r->on_hand * (float) $r->cost_price);
                $r->retail_value = Money::round($r->on_hand * (float) $r->selling_price);

                return $r;
            });
    }

    /** Stock items with stock on hand but no sale since the cut-off date. */
    public function slowMovers(int $days = 60): Collection
    {
        $since = now()->subDays($days)->toDateString();
        $sold = $this->soldLines($since, now()->toDateString())->whereNotNull('product_id')->distinct()->pluck('product_id')->all();

        return $this->stockValuation()
            ->filter(fn ($r) => $r->on_hand > 0 && ! in_array($r->id, $sold))
            ->sortByDesc('cost_value')
            ->values();
    }

    /** @param list<string> $columns header => property */
    public static function csv(iterable $rows, array $columns): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys($columns));

        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($prop) => is_array($row) ? ($row[$prop] ?? '') : ($row->{$prop} ?? ''), array_values($columns)));
        }

        rewind($out);

        return (string) stream_get_contents($out);
    }

    protected function withProfit(object $row): object
    {
        foreach (['net', 'vat', 'cost'] as $key) {
            $row->{$key} = Money::round((float) ($row->{$key} ?? 0));
        }

        if (isset($row->quantity)) {
            $row->quantity = round((float) $row->quantity, 3);
        }

        $row->gross = Money::round($row->net + $row->vat);
        $row->profit = Money::round($row->net - $row->cost);
        $row->margin = $row->net > 0 ? round($row->profit / $row->net * 100, 1) : 0.0;

        return $row;
    }
}
