<?php

namespace App\Services\Mcp;

use App\Models\BotConfiguracion;
use App\Models\CatalogoPrecio;
use App\Models\OrdenServicio;
use App\Services\CatalogoService;
use App\Services\CotizacionesService;
use App\Services\OrdenesService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Servidor MCP (Model Context Protocol · JSON-RPC 2.0 sobre HTTP) para SpacellFix.
 * Expone herramientas reales del taller conectadas a MySQL con validación estricta de entradas.
 */
class SpacellMcpServerService
{
    /** @var list<string> */
    private const CALIDADES_VALIDAS = ['INCELL', 'OLED', 'ORIGINAL', 'DESMONTADA', 'OEM', 'MICROSOLDADURA', 'GENERICA', 'SERVICIO'];

    /** @var list<string> */
    private const TEMAS_POLITICA_VALIDOS = ['general', 'horario', 'garantia', 'diagnostico', 'respaldos', 'resguardo'];

    public function __construct(
        private readonly CatalogoService $catalogoService,
        private readonly OrdenesService $ordenesService,
        private readonly CotizacionesService $cotizacionesService,
    ) {}

    public function serverName(): string
    {
        return $this->configString('mcp.server_name', 'SpacellFix MCP Server');
    }

    public function serverVersion(): string
    {
        return $this->configString('mcp.server_version', '1.0.0');
    }

    public function protocolVersion(): string
    {
        return $this->configString('mcp.protocol_version', '2025-03-26');
    }

    private function configString(string $key, string $default): string
    {
        $val = config($key, $default);

        return is_string($val) && trim($val) !== '' ? trim($val) : $default;
    }

    /**
     * Catálogo de herramientas MCP (formato oficial inputSchema JSON Schema).
     *
     * @return list<array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    public function listarHerramientas(): array
    {
        return [
            [
                'name' => 'consultar_precios_reparacion',
                'description' => 'Consulta precios públicos aproximados de reparación en el catálogo real de SpacellFix por modelo de dispositivo, servicio opcional y calidad opcional (INCELL, OLED, ORIGINAL, OEM, GENERICA, SERVICIO). Devuelve total final, desglose comercial, tiempo estimado, garantía e IDs para cotizar sin exponer costos internos.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'modelo' => [
                            'type' => 'string',
                            'description' => 'Modelo del dispositivo a consultar (mínimo 2 caracteres), ej. "iPhone X", "iPhone 13 Pro Max", "Galaxy S22 Ultra".',
                        ],
                        'servicio' => [
                            'type' => 'string',
                            'description' => 'Tipo de servicio opcional: "pantalla", "batería", "centro de carga", "tapa", "limpieza", "software", "microsoldadura".',
                        ],
                        'calidad' => [
                            'type' => 'string',
                            'description' => 'Calidad de pieza opcional: INCELL, OLED, ORIGINAL, OEM, GENERICA o SERVICIO.',
                            'enum' => self::CALIDADES_VALIDAS,
                        ],
                    ],
                    'required' => ['modelo'],
                ],
            ],
            [
                'name' => 'consultar_estado_orden',
                'description' => 'Consulta el estado actual de una orden de reparación o garantía de SpacellFix en MySQL a partir de su folio oficial (SF-..., GAR-... u OS-...). Valida el formato del folio y devuelve etapa, diagnóstico, entrega estimada y saldo pendiente.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'folio' => [
                            'type' => 'string',
                            'description' => 'Folio exacto de la orden de servicio (formato SF-XXXX, GAR-XXXX u OS-...), ej. "SF-2UD5".',
                        ],
                    ],
                    'required' => ['folio'],
                ],
            ],
            [
                'name' => 'generar_cotizacion_formal',
                'description' => 'Crea una cotización formal en la base de datos de SpacellFix congelando un snapshot inmutable del precio vigente y devolviendo su folio oficial y vigencia. Requiere obtener primero modelo_dispositivo_id y catalogo_precio_id mediante consultar_precios_reparacion.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'modelo_dispositivo_id' => [
                            'type' => 'integer',
                            'description' => 'ID numérico positivo del modelo de dispositivo devuelto por consultar_precios_reparacion.',
                        ],
                        'catalogo_precio_id' => [
                            'type' => 'integer',
                            'description' => 'ID numérico positivo de la tarifa del catálogo devuelto por consultar_precios_reparacion.',
                        ],
                        'cantidad' => [
                            'type' => 'integer',
                            'description' => 'Cantidad de unidades (entero entre 1 y 20; por defecto 1).',
                        ],
                        'notas' => [
                            'type' => 'string',
                            'description' => 'Notas opcionales del cliente o detalles del equipo.',
                        ],
                    ],
                    'required' => ['modelo_dispositivo_id', 'catalogo_precio_id'],
                ],
            ],
            [
                'name' => 'consultar_politicas_taller',
                'description' => 'Consulta en vivo los datos oficiales y políticas vigentes de SpacellFix desde MySQL (horario, ubicación, diagnóstico gratuito, garantía de 30 días, política de respaldos y resguardo de 90 días).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'tema' => [
                            'type' => 'string',
                            'description' => 'Tema específico opcional: general, horario, garantia, diagnostico, respaldos o resguardo.',
                            'enum' => self::TEMAS_POLITICA_VALIDOS,
                        ],
                    ],
                    'required' => [],
                ],
            ],
        ];
    }

    /**
     * Ejecuta una herramienta MCP y devuelve el bloque oficial MCP `{content: [...], isError: bool}`.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    public function ejecutarHerramienta(string $name, array $arguments): array
    {
        $resultado = match ($name) {
            'consultar_precios_reparacion' => $this->consultarPreciosReparacion($arguments),
            'consultar_estado_orden' => $this->consultarEstadoOrden($arguments),
            'generar_cotizacion_formal' => $this->generarCotizacionFormal($arguments),
            'consultar_politicas_taller' => $this->consultarPoliticasTaller($arguments),
            default => [
                'ok' => false,
                'codigo_error' => 'HERRAMIENTA_DESCONOCIDA',
                'error' => "La herramienta MCP '{$name}' no existe en {$this->serverName()}.",
            ],
        };

        $isError = ($resultado['ok'] ?? false) !== true;
        $json = json_encode($resultado, JSON_UNESCAPED_UNICODE);

        return [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $json !== false ? $json : '{}',
                ],
            ],
            'isError' => $isError,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function consultarPreciosReparacion(array $arguments): array
    {
        $modelo = is_string($arguments['modelo'] ?? null) ? trim($arguments['modelo']) : '';
        $servicio = is_string($arguments['servicio'] ?? null) ? trim($arguments['servicio']) : null;
        $calidadRaw = is_string($arguments['calidad'] ?? null) ? Str::upper(trim($arguments['calidad'])) : null;

        if ($modelo === '' || mb_strlen($modelo) < 2) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_MODELO',
                'error' => 'El parámetro "modelo" es obligatorio y debe tener al menos 2 caracteres (ejemplo: "iPhone X" o "Galaxy S22").',
            ];
        }

        if ($calidadRaw !== null && $calidadRaw !== '' && ! in_array($calidadRaw, self::CALIDADES_VALIDAS, true)) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_CALIDAD',
                'error' => sprintf(
                    'La calidad "%s" no es válida. Calidades permitidas: %s.',
                    $calidadRaw,
                    implode(', ', self::CALIDADES_VALIDAS),
                ),
            ];
        }

        $opciones = $this->catalogoService->buscarOpcionesPorTexto(
            consultaModelo: $modelo,
            consultaServicio: $servicio !== '' ? $servicio : null,
            calidad: $calidadRaw !== '' ? $calidadRaw : null,
        );

        if ($opciones->isEmpty()) {
            $marcas = $this->catalogoService->listarModelos()->pluck('marca')->unique()->implode(', ');

            return [
                'ok' => false,
                'codigo_error' => 'MODELO_NO_ENCONTRADO',
                'error' => "No se encontraron tarifas activas para el modelo '{$modelo}'".($servicio !== null && $servicio !== '' ? " y servicio '{$servicio}'" : '').'.',
                'marcas_disponibles' => $marcas,
            ];
        }

        // Nunca exponer costo_pieza ni margen interno; limitar a 6 opciones para mantener bajo el consumo de contexto del LLM local.
        $items = $opciones->take(6)->map(function (CatalogoPrecio $precio): array {
            $desglose = $this->catalogoService->desglosePublico($precio);

            return [
                'modelo_dispositivo_id' => $precio->modelo_dispositivo_id,
                'catalogo_precio_id' => $precio->id,
                'modelo' => $precio->modeloDispositivo->etiqueta(),
                'servicio' => $precio->servicio->nombre,
                'calidad' => $precio->calidad,
                'total_final_mxn' => $desglose['total_aproximado'],
                'desglose_comercial' => [
                    'refaccion_estimada' => $desglose['refaccion_estimada'],
                    'instalacion_taller' => $desglose['mano_obra'],
                    'total_final' => $desglose['total_aproximado'],
                ],
                'resumen_para_cliente' => $this->catalogoService->resumenComercialPublico($precio, $desglose),
                'tiempo_estimado_horas' => $precio->tiempo_estimado_horas,
                'garantia_dias' => $precio->garantia_dias,
            ];
        })->values()->all();

        return [
            'ok' => true,
            'es_precio_aproximado' => true,
            'moneda' => 'MXN',
            'total_encontrados' => count($items),
            'nota_comercial' => 'Precios aproximados sujetos a existencia con proveedor y revisión física en SpacellFix.',
            'opciones' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function consultarEstadoOrden(array $arguments): array
    {
        $folio = is_string($arguments['folio'] ?? null) ? Str::upper(trim($arguments['folio'])) : '';

        if ($folio === '') {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_FOLIO_VACIO',
                'error' => 'El parámetro "folio" es obligatorio. Ejemplo de formato válido: SF-2UD5.',
            ];
        }

        if (preg_match('/^(?:SF|GAR|OS)-[A-Z0-9-]{3,20}$/', $folio) !== 1) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_FOLIO_FORMATO',
                'error' => "El folio '{$folio}' tiene un formato inválido. Debe comenzar con SF-, GAR- u OS- seguido de letras/números (ejemplo: SF-2UD5 o GAR-6FE5).",
            ];
        }

        $orden = $this->ordenesService->buscarPorFolio($folio);
        if ($orden === null) {
            return [
                'ok' => false,
                'codigo_error' => 'ORDEN_NO_ENCONTRADA',
                'error' => "No se encontró ninguna orden de servicio registrada con el folio '{$folio}'. Verifica el folio en tu comprobante.",
            ];
        }

        return [
            'ok' => true,
            'folio' => $orden->folio,
            'tipo_servicio' => OrdenServicio::etiquetaCortaTipoServicio($orden->tipo_servicio),
            'estado' => $orden->estado,
            'etapa_corta' => OrdenServicio::nombreCortoEstado($orden->estado),
            'estado_descripcion' => $orden->etiquetaEstadoHumana(),
            'lista_para_entrega' => $orden->estaListaParaEntrega(),
            'esperando_pieza' => (bool) $orden->esperando_pieza || $orden->estado === OrdenServicio::ESTADO_ESPERANDO_REFACCION,
            'modelo' => $orden->modeloDispositivo->etiqueta(),
            'falla_reportada' => $orden->falla_reportada,
            'diagnostico' => $orden->diagnostico,
            'total_acordado_mxn' => $orden->total_acordado,
            'saldo_pendiente_mxn' => $orden->saldoPendiente(),
            'fecha_estimada_entrega' => $orden->fecha_estimada_entrega?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function generarCotizacionFormal(array $arguments): array
    {
        $modeloId = is_numeric($arguments['modelo_dispositivo_id'] ?? null) ? (int) $arguments['modelo_dispositivo_id'] : 0;
        $catalogoPrecioId = is_numeric($arguments['catalogo_precio_id'] ?? null) ? (int) $arguments['catalogo_precio_id'] : 0;
        $cantidadRaw = $arguments['cantidad'] ?? 1;
        $cantidad = is_numeric($cantidadRaw) ? (int) $cantidadRaw : -1;
        $notas = is_string($arguments['notas'] ?? null) ? trim($arguments['notas']) : 'Cotización generada vía servidor MCP';

        if ($modeloId <= 0 || $catalogoPrecioId <= 0) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_IDS',
                'error' => 'Los parámetros "modelo_dispositivo_id" y "catalogo_precio_id" deben ser enteros positivos válidos obtenidos desde consultar_precios_reparacion.',
            ];
        }

        if ($cantidad < 1 || $cantidad > 20) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_CANTIDAD',
                'error' => "La cantidad '{$cantidad}' no es válida. Debe ser un entero entre 1 y 20.",
            ];
        }

        try {
            $cotizacion = $this->cotizacionesService->crearDesdeCatalogo(
                modeloDispositivoId: $modeloId,
                lineas: [['catalogo_precio_id' => $catalogoPrecioId, 'cantidad' => $cantidad]],
                clienteId: null,
                creadoPorUserId: null,
                origen: 'MCP',
                notas: $notas !== '' ? mb_substr($notas, 0, 500) : null,
            );
        } catch (ModelNotFoundException|InvalidArgumentException $e) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_CATALOGO',
                'error' => $e->getMessage(),
            ];
        }

        return [
            'ok' => true,
            'folio' => $cotizacion->folio,
            'modelo' => $cotizacion->modeloDispositivo->etiqueta(),
            'total_estimado_mxn' => $cotizacion->total_estimado,
            'vigente_hasta' => $cotizacion->vigente_hasta->toDateString(),
            'detalles' => $cotizacion->detalles->map(static fn ($d): array => [
                'servicio' => $d->servicio_nombre_snapshot,
                'calidad' => $d->calidad_snapshot,
                'cantidad' => $d->cantidad,
                'precio_unitario_mxn' => $d->precio_unitario_snapshot,
                'subtotal_mxn' => $d->subtotal_snapshot,
                'garantia_dias' => $d->garantia_dias_snapshot,
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function consultarPoliticasTaller(array $arguments): array
    {
        $tema = is_string($arguments['tema'] ?? null) && trim($arguments['tema']) !== ''
            ? Str::lower(Str::ascii(trim($arguments['tema'])))
            : 'general';

        if (! in_array($tema, self::TEMAS_POLITICA_VALIDOS, true)) {
            return [
                'ok' => false,
                'codigo_error' => 'VALIDACION_TEMA',
                'error' => sprintf(
                    'El tema "%s" no es válido. Temas permitidos: %s.',
                    $tema,
                    implode(', ', self::TEMAS_POLITICA_VALIDOS),
                ),
            ];
        }

        $config = BotConfiguracion::actual();

        $todo = [
            'taller' => $config->nombre_taller,
            'slogan' => $config->slogan,
            'horario' => $config->horario,
            'ubicacion' => $config->direccion,
            'correo' => $config->correo_taller,
            'telefono' => $config->telefono_contacto,
            'diagnostico' => $config->politica_diagnostico,
            'garantia' => $config->politica_garantia,
            'respaldos' => $config->politica_respaldo ?? 'No aceptamos realizar respaldos por seguridad de su información.',
            'resguardo' => $config->politica_abandono ?? 'Si no pasa por su dispositivo en un plazo de 90 días naturales, SpacellFix no se hace responsable por el dispositivo.',
        ];

        $datos = match ($tema) {
            'horario' => ['taller' => $todo['taller'], 'horario' => $todo['horario'], 'ubicacion' => $todo['ubicacion']],
            'garantia' => ['taller' => $todo['taller'], 'garantia' => $todo['garantia']],
            'diagnostico' => ['taller' => $todo['taller'], 'diagnostico' => $todo['diagnostico']],
            'respaldos' => ['taller' => $todo['taller'], 'respaldos' => $todo['respaldos']],
            'resguardo' => ['taller' => $todo['taller'], 'resguardo' => $todo['resguardo']],
            default => $todo,
        };

        return [
            'ok' => true,
            'tema' => $tema,
            'politicas' => $datos,
        ];
    }
}
