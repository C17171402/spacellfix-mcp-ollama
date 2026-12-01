<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $modelo_dispositivo_id
 * @property int $servicio_id
 * @property string $calidad
 * @property string|null $proveedor
 * @property string $fuente_referencia
 * @property string $estado_precio
 * @property numeric-string $costo_pieza
 * @property numeric-string $mano_obra
 * @property bool $mano_obra_definida
 * @property numeric-string $precio_cliente
 * @property int $tiempo_estimado_horas
 * @property int $garantia_dias
 * @property bool $activo
 * @property CarbonInterface|null $confirmado_en
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read ModeloDispositivo $modeloDispositivo
 * @property-read Servicio $servicio
 */
#[Fillable([
    'modelo_dispositivo_id',
    'servicio_id',
    'calidad',
    'proveedor',
    'fuente_referencia',
    'estado_precio',
    'costo_pieza',
    'mano_obra',
    'mano_obra_definida',
    'precio_cliente',
    'tiempo_estimado_horas',
    'garantia_dias',
    'activo',
    'confirmado_en',
])]
class CatalogoPrecio extends Model
{
    public const ESTADO_REFERENCIA = 'REFERENCIA';

    public const ESTADO_CONFIRMADO = 'CONFIRMADO';

    /** @var list<string> */
    public const CALIDADES_PANTALLA = [
        'INCELL',
        'OLED',
        'ORIGINAL',
    ];

    public static function etiquetaCalidad(string $calidad): string
    {
        return match (strtoupper(trim($calidad))) {
            'INCELL' => 'INCELL (Económica LCD)',
            'OLED' => 'OLED (Alta calidad)',
            'ORIGINAL', 'DESMONTADA' => 'Original desmontada (de otro equipo)',
            'OEM' => 'OEM / Módulo estándar',
            'MICROSOLDADURA' => 'Microsoldadura (Pin / Componente)',
            'SERVICIO' => 'Servicio técnico',
            'MANUAL' => 'Refacción manual',
            default => strtoupper(trim($calidad)),
        };
    }

    public static function etiquetaCortaCalidad(string $calidad): string
    {
        return match (strtoupper(trim($calidad))) {
            'INCELL' => 'INCELL',
            'OLED' => 'OLED',
            'ORIGINAL', 'DESMONTADA' => 'Original desmontada',
            'OEM' => 'OEM / Placa',
            'MICROSOLDADURA' => 'Pin (Microsoldadura)',
            'SERVICIO' => 'Servicio',
            'MANUAL' => 'Manual',
            default => strtoupper(trim($calidad)),
        };
    }

    protected $table = 'catalogo_precios';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'costo_pieza' => 'decimal:2',
            'mano_obra' => 'decimal:2',
            'mano_obra_definida' => 'boolean',
            'precio_cliente' => 'decimal:2',
            'tiempo_estimado_horas' => 'integer',
            'garantia_dias' => 'integer',
            'activo' => 'boolean',
            'confirmado_en' => 'datetime',
        ];
    }

    public function esConfirmado(): bool
    {
        return $this->estado_precio === self::ESTADO_CONFIRMADO;
    }

    /**
     * @return BelongsTo<ModeloDispositivo, $this>
     */
    public function modeloDispositivo(): BelongsTo
    {
        return $this->belongsTo(ModeloDispositivo::class, 'modelo_dispositivo_id');
    }

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id');
    }
}
