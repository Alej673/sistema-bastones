<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RendimientoConsultasTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_y_ventas_responden_en_milisegundos_y_sin_cuellos_n_mas_1(): void
    {
        // 1. Poblamos 30 ítems activos en el catálogo público
        for ($i = 1; $i <= 30; $i++) {
            $item = new CatalogItem();
            $item->titulo           = "Bastón Modelo {$i}";
            $item->descripcion      = 'Modelo de prueba para benchmark';
            $item->imagen_path      = 'catalogo/demo.webp';
            $item->categoria        = 'base_baston';
            $item->medida_cm        = 60;
            $item->nivel_diseno     = 'basico';
            $item->nivel_accesorios = 'sin_accesorios';
            $item->activo           = true;
            $item->save();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $inicioCatalogo = microtime(true);

        $respuestaCatalogo = $this->get('/catalogo');

        $tiempoCatalogoMs = (microtime(true) - $inicioCatalogo) * 1000;
        $queriesCatalogo  = count(DB::getQueryLog());

        $respuestaCatalogo->assertStatus(200);
        $this->assertLessThan(15, $queriesCatalogo, "El catálogo ejecutó {$queriesCatalogo} queries (posible N+1).");
        $this->assertLessThan(500, $tiempoCatalogoMs, "El catálogo tardó {$tiempoCatalogoMs}ms en PHP.");

        // 2. Poblamos 25 pedidos realizados y medimos el módulo de Ventas
        $admin = User::factory()->create(['role' => 'admin']);

        for ($i = 1; $i <= 25; $i++) {
            $pedido = new Pedido();
            $pedido->cliente_nombre          = "Cliente {$i}";
            $pedido->cantidad_total_bastones = 2;
            $pedido->costo_materiales        = 10.00;
            $pedido->costo_extras            = 0.00;
            $pedido->ganancia_fija           = 5.00;
            $pedido->costo_total             = 15.00;
            $pedido->costo_unitario          = 7.50;
            $pedido->estado                  = 'realizado';
            $pedido->fecha_realizado         = now();
            $pedido->inventario_descontado   = true;
            $pedido->save();
        }

        DB::flushQueryLog();
        $inicioVentas = microtime(true);

        $respuestaVentas = $this->actingAs($admin)->get('/ventas');

        $tiempoVentasMs = (microtime(true) - $inicioVentas) * 1000;
        $queriesVentas  = count(DB::getQueryLog());
        DB::disableQueryLog();

        $respuestaVentas->assertStatus(200);
        $this->assertLessThan(15, $queriesVentas, "Ventas ejecutó {$queriesVentas} queries (posible N+1).");
        $this->assertLessThan(500, $tiempoVentasMs, "Ventas tardó {$tiempoVentasMs}ms en PHP.");
    }
}