<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiClient
{
    public function isConfigured(?string $overrideKey = null): bool
    {
        return filled($overrideKey ?: config('services.gemini.key'));
    }

    /**
     * Call Gemini generateContent and decode a JSON object response.
     *
     * @param  array<int, array<string, mixed>>  $inlineImages  Optional [['mime_type' => ..., 'data' => base64]]
     * @return array<string, mixed>
     */
    public function generateJson(
        string $systemPrompt,
        string $userPrompt,
        array $inlineImages = [],
        ?string $overrideKey = null,
        ?string $model = null,
        float $temperature = 0.2
    ): array {
        $apiKey = $overrideKey ?: config('services.gemini.key');
        if (! filled($apiKey)) {
            throw new RuntimeException(
                'Gemini API key is not configured. Add GEMINI_API_KEY to your .env file (or enter a session key in AI Settings).'
            );
        }

        $modelName = $model ?: config('services.gemini.model', 'gemini-2.5-flash');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $endpoint = "{$baseUrl}/models/{$modelName}:generateContent";

        $parts = [['text' => $userPrompt]];
        foreach ($inlineImages as $image) {
            if (! empty($image['data']) && ! empty($image['mime_type'])) {
                $parts[] = [
                    'inlineData' => [
                        'mimeType' => $image['mime_type'],
                        'data' => $image['data'],
                    ],
                ];
            }
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'responseMimeType' => 'application/json',
            ],
        ];

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($endpoint, $payload);

            if ($response->failed()) {
                $errorMsg = $response->json('error.message') ?? $response->body();
                throw new RuntimeException("Gemini API error ({$response->status()}): {$errorMsg}");
            }

            $text = $response->json('candidates.0.content.parts.0.text');
            if (! is_string($text) || trim($text) === '') {
                throw new RuntimeException('Gemini returned an empty response.');
            }

            return $this->decodeJsonText($text);
        } catch (RequestException $e) {
            throw new RuntimeException('Failed to connect to Gemini API: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJsonText(string $text): array
    {
        $cleaned = trim($text);
        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned) ?? $cleaned;
            $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;
            $cleaned = trim($cleaned);
        }

        $decoded = json_decode($cleaned, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{[\s\S]*\}/', $cleaned, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('Gemini returned invalid JSON: ' . json_last_error_msg());
    }
}
