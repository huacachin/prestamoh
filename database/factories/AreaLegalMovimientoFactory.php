<?php

namespace Database\Factories;

use App\Models\AreaLegalMovimiento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AreaLegalMovimiento>
 */
class AreaLegalMovimientoFactory extends Factory
{
    /**
     * Un cobro suelto de la caja del Área Legal, en efectivo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fecha' => now()->toDateString(),
            'tipo' => 'varios',
            'descripcion' => 'Asesoría '.fake()->unique()->numerify('####'),
            'ingreso' => 100,
            'forma_pago' => 'Efectivo',
            'usuario' => 'Ana P.',
            'origen' => 'manual',
        ];
    }

    /** Un gasto suelto, sin cobro: va al rubro Otros. */
    public function gasto(float $monto = 50): static
    {
        return $this->state(fn (): array => [
            'ingreso' => 0,
            'forma_pago' => null,
            'egreso_otros' => $monto,
        ]);
    }

    /** Constitución SIGM: lo cobrado más la tasa del SIGM. */
    public function constitucion(float $cobrado = 400, float $prestamo = 10000): static
    {
        return $this->state(fn (): array => [
            'tipo' => 'constitucion',
            'descripcion' => AreaLegalMovimiento::DESCRIPCION_CONSTITUCION,
            'monto_prestamo' => $prestamo,
            'ingreso' => $cobrado,
            'egreso_sigm' => 4,
        ]);
    }

    /** Cancelación SIGM: solo la tasa del SIGM. */
    public function cancelacion(float $prestamo = 10000): static
    {
        return $this->state(fn (): array => [
            'tipo' => 'cancelacion',
            'descripcion' => AreaLegalMovimiento::DESCRIPCION_CANCELACION,
            'monto_prestamo' => $prestamo,
            'ingreso' => 0,
            'forma_pago' => null,
            'egreso_sigm' => 4,
        ]);
    }
}
