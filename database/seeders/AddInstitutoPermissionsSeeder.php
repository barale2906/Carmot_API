<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Agrega los permisos de los datos institucionales (Configuración → Instituto).
 * Seguro de correr múltiples veces (usa firstOrCreate).
 *
 * Ejecutar con: php artisan db:seed --class=AddInstitutoPermissionsSeeder
 */
class AddInstitutoPermissionsSeeder extends Seeder
{
    /**
     * Ejecuta el seeder de permisos.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $superusuario = Role::firstOrCreate(['name' => 'superusuario', 'guard_name' => 'web']);
        $coordinador = Role::firstOrCreate(['name' => 'coordinador', 'guard_name' => 'web']);

        Permission::firstOrCreate(['name' => 'co_institutos'], ['descripcion' => 'ver datos del instituto'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'co_institutosCrear'], ['descripcion' => 'crear datos del instituto'])
            ->syncRoles([$superusuario]);

        Permission::firstOrCreate(['name' => 'co_institutosEditar'], ['descripcion' => 'editar datos del instituto'])
            ->syncRoles([$superusuario]);

        Permission::firstOrCreate(['name' => 'co_institutosInactivar'], ['descripcion' => 'eliminar y restaurar datos del instituto'])
            ->syncRoles([$superusuario]);
    }
}
