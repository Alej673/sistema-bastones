export function initConfiguraciones() {
    const form = document.getElementById('formConfiguraciones');
    if (!form) return;

    const btnGuardar = document.getElementById('btnGuardar');

    // 0. Sidebar: cajón en móvil / lateral fijo en escritorio
    const sidebar = document.getElementById('sidebarSecciones');
    const backdrop = document.getElementById('backdropSecciones');
    const btnAbrir = document.getElementById('btnAbrirSecciones');
    const tituloActual = document.getElementById('tituloSeccionActual');

    function abrirSidebar() {
        if (!sidebar || !backdrop || !btnAbrir) return;
        sidebar.classList.add('abierto');
        backdrop.classList.add('visible');
        btnAbrir.setAttribute('aria-expanded', 'true');
    }
    function cerrarSidebar() {
        if (!sidebar || !backdrop || !btnAbrir) return;
        sidebar.classList.remove('abierto');
        backdrop.classList.remove('visible');
        btnAbrir.setAttribute('aria-expanded', 'false');
    }
    if (btnAbrir) btnAbrir.addEventListener('click', abrirSidebar);
    if (backdrop) backdrop.addEventListener('click', cerrarSidebar);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarSidebar(); });

    // Al cambiar de sección: actualizar el título móvil, cerrar el cajón y subir al inicio
    document.querySelectorAll('#configTabs [data-bs-toggle="tab"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            if (tituloActual) tituloActual.textContent = this.dataset.titulo || '';
            cerrarSidebar();
            if (window.innerWidth < 992) {
                document.querySelector('.config-main')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    // 1. Switches
    document.querySelectorAll('.neumorphic-switch .form-check-input').forEach(function (input) {
        input.addEventListener('change', function () {
            const label = this.closest('.neumorphic-switch')?.querySelector('.form-check-label');
            if (!label) return;
            label.textContent = this.checked
                ? (this.dataset.textoOn || 'Activado')
                : (this.dataset.textoOff || 'Desactivado');
        });
    });

    // 2. Vínculos Presentación Insumos / Recetas -> Precios Fantasma
    const mapaVinculos = {
        'lana_gramos_madeja':        { target: 'pf_lana',        unidad: 'g' },
        'insumo_rollo_garza_m':      { target: 'pf_cinta_garza', unidad: 'm' },
        'insumo_rollo_satin_m':      { target: 'pf_cinta_satin', unidad: 'm' },
        'insumo_rollo_gross_m':      { target: 'pf_cinta_gross', unidad: 'm' },
        'insumo_paquete_elastico_m': { target: 'pf_elastico',    unidad: 'm' },
        'insumo_paquete_cinchos_u':  { target: 'pf_cinchos',     unidad: 'u' },
    };

    function num(id) {
        const el = document.getElementById(id);
        return el ? (parseFloat(el.value) || 0) : 0;
    }

    function costoInterno(idPrecio) {
        const el = document.getElementById(idPrecio);
        if (!el) return 0;
        const divisor = parseFloat(el.dataset.divisor) || 1;
        return divisor > 0 ? (parseFloat(el.value) || 0) / divisor : 0;
    }

    const money = (n) => '$' + n.toFixed(2);
    const setTxt = (id, txt) => { const e = document.getElementById(id); if (e) e.textContent = txt; };

    // 3. Panel de referencia de recetas
    function recalcularReferencia() {
        if (!document.getElementById('panelReferenciaRecetas')) return;

        const lanaG  = costoInterno('pf_lana');
        const cincho = costoInterno('pf_cinchos');
        const elast  = costoInterno('pf_elastico');
        const accesorios = num('receta_cinchos') * cincho + num('receta_elastico') * elast;

        const normal = num('lana_consumo_normal') * lanaG + accesorios;
        const grande = num('lana_consumo_grande') * lanaG + accesorios;
        const cortinaU = num('cortina_lana_gramos') * lanaG;
        const cortinaP = cortinaU * num('cortina_unidades_paquete');
        const margen = num('margen_ganancia');

        setTxt('ref-baston-normal', money(normal));
        setTxt('ref-baston-grande', money(grande));
        setTxt('ref-cortina-unidad', money(cortinaU));
        setTxt('ref-cortina-paquete', money(cortinaP));
        setTxt('ref-baston-normal-m', money(normal * (1 + margen)));
        setTxt('ref-baston-grande-m', money(grande * (1 + margen)));
    }

    function recalcularPreviewInterno(inputPrecio) {
        const divisor = parseFloat(inputPrecio.dataset.divisor) || 1;
        const precioComercial = parseFloat(inputPrecio.value) || 0;
        const costo = divisor > 0 ? (precioComercial / divisor) : 0;
        const previewEl = document.getElementById('preview-interno-' + inputPrecio.id);
        if (previewEl) previewEl.textContent = '$' + costo.toFixed(4);
        recalcularReferencia();
    }

    document.querySelectorAll('.input-precio-traducido').forEach(function (inputPrecio) {
        inputPrecio.addEventListener('input', function () { recalcularPreviewInterno(this); });
    });

    Object.keys(mapaVinculos).forEach(function (llaveInsumo) {
        const inputInsumo = document.getElementById(llaveInsumo);
        const info = mapaVinculos[llaveInsumo];
        const inputPrecio = document.getElementById(info.target);
        const labelDivisor = document.getElementById('label-divisor-' + info.target);

        if (inputInsumo && inputPrecio) {
            inputInsumo.addEventListener('input', function () {
                const nuevoDivisor = parseFloat(this.value) || 1;
                inputPrecio.dataset.divisor = nuevoDivisor;
                if (labelDivisor) labelDivisor.textContent = `(Total x ${nuevoDivisor}${info.unidad})`;
                recalcularPreviewInterno(inputPrecio);
            });
        }
    });

    ['receta_cinchos', 'receta_elastico', 'lana_consumo_normal', 'lana_consumo_grande',
     'cortina_lana_gramos', 'cortina_unidades_paquete', 'margen_ganancia'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', recalcularReferencia);
    });
    recalcularReferencia();

    // 4. Porcentaje de margen en vivo
    const inputMargen = document.getElementById('margen_ganancia');
    const labelMargen = document.getElementById('label-porcentaje-margen_ganancia');
    if (inputMargen && labelMargen) {
        inputMargen.addEventListener('input', function () {
            const porc = ((parseFloat(this.value) || 0) * 100).toFixed(2).replace(/\.?0+$/, '');
            labelMargen.textContent = `(${porc}%)`;
        });
    }

    // 5. Formato WhatsApp
    function formatearTelefonoVisual(valor) {
        let digitos = valor.replace(/\D/g, '');
        if (digitos.startsWith('593')) digitos = digitos.substring(3);
        if (digitos.startsWith('0')) digitos = digitos.substring(1);
        digitos = digitos.substring(0, 9);

        if (digitos.length > 2 && digitos.length <= 5) {
            return `${digitos.slice(0, 2)} ${digitos.slice(2)}`;
        } else if (digitos.length > 5) {
            return `${digitos.slice(0, 2)} ${digitos.slice(2, 5)} ${digitos.slice(5)}`;
        }
        return digitos;
    }

    document.querySelectorAll('[data-whatsapp-format="1"]').forEach(function (inputWhatsapp) {
        inputWhatsapp.value = formatearTelefonoVisual(inputWhatsapp.value);
        inputWhatsapp.addEventListener('input', function (e) {
            e.target.value = formatearTelefonoVisual(e.target.value);
        });
    });

    // 6. Envío asíncrono
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (typeof window.Swal === 'undefined') return;

        window.Swal.fire({
            title: '¿Confirmar actualización?',
            text: 'Los nuevos valores afectarán inmediatamente las cotizaciones y el Kardex.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: 'var(--color-success)',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, guardar cambios',
            cancelButtonText: 'Cancelar',
            background: 'var(--bg-base)',
            color: 'var(--text-main)',
        }).then((result) => {
            if (!result.isConfirmed) return;

            const originalText = btnGuardar.innerHTML;
            btnGuardar.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i> Guardando...';
            btnGuardar.disabled = true;

            const formData = new FormData(form);
            document.querySelectorAll('[data-whatsapp-format="1"]').forEach(function (inputWhatsapp) {
                const soloDigitos = inputWhatsapp.value.replace(/\D/g, '');
                if (soloDigitos) formData.set(inputWhatsapp.name, '+593' + soloDigitos);
            });

            fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then((response) => response.json())
                .then((data) => {
                    btnGuardar.innerHTML = originalText;
                    btnGuardar.disabled = false;

                    if (data.success) {
                        window.Swal.fire({
                            icon: 'success',
                            title: '¡Actualizado!',
                            text: data.message,
                            background: 'var(--bg-base)',
                            color: 'var(--text-main)',
                            confirmButtonColor: 'var(--accent-purple)',
                        }).then(() => window.location.reload());
                    } else {
                        throw new Error(data.message || 'Error desconocido');
                    }
                })
                .catch((error) => {
                    btnGuardar.innerHTML = originalText;
                    btnGuardar.disabled = false;

                    window.Swal.fire({
                        icon: 'error',
                        title: 'Error de Validación',
                        text: error.message,
                        background: 'var(--bg-base)',
                        color: 'var(--text-main)',
                    });
                });
        });
    });
}
