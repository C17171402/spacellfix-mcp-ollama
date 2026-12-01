<?php

namespace App\Models;

use App\Models\Concerns\TienePublicToken;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'folio',
    'cliente_id',
    'modelo_dispositivo_id',
    'cotizacion_id',
    'origen',
    'tipo_servicio',
    'estado',
    'es_garantia',
    'esperando_pieza',
    'falla_reportada',
    'diagnostico',
    'public_token',
    'total_acordado',
    'anticipo',
    'fecha_estimada_entrega',
    'fecha_entrega',
])]
class OrdenServicio extends Model
{
    use HasUuids;
    use TienePublicToken;

    public const TIPO_REPARACION = 'REPARACION';

    public const TIPO_LIMPIEZA = 'LIMPIEZA';

    public const TIPO_SOFTWARE = 'SOFTWARE';

    public const TIPO_MICROSOLDADURA = 'MICROSOLDADURA';

    /** @var array<string, string> */
    public const TIPOS_SERVICIO_CORTO = [
        self::TIPO_REPARACION => 'Reparación',
        self::TIPO_LIMPIEZA => 'Limpieza',
        self::TIPO_SOFTWARE => 'App / Software',
        self::TIPO_MICROSOLDADURA => 'Microsoldadura',
    ];

    public const ESTADO_RECIBIDA = 'RECIBIDA';

    public const ESTADO_EN_DIAGNOSTICO = 'EN_DIAGNOSTICO';

    public const ESTADO_ESPERANDO_APROBACION = 'ESPERANDO_APROBACION';

    public const ESTADO_ESPERANDO_REFACCION = 'ESPERANDO_REFACCION';

    public const ESTADO_EN_REPARACION = 'EN_REPARACION';

    public const ESTADO_PRUEBAS_CALIDAD = 'PRUEBAS_CALIDAD';

    public const ESTADO_LISTA_PARA_ENTREGA = 'LISTA_PARA_ENTREGA';

    public const ESTADO_ENTREGADA = 'ENTREGADA';

    public const ESTADO_SIN_REPARACION = 'SIN_REPARACION';

    public const ESTADO_CANCELADA = 'CANCELADA';

    protected $table = 'ordenes_servicio';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_garantia' => 'boolean',
            'esperando_pieza' => 'boolean',
            'total_acordado' => 'decimal:2',
            'anticipo' => 'decimal:2',
            'fecha_estimada_entrega' => 'datetime',
            'fecha_entrega' => 'datetime',
        ];
    }

    public function estaListaParaEntrega(): bool
    {
        return $this->estado === self::ESTADO_LISTA_PARA_ENTREGA;
    }

    public function saldoPendiente(): string
    {
        $saldo = max(0.0, (float) $this->total_acordado - (float) $this->anticipo);

        return number_format($saldo, 2, '.', '');
    }

    public static function etiquetaCortaTipoServicio(?string $tipo): string
    {
        return self::TIPOS_SERVICIO_CORTO[$tipo ?? self::TIPO_REPARACION] ?? 'Reparación';
    }

    public static function nombreCortoEstado(string $estado): string
    {
        return match ($estado) {
            self::ESTADO_RECIBIDA, self::ESTADO_EN_DIAGNOSTICO => 'Diagnóstico',
            self::ESTADO_ESPERANDO_APROBACION => 'Autorización',
            self::ESTADO_ESPERANDO_REFACCION => 'Reparación (pieza)',
            self::ESTADO_EN_REPARACION, self::ESTADO_PRUEBAS_CALIDAD => 'Reparación',
            self::ESTADO_LISTA_PARA_ENTREGA => 'Listo',
            self::ESTADO_ENTREGADA => 'Entregado',
            self::ESTADO_SIN_REPARACION => 'Sin reparación',
            self::ESTADO_CANCELADA => 'Cancelado',
            default => $estado,
        };
    }

    public function etiquetaEstadoHumana(): string
    {
        return match ($this->estado) {
            self::ESTADO_RECIBIDA => 'Recibido en mostrador',
            self::ESTADO_EN_DIAGNOSTICO => 'En diagnóstico técnico gratuito',
            self::ESTADO_ESPERANDO_APROBACION => 'Esperando autorización del presupuesto por el cliente',
            self::ESTADO_ESPERANDO_REFACCION => 'En espera de llegada de refacción',
            self::ESTADO_EN_REPARACION => 'En mesa de reparación',
            self::ESTADO_PRUEBAS_CALIDAD => 'En pruebas finales de calidad y funcionamiento',
            self::ESTADO_LISTA_PARA_ENTREGA => 'Listo para entrega — puedes pasar a recoger tu equipo',
            self::ESTADO_ENTREGADA => 'Entregado al cliente',
            self::ESTADO_SIN_REPARACION => 'Devuelto sin reparación',
            self::ESTADO_CANCELADA => 'Orden cancelada',
            default => $this->estado,
        };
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
}
