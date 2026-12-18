<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * 18/12/2026 (Antony): «necesito un módulo que no diga legal sino GPS, con lo mismo: apertura,
 * ingresos, egreso». La caja propia del GPS tiene tres pantallas y cada una pide su permiso, como
 * las del Área Legal. No se le otorgan a nadie: el director las ve por serlo y a los demás se les
 * marcan en /users/{id}/perms.
 */
return new class extends Migration
{
    /** @var array<string, array{label: string, description: string}> */
    private array $perms = [
        'gps.apertura' => ['label' => 'Apertura Caja', 'description' => 'Apertura (balance) de la caja del GPS'],
        'gps.ingresos' => ['label' => 'Ingreso', 'description' => 'Ingresos de la caja del GPS'],
        'gps.egresos' => ['label' => 'Egreso', 'description' => 'Egresos de la caja del GPS y recargas de SIM'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->perms as $name => $extra) {
            Permission::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'gps', 'module_label' => 'GPS'] + $extra
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys($this->perms))
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
