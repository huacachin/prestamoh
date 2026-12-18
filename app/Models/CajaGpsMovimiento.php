<?php

namespace App\Models;

use App\Support\Auditable;
use Carbon\Carbon;
use Database\Factories\CajaGpsMovimientoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de la caja propia del GPS (18/12/2026): lo que antes era una fila de las hojas mensuales
 * del Excel «GPS. Ingreso Egreso». Un renglón puede traer un ingreso (lo cobrado por el equipo o la
 * recarga, con su forma de pago) y, a la vez, egresos en dos rubros (Ruhavik y Penalidad). El tercer
 * rubro del egreso, la recarga de SIM, va aparte: por equipo y por mes (CajaGpsRecarga). Los datos
 * del cliente son una copia de lectura: el enlace al cliente y al préstamo es opcional.
 *
 * El `periodo` (día 1 del mes) dice a qué mes pertenece. Se pone solo con el mes de la fecha y se
 * vuelve a calcular cuando la fecha cambia; solo la carga del Excel lo fija distinto, para los
 * renglones que el área anotó en la hoja de un mes con fecha de otro.
 */
class CajaGpsMovimiento extends Model
{
    /** @use HasFactory<CajaGpsMovimientoFactory> */
    use Auditable, HasFactory;

    public const AUDIT_MODULO = 'Caja GPS';

    /** Las dos formas de pago que usa el Excel del GPS. */
    public const FORMAS_PAGO = ['Efectivo', 'Cta. BCP'];

    protected $table = 'caja_gps_movimientos';

    protected $fillable = [
        'fecha', 'periodo', 'descripcion', 'placa',
        'client_id', 'credit_id', 'expediente', 'codigo', 'cliente_nombre', 'monto_prestamo',
        'ingreso', 'forma_pago', 'egreso_ruhavik', 'egreso_penalidad',
        'usuario', 'registrado_por', 'origen', 'excel_ref',
    ];

    protected $attributes = [
        'origen' => 'manual',
        'ingreso' => 0,
        'egreso_ruhavik' => 0,
        'egreso_penalidad' => 0,
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'periodo' => 'date',
            'monto_prestamo' => 'decimal:2',
            'ingreso' => 'decimal:2',
            'egreso_ruhavik' => 'decimal:2',
            'egreso_penalidad' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $movimiento): void {
            $sinPeriodo = $movimiento->periodo === null;
            $cambioSoloLaFecha = $movimiento->isDirty('fecha') && ! $movimiento->isDirty('periodo');

            if ($movimiento->fecha !== null && ($sinPeriodo || ($movimiento->exists && $cambioSoloLaFecha))) {
                $movimiento->periodo = $movimiento->fecha->copy()->startOfMonth();
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function credit(): BelongsTo
    {
        return $this->belongsTo(Credit::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    /** Renglones de un mes (el de su hoja en el Excel). */
    public function scopeDelMes(Builder $query, int $anio, int $mes): void
    {
        $query->whereDate('periodo', Carbon::create($anio, $mes, 1)->toDateString());
    }

    public function scopeConIngreso(Builder $query): void
    {
        $query->where('ingreso', '>', 0);
    }

    public function scopeConEgreso(Builder $query): void
    {
        $query->where(function (Builder $q): void {
            $q->where('egreso_ruhavik', '>', 0)->orWhere('egreso_penalidad', '>', 0);
        });
    }

    /** Busca por cliente, placa, descripción, expediente o código. */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);
        if ($texto === '') {
            return;
        }
        $como = '%'.addcslashes($texto, '%_\\').'%';

        $query->where(function (Builder $q) use ($como): void {
            foreach (['cliente_nombre', 'placa', 'descripcion', 'expediente', 'codigo'] as $columna) {
                $q->orWhere($columna, 'like', $como);
            }
        });
    }

    /** El orden del Excel: por fecha y, dentro del día, como se fueron anotando. */
    public function scopeEnOrden(Builder $query): void
    {
        $query->orderBy('fecha')->orderBy('id');
    }

    public function totalEgreso(): float
    {
        return round((float) $this->egreso_ruhavik + (float) $this->egreso_penalidad, 2);
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return trim($this->descripcion.' '.($this->placa ?? ''));
    }
}
