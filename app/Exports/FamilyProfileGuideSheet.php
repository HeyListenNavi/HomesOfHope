<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FamilyProfileGuideSheet implements FromCollection, ShouldAutoSize, WithEvents, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Guía de importación';
    }

    public function collection(): Collection
    {
        return new Collection([
            ['Guía de importación de familias e integrantes'],
            [''],
            ['1) Hojas'],
            ['Usa solo las hojas "Familias completas" e "Integrantes". No se importan fotos ni documentos.'],
            [''],
            ['2) Vinculación'],
            ['En "Familias completas" llena "ID Familia (plantilla)*" (ej. FAM-001). En "Integrantes" usa el mismo ID. Este ID no se guarda en la base de datos.'],
            [''],
            ['3) Valores'],
            ['Booleans: usa Sí o No (también se acepta 1/0, true/false, si/no). Fechas: YYYY-MM-DD o fecha de Excel.'],
            ['Estatus (Familias): etiquetas en español del sistema. Moneda: MXN ($) o USD ($). Servicios: marca Sí/No en cada columna de servicio.'],
            [''],
            ['4) Importación'],
            ['Se crean nuevos perfiles de familia y nuevos integrantes (no se actualizan existentes desde este archivo). Si un integrante tiene un ID de familia inexistente, se omite.'],
        ]);
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
                'alignment' => ['wrapText' => true],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->getColumnDimension('A')->setWidth(115);
                $sheet->getStyle('A1:A'.$sheet->getHighestRow())->getAlignment()->setWrapText(true);
                $sheet->getStyle('A1:A'.$sheet->getHighestRow())->getAlignment()->setVertical(Alignment::VERTICAL_TOP);

                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '61b346']],
                ]);
            },
        ];
    }
}
