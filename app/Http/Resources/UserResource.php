<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'correo_institucional' => $this->correo_institucional,
            'rol' => $this->rol->value,
            'estado' => $this->estado->value,
            'cargo' => $this->cargo?->value,
            'estudiante' => $this->whenLoaded('student', fn () => $this->student === null ? null : [
                'id' => $this->student->id,
                'codigo_universitario' => $this->student->codigo_universitario,
                'nombres' => $this->student->nombres,
                'apellidos' => $this->student->apellidos,
                'estado' => $this->student->estado->value,
                'sede' => ['id' => $this->student->campus->id, 'codigo' => $this->student->campus->codigo->value, 'nombre' => $this->student->campus->nombre],
            ]),
        ];
    }
}
