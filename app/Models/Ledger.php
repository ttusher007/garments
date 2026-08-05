<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ledger extends Model
{
    protected $fillable = [
        'branch_id', 'account_group_id', 'name', 'code',
        'opening_balance', 'opening_balance_type', 'credit_limit', 'is_system', 'is_active',
        'contact_person', 'contact_number', 'email', 'address', 'area', 'district',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function accountGroup(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Cash-in-hand and bank account ledgers. */
    public function scopeCashOrBank(Builder $query): Builder
    {
        return $query->whereHas('accountGroup', fn ($q) => $q->whereIn('code', ['AG-CASH', 'AG-BANK']));
    }

    public function isCashOrBank(): bool
    {
        return in_array($this->accountGroup?->code, ['AG-CASH', 'AG-BANK'], true);
    }

    /** Opening balance expressed as a signed debit amount (debit positive). */
    public function openingSignedDebit(): float
    {
        return (float) $this->opening_balance * ($this->opening_balance_type === 'dr' ? 1 : -1);
    }

    public function isCustomer(): bool
    {
        return $this->accountGroup?->party_type === 'debtor';
    }

    public function isSupplier(): bool
    {
        return $this->accountGroup?->party_type === 'creditor';
    }
}
