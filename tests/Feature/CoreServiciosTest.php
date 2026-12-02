<?php

namespace Tests\Feature;

use App\Models\Ajuste;
use App\Models\Insumo;
use App\Models\Pedido;
use App\Models\PedidoMaterial;
use App\Services\FinanzasTallerService;
use App\Services\KardexService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreServiciosTest extends TestCase
{
    use RefreshDatabase;

    public function test_finanzas_calcula_ganancia_con_margen_configurado(): void
    {
        Ajuste::updateOrCreate(
            ['llave' => 'margen_ganancia'],
            ['valor' => '0.40']
        );

        $pedido = new Pedido();
        $pedido->cliente_nombre          = 'Cliente Prueba CI';
        $pedido->cantidad_total_bastones = 2;
        $pedido->costo_materiales        = 12.00;
        $pedido->costo_extras            = 0.00;
        $pedido->ganancia_fija           = 8.00;
        $pedido->costo_total             = 20.00;
        $pedido->costo_unitario          = 10.00;
        $pedido->estado                  = 'realizado';
        $pedido->fecha_realizado         = now();
        $pedido->inventario_descontado   = true;
        $pedido->save();

        $resumen = app(FinanzasTallerService::class)->calcularResumenPedidos(collect([$pedido]));

        $this->assertEquals(20.00, (float) $resumen['ingresosMes']);
        $this->assertEquals(12.00, (float) $resumen['costoInsumosEstimado']);
        $this->assertEquals(8.00, (float) $resumen['manoObraEstimada']);
    }

    public function test_kardex_resuelve_insumo_con_prefijo_y_descuenta_permitiendo_deuda(): void
    {
        $insumo = new Insumo();
        $insumo->nombre         = 'Lana Azul Rey';
        $insumo->categoria      = 'lana';
        $insumo->unidad_medida  = 'metros';
        $insumo->stock_actual   = 2;
        $insumo->stock_minimo   = 5;
        $insumo->costo_unitario = 1.50;
        $insumo->save();

        $pedido = new Pedido();
        $pedido->cliente_nombre          = 'Colegio Test';
        $pedido->cantidad_total_bastones = 1;
        $pedido->costo_materiales        = 7.50;
        $pedido->costo_extras            = 0.00;
        $pedido->ganancia_fija           = 5.00;
        $pedido->costo_total             = 12.50;
        $pedido->costo_unitario          = 12.50;
        $pedido->estado                  = 'pendiente';
        $pedido->inventario_descontado   = false;
        $pedido->save();

        $linea = new PedidoMaterial();
        $linea->pedido_id          = $pedido->id;
        $linea->nombre_material    = 'Lana: Azul Rey';
        $linea->cantidad_requerida = 5;
        $linea->subtotal_calculado = 7.50;
        $linea->save();

        $resultado = app(KardexService::class)->descontarPorPedido($pedido);

        $insumo->refresh();
        $linea->refresh();

        $this->assertEquals($insumo->id, $linea->insumo_id);
        $this->assertEquals(-3.0, (float) $insumo->stock_actual);
        $this->assertNotEmpty($resultado['en_negativo']);
    }
}