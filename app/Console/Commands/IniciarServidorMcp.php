<?php

namespace App\Console\Commands;

use App\Services\Mcp\SpacellMcpServerService;
use Illuminate\Console\Command;

class IniciarServidorMcp extends Command
{
    protected $signature = 'mcp:serve
        {--host= : Host HTTP para el servidor MCP (por defecto MCP_HOST)}
        {--port= : Puerto HTTP para el servidor MCP (por defecto MCP_PORT)}';

    protected $description = 'Inicia el servidor MCP (Model Context Protocol) de SpacellFix por HTTP con host y puerto configurables.';

    public function handle(SpacellMcpServerService $mcpServer): int
    {
        $optHost = $this->option('host');
        $optPort = $this->option('port');

        $protocol = is_string(config('mcp.protocol')) && trim((string) config('mcp.protocol')) !== ''
            ? trim((string) config('mcp.protocol'))
            : 'http';
        $host = is_string($optHost) && trim($optHost) !== ''
            ? trim($optHost)
            : (string) config('mcp.host', '127.0.0.1');
        $port = is_numeric($optPort) && (int) $optPort > 0
            ? (int) $optPort
            : (int) config('mcp.port', 8085);
        $path = '/'.ltrim((string) config('mcp.path', '/mcp'), '/');

        $url = "{$protocol}://{$host}:{$port}{$path}";
        $herramientas = $mcpServer->listarHerramientas();

        $this->newLine();
        $this->info("{$mcpServer->serverName()} v{$mcpServer->serverVersion()} · MCP {$mcpServer->protocolVersion()}");
        $this->line("Endpoint: GET / POST {$url}");
        $this->line('Tools ('.count($herramientas).'): '.implode(', ', array_map(static fn (array $t): string => $t['name'], $herramientas)));
        $this->newLine();

        return $this->call('serve', [
            '--host' => $host,
            '--port' => (string) $port,
        ]);
    }
}
