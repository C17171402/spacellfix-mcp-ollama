<?php

namespace App\Console\Commands;

use App\Services\Mcp\McpHttpClient;
use App\Services\OllamaService;
use Illuminate\Console\Command;
use RuntimeException;

class ChatMcpLocal extends Command
{
    protected $signature = 'mcp:chat
        {--mcp-url= : URL completa del servidor MCP (ej. http://127.0.0.1:8085/mcp)}
        {--ollama-url= : URL base del servidor Ollama local (ej. http://127.0.0.1:11434)}
        {--model= : Nombre del modelo local de Ollama (ej. qwen2.5:7b)}
        {--prompt= : Ejecuta una sola consulta no interactiva (opcional, útil para pruebas)}';

    protected $description = 'Cliente de chat en terminal que descubre herramientas vía MCP (ListToolsAsync) y conversa con Ollama local (CallToolAsync).';

    public function handle(McpHttpClient $mcpClient, OllamaService $ollamaService): int
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $mcpUrl = $this->resolverMcpUrl();
        $ollamaBaseUrl = $this->resolverOllamaUrl();
        $ollamaChatUrl = rtrim($ollamaBaseUrl, '/').'/api/chat';
        $model = $this->resolverModelo();
        $fuenteConfig = $this->resolverFuenteConfig();

        $this->newLine();
        $this->info('SpacellFix MCP Client');
        $this->line("LLM: {$model} · {$ollamaChatUrl}");
        $this->line("MCP: {$mcpUrl} · config: {$fuenteConfig}");
        $this->newLine();

        $this->comment('[Init] Cliente -> Servidor MCP (initialize + tools/list)');

        try {
            $init = $mcpClient->initializeAsync($mcpUrl);
            $this->line(sprintf(
                '  POST %s [initialize] -> %d (%d ms) · %s v%s',
                $mcpUrl,
                $mcpClient->lastHttpStatus(),
                $mcpClient->lastDurationMs(),
                $init['serverName'],
                $init['serverVersion'],
            ));

            $mcpTools = $mcpClient->listToolsAsync($mcpUrl);
            $this->line(sprintf(
                '  POST %s [tools/list] -> %d (%d ms) · %d herramientas:',
                $mcpUrl,
                $mcpClient->lastHttpStatus(),
                $mcpClient->lastDurationMs(),
                count($mcpTools),
            ));

            foreach ($mcpTools as $tool) {
                $this->line('    • '.$tool['name']);
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $ollamaTools = $mcpClient->convertirHerramientasParaOllama($mcpTools);
        $historial = [$this->mensajeSistema()];

        $promptUnico = $this->option('prompt');
        if (is_string($promptUnico) && trim($promptUnico) !== '') {
            $this->newLine();
            $this->line('> '.trim($promptUnico));
            $ok = $this->procesarConsulta(
                pregunta: trim($promptUnico),
                historial: $historial,
                ollamaTools: $ollamaTools,
                mcpClient: $mcpClient,
                ollamaService: $ollamaService,
                mcpUrl: $mcpUrl,
                ollamaChatUrl: $ollamaChatUrl,
                model: $model,
            );

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $this->newLine();

        while (true) {
            $entrada = $this->ask('>');

            if (! is_string($entrada)) {
                break;
            }

            $texto = trim($entrada);
            if ($texto === '') {
                continue;
            }

            $cmd = mb_strtolower($texto);
            if (in_array($cmd, ['salir', 'exit', 'quit'], true)) {
                break;
            }

            if (in_array($cmd, ['nueva', 'nuevo', 'reset', 'limpiar'], true)) {
                $historial = [$this->mensajeSistema()];
                $this->comment('[session reset]');
                $this->newLine();

                continue;
            }

            if ($cmd === 'herramientas') {
                try {
                    $mcpTools = $mcpClient->listToolsAsync($mcpUrl);
                    $ollamaTools = $mcpClient->convertirHerramientasParaOllama($mcpTools);
                    $this->comment(sprintf(
                        'POST %s  [tools/list]  %d (%d ms) · %d tools: %s',
                        $mcpUrl,
                        $mcpClient->lastHttpStatus(),
                        $mcpClient->lastDurationMs(),
                        count($mcpTools),
                        implode(', ', array_map(static fn (array $t): string => $t['name'], $mcpTools)),
                    ));
                } catch (RuntimeException $e) {
                    $this->error($e->getMessage());
                }
                $this->newLine();

                continue;
            }

            $this->procesarConsulta(
                pregunta: $texto,
                historial: $historial,
                ollamaTools: $ollamaTools,
                mcpClient: $mcpClient,
                ollamaService: $ollamaService,
                mcpUrl: $mcpUrl,
                ollamaChatUrl: $ollamaChatUrl,
                model: $model,
            );
            $this->newLine();
        }

        return self::SUCCESS;
    }

    /**
     * Ejecuta el ciclo completo LLM local <-> servidor MCP sin reglas if/else.
     *
     * @param  list<array<string, mixed>>  $historial
     * @param  list<array<string, mixed>>  $ollamaTools
     */
    private function procesarConsulta(
        string $pregunta,
        array &$historial,
        array $ollamaTools,
        McpHttpClient $mcpClient,
        OllamaService $ollamaService,
        string $mcpUrl,
        string $ollamaChatUrl,
        string $model,
    ): bool {
        $historialPrevio = $historial;
        $historial[] = [
            'role' => 'user',
            'content' => $pregunta,
        ];

        $maxRondas = $ollamaService->maxRondasHerramientas();

        for ($ronda = 1; $ronda <= $maxRondas; $ronda++) {
            $historial = $this->compactarHistorial($historial);
            $pasoLlm = $ronda === 1
                ? "[1] Cliente -> LLM local ({$model})..."
                : "[3] Herramienta (role=tool) -> LLM local ({$model})...";
            $this->comment($pasoLlm);
            $inicioLlm = microtime(true);

            try {
                $respuestaLlm = $ollamaService->chatOllamaEnUrl(
                    chatUrl: $ollamaChatUrl,
                    messages: $historial,
                    tools: $ollamaTools,
                    model: $model,
                    temperature: 0.2,
                    numPredict: 420,
                );
            } catch (RuntimeException $e) {
                $historial = $historialPrevio;
                $this->error($e->getMessage());

                return false;
            }

            $llmMs = (int) round((microtime(true) - $inicioLlm) * 1000);
            $toolCalls = $respuestaLlm['tool_calls'];
            $totalCalls = count($toolCalls);

            $detalleLlm = $totalCalls > 0
                ? "solicitó {$totalCalls} herramienta(s)"
                : 'respuesta lista';

            $this->line(sprintf(
                '  POST %s -> 200 (%d ms) · %s',
                $ollamaChatUrl,
                $llmMs,
                $detalleLlm,
            ));

            if ($toolCalls === []) {
                $textoFinal = $respuestaLlm['content'] !== ''
                    ? $respuestaLlm['content']
                    : '(sin respuesta)';

                $historial[] = [
                    'role' => 'assistant',
                    'content' => $textoFinal,
                ];

                $pasoFinal = $ronda === 1 ? '[2]' : '[4]';
                $this->newLine();
                $this->info("{$pasoFinal} LLM local ({$model}) -> Respuesta al usuario:");
                $this->line($textoFinal);

                return true;
            }

            $historial[] = [
                'role' => 'assistant',
                'content' => $respuestaLlm['content'],
                'tool_calls' => array_map(
                    static fn (array $tc): array => [
                        'function' => [
                            'name' => $tc['name'],
                            'arguments' => $tc['arguments'] === [] ? (object) [] : $tc['arguments'],
                        ],
                    ],
                    $toolCalls,
                ),
            ];

            foreach ($toolCalls as $idx => $tc) {
                $argsJson = json_encode($tc['arguments'], JSON_UNESCAPED_UNICODE);
                $etiquetaPaso = $totalCalls > 1 ? '[2.'.($idx + 1).']' : '[2]';
                $this->comment("{$etiquetaPaso} LLM local -> Llamada MCP -> Herramienta ({$tc['name']})...");

                try {
                    $mcpResult = $mcpClient->callToolAsync($mcpUrl, $tc['name'], $tc['arguments']);
                } catch (RuntimeException $e) {
                    $mcpResult = [
                        'ok' => false,
                        'is_error' => true,
                        'text' => json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE) ?: $e->getMessage(),
                        'duration_ms' => 0,
                    ];
                }

                $lineaMcp = sprintf(
                    '  POST %s [tools/call:%s] -> %d (%d ms) · %s · args=%s',
                    $mcpUrl,
                    $tc['name'],
                    $mcpClient->lastHttpStatus(),
                    $mcpResult['duration_ms'],
                    $mcpResult['is_error'] ? 'ERROR CONTROLADO' : 'OK',
                    $argsJson !== false ? $argsJson : '{}',
                );

                if ($mcpResult['is_error']) {
                    $this->warn($lineaMcp);
                } else {
                    $this->info($lineaMcp);
                }

                $compacto = preg_replace('/\s+/', ' ', trim($mcpResult['text'])) ?? trim($mcpResult['text']);
                $this->line('  Resultado (role=tool): '.$compacto);

                $historial[] = [
                    'role' => 'tool',
                    'name' => $tc['name'],
                    'content' => $mcpResult['text'],
                ];
            }
        }

        $this->warn('max_tool_rounds reached');

        return false;
    }

    /**
     * Mantiene el historial dentro de una ventana segura para el num_ctx del LLM local,
     * conservando siempre el system prompt y evitando mensajes 'tool' huérfanos.
     *
     * @param  list<array<string, mixed>>  $historial
     * @return list<array<string, mixed>>
     */
    private function compactarHistorial(array $historial, int $maxMensajesRecientes = 8): array
    {
        if (count($historial) <= $maxMensajesRecientes + 1) {
            return $historial;
        }

        $sistema = $historial[0];
        $recientes = array_slice($historial, -$maxMensajesRecientes);

        while ($recientes !== [] && (($recientes[0]['role'] ?? null) === 'tool' || isset($recientes[0]['tool_calls']))) {
            array_shift($recientes);
        }

        return [$sistema, ...$recientes];
    }

    /**
     * @return array{role: string, content: string}
     */
    private function mensajeSistema(): array
    {
        return [
            'role' => 'system',
            'content' => implode("\n", [
                'Eres el asistente técnico de SpacellFix en Culiacán, Sinaloa. Responde siempre en español claro y conciso.',
                'REGLAS:',
                '1. Para precios de reparación, estados de orden, cotizaciones formales o políticas del taller, SIEMPRE usa las herramientas MCP disponibles. Nunca inventes precios ni estados de orden.',
                '2. Al mostrar precios devueltos por MCP, respeta exactamente `total_final_mxn` (ya incluye refacción + instalación; jamás sumes la instalación dos veces).',
                '3. Si una herramienta MCP devuelve `ok: false` o un error de validación, explica claramente el error al usuario y dile cómo corregirlo (por ejemplo el formato correcto del folio o las calidades válidas).',
            ]),
        ];
    }

    private function resolverMcpUrl(): string
    {
        $opt = $this->option('mcp-url');
        if (is_string($opt) && trim($opt) !== '') {
            return trim($opt);
        }

        $protocol = (string) config('mcp.protocol', 'http');
        $host = (string) config('mcp.host', '127.0.0.1');
        $port = (int) config('mcp.port', 8085);
        $path = '/'.ltrim((string) config('mcp.path', '/mcp'), '/');

        return "{$protocol}://{$host}:{$port}{$path}";
    }

    private function resolverOllamaUrl(): string
    {
        $opt = $this->option('ollama-url');
        if (is_string($opt) && trim($opt) !== '') {
            return trim($opt);
        }

        return (string) config('mcp.llm_base_url', config('services.ollama.base_url', 'http://127.0.0.1:11434'));
    }

    private function resolverModelo(): string
    {
        $opt = $this->option('model');
        if (is_string($opt) && trim($opt) !== '') {
            return trim($opt);
        }

        return (string) config('mcp.llm_model', config('services.ollama.model', 'qwen2.5:7b'));
    }

    private function resolverFuenteConfig(): string
    {
        $base = (string) config('mcp.config_source', '.env / defaults');
        $cliUsado = is_string($this->option('mcp-url')) && trim($this->option('mcp-url')) !== ''
            || is_string($this->option('ollama-url')) && trim($this->option('ollama-url')) !== ''
            || is_string($this->option('model')) && trim($this->option('model')) !== '';

        return $cliUsado ? "{$base} + argumentos CLI" : $base;
    }
}
