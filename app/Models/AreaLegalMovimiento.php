<?php

namespace App\Models;

use App\Support\Auditable;
use Carbon\Carbon;
use Database\Factories\AreaLegalMovimientoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de la caja propia del Área Legal (18/12/2026): lo que antes era una fila del Excel «Leg.
 * Ase. Ingreso Egreso». Un renglón puede traer un ingreso (lo cobrado, con su forma de pago) y, a
 * la vez, egresos en tres rubros (SIGM, Notaría, Otros). Los datos del cliente son una copia de
 * lectura: el enlace al cliente, al préstamo y al registro SIGM es opcional.
 *
 * El `periodo` (día 1 del mes) dice a qué mes pertenece. Se pone solo con el mes de la fecha y se
 * vuelve a calcular cuando la fecha cambia; solo la carga del Excel lo fija distinto, para los
 * renglones que el área anotó en la hoja de un mes con fecha de otro.
 */
class AreaLegalMovimiento extends Model
{
    /** @use HasFactory<AreaLegalMovimientoFactory> */
    use Auditable, HasFactory;

    public const AUDIT_MODULO = 'Caja Área Legal';

    /** Los tres bloques de cada mes, en el orden del Excel. */
    public const TIPOS = [
        'varios' => 'Varios',
        'constitucion' => 'Constitución SIGM',
        'cancelacion' => 'Cancelación SIGM',
    ];

    public const FORMAS_PAGO = ['Efectivo', 'Cta. BCP', 'Cta. BCP Pers.'];

    /** Descripción con la que el área anota cada trámite SIGM (se puede cambiar en el renglón). */
    public const DESCRIPCION_CONSTITUCION = 'Const.de gar. Mob.con deposito - SIGM';

    public const DESCRIPCION_CANCELACION = 'Cancelación SIGM';

    protected $table = 'area_legal_movimientos';

    protected $fillable = [
        'fecha', 'periodo', 'tipo', 'descripcion', 'placa', 'sigm_constitucion', 'sigm_cancelacion',
        'client_id', 'credit_id', 'expediente', 'codigo', 'cliente_nombre', 'monto_prestamo',
        'ingreso', 'forma_pago', 'egreso_sigm', 'egreso_notaria', 'egreso_otros',
        'sigm_aviso_id', 'usuario', 'registrado_por', 'origen', 'excel_ref',
    ];

    protected $attributes = [
        'tipo' => 'varios',
        'origen' => 'manual',
        'ingreso' => 0,
        'egreso_sigm' => 0,
        'egreso_notaria' => 0,
        'egreso_otros' => 0,
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'periodo' => 'date',
            'monto_prestamo' => 'decimal:2',
            'ingreso' => 'decimal:2',
            'egreso_sigm' => 'decimal:2',
            'egreso_notaria' => 'decimal:2',
            'egreso_otros' => 'decimal:2',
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

    public function sigmAviso(): BelongsTo
    {
        return $this->belongsTo(SigmAviso::class);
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
            $q->where('egreso_sigm', '>', 0)->orWhere('egreso_notaria', '>', 0)->orWhere('egreso_otros', '>', 0);
        });
    }

    /** Busca por cliente, placa, descripción, expediente, código o N° de formulario. */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);
        if ($texto === '') {
            return;
        }
        $como = '%'.addcslashes($texto, '%_\\').'%';

        $query->where(function (Builder $q) use ($como): void {
            foreach (['cliente_nombre', 'placa', 'descripcion', 'expediente', 'codigo', 'sigm_constitucion', 'sigm_cancelacion'] as $columna) {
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
        return round((float) $this->egreso_sigm + (float) $this->egreso_notaria + (float) $this->egreso_otros, 2);
    }

    /** Texto corto para la descripción de auditoría. */
    public function auditNombre(): ?string
    {
        return trim($this->descripcion.' '.($this->cliente_nombre ?? ''));
    }
}
