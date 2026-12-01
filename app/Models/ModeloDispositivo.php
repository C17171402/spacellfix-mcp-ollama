<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tipo',
    'marca',
    'modelo',
    'codigo_modelo',
    'activo',
])]
class ModeloDispositivo extends Model
{
    protected $table = 'modelos_dispositivos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function etiqueta(): string
    {
        return trim($this->marca.' '.$this->modelo);
    }

    /**
     * @return HasMany<CatalogoPrecio, $this>
     */
    public function precios(): HasMany
    {
        return $this->hasMany(CatalogoPrecio::class, 'modelo_dispositivo_id');
    }
}
