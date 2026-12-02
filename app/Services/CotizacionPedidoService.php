<?php

namespace App\Services;

use App\Models\Ajuste;
use App\Models\Insumo;
use App\Models\Pedido;
use App\Models\QuoteRequest;
use App\Support\MaterialesIgnorables;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Servicio operativo para la persistencia de cotizaciones/pedidos
 * y la preparación de datos para reportes PDF (receta y nota de venta).
 */
class CotizacionPedidoService
{
    public function __construct(
        private KardexService $kardex,
        private ImagenStorageService $imagenes
    ) {
    }

    /**
     * Persiste una cotización rápida (manualidades/encargos) en texto plano,
     * sincroniza su solicitud web origen si existe y maneja rollback de imagen.
     */
    public function crearPedidoRapido(array $datos, ?UploadedFile $imagen = null): Pedido
    {
        $rutaImagen = null;

        try {
            DB::beginTransaction();

            $pedido                          = new Pedido();
            $pedido->quote_request_id        = $datos['quote_request_id'] ?? null;
            $pedido->cliente_nombre          = $datos['nombre_cliente'];
            $pedido->correo_cliente          = $datos['correo_cliente'] ?? null;
            $pedido->cantidad_total_bastones = 1;
            $pedido->costo_materiales        = (float) $datos['costo_total'];
            $pedido->costo_extras            = 0;
            $pedido->ganancia_fija           = 0;
            $pedido->costo_total             = (float) $datos['costo_total'];
            $pedido->costo_unitario          = (float) $datos['costo_total'];
            $pedido->estado                  = 'pendiente';
            $pedido->save();

            if ($imagen) {
                $rutaImagen                = $this->imagenes->guardar($imagen, 'cotizaciones_referencias');
                $pedido->imagen_referencia = $rutaImagen;
                $pedido->save();
            }

            $this->sincronizarQuoteRequest(
                !empty($datos['quote_request_id']) ? (int) $datos['quote_request_id'] : null,
                (float) $datos['costo_total']
            );

            $concepto       = trim(preg_replace('/\s+/', ' ', strip_tags((string) $datos['concepto_rapido'])));
            $detalles       = trim(preg_replace('/[\r\n]+/', ' · ', strip_tags((string) ($datos['detalles_rapido'] ?? ''))));
            $nombreMaterial = '[COTI-RÁPIDA] ' . $concepto . ($detalles !== '' ? ' - ' . $detalles : '');

            DB::table('pedido_materiales')->insert([
                'pedido_id'          => $pedido->id,
                'insumo_id'          => null,
                'nombre_material'    => $nombreMaterial,
                'cantidad_requerida' => 1,
                'subtotal_calculado' => (float) $datos['costo_total'],
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);

            DB::commit();

            return $pedido;
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->imagenes->eliminar($rutaImagen);
            throw $e;
        }
    }

    /**
     * Persiste una cotización completa de bastones, normalizando prefijos
     * y enlazando insumos fijos de ensamblaje cuando aplica.
     */
    public function crearPedidoBaston(array $datos, array $listaMateriales, ?UploadedFile $imagen = null): Pedido
    {
        $rutaImagen = null;

        try {
            DB::beginTransaction();

            $pedido                          = new Pedido();
            $pedido->quote_request_id        = $datos['quote_request_id'] ?? null;
            $pedido->cliente_nombre          = !empty($datos['nombre_cliente']) ? $datos['nombre_cliente'] : 'Cliente de Mostrador';
            $pedido->correo_cliente          = $datos['correo_cliente'] ?? null;
            $pedido->cantidad_total_bastones = (int) $datos['cantidad_total_bastones'];
            $pedido->costo_materiales        = (float) ($datos['costo_materiales'] ?? 0);
            $pedido->costo_extras            = (float) ($datos['costo_extras'] ?? 0);
            $pedido->ganancia_fija           = (float) ($datos['ganancia_fija'] ?? 0);
            $pedido->costo_total             = (float) $datos['costo_total'];
            $pedido->costo_unitario          = (float) ($datos['costo_unitario'] ?? 0);
            $pedido->estado                  = 'pendiente';
            $pedido->save();

            if ($imagen) {
                $rutaImagen                = $this->imagenes->guardar($imagen, 'cotizaciones_referencias');
                $pedido->imagen_referencia = $rutaImagen;
                $pedido->save();
            }

            $this->sincronizarQuoteRequest(
                !empty($datos['quote_request_id']) ? (int) $datos['quote_request_id'] : null,
                (float) $datos['costo_total']
            );

            foreach ($listaMateriales as $mat) {
                $insumoIdFinal          = $mat['insumo_id'] ?? null;
                $nombreOriginal         = trim((string) $mat['nombre_material']);
                $nombreMaterialLimpiado = mb_strtolower($nombreOriginal, 'UTF-8');

                $esSinBaston = str_contains($nombreMaterialLimpiado, 'sin bastón')
                    || str_contains($nombreMaterialLimpiado, 'sin baston')
                    || str_contains($nombreMaterialLimpiado, 'provista por cliente');

                $esItemNoLana = $esSinBaston
                    || str_contains($nombreMaterialLimpiado, 'base')
                    || str_contains($nombreMaterialLimpiado, 'cincho')
                    || str_contains($nombreMaterialLimpiado, 'elástico')
                    || str_contains($nombreMaterialLimpiado, 'elastico')
                    || str_contains($nombreMaterialLimpiado, 'cortina de fiesta')
                    || str_contains($nombreMaterialLimpiado, 'lazo')
                    || str_contains($nombreMaterialLimpiado, 'flor')
                    || str_contains($nombreMaterialLimpiado, 'aplique')
                    || str_contains($nombreMaterialLimpiado, 'diseño')
                    || str_contains($nombreMaterialLimpiado, 'diseno');

                if ($esSinBaston) {
                    $insumoIdFinal             = null;
                    $mat['subtotal_calculado'] = 0;

                    if (!str_starts_with($nombreOriginal, '[SIN-BASTÓN]')) {
                        $mat['nombre_material'] = '[SIN-BASTÓN] ' . $nombreOriginal;
                    }
                } elseif (empty($insumoIdFinal)) {
                    if (str_contains($nombreMaterialLimpiado, 'cincho')) {
                        $insumoDetectado = Insumo::where('categoria', 'cinchos')->whereNull('deleted_at')->first();
                        if ($insumoDetectado) {
                            $insumoIdFinal = $insumoDetectado->id;
                        }
                    } elseif (str_contains($nombreMaterialLimpiado, 'elástico') || str_contains($nombreMaterialLimpiado, 'elastico')) {
                        $insumoDetectado = Insumo::where('categoria', 'elastico')->whereNull('deleted_at')->first();
                        if ($insumoDetectado) {
                            $insumoIdFinal = $insumoDetectado->id;
                        }
                    } elseif (!$esItemNoLana && !str_contains($nombreMaterialLimpiado, 'lana')) {
                        $mat['nombre_material'] = 'Lana: ' . $nombreOriginal;
                    }
                }

                DB::table('pedido_materiales')->insert([
                    'pedido_id'          => $pedido->id,
                    'insumo_id'          => $insumoIdFinal,
                    'nombre_material'    => $mat['nombre_material'],
                    'cantidad_requerida' => abs((float) $mat['cantidad_requerida']),
                    'subtotal_calculado' => (float) $mat['subtotal_calculado'],
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ]);
            }

            DB::commit();

            return $pedido;
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->imagenes->eliminar($rutaImagen);
            throw $e;
        }
    }

    /**
     * Prepara las variables exactas requeridas por la vista `reportes.receta`.
     */
    public function prepararDatosReceta(Pedido $pedido): array
    {
        $pedido->loadMissing('materiales');

        $config         = Ajuste::pluck('valor', 'llave');
        $mapaCategorias = $this->kardex->mapaCategorias();

        $costoDisenoPersonalizado = 0;
        $costoApliques            = 0;
        $costoRecargoBordado      = 0;

        $cantBastones = max(1, (int) $pedido->cantidad_total_bastones);

        $esCotizacionRapida = $pedido->materiales->count() === 1
            && str_starts_with($pedido->materiales->first()->nombre_material, '[COTI-RÁPIDA]');

        $tituloTipoPedido = $esCotizacionRapida ? 'Manualidades / Encargo Especial' : 'Bastones de Cachiporrera';
        $unidadPedido     = $esCotizacionRapida ? 'encargo(s)' : 'bastones';

        $recargoBordadoUnitario = (float) ($config['deco_lazo_nombre_mo'] ?? 0.70);
        $gramosMadeja           = (float) $mapaCategorias['lana']['mult'];
        $cortinasPaquete        = (float) $mapaCategorias['cortina_fiesta']['mult'];
        $metrosLazoSimple       = (float) ($config['deco_lazo_simple_m'] ?? 1.5);
        $metrosFlor             = (float) ($config['deco_flor_m'] ?? 1.0);

        foreach ($pedido->materiales as $mat) {
            $stockActual = 0;
            $insumo      = null;
            $nombreLower = mb_strtolower($mat->nombre_material, 'UTF-8');

            // Evaluar ignorable ANTES de retirar el prefijo '[COTI-RÁPIDA]'
            $esIgnorable  = MaterialesIgnorables::esIgnorable($mat->nombre_material);
            $esCotiRapida = str_starts_with($mat->nombre_material, '[COTI-RÁPIDA]');
            $esSinBaston  = str_contains($nombreLower, '[sin-bastón]') || str_contains($nombreLower, 'sin bastón') || str_contains($nombreLower, 'sin baston');
            $esDiseno     = str_contains($nombreLower, 'diseño') || str_contains($nombreLower, 'diseno');
            $esAplique    = str_contains($nombreLower, 'aplique');

            if ($esCotiRapida) {
                $mat->nombre_material = trim(str_replace('[COTI-RÁPIDA]', '', $mat->nombre_material));
            }

            if (!$esIgnorable) {
                $insumo = $this->kardex->resolverInsumo($mat);
                if ($insumo) {
                    $stockActual = (float) $insumo->stock_actual;
                }
            }

            $esLana = str_contains($nombreLower, 'lana')
                || ($insumo && $insumo->categoria === 'lana')
                || (!$insumo && !$esIgnorable
                    && !str_contains($nombreLower, 'base') && !str_contains($nombreLower, 'cincho')
                    && !str_contains($nombreLower, 'elástico') && !str_contains($nombreLower, 'elastico')
                    && !str_contains($nombreLower, 'cortina') && !str_contains($nombreLower, 'lazo')
                    && !str_contains($nombreLower, 'flor') && !str_contains($nombreLower, 'cinta'));

            $cantReq  = abs((float) $mat->cantidad_requerida);
            $stock    = max(0, (float) $stockActual);
            $subtotal = (float) $mat->subtotal_calculado;

            if ($esIgnorable) {
                $faltaComprarNumerico = 0;
            } else {
                $diferencia           = $cantReq - $stock;
                $faltaComprarNumerico = $diferencia > 0 ? $diferencia : 0;
            }
            $falta = (float) $faltaComprarNumerico;

            $mat->requerido_visual  = '';
            $mat->stock_visual      = '';
            $mat->falta_visual      = '';
            $mat->es_diseno         = $esDiseno;
            $mat->falta_comprar_num = $faltaComprarNumerico;

            if ($esCotiRapida) {
                $mat->precio_unitario_visual = "$" . number_format($subtotal, 2);
                $mat->requerido_visual       = "1 encargo";
                $mat->stock_visual           = "N/A";
                $mat->falta_visual           = "0";
            } elseif ($esSinBaston) {
                $mat->precio_unitario_visual = "$0.00";
                $mat->requerido_visual       = round($cantReq) . " unid. (Cliente)";
                $mat->stock_visual           = "N/A";
                $mat->falta_visual           = "0";
            } elseif ($esDiseno) {
                $precioUnitDiseno            = $cantReq > 0 ? ($subtotal / $cantReq) : $subtotal;
                $mat->precio_unitario_visual = "$" . number_format($precioUnitDiseno, 2);
                $mat->requerido_visual       = round($cantReq) . " unid. (Mano de Obra)";
                $mat->stock_visual           = "N/A";
                $mat->falta_visual           = "0";

                $costoDisenoPersonalizado += $subtotal;
            } elseif ($esAplique) {
                $precioUnitAplique           = $cantReq > 0 ? ($subtotal / $cantReq) : 0;
                $mat->precio_unitario_visual = "$" . number_format($precioUnitAplique, 2);
                $mat->requerido_visual       = round($cantReq) . " unid. (Manual)";
                $mat->stock_visual           = "N/A";
                $mat->falta_visual           = "0";

                $costoApliques += $subtotal;
            } elseif (str_contains($nombreLower, 'lazo') && str_contains($nombreLower, 'nombre')) {
                $recargoBordado   = $recargoBordadoUnitario * $cantBastones;
                $subtotalMaterial = max(0, $subtotal - $recargoBordado);
                $precioUnitCinta  = $cantReq > 0 ? ($subtotalMaterial / $cantReq) : 0;

                $unidades                    = round($cantReq / $metrosFlor);
                $mat->precio_unitario_visual = "$" . number_format($precioUnitCinta, 4);
                $mat->requerido_visual       = "{$unidades} unid. (" . number_format($cantReq, 1) . "m) (+ $" . number_format($recargoBordado, 2) . " bordado)";
                $mat->stock_visual           = number_format($stock, 1) . "m";
                $mat->falta_visual           = $falta > 0 ? number_format($falta, 1) . "m" : "0";

                $costoRecargoBordado += $recargoBordado;
            } else {
                $precioUnitario              = $cantReq > 0 ? ($subtotal / $cantReq) : 0;
                $mat->precio_unitario_visual = "$" . number_format($precioUnitario, 4);

                if (str_contains($nombreLower, 'flor') || str_contains($nombreLower, 'lazo')) {
                    $divisor               = str_contains($nombreLower, 'lazo simple') ? $metrosLazoSimple : $metrosFlor;
                    $unidades              = round($cantReq / $divisor);
                    $mat->requerido_visual = "{$unidades} unid. (" . number_format($cantReq, 1) . "m)";
                    $mat->stock_visual     = number_format($stock, 1) . "m";
                    $mat->falta_visual     = $falta > 0 ? number_format($falta, 1) . "m" : "0";
                } elseif ($esLana) {
                    $madejasReq            = ceil($cantReq / $gramosMadeja);
                    $madejasFalta          = ceil($falta / $gramosMadeja);
                    $mat->requerido_visual = "{$madejasReq} madejas (" . round($cantReq) . "g)";
                    $mat->stock_visual     = round($stock) . "g";
                    $mat->falta_visual     = $falta > 0 ? "{$madejasFalta} madejas (" . round($falta) . "g)" : "0";
                } elseif (str_contains($nombreLower, 'cortina')) {
                    $paquetesReq           = ceil($cantReq / $cortinasPaquete);
                    $paquetesFalta         = ceil($falta / $cortinasPaquete);
                    $mat->requerido_visual = "{$paquetesReq} paquetes (" . round($cantReq) . " unid.)";
                    $mat->stock_visual     = round($stock) . " unid.";
                    $mat->falta_visual     = $falta > 0 ? "{$paquetesFalta} paquetes (" . round($falta) . " unid.)" : "0";
                } elseif (str_contains($nombreLower, 'elástico') || str_contains($nombreLower, 'elastico') || str_contains($nombreLower, 'cinta')) {
                    $mat->requerido_visual = $cantReq < 1 ? round($cantReq * 100) . " cm" : number_format($cantReq, 1) . " m";
                    $mat->stock_visual     = $stock < 1 && $stock > 0 ? round($stock * 100) . " cm" : number_format($stock, 1) . " m";
                    $mat->falta_visual     = $falta < 1 && $falta > 0 ? round($falta * 100) . " cm" : ($falta > 0 ? number_format($falta, 1) . " m" : "0");
                } else {
                    $mat->requerido_visual = round($cantReq) . " unid.";
                    $mat->stock_visual     = round($stock) . " unid.";
                    $mat->falta_visual     = $falta > 0 ? round($falta) . " unid." : "0";
                }
            }

            $mat->subtotal_visual = "$" . number_format($subtotal, 2);
        }

        $costoTotalMateriales = (float) $pedido->costo_materiales;
        $costoManoObra        = (float) ($pedido->ganancia_fija ?? ($costoTotalMateriales * (float) ($config['margen_ganancia'] ?? 0.60)));
        $costoTotalProduccion = (float) $pedido->costo_total;

        $rutaImagenPdf = $this->imagenes->resolverRutaPedido($pedido);

        return compact(
            'pedido',
            'costoTotalMateriales',
            'costoManoObra',
            'costoTotalProduccion',
            'costoDisenoPersonalizado',
            'costoApliques',
            'costoRecargoBordado',
            'rutaImagenPdf',
            'esCotizacionRapida',
            'tituloTipoPedido',
            'unidadPedido'
        );
    }

    /**
     * Prepara las variables exactas requeridas por la vista `reportes.nota`.
     */
    public function prepararDatosNota(Pedido $pedido): array
    {
        $pedido->loadMissing('materiales');

        $esCotizacionRapida = false;
        $tituloTipoPedido   = 'Bastones de Cachiporrera';

        if (
            $pedido->materiales->count() === 1
            && str_starts_with($pedido->materiales->first()->nombre_material, '[COTI-RÁPIDA]')
        ) {
            $esCotizacionRapida = true;
            $tituloTipoPedido   = 'Manualidades / Encargo Especial';

            $nombreLimpio                                = trim(str_replace('[COTI-RÁPIDA]', '', $pedido->materiales->first()->nombre_material));
            $pedido->materiales->first()->nombre_material = $nombreLimpio;
        }

        $rutaImagenPdf    = $this->imagenes->resolverRutaPedido($pedido);
        $telefonoWhatsapp = Ajuste::where('llave', 'contacto_whatsapp')->value('valor') ?? '099 985 6725';

        return compact(
            'pedido',
            'esCotizacionRapida',
            'tituloTipoPedido',
            'rutaImagenPdf',
            'telefonoWhatsapp'
        );
    }

    private function sincronizarQuoteRequest(?int $quoteRequestId, float $costoTotal): void
    {
        if (!$quoteRequestId) {
            return;
        }

        $solicitudWeb = QuoteRequest::find($quoteRequestId);
        if ($solicitudWeb) {
            $solicitudWeb->precio_final = $costoTotal;
            $solicitudWeb->estado       = 'cotizado';
            $solicitudWeb->save();
        }
    }
}
