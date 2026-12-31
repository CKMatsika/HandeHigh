<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiAIService
{
    private ?string $apiKey;

    private string $baseUrl;

    private string $defaultModel;

    private int $timeout;

    private ?string $lastError = null;

    public function __construct()
    {
        $this->apiKey = config('services.gemini.key');
        $this->baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $this->defaultModel = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $this->timeout = (int) config('services.gemini.timeout', 30);
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Send a prompt to the Gemini API and return the text response.
     *
     * @param  array<string, mixed>  $generationConfig
     */
    public function ask(string $prompt, ?string $systemPrompt = null, ?string $model = null, array $generationConfig = []): ?string
    {
        $this->lastError = null;

        if (! $this->isConfigured()) {
            $this->lastError = 'Gemini API key is not configured.';

            return null;
        }

        $targetModel = $model ?: $this->defaultModel;
        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $prompt]],
                ],
            ],
        ];

        if (filled($systemPrompt)) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        if (! empty($generationConfig)) {
            $payload['generationConfig'] = $generationConfig;
        }

        try {
            $url = sprintf('%s/models/%s:generateContent?key=%s', $this->baseUrl, rawurlencode($targetModel), rawurlencode((string) $this->apiKey));
            $response = Http::acceptJson()
                ->timeout($this->timeout)
                ->post($url, $payload);

            $response->throw();

            return data_get($response->json(), 'candidates.0.content.parts.0.text');
        } catch (RequestException $e) {
            $status = $e->response?->status();
            $apiMessage = data_get($e->response?->json(), 'error.message') ?: $e->getMessage();
            $this->lastError = "Gemini API HTTP {$status}: {$apiMessage}";

            Log::warning('Gemini AI HTTP error', [
                'status' => $status,
                'message' => $apiMessage,
                'model' => $targetModel,
            ]);

            return null;
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();

            Log::warning('Gemini AI request failed', [
                'message' => $e->getMessage(),
                'model' => $targetModel,
            ]);

            return null;
        }
    }

    /**
     * Request a structured JSON response from Gemini AI.
     *
     * @return array<string, mixed>|null
     */
    public function json(string $prompt, ?string $systemPrompt = null, ?string $model = null): ?array
    {
        $content = $this->ask($prompt, $systemPrompt, $model, [
            'responseMimeType' => 'application/json',
        ]);

        if (! filled($content)) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($content)));
        $decoded = json_decode($cleaned, true);

        if (! is_array($decoded)) {
            $this->lastError = 'Gemini AI returned non-JSON content.';

            return null;
        }

        return $decoded;
    }

    /**
     * Send one or more inline images alongside a prompt and return a structured JSON response.
     * Images are sent in-memory and never persisted to disk.
     *
     * @param  array<int, array{mime_type: string, data: string}>  $images
     * @return array<string, mixed>|null
     */
    public function jsonWithImages(string $prompt, array $images, ?string $systemPrompt = null, ?string $model = null): ?array
    {
        $this->lastError = null;

        if (! $this->isConfigured()) {
            $this->lastError = 'Gemini API key is not configured.';

            return null;
        }

        $targetModel = $model ?: $this->defaultModel;
        $parts = [['text' => $prompt]];

        foreach ($images as $img) {
            if (empty($img['mime_type']) || empty($img['data'])) {
                continue;
            }
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $img['mime_type'],
                    'data' => $img['data'],
                ],
            ];
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
            ],
        ];

        if (filled($systemPrompt)) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        try {
            $url = sprintf('%s/models/%s:generateContent?key=%s', $this->baseUrl, rawurlencode($targetModel), rawurlencode((string) $this->apiKey));
            $response = Http::acceptJson()
                ->timeout(max(60, $this->timeout))
                ->post($url, $payload);

            $response->throw();

            $content = data_get($response->json(), 'candidates.0.content.parts.0.text');
            if (! filled($content)) {
                $this->lastError = 'Gemini Vision returned an empty response.';

                return null;
            }

            $cleaned = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim((string) $content)));
            $decoded = json_decode($cleaned, true);

            if (! is_array($decoded)) {
                $this->lastError = 'Gemini Vision returned non-JSON content.';

                return null;
            }

            return $decoded;
        } catch (RequestException $e) {
            $status = $e->response?->status();
            $apiMessage = data_get($e->response?->json(), 'error.message') ?: $e->getMessage();
            $this->lastError = "Gemini Vision HTTP {$status}: {$apiMessage}";

            Log::warning('Gemini Vision HTTP error', [
                'status' => $status,
                'message' => $apiMessage,
                'model' => $targetModel,
            ]);

            return null;
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();

            Log::warning('Gemini Vision request failed', [
                'message' => $e->getMessage(),
                'model' => $targetModel,
            ]);

            return null;
        }
    }
}
