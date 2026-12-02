<?php

namespace App\Imports;

use App\Imports\Support\LabelValueResolver;
use App\Models\FamilyMember;
use App\Models\FamilyProfile;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class MembersTemplateSheetImport implements ToCollection
{
    /** @var callable */
    protected $familiesResolver;

    public function __construct(callable $familiesResolver)
    {
        $this->familiesResolver = $familiesResolver;
    }

    public function collection(Collection $rows): void
    {
        $familiesByTemplateId = ($this->familiesResolver)();

        $isFirst = true;
        foreach ($rows as $row) {
            if ($isFirst) {
                $isFirst = false;

                continue;
            }

            $arr = $row->toArray();
            $templateId = trim((string) ($arr[0] ?? ''));
            $name = trim((string) ($arr[2] ?? ''));

            if ($templateId === '' || $name === '') {
                continue;
            }

            /** @var FamilyProfile|null $profile */
            $profile = $familiesByTemplateId[$templateId] ?? null;
            if (! $profile) {
                continue;
            }

            $birthDate = $this->transformDate($arr[5] ?? null);
            $weeklyIncome = $this->nullableNumber($arr[11] ?? null);
            $pregnancyMonths = $this->nullableInt($arr[18] ?? null);

            FamilyMember::create([
                'family_profile_id' => $profile->id,
                'name' => $name,
                'paternal_surname' => $this->nullableString($arr[3] ?? null),
                'maternal_surname' => $this->nullableString($arr[4] ?? null),
                'birth_date' => $birthDate,
                'curp' => $this->nullableString($arr[6] ?? null),
                'relationship' => LabelValueResolver::relationshipFrom($arr[1] ?? null),
                'phone' => $this->nullableString($arr[7] ?? null),
                'origin_country' => $this->nullableString($arr[8] ?? null) ?? 'México',
                'origin_state' => $this->nullableString($arr[9] ?? null),
                'occupation' => LabelValueResolver::occupationFrom($arr[10] ?? null),
                'weekly_income' => $weeklyIncome,
                'marital_status' => LabelValueResolver::maritalStatusFrom($arr[12] ?? null),
                'education_level' => LabelValueResolver::educationLevelFrom($arr[13] ?? null),
                'education_grade' => $this->nullableString($arr[14] ?? null),
                'speaks_indigenous_language' => LabelValueResolver::boolFrom($arr[15] ?? null),
                'indigenous_language' => LabelValueResolver::indigenousLanguageFrom($arr[16] ?? null),
                'is_pregnant' => LabelValueResolver::boolFrom($arr[17] ?? null),
                'pregnancy_months' => $pregnancyMonths,
                'medical_notes' => $this->nullableString($arr[19] ?? null),
                'is_responsible' => LabelValueResolver::boolFrom($arr[20] ?? null),
                'is_land_owner' => LabelValueResolver::boolFrom($arr[21] ?? null),
            ]);
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim((string) $value);

        return $s === '' ? null : $s;
    }

    private function nullableNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }

        return null;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    private function transformDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::instance(Date::excelToDateTimeObject($value));
            }

            return Carbon::parse((string) $value);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
