<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Journal;
use App\Models\Ledger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creates and updates balanced double-entry vouchers. Every journal must have >= 2 effective
 * lines, equal total debit and credit, and all ledgers belonging to the journal's branch.
 */
class JournalService
{
    private const PREFIX = [
        'receipt' => 'RV',
        'payment' => 'PV',
        'contra' => 'CV',
        'journal' => 'JV',
    ];

    public function generateNumber(int $branchId, string $voucherType): string
    {
        $prefix = self::PREFIX[$voucherType] ?? 'JV';
        $code = Branch::whereKey($branchId)->value('code') ?? $branchId;

        $seq = Journal::where('branch_id', $branchId)->where('voucher_type', $voucherType)->count() + 1;

        do {
            $no = sprintf('%s/%s/%05d', $prefix, $code, $seq);
            $seq++;
        } while (Journal::where('journal_no', $no)->exists());

        return $no;
    }

    /**
     * @param  array{branch_id:int,voucher_type:string,date:mixed,reference?:?string,narration?:?string,source?:string,source_id?:?int}  $header
     * @param  array<int, array{ledger_id:int,debit?:float,credit?:float,narration?:?string}>  $lines
     */
    public function post(array $header, array $lines, ?int $userId = null): Journal
    {
        $clean = $this->validate((int) $header['branch_id'], $lines);

        return DB::transaction(function () use ($header, $clean, $userId) {
            $journal = Journal::create([
                'branch_id' => $header['branch_id'],
                'journal_no' => $this->generateNumber((int) $header['branch_id'], $header['voucher_type']),
                'voucher_type' => $header['voucher_type'],
                'date' => Carbon::parse($header['date'])->toDateString(),
                'reference' => $header['reference'] ?? null,
                'narration' => $header['narration'] ?? null,
                'source' => $header['source'] ?? 'manual',
                'source_id' => $header['source_id'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $this->writeEntries($journal, $clean);

            return $journal;
        });
    }

    /**
     * Replace a journal's header and lines (branch and number are kept).
     */
    public function update(Journal $journal, array $header, array $lines, ?int $userId = null): Journal
    {
        $clean = $this->validate($journal->branch_id, $lines);

        return DB::transaction(function () use ($journal, $header, $clean, $userId) {
            $journal->update([
                'voucher_type' => $header['voucher_type'] ?? $journal->voucher_type,
                'date' => Carbon::parse($header['date'])->toDateString(),
                'reference' => $header['reference'] ?? null,
                'narration' => $header['narration'] ?? null,
                'updated_by' => $userId,
            ]);

            $journal->entries()->delete();
            $this->writeEntries($journal, $clean);

            return $journal;
        });
    }

    /**
     * Validate and return only the effective (non-zero) lines.
     *
     * @return array<int, array{ledger_id:int,debit:float,credit:float,narration:?string}>
     */
    public function validate(int $branchId, array $lines): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);

            if ($debit <= 0 && $credit <= 0) {
                continue; // empty line
            }
            if ($debit > 0 && $credit > 0) {
                throw new RuntimeException('A line cannot have both a debit and a credit amount.');
            }
            if (empty($line['ledger_id'])) {
                throw new RuntimeException('Each line must select a ledger.');
            }

            $clean[] = [
                'ledger_id' => (int) $line['ledger_id'],
                'debit' => $debit,
                'credit' => $credit,
                'narration' => $line['narration'] ?? null,
            ];
        }

        if (count($clean) < 2) {
            throw new RuntimeException('A voucher needs at least two lines.');
        }

        $totalDebit = array_sum(array_column($clean, 'debit'));
        $totalCredit = array_sum(array_column($clean, 'credit'));
        if (abs($totalDebit - $totalCredit) >= 0.005) {
            throw new RuntimeException('Total debit ('.number_format($totalDebit, 2).') must equal total credit ('.number_format($totalCredit, 2).').');
        }

        $ledgerIds = array_unique(array_column($clean, 'ledger_id'));
        $valid = Ledger::whereIn('id', $ledgerIds)->where('branch_id', $branchId)->count();
        if ($valid !== count($ledgerIds)) {
            throw new RuntimeException('All ledgers must belong to the selected branch.');
        }

        return $clean;
    }

    /** Remove a voucher and all of its lines. Does not touch linked source records. */
    public function delete(Journal $journal): void
    {
        DB::transaction(function () use ($journal) {
            $journal->entries()->delete();
            $journal->delete();
        });
    }

    private function writeEntries(Journal $journal, array $clean): void
    {
        foreach ($clean as $line) {
            $journal->entries()->create($line);
        }
    }
}
