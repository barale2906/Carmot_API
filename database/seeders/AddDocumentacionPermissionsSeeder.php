<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Agrega los permisos del módulo Academico → Documentación.
 * Seguro de correr múltiples veces (usa firstOrCreate).
 *
 * Ejecutar con: php artisan db:seed --class=AddDocumentacionPermissionsSeeder
 */
class AddDocumentacionPermissionsSeeder extends Seeder
{
    /**
     * Ejecuta el seeder de permisos.
     */
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $superusuario = Role::firstOrCreate(['name' => 'superusuario', 'guard_name' => 'web']);
        $coordinador = Role::firstOrCreate(['name' => 'coordinador',  'guard_name' => 'web']);

        Permission::firstOrCreate(['name' => 'aca_docTipos'],
            ['descripcion' => 'Ver tipos de documento'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docTipoCrear'],
            ['descripcion' => 'Crear tipos de documento'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docTipoEditar'],
            ['descripcion' => 'Editar tipos de documento'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docTipoVariables'],
            ['descripcion' => 'Definir las variables habilitadas de un tipo de documento'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docTipoInactivar'],
            ['descripcion' => 'Inactivar y eliminar tipos de documento'])
            ->syncRoles([$superusuario]);

        Permission::firstOrCreate(['name' => 'aca_docPlantillas'],
            ['descripcion' => 'Ver versiones de plantilla de documentos'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docPlantillaCrear'],
            ['descripcion' => 'Crear versiones de plantilla de documentos'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docPlantillaEditar'],
            ['descripcion' => 'Editar versiones de plantilla en proceso'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docPlantillaAprobar'],
            ['descripcion' => 'Aprobar y activar versiones de plantilla'])
            ->syncRoles([$superusuario]);

        Permission::firstOrCreate(['name' => 'aca_docPlantillaClonar'],
            ['descripcion' => 'Clonar una versión de plantilla'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docPlantillaInactivar'],
            ['descripcion' => 'Inactivar y eliminar versiones de plantilla'])
            ->syncRoles([$superusuario]);

        Permission::firstOrCreate(['name' => 'aca_docFirmantes'],
            ['descripcion' => 'Ver los firmantes del instituto'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docFirmanteCrear'],
            ['descripcion' => 'Registrar firmantes del instituto y crear reemplazos'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docFirmanteEditar'],
            ['descripcion' => 'Editar firmantes del instituto en proceso'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_docFirmanteAprobar'],
            ['descripcion' => 'Aprobar firmantes del instituto'])
            ->syncRoles([$superusuario]);

        Permission::firstOrCreate(['name' => 'aca_docFirmanteInactivar'],
            ['descripcion' => 'Inactivar y eliminar firmantes del instituto'])
            ->syncRoles([$superusuario]);

        $auxiliar = Role::firstOrCreate(['name' => 'auxiliar', 'guard_name' => 'web']);

        // Quien matricula (auxiliar) captura las firmas con la tableta y imprime los documentos firmados.
        Permission::firstOrCreate(['name' => 'aca_firmaCapturar'],
            ['descripcion' => 'Capturar firmas y huellas de los documentos de matrícula'])
            ->syncRoles([$superusuario, $coordinador, $auxiliar]);

        Permission::firstOrCreate(['name' => 'aca_firmaRevocar'],
            ['descripcion' => 'Revocar firmas y huellas capturadas'])
            ->syncRoles([$superusuario, $coordinador]);

        Permission::firstOrCreate(['name' => 'aca_firmaRender'],
            ['descripcion' => 'Ver las firmas dibujadas al imprimir documentos (descifra los códigos)'])
            ->syncRoles([$superusuario, $coordinador, $auxiliar]);

        Permission::firstOrCreate(['name' => 'aca_documentos'],
            ['descripcion' => 'Ver documentos generados'])
            ->syncRoles([$superusuario, $coordinador, $auxiliar]);

        Permission::firstOrCreate(['name' => 'aca_documentoGenerar'],
            ['descripcion' => 'Generar documentos desde una plantilla'])
            ->syncRoles([$superusuario, $coordinador, $auxiliar]);

        Permission::firstOrCreate(['name' => 'aca_documentoSubir'],
            ['descripcion' => 'Cargar documentos firmados escaneados'])
            ->syncRoles([$superusuario, $coordinador, $auxiliar]);

        Permission::firstOrCreate(['name' => 'aca_documentoAnular'],
            ['descripcion' => 'Anular y eliminar documentos'])
            ->syncRoles([$superusuario, $coordinador]);
    }
}
