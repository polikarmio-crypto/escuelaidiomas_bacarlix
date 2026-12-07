<?php

namespace Database\Seeders;

use App\Models\PersonalAdministrativo;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PersonalAdministrativoSeeder extends Seeder
{
    private function normalizarRol(?string $rol): ?string
    {
        $clean = strtoupper(str_replace(['_', ' ', '-'], '', trim((string) $rol)));
        return match ($clean) {
            'ADMIN', 'ADMINISTRADOR' => 'administrador',
            'JEFEACADEMICO'          => 'jefe_academico',
            'CAJERO'                 => 'cajero',
            'ALMACENERO'             => 'almacenero',
            default                  => null,
        };
    }

    private function separarGradoYNombre(string $nombreCompleto): array
    {
        $gradosConocidos = [
            'Cnl. DAEN.', 'Tcnl. DEM.', 'Sof. My.', 'Sgto. 1ro.', 'Sgto. 2do.',
            'Cap. Adm.', 'Cap.', 'My.', 'Tte.', 'Subtte.', 'Lic.', 'Ing.', 'Prof.', 'Sr.', 'Sra.',
        ];

        $texto = trim($nombreCompleto);
        $grado = null;

        foreach ($gradosConocidos as $g) {
            if (stripos($texto, $g) === 0) {
                $grado = $g;
                $texto = trim(substr($texto, strlen($g)));
                break;
            }
        }

        $partes = preg_split('/\s+/', $texto) ?: [];
        if (count($partes) >= 3) {
            $apellidos = implode(' ', array_slice($partes, -2));
            $nombres   = implode(' ', array_slice($partes, 0, count($partes) - 2));
        } elseif (count($partes) === 2) {
            $nombres   = $partes[0];
            $apellidos = $partes[1];
        } else {
            $nombres   = $partes[0] ?? 'Personal';
            $apellidos = 'Institucional';
        }

        return [$grado, $nombres, $apellidos];
    }

    public function run(): void
    {
        $dupAdmin = Usuario::where('email_usuario', 'admin.mendez@idiomas.ejercito.mil.bo')->first();
        $origAdmin = Usuario::where('email_usuario', 'admin.mendez@ejercito.mil.bo')->first();
        if ($dupAdmin && $origAdmin) {
            PersonalAdministrativo::withTrashed()
                ->where('usuario_id', $dupAdmin->id_usuario)
                ->forceDelete();
            $dupAdmin->delete();
        }

        $areaPorEmail = [
            'admin.mendez@ejercito.mil.bo'     => 'Dirección General',
            'jef.banzer@ejercito.mil.bo'       => 'Jefatura Académica Sede Central',
            'caj.choquehuanca@ejercito.mil.bo' => 'Ventanilla Caja Central',
            'alm.justiniano@ejercito.mil.bo'   => 'Almacén Central de Textos',
        ];

        $ciPorEmail = [
            'admin.mendez@ejercito.mil.bo'     => '3490218',
            'jef.banzer@ejercito.mil.bo'       => '2948102',
            'caj.choquehuanca@ejercito.mil.bo' => '5920148',
            'alm.justiniano@ejercito.mil.bo'   => '6019284',
        ];

        $telPorEmail = [
            'admin.mendez@ejercito.mil.bo'     => '71540218',
            'jef.banzer@ejercito.mil.bo'       => '72018452',
            'caj.choquehuanca@ejercito.mil.bo' => '76540148',
            'alm.justiniano@ejercito.mil.bo'   => '78909284',
        ];

        $usuariosExistentes = Usuario::orderBy('id_usuario')->get();

        foreach ($usuariosExistentes as $u) {
            $rolNorm = $this->normalizarRol($u->rol_usuario);
            if ($rolNorm === null) {
                continue;
            }

            $emailLower = strtolower(trim($u->email_usuario));
            [$grado, $nombres, $apellidos] = $this->separarGradoYNombre($u->nombre_usuario);

            $existente = PersonalAdministrativo::withTrashed()
                ->where('usuario_id', $u->id_usuario)
                ->orWhereRaw('LOWER(email) = ?', [$emailLower])
                ->first();

            if ($existente) {
                if ($existente->trashed() && $u->estado_usuario === 'Activo') {
                    $existente->restore();
                }
                $existente->update([
                    'usuario_id' => $u->id_usuario,
                    'rol'        => $rolNorm,
                    'estado'     => $u->estado_usuario === 'Activo' ? 'activo' : 'baja',
                ]);
            } else {
                $ciDefault = $ciPorEmail[$emailLower] ?? (string) (3000000 + ($u->id_usuario * 137));
                while (PersonalAdministrativo::withTrashed()->where('ci', $ciDefault)->exists()) {
                    $ciDefault = (string) ((int) $ciDefault + 1);
                }
                $telDefault = $telPorEmail[$emailLower] ?? ('7' . str_pad((string) (100000 + $u->id_usuario * 73), 7, '0', STR_PAD_LEFT));
                $areaDefault = $areaPorEmail[$emailLower] ?? match ($rolNorm) {
                    'administrador'  => 'Dirección General',
                    'jefe_academico' => 'Jefatura Académica',
                    'cajero'         => 'Ventanilla Recaudaciones',
                    'almacenero'     => 'Almacén de Textos',
                };

                PersonalAdministrativo::create([
                    'usuario_id'    => $u->id_usuario,
                    'nombres'       => $nombres,
                    'apellidos'     => $apellidos,
                    'grado_cargo'   => $grado,
                    'ci'            => $ciDefault,
                    'telefono'      => $telDefault,
                    'email'         => $emailLower,
                    'rol'           => $rolNorm,
                    'area_asignada' => $areaDefault,
                    'estado'        => $u->estado_usuario === 'Activo' ? 'activo' : 'baja',
                ]);
            }
        }

        $passwordOperativo = Hash::make('password');

        $poolPorRol = [
            'jefe_academico' => [
                [
                    'nombres'       => 'Fernando',
                    'apellidos'     => 'Torrico Zeballos',
                    'grado_cargo'   => 'Tcnl. DEM.',
                    'ci'            => '4120985',
                    'telefono'      => '72018453',
                    'email'         => 'jefe.academico@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Jefatura Académica Sede La Paz',
                ],
                [
                    'nombres'       => 'Patricia',
                    'apellidos'     => 'Salazar Mendoza',
                    'grado_cargo'   => 'My.',
                    'ci'            => '4389124',
                    'telefono'      => '71928374',
                    'email'         => 'jefe.ingles@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Coordinación Inglés',
                ],
                [
                    'nombres'       => 'Ramiro',
                    'apellidos'     => 'Quispe Mamani',
                    'grado_cargo'   => 'Lic.',
                    'ci'            => '5129048',
                    'telefono'      => '67128394',
                    'email'         => 'jefe.originarios@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Coordinación Idiomas Originarios',
                ],
                [
                    'nombres'       => 'Claudia',
                    'apellidos'     => 'Vega Arancibia',
                    'grado_cargo'   => 'Cap.',
                    'ci'            => '5482910',
                    'telefono'      => '73829104',
                    'email'         => 'jefe.evaluacion@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Evaluación Curricular',
                ],
                [
                    'nombres'       => 'Álvaro',
                    'apellidos'     => 'Paredes Loayza',
                    'grado_cargo'   => 'Lic.',
                    'ci'            => '6192837',
                    'telefono'      => '68291034',
                    'email'         => 'jefe.frances@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Coordinación Francés y Alemán',
                ],
                [
                    'nombres'       => 'Mónica',
                    'apellidos'     => 'Calderón Bustillos',
                    'grado_cargo'   => 'My.',
                    'ci'            => '4892013',
                    'telefono'      => '71203948',
                    'email'         => 'jefe.planificacion@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Planificación Académica CEDMIL',
                ],
            ],
            'cajero' => [
                [
                    'nombres'       => 'Sofía',
                    'apellidos'     => 'Alarcón Quispe',
                    'grado_cargo'   => 'Cap. Adm.',
                    'ci'            => '5928371',
                    'telefono'      => '76543210',
                    'email'         => 'cajero1@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Ventanilla Caja 1',
                ],
                [
                    'nombres'       => 'Marco Antonio',
                    'apellidos'     => 'Vargas Condori',
                    'grado_cargo'   => 'Sgto. 1ro.',
                    'ci'            => '6712349',
                    'telefono'      => '77123456',
                    'email'         => 'cajero2@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Ventanilla Caja 2',
                ],
                [
                    'nombres'       => 'Andrea',
                    'apellidos'     => 'Flores Gutiérrez',
                    'grado_cargo'   => 'Lic.',
                    'ci'            => '6829104',
                    'telefono'      => '69128374',
                    'email'         => 'cajero3@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Recaudaciones Sede Central',
                ],
                [
                    'nombres'       => 'Jorge Luis',
                    'apellidos'     => 'Apaza Ticona',
                    'grado_cargo'   => 'Sgto. 2do.',
                    'ci'            => '7192045',
                    'telefono'      => '72910485',
                    'email'         => 'cajero4@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Caja Sopocachi',
                ],
                [
                    'nombres'       => 'Natalia',
                    'apellidos'     => 'Rojas Miranda',
                    'grado_cargo'   => 'Sr.',
                    'ci'            => '7482913',
                    'telefono'      => '65829103',
                    'email'         => 'cajero5@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Ventanilla Matrículas',
                ],
                [
                    'nombres'       => 'Diego',
                    'apellidos'     => 'Huanca Limachi',
                    'grado_cargo'   => 'Sgto. 1ro.',
                    'ci'            => '6938271',
                    'telefono'      => '74920183',
                    'email'         => 'cajero6@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Caja Turno Tarde',
                ],
            ],
            'almacenero' => [
                [
                    'nombres'       => 'Marcelo',
                    'apellidos'     => 'Justiniano Rojas',
                    'grado_cargo'   => 'Sgto. 2do.',
                    'ci'            => '6019285',
                    'telefono'      => '78901234',
                    'email'         => 'almacen1@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Almacén Central de Textos',
                ],
                [
                    'nombres'       => 'Valeria',
                    'apellidos'     => 'Choquehuanca Paz',
                    'grado_cargo'   => 'Lic.',
                    'ci'            => '7182930',
                    'telefono'      => '68123490',
                    'email'         => 'almacen2@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Depósito Material Didáctico',
                ],
                [
                    'nombres'       => 'Erick',
                    'apellidos'     => 'Nina Callisaya',
                    'grado_cargo'   => 'Sgto. 1ro.',
                    'ci'            => '7281940',
                    'telefono'      => '73910284',
                    'email'         => 'almacen3@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Almacén Sede La Paz',
                ],
                [
                    'nombres'       => 'Carmen',
                    'apellidos'     => 'Llanos Velasco',
                    'grado_cargo'   => 'Lic.',
                    'ci'            => '6591028',
                    'telefono'      => '67910283',
                    'email'         => 'almacen4@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Control de Stock y Kardex',
                ],
                [
                    'nombres'       => 'Brayan',
                    'apellidos'     => 'Condori Paco',
                    'grado_cargo'   => 'Sgto. 2do.',
                    'ci'            => '7819204',
                    'telefono'      => '75829104',
                    'email'         => 'almacen5@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Despacho de Textos',
                ],
                [
                    'nombres'       => 'Lucía',
                    'apellidos'     => 'Mendoza Tapia',
                    'grado_cargo'   => 'Sr.',
                    'ci'            => '7920183',
                    'telefono'      => '64829102',
                    'email'         => 'almacen6@idiomas.ejercito.mil.bo',
                    'area_asignada' => 'Depósito Auxiliar CEDMIL',
                ],
            ],
        ];

        foreach ($poolPorRol as $rol => $candidatos) {
            $rolUsuarioCanonico = match ($rol) {
                'administrador'  => 'ADMIN',
                'jefe_academico' => 'JEFE_ACADEMICO',
                'cajero'         => 'CAJERO',
                'almacenero'     => 'ALMACENERO',
                default          => strtoupper($rol),
            };

            $activosActuales = PersonalAdministrativo::where('rol', $rol)
                ->where('estado', 'activo')
                ->count();

            foreach ($candidatos as $item) {
                if ($activosActuales >= 6) {
                    break;
                }

                $emailLower = strtolower($item['email']);
                $nombreCompleto = trim(($item['grado_cargo'] ? $item['grado_cargo'] . ' ' : '') . $item['nombres'] . ' ' . $item['apellidos']);

                $usuario = Usuario::firstOrCreate(
                    ['email_usuario' => $emailLower],
                    [
                        'nombre_usuario'   => $nombreCompleto,
                        'password_usuario' => $passwordOperativo,
                        'rol_usuario'      => $rolUsuarioCanonico,
                        'estado_usuario'   => 'Activo',
                    ]
                );

                if ($usuario->rol_usuario !== $rolUsuarioCanonico) {
                    $usuario->update(['rol_usuario' => $rolUsuarioCanonico]);
                }

                $existente = PersonalAdministrativo::withTrashed()
                    ->whereRaw('LOWER(email) = ?', [$emailLower])
                    ->orWhere('ci', $item['ci'])
                    ->first();

                if ($existente) {
                    if ($existente->trashed()) {
                        $existente->restore();
                    }
                    $existente->update([
                        'usuario_id'    => $usuario->id_usuario,
                        'nombres'       => $item['nombres'],
                        'apellidos'     => $item['apellidos'],
                        'grado_cargo'   => $item['grado_cargo'],
                        'telefono'      => $item['telefono'],
                        'rol'           => $rol,
                        'area_asignada' => $item['area_asignada'],
                        'estado'        => 'activo',
                    ]);
                } else {
                    PersonalAdministrativo::create([
                        'usuario_id'    => $usuario->id_usuario,
                        'nombres'       => $item['nombres'],
                        'apellidos'     => $item['apellidos'],
                        'grado_cargo'   => $item['grado_cargo'],
                        'ci'            => $item['ci'],
                        'telefono'      => $item['telefono'],
                        'email'         => $emailLower,
                        'rol'           => $rol,
                        'area_asignada' => $item['area_asignada'],
                        'estado'        => 'activo',
                    ]);
                }

                $activosActuales++;
            }
        }
    }
}
