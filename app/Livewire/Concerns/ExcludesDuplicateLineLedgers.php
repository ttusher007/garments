<?php

namespace App\Livewire\Concerns;

use App\Models\Ledger;
use Illuminate\Support\Collection;

/**
 * Prevents the same ledger from appearing on more than one line (and optional header ledger).
 *
 * @property array<int, array{ledger_id:?int}> $lines
 */
trait ExcludesDuplicateLineLedgers
{
    /** @return array<int, int> */
    protected function normalizeFixedLedgerIds(?int ...$fixedLedgerIds): array
    {
        return array_values(array_filter(
            $fixedLedgerIds,
            fn (?int $id) => $id !== null && $id > 0
        ));
    }

    /** @return array<int, int> */
    protected function ledgerIdsUsedExceptLine(?int $exceptLineIndex, ?int ...$fixedLedgerIds): array
    {
        $ids = $this->normalizeFixedLedgerIds(...$fixedLedgerIds);

        foreach ($this->lines as $i => $line) {
            if ($exceptLineIndex !== null && $i === $exceptLineIndex) {
                continue;
            }
            $id = (int) ($line['ledger_id'] ?? 0);
            if ($id) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    protected function filterLedgersForLine(Collection $ledgers, ?int $lineIndex, ?int ...$fixedLedgerIds): Collection
    {
        $exclude = $this->ledgerIdsUsedExceptLine($lineIndex, ...$fixedLedgerIds);

        return $ledgers->whereNotIn('id', $exclude)->values();
    }

    protected function clearLinesMatchingLedger(?int $ledgerId): void
    {
        if (! $ledgerId) {
            return;
        }
        foreach ($this->lines as $i => $line) {
            if ((int) ($line['ledger_id'] ?? 0) === (int) $ledgerId) {
                $this->lines[$i]['ledger_id'] = null;
            }
        }
    }

    protected function clearDuplicateLineLedgers(int $changedLineIndex): void
    {
        $selected = (int) ($this->lines[$changedLineIndex]['ledger_id'] ?? 0);
        if (! $selected) {
            return;
        }
        foreach ($this->lines as $i => $line) {
            if ($i !== $changedLineIndex && (int) ($line['ledger_id'] ?? 0) === $selected) {
                $this->lines[$i]['ledger_id'] = null;
            }
        }
    }

    protected function handleLineLedgerPropertyUpdate(?string $property): void
    {
        if ($property && preg_match('/^lines\.(\d+)\.ledger_id$/', $property, $matches)) {
            $this->clearDuplicateLineLedgers((int) $matches[1]);
        }
    }

    protected function hasDuplicateLedgerSelections(?int ...$fixedLedgerIds): bool
    {
        $seen = $this->normalizeFixedLedgerIds(...$fixedLedgerIds);

        foreach ($this->lines as $line) {
            $id = (int) ($line['ledger_id'] ?? 0);
            if (in_array($id, $seen, true)) {
                return true;
            }
            $seen[] = $id;
        }

        return false;
    }

    protected function rejectDuplicateLedgerSelections(?int ...$fixedLedgerIds): bool
    {
        if (! $this->hasDuplicateLedgerSelections(...$fixedLedgerIds)) {
            return false;
        }

        $this->addError('lines', 'Each ledger may only appear once on this voucher.');

        return true;
    }
}
