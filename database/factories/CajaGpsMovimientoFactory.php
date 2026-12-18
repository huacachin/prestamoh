<?php

namespace Database\Factories;

use App\Models\CajaGpsMovimiento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CajaGpsMovimiento>
 */
class CajaGpsMovimientoFactory extends Factory
{
    /**
     * Una recarga cobrada a un cliente, en efectivo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fecha' => now()->toDateString(),
            'descripcion' => 'Recarga',
            'placa' => 'GPS'.fake()->unique()->numerify('###'),
            'ingreso' => 160,
            'forma_pago' => 'Efectivo',
            'usuario' => 'Ana P.',
            'origen' => 'manual',
        ];
    }

    /** Equipo nuevo con su recarga: lo cobrado y lo que cuesta el equipo (rubro Ruhavik). */
    public function equipo(float $cobrado = 400, float $costo = 50): static
    {
        return $this->state(fn (): array => [
            'descripcion' => 'Equipo y Recarga',
            'ingreso' => $cobrado,
            'egreso_ruhavik' => $costo,
        ]);
    }

    /** Un gasto suelto, sin cobro ni placa: va al rubro Ruhavik. */
    public function gasto(float $monto = 100): static
    {
        return $this->state(fn (): array => [
            'descripcion' => 'Suscripción de la plataforma '.fake()->unique()->numerify('####'),
            'placa' => null,
            'ingreso' => 0,
            'forma_pago' => null,
            'egreso_ruhavik' => $monto,
        ]);
    }
}
