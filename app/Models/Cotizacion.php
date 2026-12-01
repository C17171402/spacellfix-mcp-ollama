<?php

namespace App\Models;

use App\Models\Concerns\TienePublicToken;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $folio
 * @property string|null $public_token
 * @property string|null $cliente_id
 * @property int $modelo_dispositivo_id
 * @property int|null $creado_por_user_id
 * @property string $origen
 * @property string $estado
 * @property string $total_estimado
 * @property CarbonInterface $vigente_hasta
 * @property string|null $notas
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente|null $cliente
 * @property-read ModeloDispositivo $modeloDispositivo
 * @property-read Collection<int, CotizacionDetalle> $detalles
 */
#[Fillable([
    'folio',
    'public_token',
    'cliente_id',
    'modelo_dispositivo_id',
    'creado_por_user_id',
    'origen',
    'estado',
    'total_estimado',
    'vigente_hasta',
    'notas',
])]
class Cotizacion extends Model
{
    use HasUuids;
    use TienePublicToken;

    public const ESTADO_EMITIDA = 'EMITIDA';

    public const ESTADO_ACEPTADA = 'ACEPTADA';

    public const ESTADO_CONVERTIDA = 'CONVERTIDA';

    public const ESTADO_VENCIDA = 'VENCIDA';

    public const ESTADO_CANCELADA = 'CANCELADA';

    protected $table = 'cotizaciones';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_estimado' => 'decimal:2',
            'vigente_hasta' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return BelongsTo<ModeloDispositivo, $this>
     */
    public function modeloDispositivo(): BelongsTo
    {
        return $this->belongsTo(ModeloDispositivo::class, 'modelo_dispositivo_id');
    }

    /**
     * @return HasMany<CotizacionDetalle, $this>
     */
    public function detalles(): HasMany
    {
        return $this->hasMany(CotizacionDetalle::class, 'cotizacion_id');
    }
}
