<?php

namespace App\Services;

use App\Models\CatalogoPrecio;
use App\Models\ModeloDispositivo;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class CatalogoService
{
    /**
     * @return Collection<int, ModeloDispositivo>
     */
    public function listarModelos(?string $busqueda = null): Collection
    {
        return ModeloDispositivo::query()
            ->where('activo', true)
            ->when(
                $busqueda !== null && trim($busqueda) !== '',
                function (Builder $query) use ($busqueda): void {
                    foreach ($this->tokenizar($busqueda) as $token) {
                        $like = '%'.$token.'%';
                        $query->where(function (Builder $sub) use ($like): void {
                            $sub->where('marca', 'like', $like)
                                ->orWhere('modelo', 'like', $like)
                                ->orWhere('codigo_modelo', 'like', $like);
                        });
                    }
                },
            )
            ->orderBy('marca')
            ->orderBy('modelo')
            ->get();
    }

    /**
     * @return Collection<int, CatalogoPrecio>
     */
    public function buscarOpcionesPorTexto(string $consultaModelo, ?string $consultaServicio = null, ?string $calidad = null): Collection
    {
        $modelos = $this->listarModelos($consultaModelo);
        if ($modelos->isEmpty()) {
            return new Collection;
        }

        $consultaExacta = Str::lower(trim(preg_replace('/\s+/', ' ', $consultaModelo) ?? $consultaModelo));
        $exactos = $modelos->filter(static function (ModeloDispositivo $m) use ($consultaExacta): bool {
            return Str::lower($m->modelo) === $consultaExacta
                || Str::lower($m->etiqueta()) === $consultaExacta;
        });

        if ($exactos->isNotEmpty()) {
            $modelos = $exactos->values();
        }

        $servicioIds = null;
        if ($consultaServicio !== null && trim($consultaServicio) !== '') {
            $terminoNormalizado = Str::ascii(Str::lower(trim($consultaServicio)));
            $servicios = Servicio::query()->where('activo', true)->get()->filter(
                function (Servicio $servicio) use ($terminoNormalizado): bool {
                    $haystack = Str::ascii(Str::lower($servicio->nombre.' '.$servicio->clave.' '.($servicio->descripcion ?? '')));

                    foreach ($this->tokenizar($terminoNormalizado) as $token) {
                        if (Str::contains($haystack, $token)) {
                            return true;
                        }
                    }

                    return false;
                },
            );

            if ($servicios->isEmpty()) {
                return new Collection;
            }

            $servicioIds = $servicios->pluck('id')->all();
        }

        $calidadNormalizada = null;
        if ($calidad !== null && trim($calidad) !== '') {
            $cUpper = Str::upper(trim($calidad));
            $calidadNormalizada = in_array($cUpper, ['DESMONTADA', 'ORIGINAL_DESMONTADA'], true) ? 'ORIGINAL' : $cUpper;
        }

        return CatalogoPrecio::query()
            ->with(['modeloDispositivo', 'servicio'])
            ->where('activo', true)
            ->where('mano_obra_definida', true)
            ->whereIn('modelo_dispositivo_id', $modelos->pluck('id')->all())
            ->when($servicioIds !== null, fn (Builder $q): Builder => $q->whereIn('servicio_id', $servicioIds))
            ->when(
                $calidadNormalizada !== null,
                fn (Builder $q): Builder => $q->where('calidad', $calidadNormalizada),
            )
            ->orderBy('precio_cliente')
            ->get();
    }

    /**
     * @return array{refaccion_estimada: string, mano_obra: string, total_aproximado: string}
     */
    public function desglosePublico(CatalogoPrecio $precio): array
    {
        $total = max(0.0, (float) $precio->precio_cliente);
        $costoInterno = max(0.0, (float) $precio->costo_pieza);

        $refaccionComercial = max($costoInterno, round(($total * 0.65) / 10.0) * 10.0);
        if ($refaccionComercial > $total) {
            $refaccionComercial = $total;
        }
        $manoObraComercial = max(0.0, $total - $refaccionComercial);

        return [
            'refaccion_estimada' => number_format($refaccionComercial, 2, '.', ''),
            'mano_obra' => number_format($manoObraComercial, 2, '.', ''),
            'total_aproximado' => number_format($total, 2, '.', ''),
        ];
    }

    /**
     * @param  array{refaccion_estimada: string, mano_obra: string, total_aproximado: string}|null  $desglose
     */
    public function resumenComercialPublico(CatalogoPrecio $precio, ?array $desglose = null): string
    {
        $datos = $desglose ?? $this->desglosePublico($precio);

        return sprintf(
            'TOTAL FINAL aprox. $%s MXN (ya incluye $%s refacción + $%s instalación; NO sumar extra)',
            $datos['total_aproximado'],
            $datos['refaccion_estimada'],
            $datos['mano_obra'],
        );
    }

    /**
     * @return list<string>
     */
    private function tokenizar(string $texto): array
    {
        $partes = preg_split('/[\s,_-]+/', trim($texto)) ?: [];
        $filtradas = array_values(array_filter(
            $partes,
            fn (string $p): bool => Str::length($p) >= 2 && ! in_array(Str::lower($p), ['de', 'del', 'la', 'el', 'un', 'una', 'para', 'mi', 'con'], true),
        ));

        return $filtradas !== [] ? $filtradas : [trim($texto)];
    }
}
