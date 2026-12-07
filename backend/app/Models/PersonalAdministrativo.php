<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PersonalAdministrativo extends Model
{
    use SoftDeletes;

    protected $table = 'personal_administrativo';
    protected $primaryKey = 'id';

    protected $fillable = [
        'usuario_id',
        'nombres',
        'apellidos',
        'grado_cargo',
        'ci',
        'telefono',
        'email',
        'rol',
        'area_asignada',
        'estado',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id', 'id_usuario');
    }
}
