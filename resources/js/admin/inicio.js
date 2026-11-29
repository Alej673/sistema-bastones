function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

export function descartarHuerfano(detalleId) {
    fetch(`/dashboard/alerta/descartar/${detalleId}`, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': getCsrfToken(),
            'Content-Type': 'application/json',
            'Accept': 'application/json',
        },
    })
        .then((response) => {
            if (!response.ok) throw new Error('Error al descartar la alerta');
            return response.json();
        })
        .then((data) => {
            if (data.success) {
                const tarjeta = document.getElementById('alerta-huerfano-' + detalleId);
                if (tarjeta) {
                    tarjeta.style.transition = 'all 0.3s ease';
                    tarjeta.style.opacity = '0';
                    tarjeta.style.transform = 'translateX(20px)';
                    setTimeout(() => tarjeta.remove(), 300);
                }
            }
        })
        .catch((error) => console.error('Error:', error));
}

export function arreglarStock(insumoId) {
    if (typeof window.Swal === 'undefined') return;

    window.Swal.fire({
        title: '¿Saldar deuda de inventario?',
        text: 'Esto inyectará material al Kardex para que el stock vuelva a 0.',
        icon: 'warning',
        showCancelButton: true,
        background: 'var(--bg-base)',
        color: 'var(--text-main)',
        confirmButtonColor: 'var(--accent-purple)',
        cancelButtonColor: 'var(--color-error)',
        confirmButtonText: 'Sí, arreglar a 0',
        cancelButtonText: 'Cancelar',
    }).then((result) => {
        if (!result.isConfirmed) return;

        fetch(`/dashboard/stock/arreglar/${insumoId}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': getCsrfToken(),
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
        })
            .then((response) => {
                if (!response.ok) throw new Error('No se pudo nivelar el stock');
                return response.json();
            })
            .then((data) => {
                if (data.success) {
                    window.Swal.fire({
                        title: '¡Arreglado!',
                        text: 'El Kardex ha sido nivelado a 0.',
                        icon: 'success',
                        background: 'var(--bg-base)',
                        color: 'var(--text-main)',
                        confirmButtonColor: 'var(--accent-purple)',
                    }).then(() => window.location.reload());
                }
            })
            .catch((error) => console.error('Error:', error));
    });
}

export function initInicio() {
    if (!document.querySelector('.lista-alertas-scroll')) return;

    window.descartarHuerfano = descartarHuerfano;
    window.arreglarStock = arreglarStock;

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-action="arreglar-stock"], [data-action="descartar-huerfano"]');
        if (!btn) return;
        const id = btn.dataset.id;
        if (!id) return;
        if (btn.dataset.action === 'arreglar-stock') arreglarStock(id);
        if (btn.dataset.action === 'descartar-huerfano') descartarHuerfano(id);
    });
}
