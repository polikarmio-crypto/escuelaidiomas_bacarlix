<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Horario extends Model
{
    use SoftDeletes;
    protected $table = 'horario';
    protected $primaryKey = 'id_horario';

    protected $fillable = [
        'hora_inicio_horario',
        'hora_fin_horario',
        'estado_horario',
    ];

    public function paralelos()
    {
        return $this->hasMany(Paralelo::class, 'id_horario', 'id_horario');
    }
}
