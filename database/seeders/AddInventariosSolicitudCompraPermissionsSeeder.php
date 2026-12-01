<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Agrega los permisos de solicitudes de compra y productos alternos del módulo
 * Inventarios. Quien enseña (profesor, auxiliar) puede registrar solicitudes;
 * decidirlas y administrar la base de productos alternos queda en coordinación.
 * Seguro de correr múltiples veces (usa firstOrCreate + syncRoles).
 *
 * Ejecutar con: php artisan db:seed --class=AddInventariosSolicitudCompraPermissionsSeeder
 */
class AddInventariosSolicitudCompraPermissionsSeeder extends Seeder
{
    /**
     * Ejecuta el seeder de permisos.
     */
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $superusuario = Role::firstOrCreate(['name' => 'superusuario', 'guard_name' => 'web']);
        $coordinador = Role::firstOrCreate(['name' => 'coordinador',  'guard_name' => 'web']);
        $profesor = Role::firstOrCreate(['name' => 'profesor',     'guard_name' => 'web']);
        $auxiliar = Role::firstOrCreate(['name' => 'auxiliar',     'guard_name' => 'web']);

        $gestion = [$superusuario, $coordinador];
        $solicitantes = [$superusuario, $coordinador, $profesor, $auxiliar];

        $permisos = [
            'inv_solicitudes' => ['Ver sus solicitudes de compra (y las radicadas, si puede aprobar)', $solicitantes],
            'inv_solicitudesCrear' => ['Crear, editar, enviar y cancelar sus solicitudes de compra', $solicitantes],
            'inv_solicitudesAprobar' => ['Aprobar o rechazar los elementos de las solicitudes de compra', $gestion],
            'inv_productosAlternos' => ['Ver la base de productos alternos (compras ocasionales)', $gestion],
            'inv_productosAlternosCrear' => ['Crear productos alternos', $gestion],
            'inv_productosAlternosEditar' => ['Editar productos alternos', $gestion],
            'inv_productosAlternosInactivar' => ['Eliminar y restaurar productos alternos', [$superusuario]],
        ];

        foreach ($permisos as $nombre => [$descripcion, $roles]) {
            Permission::firstOrCreate(['name' => $nombre], ['descripcion' => $descripcion])->syncRoles($roles);
        }

        $this->command?->info('Permisos de solicitudes de compra aplicados correctamente.');
    }
}
