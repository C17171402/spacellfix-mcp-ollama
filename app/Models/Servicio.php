<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $requiere_diagnostico_fisico
 * @property bool $activo
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['clave', 'nombre', 'descripcion', 'requiere_diagnostico_fisico', 'activo'])]
class Servicio extends Model
{
    protected $table = 'servicios';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requiere_diagnostico_fisico' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CatalogoPrecio, $this>
     */
    public function precios(): HasMany
    {
        return $this->hasMany(CatalogoPrecio::class, 'servicio_id');
    }
}
