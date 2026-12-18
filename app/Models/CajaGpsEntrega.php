<?php

namespace App\Models;

use App\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Entrega de efectivo de la caja chica del GPS (18/12/2026): plata que sale de la caja chica hacia
 * quien la recibe. Va por año, como las filas «Entrega de efectivo» de la hoja «Balance» del Excel
 * del GPS, y se resta del total de caja chica para saber el saldo disponible.
 */
class CajaGpsEntrega extends Model
{
    use Auditable;

    public const AUDIT_MODULO = 'Entrega de efectivo GPS';

    protected $table = 'caja_gps_entregas';

    protected $fillable = ['anio', 'fecha', 'entregado_a', 'monto', 'registrado_por', 'excel_ref'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto' => 'decimal:2',
        ];
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return trim(($this->entregado_a ?? '').' '.$this->fecha?->format('d/m/Y'));
    }
}
