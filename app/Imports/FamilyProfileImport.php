<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class FamilyProfileImport implements WithMultipleSheets
{
    public ?FamiliesTemplateSheetImport $familiesSheet = null;

    public ?MembersTemplateSheetImport $membersSheet = null;

    public function sheets(): array
    {
        $this->familiesSheet = new FamiliesTemplateSheetImport;
        $this->membersSheet = new MembersTemplateSheetImport(function () {
            return $this->familiesSheet?->familiesByTemplateId ?? [];
        });

        return [
            0 => $this->familiesSheet,
            1 => $this->membersSheet,
        ];
    }

    /**
     * @return array<int, array{type: string, name: string, identifier: string, reason: string}>
     */
    public function getSkippedItems(): array
    {
        return $this->membersSheet?->skippedItems ?? [];
    }
}
