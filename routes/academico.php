<?php

use App\Http\Controllers\Api\Academico\AplazamientoController;
use App\Http\Controllers\Api\Academico\AsistenciaClaseProgramadaController;
use App\Http\Controllers\Api\Academico\AsistenciaConfiguracionController;
use App\Http\Controllers\Api\Academico\AsistenciaController;
use App\Http\Controllers\Api\Academico\AsistenciaReposicionController;
use App\Http\Controllers\Api\Academico\BibliotecaController;
use App\Http\Controllers\Api\Academico\CicloController;
use App\Http\Controllers\Api\Academico\CierreNotasCicloController;
use App\Http\Controllers\Api\Academico\CursoController;
use App\Http\Controllers\Api\Academico\Documentacion\DocDocumentoController;
use App\Http\Controllers\Api\Academico\Documentacion\DocFirmaController;
use App\Http\Controllers\Api\Academico\Documentacion\DocFirmanteController;
use App\Http\Controllers\Api\Academico\Documentacion\DocPlantillaController;
use App\Http\Controllers\Api\Academico\Documentacion\DocTipoDocumentoController;
use App\Http\Controllers\Api\Academico\EsquemaCalificacionController;
use App\Http\Controllers\Api\Academico\EstudianteController;
use App\Http\Controllers\Api\Academico\GrupoController;
use App\Http\Controllers\Api\Academico\MatriculaController;
use App\Http\Controllers\Api\Academico\ModuloController;
use App\Http\Controllers\Api\Academico\NotaEstudianteController;
use App\Http\Controllers\Api\Academico\ProgramacionController;
use App\Http\Controllers\Api\Academico\RecuperacionNotaController;
use App\Http\Controllers\Api\Academico\TemaController;
use App\Http\Controllers\Api\Academico\TipoAplazamientoController;
use App\Http\Controllers\Api\Academico\TopicoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Acádemico API Routes
|--------------------------------------------------------------------------
|
| Estas rutas son cargadas por RouteServiceProvider dentro de un grupo que
| Se le asigna el grupo de middleware "api". ¡Disfruta creando tu API de Acádemico!
|
*/

// Todas las rutas de Acádemicos requieren autenticación con Sanctum.
// Los permisos específicos para cada acción CRUD se manejan en el AcádemicoController.
Route::middleware('auth:sanctum')->group(function () {

    // -------------------------------------------------------------------------
    // Cursos
    // -------------------------------------------------------------------------
    Route::prefix('cursos')->group(function () {
        Route::get('trashed', [CursoController::class, 'trashed'])->name('cursos.trashed');
        Route::get('filters', [CursoController::class, 'filters'])->name('cursos.filters');
        Route::get('statistics', [CursoController::class, 'statistics'])->name('cursos.statistics');
        Route::post('{id}/restore', [CursoController::class, 'restore'])->name('cursos.restore');
        Route::delete('{id}/force-delete', [CursoController::class, 'forceDelete'])->name('cursos.force-delete');
        Route::put('{curso}/modulos-orden', [CursoController::class, 'sincronizarOrdenModulos'])->name('cursos.modulos-orden');
    });
    Route::apiResource('cursos', CursoController::class);

    // -------------------------------------------------------------------------
    // Módulos
    // -------------------------------------------------------------------------
    Route::prefix('modulos')->group(function () {
        Route::get('trashed', [ModuloController::class, 'trashed'])->name('modulos.trashed');
        Route::get('filters', [ModuloController::class, 'filters'])->name('modulos.filters');
        Route::get('statistics', [ModuloController::class, 'statistics'])->name('modulos.statistics');
        Route::get('{modulo}/arbol', [ModuloController::class, 'arbol'])->name('modulos.arbol');
        Route::post('{id}/restore', [ModuloController::class, 'restore'])->name('modulos.restore');
        Route::delete('{id}/force-delete', [ModuloController::class, 'forceDelete'])->name('modulos.force-delete');
    });
    Route::apiResource('modulos', ModuloController::class);

    // -------------------------------------------------------------------------
    // Tópicos
    // -------------------------------------------------------------------------
    Route::prefix('topicos')->group(function () {
        Route::get('trashed', [TopicoController::class, 'trashed'])->name('topicos.trashed');
        Route::get('filters', [TopicoController::class, 'filters'])->name('topicos.filters');
        Route::get('statistics', [TopicoController::class, 'statistics'])->name('topicos.statistics');
        Route::post('{id}/restore', [TopicoController::class, 'restore'])->name('topicos.restore');
        Route::delete('{id}/force-delete', [TopicoController::class, 'forceDelete'])->name('topicos.force-delete');
    });
    Route::apiResource('topicos', TopicoController::class);

    // -------------------------------------------------------------------------
    // Temas
    // -------------------------------------------------------------------------
    Route::prefix('temas')->group(function () {
        Route::get('trashed', [TemaController::class, 'trashed'])->name('temas.trashed');
        Route::get('filters', [TemaController::class, 'filters'])->name('temas.filters');
        Route::get('statistics', [TemaController::class, 'statistics'])->name('temas.statistics');
        Route::post('{id}/restore', [TemaController::class, 'restore'])->name('temas.restore');
        Route::delete('{id}/force-delete', [TemaController::class, 'forceDelete'])->name('temas.force-delete');
    });
    Route::apiResource('temas', TemaController::class);

    // -------------------------------------------------------------------------
    // Grupos
    // -------------------------------------------------------------------------
    Route::prefix('grupos')->group(function () {
        Route::get('trashed', [GrupoController::class, 'trashed'])->name('grupos.trashed');
        Route::get('filters', [GrupoController::class, 'filters'])->name('grupos.filters');
        Route::get('vigentes', [GrupoController::class, 'vigentes'])->name('grupos.vigentes');
        Route::get('statistics', [GrupoController::class, 'statistics'])->name('grupos.statistics');
        Route::post('{id}/restore', [GrupoController::class, 'restore'])->name('grupos.restore');
        Route::delete('{id}/force-delete', [GrupoController::class, 'forceDelete'])->name('grupos.force-delete');

        Route::prefix('{grupo}/horarios')->group(function () {
            Route::get('/', [GrupoController::class, 'getHorarios'])->name('grupos.horarios.index');
            Route::post('/', [GrupoController::class, 'storeHorarios'])->name('grupos.horarios.store');
            Route::put('/', [GrupoController::class, 'updateHorarios'])->name('grupos.horarios.update');
            Route::delete('/', [GrupoController::class, 'destroyHorarios'])->name('grupos.horarios.destroy');
            Route::get('estadisticas', [GrupoController::class, 'getHorariosEstadisticas'])->name('grupos.horarios.statistics');
        });
    });
    Route::apiResource('grupos', GrupoController::class);

    // -------------------------------------------------------------------------
    // Ciclos
    // -------------------------------------------------------------------------
    Route::prefix('ciclos')->group(function () {
        Route::get('trashed', [CicloController::class, 'trashed'])->name('ciclos.trashed');
        Route::get('filters', [CicloController::class, 'filters'])->name('ciclos.filters');
        Route::get('statistics', [CicloController::class, 'statistics'])->name('ciclos.statistics');
        Route::get('previsualizar', [CicloController::class, 'previsualizarCalendario'])->name('ciclos.previsualizar');
        Route::post('{id}/restore', [CicloController::class, 'restore'])->name('ciclos.restore');
        Route::delete('{id}/force-delete', [CicloController::class, 'forceDelete'])->name('ciclos.force-delete');

        Route::get('{ciclo}/clonar/sugerencia', [CicloController::class, 'sugerenciaClonar'])->name('ciclos.clonar.sugerencia');
        Route::post('{ciclo}/clonar', [CicloController::class, 'clonar'])->name('ciclos.clonar');
        Route::post('{ciclo}/asignar-grupos', [CicloController::class, 'asignarGrupos'])->name('ciclos.asignar-grupos');
        Route::post('{ciclo}/desasignar-grupo', [CicloController::class, 'desasignarGrupo'])->name('ciclos.desasignar-grupo');
        Route::post('{ciclo}/calcular-fecha-fin', [CicloController::class, 'calcularFechaFin'])->name('ciclos.calcular-fecha-fin');
        Route::get('{ciclo}/informacion-calculo', [CicloController::class, 'informacionCalculo'])->name('ciclos.informacion-calculo');
        Route::post('{ciclo}/actualizar-orden-grupo', [CicloController::class, 'actualizarOrdenGrupo'])->name('ciclos.actualizar-orden-grupo');
        Route::post('{ciclo}/reordenar-grupos', [CicloController::class, 'reordenarGrupos'])->name('ciclos.reordenar-grupos');
        Route::get('{ciclo}/cronograma', [CicloController::class, 'cronograma'])->name('ciclos.cronograma');
        Route::get('{ciclo}/planeacion', [CicloController::class, 'planeacion'])->name('ciclos.planeacion');
        Route::get('{ciclo}/planeacion/excel', [CicloController::class, 'planeacionExcel'])->name('ciclos.planeacion.excel');
        Route::get('{ciclo}/siguiente-orden', [CicloController::class, 'siguienteOrden'])->name('ciclos.siguiente-orden');

        // Aplazamientos del ciclo
        Route::post('{ciclo}/aplazar', [AplazamientoController::class, 'aplazar'])->name('ciclos.aplazar');
        Route::get('{ciclo}/aplazamientos', [AplazamientoController::class, 'historialCiclo'])->name('ciclos.aplazamientos');
    });
    Route::apiResource('ciclos', CicloController::class);

    // -------------------------------------------------------------------------
    // Tipos de aplazamiento
    // -------------------------------------------------------------------------
    Route::prefix('tipos-aplazamiento')->group(function () {
        Route::get('trashed', [TipoAplazamientoController::class, 'trashed'])->name('tipos-aplazamiento.trashed');
        Route::get('filters', [TipoAplazamientoController::class, 'filters'])->name('tipos-aplazamiento.filters');
        Route::post('{id}/restore', [TipoAplazamientoController::class, 'restore'])->name('tipos-aplazamiento.restore');
        Route::delete('{id}/force-delete', [TipoAplazamientoController::class, 'forceDelete'])->name('tipos-aplazamiento.force-delete');
    });
    Route::apiResource('tipos-aplazamiento', TipoAplazamientoController::class)
        ->parameters(['tipos-aplazamiento' => 'tipo_aplazamiento']);

    // -------------------------------------------------------------------------
    // Aplazamientos (lectura general + acciones sobre aplazamientos existentes)
    // -------------------------------------------------------------------------
    Route::prefix('aplazamientos')->group(function () {
        Route::post('{aplazamiento}/confirmar', [AplazamientoController::class, 'confirmar'])->name('aplazamientos.confirmar');
        Route::post('{aplazamiento}/ampliar', [AplazamientoController::class, 'ampliar'])->name('aplazamientos.ampliar');
        Route::post('{aplazamiento}/interrumpir', [AplazamientoController::class, 'interrumpir'])->name('aplazamientos.interrumpir');
        Route::post('{aplazamiento}/revertir', [AplazamientoController::class, 'revertir'])->name('aplazamientos.revertir');
    });
    Route::get('aplazamientos', [AplazamientoController::class, 'index'])->name('aplazamientos.index');
    Route::get('aplazamientos/{aplazamiento}', [AplazamientoController::class, 'show'])->name('aplazamientos.show');

    // -------------------------------------------------------------------------
    // Programaciones
    // -------------------------------------------------------------------------
    Route::prefix('programaciones')->group(function () {
        Route::get('trashed', [ProgramacionController::class, 'trashed'])->name('programaciones.trashed');
        Route::get('filters', [ProgramacionController::class, 'filters'])->name('programaciones.filters');
        Route::get('statistics', [ProgramacionController::class, 'statistics'])->name('programaciones.statistics');
        Route::post('{id}/restore', [ProgramacionController::class, 'restore'])->name('programaciones.restore');
        Route::delete('{id}/force-delete', [ProgramacionController::class, 'forceDelete'])->name('programaciones.force-delete');

        Route::post('{programacion}/asignar-grupos', [ProgramacionController::class, 'asignarGrupos'])->name('programaciones.asignar-grupos');
        Route::post('{programacion}/desasignar-grupo', [ProgramacionController::class, 'desasignarGrupo'])->name('programaciones.desasignar-grupo');
        Route::get('{programacion}/cronograma', [ProgramacionController::class, 'cronograma'])->name('programaciones.cronograma');
    });
    Route::apiResource('programaciones', ProgramacionController::class)
        ->parameters(['programaciones' => 'programacion']);

    // -------------------------------------------------------------------------
    // Matrículas
    // -------------------------------------------------------------------------
    Route::prefix('matriculas')->group(function () {
        Route::get('trashed', [MatriculaController::class, 'trashed'])->name('matriculas.trashed');
        Route::get('filters', [MatriculaController::class, 'filters'])->name('matriculas.filters');
        Route::get('statistics', [MatriculaController::class, 'statistics'])->name('matriculas.statistics');
        Route::get('reporte-matriculados', [MatriculaController::class, 'reporteMatriculados'])->name('matriculas.reporte-matriculados');
        Route::post('validar', [MatriculaController::class, 'validar'])->name('matriculas.validar');
        Route::post('precalcular-descuentos', [MatriculaController::class, 'precalcularDescuentos'])->name('matriculas.precalcular-descuentos');
        Route::get('precarga-estudiante/{estudianteId}', [MatriculaController::class, 'precargaEstudiante'])->name('matriculas.precarga-estudiante');
        Route::post('{matricula}/estado-academico', [MatriculaController::class, 'cambiarEstadoAcademico'])->name('matriculas.estado-academico');
        Route::get('{matricula}/historial-estados', [MatriculaController::class, 'historialEstados'])->name('matriculas.historial-estados');
        Route::get('{matricula}/historial-cambios', [MatriculaController::class, 'historialCambios'])->name('matriculas.historial-cambios');
        Route::get('{matricula}/evaluacion-cierre', [MatriculaController::class, 'evaluacionCierre'])->name('matriculas.evaluacion-cierre');
        Route::post('{id}/restore', [MatriculaController::class, 'restore'])->name('matriculas.restore');
        Route::delete('{id}/force-delete', [MatriculaController::class, 'forceDelete'])->name('matriculas.force-delete');
    });
    Route::apiResource('matriculas', MatriculaController::class);

    // -------------------------------------------------------------------------
    // Esquemas de calificación
    // -------------------------------------------------------------------------
    Route::prefix('esquemas-calificacion')->group(function () {
        Route::post('{id}/restore', [EsquemaCalificacionController::class, 'restore'])->name('esquemas-calificacion.restore');
        Route::get('modulo/{moduloId}/grupo/{grupoId?}', [EsquemaCalificacionController::class, 'getByModuloGrupo'])->name('esquemas-calificacion.by-modulo-grupo');
    });
    // El parámetro debe coincidir con la variable del controlador para el route model binding.
    Route::apiResource('esquemas-calificacion', EsquemaCalificacionController::class)
        ->parameters(['esquemas-calificacion' => 'esquema_calificacion']);

    // -------------------------------------------------------------------------
    // Notas de estudiantes
    // -------------------------------------------------------------------------
    Route::prefix('notas-estudiantes')->group(function () {
        Route::post('masivo', [NotaEstudianteController::class, 'storeMasivo'])->name('notas-estudiantes.masivo');
        Route::get('estudiante/{estudianteId}/modulo/{moduloId}/nota-final', [NotaEstudianteController::class, 'calcularNotaFinal'])->name('notas-estudiantes.calcular-nota-final');
        Route::get('estudiante/{estudianteId}/modulo/{moduloId}/grupo/{grupoId}/nota-final', [NotaEstudianteController::class, 'calcularNotaFinal'])->name('notas-estudiantes.calcular-nota-final-grupo');
        Route::get('estudiante/{estudianteId}/sabana', [NotaEstudianteController::class, 'sabanaEstudiante'])->name('notas-estudiantes.sabana-estudiante');
        Route::get('grupo/{grupoId}/modulo/{moduloId}/sabana', [NotaEstudianteController::class, 'sabanaGrupal'])->name('notas-estudiantes.sabana-grupal');
        Route::get('filters', [NotaEstudianteController::class, 'filters'])->name('notas-estudiantes.filters');
        Route::get('consolidado', [NotaEstudianteController::class, 'consolidado'])->name('notas-estudiantes.consolidado');
        Route::get('ciclos/{ciclo}/cierre', [CierreNotasCicloController::class, 'show'])->name('notas-estudiantes.cierre-ciclo');
        Route::post('ciclos/{ciclo}/cerrar', [CierreNotasCicloController::class, 'cerrar'])->name('notas-estudiantes.cierre-ciclo.cerrar');
        Route::post('ciclos/{ciclo}/reabrir', [CierreNotasCicloController::class, 'reabrir'])->name('notas-estudiantes.cierre-ciclo.reabrir');
        Route::post('{id}/restore', [NotaEstudianteController::class, 'restore'])->name('notas-estudiantes.restore');
    });
    Route::apiResource('notas-estudiantes', NotaEstudianteController::class)
        ->parameters(['notas-estudiantes' => 'nota_estudiante']);

    // Recuperaciones de módulos reprobados
    Route::post('recuperaciones-notas/{id}/restore', [RecuperacionNotaController::class, 'restore'])->name('recuperaciones-notas.restore');
    Route::apiResource('recuperaciones-notas', RecuperacionNotaController::class)
        ->parameters(['recuperaciones-notas' => 'recuperacion_nota']);

    // -------------------------------------------------------------------------
    // Asistencias
    // -------------------------------------------------------------------------
    Route::prefix('asistencias')->group(function () {
        Route::post('masivo', [AsistenciaController::class, 'storeMasivo'])->name('asistencias.masivo');
        Route::get('filters', [AsistenciaController::class, 'filters'])->name('asistencias.filters');
        Route::get('excel', [AsistenciaController::class, 'excel'])->name('asistencias.excel');
        Route::get('clases-del-dia', [AsistenciaController::class, 'clasesDelDia'])->name('asistencias.clases-del-dia');
        Route::get('lista-asistencia/{grupoId}', [AsistenciaController::class, 'listaAsistencia'])->name('asistencias.lista-asistencia');
        Route::get('reporte/estudiante/{id}', [AsistenciaController::class, 'reporteEstudiante'])->name('asistencias.reporte-estudiante');
        Route::get('reporte/grupo/{grupoId}', [AsistenciaController::class, 'reporteGrupo'])->name('asistencias.reporte-grupo');
        Route::post('{id}/restore', [AsistenciaController::class, 'restore'])->name('asistencias.restore');
    });
    Route::apiResource('asistencias', AsistenciaController::class);

    // -------------------------------------------------------------------------
    // Asistencia — Reposiciones (clase tomada en otro grupo del curso)
    // -------------------------------------------------------------------------
    Route::get('asistencia-reposiciones/opciones', [AsistenciaReposicionController::class, 'opciones'])->name('asistencia-reposiciones.opciones');
    Route::apiResource('asistencia-reposiciones', AsistenciaReposicionController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->parameters(['asistencia-reposiciones' => 'id']);

    // -------------------------------------------------------------------------
    // Asistencia — Clases programadas
    // -------------------------------------------------------------------------
    Route::prefix('asistencia-clases-programadas')->group(function () {
        Route::post('generar-automaticas', [AsistenciaClaseProgramadaController::class, 'generarAutomaticas'])->name('asistencia-clases-programadas.generar-automaticas');
    });
    Route::apiResource('asistencia-clases-programadas', AsistenciaClaseProgramadaController::class);

    // -------------------------------------------------------------------------
    // Asistencia — Configuraciones
    // -------------------------------------------------------------------------
    Route::apiResource('asistencia-configuraciones', AsistenciaConfiguracionController::class);

    // -------------------------------------------------------------------------
    // Estudiantes (buscador y registro desde matrícula, ventas y recibos, B49)
    // -------------------------------------------------------------------------
    Route::apiResource('estudiantes', EstudianteController::class)->except(['destroy']);

    // -------------------------------------------------------------------------
    // Biblioteca
    // -------------------------------------------------------------------------
    Route::prefix('biblioteca')->group(function () {
        Route::get('trashed', [BibliotecaController::class, 'trashed'])->name('biblioteca.trashed');
        Route::get('filters', [BibliotecaController::class, 'filters'])->name('biblioteca.filters');
        Route::get('statistics', [BibliotecaController::class, 'statistics'])->name('biblioteca.statistics');
        Route::post('{id}/restore', [BibliotecaController::class, 'restore'])->name('biblioteca.restore');
        Route::delete('{id}/force-delete', [BibliotecaController::class, 'forceDelete'])->name('biblioteca.force-delete');
        Route::put('{biblioteca}/cursos', [BibliotecaController::class, 'syncCursos'])->name('biblioteca.sync-cursos');
        Route::get('{biblioteca}/download', [BibliotecaController::class, 'download'])->name('biblioteca.download');
    });
    Route::apiResource('biblioteca', BibliotecaController::class);

    // -------------------------------------------------------------------------
    // Documentación
    // -------------------------------------------------------------------------
    Route::prefix('documentacion')->name('documentacion.')->group(function () {

        // Tipos de documento
        Route::prefix('tipos-documento')->group(function () {
            Route::get('trashed', [DocTipoDocumentoController::class, 'trashed'])->name('tipos-documento.trashed');
            Route::get('filters', [DocTipoDocumentoController::class, 'filters'])->name('tipos-documento.filters');
            Route::get('{tipo_documento}/variables', [DocTipoDocumentoController::class, 'variablesDisponibles'])->name('tipos-documento.variables');
            Route::put('{tipo_documento}/variables', [DocTipoDocumentoController::class, 'sincronizarVariables'])->name('tipos-documento.variables.sync');
            Route::post('{id}/restore', [DocTipoDocumentoController::class, 'restore'])->name('tipos-documento.restore');
            Route::delete('{id}/force-delete', [DocTipoDocumentoController::class, 'forceDelete'])->name('tipos-documento.force-delete');
        });
        Route::apiResource('tipos-documento', DocTipoDocumentoController::class)
            ->parameters(['tipos-documento' => 'tipo_documento']);

        // Plantillas (versiones de contenido)
        Route::prefix('plantillas')->group(function () {
            Route::get('trashed', [DocPlantillaController::class, 'trashed'])->name('plantillas.trashed');
            Route::get('filters', [DocPlantillaController::class, 'filters'])->name('plantillas.filters');
            Route::post('{plantilla}/aprobar', [DocPlantillaController::class, 'aprobar'])->name('plantillas.aprobar');
            Route::post('{plantilla}/activar', [DocPlantillaController::class, 'activar'])->name('plantillas.activar');
            Route::post('{plantilla}/inactivar', [DocPlantillaController::class, 'inactivar'])->name('plantillas.inactivar');
            Route::post('{plantilla}/clonar', [DocPlantillaController::class, 'clonar'])->name('plantillas.clonar');
            Route::get('{plantilla}/bloques', [DocPlantillaController::class, 'bloquesDisponibles'])->name('plantillas.bloques');
            Route::put('{plantilla}/bloques', [DocPlantillaController::class, 'sincronizarBloques'])->name('plantillas.bloques.sync');
            Route::get('{plantilla}/firmas', [DocPlantillaController::class, 'firmas'])->name('plantillas.firmas');
            Route::put('{plantilla}/firmas', [DocPlantillaController::class, 'sincronizarFirmas'])->name('plantillas.firmas.sync');
            Route::post('{plantilla}/previsualizar', [DocPlantillaController::class, 'previsualizar'])->name('plantillas.previsualizar');
            Route::post('{id}/restore', [DocPlantillaController::class, 'restore'])->name('plantillas.restore');
            Route::delete('{id}/force-delete', [DocPlantillaController::class, 'forceDelete'])->name('plantillas.force-delete');
        });
        Route::apiResource('plantillas', DocPlantillaController::class);

        // Firmantes aprobados del instituto (representante legal, profesores…)
        Route::prefix('firmantes')->group(function () {
            Route::get('trashed', [DocFirmanteController::class, 'trashed'])->name('firmantes.trashed');
            Route::get('filters', [DocFirmanteController::class, 'filters'])->name('firmantes.filters');
            Route::post('{firmante}/aprobar', [DocFirmanteController::class, 'aprobar'])->name('firmantes.aprobar');
            Route::post('{firmante}/inactivar', [DocFirmanteController::class, 'inactivar'])->name('firmantes.inactivar');
            Route::post('{firmante}/reemplazar', [DocFirmanteController::class, 'reemplazar'])->name('firmantes.reemplazar');
            Route::post('{id}/restore', [DocFirmanteController::class, 'restore'])->name('firmantes.restore');
        });
        Route::apiResource('firmantes', DocFirmanteController::class);

        // Firmas y huellas capturadas al matricular (tableta y lector de huellas)
        Route::prefix('firmas')->group(function () {
            Route::get('estado', [DocFirmaController::class, 'estado'])->name('firmas.estado');
            Route::post('/', [DocFirmaController::class, 'store'])->name('firmas.store');
            Route::delete('{firma}', [DocFirmaController::class, 'destroy'])->name('firmas.destroy');
        });

        // Documentos generados
        Route::prefix('documentos')->group(function () {
            Route::get('trashed', [DocDocumentoController::class, 'trashed'])->name('documentos.trashed');
            Route::get('filters', [DocDocumentoController::class, 'filters'])->name('documentos.filters');
            Route::get('render', [DocDocumentoController::class, 'render'])->name('documentos.render');
            Route::get('pdf', [DocDocumentoController::class, 'pdf'])->name('documentos.pdf');
            Route::post('matricula/{matricula}', [DocDocumentoController::class, 'generarMatricula'])->name('documentos.matricula');
            Route::get('matricula/{matricula}/pdf', [DocDocumentoController::class, 'pdfMatricula'])->name('documentos.matricula.pdf');
            Route::post('matricula/{matricula}/escaneados', [DocDocumentoController::class, 'subirEscaneado'])->name('documentos.matricula.escaneados');
            Route::get('{documento}/archivo', [DocDocumentoController::class, 'archivo'])->name('documentos.archivo');
            Route::post('{id}/restore', [DocDocumentoController::class, 'restore'])->name('documentos.restore');
            Route::delete('{id}/force-delete', [DocDocumentoController::class, 'forceDelete'])->name('documentos.force-delete');
        });
        Route::apiResource('documentos', DocDocumentoController::class)
            ->only(['index', 'show', 'destroy']);
    });
});
