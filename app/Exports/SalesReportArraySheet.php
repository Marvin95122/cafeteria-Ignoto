<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

class SalesReportArraySheet extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithEvents, WithCustomValueBinder, WithColumnFormatting, WithStrictNullComparison, WithCharts, WithDrawings
{
    public const MONEY = '"$"#,##0.00;[Red]-"$"#,##0.00';
    public const PERCENT = '0.0%';
    public const COUNT = '#,##0';
    public const QUANTITY = '#,##0.##';

    private string $title;
    private array $headings;
    private array $rows;

    public function __construct(
        string $title,
        array $headings,
        array $rows,
        private readonly array $formats = [],
        private readonly ?array $chart = null,
    )
    {
        $this->title = mb_substr($title, 0, 31);
        $this->headings = $headings;
        $this->rows = $rows;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnFormats(): array
    {
        return $this->formats;
    }

    public function drawings(): array
    {
        if ($this->title !== 'Resumen') {
            return [];
        }

        $logo = new Drawing;
        $logo->setName('IGNOTO Café');
        $logo->setPath(public_path(config('ignoto.logo')));
        $logo->setHeight(105);
        $logo->setCoordinates('E2');

        return [$logo];
    }

    public function charts(): array
    {
        if ($this->chart === null || $this->rows === []) {
            return [];
        }

        $sheet = "'".str_replace("'", "''", $this->title)."'!";
        $count = count($this->rows);
        $last = $count + 1;
        $categories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $sheet.'$A$2:$A$'.$last, null, $count)];
        $names = $series = [];
        $colors = [config('ignoto.colors.plum'), config('ignoto.colors.cocoa'), '49678C'];
        foreach ($this->chart['columns'] as $index => $column) {
            $names[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $sheet.'$'.$column.'$1', null, 1);
            $series[] = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_NUMBER,
                $sheet.'$'.$column.'$2:$'.$column.'$'.$last,
                null, $count, [], null, $colors[$index]
            );
        }

        $plot = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED,
            array_keys($series), $names, $categories, $series, DataSeries::DIRECTION_COL);
        $chart = new Chart('actividad', new Title($this->chart['title']), new Legend(Legend::POSITION_BOTTOM), new PlotArea(null, [$plot]));
        $chart->setTopLeftPosition($this->chart['anchor'].'2');
        $chart->setBottomRightPosition($this->chart['end'].'20');

        return [$chart];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => 'solid',
                    'startColor' => ['rgb' => config('ignoto.colors.plum')],
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $highestColumn = $sheet->getHighestColumn();
                $highestRow = $sheet->getHighestRow();

                if ($highestRow > 1) {
                    $sheet->setAutoFilter("A1:{$highestColumn}{$highestRow}");
                }
                $sheet->freezePane('A2');
                $sheet->getRowDimension(1)->setRowHeight(24);

                $sheet->getStyle("A1:{$highestColumn}1")->getAlignment()->setHorizontal('center');

                $sheet->getStyle("A1:{$highestColumn}{$highestRow}")
                    ->getBorders()
                    ->getAllBorders()
                    ->setBorderStyle('thin')
                    ->getColor()
                    ->setRGB('E5E7EB');

                for ($row = 2; $row <= $highestRow; $row++) {
                    if ($row % 2 === 0) {
                        $sheet->getStyle("A{$row}:{$highestColumn}{$row}")
                            ->getFill()
                            ->setFillType('solid')
                            ->getStartColor()
                            ->setRGB(config('ignoto.colors.cream'));
                    }
                }

                if ($this->title === 'Resumen') {
                    foreach (['A' => 33, 'B' => 42, 'C' => 68] as $column => $width) {
                        $sheet->getColumnDimension($column)->setAutoSize(false)->setWidth($width);
                    }
                    $sheet->getStyle("B2:C{$highestRow}")->getAlignment()->setWrapText(true);
                }
            },
        ];
    }
}
