<?php

namespace App\Support\AreaLegal;

use App\Models\AreaLegalMovimiento;
use App\Models\Client;
use App\Models\Credit;
use App\Models\SigmAviso;
use App\Models\Vehiculo;
use App\Services\Documentos\GeneradorSigm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo que la caja del Área Legal jala del sistema de préstamos (18/12/2026, Antony: «esto es
 * independiente a todo el sistema, pero la idea es jalar información de clientes»). Solo lee: los
 * datos se copian al renglón de la caja y ahí se pueden corregir sin tocar al cliente ni al préstamo.
 */
class DatosDeClientes
{
    /**
     * Los datos de un préstamo como van en un renglón de la caja.
     *
     * @return array{client_id: ?int, credit_id: ?int, expediente: string, codigo: string, cliente_nombre: string, placa: string, monto_prestamo: string, sigm_constitucion: string}
     */
    public static function delPrestamo(Credit $credit): array
    {
        $cliente = $credit->client;

        return [
            'client_id' => $cliente?->id,
            'credit_id' => (int) $credit->id,
            'expediente' => (string) ($cliente?->expediente ?? ''),
            'codigo' => (string) $credit->id,
            'cliente_nombre' => $cliente?->fullName() ?? '',
            'placa' => self::placas($credit),
            'monto_prestamo' => number_format((float) $credit->importe, 2, '.', ''),
            'sigm_constitucion' => (string) (GeneradorSigm::constitucionDe($credit)?->nro_formulario ?? ''),
        ];
    }

    /**
     * Un cliente sin préstamo elegido: solo su expediente y su nombre.
     *
     * @return array{client_id: ?int, credit_id: ?int, expediente: string, codigo: string, cliente_nombre: string, placa: string, monto_prestamo: string, sigm_constitucion: string}
     */
    public static function delCliente(Client $cliente): array
    {
        $placas = $cliente->vehiculos()->whereNull('vendido_el')->orderBy('id')->pluck('placa')->filter()->values();

        return [
            'client_id' => (int) $cliente->id,
            'credit_id' => null,
            'expediente' => (string) ($cliente->expediente ?? ''),
            'codigo' => '',
            'cliente_nombre' => $cliente->fullName(),
            'placa' => $placas->count() === 1 ? mb_strtoupper(trim((string) $placas->first())) : '',
            'monto_prestamo' => '',
            'sigm_constitucion' => '',
        ];
    }

    /**
     * Préstamos (y, si no hay, clientes) que calzan con lo escrito: código del préstamo o expediente
     * si es un número; si no, nombre del cliente o placa de alguno de sus vehículos.
     *
     * @return list<array{credito: ?int, cliente: int, titulo: string, detalle: string}>
     */
    public static function buscar(string $texto, int $limite = 10): array
    {
        $texto = trim($texto);
        $esNumero = ctype_digit($texto);
        // Un número se busca exacto (expediente o código), así que vale aunque sea de una cifra; un texto pide dos letras.
        if ($texto === '' || (! $esNumero && mb_strlen($texto) < 2)) {
            return [];
        }
        $delCliente = function (Builder $cliente) use ($texto, $esNumero): void {
            if ($esNumero) {
                $cliente->where('expediente', (int) $texto);

                return;
            }
            $placa = '%'.addcslashes(Client::placaNormalizada($texto), '%_\\').'%';
            $cliente->where(fn (Builder $porNombre) => $porNombre->nombreContiene($texto))
                ->orWhereHas('vehiculos', fn (Builder $vehiculo) => $vehiculo->whereRaw("REPLACE(REPLACE(UPPER(placa), '-', ''), ' ', '') LIKE ?", [$placa]));
        };

        $creditos = Credit::query()->with('client')
            ->where(function (Builder $credito) use ($texto, $esNumero, $delCliente): void {
                $credito->whereHas('client', fn (Builder $cliente) => $cliente->where($delCliente));
                if ($esNumero) {
                    $credito->orWhere('id', (int) $texto);
                }
            })
            ->orderByDesc('fecha_prestamo')->orderByDesc('id')->limit($limite)->get();

        $opciones = $creditos->map(fn (Credit $credito): array => [
            'credito' => (int) $credito->id,
            'cliente' => (int) $credito->client_id,
            'titulo' => $credito->client?->fullName() ?? '—',
            'detalle' => implode(' · ', array_filter([
                'Cód. '.$credito->id,
                $credito->client?->expediente ? 'Exp. '.$credito->client->expediente : null,
                'S/ '.number_format((float) $credito->importe, 2),
                $credito->fecha_prestamo ? date('d/m/Y', strtotime((string) $credito->fecha_prestamo)) : null,
                $credito->situacion,
            ])),
        ])->all();

        if ($opciones === []) {
            $opciones = Client::query()->titulares()->where($delCliente)->orderByDesc('id')->limit($limite)->get()
                ->map(fn (Client $cliente): array => [
                    'credito' => null,
                    'cliente' => (int) $cliente->id,
                    'titulo' => $cliente->fullName(),
                    'detalle' => trim(($cliente->expediente ? 'Exp. '.$cliente->expediente.' · ' : '').'sin préstamos'),
                ])->all();
        }

        return $opciones;
    }

    /**
     * Constituciones registradas en la pestaña Documentos → SIGM dentro de un mes que todavía no
     * tienen renglón en la caja: las que falta cobrar.
     *
     * @return Collection<int, SigmAviso>
     */
    public static function constitucionesPendientes(int $anio, int $mes): Collection
    {
        return SigmAviso::query()->with(['garantia.credit.client'])
            ->where('tipo', 'constitucion')->where('estado', '!=', 'anulado')
            ->whereRaw('YEAR(COALESCE(fecha_presentacion, created_at)) = ? AND MONTH(COALESCE(fecha_presentacion, created_at)) = ?', [$anio, $mes])
            ->whereNotIn('id', AreaLegalMovimiento::query()->whereNotNull('sigm_aviso_id')->select('sigm_aviso_id'))
            ->orderByRaw('COALESCE(fecha_presentacion, created_at)')->orderBy('id')
            ->get();
    }

    /**
     * Placas del préstamo: las de su garantía registrada; si no tiene, las que se le prendaron en la
     * pestaña Vehículos; y si tampoco, la del cliente cuando solo tiene un vehículo.
     */
    private static function placas(Credit $credit): string
    {
        $deLaGarantia = DB::table('garantia_vehiculo')
            ->join('garantias', 'garantias.id', '=', 'garantia_vehiculo.garantia_id')
            ->where('garantias.credit_id', $credit->id)->pluck('garantia_vehiculo.vehiculo_id');
        $prendados = DB::table('credit_vehiculo')->where('credit_id', $credit->id)->where('prendado', true)->pluck('vehiculo_id');

        $ids = $deLaGarantia->isNotEmpty() ? $deLaGarantia : $prendados;
        $placas = $ids->isNotEmpty()
            ? Vehiculo::query()->whereKey($ids->all())->orderBy('id')->pluck('placa')
            : Vehiculo::query()->where('client_id', $credit->client_id)->whereNull('vendido_el')->orderBy('id')->pluck('placa');
        $placas = $placas->map(fn (?string $placa): string => mb_strtoupper(trim((string) $placa)))->filter()->unique()->values();

        return $ids->isEmpty() && $placas->count() !== 1 ? '' : $placas->implode(' / ');
    }
}
