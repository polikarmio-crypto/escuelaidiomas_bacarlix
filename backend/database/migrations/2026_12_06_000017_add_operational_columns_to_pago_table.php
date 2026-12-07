<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pago')) {
            return;
        }

        Schema::table('pago', function (Blueprint $table) {
            if (!Schema::hasColumn('pago', 'numero_recibo')) {
                $table->string('numero_recibo', 30)->nullable()->unique()->after('id_pago');
            }
            if (!Schema::hasColumn('pago', 'metodo_pago')) {
                $table->string('metodo_pago', 40)->nullable()->default('Efectivo')->after('monto_pago');
            }
            if (!Schema::hasColumn('pago', 'estado_pago')) {
                $table->string('estado_pago', 30)->nullable()->default('PAGADO')->after('metodo_pago');
            }
            if (!Schema::hasColumn('pago', 'observacion_pago')) {
                $table->string('observacion_pago', 250)->nullable()->default('Sin observación')->after('estado_pago');
            }
        });

        // Saneamiento de filas existentes para asegurar 0 valores NULL en columnas operativas
        $pagos = DB::table('pago')
            ->select(['id_pago', 'monto_pago', 'fecha_pago', 'numero_recibo', 'metodo_pago', 'estado_pago', 'observacion_pago'])
            ->orderBy('id_pago')
            ->get();

        foreach ($pagos as $p) {
            $esBeca = ((float) $p->monto_pago) <= 0.0;
            $anio = $p->fecha_pago ? date('Y', strtotime((string) $p->fecha_pago)) : date('Y');
            $recibo = $p->numero_recibo ?: sprintf('REC-%s-%06d', $anio, (int) $p->id_pago);
            $metodo = $p->metodo_pago ?: ($esBeca ? 'Beca Institucional' : 'Efectivo');
            $estado = $p->estado_pago ?: ($esBeca ? 'EXENTO_BECA' : 'PAGADO');
            $obs = trim((string) ($p->observacion_pago ?? '')) !== ''
                ? $p->observacion_pago
                : ($esBeca ? 'Beca Militar 100% Exenta' : 'Pago regular registrado en ventanilla');

            DB::table('pago')
                ->where('id_pago', $p->id_pago)
                ->update([
                    'numero_recibo'    => $recibo,
                    'metodo_pago'      => $metodo,
                    'estado_pago'      => $estado,
                    'observacion_pago' => $obs,
                ]);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE pago ALTER COLUMN numero_recibo SET NOT NULL");
            DB::statement("ALTER TABLE pago ALTER COLUMN metodo_pago SET NOT NULL");
            DB::statement("ALTER TABLE pago ALTER COLUMN estado_pago SET NOT NULL");
            DB::statement("ALTER TABLE pago ALTER COLUMN observacion_pago SET NOT NULL");
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('pago')) {
            return;
        }

        Schema::table('pago', function (Blueprint $table) {
            if (Schema::hasColumn('pago', 'observacion_pago')) {
                $table->dropColumn('observacion_pago');
            }
            if (Schema::hasColumn('pago', 'estado_pago')) {
                $table->dropColumn('estado_pago');
            }
            if (Schema::hasColumn('pago', 'metodo_pago')) {
                $table->dropColumn('metodo_pago');
            }
            if (Schema::hasColumn('pago', 'numero_recibo')) {
                $table->dropUnique(['numero_recibo']);
                $table->dropColumn('numero_recibo');
            }
        });
    }
};
