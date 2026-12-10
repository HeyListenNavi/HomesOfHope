<?php

namespace App\Services\Whatsapp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WhatsappClient
{
    protected ?string $apiUrl;

    protected ?string $apiKey;

    protected ?string $wabaId;

    public function __construct()
    {
        $this->apiUrl = config('services.whatsapp.url');
        $this->apiKey = config('services.whatsapp.key');
        $this->wabaId = config('services.whatsapp.waba_id');
    }

    public function sendText(string $to, string $text): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->apiKey,
                'Content-Type' => 'application/json',
            ])->post("{$this->apiUrl}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'type' => 'text',
                'to' => $to,
                'text' => [
                    'body' => $text,
                ],
            ]);

            if ($response->successful()) {
                Log::info("Text message sent to {$to}.");

                return true;
            }

            Log::error("Error sending message to {$to}: ".$response->body());

            return false;
        } catch (\Exception $e) {
            Log::critical("Exception sending message to {$to}: ".$e->getMessage());

            return false;
        }
    }

    public function sendTemplate(string $to, string $templateName, string $languageCode, array $parameters = []): bool
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => $languageCode,
                ],
            ],
        ];

        if (! empty($parameters)) {
            $payload['template']['components'][] = [
                'type' => 'body',
                'parameters' => collect($parameters)->map(fn ($value, $key) => [
                    'type' => 'text',
                    'parameter_name' => $key,
                    'text' => $this->sanitizeTemplateParam((string) $value),
                ])->values()->toArray(),
            ];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->apiKey,
                'Content-Type' => 'application/json',
            ])->post("{$this->apiUrl}/messages", $payload);

            if ($response->successful()) {
                Log::info("Template {$templateName} sent to {$to}.");

                return true;
            }

            Log::error("Error sending template {$templateName} to {$to}: ".$response->body());

            return false;
        } catch (\Exception $e) {
            Log::critical("Exception sending template {$templateName} to {$to}: ".$e->getMessage());

            return false;
        }
    }

    public function getTemplateBody(string $templateName, string $languageCode): ?string
    {
        if (empty($this->wabaId) || empty($this->apiUrl) || empty($this->apiKey)) {
            return null;
        }

        $cacheKey = "whatsapp_template_{$this->wabaId}_{$templateName}_{$languageCode}";
        $cached = Cache::get($cacheKey);

        if (is_string($cached)) {
            return $cached;
        }

        $baseUrl = Str::beforeLast(rtrim($this->apiUrl, '/'), '/');

        if ($baseUrl === '') {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->apiKey,
            ])->get("{$baseUrl}/{$this->wabaId}/message_templates", [
                'name' => $templateName,
            ]);

            if (! $response->successful()) {
                Log::warning("Error fetching template {$templateName}: ".$response->body());

                return null;
            }

            $body = $this->extractTemplateBody($response->json('data', []), $languageCode);

            if ($body !== null) {
                Cache::put($cacheKey, $body, now()->addMinutes(5));
            }

            return $body;
        } catch (\Exception $e) {
            Log::warning("Exception fetching template {$templateName}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $templates
     */
    protected function extractTemplateBody(array $templates, string $languageCode): ?string
    {
        $approved = collect($templates)->filter(
            fn (array $template): bool => ($template['status'] ?? null) === 'APPROVED'
        );

        if ($approved->isEmpty()) {
            return null;
        }

        $langPrefix = Str::before($languageCode, '_');

        $matched = $approved->firstWhere('language', $languageCode)
            ?? $approved->first(
                fn (array $template): bool => Str::startsWith((string) ($template['language'] ?? ''), $langPrefix)
            )
            ?? $approved->first();

        $components = $matched['components'] ?? [];

        foreach ($components as $component) {
            if (strtoupper((string) ($component['type'] ?? '')) === 'BODY' && ! empty($component['text'])) {
                return (string) $component['text'];
            }
        }

        return null;
    }

    protected function sanitizeTemplateParam(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}
