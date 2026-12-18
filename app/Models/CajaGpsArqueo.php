<?php

namespace App\Models;

use App\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Arqueo de caja chica del GPS, uno por año (18/12/2026): lo que hay en efectivo y en Yape. El
 * balance lo compara con la utilidad acumulada del año, como la hoja «Balance» del Excel del GPS.
 */
class CajaGpsArqueo extends Model
{
    use Auditable;

    public const AUDIT_MODULO = 'Arqueo GPS';

    protected $table = 'caja_gps_arqueos';

    protected $fillable = ['anio', 'fecha', 'efectivo', 'yape', 'actualizado_por'];

    protected $attributes = [
        'efectivo' => 0,
        'yape' => 0,
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'efectivo' => 'decimal:2',
            'yape' => 'decimal:2',
        ];
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return (string) $this->anio;
    }
}
