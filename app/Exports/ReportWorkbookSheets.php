<?php

namespace App\Exports;

final class ReportWorkbookSheets
{
    public static function summary(array $rows, array $data, array $moneyLabels): SalesReportArraySheet
    {
        $formats = [];
        foreach ($rows as $index => [$label]) {
            if (in_array($label, $moneyLabels, true)) {
                $row = $index + 2;
                $formats["B{$row}:B{$row}"] = SalesReportArraySheet::MONEY;
            }
        }
        foreach ($data['filterSummary'] as $label => $value) {
            $rows[] = [$label, $value, 'Filtro aplicado'];
        }
        $rows[] = ['Periodo de comparación', $data['comparisonPeriod'], 'Mismo número de días inmediatamente anterior'];

        return new SalesReportArraySheet('Resumen', ['Concepto', 'Valor', 'Detalle'], $rows, $formats);
    }

    public static function comparison(array $data): SalesReportArraySheet
    {
        $formats = ['E' => SalesReportArraySheet::PERCENT];
        $rows = [];
        foreach ($data['comparisonRows'] as $index => $metric) {
            $row = $index + 2;
            $formats["B{$row}:D{$row}"] = self::format($metric['unit']);
            $rows[] = [$metric['label'], $metric['current'], $metric['previous'], $metric['delta'], $metric['percent']];
        }

        return new SalesReportArraySheet('Comparación', ['Indicador', 'Actual', 'Anterior', 'Variación', 'Variación %'], $rows, $formats);
    }

    public static function format(string $unit): string
    {
        return match ($unit) {
            'money' => SalesReportArraySheet::MONEY,
            'percent' => SalesReportArraySheet::PERCENT,
            'quantity' => SalesReportArraySheet::QUANTITY,
            default => SalesReportArraySheet::COUNT,
        };
    }
}
