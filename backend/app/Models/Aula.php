<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Aula extends Model
{
    use SoftDeletes;
    protected $table = 'aula';
    protected $primaryKey = 'id_aula';

    protected $fillable = [
        'nombre_aula',
        'capacidad_aula',
        'estado_aula',
    ];

    public function paralelos()
    {
        return $this->hasMany(Paralelo::class, 'id_aula', 'id_aula');
    }
}
