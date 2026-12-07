<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inscripcion;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MetodosNumericosController extends Controller
{
    public function minimosCuadrados(Request $request)
    {
        $validated = $request->validate([
            'puntos' => 'required|array|min:2',
            'puntos.*.x' => 'required|numeric',
            'puntos.*.y' => 'required|numeric',
            'puntos.*.etiqueta' => 'nullable|string',
            'periodos_futuros' => 'nullable|array',
            'periodos_futuros.*' => 'numeric',
        ]);

        $puntos = $validated['puntos'];
        $n = count($puntos);

        $sumX = 0;
        $sumY = 0;
        $sumX2 = 0;
        $sumY2 = 0;
        $sumXY = 0;

        foreach ($puntos as $p) {
            $x = (float) $p['x'];
            $y = (float) $p['y'];
            $sumX += $x;
            $sumY += $y;
            $sumX2 += ($x * $x);
            $sumY2 += ($y * $y);
            $sumXY += ($x * $y);
        }

        $mediaX = $sumX / $n;
        $mediaY = $sumY / $n;

        $denominadorM = ($n * $sumX2) - ($sumX * $sumX);
        if (abs($denominadorM) < 1e-9) {
            return response()->json(['error' => 'Los valores de entrada deben presentar variabilidad para estimar la tendencia.'], 422);
        }

        $m = (($n * $sumXY) - ($sumX * $sumY)) / $denominadorM;
        $b = $mediaY - ($m * $mediaX);

        $tablaDiferencias = [];
        $sse = 0.0;
        $sst = 0.0;

        foreach ($puntos as $idx => $p) {
            $x = (float) $p['x'];
            $y = (float) $p['y'];
            $etiqueta = $p['etiqueta'] ?? ('P' . ($idx + 1));

            $yEstimado = round($m * $x + $b, 3);
            $residuo = round($y - $yEstimado, 3);
            $residuoCuadrado = round(pow($residuo, 2), 4);

            $xCuadrado = round(pow($x, 2), 2);
            $yCuadrado = round(pow($y, 2), 2);
            $xy = round($x * $y, 2);

            $sse += pow($residuo, 2);
            $sst += pow($y - $mediaY, 2);

            $tablaDiferencias[] = [
                'x' => $x,
                'y' => $y,
                'etiqueta' => $etiqueta,
                'yEstimado' => $yEstimado,
                'residuo' => $residuo,
                'residuoCuadrado' => $residuoCuadrado,
                'xCuadrado' => $xCuadrado,
                'yCuadrado' => $yCuadrado,
                'xy' => $xy,
            ];
        }

        $ssr = $sst - $sse;
        $r2 = $sst > 0 ? max(0.0, min(1.0, $ssr / $sst)) : 1.0;
        $rPearson = ($m >= 0 ? 1 : -1) * sqrt($r2);
        $errorEstandar = $n > 2 ? sqrt($sse / ($n - 2)) : 0.0;

        $proyecciones = [];
        $futuros = $validated['periodos_futuros'] ?? [$n + 1, $n + 2, $n + 3];
        foreach ($futuros as $xf) {
            $yFut = round($m * $xf + $b, 2);
            $proyecciones[] = [
                'x' => $xf,
                'yEstimado' => $yFut,
                'etiqueta' => "Periodo {$xf}",
            ];
        }

        AuditLogger::quarkus(AuditLogger::LEVEL_INFO, 'MINIMOS_CUADRADOS_CALCULADO', [
            'puntos' => $n,
            'pendiente_m' => round($m, 4),
            'intercepto_b' => round($b, 4),
            'r2' => round($r2, 4),
        ]);

        return response()->json([
            'metodo' => 'Proyección de Demanda y Análisis de Tendencias',
            'n' => $n,
            'sumX' => round($sumX, 2),
            'sumY' => round($sumY, 2),
            'sumX2' => round($sumX2, 2),
            'sumY2' => round($sumY2, 2),
            'sumXY' => round($sumXY, 2),
            'mediaX' => round($mediaX, 2),
            'mediaY' => round($mediaY, 2),
            'pendienteM' => round($m, 4),
            'interceptoB' => round($b, 4),
            'ecuacionRecta' => sprintf("Tendencia: %.4fx %s %.4f", round($m, 4), ($b >= 0 ? '+' : '-'), abs(round($b, 4))),
            'sse' => round($sse, 4),
            'sst' => round($sst, 4),
            'ssr' => round($ssr, 4),
            'r2' => round($r2, 4),
            'rPearson' => round($rPearson, 4),
            'errorEstandar' => round($errorEstandar, 4),
            'tablaDiferencias' => $tablaDiferencias,
            'proyecciones' => $proyecciones,
        ]);
    }

    public function interpolacionNewton(Request $request)
    {
        $validated = $request->validate([
            'x' => 'required|array|min:2',
            'x.*' => 'numeric',
            'y' => 'required|array|min:2',
            'y.*' => 'numeric',
            'x_eval' => 'required|numeric',
        ]);

        $x = $validated['x'];
        $y = $validated['y'];
        $xEval = (float) $validated['x_eval'];
        $n = count($x);

        if ($n !== count($y)) {
            return response()->json(['error' => 'Los arreglos de entrada deben tener la misma longitud.'], 422);
        }

        $f = array_fill(0, $n, array_fill(0, $n, 0.0));
        for ($i = 0; $i < $n; $i++) {
            $f[$i][0] = (float) $y[$i];
        }

        for ($j = 1; $j < $n; $j++) {
            for ($i = 0; $i < $n - $j; $i++) {
                $den = $x[$i + $j] - $x[$i];
                if (abs($den) < 1e-9) {
                    return response()->json(['error' => 'Puntos duplicados en el rango evaluado.'], 422);
                }
                $f[$i][$j] = ($f[$i + 1][$j - 1] - $f[$i][$j - 1]) / $den;
            }
        }

        $resultado = $f[0][0];
        $producto = 1.0;
        $poli = sprintf("%.3f", $f[0][0]);
        $coefs = [$f[0][0]];

        for ($j = 1; $j < $n; $j++) {
            $producto *= ($xEval - $x[$j - 1]);
            $resultado += $f[0][$j] * $producto;
            $coefs[] = round($f[0][$j], 4);

            $signo = $f[0][$j] >= 0 ? '+' : '-';
            $poli .= sprintf(" %s %.3f", $signo, abs($f[0][$j]));
            for ($k = 0; $k < $j; $k++) {
                $poli .= sprintf("(x - %.1f)", $x[$k]);
            }
        }

        AuditLogger::quarkus(AuditLogger::LEVEL_INFO, 'NEWTON_INTERPOLACION_CALCULADA', [
            'grado' => $n - 1,
            'xEvaluado' => $xEval,
            'valorInterpolado' => round($resultado, 4),
        ]);

        return response()->json([
            'metodo' => 'Punto de Equilibrio y Capacidad Operativa',
            'grado' => $n - 1,
            'xEvaluado' => $xEval,
            'valorInterpolado' => round($resultado, 4),
            'coeficientes' => $coefs,
            'polinomioNewton' => "Curva = {$poli}",
            'tablaDiferenciasDivididas' => $f,
        ]);
    }

    public function optimizacionLineal(Request $request)
    {
        $validated = $request->validate([
            'c' => 'required|array|min:1',
            'c.*' => 'numeric',
            'A' => 'required|array|min:1',
            'A.*' => 'array',
            'b' => 'required|array|min:1',
            'b.*' => 'numeric',
        ]);

        $c = $validated['c'];
        $A = $validated['A'];
        $b = $validated['b'];

        $numRestricciones = count($b);
        $numVars = count($c);
        $filas = $numRestricciones + 1;
        $cols = $numVars + $numRestricciones + 1;

        $tabla = array_fill(0, $filas, array_fill(0, $cols, 0.0));

        for ($i = 0; $i < $numRestricciones; $i++) {
            for ($j = 0; $j < $numVars; $j++) {
                $tabla[$i][$j] = (float) $A[$i][$j];
            }
            $tabla[$i][$numVars + $i] = 1.0;
            $tabla[$i][$cols - 1] = (float) $b[$i];
        }

        for ($j = 0; $j < $numVars; $j++) {
            $tabla[$filas - 1][$j] = -((float) $c[$j]);
        }

        $pasos = ["Matriz inicial con {$numRestricciones} restricciones operativas."];
        $iter = 0;

        while ($iter < 30) {
            $iter++;

            $colPivote = -1;
            $menor = 0.0;
            for ($j = 0; $j < $cols - 1; $j++) {
                if ($tabla[$filas - 1][$j] < $menor) {
                    $menor = $tabla[$filas - 1][$j];
                    $colPivote = $j;
                }
            }

            if ($colPivote === -1) {
                $pasos[] = "Convergencia óptima alcanzada en la fase {$iter}.";
                break;
            }

            $filaPivote = -1;
            $minCociente = INF;
            for ($i = 0; $i < $numRestricciones; $i++) {
                if ($tabla[$i][$colPivote] > 1e-9) {
                    $cociente = $tabla[$i][$cols - 1] / $tabla[$i][$colPivote];
                    if ($cociente < $minCociente) {
                        $minCociente = $cociente;
                        $filaPivote = $i;
                    }
                }
            }

            if ($filaPivote === -1) {
                $pasos[] = "Solución sin límite superior.";
                break;
            }

            $pasos[] = "Fase {$iter}: Ajuste de recurso " . ($colPivote + 1) . " con restricción " . ($filaPivote + 1);

            $elemPivote = $tabla[$filaPivote][$colPivote];
            for ($j = 0; $j < $cols; $j++) {
                $tabla[$filaPivote][$j] /= $elemPivote;
            }

            for ($i = 0; $i < $filas; $i++) {
                if ($i !== $filaPivote) {
                    $factor = $tabla[$i][$colPivote];
                    for ($j = 0; $j < $cols; $j++) {
                        $tabla[$i][$j] -= $factor * $tabla[$filaPivote][$j];
                    }
                }
            }
        }

        $decision = [];
        for ($j = 0; $j < $numVars; $j++) {
            $unos = 0;
            $fUno = -1;
            for ($i = 0; $i < $numRestricciones; $i++) {
                if (abs($tabla[$i][$j] - 1.0) < 1e-4) {
                    $unos++;
                    $fUno = $i;
                } elseif (abs($tabla[$i][$j]) > 1e-4) {
                    $unos = -1;
                    break;
                }
            }
            $decision["X" . ($j + 1)] = ($unos === 1 && $fUno !== -1) ? round($tabla[$fUno][$cols - 1], 2) : 0.0;
        }

        AuditLogger::quarkus(AuditLogger::LEVEL_INFO, 'SIMPLEX_OPTIMIZACION_EJECUTADA', [
            'variables' => $numVars,
            'restricciones' => $numRestricciones,
            'valorZOptimo' => round($tabla[$filas - 1][$cols - 1], 2),
        ]);

        return response()->json([
            'metodo' => 'Optimización de Asignación Presupuestaria y Recursos',
            'optimoEncontrado' => true,
            'valorZOptimo' => round($tabla[$filas - 1][$cols - 1], 2),
            'variablesDecision' => $decision,
            'resumenPasos' => $pasos,
            'tablaFinal' => $tabla,
        ]);
    }

    public function prediccionRendimiento(Request $request)
    {
        $validated = $request->validate([
            'id_estudiante' => 'nullable|integer',
            'nombre_estudiante' => 'nullable|string',
            'programa' => 'nullable|string',
            'calificaciones' => 'required|array',
            'calificaciones.*.libro' => 'required|integer|min:1|max:36',
            'calificaciones.*.nota' => 'required|numeric|min:0|max:100',
            'libro_examen_nivel_objetivo' => 'nullable|integer|min:1|max:36',
        ]);

        $res = $this->calcularPrediccionH3($validated);
        AuditLogger::quarkus(
            ($res['nivelRiesgo'] ?? 'BAJO') === 'ALTO' ? AuditLogger::LEVEL_WARNING : AuditLogger::LEVEL_INFO,
            'PREDICCION_RENDIMIENTO_CALCULADA',
            [
                'id_estudiante' => $validated['id_estudiante'] ?? 0,
                'nivel_riesgo' => $res['nivelRiesgo'] ?? 'BAJO',
                'nota_proyectada' => $res['notaProyectada'] ?? 0,
                'r2' => $res['r2'] ?? 0,
            ]
        );
        return response()->json($res);
    }

    public function resumenOperativo()
    {
        // 1. Serie real de demanda desde tabla inscripcion en PostgreSQL
        $mensual = DB::table('inscripcion')
            ->whereNull('deleted_at')
            ->selectRaw("TO_CHAR(DATE_TRUNC('month', fecha_inscripcion), 'YYYY-MM') as periodo, COUNT(*) as total")
            ->groupByRaw("DATE_TRUNC('month', fecha_inscripcion)")
            ->orderByRaw("DATE_TRUNC('month', fecha_inscripcion) ASC")
            ->limit(12)
            ->get();

        if ($mensual->count() < 2) {
            $semanal = DB::table('inscripcion')
                ->whereNull('deleted_at')
                ->selectRaw("TO_CHAR(DATE_TRUNC('week', fecha_inscripcion), 'YYYY-MM-DD') as periodo, COUNT(*) as total")
                ->groupByRaw("DATE_TRUNC('week', fecha_inscripcion)")
                ->orderByRaw("DATE_TRUNC('week', fecha_inscripcion) ASC")
                ->limit(12)
                ->get();
            $serieRows = $semanal;
        } else {
            $serieRows = $mensual;
        }

        $serieDemanda = [];
        foreach ($serieRows as $idx => $row) {
            $serieDemanda[] = [
                'id'       => $idx + 1,
                'x'        => $idx + 1,
                'y'        => (int) $row->total,
                'etiqueta' => (string) $row->periodo,
            ];
        }

        // 2. Capacidad real de aulas y paralelos activos desde PostgreSQL
        $paralelosStats = DB::table('paralelo')
            ->whereNull('paralelo.deleted_at')
            ->whereIn('paralelo.estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
            ->selectRaw('
                COUNT(*) as total_paralelos,
                COALESCE(SUM(capacidad_maxima_paralelo), 0) as capacidad_total,
                COALESCE(AVG(capacidad_maxima_paralelo), 30) as aforo_promedio,
                COALESCE(AVG(capacidad_minima_apertura), 10) as umbral_minimo
            ')
            ->first();

        $totalInscritos = (int) DB::table('inscripcion')
            ->join('paralelo', 'inscripcion.id_paralelo', '=', 'paralelo.id_paralelo')
            ->whereNull('inscripcion.deleted_at')
            ->whereNull('paralelo.deleted_at')
            ->whereIn('inscripcion.estado_inscripcion', ['Activa', 'En curso'])
            ->whereIn('paralelo.estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
            ->count();

        $totalParalelos = max(1, (int) ($paralelosStats->total_paralelos ?? 0));
        $capacidadTotal = max(1, (int) ($paralelosStats->capacidad_total ?? 0));
        $aforoPromedio = round((float) ($paralelosStats->aforo_promedio ?? 30), 1);
        $umbralMinimo = round((float) ($paralelosStats->umbral_minimo ?? 10), 1);
        $ocupacionPct = round(min(100.0, ($totalInscritos / $capacidadTotal) * 100), 1);
        $ocupadasProm = round($totalInscritos / $totalParalelos, 1);
        $libresProm = max(0.0, round($aforoPromedio - $ocupadasProm, 1));

        // 3. Telemetría real de colas y ventanillas desde PostgreSQL (ficha_atencion + caja)
        $ventanillasCount = max(1, (int) DB::table('caja')->count());
        $fichasStats = DB::table('ficha_atencion')
            ->selectRaw("
                COUNT(*) as total_fichas,
                COUNT(*) FILTER (WHERE estado_ficha = 'Atendida') as atendidas,
                COUNT(*) FILTER (WHERE estado_ficha IN ('En espera', 'En atencion')) as en_cola,
                AVG(EXTRACT(EPOCH FROM (hora_inicio_atencion_ficha - hora_llegada_ficha)) / 60.0)
                    FILTER (WHERE hora_inicio_atencion_ficha IS NOT NULL AND hora_inicio_atencion_ficha >= hora_llegada_ficha) as avg_espera_min,
                AVG(EXTRACT(EPOCH FROM (hora_fin_atencion_ficha - hora_inicio_atencion_ficha)) / 60.0)
                    FILTER (WHERE hora_fin_atencion_ficha IS NOT NULL AND hora_inicio_atencion_ficha IS NOT NULL AND hora_fin_atencion_ficha > hora_inicio_atencion_ficha) as avg_servicio_min,
                GREATEST(1, COUNT(DISTINCT DATE(hora_llegada_ficha))) as dias_operativos
            ")
            ->first();

        $diasOp = max(1, (int) ($fichasStats->dias_operativos ?? 1));
        $horasPorDia = 8.0;
        $lambdaReal = round(((int) ($fichasStats->total_fichas ?? 0)) / ($diasOp * $horasPorDia), 2);
        $avgServMin = (float) ($fichasStats->avg_servicio_min ?? 0);
        $muReal = $avgServMin > 0 ? round(60.0 / $avgServMin, 2) : 0.0;

        return response()->json([
            'serie_demanda' => $serieDemanda,
            'capacidad_aulas' => [
                'total_paralelos'  => (int) ($paralelosStats->total_paralelos ?? 0),
                'capacidad_total'  => (int) ($paralelosStats->capacidad_total ?? 0),
                'total_inscritos'  => $totalInscritos,
                'aforo_normativo'  => $aforoPromedio,
                'umbral_minimo'    => $umbralMinimo,
                'ocupacion_pct'    => $ocupacionPct,
                'ocupadas_prom'    => $ocupadasProm,
                'libres_prom'      => $libresProm,
            ],
            'ventanillas' => [
                'num_ventanillas'       => $ventanillasCount,
                'total_fichas'          => (int) ($fichasStats->total_fichas ?? 0),
                'atendidas'             => (int) ($fichasStats->atendidas ?? 0),
                'en_cola'               => (int) ($fichasStats->en_cola ?? 0),
                'tasa_llegada_lambda'   => $lambdaReal,
                'tasa_servicio_mu'      => $muReal,
                'avg_espera_min'        => round((float) ($fichasStats->avg_espera_min ?? 0), 2),
                'avg_servicio_min'      => round($avgServMin, 2),
            ],
        ]);
    }

    public function validacionH3()
    {
        // Obtener estudiante real de PostgreSQL con >= 3 evaluaciones registradas
        $candidatoId = DB::table('evaluacion_libro')
            ->join('inscripcion_libro', 'evaluacion_libro.id_inscripcion_libro', '=', 'inscripcion_libro.id_inscripcion_libro')
            ->join('inscripcion', 'inscripcion_libro.id_inscripcion', '=', 'inscripcion.id_inscripcion')
            ->join('estudiante', 'inscripcion.id_estudiante', '=', 'estudiante.id_estudiante')
            ->whereNull('estudiante.deleted_at')
            ->whereNotNull('evaluacion_libro.nota_final_libro')
            ->groupBy('estudiante.id_estudiante')
            ->havingRaw('COUNT(evaluacion_libro.id_evaluacion_libro) >= 3')
            ->orderByRaw('AVG(evaluacion_libro.nota_final_libro) ASC')
            ->value('estudiante.id_estudiante');

        if (!$candidatoId) {
            return response()->json([
                'datosInsuficientes' => true,
                'nivelRiesgo'        => 'DATOS_INSUFICIENTES',
                'mensajeAlerta'      => 'No existen aún estudiantes con al menos 3 evaluaciones registradas en PostgreSQL.',
            ]);
        }

        $filas = DB::table('evaluacion_libro')
            ->join('inscripcion_libro', 'evaluacion_libro.id_inscripcion_libro', '=', 'inscripcion_libro.id_inscripcion_libro')
            ->join('libro', 'inscripcion_libro.id_libro', '=', 'libro.id_libro')
            ->join('inscripcion', 'inscripcion_libro.id_inscripcion', '=', 'inscripcion.id_inscripcion')
            ->join('estudiante', 'inscripcion.id_estudiante', '=', 'estudiante.id_estudiante')
            ->join('paralelo', 'inscripcion.id_paralelo', '=', 'paralelo.id_paralelo')
            ->join('nivel', 'paralelo.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->join('idioma', 'programa.id_idioma', '=', 'idioma.id_idioma')
            ->where('estudiante.id_estudiante', $candidatoId)
            ->whereNotNull('evaluacion_libro.nota_final_libro')
            ->orderBy('libro.numero_libro')
            ->get([
                'estudiante.id_estudiante',
                'estudiante.nombre_estudiante',
                'estudiante.apellido_estudiante',
                'idioma.nombre_idioma',
                'libro.numero_libro',
                'evaluacion_libro.nota_final_libro',
            ]);

        $primero = $filas->first();
        $caso = [
            'id_estudiante'     => (int) $primero->id_estudiante,
            'nombre_estudiante' => trim("{$primero->nombre_estudiante} {$primero->apellido_estudiante}"),
            'programa'          => $primero->nombre_idioma ?? 'Idioma',
            'calificaciones'    => $filas->map(fn ($r) => [
                'libro' => (int) $r->numero_libro,
                'nota'  => (float) $r->nota_final_libro,
            ])->values()->all(),
        ];

        $res = $this->calcularPrediccionH3($caso);
        AuditLogger::quarkus(
            ($res['nivelRiesgo'] ?? 'BAJO') === 'ALTO' ? AuditLogger::LEVEL_WARNING : AuditLogger::LEVEL_INFO,
            'VALIDACION_H3_EJECUTADA_BD_REAL',
            [
                'id_estudiante'   => $caso['id_estudiante'],
                'nota_proyectada' => $res['notaProyectada'] ?? 0,
                'nivel_riesgo'    => $res['nivelRiesgo'] ?? 'BAJO',
                'r2'              => $res['r2'] ?? 0,
            ]
        );
        return response()->json($res);
    }

    public function recalcularLote(Request $request)
    {
        $validated = $request->validate([
            'estudiantes' => 'required|array|min:1',
        ]);

        $resultados = [];
        $alertas = [];
        $total = count($validated['estudiantes']);
        $insuficientes = 0;
        $alto = 0;
        $medio = 0;
        $bajo = 0;

        foreach ($validated['estudiantes'] as $est) {
            $res = $this->calcularPrediccionH3($est);
            $resultados[] = $res;

            if (!empty($res['datosInsuficientes'])) {
                $insuficientes++;
            } else {
                switch ($res['nivelRiesgo']) {
                    case 'ALTO':
                        $alto++;
                        $alertas[] = $res;
                        break;
                    case 'MEDIO':
                        $medio++;
                        $alertas[] = $res;
                        break;
                    case 'BAJO':
                        $bajo++;
                        break;
                }
            }
        }

        AuditLogger::quarkus(
            $alto > 0 ? AuditLogger::LEVEL_WARNING : AuditLogger::LEVEL_INFO,
            'PREDICCION_LOTE_PROCESADO',
            [
                'total_estudiantes' => $total,
                'riesgo_alto' => $alto,
                'riesgo_medio' => $medio,
                'riesgo_bajo' => $bajo,
            ]
        );

        return response()->json([
            'totalEstudiantes' => $total,
            'datosInsuficientes' => $insuficientes,
            'riesgoAlto' => $alto,
            'riesgoMedio' => $medio,
            'riesgoBajo' => $bajo,
            'resultados' => $resultados,
            'alertas' => $alertas,
        ]);
    }

    private function calcularPrediccionH3(array $data): array
    {
        $nMin = 3;
        $examenesNivel = [6, 12, 18, 24, 30, 36];
        $umbralAlto = 51.0;
        $umbralMedio = 65.0;
        $pendienteAlto = -3.0;

        $califs = $data['calificaciones'] ?? [];
        usort($califs, fn($a, $b) => $a['libro'] <=> $b['libro']);
        $n = count($califs);

        $res = [
            'idEstudiante' => $data['id_estudiante'] ?? null,
            'nombreEstudiante' => $data['nombre_estudiante'] ?? 'Estudiante',
            'programa' => $data['programa'] ?? 'Inglés',
            'librosEvaluados' => $n,
        ];

        if ($n < $nMin) {
            $res['datosInsuficientes'] = true;
            $res['nivelRiesgo'] = 'DATOS_INSUFICIENTES';
            $res['mensajeAlerta'] = "Se requieren al menos {$nMin} libros evaluados para generar el análisis. Actualmente cuenta con {$n} libro(s).";
            return $res;
        }

        $res['datosInsuficientes'] = false;

        $sumX = 0; $sumY = 0; $sumXX = 0; $sumXY = 0;
        foreach ($califs as $c) {
            $x = (float) $c['libro'];
            $y = (float) $c['nota'];
            $sumX += $x;
            $sumY += $y;
            $sumXX += ($x * $x);
            $sumXY += ($x * $y);
        }

        $delta = ($n * $sumXX) - ($sumX * $sumX);
        if (abs($delta) < 1e-9) {
            $res['datosInsuficientes'] = true;
            $res['nivelRiesgo'] = 'ERROR_CALCULO';
            $res['mensajeAlerta'] = 'Valores sin variación en la serie académica.';
            return $res;
        }

        $a = (($n * $sumXY) - ($sumX * $sumY)) / $delta;
        $b = ($sumY - ($a * $sumX)) / $n;
        $mediaY = $sumY / $n;

        $ultimoLibro = end($califs)['libro'];
        $xp = $data['libro_examen_nivel_objetivo'] ?? null;
        if (!$xp) {
            $xp = 36;
            foreach ($examenesNivel as $lvl) {
                if ($lvl > $ultimoLibro) {
                    $xp = $lvl;
                    break;
                }
            }
        }

        $ypRaw = ($a * $xp) + $b;
        $yp = max(0.0, min(100.0, $ypRaw));

        $ssRes = 0.0;
        $ssTot = 0.0;
        $tablaAjuste = [];

        foreach ($califs as $c) {
            $x = (float) $c['libro'];
            $y = (float) $c['nota'];
            $yHat = ($a * $x) + $b;
            $e = $y - $yHat;
            $e2 = $e * $e;

            $ssRes += $e2;
            $ssTot += pow($y - $mediaY, 2);

            $tablaAjuste[] = [
                'libro' => (int) $x,
                'nota' => round($y, 2),
                'notaAjustada' => round($yHat, 2),
                'residuo' => round($e, 2),
                'residuoCuadrado' => round($e2, 4),
            ];
        }

        $r2 = $ssTot > 0 ? max(0.0, min(1.0, 1.0 - ($ssRes / $ssTot))) : 1.0;

        $nivelRiesgo = 'BAJO';
        $mensajeAlerta = '';

        if ($yp < $umbralAlto || $a < $pendienteAlto) {
            $nivelRiesgo = 'ALTO';
            $razones = [];
            if ($yp < $umbralAlto) {
                $razones[] = sprintf('calificación estimada (%.2f) inferior a %d puntos', $yp, (int)$umbralAlto);
            }
            if ($a < $pendienteAlto) {
                $razones[] = sprintf('disminución superior a %.1f puntos por libro', abs($pendienteAlto));
            }
            $mensajeAlerta = 'ALERTA ACADÉMICA — ' . implode(' y ', $razones) .
                ". Se requiere seguimiento del Departamento Académico antes del examen de nivel del libro {$xp}.";
        } elseif ($yp < $umbralMedio || $a < 0) {
            $nivelRiesgo = 'MEDIO';
            $razones = [];
            if ($yp < $umbralMedio) {
                $razones[] = sprintf('calificación estimada (%.2f) inferior a %d puntos', $yp, (int)$umbralMedio);
            }
            if ($a < 0) {
                $razones[] = sprintf('trayectoria con variación negativa (%.4f)', $a);
            }
            $mensajeAlerta = 'ATENCIÓN PREVENTIVA — ' . implode(' y ', $razones) .
                '. Se sugiere reforzamiento pedagógico complementario.';
        } else {
            $nivelRiesgo = 'BAJO';
            $mensajeAlerta = sprintf(
                'DESEMPEÑO REGULAR — Trayectoria estable. Calificación estimada de %.2f puntos para el examen del libro %d.',
                $yp, $xp
            );
        }

        $res['pendienteA'] = round($a, 4);
        $res['interceptoB'] = round($b, 4);
        $res['ecuacionRecta'] = sprintf("Estimación: %.4fx %s %.4f", $a, ($b >= 0 ? '+' : '-'), abs($b));
        $res['sumX'] = round($sumX, 2);
        $res['sumY'] = round($sumY, 2);
        $res['sumX2'] = round($sumXX, 2);
        $res['sumXY'] = round($sumXY, 2);
        $res['ssRes'] = round($ssRes, 4);
        $res['ssTot'] = round($ssTot, 4);
        $res['r2'] = round($r2, 4);
        $res['libroExamenNivel'] = $xp;
        $res['notaProyectada'] = round($yp, 2);
        $res['nivelRiesgo'] = $nivelRiesgo;
        $res['mensajeAlerta'] = $mensajeAlerta;
        $res['tablaAjuste'] = $tablaAjuste;

        return $res;
    }

    public function estudiantesParalelo($id)
    {
        $inscripciones = Inscripcion::query()
            ->select(['id_inscripcion', 'id_estudiante', 'id_paralelo', 'estado_inscripcion'])
            ->where('id_paralelo', (int) $id)
            ->whereNotIn('estado_inscripcion', ['Baja', 'Anulada', 'Retirada', 'Retirado'])
            ->whereHas('estudiante', function ($q) {
                $q->whereNull('deleted_at');
            })
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'estudiante.militar:id_estudiante,grado_militar',
                'librosAvance' => function ($q) {
                    $q->select(['id_inscripcion_libro', 'id_inscripcion', 'id_libro', 'estado_libro'])
                      ->orderBy('id_inscripcion_libro');
                },
                'librosAvance.libro:id_libro,nombre_libro,numero_libro',
                'librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_final_libro',
            ])
            ->orderBy('id_inscripcion')
            ->get();

        $resultado = [];
        foreach ($inscripciones as $ins) {
            $est = $ins->estudiante;
            if (!$est) {
                continue;
            }

            $notasPorLibro = [];
            $suma = 0.0;
            $idxFallback = 1;

            foreach ($ins->librosAvance as $avance) {
                $eval = $avance->evaluacion;
                $numLibro = (int) ($avance->libro?->numero_libro ?? $idxFallback);
                $nombreLibro = $avance->libro?->nombre_libro ?? "Libro {$numLibro}";
                $idxFallback++;

                if ($eval && $eval->nota_final_libro !== null) {
                    $nota = round((float) $eval->nota_final_libro, 2);
                    $notasPorLibro[] = [
                        'libro' => $nombreLibro,
                        'numero_libro' => $numLibro,
                        'nota' => $nota,
                    ];
                    $suma += $nota;
                }
            }

            usort($notasPorLibro, fn($a, $b) => $a['numero_libro'] <=> $b['numero_libro']);
            $cantidad = count($notasPorLibro);
            $promedio = $cantidad > 0 ? round($suma / $cantidad, 2) : null;

            $resultado[] = [
                'id' => (int) $est->id_estudiante,
                'id_estudiante' => (int) $est->id_estudiante,
                'codigo_eie' => $est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $est->id_estudiante),
                'nombre_completo' => trim("{$est->nombre_estudiante} {$est->apellido_estudiante}"),
                'grado_categoria' => $est->militar?->grado_militar ?: ucfirst(strtolower($est->tipo_estudiante ?? 'Civil')),
                'notas_por_libro' => $notasPorLibro,
                'promedio_actual' => $promedio,
            ];
        }

        usort($resultado, fn($a, $b) => strcmp($a['nombre_completo'], $b['nombre_completo']));

        return response()->json(['data' => $resultado]);
    }

    public function monitoreoPreventivo(Request $request)
    {
        $idiomaId     = $request->filled('idioma_id') ? (int) $request->query('idioma_id') : null;
        $nivelId      = $request->filled('nivel_id') ? (int) $request->query('nivel_id') : null;
        $libroId      = $request->filled('libro_id') ? (int) $request->query('libro_id') : null;
        $paraleloId   = $request->filled('paralelo_id') ? (int) $request->query('paralelo_id') : null;
        $estudianteId = $request->filled('estudiante_id') ? (int) $request->query('estudiante_id') : null;

        $idiomas = DB::table('idioma')
            ->select(['id_idioma', 'nombre_idioma'])
            ->whereNull('deleted_at')
            ->where('estado_idioma', 'Activo')
            ->orderBy('nombre_idioma')
            ->get();

        $paralelos = DB::table('paralelo')
            ->join('nivel', 'paralelo.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->join('idioma', 'programa.id_idioma', '=', 'idioma.id_idioma')
            ->whereNull('paralelo.deleted_at')
            ->whereNull('nivel.deleted_at')
            ->whereNull('programa.deleted_at')
            ->whereNull('idioma.deleted_at')
            ->where('idioma.estado_idioma', 'Activo')
            ->select([
                'paralelo.id_paralelo',
                'paralelo.codigo_paralelo',
                'nivel.id_nivel',
                'nivel.nombre_nivel',
                'idioma.id_idioma',
                'idioma.nombre_idioma',
            ])
            ->orderBy('idioma.nombre_idioma')
            ->orderBy('nivel.numero_nivel')
            ->orderBy('paralelo.codigo_paralelo')
            ->get();

        $evalStatsQuery = DB::table('evaluacion_libro')
            ->join('inscripcion_libro', 'evaluacion_libro.id_inscripcion_libro', '=', 'inscripcion_libro.id_inscripcion_libro')
            ->join('inscripcion', 'inscripcion_libro.id_inscripcion', '=', 'inscripcion.id_inscripcion')
            ->join('estudiante', 'inscripcion.id_estudiante', '=', 'estudiante.id_estudiante')
            ->join('libro', 'inscripcion_libro.id_libro', '=', 'libro.id_libro')
            ->join('nivel', 'libro.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->whereNull('estudiante.deleted_at')
            ->whereNotIn('inscripcion.estado_inscripcion', ['Baja', 'Anulada', 'Retirada', 'Retirado'])
            ->whereNotNull('evaluacion_libro.nota_final_libro');

        if ($idiomaId) {
            $evalStatsQuery->where('programa.id_idioma', $idiomaId);
        }
        if ($nivelId) {
            $evalStatsQuery->where('nivel.id_nivel', $nivelId);
        }
        if ($libroId) {
            $evalStatsQuery->where('libro.id_libro', $libroId);
        }
        if ($paraleloId) {
            $evalStatsQuery->where('inscripcion.id_paralelo', $paraleloId);
        }
        if ($estudianteId) {
            $evalStatsQuery->where('estudiante.id_estudiante', $estudianteId);
        }

        $statsPorLibro = $evalStatsQuery
            ->groupBy('libro.id_libro')
            ->selectRaw('libro.id_libro, ROUND(AVG(evaluacion_libro.nota_final_libro)::numeric, 1) as promedio_nota, COUNT(*) as evaluaciones_count')
            ->get()
            ->keyBy('id_libro');

        $librosQuery = DB::table('libro')
            ->join('nivel', 'libro.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->join('idioma', 'programa.id_idioma', '=', 'idioma.id_idioma')
            ->whereNull('libro.deleted_at')
            ->whereNull('nivel.deleted_at')
            ->whereNull('programa.deleted_at')
            ->whereNull('idioma.deleted_at')
            ->where('idioma.estado_idioma', 'Activo')
            ->where('libro.estado_libro', 'Activo')
            ->select([
                'libro.id_libro',
                'libro.numero_libro',
                'libro.nombre_libro',
                'nivel.id_nivel',
                'nivel.numero_nivel',
                'nivel.nombre_nivel',
                'idioma.id_idioma',
                'idioma.nombre_idioma',
            ])
            ->orderBy('idioma.nombre_idioma')
            ->orderBy('nivel.numero_nivel')
            ->orderBy('libro.numero_libro');

        if ($idiomaId) {
            $librosQuery->where('idioma.id_idioma', $idiomaId);
        }
        if ($nivelId) {
            $librosQuery->where('nivel.id_nivel', $nivelId);
        }
        if ($libroId) {
            $librosQuery->where('libro.id_libro', $libroId);
        }

        $librosCatalogo = $librosQuery->get()->map(function ($lib) use ($statsPorLibro) {
            $st = $statsPorLibro->get($lib->id_libro);
            return [
                'id_libro'           => (int) $lib->id_libro,
                'numero_libro'       => (int) $lib->numero_libro,
                'nombre_libro'       => $lib->nombre_libro,
                'id_nivel'           => (int) $lib->id_nivel,
                'numero_nivel'       => (int) $lib->numero_nivel,
                'nombre_nivel'       => $lib->nombre_nivel,
                'id_idioma'          => (int) $lib->id_idioma,
                'nombre_idioma'      => $lib->nombre_idioma,
                'promedio_nota'      => $st ? (float) $st->promedio_nota : null,
                'evaluaciones_count' => $st ? (int) $st->evaluaciones_count : 0,
            ];
        })->values();

        $insQuery = Inscripcion::query()
            ->select(['id_inscripcion', 'id_estudiante', 'id_paralelo', 'estado_inscripcion'])
            ->whereNotIn('estado_inscripcion', ['Baja', 'Anulada', 'Retirada', 'Retirado'])
            ->whereHas('estudiante', fn($q) => $q->whereNull('deleted_at'))
            ->whereHas('paralelo.nivel.programa.idioma', function ($q) use ($idiomaId, $nivelId) {
                $q->whereNull('deleted_at')->where('estado_idioma', 'Activo');
                if ($idiomaId) {
                    $q->where('idioma.id_idioma', $idiomaId);
                }
            })
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'estudiante.militar:id_estudiante,grado_militar',
                'paralelo:id_paralelo,id_nivel,codigo_paralelo',
                'paralelo.nivel:id_nivel,id_programa,nombre_nivel',
                'paralelo.nivel.programa:id_programa,id_idioma',
                'paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                'librosAvance' => fn($q) => $q->select(['id_inscripcion_libro', 'id_inscripcion', 'id_libro'])->orderBy('id_inscripcion_libro'),
                'librosAvance.libro:id_libro,id_nivel,nombre_libro,numero_libro',
                'librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_final_libro',
            ]);

        if ($nivelId) {
            $insQuery->whereHas('paralelo', fn($q) => $q->where('id_nivel', $nivelId));
        }
        if ($paraleloId) {
            $insQuery->where('id_paralelo', $paraleloId);
        }
        if ($estudianteId) {
            $insQuery->where('id_estudiante', $estudianteId);
        }
        if ($libroId) {
            $insQuery->whereHas('librosAvance', fn($q) => $q->where('id_libro', $libroId));
        }

        $estudiantesMap = [];
        foreach ($insQuery->get() as $ins) {
            $est = $ins->estudiante;
            if (!$est) {
                continue;
            }
            $estId = (int) $est->id_estudiante;
            $idiomaNombre = $ins->paralelo?->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma';
            $idiomaIdRow  = (int) ($ins->paralelo?->nivel?->programa?->idioma?->id_idioma ?? 0);
            $nivelNombre  = $ins->paralelo?->nivel?->nombre_nivel ?? 'Nivel';
            $nivelIdRow   = (int) ($ins->paralelo?->nivel?->id_nivel ?? 0);

            if (!isset($estudiantesMap[$estId])) {
                $estudiantesMap[$estId] = [
                    'id'              => $estId,
                    'id_estudiante'   => $estId,
                    'codigo_eie'      => $est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId),
                    'nombre_completo' => trim("{$est->nombre_estudiante} {$est->apellido_estudiante}"),
                    'grado_categoria' => $est->militar?->grado_militar ?: ucfirst(strtolower($est->tipo_estudiante ?? 'Civil')),
                    'id_paralelo'     => (int) $ins->id_paralelo,
                    'codigo_paralelo' => $ins->paralelo?->codigo_paralelo ?? '',
                    'id_nivel'        => $nivelIdRow,
                    'nombre_nivel'    => $nivelNombre,
                    'id_idioma'       => $idiomaIdRow,
                    'nombre_idioma'   => $idiomaNombre,
                    'notas_por_libro' => [],
                    'promedio_actual' => null,
                ];
            }

            foreach ($ins->librosAvance as $avance) {
                if ($libroId && (int) $avance->id_libro !== $libroId) {
                    continue;
                }
                $eval = $avance->evaluacion;
                if ($eval && $eval->nota_final_libro !== null) {
                    $numLib = (int) ($avance->libro?->numero_libro ?? 1);
                    $estudiantesMap[$estId]['notas_por_libro'][] = [
                        'id_libro'      => (int) $avance->id_libro,
                        'libro'         => $avance->libro?->nombre_libro ?? "Libro {$numLib}",
                        'numero_libro'  => $numLib,
                        'id_nivel'      => $nivelIdRow,
                        'nombre_nivel'  => $nivelNombre,
                        'id_idioma'     => $idiomaIdRow,
                        'nombre_idioma' => $idiomaNombre,
                        'nota'          => round((float) $eval->nota_final_libro, 2),
                    ];
                }
            }
        }

        $estudiantes = [];
        foreach ($estudiantesMap as $estItem) {
            usort($estItem['notas_por_libro'], fn($a, $b) => $a['numero_libro'] <=> $b['numero_libro']);
            $cnt = count($estItem['notas_por_libro']);
            if ($cnt > 0) {
                $suma = array_sum(array_column($estItem['notas_por_libro'], 'nota'));
                $estItem['promedio_actual'] = round($suma / $cnt, 2);
            }
            $estudiantes[] = $estItem;
        }
        usort($estudiantes, fn($a, $b) => strcmp($a['nombre_completo'], $b['nombre_completo']));

        return response()->json([
            'idiomas'        => $idiomas,
            'libros'         => $librosCatalogo,
            'paralelos'      => $paralelos,
            'estudiantes'    => $estudiantes,
        ]);
    }
}
