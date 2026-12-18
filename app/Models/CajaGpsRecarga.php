<?php

namespace App\Models;

use App\Support\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lo recargado a la SIM de un equipo en un mes (18/12/2026): la marca de S/ 5 de la hoja «Recarga»
 * del Excel del GPS. Una por equipo y por mes (en los equipos de recarga semanal, la suma del mes).
 * Es el tercer rubro del egreso de la caja del GPS; solo cuentan las de equipos que se pagan de la
 * caja (CajaGpsEquipo::cuenta_en_caja).
 */
class CajaGpsRecarga extends Model
{
    use Auditable;

    public const AUDIT_MODULO = 'Recarga de SIM (GPS)';

    /** Lo que cuesta la recarga mensual de una SIM. */
    public const MONTO_USUAL = 5.0;

    protected $table = 'caja_gps_recargas';

    protected $fillable = ['equipo_id', 'periodo', 'monto', 'registrado_por'];

    protected function casts(): array
    {
        return [
            'periodo' => 'date',
            'monto' => 'decimal:2',
        ];
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(CajaGpsEquipo::class, 'equipo_id');
    }

    public function scopeDelMes(Builder $query, int $anio, int $mes): void
    {
        $query->whereDate('periodo', Carbon::create($anio, $mes, 1)->toDateString());
    }

    /** Solo las de equipos cuyas recargas se pagan de la caja: las que cuentan como egreso. */
    public function scopeQueCuentan(Builder $query): void
    {
        $query->whereHas('equipo', fn (Builder $equipo) => $equipo->where('cuenta_en_caja', true));
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return trim(($this->equipo?->placa ?? '').' '.$this->periodo?->format('m/Y'));
    }
}
