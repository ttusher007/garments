<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Production Progress</title>
    <style>
        body { font-family: sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 14px; margin-bottom: 2px; }
        .meta { color: #6b7280; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 3px 5px; text-align: right; }
        th { background: #f3f4f6; }
        td.text, th.text { text-align: left; }
        tfoot td { font-weight: bold; background: #f9fafb; }
    </style>
</head>
<body>
    <h1>Production Progress — Tabular</h1>
    <div class="meta">Generated {{ now()->format('d-M-Y H:i') }}</div>

    <table>
        <thead>
            <tr>
                <th class="text" rowspan="2">SL#</th>
                <th class="text" rowspan="2">Order #</th>
                <th class="text" rowspan="2">Style</th>
                <th class="text" rowspan="2">Color</th>
                <th rowspan="2">Order Qty</th>
                @foreach ($stages as $stage)
                    <th colspan="{{ $stage['is_finished_goods'] ? 3 : 2 }}">{{ $stage['name'] }}</th>
                @endforeach
                <th rowspan="2">Shipped</th>
            </tr>
            <tr>
                @foreach ($stages as $stage)
                    <th>Ord.</th>
                    <th>Done</th>
                    @if ($stage['is_finished_goods'])
                        <th>Ctn</th>
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr>
                    <td class="text">{{ $i + 1 }}</td>
                    <td class="text">{{ $row['order_no'] }}</td>
                    <td class="text">{{ $row['style_no'] }} — {{ $row['style_name'] }}</td>
                    <td class="text">{{ $row['color_name'] }}</td>
                    <td>{{ number_format($row['order_qty']) }}</td>
                    @foreach ($row['cells'] as $j => $cell)
                        <td>{{ number_format($cell['order_qty']) }}</td>
                        <td>{{ number_format($cell['done_qty']) }}</td>
                        @if ($stages[$j]['is_finished_goods'])
                            <td>{{ number_format($cell['cartons']) }}</td>
                        @endif
                    @endforeach
                    <td>{{ number_format($row['shipped_qty']) }}</td>
                </tr>
            @endforeach
        </tbody>
        @if ($totals !== [])
            <tfoot>
                <tr>
                    <td class="text" colspan="4">Total</td>
                    <td>{{ number_format($totals['order_qty']) }}</td>
                    @foreach ($totals['cells'] as $j => $cell)
                        <td>{{ number_format($cell['order_qty']) }}</td>
                        <td>{{ number_format($cell['done_qty']) }}</td>
                        @if ($stages[$j]['is_finished_goods'])
                            <td>{{ number_format($cell['cartons']) }}</td>
                        @endif
                    @endforeach
                    <td>{{ number_format($totals['shipped_qty']) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
