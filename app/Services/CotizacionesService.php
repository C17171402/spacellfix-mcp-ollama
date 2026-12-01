<?php

namespace App\Services;

use App\Models\CatalogoPrecio;
use App\Models\Cotizacion;
use App\Models\CotizacionDetalle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CotizacionesService
{
    /**
     * @return Collection<int, Cotizacion>
     */
    public function listarRecientes(int $limite = 40, ?string $busqueda = null): Collection
    {
        return Cotizacion::query()
            ->with(['cliente', 'modeloDispositivo', 'detalles'])
            ->when(
                $busqueda !== null && trim($busqueda) !== '',
                function (Builder $q) use ($busqueda): void {
                    $like = '%'.trim($busqueda).'%';
                    $q->where(function (Builder $sub) use ($like): void {
                        $sub->where('folio', 'like', $like)
                            ->orWhere('notas', 'like', $like)
                            ->orWhereHas('cliente', fn (Builder $c): Builder => $c->where('nombre', 'like', $like)->orWhere('apellidos', 'like', $like)->orWhere('telefono', 'like', $like))
                            ->orWhereHas('modeloDispositivo', fn (Builder $m): Builder => $m->where('marca', 'like', $like)->orWhere('modelo', 'like', $like));
                    });
                },
            )
            ->latest()
            ->limit($limite)
            ->get();
    }

    /**
     * Crea una cotización congelando el snapshot de precios y costos vigentes desde el catálogo.
     *
     * @param  list<array{catalogo_precio_id: int, cantidad?: int}>  $lineas
     */
    public function crearDesdeCatalogo(
        int $modeloDispositivoId,
        array $lineas,
        ?string $clienteId = null,
        ?int $creadoPorUserId = null,
        string $origen = 'WEB',
        ?string $notas = null,
        int $diasVigencia = 7,
    ): Cotizacion {
        if ($lineas === []) {
            throw new InvalidArgumentException('La cotización requiere al menos un concepto del catálogo.');
        }

        $lineasMixtas = array_map(
            static fn (array $l): array => [
                'catalogo_precio_id' => $l['catalogo_precio_id'],
                'cantidad' => $l['cantidad'] ?? 1,
            ],
            $lineas,
        );

        return $this->crearMixta(
            modeloDispositivoId: $modeloDispositivoId,
            lineas: $lineasMixtas,
            clienteId: $clienteId,
            creadoPorUserId: $creadoPorUserId,
            origen: $origen,
            notas: $notas,
            diasVigencia: $diasVigencia,
        );
    }

    /**
     * Crea una cotización admitiendo conceptos del catálogo y/o refacciones manuales
     * (por ejemplo, pantallas INCELL / OLED / originales desmontadas o piezas personalizadas).
     *
     * @param  list<array{
     *     catalogo_precio_id?: int|null,
     *     servicio_nombre?: string,
     *     calidad?: string,
     *     cantidad?: int,
     *     costo_interno?: float|int|numeric-string,
     *     precio_unitario?: float|int|numeric-string,
     *     garantia_dias?: int
     * }>  $lineas
     */
    public function crearMixta(
        int $modeloDispositivoId,
        array $lineas,
        ?string $clienteId = null,
        ?int $creadoPorUserId = null,
        string $origen = 'WEB',
        ?string $notas = null,
        int $diasVigencia = 7,
    ): Cotizacion {
        if ($lineas === []) {
            throw new InvalidArgumentException('La cotización requiere al menos un concepto.');
        }

        return DB::transaction(function () use (
            $modeloDispositivoId,
            $lineas,
            $clienteId,
            $creadoPorUserId,
            $origen,
            $notas,
            $diasVigencia,
        ): Cotizacion {
            $total = '0.00';
            $detallesPreparados = [];

            foreach ($lineas as $linea) {
                $cantidad = max(1, min(50, (int) ($linea['cantidad'] ?? 1)));
                $catalogoPrecioId = $linea['catalogo_precio_id'] ?? null;

                if ($catalogoPrecioId !== null && $catalogoPrecioId > 0) {
                    /** @var CatalogoPrecio $precio */
                    $precio = CatalogoPrecio::query()
                        ->with('servicio')
                        ->where('id', $catalogoPrecioId)
                        ->where('modelo_dispositivo_id', $modeloDispositivoId)
                        ->where('activo', true)
                        ->firstOrFail();

                    $costoInterno = bcadd($precio->costo_pieza, $precio->mano_obra, 2);
                    $precioUnitario = $precio->precio_cliente;
                    $subtotal = bcmul($precioUnitario, (string) $cantidad, 2);
                    $total = bcadd($total, $subtotal, 2);

                    $detallesPreparados[] = [
                        'catalogo_precio_id' => $precio->id,
                        'servicio_nombre_snapshot' => $precio->servicio->nombre,
                        'calidad_snapshot' => $precio->calidad,
                        'cantidad' => $cantidad,
                        'costo_interno_snapshot' => $costoInterno,
                        'precio_unitario_snapshot' => $precioUnitario,
                        'subtotal_snapshot' => $subtotal,
                        'garantia_dias_snapshot' => $precio->garantia_dias,
                    ];

                    continue;
                }

                $nombreManual = trim((string) ($linea['servicio_nombre'] ?? ''));
                if ($nombreManual === '') {
                    throw new InvalidArgumentException('Cada refacción o servicio manual requiere una descripción.');
                }

                $calidadManual = Str::upper(trim((string) ($linea['calidad'] ?? 'MANUAL')));
                if ($calidadManual === '') {
                    $calidadManual = 'MANUAL';
                }

                $precioUnitFloat = max(0.0, (float) ($linea['precio_unitario'] ?? 0));
                $costoIntFloat = max(0.0, (float) ($linea['costo_interno'] ?? $precioUnitFloat));
                $precioUnitario = number_format($precioUnitFloat, 2, '.', '');
                $costoInterno = number_format($costoIntFloat, 2, '.', '');
                $subtotal = bcmul($precioUnitario, (string) $cantidad, 2);
                $total = bcadd($total, $subtotal, 2);
                $garantiaDias = max(0, min(365, (int) ($linea['garantia_dias'] ?? 30)));

                $detallesPreparados[] = [
                    'catalogo_precio_id' => null,
                    'servicio_nombre_snapshot' => mb_substr($nombreManual, 0, 120),
                    'calidad_snapshot' => mb_substr($calidadManual, 0, 40),
                    'cantidad' => $cantidad,
                    'costo_interno_snapshot' => $costoInterno,
                    'precio_unitario_snapshot' => $precioUnitario,
                    'subtotal_snapshot' => $subtotal,
                    'garantia_dias_snapshot' => $garantiaDias,
                ];
            }

            $cotizacion = Cotizacion::query()->create([
                'folio' => $this->generarFolio(),
                'public_token' => Str::random(40),
                'cliente_id' => $clienteId !== '' ? $clienteId : null,
                'modelo_dispositivo_id' => $modeloDispositivoId,
                'creado_por_user_id' => $creadoPorUserId,
                'origen' => $origen,
                'estado' => Cotizacion::ESTADO_EMITIDA,
                'total_estimado' => $total,
                'vigente_hasta' => now()->addDays(max(1, min(90, $diasVigencia)))->toDateString(),
                'notas' => $notas !== null && trim($notas) !== '' ? trim($notas) : null,
            ]);

            foreach ($detallesPreparados as $detalle) {
                CotizacionDetalle::query()->create([
                    'cotizacion_id' => $cotizacion->id,
                    ...$detalle,
                ]);
            }

            return $cotizacion->load(['cliente', 'modeloDispositivo', 'detalles']);
        });
    }

    private function generarFolio(): string
    {
        return 'COT-'.now()->format('Ymd').'-'.Str::upper(Str::random(5));
    }
}
