<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pedido extends Model
{
    use HasFactory;

    protected $fillable = [
        'cliente_nombre',
        'cantidad_total_bastones',
        'estado',
        'fecha_realizado',
    ];

    protected $casts = [
        'fecha_realizado' => 'datetime',
    ];

    // Relación: Un pedido tiene muchos materiales calculados (receta)
    public function materiales()
    {
        return $this->hasMany(PedidoMaterial::class, 'pedido_id');
    }

    // Relación con la solicitud web origen (si aplica)
    public function quoteRequest()
    {
        return $this->belongsTo(QuoteRequest::class, 'quote_request_id');
    }
}