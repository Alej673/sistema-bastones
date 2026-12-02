<?php

namespace App\Services;

use App\Models\Ajuste;
use App\Models\Insumo;
use App\Models\Movimiento;
use App\Models\Pedido;
use App\Models\PedidoMaterial;
use App\Support\MaterialesIgnorables;
use Illuminate\Support\Facades\DB;

/**
 * Servicio centralizado para la gestión de inventario y movimientos del Kardex.
 * Unifica las reglas de conversión comercial, resolución de insumos y
 * operaciones transaccionales de stock usadas por InsumoController,
 * VentasController, DashboardController y CotizadorController.
 */
class KardexService
{
    // =========================================================================
    // 1. CONFIGURACIÓN Y NORMALIZACIÓN DE DATOS
    // =========================================================================

    /**
     * Devuelve el mapa de equivalencias entre presentación comercial y unidad mínima.
     * Lee los multiplicadores desde `ajustes` aplicando valores de respaldo si
     * alguna llave no existe o contiene un número inválido (<= 0).
     *
     */
    public function mapaCategorias(): array
    {
        $config = Ajuste::pluck('valor', 'llave');

        $valor = function (string $llave, float $respaldo) use ($config): float {
            $v = (float) ($config[$llave] ?? $respaldo);
            return $v > 0 ? $v : $respaldo;
        };

        return [
            'lana'           => ['mult' => $valor('lana_gramos_madeja', 90),        'unidad' => 'Gramos'],
            'cinta_garza'    => ['mult' => $valor('insumo_rollo_garza_m', 45.72),   'unidad' => 'Metros'],
            'cinta_satin'    => ['mult' => $valor('insumo_rollo_satin_m', 18.28),   'unidad' => 'Metros'],
            'cinta_gross'    => ['mult' => $valor('insumo_rollo_gross_m', 22.86),   'unidad' => 'Metros'],
            'cortina_fiesta' => ['mult' => $valor('cortina_unidades_paquete', 4),   'unidad' => 'Unidades'],
            'elastico'       => ['mult' => $valor('insumo_paquete_elastico_m', 10), 'unidad' => 'Metros'],
            'cinchos'        => ['mult' => $valor('insumo_paquete_cinchos_u', 100), 'unidad' => 'Unidades'],
            'base_baston'    => ['mult' => 1,                                       'unidad' => 'Unidades'],
            'unidad_simple'  => ['mult' => 1,                                       'unidad' => 'Unidades'],
        ];
    }

    /**
     * Estandariza el nombre de un insumo antes de validar o guardar para evitar
     * duplicados por mayúsculas, espacios extra o etiquetas HTML.
     */
    public function normalizarNombre($nombre): string
    {
        $nombre = trim(preg_replace('/\s+/', ' ', strip_tags((string) $nombre)));
        $nombre = mb_strtolower($nombre, 'UTF-8');

        return mb_strtoupper(mb_substr($nombre, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($nombre, 1, null, 'UTF-8');
    }

    // =========================================================================
    // 2. RESOLUCIÓN DE INSUMOS (SOLO LECTURA)
    // =========================================================================

    /**
     * Busca el Insumo activo correspondiente a una línea de `pedido_materiales`.
     * Es estrictamente de solo lectura (no guarda cambios en el pedido) para poder
     * reutilizarse con seguridad en vistas GET y generación de PDFs.
     *
     * Estrategia de resolución en 3 niveles:
     *  1. Enlace directo por `insumo_id`.
     *  2. Coincidencia flexible (LIKE) sobre el nombre completo cotizado.
     *  3. Detección de categoría del Kardex + palabras clave de la variante/color.
     */
    public function resolverInsumo(PedidoMaterial $item): ?Insumo
    {
        // Nivel 1: Ya viene enlazado por ID desde el cotizador o un despacho previo
        if ($item->insumo_id) {
            $insumo = Insumo::find($item->insumo_id);
            if ($insumo) {
                return $insumo;
            }
        }

        $nombreCotizado = (string) $item->nombre_material;

        // Nivel 2: Búsqueda flexible convirtiendo espacios y paréntesis en comodines
        $nombreLimpio = str_replace(['(', ')', ' '], '%', $nombreCotizado);
        $nombreLimpio = preg_replace('/%+/', '%', $nombreLimpio);

        $insumo = Insumo::where('nombre', 'LIKE', "%{$nombreLimpio}%")->first();
        if ($insumo) {
            return $insumo;
        }

        // Nivel 3: Clasificación por categoría + filtrado por variante
        $tagDetectado = $this->detectarCategoria(mb_strtolower($nombreCotizado, 'UTF-8'));
        if (!$tagDetectado) {
            return null;
        }

        // Cinchos y elástico son insumos únicos por categoría (sin variantes de color)
        if (in_array($tagDetectado, ['cinchos', 'elastico'])) {
            return Insumo::where('categoria', $tagDetectado)->first();
        }

        $textoVariante = $this->extraerVariante($nombreCotizado);
        $palabrasClave = array_filter(explode(' ', trim($textoVariante)));

        $query = Insumo::where('categoria', $tagDetectado);
        foreach ($palabrasClave as $palabra) {
            $palabraValida = trim($palabra);
            if (strlen($palabraValida) >= 2) {
                $query->where('nombre', 'LIKE', '%' . $palabraValida . '%');
            }
        }

        return $query->first();
    }

    /**
     * Mapea el texto cotizado a una de las 8 categorías físicas del Kardex.
     */
    private function detectarCategoria(string $nombreMinuscula): ?string
    {
        return match (true) {
            str_contains($nombreMinuscula, 'base')                                                 => 'base_baston',
            str_contains($nombreMinuscula, 'lana') || str_contains($nombreMinuscula, 'cuerpo')      => 'lana',
            str_contains($nombreMinuscula, 'garza')                                                 => 'cinta_garza',
            str_contains($nombreMinuscula, 'satin') || str_contains($nombreMinuscula, 'satín')      => 'cinta_satin',
            str_contains($nombreMinuscula, 'gross')                                                 => 'cinta_gross',
            str_contains($nombreMinuscula, 'cortina')                                               => 'cortina_fiesta',
            str_contains($nombreMinuscula, 'cincho')                                                => 'cinchos',
            str_contains($nombreMinuscula, 'elástico') || str_contains($nombreMinuscula, 'elastico') => 'elastico',
            default => null,
        };
    }

    /**
     * Aísla la variante real (ej. "Rojo" en "Cortina de Fiesta: Rojo").
     * Si el texto no trae ":", limpia palabras genéricas como respaldo.
     */
    private function extraerVariante(string $nombreCotizado): string
    {
        if (str_contains($nombreCotizado, ':')) {
            return trim(explode(':', $nombreCotizado, 2)[1]);
        }

        $palabrasBasura = [
            'lazo', 'simple', 'flor', 'corte', 'cinta', 'cortina',
            'de', 'fiesta', 'lana', 'base', 'cuerpo', 'c/', 'nombre',
            ':', '1', '2', '3',
        ];

        return str_ireplace($palabrasBasura, '', $nombreCotizado);
    }

    // =========================================================================
    // 3. OPERACIONES MANUALES DE INVENTARIO (CRUD Y AJUSTES)
    // =========================================================================

    /**
     * Registra un insumo nuevo o restaura uno previamente eliminado (SoftDelete),
     * convirtiendo cantidades comerciales a unidad mínima y registrando el asiento inicial.
     *
     * @param  array{nombre: string, categoria: string, cantidad_comprada: float, precio_unitario: float, alerta_minima: float} $datos
     * @return array{insumo: Insumo, restaurado: bool}
     */
    public function registrarORestaurarInsumo(array $datos): array
    {
        $mapa          = $this->mapaCategorias();
        $multiplicador = $mapa[$datos['categoria']]['mult'];
        $unidad        = $mapa[$datos['categoria']]['unidad'];

        // Conversión de presentación comercial (paquetes/rollos/madejas) a unidad mínima
        $stockActualCalculado   = $datos['cantidad_comprada'] * $multiplicador;
        $stockMinimoCalculado   = $datos['alerta_minima'] * $multiplicador;
        $costoUnitarioCalculado = $multiplicador > 0
            ? $datos['precio_unitario'] / $multiplicador
            : 0;

        $insumoEliminado = Insumo::withTrashed()
            ->where('nombre', $datos['nombre'])
            ->whereNotNull('deleted_at')
            ->first();

        // Caso A: El insumo existía en papelera -> se restaura con los valores nuevos
        if ($insumoEliminado) {
            $insumo = DB::transaction(function () use ($insumoEliminado, $datos, $unidad, $costoUnitarioCalculado, $stockActualCalculado, $stockMinimoCalculado) {
                $insumoEliminado->restore();

                $insumoEliminado->update([
                    'categoria'        => $datos['categoria'],
                    'unidad_medida'    => $unidad,
                    'precio_comercial' => $datos['precio_unitario'],
                    'costo_unitario'   => $costoUnitarioCalculado,
                    'stock_actual'     => $stockActualCalculado,
                    'stock_minimo'     => $stockMinimoCalculado,
                ]);

                Movimiento::create([
                    'insumo_id'       => $insumoEliminado->id,
                    'tipo_movimiento' => 'ingreso_nuevo',
                    'cantidad'        => $insumoEliminado->stock_actual,
                    'detalle'         => 'Restauración de insumo previamente eliminado',
                ]);

                return $insumoEliminado;
            }, 3);

            return ['insumo' => $insumo, 'restaurado' => true];
        }

        // Caso B: Alta de insumo nuevo
        $insumo = DB::transaction(function () use ($datos, $unidad, $costoUnitarioCalculado, $stockActualCalculado, $stockMinimoCalculado) {
            $nuevo = Insumo::create([
                'nombre'           => $datos['nombre'],
                'categoria'        => $datos['categoria'],
                'unidad_medida'    => $unidad,
                'precio_comercial' => $datos['precio_unitario'],
                'costo_unitario'   => $costoUnitarioCalculado,
                'stock_actual'     => $stockActualCalculado,
                'stock_minimo'     => $stockMinimoCalculado,
            ]);

            Movimiento::create([
                'insumo_id'       => $nuevo->id,
                'tipo_movimiento' => 'ingreso_nuevo',
                'cantidad'        => $nuevo->stock_actual,
                'detalle'         => 'Creación de nuevo insumo en sistema',
            ]);

            return $nuevo;
        }, 3);

        return ['insumo' => $insumo, 'restaurado' => false];
    }

    /**
     * Aplica un ajuste manual de stock bajo bloqueo pesimista (`lockForUpdate`).
     * - Entrada: multiplica por la presentación comercial (ej. madejas -> gramos).
     * - Salida: descuenta directamente en unidad mínima (multiplicador = 1).
     */
    public function ajustarStockManual(int $insumoId, float $cantidadMovimiento, string $tipoMovimiento): Insumo
    {
        $mapa = $this->mapaCategorias();

        return DB::transaction(function () use ($insumoId, $cantidadMovimiento, $tipoMovimiento, $mapa) {
            $insumo = Insumo::lockForUpdate()->findOrFail($insumoId);

            $esEntrada     = $tipoMovimiento === 'entrada';
            $multiplicador = $esEntrada
                ? ($mapa[$insumo->categoria]['mult'] ?? 1)
                : 1;

            $unidadesAProcesar  = $cantidadMovimiento * $multiplicador;
            $cantidadRegistrada = $unidadesAProcesar;

            if ($esEntrada) {
                $insumo->stock_actual += $unidadesAProcesar;
            } else {
                // Si el insumo ya arrastra deuda (< 0), seguimos restando para no
                // borrar accidentalmente el déficit; si era positivo insuficiente, baja a 0.
                if ($insumo->stock_actual < 0) {
                    $insumo->stock_actual -= $unidadesAProcesar;
                } elseif ($insumo->stock_actual < $unidadesAProcesar) {
                    $cantidadRegistrada   = (float) $insumo->stock_actual;
                    $insumo->stock_actual = 0;
                } else {
                    $insumo->stock_actual -= $unidadesAProcesar;
                }
            }

            Movimiento::create([
                'insumo_id'       => $insumo->id,
                'tipo_movimiento' => $tipoMovimiento,
                'cantidad'        => $cantidadRegistrada,
                'detalle'         => 'Ajuste manual en Kardex',
            ]);

            $insumo->save();

            return $insumo;
        }, 3);
    }

    /**
     * Registra la baja en el Kardex y aplica SoftDelete dentro de la misma transacción.
     */
    public function eliminarInsumo(int $insumoId): void
    {
        DB::transaction(function () use ($insumoId) {
            $insumo = Insumo::lockForUpdate()->findOrFail($insumoId);

            Movimiento::create([
                'insumo_id'       => $insumo->id,
                'tipo_movimiento' => 'eliminado',
                'cantidad'        => $insumo->stock_actual,
                'detalle'         => 'Insumo retirado o anulado del inventario',
            ]);

            $insumo->delete();
        }, 3);
    }

    /**
     * Lleva un stock negativo a 0 desde el Dashboard dejando trazabilidad en el Kardex.
     *
     * @return bool True si el insumo tenía deuda y fue saneado; false si ya era >= 0.
     */
    public function sanearDeudaStock(int $insumoId): bool
    {
        return DB::transaction(function () use ($insumoId) {
            $insumo = Insumo::lockForUpdate()->findOrFail($insumoId);

            if ($insumo->stock_actual < 0) {
                $cantidadAjuste = abs($insumo->stock_actual);

                $insumo->stock_actual = 0;
                $insumo->save();

                Movimiento::create([
                    'insumo_id'       => $insumo->id,
                    'tipo_movimiento' => 'Entrada (Ajuste)',
                    'cantidad'        => $cantidadAjuste,
                    'detalle'         => 'Ajuste automático (Deuda saneada desde Panel)',
                ]);

                return true;
            }

            return false;
        }, 3);
    }

    // =========================================================================
    // 4. DESPACHO AUTOMÁTICO POR PEDIDO (VENTAS)
    // =========================================================================

    /**
     * Descuenta todos los materiales físicos de un pedido y registra sus salidas.
     *
     * IMPORTANTE: No abre su propia `DB::transaction()` porque debe ejecutarse
     * dentro de la transacción externa de `VentasController::actualizarEstado()`,
     * garantizando atomicidad junto con el cambio de estado del pedido y de QuoteRequest.
     */
    public function descontarPorPedido(Pedido $pedido): array
    {
        $materialesNoEncontrados = [];
        $materialesEnNegativo    = [];
        $listaExitosos           = [];

        // Paso 1: Resolver líneas físicas (ignorando servicios/mano de obra) y recolectar IDs únicos
        $lineasResueltas = [];
        $idsParaBloquear = [];

        foreach ($pedido->materiales as $item) {
            if (MaterialesIgnorables::esIgnorable($item->nombre_material)) {
                continue;
            }

            $insumoResuelto = $this->resolverInsumo($item);
            $lineasResueltas[] = [
                'item'      => $item,
                'insumo_id' => $insumoResuelto?->id,
            ];

            if ($insumoResuelto) {
                $idsParaBloquear[$insumoResuelto->id] = $insumoResuelto->id;
            }
        }

        // Paso 2: Bloqueo pesimista en orden ascendente de ID.
        // Ordenar los IDs evita deadlocks si dos despachos concurrentes comparten insumos.
        sort($idsParaBloquear);
        $insumosBloqueados = !empty($idsParaBloquear)
            ? Insumo::whereIn('id', $idsParaBloquear)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
            : collect();

        // Paso 3: Aplicar descuentos, enlazar `insumo_id` faltantes y escribir en Kardex
        $detalleMovimiento = 'Descuento automático por Pedido #' . str_pad($pedido->id, 4, '0', STR_PAD_LEFT);

        foreach ($lineasResueltas as $linea) {
            /** @var PedidoMaterial $item */
            $item   = $linea['item'];
            $insumo = $linea['insumo_id'] ? $insumosBloqueados->get($linea['insumo_id']) : null;

            if ($insumo) {
                // Si se resolvió por nombre/categoría, dejamos el ID guardado para futuras consultas
                if (!$item->insumo_id) {
                    $item->insumo_id = $insumo->id;
                    $item->save();
                }

                $insumo->stock_actual -= $item->cantidad_requerida;
                $insumo->save();

                $listaExitosos[] = $item->nombre_material . ' (' . $item->cantidad_requerida . ')';

                if ($insumo->stock_actual < 0) {
                    $materialesEnNegativo[$insumo->id] = $insumo->nombre . ' (Quedó en ' . $insumo->stock_actual . ')';
                }

                Movimiento::create([
                    'insumo_id'       => $insumo->id,
                    'tipo_movimiento' => 'Salida (Venta)',
                    'cantidad'        => -$item->cantidad_requerida,
                    'detalle'         => $detalleMovimiento,
                ]);
            } else {
                $materialesNoEncontrados[] = $item->nombre_material;
            }
        }

        return [
            'descontados'    => $listaExitosos,
            'no_encontrados' => $materialesNoEncontrados,
            'en_negativo'    => array_values($materialesEnNegativo),
        ];
    }
}