<?php

namespace App\Models;

use App\Support\Auditable;
use Database\Factories\CajaGpsCuentaPorCobrarFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Cuenta por cobrar del arqueo del GPS (18/12/2026): plata de la caja chica que alguien debe
 * devolver. Va por año, como la lista de la hoja «Balance» del Excel del GPS, y su suma entra al
 * total de caja chica.
 */
class CajaGpsCuentaPorCobrar extends Model
{
    /** @use HasFactory<CajaGpsCuentaPorCobrarFactory> */
    use Auditable, HasFactory;

    public const AUDIT_MODULO = 'Cuenta por cobrar GPS';

    protected $table = 'caja_gps_cuentas_por_cobrar';

    protected $fillable = [
        'anio', 'responsable', 'descripcion', 'fecha_movimiento', 'fecha_pago', 'monto', 'registrado_por', 'excel_ref',
    ];

    protected function casts(): array
    {
        return [
            'fecha_movimiento' => 'date',
            'fecha_pago' => 'date',
            'monto' => 'decimal:2',
        ];
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return $this->descripcion;
    }
}
