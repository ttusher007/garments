<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Collection;

trait ScopesToAccessibleBranches
{
    /**
     * Branch ids the current user may see. Super admins get every active branch;
     * everyone else only the branches they're assigned to. Filtering any query
     * by `whereIn('branch_id', $this->accessibleBranchIds())` enforces this uniformly.
     */
    protected function accessibleBranchIds(): Collection
    {
        return auth()->user()->accessibleBranches()->pluck('id');
    }
}
