<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Estudiante extends Model
{
    use SoftDeletes;
    protected $table = 'estudiante';
    protected $primaryKey = 'id_estudiante';

    protected $fillable = [
        'codigo_eie',
        'ci_estudiante',
        'nombre_estudiante',
        'apellido_estudiante',
        'fecha_nacimiento_estudiante',
        'telefono_estudiante',
        'email_estudiante',
        'direccion_estudiante',
        'tipo_estudiante',
    ];

    protected $hidden = [
        'deleted_at',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'fecha_nacimiento_estudiante' => 'date',
    ];

    public function militar()
    {
        return $this->hasOne(EstudianteMilitar::class, 'id_estudiante', 'id_estudiante');
    }

    public function inscripciones()
    {
        return $this->hasMany(Inscripcion::class, 'id_estudiante', 'id_estudiante');
    }

    public function fichasAtencion()
    {
        return $this->hasMany(FichaAtencion::class, 'id_estudiante', 'id_estudiante');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'id_estudiante', 'id_estudiante');
    }

    public function esMilitar(): bool
    {
        return strtolower($this->tipo_estudiante) === 'militar';
    }
}
