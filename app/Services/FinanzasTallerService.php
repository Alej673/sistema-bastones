<?php

namespace App\Services;

use App\Models\Ajuste;
use App\Models\Pedido;
use Illuminate\Support\Collection;

class FinanzasTallerService
{
    /**
     * Obtiene el margen de ganancia configurado (fallback seguro a 0.60).
     */
    public function obtenerMargenGanancia(): float
    {
        $valorMargen = Ajuste::where('llave', 'margen_ganancia')->value('valor');

        return (is_numeric($valorMargen) && (float) $valorMargen >= 0 && (float) $valorMargen <= 1)
            ? (float) $valorMargen
            : 0.60;
    }

    /**
     * Calcula el desglose financiero de un solo pedido con el Modelo Híbrido.
     */
    public function calcularDesglosePedido(Pedido $pedido, ?float $margenGanancia = null): array
    {
        $margenGanancia ??= $this->obtenerMargenGanancia();
        $porcentajeInsumos = 1.0 - $margenGanancia;

        $precioFinal = (float) ($pedido->costo_total ?? 0);
        $categoriaPedido = $pedido->categoria ?? optional($pedido->quoteRequest)->categoria ?? '';
        $esManualidad = in_array(strtolower($categoriaPedido), ['manualidad', 'manualidades']);

        if ($esManualidad) {
            // FASE A: MODELO ARTESANAL (Margen dinámico)
            $ganancia = $precioFinal * $margenGanancia;
            $insumos  = $precioFinal * $porcentajeInsumos;
        } else {
            // FASE B: MODELO TOP-DOWN (Bastones, Lazos, Ensamblajes)
            $insumos = (!empty($pedido->costo_materiales) && $pedido->costo_materiales > 0)
                ? (float) $pedido->costo_materiales
                : ($precioFinal * $porcentajeInsumos);

            $ganancia = $precioFinal - $insumos;
        }

        return [
            'ingreso'  => $precioFinal,
            'ganancia' => $ganancia,
            'insumos'  => $insumos,
        ];
    }

    /**
     * Suma ingresos, mano de obra e insumos de una colección de pedidos
     * consultando la tabla `ajustes` una sola vez.
     */
    public function calcularResumenPedidos(Collection $pedidos): array
    {
        $margen = $this->obtenerMargenGanancia();

        $ingresosMes          = 0.0;
        $manoObraEstimada     = 0.0;
        $costoInsumosEstimado = 0.0;

        foreach ($pedidos as $pedido) {
            $desglose = $this->calcularDesglosePedido($pedido, $margen);
            $ingresosMes          += $desglose['ingreso'];
            $manoObraEstimada     += $desglose['ganancia'];
            $costoInsumosEstimado += $desglose['insumos'];
        }

        return [
            'ingresosMes'          => $ingresosMes,
            'manoObraEstimada'     => $manoObraEstimada,
            'costoInsumosEstimado' => $costoInsumosEstimado,
        ];
    }
}