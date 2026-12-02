<?php

namespace App\Exports;

use App\Enums\EducationLevel;
use App\Enums\IndigenousLanguage;
use App\Enums\MaritalStatus;
use App\Enums\Occupation;
use App\Enums\Relationship;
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

class FamilyProfileMembersTemplateSheet implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Integrantes';
    }

    public function headings(): array
    {
        return [
            'ID Familia (plantilla)*',
            'Rol familiar*',
            'Nombre(s)*',
            'Apellido paterno',
            'Apellido materno',
            'Fecha de nacimiento',
            'CURP',
            'Teléfono (WhatsApp)',
            'País de origen',
            'Estado de origen',
            'Ocupación',
            'Ingreso semanal',
            'Estado civil',
            'Nivel de estudios',
            'Grado',
            '¿Habla lengua indígena?',
            'Lengua indígena',
            '¿Está embarazada?',
            'Meses de embarazo',
            'Notas médicas',
            '¿Es responsable?',
            '¿Es dueño(a) del terreno?',
        ];
    }

    public function collection(): Collection
    {
        return new Collection([
            [
                'FAM-001',
                Relationship::Mother->getLabel(),
                'María',
                'Pérez',
                'López',
                '1990-05-20',
                '',
                '6641234567',
                'México',
                'Baja California',
                Occupation::Housewife->getLabel(),
                '0',
                MaritalStatus::Cohabiting->getLabel(),
                EducationLevel::MiddleSchool->getLabel(),
                '',
                'No',
                '',
                'No',
                '',
                '',
                'Sí',
                'No',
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

                $relLabels = array_map(fn (Relationship $c) => $c->getLabel(), Relationship::cases());
                $relList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $relLabels)).'"';

                $occLabels = [];
                foreach (Occupation::cases() as $c) {
                    $l = $c->getLabel();
                    if ($l !== null && $l !== '') {
                        $occLabels[] = $l;
                    }
                }
                $occList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', $s), $occLabels)).'"';

                $maritalLabels = array_map(fn (MaritalStatus $c) => $c->getLabel(), MaritalStatus::cases());
                $maritalList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $maritalLabels)).'"';

                $eduLabels = array_map(fn (EducationLevel $c) => $c->getLabel(), EducationLevel::cases());
                $eduList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $eduLabels)).'"';

                $langLabels = array_map(fn (IndigenousLanguage $c) => $c->getLabel(), IndigenousLanguage::cases());
                $langList = '"'.implode(',', array_map(fn ($s) => str_replace('"', '""', (string) $s), $langLabels)).'"';

                $this->applyListValidation($sheet, 'B2:B'.$highestRow, $relList);
                $this->applyListValidation($sheet, 'K2:K'.$highestRow, $occList);
                $this->applyListValidation($sheet, 'M2:M'.$highestRow, $maritalList);
                $this->applyListValidation($sheet, 'N2:N'.$highestRow, $eduList);
                $this->applyListValidation($sheet, 'P2:P'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'Q2:Q'.$highestRow, $langList);
                $this->applyListValidation($sheet, 'R2:R'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'U2:U'.$highestRow, $yesNoList);
                $this->applyListValidation($sheet, 'V2:V'.$highestRow, $yesNoList);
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
        $validation->setError('Selecciona un valor de la lista.');
        $validation->setFormula1($formula);
        $sheet->setDataValidation($range, $validation);
    }
}
