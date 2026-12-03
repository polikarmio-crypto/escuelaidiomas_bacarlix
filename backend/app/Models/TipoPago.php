<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TipoPago extends Model
{
    use SoftDeletes;
    protected $table = 'tipo_pago';
    protected $primaryKey = 'id_tipo_pago';

    protected $fillable = [
        'nombre_tipo_pago',
        'estado_tipo_pago',
    ];

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'id_tipo_pago', 'id_tipo_pago');
    }
}
