<?php

namespace Database\Factories;

use App\Enums\CampusCode;
use App\Models\Campus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Campus> */
class CampusFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => CampusCode::CENTRAL,
            'nombre' => 'Sede Central',
        ];
    }
}
