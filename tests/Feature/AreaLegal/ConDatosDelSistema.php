<?php

namespace Tests\Feature\AreaLegal;

use App\Models\Client;
use App\Models\Credit;
use App\Models\Garantia;
use App\Models\Headquarter;
use App\Models\SigmAviso;
use App\Models\User;
use App\Models\Vehiculo;
use Database\Seeders\PermissionCatalogSeeder;
use Spatie\Permission\Models\Permission;

/**
 * Lo que las pruebas de la caja del Área Legal necesitan del sistema de préstamos: un usuario con
 * los permisos de la caja, y un cliente con su préstamo, su vehículo y su constitución registrada
 * en el SIGM (lo que la caja solo lee).
 */
trait ConDatosDelSistema
{
    /** Usuario común (no director) con los permisos indicados marcados a su nombre. */
    private function usuarioCon(string ...$permisos): User
    {
        if (! Permission::query()->exists()) {
            $this->seed(PermissionCatalogSeeder::class);
        }
        $usuario = User::factory()->create(['username' => 'legal-'.fake()->unique()->numerify('####')]);
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }

    /** Cliente con un préstamo de S/ 5,000 y un vehículo. */
    private function prestamo(string $expediente = '9921', string $placa = 'LEG111', float $importe = 5000): Credit
    {
        $sede = Headquarter::firstOrCreate(['name' => 'Sede Legal'], ['status' => 'active']);
        $cliente = Client::create([
            'expediente' => $expediente, 'nombre' => 'ROSA LINDA', 'apellido_pat' => 'QUISPE', 'apellido_mat' => 'MAMANI',
            'tipo_documento' => 'DNI', 'documento' => '4678'.$expediente, 'headquarter_id' => $sede->id, 'status' => 'active',
        ]);
        Vehiculo::create(['client_id' => $cliente->id, 'placa' => $placa, 'marca' => 'TOYOTA', 'modelo' => 'HIACE']);

        return Credit::create([
            'client_id' => $cliente->id, 'fecha_prestamo' => '2026-11-02', 'importe' => $importe, 'cuotas' => 4,
            'tipo_planilla' => 1, 'interes' => 10, 'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => $sede->id,
        ]);
    }

    /** La constitución del préstamo tal como la deja la pestaña Documentos → SIGM. */
    private function constitucionEnElSigm(Credit $credito, string $formulario = '2026-000111', string $fecha = '2026-11-02'): SigmAviso
    {
        $garantia = Garantia::create(['credit_id' => $credito->id, 'client_id' => $credito->client_id]);
        $garantia->vehiculos()->attach(Vehiculo::where('client_id', $credito->client_id)->value('id'));

        return SigmAviso::create([
            'garantia_id' => $garantia->id, 'tipo' => 'constitucion', 'nro_formulario' => $formulario,
            'fecha_presentacion' => $fecha, 'tasa' => 4,
        ]);
    }
}
