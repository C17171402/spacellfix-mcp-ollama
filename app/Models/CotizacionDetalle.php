<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $cotizacion_id
 * @property int|null $catalogo_precio_id
 * @property string $servicio_nombre_snapshot
 * @property string $calidad_snapshot
 * @property int $cantidad
 * @property string $costo_interno_snapshot
 * @property string $precio_unitario_snapshot
 * @property string $subtotal_snapshot
 * @property int $garantia_dias_snapshot
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'cotizacion_id',
    'catalogo_precio_id',
    'servicio_nombre_snapshot',
    'calidad_snapshot',
    'cantidad',
    'costo_interno_snapshot',
    'precio_unitario_snapshot',
    'subtotal_snapshot',
    'garantia_dias_snapshot',
])]
class CotizacionDetalle extends Model
{
    protected $table = 'cotizacion_detalles';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'costo_interno_snapshot' => 'decimal:2',
            'precio_unitario_snapshot' => 'decimal:2',
            'subtotal_snapshot' => 'decimal:2',
            'garantia_dias_snapshot' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Cotizacion, $this>
     */
    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class, 'cotizacion_id');
    }
}
