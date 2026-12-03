<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('estudiante') && !Schema::hasColumn('estudiante', 'codigo_eie')) {
            Schema::table('estudiante', function (Blueprint $table) {
                $table->string('codigo_eie', 25)->nullable()->unique()->after('id_estudiante');
            });

            $anio = date('Y');
            $estudiantes = DB::table('estudiante')->select('id_estudiante', 'created_at')->get();
            foreach ($estudiantes as $est) {
                $estAnio = $est->created_at ? date('Y', strtotime((string) $est->created_at)) : $anio;
                $codigo = sprintf('EIE-%s-%05d', $estAnio, (int) $est->id_estudiante);
                DB::table('estudiante')
                    ->where('id_estudiante', $est->id_estudiante)
                    ->update(['codigo_eie' => $codigo]);
            }
        }

        if (Schema::hasTable('idioma') && !Schema::hasColumn('idioma', 'codigo_idioma')) {
            Schema::table('idioma', function (Blueprint $table) {
                $table->string('codigo_idioma', 10)->nullable()->unique()->after('nombre_idioma');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('estudiante') && Schema::hasColumn('estudiante', 'codigo_eie')) {
            Schema::table('estudiante', function (Blueprint $table) {
                $table->dropUnique(['codigo_eie']);
                $table->dropColumn('codigo_eie');
            });
        }

        if (Schema::hasTable('idioma') && Schema::hasColumn('idioma', 'codigo_idioma')) {
            Schema::table('idioma', function (Blueprint $table) {
                $table->dropUnique(['codigo_idioma']);
                $table->dropColumn('codigo_idioma');
            });
        }
    }
};
