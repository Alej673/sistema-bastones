<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Insumo;
use App\Models\Ajuste;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Pedido;
use Illuminate\Support\Facades\Mail;
use App\Mail\NotaVentaMailable;
use App\Models\QuoteRequest;
use App\Services\CotizacionPedidoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;


class CotizadorController extends Controller
{
    public function __construct(private CotizacionPedidoService $cotizacionService)
    {
    }
    /**
     * Muestra la pantalla del Cotizador Automático (Fase 1 y 2)
     */
    public function create()
    {
        // 1. Recuperamos todos los insumos activos del inventario (no eliminados lógicamente)
        $insumos = \App\Models\Insumo::all();

        // 2. Los filtramos en colecciones separadas por categoría para armar los desplegables de la vista
        $lanas = $insumos->where('categoria', 'lana')->values();
        $cintasSatin = $insumos->where('categoria', 'cinta_satin')->values();
        $cintasGarza = $insumos->where('categoria', 'cinta_garza')->values();
        $cintasGross = $insumos->where('categoria', 'cinta_gross')->values();
        $cortinas = $insumos->where('categoria', 'cortina_fiesta')->values();
        $elasticos = $insumos->where('categoria', 'elastico')->values();
        $cinchos = $insumos->where('categoria', 'cinchos')->values();

        // Bases pre-cortadas (Bases Plata 45cm, Dorada 60cm, etc.)
        $bases = $insumos->where('categoria', 'base_baston')->values();
        $unidadesSimples = $insumos->where('categoria', 'unidad_simple')->values();

        // 3. LA CLAVE DE LA REACTIVIDAD: Serializamos toda la colección a JSON
        $insumosJson = $insumos->keyBy('id')->toJson();

        // Configuración para el JS
        $configuraciones = Ajuste::pluck('valor', 'llave');

        // 4. Enviamos los datos empaquetados a la vista del cotizador
        return view('Cotizador.create', compact(
            'insumos',
            'lanas',
            'cintasGarza',
            'cintasSatin',
            'cintasGross',
            'cortinas',
            'elasticos',
            'cinchos',
            'bases',
            'unidadesSimples',
            'insumosJson',
            'configuraciones'
        ));
    }

    /**
     * Guarda la cotización final como un pedido en firme (Fase 4)
     */
    public function store(Request $request)
    {
        // Esto lo desarrollaremos cuando la matemática del Frontend esté 100% sólida
    }

    // =======================================================
    // HELPERS PRIVADOS
    // =======================================================

    /**
     * Escapa los comodines de LIKE (%, _ y \) para que el término
     * buscado se trate como texto literal.
     */
    private function escaparLike(?string $term): string
    {
        return addcslashes((string) $term, '%_\\');
    }

    // Función para llamar a la base de datos de lanas
    public function buscarLanas(Request $request)
    {
        // Capturamos el término de búsqueda que envía Select2
        $term = $this->escaparLike(mb_substr((string) $request->input('q', ''), 0, 100));

        $lanas = Insumo::where('categoria', 'lana')
            ->where('nombre', 'LIKE', '%' . $term . '%')
            ->get()
            ->map(function ($lana) {
                return [
                    'id' => $lana->id,
                    'text' => $lana->nombre // Select2 exige obligatoriamente la propiedad "text"
                ];
            });

        return response()->json($lanas);
    }

    // Funcion para llamar a la base de datos de cortinas de fiesta
    public function buscarCortinas(Request $request)
    {
        $term = $this->escaparLike(mb_substr((string) $request->input('q', ''), 0, 100));

        $cortinas = Insumo::where('categoria', 'cortina_fiesta')
            ->where('nombre', 'LIKE', '%' . $term . '%')
            ->get()
            ->map(function ($cortina) {
                return [
                    'id' => $cortina->id,
                    'text' => $cortina->nombre
                ];
            });

        return response()->json($cortinas);
    }

    // Función para llamar a la base de datos de cintas
    public function buscarCintas(Request $request)
    {
        $term = $this->escaparLike(mb_substr((string) $request->input('q', ''), 0, 100));

        // Categorías donde el sistema tiene permiso para buscar
        $categorias = ['cinta_satin', 'cinta_garza', 'cinta_gross'];

        $cintas = Insumo::whereIn('categoria', $categorias)
            ->where('nombre', 'LIKE', '%' . $term . '%')
            ->get()
            ->map(function ($cinta) {

                // Ej: "cinta_satin" -> "SATIN"
                $tipoVisual = strtoupper(str_replace('cinta_', '', $cinta->categoria));

                return [
                    'id' => $cinta->id,
                    // Devolverá algo como: "Color azul (SATIN)"
                    'text' => $cinta->nombre . ' (' . $tipoVisual . ')'
                ];
            });

        return response()->json($cintas);
    }

    public function buscarSolicitudesPendientes(Request $request)
    {
        // Si la petición viene con un ID específico (para autocompletar)
        if ($request->has('id')) {
            $request->validate(['id' => 'required|integer']);

            return response()->json(
                QuoteRequest::with('user')
                    ->where('estado', 'pendiente')
                    ->find($request->id)
            );
        }

        // Búsqueda para el Select2
        $term = $this->escaparLike(mb_substr((string) $request->get('q', ''), 0, 100));

        $solicitudes = QuoteRequest::with('user')
            ->where('estado', 'pendiente')
            ->when($term !== '', function ($query) use ($term) {
                // Agrupamos el OR para que NO rompa el filtro estado = 'pendiente'
                $query->where(function ($q) use ($term) {
                    $q->where('id', 'LIKE', "%{$term}%")
                      ->orWhereHas('user', function ($userQuery) use ($term) {
                          $userQuery->where('name', 'LIKE', "%{$term}%");
                      });
                });
            })
            ->latest()
            ->take(10)
            ->get();

        // Formatear el texto a medida según el tipo de producto
        $resultados = $solicitudes->map(function ($solicitud) {
            $categoriaOriginal = strtolower($solicitud->categoria ?? 'general');
            $categoriaFormateada = ucfirst($solicitud->categoria ?? 'Varios');

            // Verificamos si es un bastón
            $esBaston = in_array($categoriaOriginal, ['baston', 'bastones']);

            if ($esBaston) {
                // Extraemos medida y acabado (ignorando 'na')
                $medida = (strtolower($solicitud->medida_cm) !== 'na' && $solicitud->medida_cm)
                            ? $solicitud->medida_cm . 'cm' : '';
                $acabado = (strtolower($solicitud->acabado) !== 'na' && $solicitud->acabado)
                            ? $solicitud->acabado : '';

                $detalles = trim("$medida $acabado");

                // Resultado visual: (Bastón - 60cm Plata)
                $extra = $detalles ? "{$categoriaFormateada} - {$detalles}" : $categoriaFormateada;
            } else {
                // Para Manualidades, Flores o Lazos, solo mostramos la categoría
                $extra = $categoriaFormateada;
            }

            $texto = 'RQ-' . str_pad($solicitud->id, 4, '0', STR_PAD_LEFT) . ' | ' . $solicitud->nombre . ' (' . $extra . ')';

            // Inyectamos la propiedad 'text' al objeto para Select2
            $solicitud->text = $texto;

            return $solicitud;
        });

        return response()->json($resultados);
    }

    public function guardar(Request $request)
    {
        // =======================================================
        // 1. EL BYPASS: MODO RÁPIDO (Manualidades, Lazos, Flores)
        // =======================================================
        if ($request->filled('modo_rapido') && ($request->modo_rapido == 'true' || $request->modo_rapido == '1')) {

            $validadorRapido = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'nombre_cliente'    => 'required|string|max:255',
                'correo_cliente'    => 'nullable|email|max:255',
                'quote_request_id'  => 'nullable|integer|exists:quote_requests,id',
                'costo_total'       => 'required|numeric|min:0.01|max:99999',
                'concepto_rapido'   => 'required|string|max:255',
                'detalles_rapido'   => 'nullable|string|max:1000',
                'imagen_referencia' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            ]);

            if ($validadorRapido->fails()) {
                return response()->json([
                    'success' => false,
                    'mensaje' => 'Revisa los campos del formulario.',
                    'errors'  => $validadorRapido->errors()
                ], 422);
            }

            try {
                $pedido = $this->cotizacionService->crearPedidoRapido(
                    $validadorRapido->validated(),
                    $request->file('imagen_referencia')
                );

                return response()->json([
                    'success' => true,
                    'mensaje' => 'Cotización rápida guardada con éxito.',
                    'id'      => $pedido->id
                ]);

            } catch (\Exception $e) {
                Log::error('Error crítico en el servidor (Modo Rápido): ' . $e->getMessage());

                return response()->json([
                    'success' => false,
                    'mensaje' => config('app.debug')
                        ? 'Error crítico en el servidor: ' . $e->getMessage()
                        : 'Error al procesar la solicitud. Intente nuevamente más tarde.'
                ], 500);
            }
        }

        // =======================================================
        // 2. FLUJO NORMAL: MODO BASTONES (La calculadora pesada)
        // =======================================================
        $validadorBaston = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'quote_request_id'        => 'nullable|integer|exists:quote_requests,id',
            'nombre_cliente'          => 'nullable|string|max:255',
            'correo_cliente'          => 'nullable|email|max:255',
            'cantidad_total_bastones' => 'required|integer|min:1|max:10000',
            'costo_materiales'        => 'nullable|numeric|min:0|max:99999',
            'costo_extras'            => 'nullable|numeric|min:0|max:99999',
            'ganancia_fija'           => 'nullable|numeric|min:0|max:99999',
            'costo_unitario'          => 'nullable|numeric|min:0|max:99999',
            'costo_total'             => 'required|numeric|min:0.01|max:99999',
            'materiales'              => 'required|string|max:200000',
            'imagen_referencia'       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($validadorBaston->fails()) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error de validación en la estructura base.',
                'errors'  => $validadorBaston->errors()
            ], 422);
        }

        $listaMateriales = json_decode($request->input('materiales'), true);

        if (json_last_error() !== JSON_ERROR_NONE || empty($listaMateriales) || !is_array($listaMateriales)) {
            return response()->json([
                'success' => false,
                'mensaje' => 'El detalle de materiales llegó vacío o corrupto.',
                'errors'  => ['materiales' => ['El detalle de materiales llegó vacío o corrupto.']] 
            ], 422);
        }

        if (count($listaMateriales) > 200) {
            return response()->json([
                'success' => false,
                'mensaje' => 'El carrito tiene demasiadas líneas de materiales.',
                'errors'  => ['materiales' => ['El carrito supera el límite de 200 líneas.']]
            ], 422);
        }

        foreach ($listaMateriales as $mat) {
            $v = \Illuminate\Support\Facades\Validator::make(is_array($mat) ? $mat : [], [
                'nombre_material'    => 'required|string|max:255',
                'cantidad_requerida' => 'required|numeric|between:-100000,100000',
                'subtotal_calculado' => 'required|numeric|min:0|max:99999',
                'insumo_id'          => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('insumos', 'id')->whereNull('deleted_at')],
            ]);

            if ($v->fails() || trim((string) ($mat['nombre_material'] ?? '')) === '') {
                return response()->json([
                    'success' => false,
                    'mensaje' => 'Datos inválidos en el carrito.',
                    'errors'  => ['carrito' => ['Uno de los materiales tiene datos inválidos o su stock ha sido eliminado.']]
                ], 422);
            }
        }

        foreach ($listaMateriales as $mat) {
            $nombreCinta = mb_strtolower($mat['nombre_material'], 'UTF-8');

            $esCintaSinTipo = empty($mat['insumo_id'])
                && str_contains($nombreCinta, 'cinta')
                && !str_contains($nombreCinta, 'satin')
                && !str_contains($nombreCinta, 'satín')
                && !str_contains($nombreCinta, 'gross')
                && !str_contains($nombreCinta, 'garza');

            if ($esCintaSinTipo) {
                return response()->json([
                    'success' => false,
                    'mensaje' => 'Tipo de cinta inválido.',
                    'errors'  => ['cinta' => ['El material "' . $mat['nombre_material'] . '" es una cinta nueva sin tipo (Satín, Gross o Garza).']]
                ], 422);
            }
        }

        try {
            $pedido = $this->cotizacionService->crearPedidoBaston(
                $validadorBaston->validated(),
                $listaMateriales,
                $request->file('imagen_referencia')
            );

            return response()->json([
                'success' => true,
                'mensaje' => 'Pedido y lista de materiales guardados con éxito.',
                'id'      => $pedido->id
            ]);

        } catch (\Exception $e) {
            Log::error('Error crítico en el servidor: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'mensaje' => config('app.debug')
                    ? 'Error crítico en el servidor: ' . $e->getMessage()
                    : 'Error crítico en el servidor. Por favor, intente más tarde.'
            ], 500);
        }
    }

    // =======================================================
    // GENERACIÓN DE REPORTES PDF (On-the-Fly)
    // =======================================================
    public function generarPdfReceta($id)
    {
        $pedido = Pedido::with('materiales')->findOrFail($id);
        $datos  = $this->cotizacionService->prepararDatosReceta($pedido);

        $pdf = Pdf::loadView('reportes.receta', $datos);

        return $pdf->stream('Receta_Bodega_Pedido_' . $pedido->id . '.pdf');
    }

    public function generarPdfNota($id)
    {
        $pedido = Pedido::with('materiales')->findOrFail($id);

        $dueno_id = $pedido->user_id;
        if (!$dueno_id && $pedido->quote_request_id) {
            $solicitudOriginal = \App\Models\QuoteRequest::find($pedido->quote_request_id);
            $dueno_id = $solicitudOriginal ? $solicitudOriginal->user_id : null;
        }

        $esStaffAdmin = in_array(Auth::user()->role, ['admin', 'super_admin']);

        if ($dueno_id != Auth::id() && !$esStaffAdmin) {
            abort(403, 'No tienes permiso para ver esta nota de venta.');
        }

        $datos = $this->cotizacionService->prepararDatosNota($pedido);

        $pdf = Pdf::loadView('reportes.nota', $datos);

        return $pdf->stream('Nota_Venta_Pedido_' . $pedido->id . '.pdf');
    }

    // =======================================================
    // ENVÍO DE CORREOS
    // =======================================================

    public function enviarCorreo(Request $request)
    {
        // 1. Validamos que nos llegue un ID válido y un correo con formato correcto
        $request->validate([
            'pedido_id' => 'required|integer|exists:pedidos,id',
            'email'     => 'required|email|max:255'
        ]);

        try {
            // 2. Buscamos el pedido con todo su detalle (para el PDF)
            $pedido = Pedido::with('materiales')->findOrFail($request->pedido_id);

            // 3. Enviamos el correo usando nuestra clase Mailable
            Mail::to($request->email)->send(new NotaVentaMailable($pedido));

            // 4. Respondemos al Frontend que todo salió bien
            return response()->json([
                'success' => true,
                'mensaje' => 'Correo enviado exitosamente.'
            ]);

        } catch (\Exception $e) {
            Log::error('Error al enviar el correo: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'mensaje' => config('app.debug')
                    ? 'Error al enviar el correo: ' . $e->getMessage()
                    : 'Error al enviar el correo. Por favor, intente nuevamente más tarde.'
            ], 500);
        }
    }
}