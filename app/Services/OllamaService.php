<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaService
{
    public function baseUrl(): string
    {
        $url = config('services.ollama.base_url', 'http://127.0.0.1:11434');

        return rtrim(is_string($url) ? $url : 'http://127.0.0.1:11434', '/');
    }

    public function modeloPorDefecto(): string
    {
        $modelo = config('services.ollama.model', 'qwen2.5:7b');

        return is_string($modelo) && trim($modelo) !== '' ? trim($modelo) : 'qwen2.5:7b';
    }

    public function timeout(): int
    {
        $timeout = config('services.ollama.timeout', 180);

        return max(10, is_numeric($timeout) ? (int) $timeout : 180);
    }

    public function maxRondasHerramientas(): int
    {
        $rondas = config('services.ollama.max_tool_rounds', 4);

        return max(1, min(10, is_numeric($rondas) ? (int) $rondas : 4));
    }

    /**
     * Envía una conversación al endpoint /api/chat de Ollama local con soporte de tool calling.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{
     *     content: string,
     *     tool_calls: list<array{name: string, arguments: array<string, mixed>}>,
     *     model: string
     * }
     */
    public function chatOllamaEnUrl(
        string $chatUrl,
        array $messages,
        array $tools = [],
        ?string $model = null,
        float $temperature = 0.2,
        int $numPredict = 420,
    ): array {
        $modeloActivo = $model !== null && trim($model) !== '' ? trim($model) : $this->modeloPorDefecto();
        $timeout = $this->timeout();

        if (function_exists('set_time_limit')) {
            @set_time_limit(max(240, $timeout + 60));
        }

        $numCtxRaw = config('services.ollama.num_ctx', 3072);
        $numCtx = max(1024, min(8192, is_numeric($numCtxRaw) ? (int) $numCtxRaw : 3072));

        $payload = [
            'model' => $modeloActivo,
            'messages' => $messages,
            'stream' => false,
            'keep_alive' => '30m',
            'options' => [
                'temperature' => $temperature,
                'num_ctx' => $numCtx,
                'num_predict' => $numPredict,
            ],
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->post($chatUrl, $payload);
        } catch (ConnectionException $e) {
            throw new RuntimeException("No se pudo conectar con Ollama en {$chatUrl}: ".$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Ollama respondió con HTTP '.$response->status().': '.$response->body());
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Respuesta inválida de Ollama (JSON esperado).');
        }

        $message = is_array($json['message'] ?? null) ? $json['message'] : [];

        return [
            'content' => is_string($message['content'] ?? null) ? trim($message['content']) : '',
            'tool_calls' => $this->extraerToolCalls($message['tool_calls'] ?? null),
            'model' => is_string($json['model'] ?? null) ? $json['model'] : $modeloActivo,
        ];
    }

    /**
     * @return list<array{name: string, arguments: array<string, mixed>}>
     */
    private function extraerToolCalls(mixed $rawToolCalls): array
    {
        if (! is_array($rawToolCalls)) {
            return [];
        }

        /** @var list<array{name: string, arguments: array<string, mixed>}> $toolCalls */
        $toolCalls = [];
        foreach ($rawToolCalls as $call) {
            if (! is_array($call) || ! is_array($call['function'] ?? null)) {
                continue;
            }

            $fn = $call['function'];
            $name = is_string($fn['name'] ?? null) ? trim($fn['name']) : '';
            if ($name === '') {
                continue;
            }

            $rawArgs = $fn['arguments'] ?? [];
            $decoded = is_string($rawArgs) ? json_decode($rawArgs, true) : $rawArgs;

            /** @var array<string, mixed> $args */
            $args = is_array($decoded) ? $decoded : [];
            $toolCalls[] = [
                'name' => $name,
                'arguments' => $args,
            ];
        }

        return $toolCalls;
    }
}
