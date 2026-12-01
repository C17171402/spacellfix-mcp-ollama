<?php

use App\Http\Controllers\Api\McpServerController;
use Illuminate\Support\Facades\Route;

$mcpPath = config('mcp.path', '/mcp');
$ruta = is_string($mcpPath) && trim($mcpPath) !== '' ? '/'.ltrim(trim($mcpPath), '/') : '/mcp';

Route::get($ruta, [McpServerController::class, 'estado'])->name('mcp.estado');
Route::post($ruta, [McpServerController::class, 'manejar'])->name('mcp.manejar');
