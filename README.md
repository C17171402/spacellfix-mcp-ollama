# SpacellFix — Cliente y Servidor MCP con Ollama Local

En esta práctica implementé un servidor **MCP (Model Context Protocol)** sobre HTTP en Laravel (PHP) y un cliente de chat en consola conectado a **Ollama local** con el modelo `qwen2.5:7b`.

Las herramientas consultan y guardan datos reales de mi taller de reparación de celulares (**SpacellFix**), dejando que el modelo decida cuándo invocar cada herramienta sin usar `if/else`:

`Usuario -> Cliente chat -> Ollama (qwen2.5:7b) -> Llamada MCP -> Herramienta (BD) -> Ollama -> Respuesta`

---

## Herramientas disponibles en el servidor MCP

1. `consultar_precios_reparacion`: busca precios por modelo, servicio y calidad en la base de datos (sin exponer el costo interno de la pieza).
2. `consultar_estado_orden`: consulta el estado real de una reparación a partir de su folio (`SF-...`, `GAR-...` u `OS-...`).
3. `generar_cotizacion_formal`: guarda una cotización formal en la base de datos y regresa su folio y vigencia.
4. `consultar_politicas_taller`: devuelve horario, ubicación, diagnóstico gratuito, garantía y días de resguardo.

---

## Instalación y ejecución

### Requisitos
- PHP 8.3+ y Composer
- Ollama instalado en local
- SQLite (viene por defecto para correr rápido) o MySQL 8+

### 1. Instalar dependencias y configuración
```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Archivo de configuración de ejemplo (`config/mcp.example.json`, sin credenciales):

```json
{
    "mcp": {
        "protocol": "http",
        "host": "127.0.0.1",
        "port": 8085,
        "path": "/mcp"
    },
    "llm": {
        "ollama_base_url": "http://127.0.0.1:11434",
        "model": "qwen2.5:7b"
    }
}
```

### 2. Crear base de datos y cargar datos de prueba
El proyecto incluye la migración en `database/migrations/`, el seeder en `database/seeders/DatabaseSeeder.php` (con el catálogo del **iPhone 12** y folios de prueba como `SF-2UD5`) y un respaldo SQL en `database/spacellfix_demo.sql`.

```powershell
New-Item -ItemType File -Path database\database.sqlite -Force
php artisan migrate --seed
```

*(Si prefieres usar MySQL, solo descomenta las líneas de `DB_CONNECTION=mysql` en `.env` y ejecuta `php artisan migrate --seed`).*

### 3. Preparar el modelo local en Ollama
```powershell
ollama pull qwen2.5:7b
ollama serve
```

### 4. Iniciar servidor MCP (Terminal 1) y chat (Terminal 2)
```powershell
# Terminal 1 - Servidor MCP
php artisan mcp:serve

# Terminal 2 - Cliente chat
php artisan mcp:chat
```

---

## Evidencias (flujo completo con Apple iPhone 12)

### 1. Servidor MCP iniciado y accesible en su URL

Las rutas `GET` (estado) y `POST` (JSON-RPC 2.0) están definidas en `routes/mcp.php`:

```php
// routes/mcp.php
Route::get($ruta, [McpServerController::class, 'estado'])->name('mcp.estado');
Route::post($ruta, [McpServerController::class, 'manejar'])->name('mcp.manejar');
```

Al entrar a `http://127.0.0.1:8085/mcp` con el servidor encendido responde `200 OK`:

```json
{
  "status": "ok",
  "transport": "streamable-http",
  "protocolVersion": "2025-03-26",
  "serverInfo": {
    "name": "SpacellFix MCP Server",
    "version": "1.0.0"
  },
  "endpoint": "http://127.0.0.1:8085/mcp",
  "tools_count": 4,
  "tools": [
    "consultar_precios_reparacion",
    "consultar_estado_orden",
    "generar_cotizacion_formal",
    "consultar_politicas_taller"
  ]
}
```

---

### 2 y 3. Cliente mostrando modelo/URLs y descubriendo herramientas MCP

Al arrancar `php artisan mcp:chat`, el cliente imprime el modelo (`qwen2.5:7b`), la URL de Ollama (`http://127.0.0.1:11434/api/chat`) y la URL del servidor MCP (`http://127.0.0.1:8085/mcp`), y descubre las 4 herramientas con `initialize` + `tools/list`:

```php
// app/Services/Mcp/McpHttpClient.php
public function listToolsAsync(string $mcpUrl): array
{
    $result = $this->enviarJsonRpc($mcpUrl, 'tools/list', (object) []);
    $rawTools = is_array($result['tools'] ?? null) ? $result['tools'] : [];
    // ...
}
```

```powershell
SpacellFix MCP Client
LLM: qwen2.5:7b · http://127.0.0.1:11434/api/chat
MCP: http://127.0.0.1:8085/mcp · config: .env / defaults

[Init] Cliente -> Servidor MCP (initialize + tools/list)
  POST http://127.0.0.1:8085/mcp [initialize] -> 200 (60 ms) · SpacellFix MCP Server v1.0.0
  POST http://127.0.0.1:8085/mcp [tools/list] -> 200 (9 ms) · 4 herramientas:
    • consultar_precios_reparacion
    • consultar_estado_orden
    • generar_cotizacion_formal
    • consultar_politicas_taller
```

---

### 4. Conversación completa sobre iPhone 12 (consulta de precios, cotización y orden existente)

Cuando `qwen2.5:7b` devuelve `tool_calls`, el cliente en `ChatMcpLocal.php` manda `tools/call` al servidor MCP, agrega el JSON al historial como `role => 'tool'` y vuelve a consultar a Ollama:

```php
// app/Console/Commands/ChatMcpLocal.php
foreach ($toolCalls as $idx => $tc) {
    $mcpResult = $mcpClient->callToolAsync($mcpUrl, $tc['name'], $tc['arguments']);

    $historial[] = [
        'role' => 'tool',
        'name' => $tc['name'],
        'content' => $mcpResult['text'],
    ];
}
```

#### A) Consultar centro de carga de un iPhone 12
- **Usuario:** `¿Cuánto cuesta cambiar el centro de carga de un iPhone 12?`
- **Llamada MCP:** `POST http://127.0.0.1:8085/mcp [tools/call:consultar_precios_reparacion] -> 200 (103 ms)` con `{"modelo":"iPhone 12","servicio":"centro de carga"}`
- **Resultado devuelto desde la base de datos (`role=tool`):**

```json
{
  "ok": true,
  "moneda": "MXN",
  "total_encontrados": 2,
  "opciones": [
    {
      "modelo_dispositivo_id": 1,
      "catalogo_precio_id": 4,
      "modelo": "Apple iPhone 12",
      "servicio": "Cambio de pin de carga (microsoldadura)",
      "calidad": "MICROSOLDADURA",
      "total_final_mxn": "495.00",
      "tiempo_estimado_horas": 2,
      "garantia_dias": 30
    },
    {
      "modelo_dispositivo_id": 1,
      "catalogo_precio_id": 5,
      "modelo": "Apple iPhone 12",
      "servicio": "Cambio de placa / flex de carga (subplaca completa)",
      "calidad": "OEM",
      "total_final_mxn": "600.00",
      "tiempo_estimado_horas": 1,
      "garantia_dias": 30
    }
  ]
}
```

- **Respuesta final de `qwen2.5:7b`:**
  > Para el iPhone 12, hay dos opciones:
  > 1. **Cambio de pin de carga (microsoldadura):** `$495.00 MXN` (2 horas, 30 días de garantía).
  > 2. **Cambio de placa / flex de carga (subplaca completa):** `$600.00 MXN` (1 hora, 30 días de garantía).

#### B) Confirmar la opción 2 y generar cotización formal para el mismo iPhone 12
Al responder `2` y confirmar `si`, el modelo toma los IDs del turno anterior e invoca `generar_cotizacion_formal`, guardando el registro real en base de datos:

![Generación de cotización formal para iPhone 12 en terminal](docs/evidencias/cotizacion-iphone12-terminal.jpg)

#### C) Consultar una reparación existente del mismo iPhone 12 (`SF-2UD5`)
- **Usuario:** `¿Cómo va mi reparación con folio SF-2UD5?`
- **Llamada MCP:** `POST http://127.0.0.1:8085/mcp [tools/call:consultar_estado_orden] -> 200 (39 ms)` con `{"folio":"SF-2UD5"}`
- **Resultado desde la base de datos (`role=tool`):**

```json
{
  "ok": true,
  "folio": "SF-2UD5",
  "tipo_servicio": "Reparación",
  "estado": "EN_REPARACION",
  "etapa_corta": "Reparación",
  "estado_descripcion": "En mesa de reparación",
  "modelo": "Apple iPhone 12",
  "falla_reportada": "Cambio de placa / flex de carga (subplaca completa)",
  "diagnostico": "Subplaca de carga con pines sulfatados; se reemplaza módulo completo.",
  "total_acordado_mxn": "600.00",
  "saldo_pendiente_mxn": "400.00"
}
```

- **Respuesta final de `qwen2.5:7b`:**
  > Tu reparación con folio `SF-2UD5` está en la etapa de **"Reparación"**. Se está reemplazando la subplaca de carga debido a pines sulfatados. El total acordado es de `$600.00 MXN` y tienes un saldo pendiente de `$400.00 MXN`.

---

### 5. Caso de validación / error controlado

En `SpacellMcpServerService.php` la herramienta valida el formato del folio y revisa si existe en la base de datos antes de responder:

```php
// app/Services/Mcp/SpacellMcpServerService.php
if (preg_match('/^(?:SF|GAR|OS)-[A-Z0-9-]{3,20}$/', $folio) !== 1) {
    return [
        'ok' => false,
        'codigo_error' => 'VALIDACION_FOLIO_FORMATO',
        'error' => "El folio '{$folio}' tiene un formato inválido. Debe comenzar con SF-, GAR- u OS-...",
    ];
}

$orden = $this->ordenesService->buscarPorFolio($folio);
if ($orden === null) {
    return [
        'ok' => false,
        'codigo_error' => 'ORDEN_NO_ENCONTRADA',
        'error' => "No se encontró ninguna orden de servicio registrada con el folio '{$folio}'.",
    ];
}
```

Al probar con un folio que no existe (`Revisa el estado de la orden SF-9999`), el servidor MCP regresa `isError: true` controlado (`23 ms`):

```json
{
  "ok": false,
  "codigo_error": "ORDEN_NO_ENCONTRADA",
  "error": "No se encontró ninguna orden de servicio registrada con el folio 'SF-9999'. Verifica el folio en tu comprobante."
}
```

- **Respuesta final de `qwen2.5:7b`:**
  > No se encontró ninguna orden de servicio registrada con el folio `SF-9999`. Verifica el folio en tu comprobante.

---

## Estructura de archivos entregados

- `routes/mcp.php` — Rutas `GET` y `POST` del servidor MCP.
- `app/Http/Controllers/Api/McpServerController.php` — Controlador JSON-RPC 2.0 (`initialize`, `tools/list`, `tools/call`).
- `app/Services/Mcp/SpacellMcpServerService.php` — Definición, validaciones y consultas a BD de las 4 herramientas.
- `app/Services/Mcp/McpHttpClient.php` — Cliente HTTP hacia el servidor MCP.
- `app/Services/OllamaService.php` — Conexión `POST /api/chat` con Ollama local.
- `app/Console/Commands/IniciarServidorMcp.php` y `app/Console/Commands/ChatMcpLocal.php` — Comandos `mcp:serve` y `mcp:chat`.
- `config/mcp.php` y `config/mcp.example.json` — Configuración MCP sin credenciales.
- `database/migrations/`, `database/seeders/DatabaseSeeder.php` y `database/spacellfix_demo.sql` — Base de datos y datos iniciales reproducibles.
