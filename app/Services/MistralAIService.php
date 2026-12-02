<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MistralAIService
{
    private ?string $apiKey;

    private string $baseUrl;

    private string $defaultModel;

    private int $timeout;

    private ?string $lastError = null;

    public function __construct()
    {
        $this->apiKey = config('services.mistral.key');
        $this->baseUrl = rtrim((string) config('services.mistral.base_url', 'https://api.mistral.ai/v1'), '/');
        $this->defaultModel = (string) config('services.mistral.model', 'mistral-small-latest');
        $this->timeout = (int) config('services.mistral.timeout', 30);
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
     * Send a chat completion request to Mistral AI.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function chat(array $messages, ?string $model = null, array $options = []): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('Mistral AI API key is not configured.');
        }

        $payload = array_merge([
            'model' => $model ?: $this->defaultModel,
            'messages' => $messages,
        ], $options);

        $response = Http::baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeout)
            ->post('/chat/completions', $payload);

        $response->throw();

        return $response->json() ?? [];
    }

    /**
     * Convenience helper for a single prompt with an optional system prompt.
     *
     * @param  array<string, mixed>  $options
     */
    public function ask(string $prompt, ?string $systemPrompt = null, ?string $model = null, array $options = []): ?string
    {
        $this->lastError = null;

        if (! $this->isConfigured()) {
            $this->lastError = 'Mistral AI API key is not configured.';

            return null;
        }

        $messages = [];
        if (filled($systemPrompt)) {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

        try {
            $data = $this->chat($messages, $model, $options);

            return data_get($data, 'choices.0.message.content');
        } catch (RequestException $e) {
            $status = $e->response?->status();
            $apiMessage = data_get($e->response?->json(), 'message') ?: $e->getMessage();
            $this->lastError = "Mistral API HTTP {$status}: {$apiMessage}";

            Log::warning('Mistral AI HTTP error', [
                'status' => $status,
                'message' => $apiMessage,
                'model' => $model ?: $this->defaultModel,
            ]);

            return null;
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();

            Log::warning('Mistral AI request failed', [
                'message' => $e->getMessage(),
                'model' => $model ?: $this->defaultModel,
            ]);

            return null;
        }
    }

    /**
     * Request a structured JSON response from Mistral AI.
     *
     * @return array<string, mixed>|null
     */
    public function json(string $prompt, ?string $systemPrompt = null, ?string $model = null): ?array
    {
        $content = $this->ask($prompt, $systemPrompt, $model, [
            'response_format' => ['type' => 'json_object'],
        ]);

        if (! filled($content)) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($content)));
        $decoded = json_decode($cleaned, true);

        if (! is_array($decoded)) {
            $this->lastError = 'Mistral AI returned non-JSON content.';

            return null;
        }

        return $decoded;
    }

    /**
     * Check connectivity against Mistral's /models endpoint.
     */
    public function ping(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = Http::baseUrl($this->baseUrl)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout(10)
                ->get('/models');

            return $response->successful();
        } catch (Throwable $e) {
            Log::warning('Mistral AI ping failed', ['message' => $e->getMessage()]);

            return false;
        }
    }
}
