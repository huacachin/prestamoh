<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * 18/12/2026 (Antony): el Área Legal vuelve al menú, vacía, con tres pantallas
 * propias —Apertura de Caja, Ingreso y Egreso— que serán una caja aparte de la
 * del sistema. Cada una pide su permiso, como las de Caja. No se le otorgan a
 * nadie: el director las ve por serlo y a los demás se les marcan en
 * /users/{id}/perms.
 */
return new class extends Migration
{
    /** @var array<string, array{label: string, description: string}> */
    private array $perms = [
        'legal.apertura' => ['label' => 'Apertura Caja', 'description' => 'Apertura de la caja del Área Legal'],
        'legal.ingresos' => ['label' => 'Ingreso', 'description' => 'Ingresos de la caja del Área Legal'],
        'legal.egresos' => ['label' => 'Egreso', 'description' => 'Egresos de la caja del Área Legal'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->perms as $name => $extra) {
            Permission::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'legal', 'module_label' => 'Área Legal'] + $extra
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
