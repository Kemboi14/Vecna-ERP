<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Finance\Models\Account;
use Modules\Inventory\Models\Product;

/**
 * Bill line.
 * - product: matched to a GRN line (clears GRNI), or received directly into stock on posting,
 *   or (service products) charged to account_id.
 * - expense: charged to account_id.
 * unit_cost excludes VAT; net_amount is after the line discount.
 */
class BillItem extends Model
{
    public const TYPE_PRODUCT = 'product';
    public const TYPE_EXPENSE = 'expense';

    public const TYPES = [
        self::TYPE_PRODUCT => 'Product',
        self::TYPE_EXPENSE => 'Expense / service',
    ];

    protected $attributes = [
        'line_no' => 1,
        'line_type' => self::TYPE_PRODUCT,
        'discount_percent' => 0,
        'tax_category' => 'standard',
        'net_amount' => 0,
        'vat_amount' => 0,
        'total_amount' => 0,
        'price_variance' => 0,
    ];

    protected $fillable = [
        'bill_id', 'line_no', 'line_type', 'product_id', 'account_id', 'purchase_order_item_id',
        'goods_received_item_id', 'description', 'quantity', 'unit_cost', 'discount_percent',
        'tax_category', 'net_amount', 'vat_amount', 'total_amount',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_cost' => 'decimal:4',
        'discount_percent' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'matched_value' => 'decimal:2',
        'price_variance' => 'decimal:2',
    ];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function goodsReceivedItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedItem::class);
    }

    public function isMatched(): bool
    {
        return $this->goods_received_item_id !== null;
    }

    public function isExpense(): bool
    {
        return $this->line_type === self::TYPE_EXPENSE;
    }
}
