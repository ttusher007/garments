<?php

namespace App\Services;

use App\Models\AccountGroup;
use App\Models\Branch;
use App\Models\Journal;
use App\Models\Ledger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the financial statements from journals + ledger opening balances. Every figure is
 * derived from double-entry data, so the statements are auditable and self-consistent. All
 * methods accept an array of branch ids: one id = a single branch, many = consolidated.
 *
 * Convention: balances are computed as a signed debit amount (debit positive, credit negative).
 */
class AccountingReportService
{
    /**
     * Per-ledger movement (SUM debit - credit) within an optional [from, to] window, joined to
     * its group/master-group. Left join keeps ledgers with no movement (so opening balances and
     * empty accounts still appear).
     */
    private function ledgerRows(array $branchIds, ?string $from, ?string $to): Collection
    {
        $branchIds = $branchIds ?: [0];

        return collect(DB::table('ledgers as l')
            ->join('account_groups as ag', 'ag.id', '=', 'l.account_group_id')
            ->join('master_groups as mg', 'mg.id', '=', 'ag.master_group_id')
            ->leftJoin('journal_entries as je', 'je.ledger_id', '=', 'l.id')
            ->leftJoin('journals as j', function ($join) use ($from, $to) {
                // whereDate (not where) because the `date` column carries a time component on
                // some drivers (e.g. SQLite has no real DATE type), which would otherwise sort
                // after a plain 'Y-m-d' bound and silently exclude same-day vouchers.
                $join->on('j.id', '=', 'je.journal_id');
                if ($from) {
                    $join->whereDate('j.date', '>=', $from);
                }
                if ($to) {
                    $join->whereDate('j.date', '<=', $to);
                }
            })
            ->whereIn('l.branch_id', $branchIds)
            ->groupBy('l.id', 'l.branch_id', 'l.name', 'l.opening_balance', 'l.opening_balance_type',
                'l.account_group_id', 'ag.name', 'ag.master_group_id', 'mg.name', 'mg.nature', 'mg.pl_section', 'mg.sort_order')
            ->selectRaw('l.id as ledger_id, l.branch_id, l.name as ledger_name,
                l.opening_balance, l.opening_balance_type, l.account_group_id,
                ag.name as group_name, ag.master_group_id, mg.name as master_name,
                mg.nature, mg.pl_section, mg.sort_order,
                COALESCE(SUM(CASE WHEN j.id IS NULL THEN 0 ELSE je.debit - je.credit END), 0) as movement')
            ->get())
            ->map(function ($r) {
                $r->opening_signed = (float) $r->opening_balance * ($r->opening_balance_type === 'dr' ? 1 : -1);
                $r->movement = (float) $r->movement;

                return $r;
            });
    }

    /**
     * Profit & Loss for the period [from, to]. Returns a vertical statement:
     * Revenue − Cost of Sales = Gross Profit; + Other Income − Operating Expenses = Net Profit.
     */
    public function profitAndLoss(array $branchIds, ?string $from, string $to): array
    {
        $rows = $this->ledgerRows($branchIds, $from, $to)
            ->whereIn('nature', ['income', 'expense']);

        // Income shows as credit-positive, expense as debit-positive.
        $revenue = $this->groupSection($rows->where('nature', 'income')->where('pl_section', 'trading'), fn ($m) => -$m);
        $cogs = $this->groupSection($rows->where('nature', 'expense')->where('pl_section', 'trading'), fn ($m) => $m);
        $otherIncome = $this->groupSection($rows->where('nature', 'income')->where('pl_section', 'operating'), fn ($m) => -$m);
        $operatingExp = $this->groupSection($rows->where('nature', 'expense')->where('pl_section', 'operating'), fn ($m) => $m);

        $revenueTotal = $this->sumSection($revenue);
        $cogsTotal = $this->sumSection($cogs);
        $otherIncomeTotal = $this->sumSection($otherIncome);
        $operatingExpTotal = $this->sumSection($operatingExp);

        $grossProfit = $revenueTotal - $cogsTotal;
        $netProfit = $grossProfit + $otherIncomeTotal - $operatingExpTotal;

        return [
            'revenue' => $revenue, 'revenue_total' => $revenueTotal,
            'cogs' => $cogs, 'cogs_total' => $cogsTotal,
            'gross_profit' => $grossProfit,
            'other_income' => $otherIncome, 'other_income_total' => $otherIncomeTotal,
            'operating_expense' => $operatingExp, 'operating_expense_total' => $operatingExpTotal,
            'net_profit' => $netProfit,
        ];
    }

    /**
     * Balance Sheet as at $to — a position snapshot. Assets/liabilities/equity are cumulative
     * from opening up to $to, and the net profit carried to equity is likewise cumulative to $to
     * (this system has no year-end closing entries, so all earned profit lives in the income/
     * expense ledgers). $from is accepted only for the page header label; it must NOT scope the
     * net profit, otherwise pre-$from profit is dropped and the sheet won't balance.
     */
    public function balanceSheet(array $branchIds, ?string $from, string $to): array
    {
        $rows = $this->ledgerRows($branchIds, null, $to)
            ->map(function ($r) {
                $r->signed = $r->opening_signed + $r->movement; // cumulative debit-positive

                return $r;
            });

        $assets = $this->groupSectionSigned($rows->where('nature', 'asset'), fn ($s) => $s);
        $liabilities = $this->groupSectionSigned($rows->where('nature', 'liability'), fn ($s) => -$s);
        $equity = $this->groupSectionSigned($rows->where('nature', 'equity'), fn ($s) => -$s);

        $assetsTotal = $this->sumSection($assets);
        $liabilitiesTotal = $this->sumSection($liabilities);
        $equityTotal = $this->sumSection($equity);

        $netProfit = $this->profitAndLoss($branchIds, null, $to)['net_profit'];

        $equityAndLiabilities = $equityTotal + $netProfit + $liabilitiesTotal;
        $difference = round($assetsTotal - $equityAndLiabilities, 2);

        return [
            'assets' => $assets, 'assets_total' => $assetsTotal,
            'liabilities' => $liabilities, 'liabilities_total' => $liabilitiesTotal,
            'equity' => $equity, 'equity_total' => $equityTotal,
            'net_profit' => $netProfit,
            'equity_liabilities_total' => $equityAndLiabilities,
            'difference' => $difference,
            'balanced' => abs($difference) < 0.01,
        ];
    }

    /**
     * Net profit per branch — to show which branches are profitable and which are in loss.
     *
     * @return array<int, array{branch_id:int, name:string, net_profit:float}>
     */
    public function branchProfitSummary(array $branchIds, ?string $from, string $to): array
    {
        return collect($branchIds)
            ->map(fn ($id) => [
                'branch_id' => $id,
                'name' => Branch::whereKey($id)->value('name') ?? "Branch {$id}",
                'net_profit' => $this->profitAndLoss([$id], $from, $to)['net_profit'],
            ])
            ->all();
    }

    /**
     * Trial Balance — every ledger's closing balance as at $to, split into Dr/Cr columns.
     * Totals must tie (double-entry).
     */
    public function trialBalance(array $branchIds, string $to): array
    {
        $rows = $this->ledgerRows($branchIds, null, $to)
            ->map(function ($r) {
                $r->signed = $r->opening_signed + $r->movement;

                return $r;
            })
            ->filter(fn ($r) => abs($r->signed) > 0.001)
            ->map(fn ($r) => [
                'ledger' => $r->ledger_name,
                'group' => $r->group_name,
                'master' => $r->master_name,
                'sort' => $r->sort_order,
                'debit' => $r->signed > 0 ? round($r->signed, 2) : 0.0,
                'credit' => $r->signed < 0 ? round(-$r->signed, 2) : 0.0,
            ])
            ->sortBy([['sort', 'asc'], ['group', 'asc'], ['ledger', 'asc']])
            ->values();

        $totalDebit = round($rows->sum('debit'), 2);
        $totalCredit = round($rows->sum('credit'), 2);

        return [
            'lines' => $rows->all(),
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }

    /**
     * Day Book — all vouchers (with their entries) in a date range, chronologically.
     */
    public function dayBook(array $branchIds, string $from, string $to): Collection
    {
        return Journal::query()
            ->with(['entries.ledger', 'branch'])
            ->whereIn('branch_id', $branchIds ?: [0])
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderBy('date')->orderBy('id')
            ->get();
    }

    /**
     * Detailed ledger statement with opening, period rows (running balance) and closing.
     */
    public function ledgerStatement(int $ledgerId, ?string $from, string $to): array
    {
        $ledger = Ledger::with(['accountGroup.masterGroup', 'branch'])->findOrFail($ledgerId);

        // Movement strictly before the period start. With no start date there is no prior
        // period, so the opening is just the ledger's own opening balance.
        $priorMovement = $from ? (float) DB::table('journal_entries as je')
            ->join('journals as j', 'j.id', '=', 'je.journal_id')
            ->where('je.ledger_id', $ledgerId)
            ->whereDate('j.date', '<', $from)
            ->selectRaw('COALESCE(SUM(je.debit - je.credit), 0) as m')
            ->value('m') : 0.0;

        $opening = $ledger->openingSignedDebit() + $priorMovement;

        $entries = DB::table('journal_entries as je')
            ->join('journals as j', 'j.id', '=', 'je.journal_id')
            ->where('je.ledger_id', $ledgerId)
            ->when($from, fn ($q) => $q->whereDate('j.date', '>=', $from))
            ->whereDate('j.date', '<=', $to)
            ->orderBy('j.date')->orderBy('j.id')
            ->get(['j.id as journal_id', 'j.date', 'j.journal_no', 'j.voucher_type', 'j.narration as j_narration',
                'je.debit', 'je.credit', 'je.narration']);

        $journalIds = $entries->pluck('journal_id')->unique()->all();
        $opposites = $this->oppositeLedgerNamesByJournal($journalIds, $ledgerId);

        $running = $opening;
        $rows = $entries->map(function ($e) use (&$running, $opposites) {
            $running += (float) $e->debit - (float) $e->credit;
            $e->balance = $running;
            $e->display_narration = $this->formatLedgerDisplayNarration($e, $opposites[$e->journal_id] ?? []);

            return $e;
        });

        return [
            'ledger' => $ledger,
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
            'total_debit' => (float) $entries->sum('debit'),
            'total_credit' => (float) $entries->sum('credit'),
        ];
    }

    /**
     * Summary of every ledger in an account group (within the given branches): period debit,
     * credit and closing balance per ledger, plus group totals. Used by the Ledger Report's
     * "All ledgers" view. Closing = opening (incl. prior-period movement) + period debit − credit.
     *
     * @param  list<int>  $branchIds
     * @return array{group: AccountGroup, rows: Collection, total_debit: float, total_credit: float, total_closing: float}
     */
    public function accountGroupSummary(int $accountGroupId, array $branchIds, ?string $from, string $to): array
    {
        $group = AccountGroup::with('parent')->findOrFail($accountGroupId);

        $ledgers = Ledger::with('branch')
            ->where('account_group_id', $accountGroupId)
            ->whereIn('branch_id', $branchIds)
            ->orderBy('name')->get();

        $rows = $ledgers->map(function (Ledger $ledger) use ($from, $to) {
            $priorMovement = $from ? (float) DB::table('journal_entries as je')
                ->join('journals as j', 'j.id', '=', 'je.journal_id')
                ->where('je.ledger_id', $ledger->id)
                ->whereDate('j.date', '<', $from)
                ->selectRaw('COALESCE(SUM(je.debit - je.credit), 0) as m')
                ->value('m') : 0.0;

            $opening = $ledger->openingSignedDebit() + $priorMovement;

            $period = DB::table('journal_entries as je')
                ->join('journals as j', 'j.id', '=', 'je.journal_id')
                ->where('je.ledger_id', $ledger->id)
                ->when($from, fn ($q) => $q->whereDate('j.date', '>=', $from))
                ->whereDate('j.date', '<=', $to)
                ->selectRaw('COALESCE(SUM(je.debit), 0) as d, COALESCE(SUM(je.credit), 0) as c')
                ->first();

            $debit = (float) $period->d;
            $credit = (float) $period->c;

            return (object) [
                'ledger' => $ledger,
                'opening' => $opening,
                'debit' => $debit,
                'credit' => $credit,
                'closing' => $opening + $debit - $credit,
            ];
        });

        return [
            'group' => $group,
            'rows' => $rows,
            'total_debit' => (float) $rows->sum('debit'),
            'total_credit' => (float) $rows->sum('credit'),
            'total_closing' => (float) $rows->sum('closing'),
        ];
    }

    /**
     * @param  list<int>  $journalIds
     * @return array<int, list<string>>
     */
    private function oppositeLedgerNamesByJournal(array $journalIds, int $ledgerId): array
    {
        if ($journalIds === []) {
            return [];
        }

        $rows = DB::table('journal_entries as je')
            ->join('ledgers as l', 'l.id', '=', 'je.ledger_id')
            ->whereIn('je.journal_id', $journalIds)
            ->where('je.ledger_id', '!=', $ledgerId)
            ->orderBy('je.id')
            ->get(['je.journal_id', 'l.name']);

        $map = [];
        foreach ($rows as $row) {
            $map[$row->journal_id][] = $row->name;
        }

        return $map;
    }

    /**
     * @param  list<string>  $oppositeNames
     */
    private function formatLedgerDisplayNarration(object $row, array $oppositeNames): string
    {
        $parts = [];

        if ($oppositeNames !== []) {
            $parts[] = implode(', ', array_unique($oppositeNames));
        }

        $detail = trim((string) ($row->narration ?? ''));
        if ($detail === '') {
            $detail = trim((string) ($row->j_narration ?? ''));
        }

        if ($detail !== '') {
            $parts[] = $detail;
        }

        return $parts !== [] ? implode(' — ', $parts) : '—';
    }

    /**
     * Group P&L rows by account group, transforming each ledger's movement via $amountFn.
     *
     * @return array<int, array{group:string, amount:float, ledgers: array}>
     */
    private function groupSection(Collection $rows, callable $amountFn): array
    {
        return $rows->groupBy('account_group_id')
            ->map(fn ($group) => [
                'group' => $group->first()->group_name,
                'sort' => $group->first()->sort_order,
                'amount' => round($group->sum(fn ($r) => $amountFn($r->movement)), 2),
                'ledgers' => $group->map(fn ($r) => ['name' => $r->ledger_name, 'amount' => round($amountFn($r->movement), 2)])
                    ->filter(fn ($l) => abs($l['amount']) > 0.001)->values()->all(),
            ])
            ->filter(fn ($g) => abs($g['amount']) > 0.001)
            ->sortBy('sort')->values()->all();
    }

    private function groupSectionSigned(Collection $rows, callable $amountFn): array
    {
        return $rows->groupBy('account_group_id')
            ->map(fn ($group) => [
                'group' => $group->first()->group_name,
                'sort' => $group->first()->sort_order,
                'amount' => round($group->sum(fn ($r) => $amountFn($r->signed)), 2),
                'ledgers' => $group->map(fn ($r) => ['name' => $r->ledger_name, 'amount' => round($amountFn($r->signed), 2)])
                    ->filter(fn ($l) => abs($l['amount']) > 0.001)->values()->all(),
            ])
            ->filter(fn ($g) => abs($g['amount']) > 0.001)
            ->sortBy('sort')->values()->all();
    }

    private function sumSection(array $section): float
    {
        return round(array_sum(array_column($section, 'amount')), 2);
    }
}
