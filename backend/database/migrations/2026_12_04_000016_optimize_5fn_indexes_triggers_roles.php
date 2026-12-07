<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_asignacion_docente_paralelo_inicio') THEN
                    ALTER TABLE asignacion_docente_paralelo
                    ADD CONSTRAINT uq_asignacion_docente_paralelo_inicio
                    UNIQUE (id_docente, id_paralelo, fecha_inicio_asignacion);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_evaluacion_inscripcion_libro') THEN
                    ALTER TABLE evaluacion_libro
                    ADD CONSTRAINT uq_evaluacion_inscripcion_libro
                    UNIQUE (id_inscripcion_libro);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_asistencia_est_par_fecha') THEN
                    ALTER TABLE asistencia
                    ADD CONSTRAINT uq_asistencia_est_par_fecha
                    UNIQUE (id_estudiante, id_paralelo, fecha_asistencia);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_eval_notas_rango') THEN
                    ALTER TABLE evaluacion_libro
                    ADD CONSTRAINT chk_eval_notas_rango
                    CHECK (
                        nota_examen_libro BETWEEN 0 AND 100
                        AND nota_defensa_oral BETWEEN 0 AND 100
                        AND nota_participacion_libro BETWEEN 0 AND 100
                        AND nota_final_libro BETWEEN 0 AND 100
                    );
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_examen_nivel_nota') THEN
                    ALTER TABLE examen_nivel
                    ADD CONSTRAINT chk_examen_nivel_nota
                    CHECK (nota_examen_nivel BETWEEN 0 AND 100);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_almacen_stock_no_negativo') THEN
                    ALTER TABLE almacen_libro
                    ADD CONSTRAINT chk_almacen_stock_no_negativo
                    CHECK (
                        stock_actual_almacen >= 0
                        AND stock_minimo_almacen >= 0
                        AND punto_reorden_almacen >= 0
                        AND stock_maximo_almacen >= stock_minimo_almacen
                    );
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_movimiento_cantidad_positiva') THEN
                    ALTER TABLE movimiento_almacen
                    ADD CONSTRAINT chk_movimiento_cantidad_positiva
                    CHECK (cantidad_movimiento > 0);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_pedido_cantidad_positiva') THEN
                    ALTER TABLE pedido_reposicion
                    ADD CONSTRAINT chk_pedido_cantidad_positiva
                    CHECK (cantidad_pedido > 0);
                END IF;
            END
            $$;
        ");

        DB::statement("CREATE INDEX IF NOT EXISTS idx_inscripcion_estudiante_activo ON inscripcion (id_estudiante) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_inscripcion_paralelo_activo ON inscripcion (id_paralelo) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_paralelo_nivel_activo ON paralelo (id_nivel) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_paralelo_gestion_activo ON paralelo (id_gestion) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_paralelo_aula_activo ON paralelo (id_aula) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_paralelo_horario_activo ON paralelo (id_horario) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_paralelo_modalidad_activo ON paralelo (id_modalidad) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_nivel_programa_activo ON nivel (id_programa) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_programa_idioma_activo ON programa (id_idioma) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_programa_tipo_activo ON programa (id_tipo_programa) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_libro_nivel_activo ON libro (id_nivel) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_almacen_libro_fk_activo ON almacen_libro (id_libro) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_estudiante_codigo_ci_activo ON estudiante (codigo_eie, ci_estudiante) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_personal_admin_rol_estado_activo ON personal_administrativo (rol, estado) WHERE deleted_at IS NULL");

        DB::statement("CREATE INDEX IF NOT EXISTS idx_asistencia_estudiante ON asistencia (id_estudiante)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_asistencia_docente ON asistencia (id_docente)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_asistencia_paralelo_fecha ON asistencia (id_paralelo, fecha_asistencia)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_asignacion_docente ON asignacion_docente_paralelo (id_docente)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_asignacion_paralelo ON asignacion_docente_paralelo (id_paralelo)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_usuario_docente ON usuario (id_docente)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_usuario_estudiante ON usuario (id_estudiante)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_usuario_email_btree ON usuario (email_usuario)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_evaluacion_libro_nota_desc ON evaluacion_libro (id_inscripcion_libro, nota_final_libro DESC)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_log_auditoria_modulo_fecha_desc ON log_auditoria (modulo_log, created_at DESC)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_pago_inscripcion ON pago (id_inscripcion)");
        DB::statement("CREATE INDEX IF NOT EXISTS idx_pago_tipo_pago ON pago (id_tipo_pago)");

        // Blindaje previo: asegurar tablas cache/cache_locks y todas las columnas de log_auditoria ANTES de crear fn_auditoria_bd()
        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            });
        }
        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration');
            });
        }
        if (Schema::hasTable('log_auditoria')) {
            Schema::table('log_auditoria', function (Blueprint $table) {
                if (!Schema::hasColumn('log_auditoria', 'id_usuario')) {
                    $table->unsignedBigInteger('id_usuario')->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'accion_log')) {
                    $table->string('accion_log', 100)->default('EVENTO');
                }
                if (!Schema::hasColumn('log_auditoria', 'tabla_afectada_log')) {
                    $table->string('tabla_afectada_log', 80)->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'registro_id_log')) {
                    $table->unsignedBigInteger('registro_id_log')->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'datos_anteriores_log')) {
                    $table->json('datos_anteriores_log')->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'datos_nuevos_log')) {
                    $table->json('datos_nuevos_log')->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'modulo_log')) {
                    $table->string('modulo_log', 50)->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'nivel_log')) {
                    $table->string('nivel_log', 20)->default('INFO');
                }
                if (!Schema::hasColumn('log_auditoria', 'ip_origen_log')) {
                    $table->string('ip_origen_log', 45)->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'created_at')) {
                    $table->timestamp('created_at')->nullable();
                }
                if (!Schema::hasColumn('log_auditoria', 'updated_at')) {
                    $table->timestamp('updated_at')->nullable();
                }
            });
        }

        DB::statement("
            CREATE OR REPLACE FUNCTION fn_auditoria_bd()
            RETURNS TRIGGER AS $$
            DECLARE
                v_reg_id BIGINT;
                v_user_id BIGINT;
                v_ip VARCHAR(45);
                v_accion VARCHAR(50);
                v_ant JSON;
                v_nue JSON;
            BEGIN
                v_user_id := NULLIF(current_setting('app.current_user_id', true), '')::BIGINT;
                v_ip := COALESCE(NULLIF(current_setting('app.current_ip', true), ''), '127.0.0.1');

                IF (TG_OP = 'INSERT') THEN
                    v_accion := 'INSERT';
                    v_ant := NULL;
                    v_nue := row_to_json(NEW);
                    v_reg_id := COALESCE(
                        to_jsonb(NEW)->>'id_inscripcion',
                        to_jsonb(NEW)->>'id_evaluacion_libro',
                        to_jsonb(NEW)->>'id_pago',
                        to_jsonb(NEW)->>'id_almacen_libro',
                        to_jsonb(NEW)->>'id'
                    )::BIGINT;
                ELSIF (TG_OP = 'UPDATE') THEN
                    v_accion := 'UPDATE';
                    v_ant := row_to_json(OLD);
                    v_nue := row_to_json(NEW);
                    v_reg_id := COALESCE(
                        to_jsonb(NEW)->>'id_inscripcion',
                        to_jsonb(NEW)->>'id_evaluacion_libro',
                        to_jsonb(NEW)->>'id_pago',
                        to_jsonb(NEW)->>'id_almacen_libro',
                        to_jsonb(NEW)->>'id'
                    )::BIGINT;
                ELSIF (TG_OP = 'DELETE') THEN
                    v_accion := 'DELETE';
                    v_ant := row_to_json(OLD);
                    v_nue := NULL;
                    v_reg_id := COALESCE(
                        to_jsonb(OLD)->>'id_inscripcion',
                        to_jsonb(OLD)->>'id_evaluacion_libro',
                        to_jsonb(OLD)->>'id_pago',
                        to_jsonb(OLD)->>'id_almacen_libro',
                        to_jsonb(OLD)->>'id'
                    )::BIGINT;
                END IF;

                INSERT INTO log_auditoria (
                    id_usuario,
                    accion_log,
                    tabla_afectada_log,
                    registro_id_log,
                    datos_anteriores_log,
                    datos_nuevos_log,
                    modulo_log,
                    nivel_log,
                    ip_origen_log,
                    created_at,
                    updated_at
                ) VALUES (
                    v_user_id,
                    v_accion,
                    TG_TABLE_NAME,
                    v_reg_id,
                    v_ant,
                    v_nue,
                    'TRIGGER_BD',
                    'INFO',
                    v_ip,
                    NOW(),
                    NOW()
                );

                IF (TG_OP = 'DELETE') THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_inscripcion ON inscripcion");
        DB::statement("CREATE TRIGGER trg_auditoria_bd_inscripcion AFTER INSERT OR UPDATE OR DELETE ON inscripcion FOR EACH ROW EXECUTE FUNCTION fn_auditoria_bd()");

        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_evaluacion_libro ON evaluacion_libro");
        DB::statement("CREATE TRIGGER trg_auditoria_bd_evaluacion_libro AFTER INSERT OR UPDATE OR DELETE ON evaluacion_libro FOR EACH ROW EXECUTE FUNCTION fn_auditoria_bd()");

        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_pago ON pago");
        DB::statement("CREATE TRIGGER trg_auditoria_bd_pago AFTER INSERT OR UPDATE OR DELETE ON pago FOR EACH ROW EXECUTE FUNCTION fn_auditoria_bd()");

        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_almacen_libro ON almacen_libro");
        DB::statement("CREATE TRIGGER trg_auditoria_bd_almacen_libro AFTER INSERT OR UPDATE OR DELETE ON almacen_libro FOR EACH ROW EXECUTE FUNCTION fn_auditoria_bd()");

        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_personal_administrativo ON personal_administrativo");
        DB::statement("CREATE TRIGGER trg_auditoria_bd_personal_administrativo AFTER INSERT OR UPDATE OR DELETE ON personal_administrativo FOR EACH ROW EXECUTE FUNCTION fn_auditoria_bd()");

        DB::statement("
            CREATE OR REPLACE FUNCTION fn_proteger_logs()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'Operacion denegada: log_auditoria es inmutable, no se permite UPDATE ni DELETE fisico.';
            END;
            $$ LANGUAGE plpgsql;
        ");

        DB::statement("DROP TRIGGER IF EXISTS trg_proteger_logs ON log_auditoria");
        DB::statement("
            CREATE TRIGGER trg_proteger_logs
            BEFORE UPDATE OR DELETE ON log_auditoria
            FOR EACH ROW EXECUTE FUNCTION fn_proteger_logs();
        ");

        DB::statement("
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = 'rol_analitica_quarkus') THEN
                    CREATE ROLE rol_analitica_quarkus NOLOGIN;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = 'rol_app_backend') THEN
                    CREATE ROLE rol_app_backend NOLOGIN;
                END IF;
            END
            $$;
        ");

        DB::statement("GRANT USAGE ON SCHEMA public TO rol_analitica_quarkus");
        DB::statement("GRANT SELECT ON ALL TABLES IN SCHEMA public TO rol_analitica_quarkus");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT ON TABLES TO rol_analitica_quarkus");

        DB::statement("GRANT USAGE ON SCHEMA public TO rol_app_backend");
        DB::statement("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO rol_app_backend");
        DB::statement("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO rol_app_backend");
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON log_auditoria FROM rol_app_backend");
        DB::statement("GRANT SELECT, INSERT ON log_auditoria TO rol_app_backend");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("DROP TRIGGER IF EXISTS trg_proteger_logs ON log_auditoria");
        DB::statement("DROP FUNCTION IF EXISTS fn_proteger_logs()");

        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_personal_administrativo ON personal_administrativo");
        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_almacen_libro ON almacen_libro");
        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_pago ON pago");
        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_evaluacion_libro ON evaluacion_libro");
        DB::statement("DROP TRIGGER IF EXISTS trg_auditoria_bd_inscripcion ON inscripcion");
        DB::statement("DROP FUNCTION IF EXISTS fn_auditoria_bd()");

        DB::statement("DROP INDEX IF EXISTS idx_pago_tipo_pago");
        DB::statement("DROP INDEX IF EXISTS idx_pago_inscripcion");
        DB::statement("DROP INDEX IF EXISTS idx_log_auditoria_modulo_fecha_desc");
        DB::statement("DROP INDEX IF EXISTS idx_evaluacion_libro_nota_desc");
        DB::statement("DROP INDEX IF EXISTS idx_usuario_email_btree");
        DB::statement("DROP INDEX IF EXISTS idx_usuario_estudiante");
        DB::statement("DROP INDEX IF EXISTS idx_usuario_docente");
        DB::statement("DROP INDEX IF EXISTS idx_asignacion_paralelo");
        DB::statement("DROP INDEX IF EXISTS idx_asignacion_docente");
        DB::statement("DROP INDEX IF EXISTS idx_asistencia_paralelo_fecha");
        DB::statement("DROP INDEX IF EXISTS idx_asistencia_docente");
        DB::statement("DROP INDEX IF EXISTS idx_asistencia_estudiante");
        DB::statement("DROP INDEX IF EXISTS idx_personal_admin_rol_estado_activo");
        DB::statement("DROP INDEX IF EXISTS idx_estudiante_codigo_ci_activo");
        DB::statement("DROP INDEX IF EXISTS idx_almacen_libro_fk_activo");
        DB::statement("DROP INDEX IF EXISTS idx_libro_nivel_activo");
        DB::statement("DROP INDEX IF EXISTS idx_programa_tipo_activo");
        DB::statement("DROP INDEX IF EXISTS idx_programa_idioma_activo");
        DB::statement("DROP INDEX IF EXISTS idx_nivel_programa_activo");
        DB::statement("DROP INDEX IF EXISTS idx_paralelo_modalidad_activo");
        DB::statement("DROP INDEX IF EXISTS idx_paralelo_horario_activo");
        DB::statement("DROP INDEX IF EXISTS idx_paralelo_aula_activo");
        DB::statement("DROP INDEX IF EXISTS idx_paralelo_gestion_activo");
        DB::statement("DROP INDEX IF EXISTS idx_paralelo_nivel_activo");
        DB::statement("DROP INDEX IF EXISTS idx_inscripcion_paralelo_activo");
        DB::statement("DROP INDEX IF EXISTS idx_inscripcion_estudiante_activo");

        DB::statement("ALTER TABLE pedido_reposicion DROP CONSTRAINT IF EXISTS chk_pedido_cantidad_positiva");
        DB::statement("ALTER TABLE movimiento_almacen DROP CONSTRAINT IF EXISTS chk_movimiento_cantidad_positiva");
        DB::statement("ALTER TABLE almacen_libro DROP CONSTRAINT IF EXISTS chk_almacen_stock_no_negativo");
        DB::statement("ALTER TABLE examen_nivel DROP CONSTRAINT IF EXISTS chk_examen_nivel_nota");
        DB::statement("ALTER TABLE evaluacion_libro DROP CONSTRAINT IF EXISTS chk_eval_notas_rango");
        DB::statement("ALTER TABLE asistencia DROP CONSTRAINT IF EXISTS uq_asistencia_est_par_fecha");
        DB::statement("ALTER TABLE evaluacion_libro DROP CONSTRAINT IF EXISTS uq_evaluacion_inscripcion_libro");
        DB::statement("ALTER TABLE asignacion_docente_paralelo DROP CONSTRAINT IF EXISTS uq_asignacion_docente_paralelo_inicio");
    }
};
