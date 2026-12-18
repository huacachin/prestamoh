<?php

namespace App\Console\Commands\Concerns;

use App\Models\Client;
use App\Models\Credit;
use App\Models\User;

/**
 * Lo que comparten las cargas de los Excel de las cajas de área (Área Legal y GPS): a qué cliente,
 * préstamo y usuario del sistema apunta un renglón del libro. Solo lee.
 */
trait EnlazaLibroDeCaja
{
    /** @var array<string, ?int> */
    private array $usuarios = [];

    /**
     * Cliente y préstamo del sistema a los que apunta el renglón, solo cuando lo que dice el libro
     * coincide: el código es un préstamo cuyo cliente tiene ese expediente (un código se reutiliza
     * cuando su préstamo se elimina, y sin el expediente podría ser el de otra persona).
     *
     * @param  array<string, mixed>  $renglon
     * @return array{0: ?int, 1: ?int}
     */
    private function enlace(array $renglon): array
    {
        $codigo = $renglon['codigo'];
        $expediente = $renglon['expediente'];

        if ($codigo !== null && ctype_digit($codigo)) {
            $credito = Credit::query()->with('client:id,expediente')->find((int) $codigo, ['id', 'client_id']);
            if ($credito !== null && ($expediente === null || (string) $credito->client?->expediente === $expediente)) {
                return [(int) $credito->client_id, (int) $credito->id];
            }
        }
        if ($expediente !== null && ctype_digit($expediente)) {
            $clientes = Client::query()->titulares()->where('expediente', (int) $expediente)->limit(2)->pluck('id');
            if ($clientes->count() === 1) {
                return [(int) $clientes->first(), null];
            }
        }

        return [null, null];
    }

    /** Usuario del sistema que corresponde a la columna USUA. («Ana P.»), si hay uno solo con ese nombre. */
    private function usuario(?string $texto): ?int
    {
        if ($texto === null) {
            return null;
        }
        if (! array_key_exists($texto, $this->usuarios)) {
            $nombre = trim((string) preg_replace('/\s+\S\.?$/u', '', $texto));
            $hallados = $nombre === '' ? collect() : User::query()->where('name', 'like', "%{$nombre}%")->limit(2)->pluck('id');
            $this->usuarios[$texto] = $hallados->count() === 1 ? (int) $hallados->first() : null;
        }

        return $this->usuarios[$texto];
    }
}
