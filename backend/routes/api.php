<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\EstructuraAcademicaController;
use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\DocenteController;
use App\Http\Controllers\Api\ParaleloController;
use App\Http\Controllers\Api\InscripcionController;
use App\Http\Controllers\Api\CalificacionController;
use App\Http\Controllers\Api\CajaPagoController;
use App\Http\Controllers\Api\AlmacenController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AsistenciaController;
use App\Http\Controllers\Api\MetodosNumericosController;
use App\Http\Controllers\Api\LogViewerController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\PersonalAdministrativoController;

Route::prefix('v1')->group(function () {

    Route::get('/health', function () {
        return response()->json([
            'status'        => 'online',
            'servicio'      => 'Escuela de Idiomas del Ejército - Core API',
            'version'       => '2.0.0',
            'hora_servidor' => now()->toDateTimeString(),
        ]);
    });

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/google', [AuthController::class, 'loginGoogle']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/consultar-credenciales', [AuthController::class, 'consultarCredencialesEstudiante']);
    });

    Route::post('/estudiantes', [EstudianteController::class, 'store']);

    Route::middleware('auth.token')->group(function () {

        Route::post('/auth/cambiar-password', [AuthController::class, 'cambiarPassword']);
        Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::get('/auth/usuarios', [AuthController::class, 'usuarios']);
            Route::post('/auth/activar-cuenta-estudiante', [AuthController::class, 'activarCuentaEstudiante']);
        });

        Route::get('/dashboard', [DashboardController::class, 'index']);

        Route::prefix('catalogos')->group(function () {
            Route::get('/', [CatalogoController::class, 'index']);
            Route::get('/gestiones', [CatalogoController::class, 'gestiones']);
            Route::get('/idiomas', [CatalogoController::class, 'idiomas']);
            Route::get('/aulas', [CatalogoController::class, 'aulas']);
            Route::get('/horarios', [CatalogoController::class, 'horarios']);
            Route::get('/tipos-programa', [CatalogoController::class, 'tiposPrograma']);
            Route::get('/modalidades', [CatalogoController::class, 'modalidades']);
            Route::get('/tipos-pago', [CatalogoController::class, 'tiposPago']);
            Route::get('/cajas', [CatalogoController::class, 'cajas']);

            Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
                Route::post('/gestiones', [CatalogoController::class, 'storeGestion']);
                Route::put('/gestiones/{id}', [CatalogoController::class, 'updateGestion']);
                Route::patch('/gestiones/{id}/baja-logica', [CatalogoController::class, 'bajaLogicaGestion']);
                Route::delete('/gestiones/{id}', [CatalogoController::class, 'destroyGestion']);

                Route::post('/idiomas', [CatalogoController::class, 'storeIdioma']);
                Route::put('/idiomas/{id}', [CatalogoController::class, 'updateIdioma']);
                Route::patch('/idiomas/{id}/baja-logica', [CatalogoController::class, 'bajaLogicaIdioma']);
                Route::delete('/idiomas/{id}', [CatalogoController::class, 'destroyIdioma']);

                Route::post('/aulas', [CatalogoController::class, 'storeAula']);
                Route::put('/aulas/{id}', [CatalogoController::class, 'updateAula']);
                Route::patch('/aulas/{id}/baja-logica', [CatalogoController::class, 'bajaLogicaAula']);
                Route::delete('/aulas/{id}', [CatalogoController::class, 'destroyAula']);

                Route::post('/horarios', [CatalogoController::class, 'storeHorario']);
                Route::put('/horarios/{id}', [CatalogoController::class, 'updateHorario']);
                Route::patch('/horarios/{id}/baja-logica', [CatalogoController::class, 'bajaLogicaHorario']);
                Route::delete('/horarios/{id}', [CatalogoController::class, 'destroyHorario']);

                Route::post('/tipos-programa', [CatalogoController::class, 'storeTipoPrograma']);
                Route::put('/tipos-programa/{id}', [CatalogoController::class, 'updateTipoPrograma']);
                Route::patch('/tipos-programa/{id}/baja-logica', [CatalogoController::class, 'bajaLogicaTipoPrograma']);

                Route::post('/modalidades', [CatalogoController::class, 'storeModalidad']);

                Route::post('/tipos-pago', [CatalogoController::class, 'storeTipoPago']);
                Route::put('/tipos-pago/{id}', [CatalogoController::class, 'updateTipoPago']);
                Route::patch('/tipos-pago/{id}/baja-logica', [CatalogoController::class, 'bajaLogicaTipoPago']);

                Route::post('/cajas', [CatalogoController::class, 'storeCaja']);
            });
        });

        Route::prefix('estructura')->group(function () {
            Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE,ESTUDIANTE')->group(function () {
                Route::get('/gestiones', [EstructuraAcademicaController::class, 'gestiones']);
                Route::get('/gestiones/{id}/historico', [EstructuraAcademicaController::class, 'historicoGestion']);
                Route::get('/programas', [EstructuraAcademicaController::class, 'index']);
                Route::get('/programas/{id}', [EstructuraAcademicaController::class, 'showPrograma']);
            });

            Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
                Route::post('/gestiones/aperturar', [EstructuraAcademicaController::class, 'aperturarGestion']);
                Route::post('/programas', [EstructuraAcademicaController::class, 'storePrograma']);
                Route::put('/programas/{id}', [EstructuraAcademicaController::class, 'updatePrograma']);
                Route::delete('/programas/{id}', [EstructuraAcademicaController::class, 'destroyPrograma']);

                Route::post('/niveles', [EstructuraAcademicaController::class, 'storeNivel']);
                Route::put('/niveles/{id}', [EstructuraAcademicaController::class, 'updateNivel']);
                Route::delete('/niveles/{id}', [EstructuraAcademicaController::class, 'destroyNivel']);

                Route::post('/libros', [EstructuraAcademicaController::class, 'storeLibro']);
                Route::put('/libros/{id}', [EstructuraAcademicaController::class, 'updateLibro']);
                Route::delete('/libros/{id}', [EstructuraAcademicaController::class, 'destroyLibro']);
            });
        });

        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE,CAJERO,ESTUDIANTE')->group(function () {
            Route::get('/estudiantes', [EstudianteController::class, 'index']);
            Route::get('/estudiantes/{id}', [EstudianteController::class, 'show']);
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA')->group(function () {
            Route::put('/estudiantes/{id}', [EstudianteController::class, 'update']);
            Route::patch('/estudiantes/{id}/baja-logica', [EstudianteController::class, 'bajaLogica']);
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::delete('/estudiantes/{id}', [EstudianteController::class, 'destroy']);
        });

        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE,ESTUDIANTE')->group(function () {
            Route::get('/docentes', [DocenteController::class, 'index']);
            Route::get('/docentes/{id}', [DocenteController::class, 'show']);
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::post('/docentes', [DocenteController::class, 'store']);
            Route::put('/docentes/{id}', [DocenteController::class, 'update']);
            Route::patch('/docentes/{id}/baja-logica', [DocenteController::class, 'bajaLogica']);
            Route::delete('/docentes/{id}', [DocenteController::class, 'destroy']);
            Route::get('/docentes/alertas/rotacion', [DocenteController::class, 'alertarRotaciones']);
            Route::post('/docentes/rotar', [DocenteController::class, 'rotarDocente']);
            Route::post('/docentes/rotar-pendientes', [DocenteController::class, 'rotarTodasPendientes']);
            Route::post('/docentes/asignacion-automatica', [DocenteController::class, 'asignacionAutomatica']);
        });

        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE,ESTUDIANTE')->group(function () {
            Route::get('/paralelos', [ParaleloController::class, 'index']);
            Route::get('/paralelos/{id}', [ParaleloController::class, 'show']);
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::post('/paralelos', [ParaleloController::class, 'store']);
            Route::put('/paralelos/{id}', [ParaleloController::class, 'update']);
            Route::patch('/paralelos/{id}/baja-logica', [ParaleloController::class, 'bajaLogica']);
            Route::delete('/paralelos/{id}', [ParaleloController::class, 'destroy']);
            Route::post('/paralelos/{id}/asignar-docente', [ParaleloController::class, 'asignarDocente']);
            Route::post('/paralelos/{id}/asignar-aula', [ParaleloController::class, 'asignarAula']);
        });

        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,CAJERO,ESTUDIANTE')->group(function () {
            Route::get('/inscripciones', [InscripcionController::class, 'index']);
            Route::post('/inscripciones', [InscripcionController::class, 'inscribir']);
            Route::get('/inscripciones/{id}', [InscripcionController::class, 'show']);
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA')->group(function () {
            Route::patch('/inscripciones/{id}/baja-logica', [InscripcionController::class, 'bajaLogica']);
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::delete('/inscripciones/{id}', [InscripcionController::class, 'destroy']);
        });

        Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE,ESTUDIANTE')->group(function () {
            Route::get('/calificaciones/paralelo/{id}', [CalificacionController::class, 'notasParalelo']);
            Route::get('/calificaciones/mejores-por-idioma', function (\Illuminate\Http\Request $request) {
                $idIdioma = $request->filled('id_idioma') ? (int) $request->id_idioma : null;
                return response()->json(CalificacionController::obtenerMejoresPorIdioma($idIdioma));
            });
        });
        Route::middleware('role:ADMIN,JEFE_ACADEMICO,DOCENTE')->group(function () {
            Route::post('/calificaciones/libro', [CalificacionController::class, 'registrarNotaLibro']);
            Route::post('/calificaciones/examen-nivel', [CalificacionController::class, 'registrarExamenNivel']);
        });

        Route::prefix('asistencia')->middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE')->group(function () {
            Route::get('/', [AsistenciaController::class, 'index']);
            Route::get('/reporte/{idParalelo}', [AsistenciaController::class, 'reporte']);
        });
        Route::prefix('asistencia')->middleware('role:ADMIN,JEFE_ACADEMICO,DOCENTE')->group(function () {
            Route::post('/', [AsistenciaController::class, 'registrar']);
        });

        Route::prefix('cajas')->group(function () {
            Route::middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,CAJERO,ESTUDIANTE')->group(function () {
                Route::get('/', [CajaPagoController::class, 'listarCajas']);
                Route::get('/cola-espera', [CajaPagoController::class, 'colaEspera']);
                Route::get('/metricas', [CajaPagoController::class, 'metricasCola']);
                Route::post('/ficha', [CajaPagoController::class, 'emitirFicha']);
            });
            Route::middleware('role:ADMIN,JEFE_ACADEMICO,CAJERO')->group(function () {
                Route::post('/ficha/llamar', [CajaPagoController::class, 'llamarSiguiente']);
                Route::post('/ficha/llamar-siguiente', [CajaPagoController::class, 'llamarSiguiente']);
                Route::post('/ficha/finalizar', [CajaPagoController::class, 'finalizarAtencion']);
                Route::post('/pago', [CajaPagoController::class, 'registrarPago']);
                Route::get('/pagos', [CajaPagoController::class, 'historialPagos']);
            });
        });

        Route::prefix('almacen')->middleware('role:ADMIN,JEFE_ACADEMICO,ALMACENERO')->group(function () {
            Route::get('/stock', [AlmacenController::class, 'stock']);
            Route::get('/alertas-rop', [AlmacenController::class, 'alertasRop']);
            Route::post('/movimiento', [AlmacenController::class, 'registrarMovimiento']);
            Route::get('/kardex/{id}', [AlmacenController::class, 'kardex']);
            Route::get('/pedidos', [AlmacenController::class, 'listaPedidos']);
            Route::post('/pedidos', [AlmacenController::class, 'crearPedidoReposicion']);
            Route::put('/pedidos/{id}/recibir', [AlmacenController::class, 'recibirPedido']);
            Route::patch('/{id}/baja-logica', [AlmacenController::class, 'bajaLogica']);
        });

        Route::prefix('metodos-numericos')->middleware('role:ADMIN,JEFE_ACADEMICO,DOCENTE')->group(function () {
            Route::get('/resumen-operativo', [MetodosNumericosController::class, 'resumenOperativo']);
            Route::post('/minimos-cuadrados', [MetodosNumericosController::class, 'minimosCuadrados']);
            Route::post('/interpolacion-newton', [MetodosNumericosController::class, 'interpolacionNewton']);
            Route::post('/simplex', [MetodosNumericosController::class, 'optimizacionLineal']);
            Route::post('/prediccion-rendimiento', [MetodosNumericosController::class, 'prediccionRendimiento']);
            Route::get('/prediccion-rendimiento/validacion-h3', [MetodosNumericosController::class, 'validacionH3']);
            Route::post('/prediccion-rendimiento/lote', [MetodosNumericosController::class, 'recalcularLote']);
            Route::get('/paralelo/{id}/estudiantes', [MetodosNumericosController::class, 'estudiantesParalelo']);
            Route::get('/monitoreo-preventivo', [MetodosNumericosController::class, 'monitoreoPreventivo']);
        });

        Route::prefix('logs')->group(function () {
            Route::post('/frontend', [LogViewerController::class, 'frontendLog']);
            Route::middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
                Route::get('/auditoria', [LogViewerController::class, 'auditoria']);
                Route::get('/folders', [LogViewerController::class, 'folders']);
                Route::get('/files', [LogViewerController::class, 'files']);
                Route::get('/entries', [LogViewerController::class, 'entries']);
                Route::post('/quarkus', [LogViewerController::class, 'quarkusLog']);
                Route::post('/test', [LogViewerController::class, 'testLogs']);
                Route::get('/download', [LogViewerController::class, 'download']);
                Route::delete('/clear', [LogViewerController::class, 'clear']);
                Route::get('/bajas', [LogViewerController::class, 'bajasRegistros']);
                Route::post('/bajas/{modulo}/{id}/restaurar', [LogViewerController::class, 'restaurarRegistro']);
            });
        });

        Route::prefix('backups')->middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::get('/', [BackupController::class, 'index']);
            Route::post('/ejecutar', [BackupController::class, 'ejecutar']);
            Route::get('/descargar/{filename}', [BackupController::class, 'descargar']);
        });

        Route::prefix('personal')->middleware('role:ADMIN,JEFE_ACADEMICO')->group(function () {
            Route::get('/', [PersonalAdministrativoController::class, 'index']);
            Route::post('/', [PersonalAdministrativoController::class, 'store']);
            Route::get('/{id}', [PersonalAdministrativoController::class, 'show']);
            Route::put('/{id}', [PersonalAdministrativoController::class, 'update']);
            Route::delete('/{id}', [PersonalAdministrativoController::class, 'destroy']);
            Route::post('/{id}/baja', [PersonalAdministrativoController::class, 'baja']);
            Route::post('/{id}/reactivar', [PersonalAdministrativoController::class, 'reactivar']);
            Route::post('/{id}/reset-password', [PersonalAdministrativoController::class, 'resetPassword']);
        });

        Route::prefix('reportes')->middleware('role:ADMIN,JEFE_ACADEMICO,SECRETARIA,DOCENTE,CAJERO,ALMACENERO')->group(function () {
            Route::get('/calificaciones', [ReporteController::class, 'calificaciones']);
            Route::get('/estudiantes', [ReporteController::class, 'estudiantes']);
            Route::get('/docentes', [ReporteController::class, 'docentes']);
            Route::get('/cajas', [ReporteController::class, 'cajas']);
            Route::get('/almacen', [ReporteController::class, 'almacen']);
            Route::get('/paralelos', [ReporteController::class, 'paralelos']);
            Route::get('/logs', [ReporteController::class, 'logs']);
        });
    });
});
