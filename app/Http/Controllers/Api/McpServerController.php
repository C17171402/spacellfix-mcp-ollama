<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Mcp\SpacellMcpServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Endpoint oficial MCP (Model Context Protocol · JSON-RPC 2.0 sobre Streamable HTTP).
 * Soporta GET (verificación de disponibilidad) y POST (initialize, notifications/initialized, ping, tools/list, tools/call).
 */
class McpServerController extends Controller
{
    public function __construct(
        private readonly SpacellMcpServerService $mcpServer,
    ) {}

    public function estado(Request $request): JsonResponse
    {
        $inicio = microtime(true);
        $herramientas = $this->mcpServer->listarHerramientas();

        $response = response()->json([
            'status' => 'ok',
            'transport' => 'streamable-http',
            'protocolVersion' => $this->mcpServer->protocolVersion(),
            'serverInfo' => [
                'name' => $this->mcpServer->serverName(),
                'version' => $this->mcpServer->serverVersion(),
            ],
            'endpoint' => $request->fullUrl(),
            'tools_count' => count($herramientas),
            'tools' => array_map(
                static fn (array $t): string => $t['name'],
                $herramientas,
            ),
        ], 200, [
            'MCP-Protocol-Version' => $this->mcpServer->protocolVersion(),
        ]);

        $this->logHttp($request, 200, $inicio, 'health tools='.count($herramientas));

        return $response;
    }

    public function manejar(Request $request): JsonResponse|Response
    {
        $inicio = microtime(true);
        $payload = $request->json()->all();
        if ($payload === []) {
            $payload = $request->all();
        }

        $jsonrpc = $payload['jsonrpc'] ?? null;
        $method = $payload['method'] ?? null;
        $id = $payload['id'] ?? null;
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

        $headers = [
            'MCP-Protocol-Version' => $this->mcpServer->protocolVersion(),
        ];

        $sessionId = $request->header('Mcp-Session-Id');
        if (is_string($sessionId) && trim($sessionId) !== '') {
            $headers['Mcp-Session-Id'] = trim($sessionId);
        }

        if ($jsonrpc !== '2.0' || ! is_string($method) || trim($method) === '') {
            $this->logHttp($request, 400, $inicio, 'invalid-jsonrpc');

            return $this->errorJsonRpc($id, -32600, 'Solicitud JSON-RPC 2.0 inválida (se requiere "jsonrpc": "2.0" y "method").', 400, $headers);
        }

        if ($method === 'notifications/initialized') {
            $this->logHttp($request, 202, $inicio, 'method=notifications/initialized');

            return response('', 202, $headers);
        }

        if ($method === 'initialize') {
            $headers['Mcp-Session-Id'] = $headers['Mcp-Session-Id'] ?? (string) Str::uuid();
            $this->logHttp($request, 200, $inicio, 'method=initialize session='.substr($headers['Mcp-Session-Id'], 0, 8));

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => $this->mcpServer->protocolVersion(),
                    'capabilities' => [
                        'tools' => [
                            'listChanged' => false,
                        ],
                    ],
                    'serverInfo' => [
                        'name' => $this->mcpServer->serverName(),
                        'version' => $this->mcpServer->serverVersion(),
                    ],
                ],
            ], 200, $headers);
        }

        if ($method === 'ping') {
            $this->logHttp($request, 200, $inicio, 'method=ping');

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => (object) [],
            ], 200, $headers);
        }

        if ($method === 'tools/list') {
            $tools = $this->mcpServer->listarHerramientas();
            $this->logHttp($request, 200, $inicio, 'method=tools/list tools='.count($tools));

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => $tools,
                ],
            ], 200, $headers);
        }

        if ($method === 'tools/call') {
            $toolName = $params['name'] ?? null;
            $arguments = $params['arguments'] ?? [];

            if (! is_string($toolName) || trim($toolName) === '') {
                $this->logHttp($request, 400, $inicio, 'method=tools/call error=missing-name');

                return $this->errorJsonRpc($id, -32602, 'El método tools/call requiere params.name.', 400, $headers);
            }

            if (! is_array($arguments)) {
                $this->logHttp($request, 400, $inicio, "method=tools/call tool={$toolName} error=invalid-args");

                return $this->errorJsonRpc($id, -32602, 'El parámetro params.arguments debe ser un objeto JSON.', 400, $headers);
            }

            /** @var array<string, mixed> $argsTipados */
            $argsTipados = $arguments;
            $resultado = $this->mcpServer->ejecutarHerramienta(trim($toolName), $argsTipados);
            $this->logHttp(
                $request,
                200,
                $inicio,
                sprintf('method=tools/call tool=%s isError=%s', trim($toolName), $resultado['isError'] ? 'true' : 'false'),
            );

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $resultado,
            ], 200, $headers);
        }

        $this->logHttp($request, 404, $inicio, "method={$method} error=unsupported");

        return $this->errorJsonRpc($id, -32601, "Método MCP no soportado: {$method}", 404, $headers);
    }

    private function logHttp(Request $request, int $status, float $inicio, string $detalle): void
    {
        if (PHP_SAPI !== 'cli-server') {
            return;
        }

        $ms = (int) round((microtime(true) - $inicio) * 1000);
        $linea = sprintf(
            "MCP %s %-4s /%s -> %d (%d ms) %s\n",
            now()->format('H:i:s'),
            $request->method(),
            ltrim($request->path(), '/'),
            $status,
            $ms,
            $detalle,
        );

        $stderr = @fopen('php://stderr', 'w');
        if ($stderr !== false) {
            fwrite($stderr, $linea);
            fclose($stderr);
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function errorJsonRpc(mixed $id, int $code, string $message, int $httpStatus, array $headers): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $httpStatus, $headers);
    }
}
