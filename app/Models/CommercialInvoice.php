<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommercialInvoice extends Model
{
    protected $fillable = [
        'invoice_no', 'buyer_id', 'lc_id', 'date', 'incoterm',
        'port_of_loading', 'port_of_discharge', 'status',
        'realized_date', 'realized_amount_usd', 'remarks', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'realized_date' => 'date',
        ];
    }

    public const STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Submitted to Bank',
        'realized' => 'Realized',
        'cancelled' => 'Cancelled',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function lc(): BelongsTo
    {
        return $this->belongsTo(Lc::class);
    }

    public function challans(): HasMany
    {
        return $this->hasMany(DeliveryChallan::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Invoice value in USD, derived from the bundled challans' items. */
    public function totalUsd(): float
    {
        return round($this->challans->sum(
            fn (DeliveryChallan $challan) => $challan->items->sum(fn ($line) => $line->qty * (float) $line->orderItem->unit_price)
        ), 2);
    }

    public function totalQty(): int
    {
        return (int) $this->challans->sum(fn (DeliveryChallan $challan) => $challan->totalQty());
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
