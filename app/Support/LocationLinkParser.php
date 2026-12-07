<?php

namespace App\Support;

use OpenLocationCode\OpenLocationCode;

class LocationLinkParser
{
    private const float DEFAULT_REF_LAT = 32.5149;

    private const float DEFAULT_REF_LNG = -117.0382;

    /**
     * Parse a location string (Plus Code, Google Maps URL, or "lat, lng") into coordinates and a map link.
     *
     * @return array{lat: ?float, lng: ?float, link: ?string}
     */
    public static function parse(?string $input): array
    {
        if ($input === null) {
            return self::emptyResult();
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return self::emptyResult();
        }

        if ($coords = self::parseDirectCoordinates($trimmed)) {
            $lat = round($coords['lat'], 8);
            $lng = round($coords['lng'], 8);

            return [
                'lat' => $lat,
                'lng' => $lng,
                'link' => 'https://www.google.com/maps/search/?api=1&query='.$lat.','.$lng,
            ];
        }

        if (str_starts_with(strtolower($trimmed), 'http')) {
            return self::parseGoogleMapsUrl($trimmed);
        }

        if ($coords = self::decodePlusCodeFromText($trimmed)) {
            return [
                'lat' => round($coords['lat'], 8),
                'lng' => round($coords['lng'], 8),
                'link' => 'https://www.google.com/maps/search/?api=1&query='.urlencode($trimmed),
            ];
        }

        return [
            'lat' => null,
            'lng' => null,
            'link' => $trimmed,
        ];
    }

    /**
     * @return array{lat: ?float, lng: ?float, link: ?string}
     */
    private static function emptyResult(): array
    {
        return [
            'lat' => null,
            'lng' => null,
            'link' => null,
        ];
    }

    /**
     * @return ?array{lat: float, lng: float}
     */
    private static function parseDirectCoordinates(string $text): ?array
    {
        if (! preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', $text, $matches)) {
            return null;
        }

        $lat = (float) $matches[1];
        $lng = (float) $matches[2];

        if (! self::isValidCoordinatePair($lat, $lng)) {
            return null;
        }

        return ['lat' => $lat, 'lng' => $lng];
    }

    /**
     * @return array{lat: ?float, lng: ?float, link: string}
     */
    private static function parseGoogleMapsUrl(string $url): array
    {
        $patterns = [
            '/@(-?\d+\.\d+),(-?\d+\.\d+)/',
            '/[?&](?:q|query|ll)=(-?\d+\.\d+),(-?\d+\.\d+)/',
            '/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $matches)) {
                $lat = (float) $matches[1];
                $lng = (float) $matches[2];

                if (self::isValidCoordinatePair($lat, $lng)) {
                    return [
                        'lat' => round($lat, 8),
                        'lng' => round($lng, 8),
                        'link' => $url,
                    ];
                }
            }
        }

        $queryString = parse_url($url, PHP_URL_QUERY);
        if (is_string($queryString)) {
            parse_str($queryString, $queryParams);
            $candidate = $queryParams['query'] ?? $queryParams['q'] ?? null;

            if (is_string($candidate) && ($coords = self::decodePlusCodeFromText($candidate))) {
                return [
                    'lat' => round($coords['lat'], 8),
                    'lng' => round($coords['lng'], 8),
                    'link' => $url,
                ];
            }
        }

        return [
            'lat' => null,
            'lng' => null,
            'link' => $url,
        ];
    }

    /**
     * @return ?array{lat: float, lng: float}
     */
    private static function decodePlusCodeFromText(string $text): ?array
    {
        if (! str_contains($text, '+')) {
            return null;
        }

        $candidate = strtoupper(trim($text));

        if (! OpenLocationCode::isValid($candidate)) {
            if (! preg_match('/([23456789CFGHJMPQRVWX]{2,8}\+[23456789CFGHJMPQRVWX]{0,3})/i', $text, $matches)) {
                return null;
            }

            $candidate = strtoupper($matches[1]);
            if (! OpenLocationCode::isValid($candidate)) {
                return null;
            }
        }

        try {
            $fullCode = OpenLocationCode::isShort($candidate)
                ? OpenLocationCode::recoverNearest($candidate, self::DEFAULT_REF_LAT, self::DEFAULT_REF_LNG)
                : $candidate;

            $area = OpenLocationCode::decode($fullCode);

            return [
                'lat' => $area->latitudeCenter,
                'lng' => $area->longitudeCenter,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private static function isValidCoordinatePair(float $lat, float $lng): bool
    {
        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
    }
}
