<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Journal extends Model
{
    protected $fillable = [
        'branch_id', 'journal_no', 'voucher_type', 'date', 'reference',
        'narration', 'source', 'source_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public const VOUCHER_TYPES = [
        'receipt' => 'Receipt',
        'payment' => 'Payment',
        'contra' => 'Contra',
        'journal' => 'Journal',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalDebit(): float
    {
        return (float) $this->entries->sum('debit');
    }

    public function totalCredit(): float
    {
        return (float) $this->entries->sum('credit');
    }

    public function isBalanced(): bool
    {
        return abs($this->totalDebit() - $this->totalCredit()) < 0.005;
    }

    public function voucherLabel(): string
    {
        return self::VOUCHER_TYPES[$this->voucher_type] ?? ucfirst($this->voucher_type);
    }
}
