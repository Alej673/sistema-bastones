<tr>
    <!-- 1. Columna N° Doc (Vuelve a quedar limpia) -->
    <td class="ps-4 fw-bold text-accent">#{{ str_pad($pedido->id, 4, '0', STR_PAD_LEFT) }}</td>

    <td class="text-lavanda">{{ $pedido->created_at->format('d/m/Y H:i') }}</td>

    <!-- 2. Columna Cliente (Nombre + Badge debajo si existe vinculación) -->
    <td class="fw-bold">
        <div>{{ $pedido->cliente_nombre }}</div>
        
        @if($pedido->quote_request_id)
            <div class="mt-1">
                <span class="badge bg-secondary opacity-75" style="font-size: 0.7rem; font-weight: normal; letter-spacing: 0.5px;" title="Vinculado a Solicitud Web BTO">
                    RQ-{{ str_pad($pedido->quote_request_id, 4, '0', STR_PAD_LEFT) }}
                </span>
            </div>
        @endif
    </td>
    
    <!-- 2. RESUMEN DE PEDIDO (Lógica de Detección Dual) -->
    <td class="text-lavanda">
        @php
            // Verificamos si es una cotización rápida buscando nuestro tag oculto
            $esRapida = $pedido->materiales->count() === 1 && str_starts_with($pedido->materiales->first()->nombre_material, '[COTI-RÁPIDA]');
        @endphp

        @if($esRapida)
            @php
                // Limpiamos el prefijo y convertimos cualquier <br><small> heredado en un guion limpio
                $rawProducto    = str_replace('[COTI-RÁPIDA] ', '', $pedido->materiales->first()->nombre_material ?? '');
                $nombreProducto = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' - ', $rawProducto)));
            @endphp
            <span class="badge" style="background-color: var(--accent-purple); color: white; font-weight: 600;">
                <i class="fa-solid fa-star me-1" style="font-size: 0.75rem;"></i> Manualidad
            </span>
            <div class="text-muted mt-1" style="font-size: 0.75rem; line-height: 1.1; max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $nombreProducto }}">
                {{ $nombreProducto }}
            </div>
        @else
            <span class="fw-semibold">
                <i class="fa-solid fa-wand-magic-sparkles me-1 text-muted" style="font-size: 0.8rem;"></i>
                {{ $pedido->cantidad_total_bastones }} Bastones
            </span>
        @endif
    </td>
    
    <!-- 3. CORRECCIÓN: variable costo_total -->
    <td class="fw-bold" style="color: #16a34a;">$ {{ number_format($pedido->costo_total, 2) }}</td>
    
    <td>
        <div class="dropdown">
            <!-- 4. CORRECCIÓN: La clase del badge ahora lee exactamente el ENUM -->
            <button class="btn btn-sm dropdown-toggle badge-estado {{ $pedido->estado }}" 
                    type="button" 
                    data-bs-toggle="dropdown" 
                    aria-expanded="false" 
                    data-bs-boundary="window"
                    {{ $pedido->estado == 'realizado' ? 'disabled' : '' }}>
                {{ ucfirst(str_replace('_', ' ', $pedido->estado)) }}
            </button>
            <ul class="dropdown-menu dropdown-menu-dark shadow">
                <li><a class="dropdown-item cambiar-estado" href="#" data-id="{{ $pedido->id }}" data-estado="pendiente">Cotizado (Pendiente)</a></li>
                <li><a class="dropdown-item cambiar-estado" href="#" data-id="{{ $pedido->id }}" data-estado="en_produccion">En Producción</a></li>
                <li><a class="dropdown-item cambiar-estado text-success" href="#" data-id="{{ $pedido->id }}" data-estado="realizado">Marcar Realizado</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item cambiar-estado text-danger" href="#" data-id="{{ $pedido->id }}" data-estado="cancelado">Cancelar Pedido</a></li>
            </ul>
        </div>
    </td>
    <td class="pe-4 text-end">
        {{-- 1. Calculamos la ruta de la imagen para esta fila específica --}}
        @php
            $rutaImg = '';
            if ($pedido->imagen_referencia) {
                $rutaImg = asset('storage/' . $pedido->imagen_referencia);
            } elseif ($pedido->quoteRequest && $pedido->quoteRequest->imagen_path) {
                $rutaImg = asset('storage/' . $pedido->quoteRequest->imagen_path);
            }
        @endphp

        {{-- 2. Tu botón original, pero con el data-imagen agregado --}}
        <button type="button" 
                class="btn btn-sm btn-vincular-action ms-1 btn-vincular" 
                data-id="{{ $pedido->id }}" 
                data-estado="{{ $pedido->estado }}"
                data-imagen="{{ $rutaImg }}"
                title="Vincular a cliente web, enviar correo o gestionar imagen">
            <i class="fa-solid fa-link"></i>
        </button>
        
        <!-- Ocultamos el botón de Receta Interna (Materiales) si es una manualidad rápida, ya que no usa el Kardex -->
        @if(!$esRapida)
            <button type="button"
                    class="btn btn-sm btn-ver-detalle me-1"
                    title="Ver Materiales"
                    data-id="{{ $pedido->id }}"
                    data-url="{{ route('pedidos.detalles', $pedido->id) }}">👁️</button>
            <a href="{{ route('pedidos.pdf_receta', $pedido->id) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-accion" title="Receta Interna">📋</a>
        @endif
        
        <a href="{{ route('pedidos.pdf_nota', $pedido->id) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-accion-secundaria" title="Nota de Venta">📄</a>
    </td>
</tr>