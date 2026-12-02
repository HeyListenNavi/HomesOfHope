<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class FamilyProfileImport implements WithMultipleSheets
{
    public function sheets(): array
    {
        $familiesSheet = new FamiliesTemplateSheetImport;
        $membersSheet = new MembersTemplateSheetImport(function () use ($familiesSheet) {
            return $familiesSheet->familiesByTemplateId;
        });

        return [
            0 => $familiesSheet,
            1 => $membersSheet,
        ];
    }
}
