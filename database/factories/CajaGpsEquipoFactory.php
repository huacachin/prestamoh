<?php

namespace Database\Factories;

use App\Models\CajaGpsEquipo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CajaGpsEquipo>
 */
class CajaGpsEquipoFactory extends Factory
{
    /**
     * Un equipo activo de recarga quincenal, instalado a inicios de año.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'placa' => 'GPS'.fake()->unique()->numerify('###'),
            'fecha_instalacion' => now()->startOfYear()->toDateString(),
            'operador' => 'CLARO',
            'numero' => fake()->numerify('9## ### ###'),
            'modalidad' => 'quincenal',
        ];
    }

    public function finDeMes(): static
    {
        return $this->state(fn (): array => ['modalidad' => 'fin_de_mes']);
    }

    /** Dado de baja: ya no se recarga. */
    public function deBaja(): static
    {
        return $this->state(fn (): array => ['activo' => false]);
    }

    /** Sus recargas no se pagan de la caja: no cuentan como egreso. */
    public function fueraDeLaCaja(): static
    {
        return $this->state(fn (): array => ['cuenta_en_caja' => false]);
    }
}
