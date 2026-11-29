export function initSolicitudesInbox() {
    const gestionadasTabBtn = document.getElementById('gestionadas-tab');
    if (!gestionadasTabBtn) return;

    const params = new URLSearchParams(window.location.search);
    if (params.has('gestionadas_page') && !params.has('pendientes_page')) {
        if (window.bootstrap?.Tab) {
            window.bootstrap.Tab.getOrCreateInstance(gestionadasTabBtn).show();
        }
    }
}
