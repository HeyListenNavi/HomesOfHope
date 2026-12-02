<?php

namespace App\Imports\Support;

use App\Enums\Currency;
use App\Enums\EducationLevel;
use App\Enums\FamilyStatus;
use App\Enums\IndigenousLanguage;
use App\Enums\LandService;
use App\Enums\LandSize;
use App\Enums\MaritalStatus;
use App\Enums\Occupation;
use App\Enums\Relationship;

class LabelValueResolver
{
    public static function boolFrom(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return ((int) $value) === 1;
        }

        $value = mb_strtolower(trim((string) $value));

        return in_array($value, ['1', 'true', 'yes', 'si', 'sí', 'on', 'sí'], true);
    }

    public static function familyStatusFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof FamilyStatus) {
            return $value->value;
        }

        $raw = trim((string) $value);

        foreach (FamilyStatus::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0) {
                return $case->value;
            }
            if ($case->getLabel() !== null && strcasecmp($case->getLabel(), $raw) === 0) {
                return $case->value;
            }
        }

        return $raw;
    }

    public static function currencyFrom(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'mxn';
        }

        $raw = trim((string) $value);

        foreach (Currency::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0) {
                return $case->value;
            }
            $label = $case->getLabel() ?? '';
            if ($label !== '' && str_contains(mb_strtolower($label), mb_strtolower($raw))) {
                return $case->value;
            }
            if (strcasecmp($label, $raw) === 0) {
                return $case->value;
            }
        }

        $lower = mb_strtolower($raw);
        if (str_contains($lower, 'usd') || str_contains($lower, 'dólar') || str_contains($lower, 'dolar')) {
            return 'usd';
        }

        return 'mxn';
    }

    public static function landSizeFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = trim((string) $value);

        foreach (LandSize::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0 || strcasecmp($case->getLabel() ?? '', $raw) === 0) {
                return $case->value;
            }
        }

        return null;
    }

    public static function landServicesFrom(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', $value)));
        }

        $parts = array_map('trim', explode(',', (string) $value));
        $result = [];

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            $mapped = null;
            foreach (LandService::cases() as $case) {
                if (strcasecmp($case->value, $part) === 0) {
                    $mapped = $case->value;
                    break;
                }
                $label = $case->getLabel() ?? '';
                if ($label !== '' && strcasecmp($label, $part) === 0) {
                    $mapped = $case->value;
                    break;
                }
            }

            $lower = mb_strtolower($part);
            if ($mapped === null) {
                if (str_contains($lower, 'luz') || str_contains($lower, 'electric')) {
                    $mapped = LandService::Electricity->value;
                } elseif (str_contains($lower, 'agua')) {
                    $mapped = LandService::Water->value;
                } elseif (str_contains($lower, 'fosa') || str_contains($lower, 'septic')) {
                    $mapped = LandService::SepticTank->value;
                } elseif (str_contains($lower, 'drenaje') || str_contains($lower, 'sewage')) {
                    $mapped = LandService::Sewage->value;
                }
            }

            if ($mapped !== null && ! in_array($mapped, $result, true)) {
                $result[] = $mapped;
            }
        }

        return $result;
    }

    public static function relationshipFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = trim((string) $value);

        foreach (Relationship::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0) {
                return $case->value;
            }
        }

        $lower = mb_strtolower($raw);
        // Match common forms (with or without emoji)
        if (str_contains($lower, 'madre')) {
            return Relationship::Mother->value;
        }
        if (str_contains($lower, 'padre')) {
            return Relationship::Father->value;
        }
        if (str_contains($lower, 'hijo') || str_contains($lower, 'hija')) {
            return Relationship::Child->value;
        }
        if (str_contains($lower, 'abuelo') || str_contains($lower, 'abuela')) {
            return Relationship::Grandparent->value;
        }
        if (str_contains($lower, 'nieto') || str_contains($lower, 'nieta')) {
            return Relationship::Grandchild->value;
        }
        if (str_contains($lower, 'tutor') || str_contains($lower, 'tutora')) {
            return Relationship::Tutor->value;
        }
        if (str_contains($lower, 'otro') || str_contains($lower, 'otra')) {
            return Relationship::Other->value;
        }

        return null;
    }

    public static function maritalStatusFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string) $value);
        foreach (MaritalStatus::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0 || strcasecmp($case->getLabel() ?? '', $raw) === 0) {
                return $case->value;
            }
        }
        $lower = mb_strtolower($raw);
        if (str_contains($lower, 'solter')) {
            return MaritalStatus::Single->value;
        }
        if (str_contains($lower, 'casad')) {
            return MaritalStatus::Married->value;
        }
        if (str_contains($lower, 'divorci')) {
            return MaritalStatus::Divorced->value;
        }
        if (str_contains($lower, 'viud')) {
            return MaritalStatus::Widowed->value;
        }
        if (str_contains($lower, 'unión') || str_contains($lower, 'union') || str_contains($lower, 'libre') || str_contains($lower, 'cohabit')) {
            return MaritalStatus::Cohabiting->value;
        }

        return $raw;
    }

    public static function educationLevelFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string) $value);
        foreach (EducationLevel::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0 || strcasecmp($case->getLabel() ?? '', $raw) === 0) {
                return $case->value;
            }
        }
        $lower = mb_strtolower($raw);
        if (str_contains($lower, 'preescolar')) {
            return EducationLevel::Preschool->value;
        }
        if (str_contains($lower, 'ningun')) {
            return EducationLevel::None->value;
        }
        if (str_contains($lower, 'primaria')) {
            return EducationLevel::Elementary->value;
        }
        if (str_contains($lower, 'secundaria')) {
            return EducationLevel::MiddleSchool->value;
        }
        if (str_contains($lower, 'preparatoria') || str_contains($lower, 'bachiller')) {
            return EducationLevel::HighSchool->value;
        }
        if (str_contains($lower, 'universidad') || str_contains($lower, 'licenciatura')) {
            return EducationLevel::University->value;
        }

        return $raw;
    }

    public static function occupationFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string) $value);
        foreach (Occupation::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0 || strcasecmp($case->getLabel() ?? '', $raw) === 0) {
                return $case->value;
            }
        }

        return null;
    }

    public static function indigenousLanguageFrom(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string) $value);
        foreach (IndigenousLanguage::cases() as $case) {
            if (strcasecmp($case->value, $raw) === 0 || strcasecmp($case->getLabel() ?? '', $raw) === 0) {
                return $case->value;
            }
        }

        return $raw;
    }
}
