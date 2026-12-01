<?php

$jsonConfig = [];
$jsonPath = base_path('config/mcp.json');
if (is_file($jsonPath)) {
    $raw = file_get_contents($jsonPath);
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $jsonConfig = $decoded;
        }
    }
}

$mcpJson = is_array($jsonConfig['mcp'] ?? null) ? $jsonConfig['mcp'] : [];
$llmJson = is_array($jsonConfig['llm'] ?? null) ? $jsonConfig['llm'] : [];

$protocol = (string) env('MCP_PROTOCOL', is_string($mcpJson['protocol'] ?? null) ? $mcpJson['protocol'] : 'http');
$host = (string) env('MCP_HOST', is_string($mcpJson['host'] ?? null) ? $mcpJson['host'] : '127.0.0.1');
$port = (int) env('MCP_PORT', is_numeric($mcpJson['port'] ?? null) ? (int) $mcpJson['port'] : 8085);
$path = '/'.ltrim((string) env('MCP_PATH', is_string($mcpJson['path'] ?? null) ? $mcpJson['path'] : '/mcp'), '/');

return [
    'protocol' => $protocol !== '' ? $protocol : 'http',
    'host' => $host !== '' ? $host : '127.0.0.1',
    'port' => $port > 0 ? $port : 8085,
    'path' => $path,
    'timeout' => (int) env('MCP_TIMEOUT', 20),
    'server_name' => 'SpacellFix MCP Server',
    'server_version' => '1.0.0',
    'protocol_version' => '2025-03-26',
    'llm_base_url' => (string) env('OLLAMA_BASE_URL', is_string($llmJson['ollama_base_url'] ?? null) ? $llmJson['ollama_base_url'] : 'http://127.0.0.1:11434'),
    'llm_model' => (string) env('OLLAMA_MODEL', is_string($llmJson['model'] ?? null) ? $llmJson['model'] : 'qwen2.5:7b'),
    'config_source' => is_file($jsonPath) ? '.env + config/mcp.json' : '.env / defaults',
];
