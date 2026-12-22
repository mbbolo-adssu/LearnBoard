<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Calls the Claude Messages API over HTTP. The official anthropic-ai/sdk package can replace
 * this class later; AiService only depends on complete().
 */
class ClaudeDriver
{
    // USD per million tokens [input, output].
    private const PRICES = [
        'claude-opus-5-5' => [4.00, 20.00],
        'claude-sonnet-5-5' => [2.00, 10.00],
        'claude-haiku-5-5' => [0.10, 0.50],
    ];

    public function __construct(private string $apiKey, private string $model) {}

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{text: string, input_tokens: int, output_tokens: int, cost: float, model: string}
     */
    public function complete(string $system, array $messages, ?array $jsonSchema = null): array
    {
        $body = [
            'model' => $this->model,
            'max_tokens' => 16000,
            'system' => $system,
            'messages' => $messages,
            'output_config' => ['effort' => 'medium'],
            // Route to another model when a safety classifier declines, instead of failing.
            'fallbacks' => 'default',
        ];
        if ($jsonSchema) {
            $body['output_config']['format'] = ['type' => 'json_schema', 'schema' => $jsonSchema];
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => '2023-06-01',
                'anthropic-beta' => 'server-side-fallback-2026-07-01',
            ])->timeout(180)->retry(2, 1000, throw: false)->post('https://api.anthropic.com/v1/messages', $body);
        } catch (ConnectionException) {
            throw new AiUnavailable('Could not reach the AI service. Try again in a moment.');
        }

        if ($response->failed()) {
            $type = $response->json('error.type');
            throw new AiUnavailable(match ($type) {
                'authentication_error', 'permission_error' => 'The AI API key is not valid. An administrator can update it in Settings.',
                'rate_limit_error', 'overloaded_error' => 'The AI service is busy. Try again in a minute.',
                default => 'The AI request failed ('.($type ?? $response->status()).').',
            });
        }

        $data = $response->json();
        if (($data['stop_reason'] ?? null) === 'refusal') {
            throw new AiUnavailable('The AI declined this request.');
        }
        $text = collect($data['content'] ?? [])->where('type', 'text')->pluck('text')->implode("\n");
        $in = (int) ($data['usage']['input_tokens'] ?? 0);
        $out = (int) ($data['usage']['output_tokens'] ?? 0);
        $model = $data['model'] ?? $this->model;
        [$pi, $po] = self::PRICES[$model] ?? self::PRICES['claude-opus-5-5'];

        return ['text' => $text, 'input_tokens' => $in, 'output_tokens' => $out, 'cost' => ($in * $pi + $out * $po) / 1_000_000, 'model' => $model];
    }
}
