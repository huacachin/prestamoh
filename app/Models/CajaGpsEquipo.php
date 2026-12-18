<?php

namespace App\Models;

use App\Support\Auditable;
use Carbon\Carbon;
use Database\Factories\CajaGpsEquipoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Equipo GPS del control de recargas de la caja del GPS (18/12/2026): una fila de las listas de la
 * hoja «Recarga» del Excel —placa, expediente, fecha de instalación, operador y número de la SIM— con
 * su modalidad de recarga (quincenal, fin de mes o semanal). Lo recargado cada mes va en
 * CajaGpsRecarga. Una misma placa puede estar dos veces si cambió de modalidad, como en el Excel.
 */
class CajaGpsEquipo extends Model
{
    /** @use HasFactory<CajaGpsEquipoFactory> */
    use Auditable, HasFactory;

    public const AUDIT_MODULO = 'Equipo GPS (recargas)';

    /** Las listas del Excel, en su orden. */
    public const MODALIDADES = [
        'quincenal' => 'Quincenal',
        'fin_de_mes' => 'Fin de mes',
        'semanal' => 'Semanal',
    ];

    protected $table = 'caja_gps_equipos';

    protected $fillable = [
        'placa', 'expediente', 'client_id', 'fecha_instalacion', 'operador', 'numero', 'modalidad',
        'activo', 'cuenta_en_caja', 'registrado_por', 'excel_ref',
    ];

    protected $attributes = [
        'modalidad' => 'quincenal',
        'activo' => true,
        'cuenta_en_caja' => true,
    ];

    protected function casts(): array
    {
        return [
            'fecha_instalacion' => 'date',
            'activo' => 'boolean',
            'cuenta_en_caja' => 'boolean',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function recargas(): HasMany
    {
        return $this->hasMany(CajaGpsRecarga::class, 'equipo_id');
    }

    /**
     * Los equipos que tocan en un mes: los activos ya instalados para entonces y, además, cualquiera
     * que tenga una recarga anotada en ese mes (aunque después se haya dado de baja).
     */
    public function scopeDelMes(Builder $query, int $anio, int $mes): void
    {
        $periodo = Carbon::create($anio, $mes, 1);

        $query->where(function (Builder $q) use ($periodo): void {
            $q->where(function (Builder $activos) use ($periodo): void {
                $activos->where('activo', true)->where(function (Builder $instalado) use ($periodo): void {
                    $instalado->whereNull('fecha_instalacion')->orWhereDate('fecha_instalacion', '<=', $periodo->copy()->endOfMonth()->toDateString());
                });
            })->orWhereHas('recargas', fn (Builder $recarga) => $recarga->whereDate('periodo', $periodo->toDateString()));
        });
    }

    /** El orden del Excel: por lista (modalidad) y, dentro, por fecha de instalación. */
    public function scopeEnOrden(Builder $query): void
    {
        $query->orderByRaw("FIELD(modalidad, 'quincenal', 'fin_de_mes', 'semanal')")->orderBy('fecha_instalacion')->orderBy('id');
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return $this->placa;
    }
}
