<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $catalogTables = [
            'idioma' => 'estado_idioma',
            'aula' => 'estado_aula',
            'horario' => 'estado_horario',
            'tipo_programa' => 'estado_tipo_programa',
            'tipo_pago' => 'estado_tipo_pago',
            'programa' => 'estado_programa',
            'nivel' => 'estado_nivel',
            'libro' => 'estado_libro',
            'almacen_libro' => 'estado_almacen',
        ];

        foreach ($catalogTables as $tableName => $estadoCol) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $estadoCol) {
                if (!Schema::hasColumn($tableName, $estadoCol)) {
                    $table->string($estadoCol, 15)->default('Activo');
                }
                if (!Schema::hasColumn($tableName, 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }
    }

    public function down(): void
    {
        $catalogTables = [
            'idioma' => 'estado_idioma',
            'aula' => 'estado_aula',
            'horario' => 'estado_horario',
            'tipo_programa' => 'estado_tipo_programa',
            'tipo_pago' => 'estado_tipo_pago',
            'programa' => 'estado_programa',
            'nivel' => 'estado_nivel',
            'libro' => 'estado_libro',
            'almacen_libro' => 'estado_almacen',
        ];

        foreach ($catalogTables as $tableName => $estadoCol) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $estadoCol) {
                if (Schema::hasColumn($tableName, $estadoCol)) {
                    $table->dropColumn($estadoCol);
                }
                if (Schema::hasColumn($tableName, 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
            });
        }
    }
};
