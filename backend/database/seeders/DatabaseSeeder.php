<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::connection()->disableQueryLog();
        mt_srand(20260405);

        $now = now();

        // 1. Gestiones (idempotente)
        DB::table('gestion')->updateOrInsert(
            ['anio_gestion' => 2026],
            ['estado_gestion' => 'Activa', 'updated_at' => $now, 'created_at' => $now]
        );
        DB::table('gestion')->updateOrInsert(
            ['anio_gestion' => 2025],
            ['estado_gestion' => 'Cerrada', 'updated_at' => $now, 'created_at' => $now]
        );
        $idGestion2026 = (int) DB::table('gestion')->where('anio_gestion', 2026)->value('id_gestion');
        $idGestion2025 = (int) DB::table('gestion')->where('anio_gestion', 2025)->value('id_gestion');

        // 2. Idiomas (idempotente)
        $idiomasData = [
            ['nombre_idioma' => 'Inglés',    'codigo_idioma' => 'ING'],
            ['nombre_idioma' => 'Francés',   'codigo_idioma' => 'FRA'],
            ['nombre_idioma' => 'Ruso',      'codigo_idioma' => 'RUS'],
            ['nombre_idioma' => 'Mandarín',  'codigo_idioma' => 'MAN'],
            ['nombre_idioma' => 'Quechua',   'codigo_idioma' => 'QUE'],
            ['nombre_idioma' => 'Alemán',    'codigo_idioma' => 'ALE'],
            ['nombre_idioma' => 'Portugués', 'codigo_idioma' => 'POR'],
        ];
        $idiomaIds = [];
        foreach ($idiomasData as $idm) {
            DB::table('idioma')->updateOrInsert(
                ['nombre_idioma' => $idm['nombre_idioma']],
                [
                    'codigo_idioma' => $idm['codigo_idioma'],
                    'estado_idioma' => 'Activo',
                    'deleted_at'    => null,
                    'updated_at'    => $now,
                    'created_at'    => $now,
                ]
            );
            $idiomaIds[$idm['nombre_idioma']] = (int) DB::table('idioma')
                ->where('nombre_idioma', $idm['nombre_idioma'])
                ->value('id_idioma');
        }

        // 3. Tipos de programa (idempotente)
        foreach (['Militar Regular', 'Civil Particular', 'Diplomático Especial'] as $tp) {
            DB::table('tipo_programa')->updateOrInsert(
                ['nombre_tipo_programa' => $tp],
                ['estado_tipo_programa' => 'Activo', 'deleted_at' => null, 'updated_at' => $now, 'created_at' => $now]
            );
        }
        $idProgMilitar = (int) DB::table('tipo_programa')->where('nombre_tipo_programa', 'Militar Regular')->value('id_tipo_programa');
        $idProgCivil   = (int) DB::table('tipo_programa')->where('nombre_tipo_programa', 'Civil Particular')->value('id_tipo_programa');
        $idProgDiplom  = (int) DB::table('tipo_programa')->where('nombre_tipo_programa', 'Diplomático Especial')->value('id_tipo_programa');

        // 4. Modalidades (idempotente)
        $modalidades = [];
        foreach (['Presencial', 'Virtual', 'Semipresencial'] as $mod) {
            DB::table('modalidad')->updateOrInsert(
                ['nombre_modalidad' => $mod],
                ['updated_at' => $now, 'created_at' => $now]
            );
            $modalidades[] = (int) DB::table('modalidad')->where('nombre_modalidad', $mod)->value('id_modalidad');
        }

        // 5. Horarios (idempotente)
        $horariosData = [
            ['07:00:00', '08:30:00'],
            ['08:30:00', '10:00:00'],
            ['10:15:00', '11:45:00'],
            ['14:00:00', '15:30:00'],
            ['16:00:00', '17:30:00'],
            ['18:30:00', '20:00:00'],
            ['20:15:00', '21:45:00'],
        ];
        $horarioIds = [];
        foreach ($horariosData as $h) {
            DB::table('horario')->updateOrInsert(
                ['hora_inicio_horario' => $h[0], 'hora_fin_horario' => $h[1]],
                ['estado_horario' => 'Activo', 'deleted_at' => null, 'updated_at' => $now, 'created_at' => $now]
            );
            $horarioIds[] = (int) DB::table('horario')
                ->where('hora_inicio_horario', $h[0])
                ->where('hora_fin_horario', $h[1])
                ->value('id_horario');
        }

        // 6. Aulas (idempotente)
        $aulasData = [
            ['Aula 101 - Pabellón Alfa', 30],
            ['Aula 102 - Pabellón Alfa', 30],
            ['Aula 103 - Pabellón Alfa', 25],
            ['Aula 201 - Pabellón Bravo', 25],
            ['Aula 202 - Pabellón Bravo', 25],
            ['Aula 205 - Pabellón Bravo', 20],
            ['Laboratorio de Idiomas 1', 25],
            ['Laboratorio de Idiomas 2', 25],
            ['Aula Magna CEDMIL', 60],
            ['Auditorio Mariscal Sucre', 45],
        ];
        $aulaIds = [];
        foreach ($aulasData as $a) {
            DB::table('aula')->updateOrInsert(
                ['nombre_aula' => $a[0]],
                ['capacidad_aula' => $a[1], 'estado_aula' => 'Activo', 'deleted_at' => null, 'updated_at' => $now, 'created_at' => $now]
            );
            $aulaIds[] = (int) DB::table('aula')->where('nombre_aula', $a[0])->value('id_aula');
        }

        // 7. Tipos de pago (idempotente)
        $tiposPagoNames = [
            'Beca Militar 100% Exenta',
            'Matrícula Regular Civil',
            'Mensualidad Civil',
            'Adquisición de Texto Oficial',
            'Certificado de Suficiencia',
        ];
        foreach ($tiposPagoNames as $tpName) {
            DB::table('tipo_pago')->updateOrInsert(
                ['nombre_tipo_pago' => $tpName],
                ['estado_tipo_pago' => 'Activo', 'deleted_at' => null, 'updated_at' => $now, 'created_at' => $now]
            );
        }
        $idPagoBeca      = (int) DB::table('tipo_pago')->where('nombre_tipo_pago', 'Beca Militar 100% Exenta')->value('id_tipo_pago');
        $idPagoMatricula = (int) DB::table('tipo_pago')->where('nombre_tipo_pago', 'Matrícula Regular Civil')->value('id_tipo_pago');
        $idPagoLibro     = (int) DB::table('tipo_pago')->where('nombre_tipo_pago', 'Adquisición de Texto Oficial')->value('id_tipo_pago');

        // 8. Cajas (idempotente)
        $cajasData = [
            ['Ventanilla 1 - Militar', 'Hall Central - Bloque A'],
            ['Ventanilla 2 - Civiles', 'Hall Central - Bloque B'],
            ['Ventanilla 3 - Material & Libros', 'Planta Baja - Almacén'],
        ];
        foreach ($cajasData as $c) {
            DB::table('caja')->updateOrInsert(
                ['nombre_caja' => $c[0]],
                ['ubicacion_caja' => $c[1], 'updated_at' => $now, 'created_at' => $now]
            );
        }
        $idCaja1 = (int) DB::table('caja')->where('nombre_caja', 'Ventanilla 1 - Militar')->value('id_caja');
        $idCaja2 = (int) DB::table('caja')->where('nombre_caja', 'Ventanilla 2 - Civiles')->value('id_caja');
        $idCaja3 = (int) DB::table('caja')->where('nombre_caja', 'Ventanilla 3 - Material & Libros')->value('id_caja');
        $cajas = [$idCaja1, $idCaja2, $idCaja3];

        // 9. Programas, Niveles, Libros, Almacén (idempotente)
        $programasConfig = [
            [
                'nombre' => 'Plan de Idioma Inglés',
                'idioma' => 'Inglés',
                'tipo'   => $idProgMilitar,
                'duracion' => 2,
                'niveles' => [
                    ['nombre' => 'Básico A1/A2', 'libros' => ['American Headway - Military Edition (Book 1)', 'American Headway - Military Edition (Book 2)']],
                    ['nombre' => 'Intermedio B1/B2', 'libros' => ['Campaign: English for the Military 2', 'Campaign: English for the Military 3']],
                    ['nombre' => 'Avanzado C1', 'libros' => ['Tactical Operations & Staff English', 'UN Peacekeeping Officer English']],
                ],
            ],
            [
                'nombre' => 'Plan de Idioma Francés',
                'idioma' => 'Francés',
                'tipo'   => $idProgDiplom,
                'duracion' => 2,
                'niveles' => [
                    ['nombre' => 'Básico A1/A2', 'libros' => ['Écho A1 - Méthode de français', 'Écho A2 - Méthode de français']],
                    ['nombre' => 'Intermedio B1', 'libros' => ['Français des Relations Internationales B1']],
                ],
            ],
            [
                'nombre' => 'Plan de Idioma Ruso',
                'idioma' => 'Ruso',
                'tipo'   => $idProgMilitar,
                'duracion' => 2,
                'niveles' => [
                    ['nombre' => 'Básico Elemental', 'libros' => ['Ruso Técnico Militar: Manual de Armamento 1', 'Ruso Técnico Militar: Manual de Armamento 2']],
                    ['nombre' => 'Intermedio Operativo', 'libros' => ['Comunicaciones y Guerra Electrónica Ruso B1']],
                ],
            ],
            [
                'nombre' => 'Plan de Idioma Mandarín',
                'idioma' => 'Mandarín',
                'tipo'   => $idProgCivil,
                'duracion' => 3,
                'niveles' => [
                    ['nombre' => 'HSK 1 Inicial', 'libros' => ['HSK Standard Course 1 (Libro de Texto)', 'HSK Standard Course 1 (Cuaderno de Trabajo)']],
                    ['nombre' => 'HSK 2 Intermedio', 'libros' => ['HSK Standard Course 2 (Libro Oficial)']],
                ],
            ],
            [
                'nombre' => 'Plan de Idioma Quechua',
                'idioma' => 'Quechua',
                'tipo'   => $idProgMilitar,
                'duracion' => 1,
                'niveles' => [
                    ['nombre' => 'Quechua Básico y Diálogo', 'libros' => ['Quechua Militar para la Interacción Comunitaria']],
                ],
            ],
            [
                'nombre' => 'Plan de Idioma Alemán',
                'idioma' => 'Alemán',
                'tipo'   => $idProgCivil,
                'duracion' => 2,
                'niveles' => [
                    ['nombre' => 'Alemán A1', 'libros' => ['Menschen A1 Deutsch als Fremdsprache']],
                    ['nombre' => 'Alemán A2', 'libros' => ['Menschen A2 Deutsch als Fremdsprache']],
                ],
            ],
            [
                'nombre' => 'Plan de Idioma Portugués',
                'idioma' => 'Portugués',
                'tipo'   => $idProgMilitar,
                'duracion' => 1,
                'niveles' => [
                    ['nombre' => 'Portugués Operativo', 'libros' => ['Português para Missões Conjuntas Mercosul']],
                ],
            ],
        ];

        $nivelIds = [];
        $almacenLibroIds = [];

        foreach ($programasConfig as $pConf) {
            DB::table('programa')->updateOrInsert(
                ['nombre_programa' => $pConf['nombre'], 'id_idioma' => $idiomaIds[$pConf['idioma']]],
                [
                    'id_tipo_programa'        => $pConf['tipo'],
                    'duracion_anios_programa' => $pConf['duracion'],
                    'estado_programa'         => 'Activo',
                    'deleted_at'              => null,
                    'updated_at'              => $now,
                    'created_at'              => $now,
                ]
            );
            $idProg = (int) DB::table('programa')
                ->where('nombre_programa', $pConf['nombre'])
                ->where('id_idioma', $idiomaIds[$pConf['idioma']])
                ->value('id_programa');

            foreach ($pConf['niveles'] as $idxN => $nConf) {
                DB::table('nivel')->updateOrInsert(
                    ['id_programa' => $idProg, 'numero_nivel' => $idxN + 1],
                    [
                        'nombre_nivel'          => $nConf['nombre'],
                        'cantidad_libros_nivel' => count($nConf['libros']),
                        'estado_nivel'          => 'Activo',
                        'deleted_at'            => null,
                        'updated_at'            => $now,
                        'created_at'            => $now,
                    ]
                );
                $idNiv = (int) DB::table('nivel')
                    ->where('id_programa', $idProg)
                    ->where('numero_nivel', $idxN + 1)
                    ->value('id_nivel');

                $nivelInfo = [
                    'id_nivel'   => $idNiv,
                    'idioma'     => $pConf['idioma'],
                    'nombre_niv' => $nConf['nombre'],
                    'libros'     => [],
                ];

                foreach ($nConf['libros'] as $idxL => $libNombre) {
                    DB::table('libro')->updateOrInsert(
                        ['id_nivel' => $idNiv, 'numero_libro' => $idxL + 1],
                        [
                            'nombre_libro' => $libNombre,
                            'estado_libro' => 'Activo',
                            'deleted_at'   => null,
                            'updated_at'   => $now,
                            'created_at'   => $now,
                        ]
                    );
                    $idLib = (int) DB::table('libro')
                        ->where('id_nivel', $idNiv)
                        ->where('numero_libro', $idxL + 1)
                        ->value('id_libro');

                    $nivelInfo['libros'][] = $idLib;

                    $existeAlm = DB::table('almacen_libro')->where('id_libro', $idLib)->first();
                    if (!$existeAlm) {
                        $stockActual = ($idxL % 3 === 0) ? mt_rand(8, 16) : mt_rand(35, 90);
                        $puntoReorden = 20;
                        $stockMinimo = 10;
                        $stockMaximo = 100;

                        $idAlm = (int) DB::table('almacen_libro')->insertGetId([
                            'id_libro'              => $idLib,
                            'stock_actual_almacen'  => $stockActual,
                            'punto_reorden_almacen' => $puntoReorden,
                            'stock_minimo_almacen'  => $stockMinimo,
                            'stock_maximo_almacen'  => $stockMaximo,
                            'estado_almacen'        => 'Activo',
                            'created_at'            => $now,
                            'updated_at'            => $now,
                        ], 'id_almacen_libro');

                        if ($stockActual <= $puntoReorden) {
                            DB::table('pedido_reposicion')->insert([
                                'id_almacen_libro'       => $idAlm,
                                'cantidad_pedido'        => $stockMaximo - $stockActual,
                                'fecha_pedido'           => Carbon::now()->subDays(mt_rand(1, 4))->toDateString(),
                                'fecha_recepcion_pedido' => null,
                                'estado_pedido'          => 'Pendiente',
                                'created_at'             => $now,
                                'updated_at'             => $now,
                            ]);
                        }
                    } else {
                        $idAlm = (int) $existeAlm->id_almacen_libro;
                    }
                    $almacenLibroIds[] = $idAlm;
                }

                $nivelIds[] = $nivelInfo;
            }
        }

        // 10. Docentes (idempotente)
        $docentesData = [
            ['5849201 LP', 'Fernando', 'Ríos Torrico', '+591 76543210', 'f.rios@ejercito.mil.bo', 'Inglés'],
            ['7120485 LP', 'Carlos', 'Ramos Siles', '+591 71234567', 'c.ramos@ejercito.mil.bo', 'Inglés'],
            ['6920184 CB', 'María', 'Condori Quispe', '+591 78901234', 'm.condori@ejercito.mil.bo', 'Francés'],
            ['8392019 LP', 'Ana', 'Blanco Gutiérrez', '+591 74445566', 'ana.blanco@idiomas.edu.bo', 'Mandarín'],
            ['4920194 SC', 'Roberto', 'Daza Peñaranda', '+591 73102938', 'r.daza@ejercito.mil.bo', 'Ruso'],
            ['6194028 CB', 'Jeanette', 'Mendoza Alarcón', '+591 72019485', 'j.mendoza@ejercito.mil.bo', 'Francés'],
            ['5302918 OR', 'Hugo', 'Mamani Choque', '+591 79182304', 'h.mamani@ejercito.mil.bo', 'Quechua'],
            ['7849201 PT', 'Beatriz', 'Flores Colque', '+591 76591283', 'b.flores@ejercito.mil.bo', 'Quechua'],
            ['4810293 TJ', 'Rodrigo', 'Guzmán Torrico', '+591 71492018', 'r.guzman@ejercito.mil.bo', 'Alemán'],
            ['9201847 SC', 'Marcelo', 'Justiniano Roca', '+591 77201948', 'm.justiniano@ejercito.mil.bo', 'Portugués'],
            ['6849102 LP', 'David', 'Morales Silva', '+591 73849102', 'd.morales@ejercito.mil.bo', 'Inglés'],
            ['7392014 CB', 'Claudia', 'Pinto Montaño', '+591 75920184', 'c.pinto@idiomas.edu.bo', 'Inglés'],
            ['8402918 LP', 'Jorge', 'Escalera Vargas', '+591 76019283', 'j.escalera@ejercito.mil.bo', 'Ruso'],
            ['5819203 CH', 'Valeria', 'Rojas Banzer', '+591 74920183', 'v.rojas@ejercito.mil.bo', 'Francés'],
            ['6948201 BE', 'Gonzalo', 'Villarroel Suárez', '+591 78192039', 'g.villarroel@ejercito.mil.bo', 'Portugués'],
            ['7301928 LP', 'Patricia', 'Alvis Murillo', '+591 72948102', 'p.alvis@ejercito.mil.bo', 'Inglés'],
            ['8192049 CB', 'Sergio', 'Zambrana Quiroga', '+591 71839201', 's.zambrana@ejercito.mil.bo', 'Inglés'],
            ['4928104 SC', 'Gabriela', 'Aguilera Méndez', '+591 76294018', 'g.aguilera@ejercito.mil.bo', 'Alemán'],
            ['6719402 LP', 'Eduardo', 'Callisaya Quisbert', '+591 79283019', 'e.callisaya@ejercito.mil.bo', 'Mandarín'],
            ['7492018 OR', 'Néstor', 'Aruquipa Limachi', '+591 74819203', 'n.aruquipa@ejercito.mil.bo', 'Quechua'],
            ['8920147 TJ', 'Mariana', 'López Paz', '+591 77391029', 'm.lopez@ejercito.mil.bo', 'Inglés'],
            ['6029481 PA', 'Oscar', 'Vaca Díez', '+591 78402918', 'o.vaca@ejercito.mil.bo', 'Portugués'],
        ];

        $docenteIds = [];
        foreach ($docentesData as $doc) {
            DB::table('docente')->updateOrInsert(
                ['ci_docente' => $doc[0]],
                [
                    'nombre_docente'   => $doc[1],
                    'apellido_docente' => $doc[2],
                    'telefono_docente' => $doc[3],
                    'email_docente'    => $doc[4],
                    'estado_docente'   => 'Activo',
                    'deleted_at'       => null,
                    'updated_at'       => $now,
                    'created_at'       => $now,
                ]
            );
            $idDoc = (int) DB::table('docente')->where('ci_docente', $doc[0])->value('id_docente');
            $docenteIds[] = $idDoc;

            $nomIdm = isset($idiomaIds[$doc[5]]) ? $doc[5] : 'Inglés';
            DB::table('docente_idioma')->updateOrInsert(
                ['id_docente' => $idDoc, 'id_idioma' => $idiomaIds[$nomIdm]],
                ['id_docente' => $idDoc, 'id_idioma' => $idiomaIds[$nomIdm]]
            );
        }

        // 11. Paralelos y asignaciones (idempotente)
        $paralelosList = [];
        $paraleloCounter = 1;
        foreach ($nivelIds as $nivIdx => $nivInfo) {
            for ($p = 1; $p <= 2; $p++) {
                $codPrefix = mb_substr($nivInfo['idioma'], 0, 3, 'UTF-8');
                $codParalelo = sprintf('%s-%d0%d-%s', mb_strtoupper($codPrefix, 'UTF-8'), $nivIdx + 1, $p, ($p === 1 ? 'A' : 'B'));

                $idAula = $aulaIds[($paraleloCounter) % count($aulaIds)];
                $idHorario = $horarioIds[($paraleloCounter) % count($horarioIds)];
                $idMod = $modalidades[($paraleloCounter) % count($modalidades)];
                $docenteAsignado = $docenteIds[($paraleloCounter) % count($docenteIds)];

                DB::table('paralelo')->updateOrInsert(
                    ['codigo_paralelo' => $codParalelo],
                    [
                        'id_nivel'                  => $nivInfo['id_nivel'],
                        'id_aula'                   => $idAula,
                        'id_horario'                => $idHorario,
                        'id_modalidad'              => $idMod,
                        'id_gestion'                => $idGestion2026,
                        'capacidad_maxima_paralelo' => 30,
                        'capacidad_minima_apertura' => 10,
                        'estado_paralelo'           => 'Abierto',
                        'deleted_at'                => null,
                        'updated_at'                => $now,
                        'created_at'                => $now,
                    ]
                );
                $idPar = (int) DB::table('paralelo')->where('codigo_paralelo', $codParalelo)->value('id_paralelo');

                $tieneAsig = DB::table('asignacion_docente_paralelo')
                    ->where('id_paralelo', $idPar)
                    ->whereNull('fecha_fin_asignacion')
                    ->exists();
                if (!$tieneAsig) {
                    $diasEnAula = ($paraleloCounter % 3 === 0) ? mt_rand(14, 18) : mt_rand(2, 10);
                    DB::table('asignacion_docente_paralelo')->insert([
                        'id_paralelo'             => $idPar,
                        'id_docente'              => $docenteAsignado,
                        'fecha_inicio_asignacion' => Carbon::now()->subDays($diasEnAula)->toDateString(),
                        'fecha_fin_asignacion'    => null,
                        'created_at'              => $now,
                        'updated_at'              => $now,
                    ]);
                }

                $paralelosList[] = [
                    'id_paralelo'     => $idPar,
                    'codigo_paralelo' => $codParalelo,
                    'id_nivel'        => $nivInfo['id_nivel'],
                    'idioma'          => $nivInfo['idioma'],
                    'nombre_niv'      => $nivInfo['nombre_niv'],
                    'libros'          => $nivInfo['libros'],
                    'docente'         => $docenteAsignado,
                ];
                $paraleloCounter++;
            }
        }

        // 12. Estudiantes, Inscripciones, Evaluaciones y Pagos (idempotente)
        $nombresVarones = [
            'Carlos Fernando', 'Jorge Luis', 'Alejandro René', 'Diego Armando', 'Rodrigo Javier',
            'Marcelo Andrés', 'Cristian Eduardo', 'Alvaro Gonzalo', 'Mauricio David', 'Luis Fernando',
            'Ronald Ariel', 'Oscar Daniel', 'Victor Hugo', 'Gustavo Adolfo', 'Jaime Alberto',
            'Marco Antonio', 'Edgar Ramiro', 'Boris Alexander', 'Franz Walter', 'Nelson Gabriel',
            'Juan Pablo', 'Ignacio Javier', 'Ruben Dario', 'Hernan Gonzalo', 'Cesar Augusto',
            'Ramiro Antonio', 'Erick Manuel', 'Reynaldo Jesus', 'Felipe Andres', 'Bernardo Jose',
        ];
        $nombresMujeres = [
            'Valentina Sofía', 'Camila Andrea', 'Mariana Lucía', 'Valeria Nicole', 'Gabriela Patricia',
            'Andrea Belén', 'Natalia Jimena', 'Paola Andrea', 'Daniela Isabel', 'Claudia Roxana',
            'Brenda Estefanía', 'Pamela Beatriz', 'Jessica Rossio', 'Cecilia Adriana', 'Fabiola Tatiana',
            'Lorena Patricia', 'Romina Andrea', 'Monica Gisela', 'Adriana Jimena', 'Silvia Veronica',
            'Viviana Alejandra', 'Patricia Roxana', 'Carla Jimena', 'Rocio Alejandra', 'Lucia Marcela',
        ];
        $apellidosBolivianos = [
            'Mamani', 'Quispe', 'Flores', 'Condori', 'Choque', 'Vargas', 'Rodríguez', 'Gutiérrez',
            'Torrico', 'Blanco', 'Morales', 'Justiniano', 'Banzer', 'Méndez', 'Ríos', 'Daza',
            'Siles', 'Alarcón', 'Pinto', 'Fernández', 'Rojas', 'Chávez', 'Peñaranda', 'Montaño',
            'Escalera', 'Villarroel', 'Aruquipa', 'Limachi', 'Callisaya', 'Quisbert', 'Paz', 'Aguilera',
            'Zambrana', 'Quiroga', 'Alvis', 'Murillo', 'Salazar', 'Maldonado', 'Cabrera', 'Llanos',
            'Terrazas', 'Serrano', 'Castillo', 'Camacho', 'Delgadillo', 'Guzmán', 'Ortiz', 'Suárez',
        ];
        $departamentos = ['LP', 'CB', 'SC', 'OR', 'PT', 'TJ', 'CH', 'BE', 'PA'];
        $gradosMilitares = [
            'Capitán de Infantería', 'Capitán de Caballería', 'Capitán de Artillería',
            'Teniente de Comunicaciones', 'Teniente de Ingeniería', 'Teniente de Armas',
            'Subteniente de Infantería', 'Subteniente de Artillería', 'Subteniente de Logística',
            'Mayor de Infantería', 'Mayor del Estado Mayor', 'Teniente Coronel DEM',
            'Suboficial Mayor', 'Suboficial 1ro.', 'Suboficial 2do.', 'Suboficial Inicial',
            'Sargento 1ro.', 'Sargento 2do.', 'Sargento Inicial',
            'Cadete de 4to Año', 'Cadete de 3er Año',
        ];
        $unidadesMilitares = [
            'Regimiento Colorados de Bolivia (Escolta Presidencial)',
            'Colegio Militar del Ejército Cnl. Gualberto Villarroel',
            'Escuela Militar de Inteligencia (EMI-Int)',
            'Regimiento de Infantería 1 Bolívar',
            'Regimiento de Caballería 4 Ingavi',
            'Escuela de Comando y Estado Mayor (ECEM)',
            'Batallón Logístico I - Las Delicias',
            'Batallón de Policía Militar Naval',
            'Dirección de Comunicación Social del Ejército',
            'Comando de Educación y Doctrina Militar (CEDMIL)',
            'Regimiento Andino 25 Tocopilla',
            'Grupo Aéreo de Caza 31',
        ];
        $direccionesCiviles = [
            'Av. Arce, Edif. Illimani 4B, La Paz',
            'Calle 21 de Calacoto, San Miguel, La Paz',
            'Miraflores, Plaza Triangular #420, La Paz',
            'Sopocachi, Av. 20 de Octubre #1829, La Paz',
            'Obrajes, Calle 8 #120, La Paz',
            'Av. Ballivián #680, El Prado, Cochabamba',
            'Av. América y Pando, Queru Queru, Cochabamba',
            'Av. San Martín, Barrio Equipetrol, Santa Cruz',
            'Av. Monseñor Rivero #310, Santa Cruz',
            'Calle Bolívar #580, Casco Viejo, Santa Cruz',
            'Av. 6 de Agosto #140, Zona Sud, Oruro',
            'Calle Sucre #250, Tarija',
            'Plaza 25 de Mayo #115, Sucre',
        ];

        $reciboSeq = (int) (DB::table('pago')->max('id_pago') ?? 0) + 1;

        // 11B. Paralelos históricos de Gestión 2025 (Cerrados) y 120 estudiantes históricos 2025 (idempotente)
        $paralelos2025List = [];
        foreach (array_slice($nivelIds, 0, 12) as $nivIdx => $nivInfo) {
            $codPrefix = mb_substr($nivInfo['idioma'], 0, 3, 'UTF-8');
            $codPar25 = sprintf('2025-%s-%d01-A', mb_strtoupper($codPrefix, 'UTF-8'), $nivIdx + 1);
            $idAula = $aulaIds[$nivIdx % count($aulaIds)];
            $idHorario = $horarioIds[$nivIdx % count($horarioIds)];
            $idMod = $modalidades[$nivIdx % count($modalidades)];
            $docAsignado = $docenteIds[$nivIdx % count($docenteIds)];

            DB::table('paralelo')->updateOrInsert(
                ['codigo_paralelo' => $codPar25],
                [
                    'id_nivel'                  => $nivInfo['id_nivel'],
                    'id_aula'                   => $idAula,
                    'id_horario'                => $idHorario,
                    'id_modalidad'              => $idMod,
                    'id_gestion'                => $idGestion2025,
                    'capacidad_maxima_paralelo' => 30,
                    'capacidad_minima_apertura' => 10,
                    'estado_paralelo'           => 'Cerrado',
                    'deleted_at'                => null,
                    'created_at'                => Carbon::create(2025, 2, 1, 8, 0, 0),
                    'updated_at'                => Carbon::create(2025, 11, 30, 18, 0, 0),
                ]
            );
            $idPar25 = (int) DB::table('paralelo')->where('codigo_paralelo', $codPar25)->value('id_paralelo');

            if (!DB::table('asignacion_docente_paralelo')->where('id_paralelo', $idPar25)->exists()) {
                DB::table('asignacion_docente_paralelo')->insert([
                    'id_paralelo'             => $idPar25,
                    'id_docente'              => $docAsignado,
                    'fecha_inicio_asignacion' => '2025-02-05',
                    'fecha_fin_asignacion'    => '2025-11-30',
                    'created_at'              => Carbon::create(2025, 2, 5, 8, 0, 0),
                    'updated_at'              => Carbon::create(2025, 11, 30, 18, 0, 0),
                ]);
            }

            $paralelos2025List[] = [
                'id_paralelo'     => $idPar25,
                'codigo_paralelo' => $codPar25,
                'id_nivel'        => $nivInfo['id_nivel'],
                'idioma'          => $nivInfo['idioma'],
                'libros'          => $nivInfo['libros'],
                'docente'         => $docAsignado,
            ];
        }

        $totalEstudiantes2025 = 120;
        if (!DB::table('estudiante')->where('codigo_eie', 'EIE-2025-00001')->exists()) {
            for ($i = 1; $i <= $totalEstudiantes2025; $i++) {
                $codigoEie25 = sprintf('EIE-2025-%05d', $i);
                $esMilitar25 = ($i <= 70);
                $tipoEst25 = $esMilitar25 ? 'Militar' : 'Civil';
                $esVaron = ($i % 3 !== 0);
                $nombre = $esVaron ? $nombresVarones[($i + 3) % count($nombresVarones)] : $nombresMujeres[($i + 2) % count($nombresMujeres)];
                $apellidoP = $apellidosBolivianos[($i + 5) % count($apellidosBolivianos)];
                $apellidoM = $apellidosBolivianos[(($i + 5) * 3) % count($apellidosBolivianos)];
                $depto = $departamentos[$i % count($departamentos)];
                $ciNumero = 2000000 + ($i * 1103);
                $ciEst25 = "{$ciNumero} {$depto}";
                $anioNac = $esMilitar25 ? mt_rand(1984, 2003) : mt_rand(1991, 2005);
                $fechaNac = sprintf('%04d-%02d-%02d', $anioNac, mt_rand(1, 12), mt_rand(1, 28));
                $telefono = '+591 ' . (($i % 2 === 0) ? '7' : '6') . str_pad((string) (2000000 + $i * 617), 7, '0', STR_PAD_LEFT);
                $nomSlug = strtolower(substr(str_replace(' ', '', $nombre), 0, 1));
                $apeSlug = strtolower(str_replace([' ', 'ñ', 'á', 'é', 'í', 'ó', 'ú'], ['', 'n', 'a', 'e', 'i', 'o', 'u'], $apellidoP));
                $email25 = $esMilitar25 ? "{$nomSlug}.{$apeSlug}25{$i}@ejercito.mil.bo" : "{$nomSlug}.{$apeSlug}25{$i}@gmail.com";
                $direccion = $esMilitar25 ? $unidadesMilitares[$i % count($unidadesMilitares)] : $direccionesCiviles[$i % count($direccionesCiviles)];
                $mes25 = (($i - 1) % 10) + 2;
                $fechaIns25 = Carbon::create(2025, $mes25, (($i - 1) % 25) + 1, 9, 0, 0);

                $idEst25 = (int) DB::table('estudiante')->insertGetId([
                    'codigo_eie'                  => $codigoEie25,
                    'ci_estudiante'               => $ciEst25,
                    'nombre_estudiante'           => $nombre,
                    'apellido_estudiante'         => "{$apellidoP} {$apellidoM}",
                    'fecha_nacimiento_estudiante' => $fechaNac,
                    'telefono_estudiante'         => $telefono,
                    'email_estudiante'            => $email25,
                    'direccion_estudiante'        => $direccion,
                    'tipo_estudiante'             => $tipoEst25,
                    'created_at'                  => $fechaIns25,
                    'updated_at'                  => $fechaIns25,
                ], 'id_estudiante');

                if ($esMilitar25) {
                    DB::table('estudiante_militar')->updateOrInsert(
                        ['id_estudiante' => $idEst25],
                        [
                            'grado_militar'         => $gradosMilitares[$i % count($gradosMilitares)],
                            'unidad_militar'        => $unidadesMilitares[$i % count($unidadesMilitares)],
                            'id_militar_estudiante' => sprintf('EIE-MIL-2025-%04d', $i),
                            'created_at'            => $fechaIns25,
                            'updated_at'            => $fechaIns25,
                        ]
                    );
                }

                $par25 = $paralelos2025List[($i - 1) % count($paralelos2025List)];
                $idIns25 = (int) DB::table('inscripcion')->insertGetId([
                    'id_estudiante'      => $idEst25,
                    'id_paralelo'        => $par25['id_paralelo'],
                    'fecha_inscripcion'  => $fechaIns25->toDateString(),
                    'estado_inscripcion' => 'Concluida',
                    'created_at'         => $fechaIns25,
                    'updated_at'         => Carbon::create(2025, 11, 28, 17, 0, 0),
                ], 'id_inscripcion');

                foreach ($par25['libros'] as $idxL => $idLib25) {
                    $notaEx = mt_rand(58, 96);
                    $notaOr = mt_rand(65, 98);
                    $notaPa = mt_rand(70, 100);
                    $notaFin = round(($notaEx * 0.8) + ($notaOr * 0.1) + ($notaPa * 0.1), 2);
                    $idInsLib25 = (int) DB::table('inscripcion_libro')->insertGetId([
                        'id_inscripcion'     => $idIns25,
                        'id_libro'           => $idLib25,
                        'fecha_inicio_libro' => $fechaIns25->copy()->addMonths($idxL * 2)->toDateString(),
                        'fecha_fin_libro'    => $fechaIns25->copy()->addMonths(($idxL * 2) + 2)->toDateString(),
                        'estado_libro'       => $notaFin >= 71 ? 'Aprobado' : 'Reprobado',
                        'created_at'         => $fechaIns25,
                        'updated_at'         => Carbon::create(2025, 11, 25, 16, 0, 0),
                    ], 'id_inscripcion_libro');

                    DB::table('evaluacion_libro')->updateOrInsert(
                        ['id_inscripcion_libro' => $idInsLib25],
                        [
                            'nota_examen_libro'        => $notaEx,
                            'nota_defensa_oral'        => $notaOr,
                            'nota_participacion_libro' => $notaPa,
                            'nota_final_libro'         => $notaFin,
                            'id_docente_calificador'   => $par25['docente'],
                            'fecha_evaluacion_libro'   => Carbon::create(2025, min(11, $mes25 + 1), 20)->toDateString(),
                            'created_at'               => $fechaIns25,
                            'updated_at'               => Carbon::create(2025, 11, 25, 16, 0, 0),
                        ]
                    );
                }

                $notaNivel25 = mt_rand(55, 95);
                DB::table('examen_nivel')->insert([
                    'id_inscripcion'         => $idIns25,
                    'nota_examen_nivel'      => $notaNivel25,
                    'id_docente_calificador' => $par25['docente'],
                    'fecha_examen_nivel'     => '2025-11-28',
                    'estado_examen_nivel'    => $notaNivel25 >= 71 ? 'Aprobado' : 'Reprobado',
                    'created_at'             => Carbon::create(2025, 11, 28, 16, 0, 0),
                    'updated_at'             => Carbon::create(2025, 11, 28, 16, 0, 0),
                ]);

                foreach (['2025-03-10', '2025-06-16', '2025-09-15'] as $fIdx => $fAsis25) {
                    $estadoAsis25 = ($i % 9 === 0 && $fIdx === 1) ? 'Falta' : (($i % 7 === 0 && $fIdx === 2) ? 'Atraso' : 'Presente');
                    DB::table('asistencia')->updateOrInsert(
                        ['id_inscripcion' => $idIns25, 'fecha_asistencia' => $fAsis25],
                        [
                            'id_paralelo'       => $par25['id_paralelo'],
                            'id_estudiante'     => $idEst25,
                            'id_docente'        => $par25['docente'],
                            'estado_asistencia' => $estadoAsis25,
                            'observacion'       => $estadoAsis25 === 'Presente' ? 'Asistencia regular 2025' : 'Registro histórico 2025',
                            'created_at'        => Carbon::parse($fAsis25),
                            'updated_at'        => Carbon::parse($fAsis25),
                        ]
                    );
                }

                if ($esMilitar25) {
                    DB::table('pago')->insert([
                        'numero_recibo'    => sprintf('REC-2025-%06d', $reciboSeq++),
                        'id_estudiante'    => $idEst25,
                        'id_tipo_pago'     => $idPagoBeca,
                        'id_inscripcion'   => $idIns25,
                        'id_gestion'       => $idGestion2025,
                        'id_caja'          => $idCaja1,
                        'monto_pago'       => 0.00,
                        'metodo_pago'      => 'Beca Institucional',
                        'estado_pago'      => 'EXENTO_BECA',
                        'observacion_pago' => 'Beca Militar 100% Exenta (Gestión 2025)',
                        'fecha_pago'       => $fechaIns25,
                        'created_at'       => $fechaIns25,
                        'updated_at'       => $fechaIns25,
                    ]);
                } else {
                    DB::table('pago')->insert([
                        'numero_recibo'    => sprintf('REC-2025-%06d', $reciboSeq++),
                        'id_estudiante'    => $idEst25,
                        'id_tipo_pago'     => $idPagoMatricula,
                        'id_inscripcion'   => $idIns25,
                        'id_gestion'       => $idGestion2025,
                        'id_caja'          => $idCaja2,
                        'monto_pago'       => 260.00,
                        'metodo_pago'      => ($i % 2 === 0) ? 'Efectivo' : 'QR / Transferencia',
                        'estado_pago'      => 'PAGADO',
                        'observacion_pago' => 'Matrícula regular gestión 2025',
                        'fecha_pago'       => $fechaIns25,
                        'created_at'       => $fechaIns25,
                        'updated_at'       => $fechaIns25,
                    ]);
                }
            }
        }

        // 12. Estudiantes, Inscripciones, Evaluaciones y Pagos Gestión 2026 (idempotente)
        $totalEstudiantesObjetivo = 450;
        $totalMilitares = 280;
        $totalCiviles = 170;

        $estudiantes2026Count = (int) DB::table('estudiante')->where('codigo_eie', 'like', 'EIE-2026-%')->count();

        if ($estudiantes2026Count < $totalEstudiantesObjetivo) {
            for ($i = 1; $i <= $totalEstudiantesObjetivo; $i++) {
                $codigoEie = sprintf('EIE-2026-%05d', $i);
                $yaEst = DB::table('estudiante')->where('codigo_eie', $codigoEie)->first();
                if ($yaEst) {
                    continue;
                }

                $esMilitar = ($i <= $totalMilitares);
                $tipoEstudiante = $esMilitar ? 'Militar' : 'Civil';

                $esVaron = (mt_rand(1, 10) <= 7);
                $nombre = $esVaron ? $nombresVarones[$i % count($nombresVarones)] : $nombresMujeres[$i % count($nombresMujeres)];
                $apellidoP = $apellidosBolivianos[$i % count($apellidosBolivianos)];
                $apellidoM = $apellidosBolivianos[($i * 7) % count($apellidosBolivianos)];
                $apellidoCompleto = "{$apellidoP} {$apellidoM}";

                $depto = $departamentos[$i % count($departamentos)];
                $ciNumero = 3000000 + ($i * 1013);
                $ciEstudiante = "{$ciNumero} {$depto}";

                $anioNac = $esMilitar ? mt_rand(1985, 2004) : mt_rand(1992, 2006);
                $fechaNac = sprintf('%04d-%02d-%02d', $anioNac, mt_rand(1, 12), mt_rand(1, 28));
                $telefono = '+591 ' . (($i % 2 === 0) ? '7' : '6') . str_pad((string) (1000000 + $i * 773), 7, '0', STR_PAD_LEFT);

                $nomSlug = strtolower(substr(str_replace(' ', '', $nombre), 0, 1));
                $apeSlug = strtolower(str_replace([' ', 'ñ', 'á', 'é', 'í', 'ó', 'ú'], ['', 'n', 'a', 'e', 'i', 'o', 'u'], $apellidoP));
                $email = $esMilitar ? "{$nomSlug}.{$apeSlug}{$i}@ejercito.mil.bo" : "{$nomSlug}.{$apeSlug}{$i}@gmail.com";
                $direccion = $esMilitar ? $unidadesMilitares[$i % count($unidadesMilitares)] : $direccionesCiviles[$i % count($direccionesCiviles)];

                $idEst = (int) DB::table('estudiante')->insertGetId([
                    'codigo_eie'                  => $codigoEie,
                    'ci_estudiante'               => $ciEstudiante,
                    'nombre_estudiante'           => $nombre,
                    'apellido_estudiante'         => $apellidoCompleto,
                    'fecha_nacimiento_estudiante' => $fechaNac,
                    'telefono_estudiante'         => $telefono,
                    'email_estudiante'            => $email,
                    'direccion_estudiante'        => $direccion,
                    'tipo_estudiante'             => $tipoEstudiante,
                    'created_at'                  => Carbon::now()->subDays(mt_rand(10, 60)),
                    'updated_at'                  => $now,
                ], 'id_estudiante');

                if ($esMilitar) {
                    $matricula = sprintf('EIE-MIL-2026-%04d', $i);
                    DB::table('estudiante_militar')->updateOrInsert(
                        ['id_estudiante' => $idEst],
                        [
                            'grado_militar'         => $gradosMilitares[$i % count($gradosMilitares)],
                            'unidad_militar'        => $unidadesMilitares[$i % count($unidadesMilitares)],
                            'id_militar_estudiante' => $matricula,
                            'created_at'            => $now,
                            'updated_at'            => $now,
                        ]
                    );
                }

                $paraleloElegido = $paralelosList[($i - 1) % count($paralelosList)];
                $mesIns26 = (($i - 1) % 12) + 1;
                $diaIns26 = (($i - 1) % 26) + 1;
                $fechaIns26 = Carbon::create(2026, $mesIns26, $diaIns26, 9, 0, 0);
                $idIns = (int) DB::table('inscripcion')->insertGetId([
                    'id_estudiante'      => $idEst,
                    'id_paralelo'        => $paraleloElegido['id_paralelo'],
                    'fecha_inscripcion'  => $fechaIns26->toDateString(),
                    'estado_inscripcion' => 'Activa',
                    'created_at'         => $fechaIns26,
                    'updated_at'         => $now,
                ], 'id_inscripcion');

                if (!empty($paraleloElegido['libros'])) {
                    // Para los primeros 60 estudiantes de 2026 generamos trayectoria completa de múltiples libros (para H3)
                    $librosParaEvaluar = ($i <= 60)
                        ? DB::table('libro')->orderBy('id_libro')->limit(4)->pluck('id_libro')->all()
                        : [$paraleloElegido['libros'][0]];

                    foreach ($librosParaEvaluar as $lIdx => $idLibroEvaluar) {
                        $idInsLib = (int) DB::table('inscripcion_libro')->insertGetId([
                            'id_inscripcion'     => $idIns,
                            'id_libro'           => $idLibroEvaluar,
                            'fecha_inicio_libro' => $fechaIns26->copy()->addDays($lIdx * 12)->toDateString(),
                            'fecha_fin_libro'    => ($lIdx < count($librosParaEvaluar) - 1 || $i % 3 === 0) ? $fechaIns26->copy()->addDays(($lIdx + 1) * 12)->toDateString() : null,
                            'estado_libro'       => ($lIdx < count($librosParaEvaluar) - 1 || $i % 3 === 0) ? 'Aprobado' : 'En curso',
                            'created_at'         => $now,
                            'updated_at'         => $now,
                        ], 'id_inscripcion_libro');

                        if ($i <= 20) {
                            // Trayectorias descendentes reales para detección temprana de riesgo H3
                            $baseDesc = [80, 75, 69, 62];
                            $notaExamen = $baseDesc[$lIdx % count($baseDesc)] - ($i % 5);
                        } else {
                            $notaExamen = mt_rand(65, 98);
                        }
                        $notaOral   = mt_rand(70, 100);
                        $notaPart   = mt_rand(75, 100);
                        $notaFinal  = round(($notaExamen * 0.8) + ($notaOral * 0.1) + ($notaPart * 0.1), 2);

                        DB::table('evaluacion_libro')->updateOrInsert(
                            ['id_inscripcion_libro' => $idInsLib],
                            [
                                'nota_examen_libro'        => $notaExamen,
                                'nota_defensa_oral'        => $notaOral,
                                'nota_participacion_libro' => $notaPart,
                                'nota_final_libro'         => $notaFinal,
                                'id_docente_calificador'   => $paraleloElegido['docente'],
                                'fecha_evaluacion_libro'   => Carbon::now()->subDays(max(1, 25 - ($lIdx * 5)))->toDateString(),
                                'created_at'               => $now,
                                'updated_at'               => $now,
                            ]
                        );
                    }
                }

                // Asistencia reciente en Gestión 2026
                foreach ([Carbon::today()->toDateString(), Carbon::yesterday()->toDateString()] as $aIdx => $fAsis26) {
                    $estadoAsis26 = ($i % 11 === 0 && $aIdx === 0) ? 'Falta' : (($i % 8 === 0 && $aIdx === 1) ? 'Atraso' : 'Presente');
                    DB::table('asistencia')->updateOrInsert(
                        ['id_inscripcion' => $idIns, 'fecha_asistencia' => $fAsis26],
                        [
                            'id_paralelo'       => $paraleloElegido['id_paralelo'],
                            'id_estudiante'     => $idEst,
                            'id_docente'        => $paraleloElegido['docente'],
                            'estado_asistencia' => $estadoAsis26,
                            'observacion'       => $estadoAsis26 === 'Presente' ? 'Asistencia regular' : 'Justificación pendiente',
                            'created_at'        => $now,
                            'updated_at'        => $now,
                        ]
                    );
                }

                if ($esMilitar) {
                    DB::table('pago')->insert([
                        'numero_recibo'    => sprintf('REC-2026-%06d', $reciboSeq++),
                        'id_estudiante'    => $idEst,
                        'id_tipo_pago'     => $idPagoBeca,
                        'id_inscripcion'   => $idIns,
                        'id_gestion'       => $idGestion2026,
                        'id_caja'          => $idCaja1,
                        'monto_pago'       => 0.00,
                        'metodo_pago'      => 'Beca Institucional',
                        'estado_pago'      => 'EXENTO_BECA',
                        'observacion_pago' => 'Beca Militar 100% Exenta',
                        'fecha_pago'       => Carbon::now()->subDays(mt_rand(5, 30)),
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ]);
                } else {
                    $cajaCivil = ($i % 2 === 0) ? $idCaja2 : $idCaja3;
                    DB::table('pago')->insert([
                        'numero_recibo'    => sprintf('REC-2026-%06d', $reciboSeq++),
                        'id_estudiante'    => $idEst,
                        'id_tipo_pago'     => $idPagoMatricula,
                        'id_inscripcion'   => $idIns,
                        'id_gestion'       => $idGestion2026,
                        'id_caja'          => $cajaCivil,
                        'monto_pago'       => 280.00,
                        'metodo_pago'      => ($i % 3 === 0) ? 'QR / Transferencia' : 'Efectivo',
                        'estado_pago'      => 'PAGADO',
                        'observacion_pago' => 'Matrícula regular gestión 2026',
                        'fecha_pago'       => Carbon::now()->subDays(mt_rand(5, 30)),
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ]);

                    if ($i % 3 === 0) {
                        DB::table('pago')->insert([
                            'numero_recibo'    => sprintf('REC-2026-%06d', $reciboSeq++),
                            'id_estudiante'    => $idEst,
                            'id_tipo_pago'     => $idPagoLibro,
                            'id_inscripcion'   => $idIns,
                            'id_gestion'       => $idGestion2026,
                            'id_caja'          => $idCaja3,
                            'monto_pago'       => 150.00,
                            'metodo_pago'      => 'Efectivo',
                            'estado_pago'      => 'PAGADO',
                            'observacion_pago' => 'Adquisición de texto oficial en ventanilla',
                            'fecha_pago'       => Carbon::now()->subDays(mt_rand(2, 20)),
                            'created_at'       => $now,
                            'updated_at'       => $now,
                        ]);
                    }
                }
            }
        }

        // Asegurar que ningún pago existente quede con columnas operativas en NULL
        $pagosIncompletos = DB::table('pago')
            ->whereNull('numero_recibo')
            ->orWhereNull('metodo_pago')
            ->orWhereNull('estado_pago')
            ->orWhereNull('observacion_pago')
            ->get(['id_pago', 'monto_pago', 'fecha_pago', 'numero_recibo', 'metodo_pago', 'estado_pago', 'observacion_pago']);
        foreach ($pagosIncompletos as $p) {
            $esBeca = ((float) $p->monto_pago) <= 0.0;
            DB::table('pago')->where('id_pago', $p->id_pago)->update([
                'numero_recibo'    => $p->numero_recibo ?: sprintf('REC-2026-%06d', (int) $p->id_pago),
                'metodo_pago'      => $p->metodo_pago ?: ($esBeca ? 'Beca Institucional' : 'Efectivo'),
                'estado_pago'      => $p->estado_pago ?: ($esBeca ? 'EXENTO_BECA' : 'PAGADO'),
                'observacion_pago' => trim((string) ($p->observacion_pago ?? '')) !== ''
                    ? $p->observacion_pago
                    : ($esBeca ? 'Beca Militar 100% Exenta' : 'Pago regular registrado en ventanilla'),
            ]);
        }

        // 13. Fichas de atención (idempotente)
        $allEstIds = DB::table('estudiante')->orderBy('id_estudiante')->pluck('id_estudiante')->all();
        if (!empty($allEstIds) && DB::table('ficha_atencion')->count() < 450) {
            $horaBase = Carbon::today()->setHour(8)->setMinute(0)->setSecond(0);
            $existentesFichas = (int) DB::table('ficha_atencion')->count();

            for ($f = $existentesFichas + 1; $f <= 440; $f++) {
                $esHoy = ($f >= 400);
                $fechaFicha = $esHoy
                    ? $horaBase->copy()->addMinutes(($f - 400) * 8)
                    : Carbon::now()->subDays(mt_rand(1, 40))->setHour(mt_rand(8, 16))->setMinute(mt_rand(0, 59));

                $esperaMin = mt_rand(3, 15);
                $servicioMin = mt_rand(4, 18);
                $idEstRandom = $allEstIds[($f - 1) % count($allEstIds)];
                $idCajaRandom = $cajas[$f % count($cajas)];

                DB::table('ficha_atencion')->insert([
                    'id_caja'                    => $idCajaRandom,
                    'id_estudiante'              => $idEstRandom,
                    'numero_ficha'               => 100 + $f,
                    'hora_llegada_ficha'         => $fechaFicha,
                    'hora_inicio_atencion_ficha' => $fechaFicha->copy()->addMinutes($esperaMin),
                    'hora_fin_atencion_ficha'    => $fechaFicha->copy()->addMinutes($esperaMin + $servicioMin),
                    'estado_ficha'               => 'Atendida',
                    'created_at'                 => $fechaFicha,
                    'updated_at'                 => $fechaFicha->copy()->addMinutes($esperaMin + $servicioMin),
                ]);
            }

            for ($f = max(441, $existentesFichas + 1); $f <= 450; $f++) {
                $llegada = Carbon::now()->subMinutes((451 - $f) * 4);
                $idEstRandom = $allEstIds[($f - 1) % count($allEstIds)];

                DB::table('ficha_atencion')->insert([
                    'id_caja'                    => $idCaja1,
                    'id_estudiante'              => $idEstRandom,
                    'numero_ficha'               => 100 + $f,
                    'hora_llegada_ficha'         => $llegada,
                    'hora_inicio_atencion_ficha' => null,
                    'hora_fin_atencion_ficha'    => null,
                    'estado_ficha'               => 'En espera',
                    'created_at'                 => $llegada,
                    'updated_at'                 => $llegada,
                ]);
            }
        }

        // 14. Movimientos de almacén (idempotente)
        if (!empty($almacenLibroIds) && !empty($paralelosList) && DB::table('movimiento_almacen')->count() < 450) {
            $motivosEntrada = [
                'Adquisición oficial según Orden de Compra CEDMIL',
                'Reabastecimiento trimestral Editorial Militar EIE',
                'Donación bibliográfica Cooperación Militar Internacional',
                'Recepción de lote de reposición ROP',
            ];
            $motivosSalida = [
                'Dotación reglamentaria a estudiante militar becado',
                'Venta directa en ventanilla a estudiante civil',
                'Entrega curricular a docente para material de aula',
                'Despacho de textos para inicio de módulo académico',
            ];
            $existentesMov = (int) DB::table('movimiento_almacen')->count();
            for ($m = $existentesMov + 1; $m <= 450; $m++) {
                $esEntrada = ($m % 4 === 0);
                $idAlmElegido = $almacenLibroIds[$m % count($almacenLibroIds)];
                $idParaleloElegido = $paralelosList[$m % count($paralelosList)]['id_paralelo'];
                $fechaMov = Carbon::now()->subDays(mt_rand(1, 45))->setHour(mt_rand(8, 17))->setMinute(mt_rand(0, 59));

                DB::table('movimiento_almacen')->insert([
                    'id_almacen_libro'    => $idAlmElegido,
                    'id_paralelo'         => $esEntrada ? null : $idParaleloElegido,
                    'tipo_movimiento'     => $esEntrada ? 'Entrada' : 'Salida',
                    'cantidad_movimiento' => $esEntrada ? mt_rand(20, 60) : mt_rand(1, 5),
                    'fecha_movimiento'    => $fechaMov,
                    'motivo_movimiento'   => $esEntrada ? $motivosEntrada[$m % count($motivosEntrada)] : $motivosSalida[$m % count($motivosSalida)],
                    'created_at'          => $fechaMov,
                    'updated_at'          => $fechaMov,
                ]);
            }
        }

        // 15. Usuarios base con roles canónicos estandarizados (idempotente)
        $passwordHash = Hash::make('Password123!');
        $primerEstudianteId = DB::table('estudiante')
            ->where('codigo_eie', 'like', 'EIE-2026-%')
            ->orderBy('id_estudiante')
            ->value('id_estudiante')
            ?? DB::table('estudiante')->orderBy('id_estudiante')->value('id_estudiante');

        $usuariosBase = [
            [
                'nombre_usuario' => 'Cnl. DAEN. Roberto Méndez Silva',
                'email_usuario'  => 'admin.mendez@ejercito.mil.bo',
                'rol_usuario'    => 'ADMIN',
                'id_docente'     => null,
                'id_estudiante'  => null,
            ],
            [
                'nombre_usuario' => 'Tcnl. DEM. Hugo Banzer Rivera',
                'email_usuario'  => 'jef.banzer@ejercito.mil.bo',
                'rol_usuario'    => 'JEFE_ACADEMICO',
                'id_docente'     => null,
                'id_estudiante'  => null,
            ],
            [
                'nombre_usuario' => 'Cap. Fernando Ríos Torrico',
                'email_usuario'  => 'doc.rios@ejercito.mil.bo',
                'rol_usuario'    => 'DOCENTE',
                'id_docente'     => $docenteIds[0] ?? null,
                'id_estudiante'  => null,
            ],
            [
                'nombre_usuario' => 'Sgto. 1ro. Patricia Morales Guzmán',
                'email_usuario'  => 'sec.morales@ejercito.mil.bo',
                'rol_usuario'    => 'SECRETARIA',
                'id_docente'     => null,
                'id_estudiante'  => null,
            ],
            [
                'nombre_usuario' => 'Sof. My. David Choquehuanca',
                'email_usuario'  => 'caj.choquehuanca@ejercito.mil.bo',
                'rol_usuario'    => 'CAJERO',
                'id_docente'     => null,
                'id_estudiante'  => null,
            ],
            [
                'nombre_usuario' => 'Sgto. 2do. Marcelo Justiniano',
                'email_usuario'  => 'alm.justiniano@ejercito.mil.bo',
                'rol_usuario'    => 'ALMACENERO',
                'id_docente'     => null,
                'id_estudiante'  => null,
            ],
            [
                'nombre_usuario' => 'Cad. Carlos Fernando Mamani',
                'email_usuario'  => 'est.mamani@ejercito.mil.bo',
                'rol_usuario'    => 'ESTUDIANTE',
                'id_docente'     => null,
                'id_estudiante'  => $primerEstudianteId,
            ],
        ];

        foreach ($usuariosBase as $u) {
            DB::table('usuario')->updateOrInsert(
                ['email_usuario' => $u['email_usuario']],
                [
                    'nombre_usuario'        => $u['nombre_usuario'],
                    'password_usuario'      => $passwordHash,
                    'rol_usuario'           => $u['rol_usuario'],
                    'id_docente'            => $u['id_docente'],
                    'id_estudiante'         => $u['id_estudiante'],
                    'estado_usuario'        => 'Activo',
                    'ultimo_acceso_usuario' => $now,
                    'updated_at'            => $now,
                    'created_at'            => $now,
                ]
            );
        }

        // Normalizar roles heredados en la tabla usuario si existieran
        $todosUsuarios = DB::table('usuario')->select(['id_usuario', 'rol_usuario'])->get();
        foreach ($todosUsuarios as $uRow) {
            $clean = strtoupper(str_replace(['_', ' ', '-'], '', trim((string) $uRow->rol_usuario)));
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
            if ($uRow->rol_usuario !== $norm) {
                DB::table('usuario')->where('id_usuario', $uRow->id_usuario)->update(['rol_usuario' => $norm]);
            }
        }

        $idUserAdmin = (int) DB::table('usuario')->where('email_usuario', 'admin.mendez@ejercito.mil.bo')->value('id_usuario');

        if (!DB::table('log_auditoria')->where('accion_log', 'SEED_COMPLETE_450_5FN')->exists()) {
            DB::table('log_auditoria')->insert([
                'id_usuario'           => $idUserAdmin,
                'accion_log'           => 'SEED_COMPLETE_450_5FN',
                'tabla_afectada_log'   => 'sistema',
                'registro_id_log'      => null,
                'datos_anteriores_log' => null,
                'datos_nuevos_log'     => json_encode([
                    'version'           => '2.5.0',
                    'gestion'           => 2026,
                    'total_estudiantes' => $totalEstudiantesObjetivo,
                    'militares'         => $totalMilitares,
                    'civiles'           => $totalCiviles,
                    'paralelos'         => count($paralelosList),
                    'docentes'          => count($docenteIds),
                    'normalizacion'     => '5FN',
                ]),
                'modulo_log'           => 'sistema',
                'nivel_log'            => 'INFO',
                'ip_origen_log'        => '127.0.0.1',
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
        }

        $this->call(PersonalAdministrativoSeeder::class);
    }
}
