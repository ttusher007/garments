<?php

namespace App\Livewire\Concerns;

trait InteractsWithToasts
{
    /**
     * Fire a toast in the UI. $type: success | error | warning | info.
     */
    public function notify(string $message, string $type = 'success'): void
    {
        $this->dispatch('notify', type: $type, message: $message);
    }
}
