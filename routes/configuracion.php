<?php

use App\Http\Controllers\Api\Configuracion\AreaController;
use App\Http\Controllers\Api\Configuracion\BancoController;
use App\Http\Controllers\Api\Configuracion\CuentaBancariaController;
use App\Http\Controllers\Api\Configuracion\DiaNoLaborableController;
use App\Http\Controllers\Api\Configuracion\EpsController;
use App\Http\Controllers\Api\Configuracion\HorarioController;
use App\Http\Controllers\Api\Configuracion\InstitutoController;
use App\Http\Controllers\Api\Configuracion\PerfilController;
use App\Http\Controllers\Api\Configuracion\PermissionController;
use App\Http\Controllers\Api\Configuracion\PoblacionController;
use App\Http\Controllers\Api\Configuracion\RolController;
use App\Http\Controllers\Api\Configuracion\SedeController;
use App\Http\Controllers\Api\Configuracion\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Configuración API Routes
|--------------------------------------------------------------------------
|
| Estas rutas son cargadas por RouteServiceProvider dentro de un grupo que
| Se le asigna el grupo de middleware "api". ¡Disfruta creando tu API de configuración!
|
*/

// Todas las rutas de configuración requieren autenticación con Sanctum.
// Los permisos específicos para cada acción se manejan en los controladores.
Route::middleware('auth:sanctum')->group(function () {
    // Perfil propio: cambio de contraseña (F03)
    Route::put('perfil/contrasena', [PerfilController::class, 'cambiarContrasena'])->name('perfil.contrasena');

    // Rutas de usuarios (rutas específicas antes del apiResource para evitar conflictos con {user})
    Route::prefix('users')->group(function () {
        Route::get('filters', [UserController::class, 'filters'])
            ->name('users.filters');
        Route::get('statistics', [UserController::class, 'statistics'])
            ->name('users.statistics');
    });
    Route::post('users/restore/{user}', [UserController::class, 'restore']);
    Route::delete('users/force/{user}', [UserController::class, 'forceDelete'])
        ->name('users.force-delete');
    Route::apiResource('users', UserController::class);

    // Rutas de poblaciones
    Route::prefix('poblaciones')->group(function () {
        Route::get('filters/options', [PoblacionController::class, 'filters'])
            ->name('poblaciones.filters');
        Route::get('statistics', [PoblacionController::class, 'statistics'])
            ->name('poblaciones.statistics');
        Route::patch('{poblacion}/toggle-status', [PoblacionController::class, 'toggleStatus'])
            ->name('poblaciones.toggle-status');
    });
    Route::get('poblaciones', [PoblacionController::class, 'index'])
        ->name('poblaciones.index');
    Route::get('poblaciones/{poblacion}', [PoblacionController::class, 'show'])
        ->name('poblaciones.show');

    // Rutas de sedes (rutas específicas antes del apiResource para evitar conflictos con {sede})
    Route::prefix('sedes')->group(function () {
        Route::get('activas', [SedeController::class, 'activas'])
            ->name('sedes.activas');
        Route::get('trashed', [SedeController::class, 'trashed'])
            ->name('sedes.trashed');
        Route::get('filters/options', [SedeController::class, 'filters'])
            ->name('sedes.filters');
        Route::get('statistics', [SedeController::class, 'statistics'])
            ->name('sedes.statistics');
    });
    Route::post('sedes/restore/{sede}', [SedeController::class, 'restore'])
        ->name('sedes.restore');
    Route::delete('sedes/force/{sede}', [SedeController::class, 'forceDelete'])
        ->name('sedes.force-delete');
    Route::apiResource('sedes', SedeController::class);

    // Rutas de áreas (rutas específicas antes del apiResource para evitar conflictos con {area})
    Route::prefix('areas')->group(function () {
        Route::get('trashed', [AreaController::class, 'trashed'])
            ->name('areas.trashed');
        Route::get('filters/options', [AreaController::class, 'filters'])
            ->name('areas.filters');
        Route::get('statistics', [AreaController::class, 'statistics'])
            ->name('areas.statistics');
    });
    Route::post('areas/restore/{area}', [AreaController::class, 'restore'])
        ->name('areas.restore');
    Route::delete('areas/force/{area}', [AreaController::class, 'forceDelete'])
        ->name('areas.force-delete');
    Route::apiResource('areas', AreaController::class);

    // Rutas de horarios (rutas específicas antes del apiResource para evitar conflictos con {horario})
    Route::prefix('horarios')->group(function () {
        Route::get('semanario', [HorarioController::class, 'semanario'])
            ->name('horarios.semanario');
        Route::get('trashed', [HorarioController::class, 'trashed'])
            ->name('horarios.trashed');
        Route::get('filters/options', [HorarioController::class, 'filters'])
            ->name('horarios.filters');
        Route::get('statistics', [HorarioController::class, 'statistics'])
            ->name('horarios.statistics');
    });
    Route::post('horarios/restore/{horario}', [HorarioController::class, 'restore'])
        ->name('horarios.restore');
    Route::delete('horarios/force/{horario}', [HorarioController::class, 'forceDelete'])
        ->name('horarios.force-delete');
    Route::apiResource('horarios', HorarioController::class);

    // ──────────────────────────────────────────────────────────────────────────
    // Rutas de EPS (rutas específicas antes del apiResource para evitar conflictos con {ep})
    // ──────────────────────────────────────────────────────────────────────────
    Route::prefix('eps')->group(function () {
        Route::get('activas', [EpsController::class, 'activas'])
            ->name('eps.activas');
        Route::get('trashed', [EpsController::class, 'trashed'])
            ->name('eps.trashed');
        Route::get('filters/options', [EpsController::class, 'filters'])
            ->name('eps.filters');
        Route::get('statistics', [EpsController::class, 'statistics'])
            ->name('eps.statistics');
        Route::get('importar/plantilla', [EpsController::class, 'plantilla'])
            ->name('eps.plantilla');
        Route::post('importar', [EpsController::class, 'importar'])
            ->name('eps.importar');
    });
    Route::post('eps/restore/{ep}', [EpsController::class, 'restore'])
        ->name('eps.restore');
    Route::delete('eps/force/{ep}', [EpsController::class, 'forceDelete'])
        ->name('eps.force-delete');
    Route::apiResource('eps', EpsController::class)->parameters(['eps' => 'ep']);

    // ──────────────────────────────────────────────────────────────────────────
    // Calendario de días no laborables (rutas específicas antes del apiResource
    // para evitar conflictos con {diaNoLaborable}). Cada cambio recalcula los
    // ciclos afectados.
    // ──────────────────────────────────────────────────────────────────────────
    Route::prefix('dias-no-laborables')->group(function () {
        Route::get('calendario', [DiaNoLaborableController::class, 'calendario'])
            ->name('dias-no-laborables.calendario');
        Route::get('trashed', [DiaNoLaborableController::class, 'trashed'])
            ->name('dias-no-laborables.trashed');
        Route::get('filters/options', [DiaNoLaborableController::class, 'filters'])
            ->name('dias-no-laborables.filters');
        Route::get('statistics', [DiaNoLaborableController::class, 'statistics'])
            ->name('dias-no-laborables.statistics');
        Route::post('rango', [DiaNoLaborableController::class, 'rango'])
            ->name('dias-no-laborables.rango');
        Route::post('generar-festivos', [DiaNoLaborableController::class, 'generarFestivos'])
            ->name('dias-no-laborables.generar-festivos');
        Route::post('restore/{id}', [DiaNoLaborableController::class, 'restore'])
            ->name('dias-no-laborables.restore');
        Route::delete('force/{id}', [DiaNoLaborableController::class, 'forceDelete'])
            ->name('dias-no-laborables.force-delete');
    });
    Route::apiResource('dias-no-laborables', DiaNoLaborableController::class)
        ->parameters(['dias-no-laborables' => 'diaNoLaborable']);

    // ──────────────────────────────────────────────────────────────────────────
    // Rutas de roles
    // ──────────────────────────────────────────────────────────────────────────
    Route::prefix('roles')->group(function () {
        Route::patch('{rol}/toggle-status', [RolController::class, 'toggleStatus'])
            ->name('roles.toggle-status');
        Route::put('{rol}/permisos', [RolController::class, 'syncPermisos'])
            ->name('roles.sync-permisos');
        Route::post('{rol}/permisos/{permission}', [RolController::class, 'addPermiso'])
            ->name('roles.add-permiso');
        Route::delete('{rol}/permisos/{permission}', [RolController::class, 'removePermiso'])
            ->name('roles.remove-permiso');
    });
    Route::apiResource('roles', RolController::class)->parameters(['roles' => 'rol']);

    // ──────────────────────────────────────────────────────────────────────────
    // Rutas de permisos (solo lectura)
    // ──────────────────────────────────────────────────────────────────────────
    Route::get('permisos', [PermissionController::class, 'index'])
        ->name('permisos.index');

    // ──────────────────────────────────────────────────────────────────────────
    // Rutas de bancos
    // ──────────────────────────────────────────────────────────────────────────
    Route::prefix('bancos')->group(function () {
        Route::get('activos', [BancoController::class, 'activos'])
            ->name('bancos.activos');
        Route::get('trashed', [BancoController::class, 'trashed'])
            ->name('bancos.trashed');
        Route::get('filters/options', [BancoController::class, 'filters'])
            ->name('bancos.filters');
        Route::get('statistics', [BancoController::class, 'statistics'])
            ->name('bancos.statistics');
    });
    Route::post('bancos/restore/{banco}', [BancoController::class, 'restore'])
        ->name('bancos.restore');
    Route::delete('bancos/force/{banco}', [BancoController::class, 'forceDelete'])
        ->name('bancos.force-delete');
    Route::apiResource('bancos', BancoController::class);

    // ──────────────────────────────────────────────────────────────────────────
    // Rutas del instituto (datos institucionales de los documentos legales)
    // ──────────────────────────────────────────────────────────────────────────
    Route::prefix('institutos')->group(function () {
        Route::get('vigente', [InstitutoController::class, 'vigente'])
            ->name('institutos.vigente');
        Route::get('trashed', [InstitutoController::class, 'trashed'])
            ->name('institutos.trashed');
        Route::get('filters/options', [InstitutoController::class, 'filters'])
            ->name('institutos.filters');
    });
    Route::post('institutos/restore/{instituto}', [InstitutoController::class, 'restore'])
        ->name('institutos.restore');
    Route::apiResource('institutos', InstitutoController::class);

    // ──────────────────────────────────────────────────────────────────────────
    // Rutas de cuentas bancarias del instituto (destino de las transferencias)
    // ──────────────────────────────────────────────────────────────────────────
    Route::prefix('cuentas-bancarias')->group(function () {
        Route::get('activas', [CuentaBancariaController::class, 'activas'])
            ->name('cuentas-bancarias.activas');
        Route::get('trashed', [CuentaBancariaController::class, 'trashed'])
            ->name('cuentas-bancarias.trashed');
        Route::get('filters/options', [CuentaBancariaController::class, 'filters'])
            ->name('cuentas-bancarias.filters');
        Route::get('statistics', [CuentaBancariaController::class, 'statistics'])
            ->name('cuentas-bancarias.statistics');
    });
    Route::post('cuentas-bancarias/restore/{id}', [CuentaBancariaController::class, 'restore'])
        ->name('cuentas-bancarias.restore');
    Route::delete('cuentas-bancarias/force/{id}', [CuentaBancariaController::class, 'forceDelete'])
        ->name('cuentas-bancarias.force-delete');
    Route::apiResource('cuentas-bancarias', CuentaBancariaController::class)
        ->parameters(['cuentas-bancarias' => 'cuenta_bancaria']);
});
