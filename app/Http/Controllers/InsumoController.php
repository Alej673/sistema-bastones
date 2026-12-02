<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\Insumo;
use App\Models\Movimiento;
use App\Services\KardexService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InsumoController extends Controller
{
    private const TIPOS_MOVIMIENTO_MANUAL = ['entrada', 'salida'];

    public function __construct(private KardexService $kardex)
    {
    }

    // =======================================================
    // CRUD
    // =======================================================

    public function index()
    {
        // Insumos activos (oculta automáticamente los SoftDeletes)
        $insumos = Insumo::all();

        // Solo movimientos de insumos que NO están eliminados
        $movimientos = Movimiento::with('insumo')
            ->has('insumo')
            ->latest()
            ->take(15)
            ->get();

        $config = Ajuste::pluck('valor', 'llave')->toArray();

        return view('insumos.index', compact('insumos', 'movimientos', 'config'));
    }

    public function create()
    {
        return view('insumos.create');
    }

    public function store(Request $request)
    {
        // 1. Estandarizar el texto ANTES de validar
        $request->merge([
            'nombre' => $this->kardex->normalizarNombre($request->input('nombre')),
        ]);

        $mapa = $this->kardex->mapaCategorias();

        // 2. Validación HTTP (la regla unique ignora eliminados lógicamente)
        $datos = $request->validate([
            'nombre'            => ['required', 'string', 'max:255', Rule::unique('insumos', 'nombre')->whereNull('deleted_at')],
            'categoria'         => ['required', 'string', Rule::in(array_keys($mapa))],
            'cantidad_comprada' => 'required|numeric|min:0|max:1000000',
            'precio_unitario'   => 'required|numeric|min:0|max:1000000',
            'alerta_minima'     => 'required|numeric|min:0|max:1000000',
        ], [
            'nombre.unique' => 'Este insumo ya se encuentra registrado en el Kardex y está activo.',
            'categoria.in'  => 'La categoría seleccionada no es válida.',
        ]);

        // 3. Delegar creación o restauración transaccional al servicio
        $resultado = $this->kardex->registrarORestaurarInsumo($datos);

        $mensaje = $resultado['restaurado']
            ? 'El insumo que estaba eliminado ha sido restaurado exitosamente con el nuevo stock.'
            : 'El insumo fue registrado exitosamente en el Kardex.';

        return redirect()->route('insumos.index')->with('success', $mensaje);
    }

    public function show(string $id)
    {
        //
    }

    public function edit(string $id)
    {
        //
    }

    public function update(Request $request, $id)
    {
        $request->merge([
            'nombre' => $this->kardex->normalizarNombre($request->input('nombre')),
        ]);

        $request->validate([
            'nombre' => [
                'required', 'string', 'max:255',
                Rule::unique('insumos', 'nombre')->ignore($id)->whereNull('deleted_at'),
            ],
        ], [
            'nombre.unique' => 'Ya existe otro insumo activo con ese nombre.',
        ]);

        $insumo = Insumo::findOrFail($id);
        $insumo->update([
            'nombre' => $request->nombre,
        ]);

        return redirect()->route('insumos.index');
    }

    public function ajustarStock(Request $request, $id)
    {
        $datos = $request->validate([
            'cantidad_movimiento' => 'required|numeric|min:0.01|max:1000000',
            'tipo_movimiento'     => ['required', 'string', Rule::in(self::TIPOS_MOVIMIENTO_MANUAL)],
        ]);

        $this->kardex->ajustarStockManual(
            (int) $id,
            (float) $datos['cantidad_movimiento'],
            $datos['tipo_movimiento']
        );

        return redirect()->route('insumos.index');
    }

    public function destroy($id)
    {
        $this->kardex->eliminarInsumo((int) $id);

        return redirect()->route('insumos.index');
    }
}