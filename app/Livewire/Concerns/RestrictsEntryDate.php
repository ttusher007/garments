<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Carbon;

/**
 * Super admins may post vouchers on any date; everyone else is limited to today.
 */
trait RestrictsEntryDate
{
    public function getCanChangeEntryDateProperty(): bool
    {
        return auth()->user()->isSuperAdmin();
    }

    protected function todayDateString(): string
    {
        return Carbon::today()->toDateString();
    }

    /** Default date on mount — session value for super admins, today for everyone else. */
    protected function defaultEntryDate(?string $sessionKey = null): string
    {
        if (! $this->canChangeEntryDate) {
            return $this->todayDateString();
        }

        return $sessionKey
            ? session($sessionKey, $this->todayDateString())
            : $this->todayDateString();
    }

    /** @return array<string, list<string>> */
    protected function entryDateRules(string $field = 'date'): array
    {
        $rules = ['required', 'date'];

        if (! auth()->user()->isSuperAdmin()) {
            $rules[] = 'date_equals:'.$this->todayDateString();
        }

        return [$field => $rules];
    }

    protected function enforceTodayEntryDate(string $property): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            $this->{$property} = $this->todayDateString();
        }
    }
}
