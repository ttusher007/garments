<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterGroup extends Model
{
    protected $fillable = ['code', 'name', 'nature', 'pl_section', 'sort_order'];

    public function accountGroups(): HasMany
    {
        return $this->hasMany(AccountGroup::class);
    }

    public function isBalanceSheet(): bool
    {
        return in_array($this->nature, ['asset', 'liability', 'equity'], true);
    }

    public function isProfitLoss(): bool
    {
        return in_array($this->nature, ['income', 'expense'], true);
    }

    /** Side a normal balance for this nature sits on. */
    public function normalBalance(): string
    {
        return in_array($this->nature, ['asset', 'expense'], true) ? 'dr' : 'cr';
    }
}
