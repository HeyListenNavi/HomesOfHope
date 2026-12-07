<?php

namespace App\Imports;

use App\Enums\LandService;
use App\Imports\Support\LabelValueResolver;
use App\Models\FamilyProfile;
use App\Support\LocationLinkParser;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class FamiliesTemplateSheetImport implements ToCollection
{
    /** @var array<string, FamilyProfile> */
    public array $familiesByTemplateId = [];

    public function collection(Collection $rows): void
    {
        $isFirst = true;
        foreach ($rows as $row) {
            if ($isFirst) {
                $isFirst = false;

                continue;
            }

            $arr = $row->toArray();
            $templateId = trim((string) ($arr[0] ?? ''));
            $familyName = trim((string) ($arr[1] ?? ''));

            if ($templateId === '' || $familyName === '') {
                continue;
            }

            $status = LabelValueResolver::familyStatusFrom($arr[2] ?? null) ?? 'new';

            $services = [];
            if (LabelValueResolver::boolFrom($arr[19] ?? null)) {
                $services[] = LandService::Electricity->value;
            }
            if (LabelValueResolver::boolFrom($arr[20] ?? null)) {
                $services[] = LandService::Water->value;
            }
            if (LabelValueResolver::boolFrom($arr[21] ?? null)) {
                $services[] = LandService::SepticTank->value;
            }
            if (LabelValueResolver::boolFrom($arr[22] ?? null)) {
                $services[] = LandService::Sewage->value;
            }

            $location = LocationLinkParser::parse($this->nullableString($arr[8] ?? null));

            $profile = new FamilyProfile([
                'family_name' => $familyName,
                'status' => $status,
                'opened_at' => $this->transformDate($arr[3] ?? null) ?? now(),
                'interviewer_name' => $this->nullableString($arr[4] ?? null),
                'land_city' => $this->nullableString($arr[5] ?? null),
                'land_colony' => $this->nullableString($arr[6] ?? null),
                'land_address' => $this->nullableString($arr[7] ?? null),
                'land_address_link' => $location['link'],
                'land_latitude' => $location['lat'],
                'land_longitude' => $location['lng'],
                'land_ownership_time' => $this->nullableString($arr[9] ?? null),
                'lives_on_land' => LabelValueResolver::boolFrom($arr[10] ?? null),
                'land_total_cost' => $this->nullableNumber($arr[11] ?? null),
                'land_down_payment' => $this->nullableNumber($arr[12] ?? null),
                'land_monthly_payment' => $this->nullableNumber($arr[13] ?? null),
                'land_currency' => LabelValueResolver::currencyFrom($arr[14] ?? null),
                'land_last_payment_date' => $this->transformDate($arr[15] ?? null),
                'land_is_up_to_date' => LabelValueResolver::boolFrom($arr[16] ?? null),
                'land_is_flat' => LabelValueResolver::boolFrom($arr[17] ?? null),
                'land_size' => LabelValueResolver::landSizeFrom($arr[18] ?? null),
                'land_services' => $services,
                'building_start_date' => $this->transformDate($arr[23] ?? null),
                'building_team' => $this->nullableString($arr[24] ?? null),
                'building_team_color' => $this->nullableString($arr[25] ?? null),
                'general_observations' => $this->nullableString($arr[26] ?? null),
            ]);

            $profile->save();
            $this->familiesByTemplateId[$templateId] = $profile;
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
