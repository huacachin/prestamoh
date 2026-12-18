<?php

namespace App\Models;

use App\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Arqueo de caja chica del Área Legal, uno por año (18/12/2026): lo que hay en efectivo y en Yape y
 * lo pendiente de entregar. El balance lo compara con la utilidad acumulada del año, como la hoja
 * «Balance» del Excel del área.
 */
class AreaLegalArqueo extends Model
{
    use Auditable;

    public const AUDIT_MODULO = 'Arqueo Área Legal';

    protected $table = 'area_legal_arqueos';

    protected $fillable = ['anio', 'fecha', 'efectivo', 'yape', 'pendiente_entregar', 'actualizado_por'];

    protected $attributes = [
        'efectivo' => 0,
        'yape' => 0,
        'pendiente_entregar' => 0,
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'efectivo' => 'decimal:2',
            'yape' => 'decimal:2',
            'pendiente_entregar' => 'decimal:2',
        ];
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return (string) $this->anio;
    }
}
