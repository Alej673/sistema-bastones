@extends('layouts.admin')

@section('titulo', 'Ajustes del Sistema')

@push('css')
    @vite(['resources/css/variables.css', 'resources/css/reglas.css'])
@endpush

@section('contenido')
<div class="container-fluid py-4 neumorphic-container">

    <div class="card card-neumorphic mb-5">
        <div class="card-header">
            <h4 class="mb-0 fw-bold"><i class="fa-solid fa-sliders me-2"></i> Panel de Reglas y Configuraciones Globales</h4>
            <p class="text-muted mt-2 mb-0" style="font-size: 0.9rem;">
                Modifica los precios fantasma, presentaciones de insumos, recetas, márgenes y enlaces del sistema. Los cambios se aplicarán en tiempo real al cotizador y al Kardex.
            </p>
        </div>

        <div class="card-body">
            @php
                $titulosPestanas = [
                    'finanzas'         => ['titulo' => 'Finanzas y Margen',    'icono' => 'fa-chart-line'],
                    'precios_fantasma' => ['titulo' => 'Precios Fantasma',     'icono' => 'fa-ghost'],
                    'insumos'          => ['titulo' => 'Presentación Insumos', 'icono' => 'fa-boxes-stacked'],
                    'recetas'          => ['titulo' => 'Recetas y Consumos',   'icono' => 'fa-flask'],
                    'mayoreo'          => ['titulo' => 'Umbrales Mayoreo',     'icono' => 'fa-layer-group'],
                    'bases'            => ['titulo' => 'Precios de Bases',     'icono' => 'fa-wand-magic-sparkles'],
                    'decoracion'       => ['titulo' => 'Decoración y Extras',  'icono' => 'fa-ribbon'],
                    'contacto'         => ['titulo' => 'Redes y Contacto',     'icono' => 'fa-address-book'],
                    'sistema'          => ['titulo' => 'Estado del Taller',    'icono' => 'fa-power-off'],
                ];

                $llavesEnteras = [
                    'receta_cinchos',
                    'cortina_unidades_paquete',
                    'insumo_paquete_cinchos_u',
                    'base_umbral_mayoreo',
                    'cortina_fiesta_umbral',
                ];

                // El orden de este arreglo define también el orden de las sub-secciones y campos
                $subsecciones = [
                    // Recetas
                    'lana_gramos_madeja'       => 'Lana',
                    'lana_consumo_normal'      => 'Lana',
                    'lana_consumo_grande'      => 'Lana',
                    'receta_cinchos'           => 'Bastón: accesorios',
                    'receta_elastico'          => 'Bastón: accesorios',
                    'cortina_lana_gramos'      => 'Cortina de fiesta',
                    'cortina_unidades_paquete' => 'Cortina de fiesta',
                    // Precios fantasma
                    'pf_lana'          => 'Materiales (precio comercial)',
                    'pf_cinta_garza'   => 'Materiales (precio comercial)',
                    'pf_cinta_satin'   => 'Materiales (precio comercial)',
                    'pf_cinta_gross'   => 'Materiales (precio comercial)',
                    'pf_elastico'      => 'Materiales (precio comercial)',
                    'pf_cinchos'       => 'Materiales (precio comercial)',
                    'pf_cortina_menor' => 'Cortina de fiesta (precio de venta)',
                    'pf_cortina_mayor' => 'Cortina de fiesta (precio de venta)',
                    // Bases
                    'base_dorado_normal'  => 'Base dorada',
                    'base_dorado_mayoreo' => 'Base dorada',
                    'base_plata_normal'   => 'Base plata',
                    'base_plata_mayoreo'  => 'Base plata',
                    // Decoración
                    'deco_lazo_simple_m'   => 'Consumo de cinta',
                    'deco_flor_m'          => 'Consumo de cinta',
                    'deco_lazo_nombre_m'   => 'Consumo de cinta',
                    'deco_lazo_nombre_mo'  => 'Mano de obra y apliques',
                    'deco_apliques_precio' => 'Mano de obra y apliques',
                    'deco_diseno_basico'     => 'Diseños personalizados',
                    'deco_diseno_intermedio' => 'Diseños personalizados',
                    'deco_diseno_premium'    => 'Diseños personalizados',
                ];

                $unidades = [
                    'receta_cinchos'           => 'u / bastón',
                    'receta_elastico'          => 'm / bastón',
                    'lana_consumo_grande'      => 'g / bastón',
                    'lana_consumo_normal'      => 'g / bastón',
                    'lana_gramos_madeja'       => 'g / madeja',
                    'cortina_lana_gramos'      => 'g / cortina',
                    'cortina_unidades_paquete' => 'cortinas / paquete',
                    'base_umbral_mayoreo'      => 'unidades',
                    'cortina_fiesta_umbral'    => 'unidades',
                    'deco_lazo_simple_m'       => 'm',
                    'deco_flor_m'              => 'm',
                    'deco_lazo_nombre_m'       => 'm',
                    'insumo_rollo_garza_m'     => 'm / rollo',
                    'insumo_rollo_satin_m'     => 'm / rollo',
                    'insumo_rollo_gross_m'     => 'm / rollo',
                    'insumo_paquete_elastico_m'=> 'm / paquete',
                    'insumo_paquete_cinchos_u' => 'u / paquete',
                ];

                $ayudas = [
                    'lana_gramos_madeja'       => 'También define el divisor del precio fantasma de la lana.',
                    'lana_consumo_grande'      => 'Se usa para tamaños de 55 a 60 cm.',
                    'cortina_unidades_paquete' => 'Cuántas cortinas salen de un paquete.',
                    'receta_cinchos'           => 'Cinchos que consume cada bastón.',
                    'receta_elastico'          => 'Metros de elástico que consume cada bastón.',
                ];

                // Pestañas en el orden definido arriba (lo que no esté en la lista va al final)
                $ordenGrupos = array_flip(array_keys($titulosPestanas));
                $grupos = $grupos->sortBy(fn ($a, $k) => $ordenGrupos[$k] ?? 999);
                $ordenLlaves = array_flip(array_keys($subsecciones));
            @endphp

            <form id="formConfiguraciones" action="{{ route('configuraciones.update') }}" method="POST">
                @csrf

                <div class="config-layout">

                    {{-- ===================== CONTENIDO ===================== --}}
                    <div class="config-main">

                        {{-- Barra móvil: sección actual + botón para abrir el cajón --}}
                        <div class="config-mobile-bar">
                            <span class="titulo-actual" id="tituloSeccionActual">
                                @php $primero = $grupos->keys()->first(); @endphp
                                {{ $titulosPestanas[$primero]['titulo'] ?? ucfirst(str_replace('_', ' ', (string) $primero)) }}
                            </span>
                            <button type="button" id="btnAbrirSecciones" aria-controls="sidebarSecciones" aria-expanded="false">
                                <i class="fa-solid fa-bars-staggered me-1"></i> Secciones
                            </button>
                        </div>

                        <div class="tab-content" id="configTabsContent">
                            @foreach($grupos as $nombreGrupo => $ajustes)
                                @php
                                    $metaTab = $titulosPestanas[$nombreGrupo] ?? [
                                        'titulo' => ucfirst(str_replace('_', ' ', $nombreGrupo)),
                                        'icono'  => 'fa-sliders'
                                    ];
                                    $ajustesOrdenados = $ajustes->sortBy(fn ($a) => $ordenLlaves[$a->llave] ?? 999)->values();
                                    $porSubseccion = $ajustesOrdenados->groupBy(fn ($a) => $subsecciones[$a->llave] ?? 'General');
                                    $mostrarSubtitulos = $porSubseccion->count() > 1;
                                @endphp

                                <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}"
                                     id="content-{{ $nombreGrupo }}" role="tabpanel">

                                    <div class="pane-header">
                                        <i class="fa-solid {{ $metaTab['icono'] }}"></i> {{ $metaTab['titulo'] }}
                                    </div>

                                    @foreach($porSubseccion as $nombreSub => $ajustesSub)
                                        <div class="subseccion-bloque">
                                            @if($mostrarSubtitulos)
                                                <div class="subseccion-titulo">{{ $nombreSub }}</div>
                                            @endif

                                            <div class="campos-grid">
                                                @foreach($ajustesSub as $ajuste)
                                                    @php
                                                        $esTraducido = array_key_exists($ajuste->llave, $traductores);

                                                        $esBooleano = $ajuste->grupo === 'sistema' && in_array($ajuste->valor, ['0', '1', 'abierto', 'cerrado'], true);
                                                        $usaTextoAbierto = in_array($ajuste->valor, ['abierto', 'cerrado'], true);
                                                        $estaActivo = in_array($ajuste->valor, ['1', 'abierto'], true);

                                                        $tienePorcentajeFijo = (bool) preg_match('/\(\s*\d+(\.\d+)?\s*%\s*\)/', $ajuste->descripcion ?? '');

                                                        $esContacto = str_contains($ajuste->grupo, 'contacto');
                                                        $esWhatsapp = str_contains($ajuste->llave, 'whatsapp');
                                                        $esRedSocial = $esContacto && !$esWhatsapp;

                                                        $esEntero = in_array($ajuste->llave, $llavesEnteras, true);
                                                        $unidadTexto = $unidades[$ajuste->llave] ?? null;
                                                    @endphp

                                                    <div class="form-group">
                                                        {{-- ETIQUETA --}}
                                                        <label for="{{ $ajuste->llave }}" class="form-label fw-semibold" style="color: var(--text-main); font-size: 0.95rem;">
                                                            <span>
                                                            @if($esTraducido)
                                                                {{ trim(explode('(', $ajuste->descripcion)[0]) }}
                                                                <span class="text-muted fw-normal" id="label-divisor-{{ $ajuste->llave }}">
                                                                    (Total x {{ floatval($traductores[$ajuste->llave]['divisor']) }}{{ $traductores[$ajuste->llave]['unidad'] }})
                                                                </span>
                                                            @elseif($tienePorcentajeFijo)
                                                                @php
                                                                    $descripcionSinPorcentaje = trim(preg_replace('/\(\s*\d+(\.\d+)?\s*%\s*\)/', '', $ajuste->descripcion));
                                                                    $valorPorcentaje = rtrim(rtrim(number_format((float)$ajuste->valor * 100, 2), '0'), '.');
                                                                @endphp
                                                                {{ $descripcionSinPorcentaje }} <span id="label-porcentaje-{{ $ajuste->llave }}">({{ $valorPorcentaje }}%)</span>
                                                            @else
                                                                {{ $ajuste->descripcion ?? ucfirst(str_replace('_', ' ', $ajuste->llave)) }}
                                                            @endif
                                                            </span>
                                                        </label>

                                                        {{-- CONTROL --}}
                                                        @if($esBooleano)
                                                            <div class="form-check form-switch neumorphic-switch">
                                                                <input type="hidden" name="{{ $ajuste->llave }}" value="{{ $usaTextoAbierto ? 'cerrado' : '0' }}">
                                                                <input class="form-check-input" type="checkbox" role="switch"
                                                                       id="{{ $ajuste->llave }}"
                                                                       name="{{ $ajuste->llave }}"
                                                                       value="{{ $usaTextoAbierto ? 'abierto' : '1' }}"
                                                                       data-texto-on="{{ $usaTextoAbierto ? 'Abierto (Recibiendo pedidos)' : 'Activado' }}"
                                                                       data-texto-off="{{ $usaTextoAbierto ? 'Cerrado (Temporalmente)' : 'Desactivado' }}"
                                                                       {{ $estaActivo ? 'checked' : '' }}>
                                                                <label class="form-check-label fw-bold" for="{{ $ajuste->llave }}">
                                                                    {{ $estaActivo ? ($usaTextoAbierto ? 'Abierto (Recibiendo pedidos)' : 'Activado') : ($usaTextoAbierto ? 'Cerrado (Temporalmente)' : 'Desactivado') }}
                                                                </label>
                                                            </div>
                                                        @else
                                                            <div class="input-group neumorphic-input">
                                                                <span class="input-group-text">
                                                                    @if($esContacto)
                                                                        @if($esWhatsapp)
                                                                            <i class="fa-brands fa-whatsapp text-success"></i>
                                                                        @elseif(str_contains($ajuste->llave, 'facebook'))
                                                                            <i class="fa-brands fa-facebook text-primary"></i>
                                                                        @elseif(str_contains($ajuste->llave, 'instagram'))
                                                                            <i class="fa-brands fa-instagram text-danger"></i>
                                                                        @elseif(str_contains($ajuste->llave, 'tiktok'))
                                                                            <i class="fa-brands fa-tiktok text-dark"></i>
                                                                        @else
                                                                            <i class="fa-solid fa-phone"></i>
                                                                        @endif
                                                                    @elseif(str_contains($ajuste->grupo, 'sistema'))
                                                                        <i class="fa-solid fa-globe"></i>
                                                                    @elseif($ajuste->llave === 'margen_ganancia')
                                                                        <i class="fa-solid fa-percent text-secondary"></i>
                                                                    @elseif(!$esTraducido && (
                                                                        str_ends_with($ajuste->llave, '_m') ||
                                                                        str_ends_with($ajuste->llave, '_u') ||
                                                                        in_array($ajuste->grupo, ['recetas', 'insumos', 'mayoreo'])
                                                                    ))
                                                                        @if(str_ends_with($ajuste->llave, '_m') || str_contains($ajuste->llave, 'elastico'))
                                                                            <i class="fa-solid fa-ruler text-secondary"></i>
                                                                        @elseif(str_contains($ajuste->llave, 'gramos') || str_contains($ajuste->llave, 'consumo'))
                                                                            <i class="fa-solid fa-weight-scale text-secondary"></i>
                                                                        @else
                                                                            <i class="fa-solid fa-hashtag text-secondary"></i>
                                                                        @endif
                                                                    @elseif(in_array($ajuste->grupo, ['finanzas', 'precios_fantasma', 'bases', 'decoracion']))
                                                                        <i class="fa-solid fa-dollar-sign"></i>
                                                                    @else
                                                                        <i class="fa-solid fa-tag"></i>
                                                                    @endif
                                                                </span>

                                                                @if($esTraducido)
                                                                    @php
                                                                        $datosTrad = $traductores[$ajuste->llave];
                                                                        $precioComercial = round((float)$ajuste->valor * $datosTrad['divisor'], 2);
                                                                    @endphp
                                                                    <input type="number" step="0.01" min="0"
                                                                           class="form-control input-precio-traducido"
                                                                           id="{{ $ajuste->llave }}"
                                                                           name="{{ $ajuste->llave }}"
                                                                           data-divisor="{{ $datosTrad['divisor'] }}"
                                                                           data-unidad="{{ $datosTrad['unidad'] }}"
                                                                           value="{{ number_format($precioComercial, 2, '.', '') }}"
                                                                           required>
                                                                @elseif($esContacto)
                                                                    <input type="{{ $esRedSocial ? 'url' : 'text' }}"
                                                                           class="form-control"
                                                                           id="{{ $ajuste->llave }}"
                                                                           name="{{ $ajuste->llave }}"
                                                                           value="{{ $ajuste->valor }}"
                                                                           placeholder="{{ $esRedSocial ? 'https://... (Opcional)' : 'Ej. 98 432 2541' }}"
                                                                           @if($esWhatsapp) data-whatsapp-format="1" inputmode="numeric" maxlength="15" required @endif>
                                                                @else
                                                                    <input type="number"
                                                                           step="{{ $esEntero ? '1' : '0.01' }}"
                                                                           min="0"
                                                                           class="form-control"
                                                                           id="{{ $ajuste->llave }}"
                                                                           name="{{ $ajuste->llave }}"
                                                                           value="{{ $esEntero ? intval($ajuste->valor) : floatval($ajuste->valor) }}"
                                                                           required>
                                                                @endif

                                                                @if($unidadTexto && !$esTraducido)
                                                                    <span class="input-group-text" style="font-size: .8rem;">{{ $unidadTexto }}</span>
                                                                @endif
                                                            </div>
                                                        @endif

                                                        @if($esTraducido)
                                                            <div class="campo-ayuda">
                                                                <i class="fa-solid fa-calculator me-1"></i> Costo interno por unidad mínima:
                                                                <strong id="preview-interno-{{ $ajuste->llave }}">${{ number_format((float)$ajuste->valor, 4) }}</strong> / {{ $traductores[$ajuste->llave]['unidad'] }}
                                                            </div>
                                                        @elseif(isset($ayudas[$ajuste->llave]))
                                                            <div class="campo-ayuda">
                                                                <i class="fa-solid fa-circle-info me-1"></i>{{ $ayudas[$ajuste->llave] }}
                                                            </div>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach

                                    {{-- PANEL DE REFERENCIA SOLO EN RECETAS --}}
                                    @if($nombreGrupo === 'recetas')
                                        <div class="subseccion-titulo">Costo de referencia (en vivo)</div>
                                        <div class="panel-referencia" id="panelReferenciaRecetas">
                                            <div class="text-muted mb-2" style="font-size:.8rem;">
                                                Solo lana, cinchos y elástico (sin cintas ni decoración), calculado con los valores que tienes en pantalla.
                                            </div>
                                            <div class="fila"><span>Bastón normal · costo materiales</span><span class="valor" id="ref-baston-normal">$0.00</span></div>
                                            <div class="fila"><span>Bastón grande · costo materiales</span><span class="valor" id="ref-baston-grande">$0.00</span></div>
                                            <div class="fila"><span>Cortina de fiesta · costo por unidad</span><span class="valor" id="ref-cortina-unidad">$0.00</span></div>
                                            <div class="fila"><span>Cortina de fiesta · costo por paquete</span><span class="valor" id="ref-cortina-paquete">$0.00</span></div>
                                            <hr class="my-2">
                                            <div class="fila"><span>Bastón normal · con margen</span><span class="valor" id="ref-baston-normal-m">$0.00</span></div>
                                            <div class="fila"><span>Bastón grande · con margen</span><span class="valor" id="ref-baston-grande-m">$0.00</span></div>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="barra-guardar">
                            <button type="submit" class="btn-neumorphic-success" id="btnGuardar">
                                <i class="fa-solid fa-floppy-disk me-2"></i> Guardar Cambios
                            </button>
                        </div>
                    </div>

                    {{-- ===================== SIDEBAR DERECHO ===================== --}}
                    <aside class="config-sidebar" id="sidebarSecciones" aria-label="Secciones de configuración">
                        <div class="sidebar-titulo">Secciones</div>
                        <ul class="nav neumorphic-tabs" id="configTabs" role="tablist">
                            @foreach($grupos as $nombreGrupo => $ajustes)
                                @php
                                    $metaTab = $titulosPestanas[$nombreGrupo] ?? [
                                        'titulo' => ucfirst(str_replace('_', ' ', $nombreGrupo)),
                                        'icono'  => 'fa-sliders'
                                    ];
                                @endphp
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                                            id="tab-{{ $nombreGrupo }}"
                                            data-bs-toggle="tab"
                                            data-bs-target="#content-{{ $nombreGrupo }}"
                                            data-titulo="{{ $metaTab['titulo'] }}"
                                            type="button" role="tab">
                                        <i class="fa-solid {{ $metaTab['icono'] }}"></i>
                                        <span>{{ $metaTab['titulo'] }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </aside>

                    <div class="config-backdrop" id="backdropSecciones"></div>
                </div>
            </form>
        </div>
    </div>
</div>

@push('js')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
@vite(['resources/js/app.js'])
@endpush
@endsection