<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

final class ExecutiveOperationsExport implements WithMultipleSheets
{
    public function __construct(private readonly array $data) {}

    public function sheets(): array
    {
        $summary = [
            ['Reporte', $this->data['title'], $this->data['description']],
            ['Periodo analizado', $this->data['periodLabel'], 'Rango consultado'],
            ['Generado por', $this->data['generatedBy'], $this->data['generatedAt']],
        ];
        $moneyLabels = [];
        foreach ($this->data['metrics'] as $metric) {
            $summary[] = [$metric['label'], $metric['value'], $metric['note']];
            if ($metric['unit'] === 'money') {
                $moneyLabels[] = $metric['label'];
            }
        }
        $summary[] = ['Interpretación', $this->data['observation'], 'Alcance de los indicadores'];

        $chart = $this->data['chart'];
        $sheets = [
            ReportWorkbookSheets::summary($summary, $this->data, $moneyLabels),
            ReportWorkbookSheets::comparison($this->data),
            new SalesReportArraySheet('Actividad', ['Serie', 'Valor'], $chart['rows'],
                ['B' => ReportWorkbookSheets::format($chart['unit'])],
                ['title' => $chart['title'], 'columns' => ['B'], 'anchor' => 'D', 'end' => 'M']),
        ];

        foreach ($this->data['tables'] as $table) {
            $formats = [];
            foreach ($table['formats'] as $index => $format) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] = ReportWorkbookSheets::format($format);
            }
            $sheets[] = new SalesReportArraySheet($table['title'], $table['headings'], $table['rows'], $formats);
        }

        return $sheets;
    }
}
