<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Estandarización de roles canónicos en tabla usuario
        if (Schema::hasTable('usuario')) {
            $usuarios = DB::table('usuario')->select(['id_usuario', 'rol_usuario'])->get();
            foreach ($usuarios as $u) {
                $clean = strtoupper(str_replace(['_', ' ', '-'], '', trim((string) $u->rol_usuario)));
                $norm = match ($clean) {
                    'ADMIN', 'ADMINISTRADOR' => 'ADMIN',
                    'JEFEACADEMICO'          => 'JEFE_ACADEMICO',
                    'DOCENTE'                => 'DOCENTE',
                    'SECRETARIA'             => 'SECRETARIA',
                    'CAJERO'                 => 'CAJERO',
                    'ALMACENERO'             => 'ALMACENERO',
                    'ESTUDIANTE'             => 'ESTUDIANTE',
                    default                  => 'ESTUDIANTE',
                };
                if ($u->rol_usuario !== $norm) {
                    DB::table('usuario')->where('id_usuario', $u->id_usuario)->update(['rol_usuario' => $norm]);
                }
            }
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Vista segura de estudiantes sin PII (sin CI, teléfono, dirección, fecha de nacimiento ni password)
        DB::statement("
            CREATE OR REPLACE VIEW vw_estudiante_academico AS
            SELECT
                e.id_estudiante,
                COALESCE(e.codigo_eie, 'EIE-' || TO_CHAR(COALESCE(e.created_at, NOW()), 'YYYY') || '-' || LPAD(e.id_estudiante::TEXT, 5, '0')) AS codigo_eie,
                TRIM(e.nombre_estudiante || ' ' || e.apellido_estudiante) AS nombre_completo,
                e.tipo_estudiante,
                em.grado_militar,
                em.unidad_militar,
                COALESCE(
                    (
                        SELECT i.estado_inscripcion
                        FROM inscripcion i
                        WHERE i.id_estudiante = e.id_estudiante
                          AND i.deleted_at IS NULL
                        ORDER BY i.id_inscripcion DESC
                        LIMIT 1
                    ),
                    'Sin inscripción'
                ) AS estado_academico
            FROM estudiante e
            LEFT JOIN estudiante_militar em ON em.id_estudiante = e.id_estudiante
            WHERE e.deleted_at IS NULL
        ");

        // Vista segura de resumen financiero de pagos desacoplada de PII
        DB::statement("
            CREATE OR REPLACE VIEW vw_pago_resumen AS
            SELECT
                p.id_pago,
                p.numero_recibo,
                p.id_estudiante,
                COALESCE(e.codigo_eie, 'EIE-' || TO_CHAR(COALESCE(e.created_at, NOW()), 'YYYY') || '-' || LPAD(e.id_estudiante::TEXT, 5, '0')) AS codigo_eie,
                TRIM(e.nombre_estudiante || ' ' || e.apellido_estudiante) AS nombre_completo,
                e.tipo_estudiante,
                p.id_tipo_pago,
                tp.nombre_tipo_pago AS concepto_pago,
                p.id_caja,
                c.nombre_caja,
                p.id_gestion,
                g.anio_gestion,
                p.id_ficha,
                fa.numero_ficha,
                p.monto_pago,
                p.metodo_pago,
                p.estado_pago,
                p.observacion_pago,
                p.fecha_pago
            FROM pago p
            JOIN estudiante e ON e.id_estudiante = p.id_estudiante
            JOIN tipo_pago tp ON tp.id_tipo_pago = p.id_tipo_pago
            JOIN caja c ON c.id_caja = p.id_caja
            JOIN gestion g ON g.id_gestion = p.id_gestion
            LEFT JOIN ficha_atencion fa ON fa.id_ficha = p.id_ficha
        ");

        DB::statement("
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = 'rol_analitica_quarkus') THEN
                    GRANT SELECT ON vw_estudiante_academico, vw_pago_resumen TO rol_analitica_quarkus;
                END IF;
                IF EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = 'rol_app_backend') THEN
                    GRANT SELECT ON vw_estudiante_academico, vw_pago_resumen TO rol_app_backend;
                END IF;
            END
            $$;
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("DROP VIEW IF EXISTS vw_pago_resumen");
        DB::statement("DROP VIEW IF EXISTS vw_estudiante_academico");
    }
};
