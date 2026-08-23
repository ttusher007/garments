<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Flattens the pivoted progress report (stages -> [order_qty, done_qty] pairs, plus a trailing
 * Shipped column) into a single-header-row spreadsheet, since Maatwebsite's array export has no
 * native support for the two-row grouped header used on screen/PDF.
 */
class ProductionProgressTableExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles
{
    /**
     * @param  array{stages: Collection, rows: Collection, totals: array}  $data
     */
    public function __construct(private array $data) {}

    public function headings(): array
    {
        $headings = ['SL#', 'Order #', 'Style', 'Style Name', 'Color', 'Order Qty'];

        foreach ($this->data['stages'] as $stage) {
            $headings[] = $stage['name'].' — Order Qty';
            $headings[] = $stage['name'].' — Done Qty';
            if ($stage['is_finished_goods']) {
                $headings[] = $stage['name'].' — Cartons';
            }
        }

        $headings[] = 'Shipped';

        return $headings;
    }

    public function array(): array
    {
        $rows = [];

        foreach ($this->data['rows'] as $i => $row) {
            $line = [$i + 1, $row['order_no'], $row['style_no'], $row['style_name'], $row['color_name'], $row['order_qty']];

            foreach ($row['cells'] as $j => $cell) {
                $line[] = $cell['order_qty'];
                $line[] = $cell['done_qty'];
                if ($this->data['stages'][$j]['is_finished_goods']) {
                    $line[] = $cell['cartons'];
                }
            }

            $line[] = $row['shipped_qty'];

            $rows[] = $line;
        }

        $totals = $this->data['totals'];
        if ($totals !== []) {
            $totalLine = ['', '', '', '', 'Total', $totals['order_qty']];
            foreach ($totals['cells'] as $j => $cell) {
                $totalLine[] = $cell['order_qty'];
                $totalLine[] = $cell['done_qty'];
                if ($this->data['stages'][$j]['is_finished_goods']) {
                    $totalLine[] = $cell['cartons'];
                }
            }
            $totalLine[] = $totals['shipped_qty'];
            $rows[] = $totalLine;
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
