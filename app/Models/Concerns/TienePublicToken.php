<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

trait TienePublicToken
{
    public function obtenerOGenerarPublicToken(): string
    {
        if ($this->public_token !== null && $this->public_token !== '') {
            return $this->public_token;
        }

        $this->public_token = Str::random(40);
        $this->save();

        return $this->public_token;
    }
}
