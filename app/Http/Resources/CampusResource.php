<?php

namespace App\Http\Resources;

use App\Models\Campus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Campus */
class CampusResource extends JsonResource
{
    /** @return array{id: int, codigo: string, nombre: string} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'codigo' => $this->codigo->value, 'nombre' => $this->nombre];
    }
}
