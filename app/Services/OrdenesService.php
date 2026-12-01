<?php

namespace App\Services;

use App\Models\OrdenServicio;
use Illuminate\Support\Str;

class OrdenesService
{
    public function buscarPorFolio(string $folio): ?OrdenServicio
    {
        return OrdenServicio::query()
            ->with(['cliente', 'modeloDispositivo'])
            ->where('folio', Str::upper(trim($folio)))
            ->first();
    }
}
