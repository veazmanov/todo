<?php

namespace App\Console\Terminal;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Inference
{
    private const ENDPOINT = 'https://inference.hetzner.com/v1/chat/completions';

    /**
     * @param  list<array{role: string, content: string}>  $history
     */
    public static function json(#[\SensitiveParameter] string $token, string $system, string $input, array $history = []): array
    {
        try {
            $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->post(self::ENDPOINT, [
                    'model' => config('todo.model'),
                    'reasoning_effort' => 'low',
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ...$history,
                        ['role' => 'user', 'content' => $input],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Cannot reach Hetzner Inference. Nothing saved.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Hetzner Inference returned HTTP '.$response->status().'. Check the token, model and usage cap.');
        }
        $content = $response->json('choices.0.message.content');
        $proposal = is_string($content) ? json_decode($content, true) : null;

        return is_array($proposal) ? $proposal : [];
    }
}
