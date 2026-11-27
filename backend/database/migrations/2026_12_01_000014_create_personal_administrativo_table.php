<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                DO $$
                DECLARE
                    r RECORD;
                BEGIN
                    FOR r IN (
                        SELECT conname
                        FROM pg_constraint
                        WHERE conrelid = 'usuario'::regclass
                          AND contype = 'c'
                          AND pg_get_constraintdef(oid) ILIKE '%rol%'
                    ) LOOP
                        EXECUTE 'ALTER TABLE usuario DROP CONSTRAINT IF EXISTS ' || quote_ident(r.conname);
                    END LOOP;
                END
                $$;
            SQL);
        }

        if (!Schema::hasTable('personal_administrativo')) {
            Schema::create('personal_administrativo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('nombres', 60);
                $table->string('apellidos', 60);
                $table->string('grado_cargo', 60)->nullable();
                $table->string('ci', 15)->unique();
                $table->string('telefono', 8);
                $table->string('email', 120)->unique();
                $table->string('rol', 30);
                $table->string('area_asignada', 60)->nullable();
                $table->string('estado', 20)->default('activo');
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('usuario_id')
                    ->references('id_usuario')
                    ->on('usuario')
                    ->onDelete('set null');

                $table->index(['rol', 'estado']);
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE personal_administrativo ADD CONSTRAINT chk_personal_rol CHECK (rol IN ('administrador', 'jefe_academico', 'cajero', 'almacenero'))");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_administrativo');
    }
};
