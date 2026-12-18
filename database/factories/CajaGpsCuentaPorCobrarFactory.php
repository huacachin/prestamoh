<?php

namespace Database\Factories;

use App\Models\CajaGpsCuentaPorCobrar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CajaGpsCuentaPorCobrar>
 */
class CajaGpsCuentaPorCobrarFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'anio' => (int) now()->year,
            'responsable' => 'Ana P.',
            'descripcion' => 'Faltante de caja '.fake()->unique()->numerify('####'),
            'fecha_movimiento' => now()->toDateString(),
            'monto' => 100,
        ];
    }
}
