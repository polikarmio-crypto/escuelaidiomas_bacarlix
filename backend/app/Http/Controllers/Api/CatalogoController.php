<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Gestion;
use App\Models\Idioma;
use App\Models\TipoPrograma;
use App\Models\Modalidad;
use App\Models\Horario;
use App\Models\Aula;
use App\Models\TipoPago;
use App\Models\Caja;
use App\Services\AuditLogger;

class CatalogoController extends Controller
{

    public function index()
    {
        return response()->json([
            'gestiones'      => Gestion::select(['id_gestion', 'anio_gestion', 'estado_gestion'])->orderBy('anio_gestion', 'desc')->get(),
            'idiomas'        => Idioma::select(['id_idioma', 'nombre_idioma', 'codigo_idioma', 'estado_idioma'])->where('estado_idioma', 'Activo')->orderBy('nombre_idioma')->get(),
            'tipos_programa' => TipoPrograma::select(['id_tipo_programa', 'nombre_tipo_programa', 'estado_tipo_programa'])->where('estado_tipo_programa', 'Activo')->orderBy('nombre_tipo_programa')->get(),
            'modalidades'    => Modalidad::select(['id_modalidad', 'nombre_modalidad'])->orderBy('id_modalidad')->get(),
            'horarios'       => Horario::select(['id_horario', 'hora_inicio_horario', 'hora_fin_horario', 'estado_horario'])->where('estado_horario', 'Activo')->orderBy('hora_inicio_horario')->get(),
            'aulas'          => Aula::select(['id_aula', 'nombre_aula', 'capacidad_aula', 'estado_aula'])->where('estado_aula', 'Activo')->orderBy('nombre_aula')->get(),
            'tipos_pago'     => TipoPago::select(['id_tipo_pago', 'nombre_tipo_pago', 'estado_tipo_pago'])->where('estado_tipo_pago', 'Activo')->orderBy('nombre_tipo_pago')->get(),
            'cajas'          => Caja::select(['id_caja', 'nombre_caja', 'ubicacion_caja'])->orderBy('nombre_caja')->get(),
        ]);
    }

    public function gestiones()
    {
        return response()->json(Gestion::orderBy('anio_gestion', 'desc')->get());
    }

    public function storeGestion(Request $request)
    {
        $anioActual = (int) date('Y');
        $anioMaximo = $anioActual + 1;

        $validated = $request->validate([
            'anio_gestion'   => "required|integer|min:{$anioActual}|max:{$anioMaximo}",
            'estado_gestion' => 'required|in:Activa,Cerrada',
        ], [
            'anio_gestion.min' => "No se pueden aperturar gestiones de años pasados (mínimo {$anioActual}).",
            'anio_gestion.max' => "Solo se permite aperturar hasta 1 año adicional al actual (máximo {$anioMaximo}).",
        ]);

        if (Gestion::where('anio_gestion', $validated['anio_gestion'])->exists()) {
            return response()->json([
                'error' => "La gestión académica {$validated['anio_gestion']} ya se encuentra registrada en el sistema."
            ], 422);
        }

        $gestion = Gestion::create($validated);
        return response()->json([
            'message' => 'Gestión académica registrada exitosamente.',
            'data' => $gestion
        ], 201);
    }

    public function updateGestion(Request $request, $id)
    {
        $gestion = Gestion::findOrFail($id);
        $anioActual = (int) date('Y');
        $anioMaximo = $anioActual + 1;

        $validated = $request->validate([
            'anio_gestion'   => 'required|integer|min:2020|max:' . $anioMaximo . '|unique:gestion,anio_gestion,' . $id . ',id_gestion',
            'estado_gestion' => 'required|in:Activa,Cerrada',
        ], [
            'anio_gestion.max' => "El año de gestión no puede superar {$anioMaximo}.",
        ]);

        if ((int) $validated['anio_gestion'] !== (int) $gestion->anio_gestion && (int) $validated['anio_gestion'] < $anioActual) {
            return response()->json([
                'error' => "No se puede modificar una gestión hacia un año pasado ({$validated['anio_gestion']})."
            ], 422);
        }

        $gestion->update($validated);
        return response()->json(['message' => 'Gestión actualizada correctamente.', 'data' => $gestion]);
    }

    public function bajaLogicaGestion($id)
    {
        $gestion = Gestion::findOrFail($id);
        $nuevo = $gestion->estado_gestion === 'Activa' ? 'Cerrada' : 'Activa';
        $gestion->update(['estado_gestion' => $nuevo]);
        return response()->json([
            'message' => "Gestión marcada como {$nuevo}.",
            'data'    => $gestion,
        ]);
    }

    public function destroyGestion($id)
    {
        $gestion = Gestion::findOrFail($id);
        if ($gestion->estado_gestion === 'Activa') {
            return response()->json(['error' => 'Debe cerrar la gestión antes de eliminarla definitivamente.'], 422);
        }
        $gestion->delete();
        return response()->json(['message' => 'Gestión eliminada del catálogo.']);
    }

    public function idiomas()
    {
        return response()->json(Idioma::where('estado_idioma', 'Activo')->orderBy('nombre_idioma')->get());
    }

    public function storeIdioma(Request $request)
    {
        $validated = $request->validate([
            'nombre_idioma' => ['required', 'string', 'min:4', 'max:40', 'regex:/^[\p{L}\s]+$/u'],
            'codigo_idioma' => ['nullable', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z0-9\-]+$/'],
        ], [
            'nombre_idioma.min'   => 'El nombre del idioma debe tener entre 4 y 40 caracteres alfabéticos.',
            'nombre_idioma.max'   => 'El nombre del idioma no debe exceder 40 caracteres.',
            'nombre_idioma.regex' => 'El nombre del idioma solo admite letras y espacios (sin números ni símbolos).',
            'codigo_idioma.min'   => 'El código del idioma debe tener entre 2 y 10 caracteres.',
            'codigo_idioma.max'   => 'El código del idioma no debe exceder 10 caracteres.',
            'codigo_idioma.regex' => 'El código del idioma solo admite letras, números y guiones.',
        ]);

        $nombreTrim = preg_replace('/\s+/', ' ', trim($validated['nombre_idioma']));
        if (mb_strlen($nombreTrim) < 4) {
            return response()->json(['error' => 'El nombre del idioma debe tener al menos 4 letras.'], 422);
        }

        $codigo = !empty($validated['codigo_idioma']) ? strtoupper(trim($validated['codigo_idioma'])) : null;

        if (Idioma::withTrashed()->where('nombre_idioma', 'ilike', $nombreTrim)->exists()) {
            return response()->json([
                'error' => "El idioma '{$nombreTrim}' ya existe en el catálogo institucional (o se encuentra dado de baja en /logs)."
            ], 422);
        }
        if ($codigo && Idioma::withTrashed()->where('codigo_idioma', 'ilike', $codigo)->exists()) {
            return response()->json([
                'error' => "El código de idioma '{$codigo}' ya está asignado a otro idioma."
            ], 422);
        }

        $idioma = Idioma::create([
            'nombre_idioma' => $nombreTrim,
            'codigo_idioma' => $codigo,
            'estado_idioma' => 'Activo',
        ]);
        return response()->json([
            'message' => 'Idioma ofertado registrado con éxito.',
            'data' => $idioma
        ], 201);
    }

    public function updateIdioma(Request $request, $id)
    {
        $idioma = Idioma::findOrFail($id);
        $validated = $request->validate([
            'nombre_idioma' => ['required', 'string', 'min:4', 'max:40', 'regex:/^[\p{L}\s]+$/u'],
            'codigo_idioma' => ['nullable', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z0-9\-]+$/'],
        ], [
            'nombre_idioma.min'   => 'El nombre del idioma debe tener entre 4 y 40 caracteres alfabéticos.',
            'nombre_idioma.regex' => 'El nombre del idioma solo admite letras y espacios.',
            'codigo_idioma.min'   => 'El código del idioma debe tener entre 2 y 10 caracteres.',
            'codigo_idioma.max'   => 'El código del idioma no debe exceder 10 caracteres.',
        ]);

        $updateData = ['nombre_idioma' => preg_replace('/\s+/', ' ', trim($validated['nombre_idioma']))];
        if (array_key_exists('codigo_idioma', $validated)) {
            $updateData['codigo_idioma'] = $validated['codigo_idioma'] ? strtoupper(trim($validated['codigo_idioma'])) : null;
        }

        $idioma->update($updateData);
        return response()->json(['message' => 'Idioma actualizado.', 'data' => $idioma]);
    }

    public function bajaLogicaIdioma($id)
    {
        $idioma = Idioma::withTrashed()->findOrFail($id);
        if ($idioma->trashed() || ($idioma->estado_idioma ?? 'Activo') === 'Inactivo') {
            $idioma->restore();
            $idioma->update(['estado_idioma' => 'Activo']);
            $nuevo = 'Activo';
        } else {
            $idioma->update(['estado_idioma' => 'Inactivo']);
            $idioma->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'CATALOGO_BAJA_LOGICA', [
            'submodulo' => 'idiomas',
            'nombre' => $idioma->nombre_idioma,
            'nuevo_estado' => $nuevo,
        ], null, 'idioma', $idioma->id_idioma);

        return response()->json(['message' => "Idioma marcado como {$nuevo}.", 'data' => $idioma]);
    }

    public function destroyIdioma($id)
    {
        $idioma = Idioma::withTrashed()->findOrFail($id);
        $estado = $idioma->estado_idioma ?? 'Activo';
        if ($estado === 'Activo' && !$idioma->trashed()) {
            return response()->json(['error' => 'Debe dar de baja el idioma antes de eliminarlo.'], 422);
        }
        $idioma->forceDelete();
        return response()->json(['message' => 'Idioma eliminado del catálogo.']);
    }

    public function aulas()
    {
        return response()->json(Aula::where('estado_aula', 'Activo')->orderBy('nombre_aula')->get());
    }

    public function storeAula(Request $request)
    {
        $validated = $request->validate([
            'nombre_aula'    => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\p{L}\d\s\-\.]+$/u'],
            'capacidad_aula' => 'required|integer|min:5|max:100',
        ], [
            'nombre_aula.min' => 'El nombre del aula debe tener entre 3 y 80 caracteres.',
            'nombre_aula.max' => 'El nombre del aula no debe exceder 80 caracteres.',
        ]);

        $nombreAula = preg_replace('/\s+/', ' ', trim($validated['nombre_aula']));
        if (Aula::withTrashed()->where('nombre_aula', 'ilike', $nombreAula)->exists()) {
            return response()->json([
                'error' => "El aula '{$nombreAula}' ya está registrada (o se encuentra dada de baja en /logs)."
            ], 422);
        }

        $aula = Aula::create([
            'nombre_aula'    => $nombreAula,
            'capacidad_aula' => $validated['capacidad_aula'],
            'estado_aula'    => 'Activo',
        ]);
        return response()->json(['message' => 'Ambiente/Aula registrada exitosamente.', 'data' => $aula], 201);
    }

    public function updateAula(Request $request, $id)
    {
        $aula = Aula::findOrFail($id);
        $validated = $request->validate([
            'nombre_aula'    => ['required', 'string', 'min:3', 'max:80', 'regex:/^[\p{L}\d\s\-\.]+$/u'],
            'capacidad_aula' => 'required|integer|min:5|max:100',
        ]);

        $aula->update([
            'nombre_aula'    => preg_replace('/\s+/', ' ', trim($validated['nombre_aula'])),
            'capacidad_aula' => $validated['capacidad_aula']
        ]);
        return response()->json(['message' => 'Aula actualizada.', 'data' => $aula]);
    }

    public function bajaLogicaAula($id)
    {
        $aula = Aula::withTrashed()->findOrFail($id);
        if ($aula->trashed() || ($aula->estado_aula ?? 'Activo') === 'Inactivo') {
            $aula->restore();
            $aula->update(['estado_aula' => 'Activo']);
            $nuevo = 'Activo';
        } else {
            $aula->update(['estado_aula' => 'Inactivo']);
            $aula->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'CATALOGO_BAJA_LOGICA', [
            'submodulo' => 'aulas',
            'nombre' => $aula->nombre_aula,
            'nuevo_estado' => $nuevo,
        ], null, 'aula', $aula->id_aula);

        return response()->json(['message' => "Aula marcada como {$nuevo}.", 'data' => $aula]);
    }

    public function destroyAula($id)
    {
        $aula = Aula::withTrashed()->findOrFail($id);
        $estado = $aula->estado_aula ?? 'Activo';
        if ($estado === 'Activo' && !$aula->trashed()) {
            return response()->json(['error' => 'Debe dar de baja el aula antes de eliminarla.'], 422);
        }
        $aula->forceDelete();
        return response()->json(['message' => 'Aula eliminada del catálogo.']);
    }

    public function horarios()
    {
        return response()->json(Horario::where('estado_horario', 'Activo')->orderBy('hora_inicio_horario')->get());
    }

    public function storeHorario(Request $request)
    {
        $validated = $request->validate([
            'hora_inicio_horario' => 'required|date_format:H:i',
            'hora_fin_horario'    => 'required|date_format:H:i|after:hora_inicio_horario',
        ]);

        $existe = Horario::where('hora_inicio_horario', $validated['hora_inicio_horario'])
            ->where('hora_fin_horario', $validated['hora_fin_horario'])
            ->exists();

        if ($existe) {
            return response()->json(['error' => 'La franja horaria especificada ya existe.'], 422);
        }

        $horario = Horario::create([
            ...$validated,
            'estado_horario' => 'Activo',
        ]);
        return response()->json(['message' => 'Horario registrado exitosamente.', 'data' => $horario], 201);
    }

    public function updateHorario(Request $request, $id)
    {
        $horario = Horario::findOrFail($id);
        $validated = $request->validate([
            'hora_inicio_horario' => 'required|date_format:H:i',
            'hora_fin_horario'    => 'required|date_format:H:i|after:hora_inicio_horario',
        ]);

        $horario->update($validated);
        return response()->json(['message' => 'Horario actualizado.', 'data' => $horario]);
    }

    public function bajaLogicaHorario($id)
    {
        $horario = Horario::withTrashed()->findOrFail($id);
        if ($horario->trashed() || ($horario->estado_horario ?? 'Activo') === 'Inactivo') {
            $horario->restore();
            $horario->update(['estado_horario' => 'Activo']);
            $nuevo = 'Activo';
        } else {
            $horario->update(['estado_horario' => 'Inactivo']);
            $horario->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'CATALOGO_BAJA_LOGICA', [
            'submodulo' => 'horarios',
            'nombre' => "{$horario->hora_inicio_horario} - {$horario->hora_fin_horario}",
            'nuevo_estado' => $nuevo,
        ], null, 'horario', $horario->id_horario);

        return response()->json(['message' => "Horario marcado como {$nuevo}.", 'data' => $horario]);
    }

    public function destroyHorario($id)
    {
        $horario = Horario::withTrashed()->findOrFail($id);
        $estado = $horario->estado_horario ?? 'Activo';
        if ($estado === 'Activo' && !$horario->trashed()) {
            return response()->json(['error' => 'Debe dar de baja el horario antes de eliminarlo.'], 422);
        }
        $horario->forceDelete();
        return response()->json(['message' => 'Horario eliminado.']);
    }

    public function tiposPrograma()
    {
        return response()->json(TipoPrograma::where('estado_tipo_programa', 'Activo')->orderBy('nombre_tipo_programa')->get());
    }

    public function storeTipoPrograma(Request $request)
    {
        $validated = $request->validate([
            'nombre_tipo_programa' => ['required', 'string', 'min:4', 'max:80', 'regex:/^[\p{L}\s]+$/u'],
        ], [
            'nombre_tipo_programa.min' => 'El tipo de programa debe tener entre 4 y 80 caracteres.',
            'nombre_tipo_programa.regex' => 'El tipo de programa solo admite letras y espacios.',
        ]);
        $nombre = preg_replace('/\s+/', ' ', trim($validated['nombre_tipo_programa']));
        if (TipoPrograma::withTrashed()->where('nombre_tipo_programa', 'ilike', $nombre)->exists()) {
            return response()->json(['error' => 'El tipo de programa ya existe (o está dado de baja en /logs).'], 422);
        }
        $item = TipoPrograma::create([
            'nombre_tipo_programa' => $nombre,
            'estado_tipo_programa' => 'Activo',
        ]);
        return response()->json(['message' => 'Tipo de programa registrado.', 'data' => $item], 201);
    }

    public function updateTipoPrograma(Request $request, $id)
    {
        $item = TipoPrograma::findOrFail($id);
        $validated = $request->validate([
            'nombre_tipo_programa' => ['required', 'string', 'min:4', 'max:80', 'regex:/^[\p{L}\s]+$/u'],
        ]);
        $item->update(['nombre_tipo_programa' => preg_replace('/\s+/', ' ', trim($validated['nombre_tipo_programa']))]);
        return response()->json(['message' => 'Tipo de programa actualizado.', 'data' => $item]);
    }

    public function bajaLogicaTipoPrograma($id)
    {
        $item = TipoPrograma::withTrashed()->findOrFail($id);
        if ($item->trashed() || ($item->estado_tipo_programa ?? 'Activo') === 'Inactivo') {
            $item->restore();
            $item->update(['estado_tipo_programa' => 'Activo']);
            $nuevo = 'Activo';
        } else {
            $item->update(['estado_tipo_programa' => 'Inactivo']);
            $item->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'CATALOGO_BAJA_LOGICA', [
            'submodulo' => 'tipos-programa',
            'nombre' => $item->nombre_tipo_programa,
            'nuevo_estado' => $nuevo,
        ], null, 'tipo_programa', $item->id_tipo_programa);

        return response()->json(['message' => "Tipo de programa marcado como {$nuevo}.", 'data' => $item]);
    }

    public function modalidades()
    {
        return response()->json(Modalidad::select(['id_modalidad', 'nombre_modalidad'])->orderBy('id_modalidad')->get());
    }

    public function storeModalidad(Request $request)
    {
        $validated = $request->validate(['nombre_modalidad' => 'required|string|min:3|max:20|regex:/^[\p{L}\s]+$/u']);
        $nombre = trim($validated['nombre_modalidad']);
        if (mb_strlen($nombre) < 3) {
            return response()->json(['error' => 'La modalidad debe tener al menos 3 caracteres.'], 422);
        }
        if (Modalidad::where('nombre_modalidad', 'ilike', $nombre)->exists()) {
            return response()->json(['error' => 'La modalidad ya existe.'], 422);
        }
        $item = Modalidad::create(['nombre_modalidad' => $nombre]);
        return response()->json(['message' => 'Modalidad registrada.', 'data' => $item], 201);
    }

    public function tiposPago()
    {
        return response()->json(TipoPago::where('estado_tipo_pago', 'Activo')->orderBy('nombre_tipo_pago')->get());
    }

    public function storeTipoPago(Request $request)
    {
        $validated = $request->validate([
            'nombre_tipo_pago' => ['required', 'string', 'min:4', 'max:80', 'regex:/^[\p{L}\d\s\-\/\.]+$/u'],
        ], [
            'nombre_tipo_pago.min' => 'El concepto de pago debe tener entre 4 y 80 caracteres.',
        ]);
        $nombre = preg_replace('/\s+/', ' ', trim($validated['nombre_tipo_pago']));
        if (TipoPago::withTrashed()->where('nombre_tipo_pago', 'ilike', $nombre)->exists()) {
            return response()->json(['error' => 'El concepto/tipo de pago ya existe (o está dado de baja en /logs).'], 422);
        }
        $item = TipoPago::create([
            'nombre_tipo_pago' => $nombre,
            'estado_tipo_pago' => 'Activo',
        ]);
        return response()->json(['message' => 'Tipo de pago registrado con éxito.', 'data' => $item], 201);
    }

    public function updateTipoPago(Request $request, $id)
    {
        $item = TipoPago::findOrFail($id);
        $validated = $request->validate([
            'nombre_tipo_pago' => ['required', 'string', 'min:4', 'max:80', 'regex:/^[\p{L}\d\s\-\/\.]+$/u'],
        ]);
        $item->update(['nombre_tipo_pago' => preg_replace('/\s+/', ' ', trim($validated['nombre_tipo_pago']))]);
        return response()->json(['message' => 'Tipo de pago actualizado.', 'data' => $item]);
    }

    public function bajaLogicaTipoPago($id)
    {
        $item = TipoPago::withTrashed()->findOrFail($id);
        if ($item->trashed() || ($item->estado_tipo_pago ?? 'Activo') === 'Inactivo') {
            $item->restore();
            $item->update(['estado_tipo_pago' => 'Activo']);
            $nuevo = 'Activo';
        } else {
            $item->update(['estado_tipo_pago' => 'Inactivo']);
            $item->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'CATALOGO_BAJA_LOGICA', [
            'submodulo' => 'tipos-pago',
            'nombre' => $item->nombre_tipo_pago,
            'nuevo_estado' => $nuevo,
        ], null, 'tipo_pago', $item->id_tipo_pago);

        return response()->json(['message' => "Tipo de pago marcado como {$nuevo}.", 'data' => $item]);
    }

    public function cajas()
    {
        return response()->json(Caja::all());
    }

    public function storeCaja(Request $request)
    {
        $validated = $request->validate([
            'nombre_caja'    => 'required|string|min:3|max:30',
            'ubicacion_caja' => 'required|string|min:3|max:80',
        ]);
        $nombre = trim($validated['nombre_caja']);
        $ubicacion = trim($validated['ubicacion_caja']);
        if (mb_strlen($nombre) < 3 || mb_strlen($ubicacion) < 3) {
            return response()->json(['error' => 'El nombre y ubicación deben tener al menos 3 caracteres.'], 422);
        }
        if (Caja::where('nombre_caja', 'ilike', $nombre)->exists()) {
            return response()->json(['error' => 'La caja/ventanilla ya está registrada.'], 422);
        }
        $caja = Caja::create([
            'nombre_caja'    => $nombre,
            'ubicacion_caja' => $ubicacion
        ]);
        return response()->json(['message' => 'Caja/Ventanilla registrada.', 'data' => $caja], 201);
    }
}
