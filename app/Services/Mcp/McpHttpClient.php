<?php

namespace App\Services\Mcp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente MCP (Model Context Protocol · JSON-RPC 2.0 sobre HTTP).
 * Implementa el handshake initialize, descubrimiento (listToolsAsync) e invocación real (callToolAsync).
 */
class McpHttpClient
{
    private ?string $sessionId = null;

    private int $nextRequestId = 1;

    private int $lastHttpStatus = 200;

    private int $lastDurationMs = 0;

    public function lastHttpStatus(): int
    {
        return $this->lastHttpStatus;
    }

    public function lastDurationMs(): int
    {
        return $this->lastDurationMs;
    }

    private function timeout(): int
    {
        $val = config('mcp.timeout', 20);

        return max(3, is_numeric($val) ? (int) $val : 20);
    }

    /**
     * Ejecuta el handshake MCP (`initialize` + `notifications/initialized`).
     *
     * @return array{protocolVersion: string, serverName: string, serverVersion: string, sessionId: string|null}
     */
    public function initializeAsync(string $mcpUrl): array
    {
        $protocolVersion = is_string(config('mcp.protocol_version')) ? (string) config('mcp.protocol_version') : '2025-03-26';

        $response = $this->enviarJsonRpc($mcpUrl, 'initialize', [
            'protocolVersion' => $protocolVersion,
            'capabilities' => (object) [],
            'clientInfo' => [
                'name' => 'spacellfix-mcp-cli',
                'version' => '1.0.0',
            ],
        ]);

        // Notificación estándar MCP de inicialización completada.
        try {
            $req = Http::acceptJson()
                ->asJson()
                ->timeout($this->timeout())
                ->withHeaders($this->headersMcp());

            $req->post($mcpUrl, [
                'jsonrpc' => '2.0',
                'method' => 'notifications/initialized',
            ]);
        } catch (ConnectionException) {
            // La notificación es best-effort si ya respondió initialize.
        }

        $serverInfo = is_array($response['serverInfo'] ?? null) ? $response['serverInfo'] : [];

        return [
            'protocolVersion' => is_string($response['protocolVersion'] ?? null) ? $response['protocolVersion'] : $protocolVersion,
            'serverName' => is_string($serverInfo['name'] ?? null) ? $serverInfo['name'] : 'MCP Server',
            'serverVersion' => is_string($serverInfo['version'] ?? null) ? $serverInfo['version'] : '1.0.0',
            'sessionId' => $this->sessionId,
        ];
    }

    /**
     * Descubre dinámicamente las herramientas expuestas por el servidor MCP (`tools/list`).
     *
     * @return list<array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    public function listToolsAsync(string $mcpUrl): array
    {
        $result = $this->enviarJsonRpc($mcpUrl, 'tools/list', (object) []);
        $rawTools = is_array($result['tools'] ?? null) ? $result['tools'] : [];

        /** @var list<array{name: string, description: string, inputSchema: array<string, mixed>}> $tools */
        $tools = [];
        foreach ($rawTools as $tool) {
            if (! is_array($tool) || ! is_string($tool['name'] ?? null) || trim($tool['name']) === '') {
                continue;
            }

            /** @var array<string, mixed> $schema */
            $schema = is_array($tool['inputSchema'] ?? null)
                ? $tool['inputSchema']
                : ['type' => 'object', 'properties' => (object) []];

            $tools[] = [
                'name' => trim($tool['name']),
                'description' => is_string($tool['description'] ?? null) ? trim($tool['description']) : '',
                'inputSchema' => $schema,
            ];
        }

        return $tools;
    }

    /**
     * Invoca una herramienta real en el servidor MCP (`tools/call`).
     *
     * @param  array<string, mixed>  $arguments
     * @return array{ok: bool, is_error: bool, text: string, duration_ms: int}
     */
    public function callToolAsync(string $mcpUrl, string $toolName, array $arguments = []): array
    {
        $inicio = microtime(true);

        $result = $this->enviarJsonRpc($mcpUrl, 'tools/call', [
            'name' => $toolName,
            'arguments' => $arguments === [] ? (object) [] : $arguments,
        ]);

        $durationMs = (int) round((microtime(true) - $inicio) * 1000);
        $isError = (bool) ($result['isError'] ?? false);
        $contentBlocks = is_array($result['content'] ?? null) ? $result['content'] : [];

        $textos = [];
        foreach ($contentBlocks as $block) {
            if (is_array($block) && is_string($block['text'] ?? null)) {
                $textos[] = $block['text'];
            }
        }

        return [
            'ok' => ! $isError,
            'is_error' => $isError,
            'text' => implode("\n", $textos),
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * Convierte definiciones descubiertas por MCP (`tools/list`) al formato `tools` de Ollama `POST /api/chat`.
     *
     * @param  list<array{name: string, description: string, inputSchema: array<string, mixed>}>  $mcpTools
     * @return list<array<string, mixed>>
     */
    public function convertirHerramientasParaOllama(array $mcpTools): array
    {
        return array_map(
            static fn (array $tool): array => [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'],
                    'description' => $tool['description'],
                    'parameters' => $tool['inputSchema'],
                ],
            ],
            $mcpTools,
        );
    }

    /**
     * @param  array<string, mixed>|object  $params
     * @return array<string, mixed>
     */
    private function enviarJsonRpc(string $mcpUrl, string $method, array|object $params): array
    {
        $requestId = $this->nextRequestId++;
        $inicio = microtime(true);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout($this->timeout())
                ->withHeaders($this->headersMcp())
                ->post($mcpUrl, [
                    'jsonrpc' => '2.0',
                    'id' => $requestId,
                    'method' => $method,
                    'params' => $params,
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException("No se pudo conectar al servidor MCP en {$mcpUrl}: ".$e->getMessage(), 0, $e);
        }

        $this->lastHttpStatus = $response->status();
        $this->lastDurationMs = (int) round((microtime(true) - $inicio) * 1000);

        $headerSession = $response->header('Mcp-Session-Id');
        if ($headerSession !== '') {
            $this->sessionId = $headerSession;
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException("Respuesta no válida del servidor MCP (HTTP {$response->status()}).");
        }

        if (is_array($json['error'] ?? null)) {
            $msg = is_string($json['error']['message'] ?? null) ? $json['error']['message'] : 'Error JSON-RPC desconocido';
            $code = is_numeric($json['error']['code'] ?? null) ? (int) $json['error']['code'] : -32000;
            throw new RuntimeException("Error MCP ({$code}): {$msg}");
        }

        if (! $response->successful()) {
            throw new RuntimeException("El servidor MCP respondió HTTP {$response->status()}.");
        }

        $result = $json['result'] ?? [];

        return is_array($result) ? $result : [];
    }

    /**
     * @return array<string, string>
     */
    private function headersMcp(): array
    {
        $protocolVersion = is_string(config('mcp.protocol_version')) ? (string) config('mcp.protocol_version') : '2025-03-26';
        $headers = [
            'MCP-Protocol-Version' => $protocolVersion,
        ];

        if ($this->sessionId !== null && $this->sessionId !== '') {
            $headers['Mcp-Session-Id'] = $this->sessionId;
        }

        return $headers;
    }
}
