<?php

namespace App\Exports;

use App\Enums\Currency;
use App\Enums\FamilyStatus;
use App\Enums\LandSize;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FamilyProfileFamiliesTemplateSheet implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Familias completas';
    }

    public function headings(): array
    {
        return [
            'ID Familia (plantilla)*',
            'Nombre de la Familia*',
            'Estatus actual',
            'Fecha de entrevista',
            'Entrevistador',
            'Ciudad del terreno',
            'Colonia del terreno',
            'Dirección exacta / Referencias',
            'Ubicación en Google Maps (código o enlace)',
            'Tiempo con el terreno',
            'Vive en el terreno',
            'Costo total del terreno',
            'Enganche del terreno',
            'Mensualidad del terreno',
            'Moneda del terreno',
            'Fecha del último pago',
            '¿Al corriente con el terreno?',
            'Terreno plano',
            'Medida del terreno',
            'Luz eléctrica',
            'Agua potable',
            'Fosa séptica',
            'Drenaje municipal',
            'Fecha de construcción',
            'Nombre del equipo',
            'Color del equipo',
            'Notas y Comentarios',
        ];
    }

    public function collection(): Collection
    {
        return new Collection([
            [
                'FAM-001',
                'Ejemplo Familia',
                FamilyStatus::New->getLabel(),
                '2026-01-15',
                'Entrevistador',
                'Tijuana',
                'Colonia Ejemplo',
                'Calle 1 #123',
                'https://maps.google.com/...',
                '2 años',
                'Sí',
                '50000',
                '5000',
                '1000',
                Currency::MXN->getLabel(),
                '2026-01-10',
                'Sí',
                'Sí',
                LandSize::Size16x20->getLabel(),
                'Sí',
                'Sí',
                'No',
                'No',
                '2026-02-01',
                'Equipo A',
                'Azul',
                'Observaciones de ejemplo',
            ],
        ]);
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '61b346'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $highestRow = 1000;
                $highestColumn = $sheet->getHighestColumn();

                $sheet->getRowDimension(1)->setRowHeight(36);
                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:'.$highestColumn.'1');

                $yesNoList = '"Sí,No"';
                $statusLabels = array_map(fn (FamilyStatus $c) => $c->getLabel(), FamilyStatus::cases());
                $statusList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $statusLabels)).'"';

                $currencyLabels = array_map(fn (Currency $c) => $c->getLabel(), Currency::cases());
                $currencyList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $currencyLabels)).'"';

                $landSizeLabels = array_map(fn (LandSize $c) => $c->getLabel(), LandSize::cases());
                $landSizeList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $landSizeLabels)).'"';

                // C: Estatus actual, K: Vive en el terreno, O: Moneda, Q: Al corriente, R: Terreno plano, S: Medida
                $this->applyListValidation($sheet, 'C2:C'.$highestRow, $statusList);
                $this->applyListValidation($sheet, 'K2:K'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'O2:O'.$highestRow, $currencyList);
                $this->applyListValidation($sheet, 'Q2:Q'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'R2:R'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'S2:S'.$highestRow, $landSizeList);
                // Servicios: T,U,V,W
                $this->applyListValidation($sheet, 'T2:T'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'U2:U'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'V2:V'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'W2:W'.$highestRow, $yesNoList);
            },
        ];
    }

    private function applyListValidation(Worksheet $sheet, string $range, string $formula): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setShowErrorMessage(true);
        $validation->setShowDropDown(true);
        $validation->setErrorTitle('Valor inválido');
        $validation->setError('Selecciona Sí o No.');
        $validation->setFormula1($formula);
        $sheet->setDataValidation($range, $validation);
    }
}
