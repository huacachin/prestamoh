<?php

namespace App\Support\Documentacion;

/**
 * Las decisiones que definen a un modelo de contrato, como las muestran las
 * tablas de la Documentación: cada opción con su texto y con una clave, que
 * es la que le da su color (18/12/2026, Antony: «las columnas quién firma,
 * garantía, vehículos hay que diferenciarlos por badges de distintos colores
 * por opción»; ese mismo día, al verlas llenas, «se ve muy cargado»: quedó un
 * punto de color delante del texto).
 *
 * Los colores están en `app/vistas/_documentacion.scss` (`.doc-opcion-…`).
 * Una opción nueva sin color propio sale con el punto gris: se lee, pero no
 * se distingue; una prueba avisa.
 */
final class OpcionesDeModelo
{
    private const VEHICULOS = [
        'presente' => ['vehiculos-presente', 'Uno presente'],
        'futuro' => ['vehiculos-futuro', 'Uno futuro'],
        '2presentes' => ['vehiculos-dos-presentes', 'Dos presentes'],
        '2futuros' => ['vehiculos-dos-futuros', 'Dos futuros'],
        'futuro_presente' => ['vehiculos-futuro-presente', 'Uno futuro y uno presente'],
    ];

    /**
     * @param  array{personas: int|string, sexo: ?string, gps: bool, custodia: bool, bienes: string, destino: string}  $modelo  un modelo de ModelosContrato
     * @return array{quien: array{clave: string, texto: string}, garantia: array{clave: string, texto: string}, vehiculos: array{clave: string, texto: string}, deposito: array{clave: string, texto: string}}
     */
    public static function de(array $modelo): array
    {
        $quien = match (true) {
            $modelo['personas'] === 'empresa' => ['quien-empresa', 'Empresa'],
            $modelo['personas'] === 2 => ['quien-deudores', 'Dos deudores'],
            ($modelo['sexo'] ?? null) === 'F' => ['quien-deudora', 'Una deudora'],
            default => ['quien-deudor', 'Un deudor'],
        };

        $garantia = match (true) {
            $modelo['custodia'] => ['garantia-custodia', 'Custodia'],
            $modelo['gps'] => ['garantia-gps', 'Con GPS'],
            default => ['garantia-sin-gps', 'Sin GPS'],
        };

        // Si el depósito fue a la cuenta de quien firma, el texto dice de quién; la opción es la misma.
        $deposito = match ($modelo['destino']) {
            'tercero' => ['deposito-tercero', 'Cuenta de un tercero'],
            'gerente' => ['deposito-gerente', 'Cuenta del gerente'],
            default => ['deposito-propio', [
                'quien-empresa' => 'Cuenta de la empresa',
                'quien-deudores' => 'Cuenta de los deudores',
                'quien-deudora' => 'Cuenta de la deudora',
                'quien-deudor' => 'Cuenta del deudor',
            ][$quien[0]]],
        };

        return [
            'quien' => self::opcion(...$quien),
            'garantia' => self::opcion(...$garantia),
            'vehiculos' => self::opcion(...(self::VEHICULOS[$modelo['bienes']] ?? ['vehiculos-'.$modelo['bienes'], (string) $modelo['bienes']])),
            'deposito' => self::opcion(...$deposito),
        ];
    }

    /**
     * Cuántos vehículos lleva el contrato, sin distinguir presentes de futuros
     * (lo único que mira el resumen de cancelación del SIGM).
     *
     * @return array{clave: string, texto: string}
     */
    public static function cuantosVehiculos(int $vehiculos): array
    {
        return $vehiculos === 2 ? self::opcion('vehiculos-dos', 'Dos vehículos') : self::opcion('vehiculos-uno', 'Un vehículo');
    }

    /** @return array{clave: string, texto: string} */
    private static function opcion(string $clave, string $texto): array
    {
        return ['clave' => $clave, 'texto' => $texto];
    }
}
