<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TipoPrograma extends Model
{
    use SoftDeletes;
    protected $table = 'tipo_programa';
    protected $primaryKey = 'id_tipo_programa';

    protected $fillable = [
        'nombre_tipo_programa',
        'estado_tipo_programa',
    ];

    public function programas()
    {
        return $this->hasMany(Programa::class, 'id_tipo_programa', 'id_tipo_programa');
    }
}
