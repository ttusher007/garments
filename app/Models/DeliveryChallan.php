<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryChallan extends Model
{
    protected $fillable = [
        'challan_no', 'sales_order_id', 'buyer_id', 'commercial_invoice_id',
        'date', 'vehicle_no', 'destination', 'remarks', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** Buyer set directly on the challan (own-brand stock orders). */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CommercialInvoice::class, 'commercial_invoice_id');
    }

    /** The buyer this shipment actually goes to: challan override, else the order's buyer. */
    public function effectiveBuyer(): ?Buyer
    {
        return $this->buyer ?? $this->salesOrder->buyer;
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryChallanItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalQty(): int
    {
        return (int) $this->items->sum('qty');
    }
}
