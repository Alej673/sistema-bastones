<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\Insumo;
use App\Models\QuoteRequest;
use App\Models\CatalogItem;
use App\Support\MaterialesIgnorables;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Mail\NotaVentaMailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Services\FinanzasTallerService;
use App\Services\ImagenStorageService;
use App\Services\KardexService;

class VentasController extends Controller
{
    // =======================================================
    // LISTADO PRINCIPAL DE VENTAS + KPIs
    // =======================================================
    public function index(Request $request, FinanzasTallerService $finanzas)
    {
        $buscar = $request->input('buscar');
        $fecha  = $request->input('fecha');
        $estado = $request->input('estado');

        $query = Pedido::with(['materiales', 'quoteRequest']);

        if ($buscar) {
            $query->where(function ($q) use ($buscar) {
                $q->where('cliente_nombre', 'LIKE', "%{$buscar}%")
                  ->orWhere('id', 'LIKE', "%{$buscar}%");
            });
        }

        if ($fecha) {
            $query->whereDate('created_at', $fecha);
        }

        if ($estado) {
            $query->where('estado', $estado);
        }

        $pedidos = $query->orderBy('created_at', 'desc')->paginate(10);

        // --- KPIs del mes ---
        $mesActual  = Carbon::now()->month;
        $anioActual = Carbon::now()->year;
        $nombreMes  = ucfirst(Carbon::now()->locale('es')->translatedFormat('F'));

        $pedidosMes = Pedido::with('quoteRequest')
            ->whereIn('estado', ['Realizado', 'realizado'])
            ->whereMonth(DB::raw('COALESCE(fecha_realizado, updated_at)'), $mesActual)
            ->whereYear(DB::raw('COALESCE(fecha_realizado, updated_at)'), $anioActual)
            ->get();

        $resumen = $finanzas->calcularResumenPedidos($pedidosMes);

        $ingresosMes          = $resumen['ingresosMes'];
        $manoObraEstimada     = $resumen['manoObraEstimada'];
        $costoInsumosEstimado = $resumen['costoInsumosEstimado'];

        $enProduccion           = Pedido::where('estado', 'en_produccion')->count();
        $cotizacionesPendientes = Pedido::where('estado', 'pendiente')->count();

        $top5Populares = CatalogItem::where('activo', true)
            ->where('contador_consultas', '>', 0)
            ->orderBy('contador_consultas', 'desc')
            ->take(5)
            ->get();

        $modeloEstrella = $top5Populares->first();
        $nombreModeloEstrella     = $modeloEstrella->titulo ?? 'Ninguno aún';
        $consultasModeloEstrella  = $modeloEstrella->contador_consultas ?? 0;

        return view('Ventas.ventas', compact(
            'pedidos',
            'ingresosMes',
            'nombreMes',
            'manoObraEstimada',
            'costoInsumosEstimado',
            'enProduccion',
            'cotizacionesPendientes',
            'nombreModeloEstrella',
            'consultasModeloEstrella',
            'top5Populares'
        ));
    }

    // =======================================================
    // VINCULAR PEDIDO A SOLICITUD WEB
    // =======================================================
    public function vincularPedido(Request $request, $id)
    {
        $request->validate([
            'quote_request_id' => 'nullable|required_without:correo|integer|exists:quote_requests,id',
            'correo'           => 'nullable|required_without:quote_request_id|email|max:255',
        ]);

        try {
            DB::beginTransaction();

            $pedido = Pedido::findOrFail($id);

            if ($request->filled('quote_request_id')) {
                if ($pedido->quote_request_id != null && $pedido->quote_request_id != $request->quote_request_id) {
                    $solicitudAnterior = QuoteRequest::find($pedido->quote_request_id);
                    if ($solicitudAnterior) {
                        $solicitudAnterior->estado = 'pendiente';
                        $solicitudAnterior->precio_final = null;
                        $solicitudAnterior->save();
                    }
                }

                $pedido->quote_request_id = $request->quote_request_id;

                $solicitudWeb = QuoteRequest::find($request->quote_request_id);
                if ($solicitudWeb) {
                    $solicitudWeb->precio_final = $pedido->costo_total;

                    $estadoInterno = strtolower($pedido->estado);
                    if ($estadoInterno === 'realizado') {
                        $solicitudWeb->estado = 'entregado';
                    } elseif ($estadoInterno === 'en_produccion') {
                        $solicitudWeb->estado = 'en_produccion';
                    } else {
                        $solicitudWeb->estado = 'cotizado';
                    }
                    $solicitudWeb->save();

                    $pedido->cliente_nombre = $solicitudWeb->nombre;

                    if ($solicitudWeb->user) {
                        $pedido->correo_cliente = $solicitudWeb->user->email;
                    }
                }

                $pedido->save();
            }

            if ($request->filled('correo') && !$request->filled('quote_request_id')) {
                $pedido->correo_cliente = $request->correo;
                $pedido->save();
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            // 1. Guardas el error real completo en storage/logs/laravel.log
            Log::error('Error en la transacción: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            // 2. Respuesta limpia y segura hacia el frontend
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar la solicitud. Intenta nuevamente.',
            ], 500);
        }

        $correoEnviado = false;
        if ($pedido->correo_cliente) {
            try {
                Mail::to($pedido->correo_cliente)->send(new NotaVentaMailable($pedido));
                $correoEnviado = true;
            } catch (\Throwable $mailException) {
                Log::error('Error al enviar nota de venta tras vincular pedido #' . $pedido->id . ': ' . $mailException->getMessage(), [
                    'trace' => $mailException->getTraceAsString(),
                ]);
            }
        }

        return response()->json([
            'success'        => true,
            'correo_enviado' => $correoEnviado,
        ]);
    }

    // =======================================================
    // CAMBIO DE ESTADO + DESCUENTO DE INVENTARIO
    // =======================================================
    public function actualizarEstado(Request $request, $id, KardexService $kardex)
    {
        $validador = Validator::make($request->all(), [
            'estado' => 'required|string|in:pendiente,en_produccion,realizado,cancelado',
        ], [
            'estado.required' => 'Debes indicar el nuevo estado del pedido.',
            'estado.in'       => 'El estado seleccionado no es válido.',
        ]);

        if ($validador->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validador->errors()->first(),
                'errors'  => $validador->errors(),
            ], 422);
        }

        $nuevoEstado = $validador->validated()['estado'];

        try {
            $resultado = DB::transaction(function () use ($id, $nuevoEstado, $kardex) {
                $pedido = Pedido::lockForUpdate()->findOrFail($id);

                // Blindaje backend: un pedido ya realizado no puede cambiar de estado
                if (strtolower((string) $pedido->estado) === 'realizado') {
                    return ['bloqueado' => true];
                }

                $pedido->load('materiales');

                $resumenDescuento = [
                    'descontados'    => [],
                    'no_encontrados' => [],
                    'en_negativo'    => [],
                ];

                if ($nuevoEstado === 'realizado') {
                    if (is_null($pedido->fecha_realizado)) {
                        $pedido->fecha_realizado = now();
                    }

                    if (!$pedido->inventario_descontado) {
                        $resumenDescuento              = $kardex->descontarPorPedido($pedido);
                        $pedido->inventario_descontado = true;
                    }
                }

                $pedido->estado = $nuevoEstado;
                $pedido->save();

                // --- Sincronización con el portal web ---
                if (!is_null($pedido->quote_request_id)) {
                    $solicitudWeb = QuoteRequest::lockForUpdate()->find($pedido->quote_request_id);

                    if ($solicitudWeb) {
                        $estadoLimpio = strtolower($nuevoEstado);

                        if ($estadoLimpio === 'en_produccion') {
                            $solicitudWeb->estado = 'en_produccion';
                        } elseif ($estadoLimpio === 'realizado') {
                            $solicitudWeb->estado = 'entregado';
                        } elseif ($estadoLimpio === 'cancelado') {
                            $solicitudWeb->estado = 'cancelado';
                        }

                        $solicitudWeb->save();
                    }
                }

                return [
                    'bloqueado'      => false,
                    'descontados'    => $resumenDescuento['descontados'],
                    'no_encontrados' => $resumenDescuento['no_encontrados'],
                    'en_negativo'    => $resumenDescuento['en_negativo'],
                ];
            }, 3);

            if ($resultado['bloqueado']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Este pedido ya fue marcado como realizado y su estado no puede modificarse.',
                ], 409);
            }

            return response()->json([
                'success'        => true,
                'descontados'    => $resultado['descontados'],
                'no_encontrados' => $resultado['no_encontrados'],
                'en_negativo'    => $resultado['en_negativo'],
            ]);
        } catch (\Exception $e) {
            Log::error('Error crítico: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Error crítico: ' . $e->getMessage()
                    : 'Ocurrió un error en el servidor. Por favor, intente nuevamente más tarde.',
            ], 500);
        }
    }

    // =======================================================
    // BÚSQUEDA DE CLIENTES (Select2)
    // =======================================================
    public function buscarClientesAjax(Request $request)
    {
        $term = $request->input('q');

        $clientes = Pedido::select('cliente_nombre')
            ->where('cliente_nombre', 'LIKE', "%{$term}%")
            ->groupBy('cliente_nombre')
            ->orderBy('cliente_nombre', 'asc')
            ->limit(10)
            ->get();

        $results = $clientes->map(function ($pedido) {
            return [
                'id'   => $pedido->cliente_nombre,
                'text' => $pedido->cliente_nombre,
            ];
        });

        return response()->json(['results' => $results]);
    }

    public function obtenerDetalles($id)
    {
        $pedido = Pedido::with('materiales')->findOrFail($id);

        return response()->json($pedido);
    }

    // =======================================================
    // GESTIÓN DE IMAGEN A POSTERIORI (MÓDULO DE VENTAS)
    // =======================================================
    public function gestionarImagenPedido(Request $request, $id, ImagenStorageService $imagenes)
    {
        if ($request->input('accion') !== 'eliminar') {
            $request->validate([
                'nueva_imagen' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
            ], [
                'nueva_imagen.required' => 'Debes seleccionar una imagen para subir.',
                'nueva_imagen.image'    => 'El archivo seleccionado debe ser una imagen válida.',
                'nueva_imagen.mimes'    => 'Solo se permiten imágenes en formato JPG, JPEG, PNG o WEBP.',
                'nueva_imagen.max'      => 'La imagen no puede superar los 4 MB.',
            ]);
        }

        try {
            $pedido = Pedido::findOrFail($id);

            // ESCENARIO A: Eliminar la imagen actual
            if ($request->input('accion') === 'eliminar') {
                if ($pedido->imagen_referencia) {
                    // 1. Borramos el archivo FÍSICO del disco duro para no dejar basura
                    $imagenes->eliminar($pedido->imagen_referencia);
                    
                    // 2. Limpiamos la base de datos
                    $pedido->imagen_referencia = null;
                    $pedido->save();
                }
                
                return response()->json([
                    'success' => true, 
                    'mensaje' => 'Imagen eliminada correctamente.'
                ]);
            }

            // ESCENARIO B: Subir una imagen nueva (o reemplazar la existente)
            if ($request->hasFile('nueva_imagen')) {
                $imagenAnterior = $pedido->imagen_referencia;

                // Guardamos la nueva foto en el storage
                $rutaImagen = $imagenes->guardar($request->file('nueva_imagen'), 'cotizaciones_referencias');
                
                // Actualizamos la base de datos
                $pedido->imagen_referencia = $rutaImagen;
                $pedido->save();

                // Borramos la foto anterior solo cuando la nueva ya quedó persistida
                if ($imagenAnterior) {
                    $imagenes->eliminar($imagenAnterior);
                }

                return response()->json([
                    'success' => true, 
                    'mensaje' => 'Imagen agregada/actualizada exitosamente.'
                ]);
            }

            return response()->json(['success' => false, 'mensaje' => 'No se detectó ninguna acción válida.'], 400);

        } catch (\Exception $e) {
            Log::error('Error crítico al gestionar la imagen: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Error crítico al gestionar la imagen: ' . $e->getMessage()
                    : 'Ocurrió un error al procesar la imagen. Por favor, intente nuevamente.',
            ], 500);
        }
    }

    // =======================================================
    // REPORTE MENSUAL (PDF)
    // =======================================================
    public function generarReporteMensual(Request $request, FinanzasTallerService $finanzas, KardexService $kardex)
    {
        if ($request->filled('mes') && is_string($request->input('mes')) && ctype_digit($request->input('mes'))) {
            $request->merge(['mes' => (int) $request->input('mes')]);
        }
        if ($request->filled('anio') && is_string($request->input('anio')) && ctype_digit($request->input('anio'))) {
            $request->merge(['anio' => (int) $request->input('anio')]);
        }

        $validated = $request->validate([
            'mes'  => 'nullable|integer|min:1|max:12',
            'anio' => 'nullable|integer|min:2020|max:2100',
        ]);

        $mes       = (int) ($validated['mes'] ?? Carbon::now()->month);
        $anio      = (int) ($validated['anio'] ?? Carbon::now()->year);
        $nombreMes = ucfirst(Carbon::create($anio, $mes, 1)->locale('es')->translatedFormat('F'));

        $todosPedidosMes = Pedido::with(['materiales', 'quoteRequest'])
            ->where(function ($query) use ($mes, $anio) {
                $query->where(function ($q) use ($mes, $anio) {
                    $q->whereIn('estado', ['Realizado', 'realizado'])
                    ->whereMonth(DB::raw('COALESCE(fecha_realizado, updated_at)'), $mes)
                    ->whereYear(DB::raw('COALESCE(fecha_realizado, updated_at)'), $anio);
                })->orWhere(function ($q) use ($mes, $anio) {
                    $q->whereNotIn('estado', ['Realizado', 'realizado'])
                    ->whereMonth('created_at', $mes)
                    ->whereYear('created_at', $anio);
                });
            })
            ->get();

        $estadosCount = [
            'realizado'     => $todosPedidosMes->whereIn('estado', ['Realizado', 'realizado'])->count(),
            'en_produccion' => $todosPedidosMes->where('estado', 'en_produccion')->count(),
            'pendiente'     => $todosPedidosMes->where('estado', 'pendiente')->count(),
            'cancelado'     => $todosPedidosMes->where('estado', 'cancelado')->count(),
        ];

        $pedidosCompletados = $todosPedidosMes->whereIn('estado', ['Realizado', 'realizado']);

        $ingresosTotales   = 0;
        $manoObraTotal     = 0;
        $costoInsumosTotal = 0;
        $consumoInsumos       = [];
        $materialesFantasmas  = [];

        $margen = $finanzas->obtenerMargenGanancia();

        foreach ($pedidosCompletados as $pedido) {
            $desglose = $finanzas->calcularDesglosePedido($pedido, $margen);
            $ingresosTotales   += $desglose['ingreso'];
            $manoObraTotal     += $desglose['ganancia'];
            $costoInsumosTotal += $desglose['insumos'];

            foreach ($pedido->materiales as $mat) {
                // MISMA regla que actualizarEstado(): servicios, diseños,
                // apliques y coti-rápida jamás son "material fantasma".
                if (MaterialesIgnorables::esIgnorable($mat->nombre_material)) {
                    continue;
                }

                if ($mat->insumo_id) {
                    $nombre = $mat->nombre_material;
                    if (!isset($consumoInsumos[$nombre])) {
                        $consumoInsumos[$nombre] = 0;
                    }
                    $consumoInsumos[$nombre] += $mat->cantidad_requerida;
                } else {
                    // Si a estas alturas (pedido ya 'realizado') sigue sin
                    // insumo_id, es porque actualizarEstado() tampoco pudo
                    // resolverlo. Reintentamos una vez más aquí por si el
                    // insumo se dio de alta DESPUÉS de descontar el pedido.
                    $insumo = $kardex->resolverInsumo($mat);

                    if ($insumo) {
                        $nombre = $mat->nombre_material;
                        if (!isset($consumoInsumos[$nombre])) {
                            $consumoInsumos[$nombre] = 0;
                        }
                        $consumoInsumos[$nombre] += $mat->cantidad_requerida;
                    } else {
                        $materialesFantasmas[] = [
                            'nombre'   => $mat->nombre_material,
                            'pedido'   => $pedido->id,
                            'cantidad' => $mat->cantidad_requerida,
                        ];
                    }
                }
            }
        }

        arsort($consumoInsumos);
        $topInsumos = array_slice($consumoInsumos, 0, 5, true);

        $stockNegativo = Insumo::where('stock_actual', '<', 0)->get();

        $topProductos = CatalogItem::where('activo', true)
            ->orderBy('contador_consultas', 'desc')
            ->take(5)
            ->get();

        $pdf = Pdf::loadView('reportes.reporte_mensual_pdf', compact(
            'pedidosCompletados',
            'ingresosTotales',
            'costoInsumosTotal',
            'manoObraTotal',
            'nombreMes',
            'anio',
            'estadosCount',
            'topInsumos',
            'materialesFantasmas',
            'stockNegativo',
            'topProductos'
        ));

        return $pdf->stream('Reporte_Gerencial_' . $nombreMes . '_' . $anio . '.pdf');
    }
}
